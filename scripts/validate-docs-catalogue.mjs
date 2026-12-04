#!/usr/bin/env node
// Checks docs/_extra/catalogue.json, the list of documentation pages the
// Kinetis documentation server reads at each package's monorepo tag
// (docs/releasing.md, "Monorepo tags and the docs catalogue"), against
// the pages under docs/ and the Composer products in
// packages.manifest.json. Run by the docs job in .github/workflows/ci.yml.
//
//     node scripts/validate-docs-catalogue.mjs
import { readFileSync, readdirSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'

const root = fileURLToPath(new URL('..', import.meta.url))

export const CATALOGUE_FILE = 'docs/_extra/catalogue.json'

/**
 * Top-level directories of docs/ that hold no pages: the build output,
 * files copied verbatim, static assets, the URL baseline and its checker
 * (conf.py's exclude_patterns, html_extra_path and html_static_path).
 */
const NOT_PAGES = new Set(['_build', '_extra', '_static', 'baseline', 'tools'])

const FIELDS = ['path', 'title', 'description', 'package']

/** A string with something in it besides whitespace. */
const filled = value => typeof value === 'string' && value.trim() !== ''

/** Every Sphinx page under `docs`: each .md file, relative to it, with / separators, sorted. */
export function docsPages(docs) {
    const walk = (dir, rel) => readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
        if (entry.name.startsWith('.')) {
            return []
        }

        const name = rel === '' ? entry.name : `${rel}/${entry.name}`

        if (entry.isDirectory()) {
            return rel === '' && NOT_PAGES.has(entry.name) ? [] : walk(path.join(dir, entry.name), name)
        }

        return entry.name.endsWith('.md') ? [name] : []
    })

    return walk(docs, '').sort()
}

/**
 * The Composer names in a parsed packages.manifest.json: every product but
 * the npm one, which owns no page (an application gets the UI through the
 * release kinetis/vector pins, so kinetis/vector's version decides it).
 */
export function composerNames(manifest) {
    return Object.values(manifest.packages).map(entry => entry.name).filter(name => !name.startsWith('@'))
}

/** A page's title: its first `# ` heading, or null without one. */
export function pageTitle(markdown) {
    const heading = markdown.split(/\r?\n/).find(line => line.startsWith('# '))

    return heading === undefined ? null : heading.slice(2).trim()
}

/**
 * Every problem with `catalogue` (parsed JSON) against the `pages` under
 * docs/, the Composer `packages` that may own one and, when given, each
 * page's `titles` (path to first heading); empty when it is sound.
 */
export function catalogueProblems(catalogue, { pages, packages, titles = {} }) {
    const problems = []

    if (catalogue === null || typeof catalogue !== 'object' || Array.isArray(catalogue)) {
        return ['The catalogue is not a JSON object.']
    }

    if (catalogue.version !== 1) {
        problems.push(`"version" is ${JSON.stringify(catalogue.version)}, not 1.`)
    }

    if (!Array.isArray(catalogue.pages)) {
        return [...problems, '"pages" is not a list.']
    }

    const seen = new Set()

    catalogue.pages.forEach((entry, index) => {
        const where = `pages[${index}]${filled(entry?.path) ? ` (${entry.path})` : ''}`

        if (entry === null || typeof entry !== 'object' || Array.isArray(entry)) {
            problems.push(`${where} is not an object.`)

            return
        }

        for (const field of FIELDS) {
            if (!filled(entry[field])) {
                problems.push(`${where} has no ${field}, or an empty one.`)
            }
        }

        for (const field of Object.keys(entry).filter(field => !FIELDS.includes(field))) {
            problems.push(`${where} has an unknown field "${field}".`)
        }

        if (filled(entry.path)) {
            if (seen.has(entry.path)) {
                problems.push(`${where} is listed more than once.`)
            }

            seen.add(entry.path)

            if (!pages.includes(entry.path)) {
                problems.push(`${where} names no page under docs/.`)
            } else if (filled(entry.title) && Object.hasOwn(titles, entry.path) && titles[entry.path] !== entry.title) {
                problems.push(`${where} is titled "${entry.title}", but the page's first heading is ${JSON.stringify(titles[entry.path])}.`)
            }
        }

        if (filled(entry.package) && !packages.includes(entry.package)) {
            problems.push(`${where} is owned by "${entry.package}", which is not a Composer product in packages.manifest.json (${packages.join(', ')}).`)
        }
    })

    for (const page of pages.filter(page => !seen.has(page))) {
        problems.push(`docs/${page} is not in the catalogue; add an entry for it.`)
    }

    return problems
}

export function main(repo = root) {
    const pages = docsPages(path.join(repo, 'docs'))
    const titles = Object.fromEntries(pages.map(page => [page, pageTitle(readFileSync(path.join(repo, 'docs', page), 'utf8'))]))
    const packages = composerNames(JSON.parse(readFileSync(path.join(repo, 'packages.manifest.json'), 'utf8')))
    let catalogue

    try {
        catalogue = JSON.parse(readFileSync(path.join(repo, CATALOGUE_FILE), 'utf8'))
    } catch (error) {
        return [`${CATALOGUE_FILE} cannot be read as JSON: ${error.message}`]
    }

    return catalogueProblems(catalogue, { pages, packages, titles })
}

if (process.argv[1] !== undefined && import.meta.url === pathToFileURL(process.argv[1]).href) {
    const problems = main()

    if (problems.length > 0) {
        for (const problem of problems) {
            console.error(process.env.GITHUB_ACTIONS ? `::error file=${CATALOGUE_FILE}::${problem}` : problem)
        }

        process.exitCode = 1
    } else {
        console.log(`${CATALOGUE_FILE} lists every page under docs/ (${docsPages(path.join(root, 'docs')).length}).`)
    }
}
