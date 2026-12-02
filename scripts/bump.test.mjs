// node --test scripts/*.test.mjs — scripts/bump.mjs on a scratch tree.
import assert from 'node:assert/strict'
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import path from 'node:path'
import { test } from 'node:test'
import { bump, releaseChangelog, setDependency, setLockSpecifier, setPackageVersion, setPinVersion, setRequirement } from './bump.mjs'
import { checkConsistency, checkHistory, parseManifest, treeReader } from './validate-versions.mjs'

const changelog = name => `# Changelog

All notable changes to \`${name}\` are documented in this file.

## [Unreleased]

### Fixed

- A fix.

## [0.9.0] - 2026-10-18

### Added

- Everything.
`

const packageJson = `{
    "name": "@kinetis/vector-ui",
    "version": "0.9.0",
    "description": "The UI.",
    "devDependencies": {
        "nuxt": "^4.5.2"
    }
}
`

const pinJson = '{"package":"@kinetis/vector-ui","version":"0.9.0"}\n'

const manifestJson = `${JSON.stringify({
    packages: {
        'vector': { name: 'kinetis/vector', path: 'packages/vector', version: '0.9.0' },
        'vector-ui': { name: '@kinetis/vector-ui', path: 'packages/vector-ui', version: '0.9.0' },
    },
}, null, 4)}\n`

function scratch(manifest = manifestJson, extra = {}) {
    const repo = mkdtempSync(path.join(tmpdir(), 'vector-bump-test-'))
    const files = {
        'packages.manifest.json': manifest,
        'packages/vector/composer.json': '{\n    "name": "kinetis/vector"\n}\n',
        'packages/vector/CHANGELOG.md': changelog('kinetis/vector'),
        'packages/vector/resources/ui.json': pinJson,
        'packages/vector-ui/package.json': packageJson,
        'packages/vector-ui/CHANGELOG.md': changelog('@kinetis/vector-ui'),
        ...extra,
    }

    for (const [file, contents] of Object.entries(files)) {
        mkdirSync(path.dirname(path.join(repo, file)), { recursive: true })
        writeFileSync(path.join(repo, file), contents)
    }

    const read = file => readFileSync(path.join(repo, file), 'utf8')

    return { repo, read, done: () => rmSync(repo, { recursive: true, force: true }) }
}

