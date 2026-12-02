// node --test scripts/*.test.mjs; the release gate, on its pure parts and
// on its polling loop with an injected fetch and clock (no network).
import assert from 'node:assert/strict'
import { readFileSync, readdirSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { test } from 'node:test'
import {
    DEADLINE_SECONDS, EXCLUDED_WORKFLOWS, POLL_INTERVAL_SECONDS, REQUIRED_WORKFLOWS, acceptedRuns, fetchRuns, parseArguments, settle, waitForGate,
} from './release-gate.mjs'

const SHA = 'a'.repeat(40)
const OTHER = 'b'.repeat(40)
const CI = '.github/workflows/ci.yml'
const VERSIONS = '.github/workflows/versions.yml'
const ONE = { [CI]: 'CI' }
const TWO = { [CI]: 'CI', [VERSIONS]: 'Versions' }

let ids = 0
const run = (path, overrides = {}) => ({
    id: ++ids,
    path,
    name: 'whatever',
    event: 'push',
    head_branch: 'main',
    head_sha: SHA,
    status: 'completed',
    conclusion: 'success',
    ...overrides,
})

/** A fetch that answers each call with the next page of runs (the last repeats), recording every call. */
function fakeFetch(pages, { status = 200, total } = {}) {
    const calls = []
    const fetch = async (url, init) => {
        calls.push({ url, init })
        const runs = pages[Math.min(calls.length - 1, pages.length - 1)]
        return { status, json: async () => ({ total_count: total ?? runs.length, workflow_runs: runs }) }
    }
    return { fetch, calls }
}

/** A clock that moves only when the gate sleeps. */
function fakeClock() {
    let time = 0
    const sleeps = []
    return {
        now: () => time,
        sleep: async ms => {
            sleeps.push(ms)
            time += ms
        },
        sleeps,
    }
}

const gate = (fetch, clock, required = ONE) => waitForGate({
    repo: 'kinetis-dev/vector-dev', sha: SHA, token: 'secret', fetch, now: clock.now, sleep: clock.sleep, log: () => {}, required,
})

test('every workflow file is required by the gate or excluded from it, and nothing else', () => {
    const directory = fileURLToPath(new URL('../.github/workflows/', import.meta.url))
    const files = readdirSync(directory).filter(file => file.endsWith('.yml')).map(file => `.github/workflows/${file}`)
    const notRequired = files.filter(file => !Object.hasOwn(REQUIRED_WORKFLOWS, file)).sort()

    assert.deepEqual(notRequired, [...EXCLUDED_WORKFLOWS].sort())

    // and every required workflow exists, so a deleted or renamed file is not waited on forever
    for (const required of Object.keys(REQUIRED_WORKFLOWS)) {
        assert.ok(files.includes(required), `${required} is required but does not exist`)
    }
})

test('a required workflow that filters its push paths runs on every version bump', () => {
    // A release commit always writes packages.manifest.json; a required
    // workflow whose push filter skips that commit never runs on it, and
    // the gate waits for it until the deadline.
    for (const required of Object.keys(REQUIRED_WORKFLOWS)) {
        const source = readFileSync(fileURLToPath(new URL(`../${required}`, import.meta.url)), 'utf8')
        // The push trigger's block: from `  push:` to the next key at its indentation.
        const push = source.match(/^ {2}push:\n((?: {3,}.*\n|\s*\n)*)/m)?.[1] ?? ''

        if (/^ {4}paths:/m.test(push)) {
            assert.match(push, /^ {6}- 'packages\.manifest\.json'$/m, `${required} filters its push paths without packages.manifest.json`)
        }
    }
})

test('the gate waits 90 minutes, polling every 20 seconds', () => {
    assert.equal(DEADLINE_SECONDS, 5400)
    assert.equal(POLL_INTERVAL_SECONDS, 20)
})

test("a pull request's run at the same SHA does not count", () => {
    const pr = run(CI, { event: 'pull_request', head_branch: 'feature' })
    assert.deepEqual(acceptedRuns([pr], SHA, ONE), [])
    assert.equal(settle([pr], SHA, ONE).state, 'pending')

    // nor does a failed one fail the gate
    assert.equal(settle([run(CI, { event: 'pull_request', conclusion: 'failure' })], SHA, ONE).state, 'pending')
})

test('a run on another branch or another SHA does not count', () => {
    assert.equal(settle([run(CI, { head_branch: 'release' })], SHA, ONE).state, 'pending')
    assert.equal(settle([run(CI, { head_sha: OTHER })], SHA, ONE).state, 'pending')
    assert.equal(settle([run(CI, { head_branch: 'release', conclusion: 'failure' })], SHA, ONE).state, 'pending')
    assert.equal(settle([run(CI, { head_sha: OTHER, conclusion: 'failure' })], SHA, ONE).state, 'pending')
    assert.equal(settle([run(CI)], SHA, ONE).state, 'success')
})

test('workflows match by file path, never by display name', () => {
    // a run named CI from another file does not stand in for ci.yml
    assert.deepEqual(acceptedRuns([run('.github/workflows/other.yml', { name: 'CI' })], SHA, ONE), [])
    assert.equal(settle([run('.github/workflows/other.yml', { name: 'CI' })], SHA, ONE).state, 'pending')
    // ci.yml passes whatever its display name
    assert.equal(settle([run(CI, { name: 'Renamed' })], SHA, ONE).state, 'success')
    // a failed run of a workflow that is not required is ignored
    assert.equal(settle([run(CI), run('.github/workflows/deploy-docs.yml', { conclusion: 'failure' })], SHA, ONE).state, 'success')
})

test('a workflow passes on any successful run, is pending on an incomplete one, and fails on any other conclusion', () => {
    assert.equal(settle([run(CI, { status: 'in_progress', conclusion: null })], SHA, ONE).state, 'pending')
    assert.equal(settle([run(CI, { status: 'queued', conclusion: null }), run(CI)], SHA, ONE).state, 'success')

    for (const conclusion of ['failure', 'cancelled', 'timed_out', 'skipped', 'action_required', 'neutral', 'stale', 'startup_failure']) {
        assert.equal(settle([run(CI, { conclusion })], SHA, ONE).state, 'failure', conclusion)
    }

    // every required workflow must pass, not one of them
    assert.equal(settle([run(CI)], SHA, TWO).state, 'pending')
    assert.equal(settle([run(CI), run(VERSIONS)], SHA, TWO).state, 'success')
    assert.equal(settle([run(CI, { status: 'in_progress', conclusion: null }), run(VERSIONS, { conclusion: 'failure' })], SHA, TWO).state, 'failure')
})

test('a failure fails the gate on the first poll, without waiting', async () => {
    const clock = fakeClock()
    const { fetch, calls } = fakeFetch([[run(CI, { conclusion: 'failure' }), run(VERSIONS, { status: 'queued', conclusion: null })]])

    await assert.rejects(gate(fetch, clock, TWO), /CI did not pass on a{40}; nothing is published/)
    assert.equal(calls.length, 1)
    assert.deepEqual(clock.sleeps, [])
})

test('pending, then success, passes the gate', async () => {
    const clock = fakeClock()
    const pending = run(CI, { status: 'in_progress', conclusion: null })
    const { fetch, calls } = fakeFetch([[pending], [pending, run(VERSIONS)], [run(CI), run(VERSIONS)]])

    const result = await gate(fetch, clock, TWO)

    assert.equal(result.state, 'success')
    assert.equal(calls.length, 3)
    assert.deepEqual(clock.sleeps, [20_000, 20_000])
})

test('a required workflow with no run fails the gate at the deadline', async () => {
    const clock = fakeClock()
    const { fetch, calls } = fakeFetch([[run(CI)]])

    await assert.rejects(gate(fetch, clock, TWO), /Versions had not passed on a{40} after 5400 s/)
    assert.ok(clock.now() <= DEADLINE_SECONDS * 1000, 'it does not sleep past the deadline')
    assert.ok(clock.now() >= DEADLINE_SECONDS * 1000 - POLL_INTERVAL_SECONDS * 1000, 'it waits until the deadline')
    assert.equal(calls.length, clock.sleeps.length + 1)
})

test('the request asks for push runs on main at the SHA, with the token, and never follows a redirect', async () => {
    const { fetch, calls } = fakeFetch([[run(CI)]])
    await fetchRuns({ repo: 'kinetis-dev/vector-dev', sha: SHA, token: 'secret', fetch })

    const url = new URL(calls[0].url)
    assert.equal(url.origin + url.pathname, 'https://api.github.com/repos/kinetis-dev/vector-dev/actions/runs')
    assert.equal(url.searchParams.get('head_sha'), SHA)
    assert.equal(url.searchParams.get('event'), 'push')
    assert.equal(url.searchParams.get('branch'), 'main')
    assert.equal(url.searchParams.get('per_page'), '100')
    assert.equal(calls[0].init.headers.Authorization, 'Bearer secret')
    assert.equal(calls[0].init.redirect, 'manual')
})

test('a redirect aborts the gate: no request is sent with the token to where it points', async () => {
    const clock = fakeClock()
    const { fetch, calls } = fakeFetch([[run(CI)]], { status: 302 })

    await assert.rejects(gate(fetch, clock), /answered 302; the release gate stops here/)
    assert.equal(calls.length, 1)
})

test('any response but 200 aborts the gate at once', async () => {
    for (const status of [401, 403, 404, 500]) {
        const clock = fakeClock()
        const { fetch, calls } = fakeFetch([[run(CI)]], { status })

        await assert.rejects(gate(fetch, clock), new RegExp(`answered ${status}`))
        assert.equal(calls.length, 1)
        assert.deepEqual(clock.sleeps, [])
    }
})

test('more runs than one page holds aborts rather than judging a partial list', async () => {
    const { fetch } = fakeFetch([[run(CI)]], { total: 101 })
    await assert.rejects(fetchRuns({ repo: 'o/r', sha: SHA, token: 't', fetch }), /101 runs match/)
})

test('arguments: a full SHA and owner/name, nothing else', () => {
    assert.deepEqual(parseArguments([`--sha=${SHA}`, '--repo=kinetis-dev/vector-dev']), { sha: SHA, repo: 'kinetis-dev/vector-dev' })
    assert.throws(() => parseArguments(['--sha=abc', '--repo=o/r']), /full 40 character/)
    assert.throws(() => parseArguments([`--sha=${SHA}`, '--repo=o']), /owner\/name/)
    assert.throws(() => parseArguments([`--sha=${SHA}`, '--repo=o/r', 'extra']), /Unknown argument/)
})
