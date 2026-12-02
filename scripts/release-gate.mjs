#!/usr/bin/env node
// The release gate: waits until every required workflow has passed on the
// commit a release round publishes, and fails the round when one did not.
//
//     GH_TOKEN=<token> node scripts/release-gate.mjs --sha=<commit> --repo=<owner/name>
//
// release.yml runs it between the plan and every job that publishes, with
// the job's own github.token (permissions: actions: read). It polls
// GET /repos/{repo}/actions/runs for the commit's push runs on main every
// POLL_INTERVAL_SECONDS, until DEADLINE_SECONDS.
//
// A run counts only when its workflow file is required, its event is push,
// its branch is main and its head SHA is the commit: a pull request's run
// at the same SHA does not count. Per required workflow, any successful
// run passes it; a run not completed yet keeps it pending; a completed run
// with any other conclusion (failure, cancelled, timed_out, skipped, ...)
// fails the gate at once. A required workflow with no accepted run is
// pending, so it fails the gate at the deadline.
//
// Workflows are named by file path, never by display name: a renamed
// workflow stays required, and two workflows sharing a name cannot stand
// in for each other. Every file under .github/workflows is either required
// here or listed in EXCLUDED_WORKFLOWS; scripts/release-gate.test.mjs fails
// on a workflow that is neither.
//
// Any response but 200 aborts the gate, and requests never follow a
// redirect, so the token is only ever sent to the API host itself.
import { pathToFileURL } from 'node:url'

/** Every workflow a release waits for, by file path, with its display name for the log. */
export const REQUIRED_WORKFLOWS = Object.freeze({
    '.github/workflows/ci.yml': 'CI',
    '.github/workflows/versions.yml': 'Versions',
    '.github/workflows/monorepo-validate.yml': 'Monorepo Validate',
    '.github/workflows/semgrep.yml': 'Semgrep',
    '.github/workflows/infection.yml': 'Infection',
    '.github/workflows/sonarqube.yml': 'SonarQube Cloud',
})

/**
 * The workflows a release does not wait for: the release itself, and the
 * docs deploy, which publishes the site rather than checking the code.
 */
export const EXCLUDED_WORKFLOWS = Object.freeze([
    '.github/workflows/release.yml',
    '.github/workflows/deploy-docs.yml',
])

export const POLL_INTERVAL_SECONDS = 20
export const DEADLINE_SECONDS = 5400
export const API = 'https://api.github.com'
export const BRANCH = 'main'
export const EVENT = 'push'

/** The runs that count for the gate: a required workflow's push run on main at `sha`. */
export function acceptedRuns(runs, sha, required = REQUIRED_WORKFLOWS) {
    return runs.filter(run => Object.hasOwn(required, run.path)
        && run.event === EVENT
        && run.head_branch === BRANCH
        && run.head_sha === sha)
}

/**
 * Where each required workflow stands, and the gate with it: failure as
 * soon as one has failed, success once every one has passed, pending
 * otherwise.
 */
export function settle(runs, sha, required = REQUIRED_WORKFLOWS) {
    const accepted = acceptedRuns(runs, sha, required)
    const workflows = Object.keys(required).map(path => {
        const own = accepted.filter(run => run.path === path)
        const failed = own.find(run => run.status === 'completed' && run.conclusion !== 'success')

        if (failed !== undefined) {
            return { path, state: 'failure', run: failed }
        }

        const passed = own.find(run => run.status === 'completed' && run.conclusion === 'success')

        if (passed !== undefined) {
            return { path, state: 'success', run: passed }
        }

        return { path, state: 'pending', run: own[0] ?? null }
    })

    const state = workflows.some(workflow => workflow.state === 'failure')
        ? 'failure'
        : workflows.every(workflow => workflow.state === 'success') ? 'success' : 'pending'

    return { state, workflows }
}

