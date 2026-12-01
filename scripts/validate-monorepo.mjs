#!/usr/bin/env node
// Structural checks over the monorepo, run by
// .github/workflows/monorepo-validate.yml: nothing under packages/
// references the demo's App\ namespace, and nothing the published demo
// (kinetis/vector-demo, the mirror of demo/) ships reaches into the
// monorepo around it. Versions are checked by
// scripts/validate-versions.mjs, in .github/workflows/versions.yml.
//
//     node scripts/validate-monorepo.mjs
import { spawnSync } from 'node:child_process'
import { readFile, readdir } from 'node:fs/promises'
import path from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'

const root = fileURLToPath(new URL('..', import.meta.url))

// Built or installed output, never source.
const SKIP = new Set(['node_modules', '.nuxt', '.output', 'dist', 'vendor'])

/** Every `App\` reference in the PHP sources, stubs and composer.json under dir, as "path:line". */
export async function appReferences(dir, base = dir) {
    const found = []

    for (const entry of await readdir(dir, { withFileTypes: true })) {
        const file = path.join(dir, entry.name)

        if (entry.isDirectory()) {
            if (!SKIP.has(entry.name)) {
                found.push(...await appReferences(file, base))
            }
        } else if (/\.(php|stub)$/.test(entry.name) || entry.name === 'composer.json') {
            const lines = (await readFile(file, 'utf8')).split('\n')

            lines.forEach((line, index) => {
                // App\ as a namespace root, written plainly (use App\X), fully
                // qualified (\App\X) or with its backslash escaped in a string
                // ("\\App\\X"): up to two backslashes before it, and before
                // those neither a word character nor another backslash; so
                // not the tail of Kinetis\App\ or MyApp\.
                if (/(^|[^\w\\])\\{0,2}App\\/.test(line)) {
                    found.push(`${path.relative(base, file).split(path.sep).join('/')}:${index + 1}`)
                }
            })
        }
    }

    return found
}

/** The directory the demo's mirror is split from. */
export const DEMO_DIR = 'demo'

/**
 * A reference out of the demo into the monorepo: a relative path up to
 * packages/, the monorepo's packages as the stack mounts them, a path
 * built onto packages/ in code, or a pnpm workspace dependency.
 */
const MONOREPO_REFERENCE = /\.\.\/packages\/|\/workspace\/packages\b|['"]\/packages\/|"workspace:/

/** Every line of `text` that references the monorepo, as "file:line". */
export function monorepoReferences(file, text) {
    return text.split('\n').flatMap((line, index) => (MONOREPO_REFERENCE.test(line) ? [`${file}:${index + 1}`] : []))
}

/**
 * The files the published demo ships, repo-relative: every file under
 * DEMO_DIR git tracks or would add, less what the demo's .gitattributes
 * marks export-ignore, which the mirror's archives leave out. git
 * answers both, so the attributes are read exactly as `git archive` and
 * GitHub's archives read them.
 */
export function shippedDemoFiles(repo, dir = DEMO_DIR) {
    const listed = spawnSync('git', ['ls-files', '-z', '--cached', '--others', '--exclude-standard', '--', dir], { cwd: repo, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 })

    if (listed.status !== 0) {
        throw new Error(`Could not list the files under ${dir}: ${listed.stderr.trim()}`)
    }

    const files = [...new Set(listed.stdout.split('\0').filter(file => file !== ''))]
    const attributes = spawnSync('git', ['check-attr', '-z', '--stdin', 'export-ignore'], { cwd: repo, encoding: 'utf8', input: files.join('\0'), maxBuffer: 64 * 1024 * 1024 })

    if (attributes.status !== 0) {
        throw new Error(`Could not read the export-ignore attributes under ${dir}: ${attributes.stderr.trim()}`)
    }

    // path, attribute, value, repeated
    const fields = attributes.stdout.split('\0')
    const ignored = new Set()

    for (let index = 0; index + 2 < fields.length; index += 3) {
        if (fields[index + 2] === 'set') {
            ignored.add(fields[index])
        }
    }

    return files.filter(file => !ignored.has(file)).sort()
}

async function main() {
    const problems = []

    for (const reference of await appReferences(path.join(root, 'packages'))) {
        problems.push(`packages/${reference} references App\\, the demo's namespace; nothing under packages/ may.`)
    }

    for (const file of shippedDemoFiles(root)) {
        let text

        try {
            text = await readFile(path.join(root, file), 'utf8')
        } catch {
            // listed by git but gone from the tree: nothing it ships
            continue
        }

        for (const reference of monorepoReferences(file, text)) {
            problems.push(`${reference} reaches into the monorepo, which the published demo (kinetis/vector-demo) does not have; mark the file export-ignore in ${DEMO_DIR}/.gitattributes if it is the monorepo's own.`)
        }
    }

    if (problems.length > 0) {
        for (const problem of problems) {
            console.error(process.env.GITHUB_ACTIONS === 'true' ? `::error::${problem}` : problem)
        }

        process.exitCode = 1

        return
    }

    console.log('No App\\ reference under packages/, and nothing the published demo ships reaches into the monorepo.')
}

if (process.argv[1] !== undefined && import.meta.url === pathToFileURL(process.argv[1]).href) {
    main().catch((error) => {
        console.error(error.message)
        process.exitCode = 1
    })
}
