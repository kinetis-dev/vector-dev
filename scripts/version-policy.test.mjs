// node --test scripts/*.test.mjs; the one version policy every release tool shares.
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { BUMP_COMPONENTS, TEST_ONLY_DEV_DEPENDENCIES, allowedNextVersions, highestVersion, nextVersion, parseVersion, transitionProblem, versionProblem } from './version-policy.mjs'

test('a version is canonical X.Y.Z, each component without a leading zero and at most nine digits', () => {
    assert.deepEqual(parseVersion('0.9.0'), { major: 0, minor: 9, patch: 0 })
    assert.deepEqual(parseVersion('0.10.123'), { major: 0, minor: 10, patch: 123 })
    assert.deepEqual(parseVersion('999999999.999999999.999999999'), { major: 999999999, minor: 999999999, patch: 999999999 })

    for (const malformed of ['01.0.0', '0.01.0', '0.0.00', '0.9', '0.9.0.1', 'v0.9.0', '0.9.0-rc.1', '0.9.0+build', ' 0.9.0', '0.9.0 ', '0.9.0\n', '1234567890.0.0', '0.-1.0', '', null, undefined, 9]) {
        assert.equal(parseVersion(malformed), null, JSON.stringify(malformed))
    }
})

test('every major line is open: a version only has to parse', () => {
    assert.equal(versionProblem('0.9.0'), null)
    assert.equal(versionProblem('1.0.0'), null)
    assert.equal(versionProblem('2.3.4'), null)
    assert.match(versionProblem('0.9'), /not a canonical X\.Y\.Z version/)
})

test('a move is exactly one step: the next patch, the next minor or the next major', () => {
    assert.deepEqual(BUMP_COMPONENTS, ['patch', 'minor', 'major'])
    assert.equal(nextVersion('0.9.0', 'patch'), '0.9.1')
    assert.equal(nextVersion('0.9.4', 'minor'), '0.10.0')
    assert.equal(nextVersion('0.23.2', 'major'), '1.0.0')
    assert.equal(nextVersion('1.4.2', 'major'), '2.0.0')
    assert.deepEqual(allowedNextVersions('0.9.4'), ['0.9.5', '0.10.0', '1.0.0'])
    assert.deepEqual(allowedNextVersions('1.0.0'), ['1.0.1', '1.1.0', '2.0.0'])
    assert.deepEqual(allowedNextVersions('0.9'), [])
    assert.throws(() => nextVersion('0.9.0', 'epoch'), /Unknown bump component "epoch": expected patch, minor, major/)
    assert.throws(() => nextVersion('0.9', 'patch'), /Not a canonical X\.Y\.Z version/)

    assert.equal(transitionProblem('0.9.0', '0.9.1'), null)
    assert.equal(transitionProblem('0.9.4', '0.10.0'), null)
    assert.equal(transitionProblem('0.23.2', '1.0.0'), null)
    assert.equal(transitionProblem('1.4.2', '2.0.0'), null)
    assert.equal(transitionProblem('1.0.0', '1.0.1'), null)
    assert.equal(transitionProblem('1.0.0', '1.1.0'), null)
})

test('anything else is refused, and says why', () => {
    assert.match(transitionProblem('0.9.0', '0.9.2'), /jumped from 0\.9\.0 to 0\.9\.2; the only steps allowed are 0\.9\.1, 0\.10\.0, 1\.0\.0/)
    assert.match(transitionProblem('0.9.0', '0.11.0'), /jumped/)
    assert.match(transitionProblem('0.9.4', '0.10.1'), /jumped/)
    assert.match(transitionProblem('0.9.0', '0.9.0'), /unchanged/)
    assert.match(transitionProblem('0.9.1', '0.9.0'), /lower than 0\.9\.1/)
    assert.match(transitionProblem('0.10.0', '0.9.9'), /lower than 0\.10\.0/)
    assert.match(transitionProblem('0.23.2', '1.0.1'), /jumped from 0\.23\.2 to 1\.0\.1; the only steps allowed are 0\.23\.3, 0\.24\.0, 1\.0\.0/)
    assert.match(transitionProblem('0.23.2', '1.1.0'), /jumped from 0\.23\.2 to 1\.1\.0/)
    assert.match(transitionProblem('0.23.2', '2.0.0'), /jumped from 0\.23\.2 to 2\.0\.0/)
    assert.match(transitionProblem('1.4.2', '2.1.0'), /jumped/)
    assert.match(transitionProblem('1.0.0', '0.24.0'), /lower than 1\.0\.0/)
    assert.match(transitionProblem('2.0.0', '1.9.9'), /lower than 2\.0\.0/)
    assert.match(transitionProblem('0.9', '0.9.1'), /previous version '0\.9' is not a canonical/)
    assert.match(transitionProblem('0.9.0', '0.9.01'), /not a canonical/)
})

test('the highest version compares numerically and ignores what does not parse', () => {
    assert.equal(highestVersion(['0.9.5', '0.10.0', '0.2.0']), '0.10.0')
    assert.equal(highestVersion(['0.9.0', 'nightly', '0.9.10', '0.9.9']), '0.9.10')
    assert.equal(highestVersion(['0.23.2', '1.0.0', '0.99.0']), '1.0.0')
    assert.equal(highestVersion([]), null)
    assert.equal(highestVersion(['latest']), null)
})

/** The patterns under the named group in .github/dependabot.yml, read line by line. */
function dependabotGroup(yaml, group) {
    const lines = yaml.split(/\r?\n/)
    const start = lines.findIndex(line => line.trim() === `${group}:`)

    assert.notEqual(start, -1, `.github/dependabot.yml has no ${group} group`)
    assert.equal(lines[start + 1].trim(), 'patterns:')

    const patterns = []

    for (const line of lines.slice(start + 2)) {
        const match = /^\s*-\s*"([^"]+)"\s*$/.exec(line)

        if (match === null) {
            break
        }

        patterns.push(match[1])
    }

    return patterns
}

test("the test-only devDependencies are exactly dependabot's test-tooling group", () => {
    const yaml = readFileSync(new URL('../.github/dependabot.yml', import.meta.url), 'utf8')

    assert.deepEqual([...dependabotGroup(yaml, 'test-tooling')].sort(), [...TEST_ONLY_DEV_DEPENDENCIES].sort())
    assert.deepEqual(TEST_ONLY_DEV_DEPENDENCIES, ['happy-dom', 'vitest', '@vue/test-utils', '@nuxt/test-utils', '@types/node', 'vue-tsc'])
})
