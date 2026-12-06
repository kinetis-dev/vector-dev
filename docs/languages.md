# Languages

Each user sees the admin in their own language. Vector's UI ships in
English and sixteen more: German, French, Dutch, Italian, Spanish,
Portuguese (Portugal and Brazil), Polish, Turkish, Russian, Ukrainian,
Hebrew, Arabic, Korean, Japanese and Simplified Chinese. Your
application's labels (resources, fields, select options, actions,
widgets, dashboards, settings) are translated with it.

```{note}
English is the base language everywhere. Every other catalog, and the
demo's label translations, are **machine translations**. Review them
before relying on them (the Chinese, Japanese, Korean and Arabic ones
especially, with a native speaker) and override any message you want
worded differently (below).
```

## Switching language

The **language menu** in the app bar (the translate icon) lists the
languages on offer, each in its own name with its name in your current
language beneath (*Deutsch, German*), so a script you cannot read is
still recognizable. The list keeps one order whatever language you are
in, so it never reshuffles on a switch: Latin-script names
alphabetically, then Cyrillic, Hebrew, Arabic, Korean, Japanese and
Chinese. The settings page lists them the same way. Choosing one
switches the whole admin at once (menus, labels, dates and numbers)
and is remembered as your preference, on every device you sign in from.

```{image} _static/screenshots/language-menu-light.png
:alt: The language menu open from the app bar: each language in its own name, with its English name beneath
:class: only-light
```

```{image} _static/screenshots/language-menu-dark.png
:alt: The language menu open from the app bar: each language in its own name, with its English name beneath
:class: only-dark
```

Until you choose, the admin is in your browser's language when it is one
on offer (its `Accept-Language`, read by `kinetis/i18n`), else in the
default language the administrator set. Your own choice always wins.

