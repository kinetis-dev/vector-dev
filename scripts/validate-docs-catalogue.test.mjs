// node --test scripts/*.test.mjs; the docs catalogue checks, on scratch
// docs trees and on this repository's own catalogue.
import assert from 'node:assert/strict'
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import path from 'node:path'
import { test } from 'node:test'
import { catalogueProblems, composerNames, docsPages, main, pageTitle } from './validate-docs-catalogue.mjs'

const packages = ['kinetis/vector', 'kinetis/vector-ai', 'kinetis/vector-demo']
const pages = ['ai.md', 'ai/setup.md', 'index.md']
const entry = (page, owner = 'kinetis/vector') => ({ path: page, title: `Title of ${page}`, description: `What ${page} covers.`, package: owner })
const sound = () => ({ version: 1, pages: [entry('ai.md', 'kinetis/vector-ai'), entry('ai/setup.md', 'kinetis/vector-ai'), entry('index.md')] })

test('a catalogue listing every page once, each owned by a Composer product, is sound', () => {
    assert.deepEqual(catalogueProblems(sound(), { pages, packages }), [])
})

test('a page missing from the catalogue fails', () => {
    const catalogue = sound()
    catalogue.pages.pop()
    assert.deepEqual(catalogueProblems(catalogue, { pages, packages }), ['docs/index.md is not in the catalogue; add an entry for it.'])
})

test('an entry naming no page fails', () => {
    const catalogue = sound()
    catalogue.pages.push(entry('gone.md'))
    assert.deepEqual(catalogueProblems(catalogue, { pages, packages }), ['pages[3] (gone.md) names no page under docs/.'])
})

test('a path listed twice fails', () => {
    const catalogue = sound()
    catalogue.pages.push(entry('index.md'))
    assert.deepEqual(catalogueProblems(catalogue, { pages, packages }), ['pages[3] (index.md) is listed more than once.'])
})

test('an empty or missing field fails', () => {
    for (const field of ['title', 'description', 'package']) {
        const catalogue = sound()
        catalogue.pages[2][field] = ' '
        assert.deepEqual(catalogueProblems(catalogue, { pages, packages }), [`pages[2] (index.md) has no ${field}, or an empty one.`])
        delete catalogue.pages[2][field]
        assert.deepEqual(catalogueProblems(catalogue, { pages, packages }), [`pages[2] (index.md) has no ${field}, or an empty one.`])
    }

    const catalogue = sound()
    catalogue.pages[2].path = ''
    assert.deepEqual(catalogueProblems(catalogue, { pages, packages }), ['pages[2] has no path, or an empty one.', 'docs/index.md is not in the catalogue; add an entry for it.'])
})

test('a version other than 1 fails, and so does a shape that is not the catalogue', () => {
    assert.deepEqual(catalogueProblems({ ...sound(), version: 2 }, { pages, packages }), ['"version" is 2, not 1.'])
    assert.deepEqual(catalogueProblems({ ...sound(), version: '1' }, { pages, packages }), ['"version" is "1", not 1.'])
    assert.deepEqual(catalogueProblems({ version: 1 }, { pages, packages }), ['"pages" is not a list.'])
    assert.deepEqual(catalogueProblems([], { pages, packages }), ['The catalogue is not a JSON object.'])
    const extra = sound()
    extra.pages[2].owner = 'x'
    assert.deepEqual(catalogueProblems(extra, { pages, packages }), ['pages[2] (index.md) has an unknown field "owner".'])
})

test('an owner that is not a Composer product of the manifest fails, the npm product included', () => {
    const catalogue = sound()
    catalogue.pages[2].package = '@kinetis/vector-ui'
    assert.match(catalogueProblems(catalogue, { pages, packages })[0], /^pages\[2\] \(index\.md\) is owned by "@kinetis\/vector-ui", which is not a Composer product in packages\.manifest\.json \(kinetis\/vector, kinetis\/vector-ai, kinetis\/vector-demo\)\.$/)
    catalogue.pages[2].package = 'vector'
    assert.equal(catalogueProblems(catalogue, { pages, packages }).length, 1)
})

test("a title that is not the page's first heading fails", () => {
    const titles = { 'ai.md': 'Title of ai.md', 'ai/setup.md': 'Title of ai/setup.md', 'index.md': 'Kinetis Vector' }
    assert.deepEqual(catalogueProblems(sound(), { pages, packages, titles }), ['pages[2] (index.md) is titled "Title of index.md", but the page\'s first heading is "Kinetis Vector".'])
    assert.equal(pageTitle('(label)=\n# The endpoints\n\n## More\n'), 'The endpoints')
    assert.equal(pageTitle('No heading\n'), null)
})

test('the Composer names of a manifest leave the npm product out', () => {
    assert.deepEqual(composerNames({ packages: {
        'vector': { name: 'kinetis/vector' },
        'vector-ui': { name: '@kinetis/vector-ui' },
        'vector-ai': { name: 'kinetis/vector-ai' },
    } }), ['kinetis/vector', 'kinetis/vector-ai'])
})

test('the pages of a docs tree: every .md file but the build, extra, static, baseline and tools directories', () => {
    const scratch = mkdtempSync(path.join(tmpdir(), 'vector-docs-catalogue-'))

    try {
        for (const file of ['index.md', 'ai/setup.md', 'fields/text.md', '_build/html/x.md', '_extra/llms.txt', '_extra/notes.md', '_static/a.md', 'baseline/README.md', 'tools/README.md', '.hidden/x.md', 'conf.py', 'Makefile']) {
            mkdirSync(path.dirname(path.join(scratch, file)), { recursive: true })
            writeFileSync(path.join(scratch, file), '# X\n')
        }

        assert.deepEqual(docsPages(scratch), ['ai/setup.md', 'fields/text.md', 'index.md'])
    } finally {
        rmSync(scratch, { recursive: true, force: true })
    }
})

test("this repository's catalogue is sound, and each page has the owner and a description of its own", () => {
    assert.deepEqual(main(), [])

    const docs = new URL('../docs/', import.meta.url)
    const catalogue = JSON.parse(readFileSync(new URL('_extra/catalogue.json', docs), 'utf8'))

    for (const page of catalogue.pages) {
        assert.notEqual(page.description.toLowerCase(), page.title.toLowerCase(), `${page.path}'s description says more than its title`)
        const expected = page.path === 'ai.md' || page.path.startsWith('ai/') ? 'kinetis/vector-ai' : page.path === 'demo.md' ? 'kinetis/vector-demo' : 'kinetis/vector'
        assert.equal(page.package, expected, `${page.path}'s owner`)
    }
})
