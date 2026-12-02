// node --test scripts/*.test.mjs; the monorepo checks on fixtures.
import assert from 'node:assert/strict'
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import path from 'node:path'
import { after, before, test } from 'node:test'
import { execFileSync, spawnSync } from 'node:child_process'
import { appReferences, monorepoReferences, shippedDemoFiles } from './validate-monorepo.mjs'

let dir

before(async () => {
    dir = await mkdtemp(path.join(tmpdir(), 'vector-validate-'))
    await mkdir(path.join(dir, 'vector/src'), { recursive: true })
    await mkdir(path.join(dir, 'vector/resources/migrations'), { recursive: true })
    await mkdir(path.join(dir, 'vector-ui/node_modules/x'), { recursive: true })
    await writeFile(path.join(dir, 'vector/src/Clean.php'), '<?php\nnamespace Kinetis\\Vector;\nuse Kinetis\\App\\Thing;\nclass MyApp\\Clean {}\n')
    await writeFile(path.join(dir, 'vector/src/Leak.php'), '<?php\nnamespace Kinetis\\Vector;\n\nuse App\\Domain\\Product;\n')
    await writeFile(path.join(dir, 'vector/resources/migrations/x.mysql.stub'), "<?php\n$class = 'App\\\\Migration';\n")
    await writeFile(path.join(dir, 'vector/composer.json'), '{"autoload":{"psr-4":{"Kinetis\\\\Vector\\\\":"src/"}}}')
    // installed output is not the package's own
    await writeFile(path.join(dir, 'vector-ui/node_modules/x/a.php'), '<?php use App\\X;\n')
})

after(() => rm(dir, { recursive: true, force: true }))

/** appReferences over one file written to its own directory. */
async function referencesIn(name, contents) {
    const own = await mkdtemp(path.join(tmpdir(), 'vector-validate-one-'))

    try {
        await writeFile(path.join(own, name), contents)

        return await appReferences(own)
    } finally {
        await rm(own, { recursive: true, force: true })
    }
}

test('a fully qualified App\\ is a reference', async () => {
    assert.deepEqual(await referencesIn('Use.php', '<?php\nuse \\App\\X;\n'), ['Use.php:2'])
    assert.deepEqual(await referencesIn('Class.php', '<?php\n$class = \\App\\Foo::class;\n'), ['Class.php:2'])
    assert.deepEqual(await referencesIn('New.php', '<?php\n$product = new \\App\\Domain\\Product();\n'), ['New.php:2'])
    // a fully qualified name inside a double-quoted string, its backslashes escaped
    assert.deepEqual(await referencesIn('String.php', '<?php\n$class = "\\\\App\\\\Foo";\n'), ['String.php:2'])
})

test('an App\\ autoload root in composer.json is a reference', async () => {
    const composer = JSON.stringify({ autoload: { 'psr-4': { 'App\\': 'src/' } } }, null, 4)

    assert.deepEqual(await referencesIn('composer.json', composer), ['composer.json:4'])
})

test('App inside another name is not a reference', async () => {
    assert.deepEqual(await referencesIn('Other.php', '<?php\nuse Kinetis\\App\\Thing;\nuse \\Kinetis\\App\\Thing;\nclass MyApp\\Clean {}\n$s = "Kinetis\\\\App\\\\Thing";\n'), [])
})

test('App\\ references in PHP sources and stubs, not in built output', async () => {
    assert.deepEqual((await appReferences(dir)).sort(), ['vector/resources/migrations/x.mysql.stub:2', 'vector/src/Leak.php:4'])
})

test('a reference out of the demo into the monorepo is found, on its line', () => {
    assert.deepEqual(monorepoReferences('demo/backend/phpstan.neon', 'paths:\n    - src\n    - ../../packages/vector/src\n'), ['demo/backend/phpstan.neon:3'])
    assert.deepEqual(monorepoReferences('demo/docker-compose.yml', 'volumes:\n  - node_modules_ui:/workspace/packages/vector-ui/node_modules\n'), ['demo/docker-compose.yml:2'])
    assert.deepEqual(monorepoReferences('demo/backend/tests/T.php', "file_get_contents(dirname(__DIR__, 4) . '/packages/vector-ui/package.json');\n"), ['demo/backend/tests/T.php:1'])
    assert.deepEqual(monorepoReferences('demo/frontend/package.json', '{\n  "dependencies": {\n    "@kinetis/vector-ui": "workspace:*"\n  }\n}\n'), ['demo/frontend/package.json:3'])
})

test("the demo's own paths and prose are not references", () => {
    const own = [
        "dirname(__DIR__, 2) . '/vendor/kinetis/vector/resources/schema/descriptor.schema.json'",
        'root /workspace/demo/backend/public;',
        '"@kinetis/vector-ui": "0.20.1",',
        'Vector is developed in the kinetis-dev/vector-dev monorepo, under packages/vector.',
        "dir: '../../backend/public/vector-extensions'",
    ].join('\n')
    assert.deepEqual(monorepoReferences('demo/README.md', own), [])
})

const hasGit = spawnSync('git', ['--version']).status === 0

test('the shipped demo is what git tracks under demo/, less what its .gitattributes export-ignores', { skip: !hasGit && 'git is not installed' }, async () => {
    const repo = await mkdtemp(path.join(tmpdir(), 'vector-validate-demo-'))

    try {
        const files = {
            'demo/.gitattributes': '/e2e export-ignore\n/e2e/** export-ignore\n/backend/composer.monorepo.json export-ignore\n',
            'demo/backend/composer.json': '{}',
            'demo/backend/composer.monorepo.json': '{}',
            'demo/e2e/tests/a.spec.ts': '',
            'demo/frontend/package.json': '{}',
            'demo/untracked.md': '',
            'packages/vector/composer.json': '{}',
        }

        for (const [file, contents] of Object.entries(files)) {
            await mkdir(path.dirname(path.join(repo, file)), { recursive: true })
            await writeFile(path.join(repo, file), contents)
        }

        execFileSync('git', ['init', '--quiet'], { cwd: repo })
        execFileSync('git', ['add', '--', '.', ':!demo/untracked.md'], { cwd: repo })

        assert.deepEqual(shippedDemoFiles(repo), ['demo/.gitattributes', 'demo/backend/composer.json', 'demo/frontend/package.json', 'demo/untracked.md'])
    } finally {
        await rm(repo, { recursive: true, force: true })
    }
})

test("this repository's published demo reaches nothing outside demo/", { skip: !hasGit && 'git is not installed' }, async () => {
    const root = new URL('..', import.meta.url).pathname
    const found = []

    for (const file of shippedDemoFiles(root)) {
        let text

        try {
            text = await readFile(path.join(root, file), 'utf8')
        } catch {
            continue
        }

        found.push(...monorepoReferences(file, text))
    }

    assert.deepEqual(found, [])
    assert.ok(shippedDemoFiles(root).includes('demo/backend/composer.json'))
    assert.ok(!shippedDemoFiles(root).some(file => file.startsWith('demo/e2e/')), 'the end-to-end suite is not shipped')
})