Every list of languages (the menu, the switches, the default's options)
follows `Kinetis\Vector\Translation\Locales::SHIPPED`. `APP_LOCALE`
and `APP_LOCALES`, `kinetis/i18n`'s own settings, do not change which
languages the admin offers: they govern your application's routes.

## Which languages are offered

An administrator decides, under **Settings → Languages**: one switch per
language, all on at first, and the **Default language** (English unless
changed) for every user who has not chosen one. The default must be one
of the languages switched on, so at least one always is; the page
refuses to save otherwise. The language menu follows as soon as the
settings are saved.

A language switched off cannot be chosen, not even through the API. A
user who had chosen it sees the admin in their browser's next language
on offer, else the default language, from their next page on (at once,
for the administrator who saves the change), and if it is switched on
again, their choice returns.

## Translating your labels

Vector translates with [`kinetis/i18n`](https://kinetis.dev/docs/i18n.html),
the official Kinetis translation package, which it requires. Every
label you declare is looked up as a key of the `vector` domain, in the
language being shown; a label without a translation is shown as you
wrote it, with no warning. Put one catalogue per language under your
project's `lang/`, at `lang/{locale}/vector.php`:

```php
<?php
// lang/de/vector.php
return [
    'Products' => 'Produkte',
    'Price' => 'Preis',
    'Draft' => 'Entwurf',
    'Reprice the selected products?' => 'Die ausgewählten Produkte neu bepreisen?',
];
```

Keys may be the English text, as above, or keys of your own
(`'shop.products'`) that an `en/vector.php` turns into English. A
catalogue is flat, and its messages are ICU patterns: write a literal
`{` or `}` quoted (`'{'`), and an apostrophe before one doubled (`''`).
A regional tag falls back to its language (`pt-BR` reads `pt/` for a key
it lacks), then to `APP_LOCALE`. The directory names a locale in its
canonical spelling: `pt-BR`, `zh-Hans`.

Vector ships its own catalogues under the package's `lang/` (the labels
of its built-in settings groups and the queue dashboard's card, its
refusals and its validation messages, machine-translated like the UI's
catalogs). Your project's catalogue overrides them key by key, so your
wording always wins. The catalogues are checked and compiled with every
other `kinetis/i18n` catalogue: run `kinetis build` after changing one
for production, where nothing is read from `lang/` while a request is
served.

These catalogues are the only place Vector reads a label's translation
from. Code of your own that needs one injects `Kinetis\I18n\Translator`
and asks the `vector` domain, with the request's
`Kinetis\I18n\CurrentLocale` while one is served.

Translation happens at response time (the descriptor, settings groups,
dashboards and widget results), so the compiled registry stays in your
labels' own words. The MCP schema resource is translated for the
user's preference too. Record values are data and are never translated.

## Messages and validation

The admin API's answers are in the request's language too: the
framework's validation messages (translated by `kinetis/i18n`), the
violations Vector and `kinetis/vector-ai` raise, and the refusals they
word themselves (a `403`, a `404` for a record or resource that does not
exist, a `409` for a record someone else changed, a failed AI call). A
reason a refusal quotes from another of them (*The assistant is not
configured:* followed by why) is translated with it. A violation keeps
its `code`, `path` and `parameters`, the ones a client switches on;
only its `message` changes, rebuilt from the parameters. Vector's
violations are keys of the shared `validation` domain prefixed
`vector_` (`vector_ai_` for `kinetis/vector-ai`), so your project's
`lang/{locale}/validation.php` overrides one the same way:

```php
<?php
// lang/de/validation.php
return [
    'vector_unique.already_taken' => 'ist schon vergeben.',
];
```

Define the prefixed key, not the bare code: `kinetis/i18n`'s
`LocaleMiddleware` translates a violation by its code first, so a
project `lang/{locale}/validation.php` that defines a code such as
`unique` replaces every one of Vector's messages with that code, in that
language, before Vector's `ViolationTranslator` sees them.

Every key and its English pattern are in
`Kinetis\Vector\Translation\VectorViolations` and `VectorErrors`, and in
`Kinetis\VectorAi\Translation\AiMessages`; each package's `lang/en/`
publishes them. Refusals Vector words itself are in its `vector` domain
under `error.`, and `kinetis/vector-ai`'s in its `vector-ai` domain. A
message your application words itself (a policy's reason, an action's
own violation) is kept as you wrote it. The list grammar's refusals
(`filter[...] must be a string.`), which a client's developer reads,
stay English, and so do the errors of Vector's MCP tools, an import's
row errors and the reason a background job records when it stops,
which a worker writes with no request to take a language from.

On Vector's routes, `kinetis/i18n`'s `LocaleMiddleware` runs as a member
of the `vector` and `vector-shell` middleware groups at priority 1,
after your authentication middleware (which joins at a higher
priority), with Vector's resolver: the user's preference, then
`Accept-Language`, then the administrator's default. Your own routes
keep your own resolver.

## In the UI

The layer ships English (the base and the fallback, key by key) and the
catalogs above, with the codes `pt` (European) and `pt-BR`, and
`zh-Hans` for Simplified Chinese. The descriptor's `i18n` names the
user's language and the languages on offer. The language menu lists
them in the server's order, naming each in itself with its name in the
current language beneath (`languageName()`, from `Intl.DisplayNames`);
switching calls
`useVectorLocale().choose(code)`, which stores the user's `locale`
preference and reloads the descriptor.

Before the descriptor loads, the UI starts in the hosted shell's
language, else the one this browser last used, else `app.config`
`vector.locale`. Applying a language switches the catalog, Vuetify's
component strings, the `Intl` formatting of dates, numbers and money,
and `<html lang dir>`. Hebrew and Arabic render right to left, and the
layer's own components use logical spacing (`ms-`/`me-`) so they
mirror.

The API's messages arrive already in the user's language, and the UI
shows a violation's or a refusal's message as it arrives, never through
its own catalog, so nothing is translated twice. The few it words
itself from a violation's code (a date outside its bounds, a range
missing an end or reversed) replace the server's sentence rather than
translate it.

## Changing the UI's messages

Add or override the UI's messages per locale and area:

```ts
export default defineAppConfig({
    vector: {
        messages: {
            de: {
                common: { save: 'Sichern' },
                list: { filter: { add: 'Filter hinzufügen' } },
            },
        },
    },
})
```

A runtime extension does the same without a build:

```js
window.Vector.defineMessages('de', { common: { save: 'Sichern' } })
```

The English catalog in the layer's `app/i18n/en/` names every key; every
shipped locale mirrors it, and a key a locale lacks falls back to
English. Messages use `{name}` placeholders and are never rendered as
HTML. A message that depends on a count lists its language's own forms,
separated by `|`, in CLDR order (zero, one, two, few, many, other),
only the ones that language has for whole numbers
(`pluralCategories()`): two in English and German
(`1 change | {count} changes`), three in Hebrew (one, two, other) and in
Russian (one, few, many), one in Japanese, six in Arabic. `pluralRule()`
picks the form by the browser's `Intl.PluralRules`. A two-form override
you add is read the English way in any language.

## See also

- {doc}`configuration`: every environment key.
- {doc}`customizing-the-ui`: other ways to adapt the UI.