/** The commit's push runs on main, in one request; anything but a 200 throws. */
export async function fetchRuns({ repo, sha, token, fetch = globalThis.fetch, api = API }) {
    const url = `${api}/repos/${repo}/actions/runs?head_sha=${encodeURIComponent(sha)}&event=${EVENT}&branch=${BRANCH}&per_page=100`
    const response = await fetch(url, {
        // A redirect comes back as a 3xx response, refused below, rather
        // than followed with the token.
        redirect: 'manual',
        headers: {
            'Accept': 'application/vnd.github+json',
            'Authorization': `Bearer ${token}`,
            'X-GitHub-Api-Version': '2022-11-28',
        },
    })

    if (response.status !== 200) {
        throw new Error(`GET ${url} answered ${response.status}; the release gate stops here.`)
    }

    const body = await response.json()

    if (!Array.isArray(body?.workflow_runs)) {
        throw new Error(`GET ${url} answered without workflow_runs.`)
    }

    if (typeof body.total_count === 'number' && body.total_count > body.workflow_runs.length) {
        throw new Error(`${body.total_count} runs match ${sha}, more than one page holds; the release gate does not page.`)
    }

    return body.workflow_runs
}

function describe(workflow, required) {
    const name = required[workflow.path] ?? workflow.path
    const run = workflow.run === null ? 'no run yet' : `${workflow.run.status}${workflow.run.conclusion ? ` (${workflow.run.conclusion})` : ''}, ${workflow.run.html_url ?? `run ${workflow.run.id}`}`

    return `${name} [${workflow.path}]: ${workflow.state}; ${run}`
}

/**
 * Polls until the gate settles. Resolves when every required workflow
 * passed; rejects on a failed one, on any API error, or at the deadline.
 * `now` returns milliseconds and `sleep` waits milliseconds, so a test
 * drives the loop without a clock.
 */
export async function waitForGate({
    repo,
    sha,
    token,
    fetch = globalThis.fetch,
    now = Date.now,
    sleep = ms => new Promise(resolve => setTimeout(resolve, ms)),
    log = console.log,
    required = REQUIRED_WORKFLOWS,
    interval = POLL_INTERVAL_SECONDS,
    deadline = DEADLINE_SECONDS,
}) {
    const until = now() + deadline * 1000

    for (;;) {
        const result = settle(await fetchRuns({ repo, sha, token, fetch }), sha, required)

        for (const workflow of result.workflows) {
            log(describe(workflow, required))
        }

        if (result.state === 'failure') {
            const failed = result.workflows.filter(workflow => workflow.state === 'failure').map(workflow => required[workflow.path] ?? workflow.path)
            throw new Error(`${failed.join(', ')} did not pass on ${sha}; nothing is published.`)
        }

        if (result.state === 'success') {
            log(`Every required workflow passed on ${sha}.`)
            return result
        }

        if (now() + interval * 1000 > until) {
            const pending = result.workflows.filter(workflow => workflow.state === 'pending').map(workflow => required[workflow.path] ?? workflow.path)
            throw new Error(`${pending.join(', ')} had not passed on ${sha} after ${deadline} s; nothing is published.`)
        }

        await sleep(interval * 1000)
    }
}

export function parseArguments(argv) {
    const opts = {}

    for (const argument of argv) {
        const match = /^--([a-z]+)=(.*)$/.exec(argument)

        if (match === null) {
            throw new Error(`Unknown argument ${argument}. Usage: release-gate.mjs --sha=<commit> --repo=<owner/name>`)
        }

        opts[match[1]] = match[2]
    }

    if (!/^[0-9a-f]{40}$/.test(opts.sha ?? '')) {
        throw new Error('--sha must be a full 40 character commit SHA.')
    }

    if (!/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/.test(opts.repo ?? '')) {
        throw new Error('--repo must be owner/name.')
    }

    return { sha: opts.sha, repo: opts.repo }
}

export async function main(argv, env = process.env) {
    const { sha, repo } = parseArguments(argv)
    const token = env.GH_TOKEN

    if (token === undefined || token === '') {
        throw new Error('GH_TOKEN is not set.')
    }

    await waitForGate({ repo, sha, token })
}

if (process.argv[1] !== undefined && import.meta.url === pathToFileURL(process.argv[1]).href) {
    try {
        await main(process.argv.slice(2))
    } catch (error) {
        console.error(process.env.GITHUB_ACTIONS ? `::error::${error.message}` : error.message)
        process.exitCode = 1
    }
}