test('bump vector-ui patch: the manifest, package.json, the CHANGELOG and kinetis/vector\'s pin, and the checks accept the result', () => {
    const { repo, read, done } = scratch()

    try {
        const old = parseManifest(read('packages.manifest.json'))
        assert.deepEqual(bump(repo, 'vector-ui', 'patch', { date: '2026-10-19' }), {
            from: '0.9.0',
            to: '0.9.1',
            files: ['packages.manifest.json', 'packages/vector-ui/package.json', 'packages/vector-ui/CHANGELOG.md', 'packages/vector/resources/ui.json'],
            alsoBump: [],
            notes: [],
        })

        // The pin moves with vector-ui, its formatting kept.
        assert.equal(read('packages/vector/resources/ui.json'), '{"package":"@kinetis/vector-ui","version":"0.9.1"}\n')

        assert.equal(read('packages.manifest.json'), manifestJson.replace(/("path": "packages\/vector-ui",\n\s+"version": )"0\.9\.0"/, '$1"0.9.1"'))
        // Only the version moved; the rest of package.json is byte for byte as it was.
        assert.equal(read('packages/vector-ui/package.json'), packageJson.replace('"version": "0.9.0"', '"version": "0.9.1"'))
        assert.match(read('packages/vector-ui/CHANGELOG.md'), /\n## \[Unreleased\]\n\n## \[0\.9\.1\] - 2026-10-19\n\n### Fixed\n\n- A fix\.\n\n## \[0\.9\.0\] - 2026-10-18\n/)
        // vector untouched.
        assert.equal(read('packages/vector/CHANGELOG.md'), changelog('kinetis/vector'))

        // Round trip: what bump wrote is what the versions check accepts.
        const now = parseManifest(read('packages.manifest.json'))
        assert.deepEqual(checkConsistency(now, treeReader(repo)), [])
        assert.deepEqual(checkHistory(old, now, { 'vector-ui': ['packages/vector-ui/CHANGELOG.md', 'packages/vector-ui/package.json'] }), [])
    } finally {
        done()
    }
})

test('bump vector minor: no package.json to write, and composer.json gets no version', () => {
    const { repo, read, done } = scratch()

    try {
        assert.deepEqual(bump(repo, 'vector', 'minor', { date: '2026-10-19' }).files, ['packages.manifest.json', 'packages/vector/CHANGELOG.md'])
        assert.equal(parseManifest(read('packages.manifest.json')).packages.vector.version, '0.10.0')
        assert.equal(read('packages/vector/composer.json'), '{\n    "name": "kinetis/vector"\n}\n')
        assert.equal(read('packages/vector/resources/ui.json'), pinJson, 'bumping kinetis/vector leaves the pin alone')
        assert.match(read('packages/vector/CHANGELOG.md'), /## \[Unreleased\]\n\n## \[0\.10\.0\] - 2026-10-19\n/)
        assert.deepEqual(checkConsistency(parseManifest(read('packages.manifest.json')), treeReader(repo)), [])
    } finally {
        done()
    }
})

test('a refused bump writes nothing', () => {
    const { repo, read, done } = scratch()

    try {
        writeFileSync(path.join(repo, 'packages/vector-ui/CHANGELOG.md'), '# Changelog\n\n## [Unreleased]\n\n## [0.9.0] - 2026-10-18\n\n- x\n')
        assert.throws(() => bump(repo, 'vector-ui', 'patch'), /"## \[Unreleased\]" section is empty/)
        assert.equal(read('packages.manifest.json'), manifestJson)
        assert.equal(read('packages/vector-ui/package.json'), packageJson)

        assert.throws(() => bump(repo, 'vector-uix', 'patch'), /has no product "vector-uix"; expected one of vector, vector-ui/)
        assert.throws(() => bump(repo, 'vector', 'epoch'), /Unknown bump component "epoch"/)
        assert.throws(() => bump(repo, 'vector', 'patch', { date: '19/10/2026' }), /is not YYYY-MM-DD/)
        assert.equal(read('packages.manifest.json'), manifestJson)

        // No pin to move: refused before anything is written.
        rmSync(path.join(repo, 'packages/vector/resources/ui.json'))
        writeFileSync(path.join(repo, 'packages/vector-ui/CHANGELOG.md'), changelog('@kinetis/vector-ui'))
        assert.throws(() => bump(repo, 'vector-ui', 'patch'), /ENOENT/)
        assert.equal(read('packages.manifest.json'), manifestJson)
        assert.equal(read('packages/vector-ui/package.json'), packageJson)
        assert.equal(read('packages/vector-ui/CHANGELOG.md'), changelog('@kinetis/vector-ui'))
    } finally {
        done()
    }
})

test('the CHANGELOG and package.json edits on their own', () => {
    assert.throws(() => releaseChangelog('# Changelog\n\n## [0.9.0]\n\n- x\n', '0.9.1', '2026-10-19'), /has no "## \[Unreleased\]" section/)
    // An Unreleased section holding only link references is still empty.
    assert.throws(() => releaseChangelog('## [Unreleased]\n\n[0.9.0]: https://example.com\n', '0.9.1', '2026-10-19'), /is empty/)
    assert.equal(releaseChangelog('## [Unreleased]\n\n- x\n', '0.9.1', '2026-10-19'), '## [Unreleased]\n\n## [0.9.1] - 2026-10-19\n\n- x\n')
    assert.throws(() => setPackageVersion('{"name":"x"}', '0.9.1'), /has no "version"/)
    assert.throws(() => setPackageVersion('{\n    "engines": {\n        "version": "1"\n    },\n    "version": "0.9.0"\n}', '0.9.1'), /not its top-level version/)
    assert.equal(setPinVersion('{"package":"@kinetis/vector-ui","version":"0.9.0"}\n', '0.10.0'), '{"package":"@kinetis/vector-ui","version":"0.10.0"}\n')
    assert.throws(() => setPinVersion('{"package":"@kinetis/vector-ui"}', '0.9.1'), /has no "version" to move/)
})

test('bumping an included product names the product that includes it, and leaves that one alone', () => {
    const { repo, read, done } = scratch()

    try {
        const withIncludes = manifestJson.replace('"path": "packages/vector",', '"path": "packages/vector",\n            "includes": [\n                "packages/vector-ui"\n            ],')
        writeFileSync(path.join(repo, 'packages.manifest.json'), withIncludes)

        assert.deepEqual(bump(repo, 'vector-ui', 'patch', { date: '2026-10-19' }).alsoBump, ['vector'])
        const after = parseManifest(read('packages.manifest.json'))
        assert.equal(after.packages.vector.version, '0.9.0', 'kinetis/vector is not bumped for you')
        assert.deepEqual(after.packages.vector.includes, ['packages/vector-ui'], 'includes survives the rewrite')
        assert.equal(read('packages.manifest.json'), withIncludes.replace(/("path": "packages\/vector-ui",\n\s+"version": )"0\.9\.0"/, '$1"0.9.1"'))

        // Bumping the including product itself names nothing else.
        assert.deepEqual(bump(repo, 'vector', 'patch', { date: '2026-10-19' }).alsoBump, [])
    } finally {
        done()
    }
})

test('bump a Composer product of its own, kinetis/vector-addon: its manifest entry and CHANGELOG only', () => {
    const manifest = `${JSON.stringify({
        packages: {
            ...JSON.parse(manifestJson).packages,
            'vector-addon': { name: 'kinetis/vector-addon', path: 'packages/vector-addon', version: '0.1.0' },
        },
    }, null, 4)}\n`
    const { repo, read, done } = scratch(manifest, {
        'packages/vector-addon/composer.json': '{\n    "name": "kinetis/vector-addon"\n}\n',
        'packages/vector-addon/CHANGELOG.md': changelog('kinetis/vector-addon'),
    })

    try {
        const result = bump(repo, 'vector-addon', 'patch', { date: '2026-11-02' })
        assert.deepEqual(result, { from: '0.1.0', to: '0.1.1', files: ['packages.manifest.json', 'packages/vector-addon/CHANGELOG.md'], alsoBump: [], notes: [] })
        const after = parseManifest(read('packages.manifest.json'))
        assert.deepEqual(Object.fromEntries(Object.entries(after.packages).map(([key, entry]) => [key, entry.version])), { 'vector': '0.9.0', 'vector-ui': '0.9.0', 'vector-addon': '0.1.1' })
        assert.equal(read('packages/vector/resources/ui.json'), pinJson, 'only a vector-ui bump moves the pin')
        assert.match(read('packages/vector-addon/CHANGELOG.md'), /## \[Unreleased\]\n\n## \[0\.1\.1\] - 2026-11-02\n/)
        assert.deepEqual(checkConsistency(after, treeReader(repo)), [])
    } finally {
        done()
    }
})

/** The demo's files, requiring the scratch tree's packages at these versions. */
const demoFiles = ({ vector = '0.9.0', ai = '0.3.0', ui = '0.9.0' } = {}) => {
    const shipped = {
        name: 'kinetis/vector-demo',
        require: { 'php': '>=8.4 <8.6', 'kinetis/vector': vector, 'kinetis/vector-ai': ai },
        scripts: { phpstan: 'phpstan analyse' },
    }
    const monorepo = {
        ...shipped,
        require: { ...shipped.require, 'kinetis/vector': `dev-main as ${vector.replace(/\.\d+$/, '.0')}`, 'kinetis/vector-ai': `dev-main as ${ai.replace(/\.\d+$/, '.0')}` },
        scripts: { phpstan: 'phpstan analyse --configuration=phpstan.monorepo.neon' },
        repositories: [{ type: 'path', url: '../../packages/vector' }],
    }

    return {
        'packages/vector-ai/composer.json': '{\n    "name": "kinetis/vector-ai"\n}\n',
        'packages/vector-ai/CHANGELOG.md': changelog('kinetis/vector-ai').replace('[0.9.0]', `[${ai}]`),
        'demo/composer.json': '{\n    "name": "kinetis/vector-demo"\n}\n',
        'demo/CHANGELOG.md': changelog('kinetis/vector-demo').replace('[0.9.0]', '[0.1.0]'),
        'demo/backend/composer.json': `${JSON.stringify(shipped, null, 4)}\n`,
        'demo/backend/composer.monorepo.json': `${JSON.stringify(monorepo, null, 4)}\n`,
        'demo/frontend/package.json': `${JSON.stringify({ name: 'frontend', dependencies: { '@kinetis/vector-ui': ui, 'nuxt': '^4.6.4' } }, null, 4)}\n`,
        'pnpm-lock.yaml': `lockfileVersion: '9.0'\n\nimporters:\n\n  .:\n    devDependencies:\n      eslint:\n        specifier: ^10.15.0\n        version: 10.15.0\n\n  demo/frontend:\n    dependencies:\n      '@kinetis/vector-ui':\n        specifier: ${ui}\n        version: link:../../packages/vector-ui\n      nuxt:\n        specifier: ^4.6.4\n        version: 4.6.4\n\n  packages/vector-ui:\n    dependencies:\n      '@kinetis/vector-ui':\n        specifier: 0.0.1\n        version: 0.0.1\n`,
    }
}

const withDemo = `${JSON.stringify({
    packages: {
        'vector': { name: 'kinetis/vector', path: 'packages/vector', includes: ['packages/vector-ui'], version: '0.9.0' },
        'vector-ui': { name: '@kinetis/vector-ui', path: 'packages/vector-ui', version: '0.9.0' },
        'vector-ai': { name: 'kinetis/vector-ai', path: 'packages/vector-ai', version: '0.3.0' },
        'vector-demo': { name: 'kinetis/vector-demo', path: 'demo', includes: ['packages/vector', 'packages/vector-ai', 'packages/vector-ui'], version: '0.1.0' },
    },
}, null, 4)}\n`

test('the demo starts consistent in the scratch tree', () => {
    const { repo, read, done } = scratch(withDemo, demoFiles())

    try {
        assert.deepEqual(checkConsistency(parseManifest(read('packages.manifest.json')), treeReader(repo)), [])
    } finally {
        done()
    }
})

test('bump vector patch: the demo requires exactly the new version; the monorepo alias stays on the minor', () => {
    const { repo, read, done } = scratch(withDemo, demoFiles())

    try {
        const result = bump(repo, 'vector', 'patch', { date: '2026-12-01' })
        assert.deepEqual(result.files, ['packages.manifest.json', 'packages/vector/CHANGELOG.md', 'demo/backend/composer.json'])
        assert.deepEqual(result.alsoBump, ['vector-demo'])
        assert.deepEqual(result.notes, [])
        assert.equal(JSON.parse(read('demo/backend/composer.json')).require['kinetis/vector'], '0.9.1')
        assert.equal(JSON.parse(read('demo/backend/composer.json')).require['kinetis/vector-ai'], '0.3.0', 'only the bumped package moves')
        assert.equal(read('demo/backend/composer.monorepo.json'), demoFiles()['demo/backend/composer.monorepo.json'])
        assert.deepEqual(checkConsistency(parseManifest(read('packages.manifest.json')), treeReader(repo)), [])
    } finally {
        done()
    }
})

test("bump vector-ai minor: the demo's exact requirement and its monorepo alias move, and the lock update is printed", () => {
    const { repo, read, done } = scratch(withDemo, demoFiles())

    try {
        const result = bump(repo, 'vector-ai', 'minor', { date: '2026-12-01' })
        assert.deepEqual(result.files, ['packages.manifest.json', 'packages/vector-ai/CHANGELOG.md', 'demo/backend/composer.json', 'demo/backend/composer.monorepo.json'])
        assert.deepEqual(result.alsoBump, ['vector-demo'])
        assert.equal(JSON.parse(read('demo/backend/composer.json')).require['kinetis/vector-ai'], '0.4.0')
        assert.equal(JSON.parse(read('demo/backend/composer.monorepo.json')).require['kinetis/vector-ai'], 'dev-main as 0.4.0')
        assert.equal(JSON.parse(read('demo/backend/composer.monorepo.json')).require['kinetis/vector'], 'dev-main as 0.9.0')
        assert.equal(result.notes.length, 1)
        assert.match(result.notes[0], /demo\/backend\/composer\.monorepo\.json now requires kinetis\/vector-ai as "dev-main as 0\.4\.0".*composer update kinetis\/vector kinetis\/vector-ai$/)
        assert.deepEqual(checkConsistency(parseManifest(read('packages.manifest.json')), treeReader(repo)), [])
    } finally {
        done()
    }
})

test("bump vector major: 1.0.0 in the manifest, the CHANGELOG, the demo's exact requirement and its monorepo alias, and the checks accept it", () => {
    const { repo, read, done } = scratch(withDemo, demoFiles())

    try {
        const old = parseManifest(read('packages.manifest.json'))
        const result = bump(repo, 'vector', 'major', { date: '2026-12-02' })
        assert.equal(result.from, '0.9.0')
        assert.equal(result.to, '1.0.0')
        assert.deepEqual(result.files, ['packages.manifest.json', 'packages/vector/CHANGELOG.md', 'demo/backend/composer.json', 'demo/backend/composer.monorepo.json'])
        assert.deepEqual(result.alsoBump, ['vector-demo'])
        assert.match(read('packages/vector/CHANGELOG.md'), /## \[Unreleased\]\n\n## \[1\.0\.0\] - 2026-12-02\n/)
        assert.equal(JSON.parse(read('demo/backend/composer.json')).require['kinetis/vector'], '1.0.0')
        assert.equal(JSON.parse(read('demo/backend/composer.monorepo.json')).require['kinetis/vector'], 'dev-main as 1.0.0')
        assert.equal(JSON.parse(read('demo/backend/composer.monorepo.json')).require['kinetis/vector-ai'], 'dev-main as 0.3.0', 'only the bumped package moves')
        assert.match(result.notes[0], /now requires kinetis\/vector as "dev-main as 1\.0\.0"/)

        const now = parseManifest(read('packages.manifest.json'))
        assert.deepEqual(checkConsistency(now, treeReader(repo)), [])
        assert.deepEqual(checkHistory(old, now, { vector: ['packages/vector/CHANGELOG.md'], 'vector-demo': ['demo/backend/composer.json'] }), ['vector-demo: files under demo changed but its version is still 0.1.0 (demo/backend/composer.json); run node scripts/bump.mjs vector-demo <patch|minor|major>'])

        // And on from 1.0.0: the next major is 2.0.0, its alias 2.0.0 too.
        writeFileSync(path.join(repo, 'packages/vector/CHANGELOG.md'), changelog('kinetis/vector'))
        assert.equal(bump(repo, 'vector', 'major', { date: '2026-12-03' }).to, '2.0.0')
        assert.equal(JSON.parse(read('demo/backend/composer.monorepo.json')).require['kinetis/vector'], 'dev-main as 2.0.0')
    } finally {
        done()
    }
})

test("bump vector-ui major: the pin, the decoupled admin's dependency and its lock specifier all name 1.0.0", () => {
    const { repo, read, done } = scratch(withDemo, demoFiles())

    try {
        const result = bump(repo, 'vector-ui', 'major', { date: '2026-12-02' })
        assert.equal(result.to, '1.0.0')
        assert.deepEqual(result.alsoBump, ['vector', 'vector-demo'])
        assert.equal(read('packages/vector/resources/ui.json'), '{"package":"@kinetis/vector-ui","version":"1.0.0"}\n')
        assert.equal(JSON.parse(read('packages/vector-ui/package.json')).version, '1.0.0')
        assert.equal(JSON.parse(read('demo/frontend/package.json')).dependencies['@kinetis/vector-ui'], '1.0.0')
        assert.match(read('pnpm-lock.yaml'), /demo\/frontend:\n {4}dependencies:\n {6}'@kinetis\/vector-ui':\n {8}specifier: 1\.0\.0\n/)
        assert.deepEqual(checkConsistency(parseManifest(read('packages.manifest.json')), treeReader(repo)), [])
    } finally {
        done()
    }
})

test("bump vector-ui: the decoupled admin's dependency and its lock specifier move, nothing else in the lock", () => {
    const { repo, read, done } = scratch(withDemo, demoFiles())

    try {
        const lock = read('pnpm-lock.yaml')
        const result = bump(repo, 'vector-ui', 'patch', { date: '2026-12-01' })
        assert.deepEqual(result.files, ['packages.manifest.json', 'packages/vector-ui/package.json', 'packages/vector-ui/CHANGELOG.md', 'packages/vector/resources/ui.json', 'demo/frontend/package.json', 'pnpm-lock.yaml'])
        assert.deepEqual(result.alsoBump, ['vector', 'vector-demo'])
        assert.equal(JSON.parse(read('demo/frontend/package.json')).dependencies['@kinetis/vector-ui'], '0.9.1')
        assert.equal(read('pnpm-lock.yaml'), lock.replace('specifier: 0.9.0', 'specifier: 0.9.1'))
        assert.match(read('pnpm-lock.yaml'), /packages\/vector-ui:\n {4}dependencies:\n {6}'@kinetis\/vector-ui':\n {8}specifier: 0\.0\.1/, 'another importer keeps its own')
        assert.deepEqual(read('demo/backend/composer.json'), demoFiles()['demo/backend/composer.json'], 'the UI is not a Composer requirement')
        assert.deepEqual(checkConsistency(parseManifest(read('packages.manifest.json')), treeReader(repo)), [])
    } finally {
        done()
    }
})

test('bump vector-demo: its manifest entry and CHANGELOG only', () => {
    const { repo, done } = scratch(withDemo, demoFiles())

    try {
        assert.deepEqual(bump(repo, 'vector-demo', 'patch', { date: '2026-12-01' }), {
            from: '0.1.0', to: '0.1.1', files: ['packages.manifest.json', 'demo/CHANGELOG.md'], alsoBump: [], notes: [],
        })
    } finally {
        done()
    }
})

test('the demo rewrites keep formatting and refuse a file that does not hold the entry', () => {
    const composer = '{\n    "require": {\n        "kinetis/vector": "0.9.0",\n        "kinetis/vector-ai": "0.3.0"\n    }\n}\n'
    assert.equal(setRequirement(composer, 'kinetis/vector', '0.9.1'), composer.replace('"0.9.0"', '"0.9.1"'))
    assert.equal(setRequirement(composer, 'kinetis/vector-ai', '0.4.0'), composer.replace('"0.3.0"', '"0.4.0"'))
    assert.throws(() => setRequirement('{"require":{}}', 'kinetis/vector', '0.9.1', 'x/composer.json'), /x\/composer\.json does not require kinetis\/vector\./)
    assert.throws(() => setRequirement('{"suggest":{"kinetis/vector":"x"},"require":{"kinetis/vector":"0.9.0"}}', 'kinetis/vector', '0.9.1'), /not its requirement/)
    assert.throws(() => setDependency('{"dependencies":{}}', '@kinetis/vector-ui', '0.9.1', 'f/package.json'), /f\/package\.json does not depend on @kinetis\/vector-ui\./)
    assert.throws(() => setLockSpecifier(demoFiles()['pnpm-lock.yaml'], 'demo/other', '@kinetis/vector-ui', '0.9.1'), /has no specifier for @kinetis\/vector-ui in demo\/other/)
})
