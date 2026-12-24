# Changelog

All notable changes to `@kinetis/vector-ui` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.4] - 2026-12-24

### Changed

- Requires `@codemirror/view` ^6.44.5, `markdown-it` ^15.2.1 and
  `vue-i18n` ^11.6.0, and builds against `vuetify` 4.4.2. The peer
  dependency ranges are unchanged.

## [1.0.3] - 2026-12-20

### Changed

- Requires `@codemirror/lang-yaml` ^6.1.4, `@codemirror/view` ^6.44.3,
  `@pinia/nuxt` ^1.0.4, the Tiptap dependencies ^3.35.3, `dompurify`
  ^3.5.2, `markdown-it` ^15.1.1, `pinia` ^4.1.1 and `vue-i18n` ^11.5.2.
  The peer dependency ranges are unchanged.

## [1.0.2] - 2026-12-07

### Changed

- Requires `nuxt` ^4.7.1 as a peer, and `dompurify` ^3.5.1 and
  `vue-i18n` ^11.4.25.

## [1.0.1] - 2026-12-06

### Fixed

- A server violation on a field named by an embedded value's path
  (`company.vatNumber`) shows under that field, instead of above the
  form under a field the form does not hold.
- A money field whose `currencyField` names a field of the record by a
  dotted path (`price.currency`) reads that field before following a
  relation.

## [1.0.0] - 2026-12-02

### Changed

- The first stable release, 1.0.0.

## [0.20.2] - 2026-12-02

### Changed

- The `nuxt` peer dependency is `^4.7.0`, and `vuetify-nuxt-module`
  `^1.0.0-rc.7`.
- The Tiptap dependencies (`@tiptap/core`, `@tiptap/pm`, `@tiptap/vue-3`,
  `@tiptap/starter-kit`, `@tiptap/markdown`, `@tiptap/suggestion` and the
  image, link, mention, placeholder and table extensions) require
  `^3.35.1`, `@codemirror/lang-markdown` `^6.5.3`, `@codemirror/view`
  `^6.44.2`, `@vueuse/core` and `@vueuse/nuxt` `^15.1.0`, and `vue-i18n`
  `^11.4.24`. The `vuetify` peer range is unchanged; the package is
  built and tested against 4.3.5.

## [0.20.1] - 2026-12-01

### Security

- The workspace lockfile resolves `cross-spawn` 7.1.2, a development
  dependency of the lint and test tooling, out of the range
  GHSA-ghv9-86vm-4v8m covers (command injection on Windows when spawning
  batch files). The published package is unchanged.

## [0.20.0] - 2026-12-01

### Added

- The record's audit links to the full audit page, filtered to the
  record, whenever the server says it holds older entries (`hasMore`)
  rather than when 100 are shown. `useVectorResource().audit()` answers
  `{ data, hasMore }`.
- The search shortcut shown in the app bar is the `shell.searchShortcut`
  message, `Ctrl+K` or `Strg+K` by locale, where the Command key is not
  the platform's.

### Changed

- Repeater rows are dragged with the shared pointer drag, which also
  works by touch, instead of the browser's own drag and drop.
- A failure that carries no Kinetis error shape shows the translated
  `common.serverRejected` message, not the client's own error text.
- A violation shown alone starts with a capital letter, as one shown on
  its field does.
- The application root's head owns the page's language and direction:
  `lang` and `dir` follow the current locale.
- The descriptor types mark the members the server always sends as
  required, an audit entry's `changes` hold bare values for a create,
  and `primaryKey` has no `column`.
- The `nuxt` peer dependency is `^4.6.4`.
- The unused message keys `common.close`, `common.loading` and
  `queues.id` are removed from every locale.
- Internal: the resize limits of the crop box are one argument and the
  editors compare their echo with the last emitted value. No behavior
  changes.

### Fixed

- The session is kept when a renewal fails for a network error, a server
  error or a throttle (`429`); only another client error (`4xx`) ends
  it, and the next request tries again.
- A streaming assistant turn stops when the conversation is forgotten,
  and a whole-answer request is aborted with it.
- A search, a view delete, a mark-all-read and a download that fail
  report the failure instead of failing silently, and a download's file
  name is read in full from `Content-Disposition`.
- The list stays usable when its preferences or saved views fail to load
  or a view delete fails, an inline edit is validated before it is
  saved, and an inline violation is labelled with the field's label
  rather than its name.
- A slower answer does not replace a newer one in the relation panel,
  the filter bar's relation options, the image cell and the inbox.
- Signing out forgets the inbox and the impersonator.
- The switch, flag group and key-value inputs apply the field's rules.
- A pattern rule with the `x` modifier is left to the server rather than
  read with its whitespace literally.
- A record id is encoded in the audit link, and the settings page keeps
  its errors per group.
- The column manager's checkboxes carry the column's label as their
  accessible name.

## [0.19.0] - 2026-11-29

### Added

- The image cropper: an image field with a `crop` prop opens a dialog
  when a png, jpeg or webp is picked, with a box to drag, resize from
  its corners (at the field's ratio when it has one) or move with the
  arrow keys, by mouse or touch. A field that offers several ratios
  shows them as a row of buttons in their order (a ratio as a fraction
  such as 16:9, a free crop as **Free**), the first chosen; choosing
  another starts the box over. **Apply** uploads the box drawn at the
  image's full resolution, in its own format and under its own name;
  **Cancel** uploads nothing. A gif or avif uploads as picked. Its
  labels are in all 17 languages.

## [0.18.0] - 2026-11-29

### Added

- The **Audit** page at `/audit`, in the menu where the descriptor's
  `capabilities.audit` is true: the time, actor (and impersonator),
  resource, record (linked while it exists), event, origin and changed
  fields of each entry; a filter bar for every filter of
  `GET /vector/audit`, kept in the URL query; **Load more** over the
  cursor; entries that open to their changes; cards on a small screen.
- `VxAuditChanges`, an entry's changes drawn by each field's own cell
  (an option by its label, money in its currency, a number in the UI's
  language; a file or an image as its stored key), shared by the Audit
  page and a record's audit.

### Changed

- A record's change history is titled **Audit**, in all 17 languages. It
  names who made each change, and who impersonated them, by name, and
  shows each value as the record page shows that field rather than as
  raw text.
- A custom page whose menu section has the name of a resource group joins
  that group's section, after its resources, and does not repeat the heading
  in a section of its own.

## [0.17.1] - 2026-11-29

### Changed

- Internal: the board, calendar and table list code and the list mode
  utilities nest no ternaries, and their long functions are split
  into smaller helpers, as static analysis flagged; no behavior change.

## [0.17.0] - 2026-11-26

### Added

- The list page's **List**, **Calendar** and **Board** switch, for a
  resource whose descriptor declares a `calendar` or a `board`. The mode,
  the calendar's grid and its day are in the URL (`?view=`, `?calendar=`,
  `?date=`), and saved views store the mode and the grid. Search, filters
  and the trash selector apply in every mode; the table's columns,
  grouping, paging and selection are hidden in the other two.
- `VxResourceCalendar`, on Vuetify's `VCalendar`: month, week and day
  grids of exactly the visible range (records that started earlier and
  end in it included), with a notice when one page holds only some.
  Zoom steps from the month to the week to the day and through finer
  hour scales, by buttons, Ctrl or Cmd and the wheel, or a pinch. Events
  open their record, an empty day or slot opens a prefilled create form,
  a drag moves an event (its end along) and its bottom edge resizes it.
  On a phone it opens on the day, a month shows dots, and a swipe moves
  between periods.
- `VxResourceBoard`: a column per option of the board's select with its
  colour, count and **Load more**, cards showing the title and the first
  table columns, a **+** per column opening a prefilled create form, and
  drag between columns (and within one with a position field). A column
  is ordered by its position (or the default sort), then by the primary
  key when it is sortable, so cards that share a position keep one order
  across **Load more** pages. A move shows at once and on a refusal only
  that move is put back (the card, and the cards it renumbered), in the
  columns as they are by then, with the server's reason; a board that
  reloaded meanwhile is left as the server sent it. The calendar puts
  back the moved event alone the same way. Columns snap one by one on a
  phone. Board writes that share a card go one after another, each with
  the card's latest version.
- `useVectorDrag()`: drag and drop on pointer events for both, with a
  long press to start a touch drag, a ghost, edge auto scroll, Escape to
  cancel, and a keyboard mode (Space, the arrow keys, Enter) that focus
  leaving the item or a press anywhere cancels.
- The create page takes `?prefill[field]=value` for the selects, dates
  and datetimes the user may write; `VxResourceForm` takes a `prefill`
  prop of starting values it shows and lets the user edit.
- The `list.modes`, `list.calendar`, `list.board` and `list.move` strings
  in every bundled language.

### Changed

- The list page keeps its state when only its query changes: the page is
  keyed by its path, not its full URL.

## [0.16.1] - 2026-11-26

### Changed

- Internal: the Json, Repeater and Select cells and the Json and
  Repeater inputs nest no ternary inside another, as static
  analysis flagged; no behavior change.

## [0.16.0] - 2026-11-26

### Added

- A field's `placeholder` shows inside the empty text box of the text,
  textarea, number, money, JSON, Markdown, rich-text, currency, tag,
  select (searchable or not) and relation inputs. A relation without one keeps
  its own "Type to search".
- A date or date-time field's `DateBounds` rule: the native control's
  `min` and `max`, and a form rule that compares days as days and
  instants as instants, with `today` and `now` resolved to the user's
  own day and instant each time. The server's `date_too_early` and
  `date_too_late` violations are shown in the UI's language, naming the
  bound as the user's date.
- `Vx/Input/Code.vue` and `Vx/Cell/Code.vue` for kinetis/vector's code
  field, on a CodeMirror 6 editor loaded on demand, with each
  language's highlighting loaded the first time it is shown. The editor
  follows the light and dark theme, is read-only for a read-only field
  and in a disabled form, is labelled by the field, keeps Tab for the
  page and reads left to right in a right-to-left layout. A list shows
  the first line in monospace; the record page a read-only highlighted
  editor.
- `Vx/Input/DateRange.vue` and `Vx/Cell/DateRange.vue` for kinetis/vector's
  date range: two native date or date-time controls side by side, the
  filter bar's, the end's starting no earlier than the start, and a cell
  reading "from to to" in the UI's language. A new form and bulk edit
  start it as `{from: null, to: null}` (an action dialog cannot ask for
  a range). The form refuses
  one end alone and an end before the start, applies the field's date
  bounds to both ends, and shows the server's `range_incomplete` and
  `range_reversed` in the UI's language.

### Changed

- `Vx/Input/Json.vue` edits the document in the code editor, highlighted
  as JSON, instead of a plain textarea. It still sends the parsed
  document, and the text with its invalid-JSON message while it is not
  an object or an array.
- The rich-text editor's empty-state hint is the field's `placeholder`, not
  its help text, which stays under the input.

## [0.15.0] - 2026-11-25

### Added

- `Vx/Cell/BooleanGroup.vue` and `Vx/Input/BooleanGroup.vue` for
  kinetis/vector's flag group: the labels of the flags that are on as
  chips, and one group of checkboxes whose value is every option key to
  true or false. A new record's group starts with every flag off, or
  as its default turns them on, so a form with no box ticked still
  sends the group; a nullable JSON-mode group without a default starts
  as null.
- `Vx/Cell/Country.vue` and `Vx/Input/Country.vue`: the Select ones with
  each code named in the UI's language from `utils/countries`, through
  `useVectorCountryNames()`, falling back to the server's English name.
  The filter bar and the command palette name countries the same way,
  and the filter bar offers a flag group's keys and searches a
  searchable field's choices.
- `Vx/Cell/Select.vue` and `Vx/Input/Select.vue` for kinetis/vector's
  `select` field: a multiple select edits as chips and shows its labels,
  a searchable one (`autocomplete`) is a `v-autocomplete`, and a badge
  (`badge`) or an option with a colour shows as coloured chips.
- `Vx/Input/Json.vue`: a JSON field's document edited as text, sent as
  the document when it is a valid JSON object or array and flagged
  (`fields.json.invalid`) otherwise.
- The filter bar offers a multiple select's `any` and `all` operators
  (`list.filter.operators.any`, `list.filter.operators.all`) with a
  choice of its options. The new strings are in every shipped locale.
- `Vx/Input/Repeater.vue` edits kinetis/vector's `repeater` field in
  both modes: a JSON repeater's rows of its own row fields, or a
  relationship repeater's child rows. Rows are added and removed within
  `min` and `max`, and a `sortable` repeater's rows move by dragging
  their handle or with the arrow keys on it. A row's server errors stay
  on the row. `Vx/Cell/Repeater.vue` counts the rows in a list and
  shows them as a table on a record.
- `Vx/Cell/Tag.vue` and `Vx/Input/Tag.vue` for the `tag` field: chips,
  and a chips input with the field's suggestions that normalizes as the
  server stores tags. The filter bar takes tags for `any` and `all`.
  New strings (`fields.rows.*`, `fields.tags.*`) are in every shipped
  locale.

### Changed

- `VectorFieldType` adds `booleanGroup` and `country`; `VectorField`
  publishes a flag group's `storage` and `flagsSortable`.
- **Breaking:** the `enum` field type is `select` (`VectorFieldType`,
  the field and input registries, `VectorComputedAs`), and
  `VectorEnumOption` is `VectorSelectOption`. A select without `badge`
  and without colours shows its label as text rather than a chip. An
  app override registered under `enum` in `app.config.vector.fields` or
  `inputs` registers under `select`.
- **Breaking:** a `json` field's value is the document (an object or an
  array), not JSON text: `Vx/Cell/Json.vue` prints it, and the input is
  `Vx/Input/Json.vue` instead of `Vx/Input/Textarea.vue`.
- `VectorField` publishes `multiple`, `autocomplete` and `badge`, a
  `json` value type, and the `any` and `all` operators.
- A form condition's `null` and `nnull` treat an empty list as empty and
  a list holding a value as not, as the server does.
- `VectorField` publishes `repeater` as `VectorRepeater` (`mode`,
  `sortable`, `orderBy`, `rowFields`) and `tags` as `VectorTags`;
  `VectorFieldType` adds `repeater` and `tag`.

### Removed

- **Breaking:** `Vx/Cell/Enum.vue` and `Vx/Input/Enum.vue`; use the
  Select components.
- **Breaking:** the `hasMany` entry of the input registry. A has-many
  edited in the form is a `repeater` field; an app override registered
  under `hasMany` in `app.config.vector.inputs` registers under
  `repeater`.

### Fixed

- With kinetis/vector loading every child into the rows endpoint, a
  relationship repeater's form holds every stored row, past `max()`
  too, so a save does not delete the rows past it: the server
  refuses that save instead.
- A collapsible form section opens again after it was collapsed: the
  form recorded every click on its title as a close.

## [0.14.0] - 2026-11-23

### Added

- A resource's list reloads the page it shows on
  `refreshNuxtData('vector.list.<slug>')`, or on `refreshNuxtData()`
  with no keys, as a page loaded with `useAsyncData` does.

### Changed

- Clears static analysis findings in the assistant's drawer, its approval card
  and `useVectorAssistant()`: their fixed lists are Sets, a record link's
  `data-record-link` is read and written through `dataset`, the context line
  does not read the route through `void`, and a streamed frame is
  applied through helpers at module scope. Behavior is unchanged.

## [0.13.0] - 2026-11-19

### Added

- `window.Vector` version 2. Every version 1 function keeps its
  signature; new registration points, reachable by runtime extensions and
  by layers through `useVectorExtend()`: `defineShellAction` (the app
  bar), `defineListToolbarItem` (a list's toolbar, with its filters,
  groups, advanced conditions and search, two-way),
  `defineInputAddon` (under form inputs of given field types, or, with
  `placement: 'inner'`, inside a text or textarea input at its inline
  end),
  `defineEditorToolbarItem` (the rich-text and Markdown toolbars, given
  the live Tiptap editor), `definePaletteCommand` (the command palette's
  "Commands") and `defineSettingsAddon` (under a settings group's form).
- `window.Vector.host` and `useVectorHost()`: the loaded descriptor
  (read-only), the route context (`path`, `resource`, `recordId`), the
  locale, and the admin's `markdownHtml` and `sanitizeHtml`. The curated
  Vuetify set gains `VNavigationDrawer`, `VToolbar`,
  `VProgressCircular` and `VBadge`.
- The types carry `meta` on resources and fields.
- History shows a write's origin as a chip (*via assistant* for the AI
  assistant's approved proposals), from `record.audit.origin.<token>`,
  or the token itself when it has no message.
- The AI UI for `kinetis/vector-ai`, registered through the points
  above only while the descriptor carries `capabilities.ai`, so a plain
  install registers none of it and sends no AI request. Each part shows
  only while its own flag is on, for a resource not kept from the model
  (`excluded`) and a field not kept back (`excludedFields`):
  - **Plain-language filters** in every list's toolbar
    (`capabilities.ai.filters`): the answer filters the list at once,
    and a note says what it understood, offers the candidates of an
    ambiguous relation, and Undo puts the list's filter and search back.
  - **The assistant** (`capabilities.ai.assistant`): a sparkle button in
    the app bar, and ⌘J (Ctrl+J on Windows and Linux) from anywhere,
    open an end-side drawer with the conversation, a composer, *New
    conversation* and a line naming the page the questions are about.
    Answers stream from `POST /vector/ai/assistant` (a data stream announced
    by the `x-vercel-ai-ui-message-stream: v1` header, with the whole JSON
    answer where the runtime
    answers `501`), follow the reader at a reading pace, render through
    the admin's own Markdown sanitizer and link each `resource#id` to
    its record. Tool chips show each tool once, with a count. A
    failure shows its reason and Retry; a spent budget says when it
    renews. The conversation sent back is trimmed to the server's caps
    (`ASSISTANT_MAX_BODY_BYTES`, `ASSISTANT_MAX_MESSAGES`,
    `ASSISTANT_MAX_MESSAGE_CHARS`, checked against
    `AssistantController` by the test suite) and opens with the
    person's own message. It is the signed-in user's: forgotten, and
    the drawer closed, when the user changes, the session ends or the
    admin signs out.
  - **Approval cards** (`capabilities.ai.assistantWrites`): a change the
    assistant proposed shows under its answer as a card built from the
    structured proposal, field by field with the value before, never
    from the model's prose. Approve and Reject post to
    `/vector/ai/approvals/{id}/approve` and `/reject`; the decision goes
    back to the assistant, and an expired (410) or unknown (404)
    proposal says so. An executed change reloads the open list, record
    and History.
  - **Writing help** (`capabilities.ai.writing`): a menu inside the
    `string` and `text` inputs of a resource's create and edit pages
    (`defineInputAddon`, placement `inner`), and in the rich-text and
    Markdown editors' toolbars, never in a bulk edit, an action's
    dialog or a relation's inline create. Rewrite, Shorten, Fix
    grammar and Translate to… work on the selection, or the whole text
    while nothing is selected; the answer opens beside the text, Before
    and After, to Replace or Discard. Not offered on a field in
    `capabilities.ai.noWriting`.
  - **The provider-key panel** of the `ai` settings group
    (`GET`, `PUT` and `DELETE /vector/ai/credentials`).
  - Its messages, under `ai`, in every shipped language.
- `capabilities.ai` in the descriptor's type (`AiCapabilities`), read
  through `aiCapabilities()` and `aiOffered()`.

### Changed

- Reads descriptor version 6 (`DESCRIPTOR_VERSION`), the one
  `kinetis/vector` 0.16.0 publishes, and refuses version 5.
- Depends on Tiptap 3.35, DOMPurify 3.5 and vue-i18n 11.4.23.

## [0.12.5] - 2026-11-16

### Changed

- The Tiptap dependencies (`@tiptap/core`, `@tiptap/pm`, `@tiptap/vue-3`,
  `@tiptap/starter-kit`, `@tiptap/markdown`, `@tiptap/suggestion` and the
  image, link, mention, placeholder and table extensions) require
  `^3.34.0`.

## [0.12.4] - 2026-11-16

### Changed

- The Tiptap dependencies (`@tiptap/core`, `@tiptap/pm`, `@tiptap/vue-3`,
  `@tiptap/starter-kit`, `@tiptap/markdown`, `@tiptap/suggestion` and the
  image, link, mention, placeholder and table extensions) require
  `^3.33.1`, and `vue-i18n` `^11.4.19`. The `vuetify` peer range is
  unchanged; the package is built and tested against 4.3.3.

## [0.12.3] - 2026-11-08

### Changed

- The key-value cell and input show a nested object or array as JSON
  instead of `[object Object]`.
- Clears static analysis findings: the relation
  field and relation panel mark their unawaited loads with `void`; a save
  started with the form's Ctrl/Cmd+S shortcut reports its failure; the queue
  overview's clear-failure message and the extension loader are
  restructured; the queue scalar type has an alias; and the job page uses
  an optional chain.

## [0.12.2] - 2026-11-08

### Changed

- The resource table marks the list loads it starts without awaiting as
  intentionally unawaited (`void load()`). A load already handles its
  own failures, so nothing changes in behavior; this clears static analysis
  floating-promise findings.

## [0.12.1] - 2026-11-08

### Changed

- The Tiptap dependencies (`@tiptap/core`, `@tiptap/pm`, `@tiptap/vue-3`,
  `@tiptap/starter-kit`, `@tiptap/markdown`, `@tiptap/suggestion` and the
  image, link, mention, placeholder and table extensions) require
  `^3.33.0`, and `vue-i18n` `^11.4.18`.

## [0.12.0] - 2026-11-03

### Added

- The queue dashboard, as the layer's own page at `/queues`: an overview
  of each watched queue polled every five seconds while shown, with
  Clear, confirmed by typing the queue's name; the failed jobs with their filters, cursor paging, detail,
  Retry (up to 50 at once), Forget and Prune; and the job metrics over a
  window of 15 minutes to 7 days, with a sparkline of attempts per
  minute, summed into at most 240 points on longer windows. The menu
  entry sits beside Jobs and shows only with the descriptor's
  `capabilities.queues`; the failed-jobs tab, column and figures only
  with `capabilities.failedJobs`. Actions follow
  `GET /vector/queues/permissions`, and server text is rendered as text.
  The dashboard card is the built-in widget type `queues`
  (`VxWidgetQueues`), and the calls go through `useVectorQueues()`. Its
  strings are the `queues` messages, in every shipped locale. The queue
  dashboard's UI is part of this layer; no separate package provides it.
- The Queues page's Metrics tab shows only with the descriptor's
  `capabilities.queueMetrics`, and nothing calls
  `GET /vector/queues/metrics` without it. When the metrics turn off
  while the tab is open, the page goes back to the overview. The schema
  type's `capabilities` carries `queueMetrics`, and absent means false.
  A `kinetis/vector` that does not report it therefore shows no Metrics
  tab. The two packages release together, so pair this layer with the
  matching `kinetis/vector`.
- The schema type's `capabilities` carries `queues` and `failedJobs`.
- `window.Vector.definePage()` accepts a function for `title` and
  `group`, `() => t('stock.title')`, which the menu, the command palette
  and the page's heading and tab title call each time they show it, so a
  translated label follows a change of language without a reload.
  Strings work as before; `window.Vector.version` stays 1.
- `window.Vector.vuetify` also hands extensions `VDialog`, `VTabs`,
  `VTab`, `VTabsWindow`, `VTabsWindowItem`, `VTooltip`, `VMenu`,
  `VList`, `VListItem`, `VExpansionPanels`, `VExpansionPanel`,
  `VExpansionPanelTitle`, `VExpansionPanelText`, `VPagination`,
  `VDivider` and `VSkeletonLoader`. The API is still `version: 1`.
- An application's own dashboard card types. `VectorWidgetType` admits
  any extension type beside the six built-in ones, which
  `VectorBuiltInWidgetType` names (`queues` among them). The card for
  such a type is the one the application registers through
  `window.Vector.defineWidget()` or `app.config` `vector.widgets`; a
  type with neither says that no renderer is registered for it
  (`dashboard.noRenderer`, in every shipped language) instead of
  drawing it as a `stat`.

### Changed

- **Breaking:** the layer reads descriptor version 5
  (`DESCRIPTOR_VERSION`), the one `kinetis/vector` 0.14.0 publishes, and
  refuses version 4.
- **Breaking:** Only Node 26 and later are supported: `engines.node` is
  `>=26.0.0`.
- `vue-i18n` is required at `^11.4.17`.

### Fixed

- In the rich-text and Markdown editors, text typed right after pressing
  a toolbar button (Bold, for instance) goes to the editor and is kept: the
  editor keeps the focus, so a Space does not toggle the format off again.

## [0.11.4] - 2026-10-30

### Changed

- The Tiptap dependencies (`@tiptap/core`, `@tiptap/pm`, `@tiptap/vue-3`,
  `@tiptap/starter-kit`, `@tiptap/markdown`, `@tiptap/suggestion` and the
  image, link, mention, placeholder and table extensions) require
  `^3.32.2`.

## [0.11.3] - 2026-10-30

### Security

- The `nuxt` peer dependency is `^4.6.3`, which fixes dot segments
  in the request path bypassing `server/middleware` path checks and
  server route rules (GHSA-9v7c-q64q-vv33), the server island endpoint
  not applying `redirect` route rules (GHSA-2fxj-c3j7-rr69), and dev
  server file reads and exposure of private runtime config and the
  generated `appSecret` (GHSA-x287-wcfc-q46c, GHSA-648h-gw55-m2g7,
  GHSA-3xf4-9g3c-4h4w). The admin itself renders client-side, but the
  application that extends the layer brings its own Nuxt server.

## [0.11.2] - 2026-10-30

### Security

- `vue-i18n` is required at `^11.4.16`. 11.4.15 reads only own
  properties in locale, key, plural rule and message lookups, and does not
  read `Object.prototype` properties as named values.

## [0.11.1] - 2026-10-23

### Security

- The `nuxt` peer dependency is `^4.6.2`, which fixes a server
  island and `useHeadSafe` injection (GHSA-xfq5-w38q-pc2x) and route
  rules that case-variant paths bypass (GHSA-vjh5-4x84-xrqp). The admin
  itself renders client-side and uses neither, but the application that
  extends the layer brings its own Nuxt server.

## [0.11.0] - 2026-10-23

### Added

- The package ships the hosted admin bundle in `dist/static`, with its
  `vector-bundle.json` manifest; `kinetis vector:install-ui` installs it
  from the npm registry. Packing refuses a missing bundle or one built
  for another version.
- A banner at the top of the admin says when this UI is not the
  `@kinetis/vector-ui` release the server's kinetis/vector pins (the
  descriptor's `ui.expected`), with the remedy for how it is deployed:
  run `vector:install-ui` and restart the workers when hosted, upgrade
  the package and rebuild when used as a layer. Dismissed, it stays away
  for the browser session. The layer's own version is in
  `runtimeConfig.public.vector.uiVersion`.

### Changed

- The unsupported-descriptor error names the same deployment-specific
  remedy.
- Requires Node `^22.22.3 || ^24.15.0 || >=26.0.0`, as Nuxt 4.6 does.

## [0.10.4] - 2026-10-22

### Changed

- The resource form, the resource table and the rich-text schema are
  split into smaller functions. Their behavior is unchanged.

## [0.10.3] - 2026-10-22

### Changed

- The file and image inputs, and a rich-text field's image upload, send
  the id of the record they edit in the upload's multipart `record`
  part, which kinetis/vector requires to upload while editing
  without create permission. `useVectorResource().upload()` takes it as
  an optional argument.

### Fixed

- A 401 while impersonating in bearer mode ends the impersonation in the
  signed-in user's own session, renewed with their refresh token, and
  says so, instead of discarding that session and sending them to sign
  in; when it cannot be renewed, the login page says the impersonation
  ran out. The impersonation's expiry keeps the signer's refresh token, and
  a request refused for the impersonation token is
  never repeated as the signer.
- The jobs list and the settings page say why when they fail to load,
  as the record page does, instead of showing no jobs or "no settings".
- Several requests refused (401) together, whose shared renewal of the
  session fails, sign the user out once: one trip to the login page
  instead of one per request.
- The admin refuses a descriptor whose `version` is not the contract it
  reads (4), naming both versions, instead of rendering it as if it were.
- Following a job removes the listener it adds to the page's abort signal on
  every poll; a long job's page held one per poll.
- A request refused (401) for an access token another request has
  already renewed is repeated with the new token instead of renewing the
  session a second time, which spent the new refresh token and could end
  a session that was still good.
- A relation input whose search fails says why under the input and keeps
  the choices it listed, instead of failing silently with an unhandled
  promise rejection.
- Opening a notification whose mark-as-read fails says why, instead of
  failing silently with an unhandled promise rejection.
- A problem+json error without a `detail` shows its `title` instead of
  the request's generic failure message.
- An entry of a 422 document's `errors` that is not a violation (no
  `path` list of names and indexes, or no `message` text) is ignored by
  the forms, the settings, bulk edit, action dialogs, inline list edits
  and uploads, instead of being read as one: a `null` entry made a form
  or the list's changeset fail without showing anything.
- A record form shows a server error on a field it does not show (hidden
  by `visibleWhen`, or preset by the relation the form was opened from)
  above the form, under the field's label; it was shown nowhere, and the
  save failed without a reason.

### Security

- An action answering `ActionResponse::openUrl()` opens the URL only
  when it is http(s), mailto or relative: the rule a URL cell and a
  rich-text link follow. A `javascript:` or `data:` URL, which an action
  echoing a record's value could return, is not opened.
- A notification's link is followed only when it is a path of the
  admin, the rule the sign-in page's `redirect` follows; `//host`,
  `/\host` and a URL with a scheme are not.
- The sign-in page's `redirect`, and a notification's link, are refused
  when they hold a backslash, whitespace or a control character anywhere:
  a browser strips tab, CR and LF from a URL, so `/<tab>/host` was
  followed as `//host`, another origin.
- A dashboard table widget's row opens its `_link` only when it is a path
  of the admin, by the same rule, and a row whose link is not is not
  offered as a link; a failed navigation is reported instead of
  rejecting unhandled.
- An action answering `ActionResponse::redirect()` is followed only when
  its URL is a path of the admin, checked before the dialog reports the
  action done; any other URL, or none, is reported and not followed.

## [0.10.2] - 2026-10-21

### Fixed

- A row of the jobs list, and a linked row of a dashboard table widget,
  takes keyboard focus and opens with Enter or Space, as a click opens
  it.
- An inline-editable list cell is a button, so Space starts editing it
  as Enter does.
- Table column headers are marked as column headers; a trend widget's
  sparkline is hidden from screen readers, which read its range and total
  beside it; the rich text editor's image picker is labelled.
- A key-value input, a repeater's rows and the filter bar's "any of"
  groups are fieldsets, with the accessible names they had.
- The Email rule, the sign-in form's e-mail check and the Regex rule's
  delimiter parsing run in linear time, accepting exactly what they
  accepted before.

## [0.10.1] - 2026-10-21

### Security

- `markdown-it` is required at `^15.0.3`, which fixes two
  quadratic-time denials of service: a multi-line link reference
  definition (GHSA-gfr2-rv44-r23c), and inline HTML parsing with HTML
  enabled (GHSA-vfgh-jcmw-g37q).

## [0.10.0] - 2026-10-20

### Added

- A list whose resource is `withoutCount` pages by previous and next
  with the page number, and shows no total and no last page. "Select all
  matching" and its confirmations name every matching record without a
  count.
- A list whose resource is `cursorPaging` pages by cursor, keeping the
  cursors it visited so Previous works. It offers no sort, grouping,
  page numbers, total or totals row; search, filters and page size
  return it to the first page, and so does a reload.
- A relation panel whose target is `withoutCount` pages by previous and
  next, and copying a record's many-to-many memberships walks such a
  target by `hasMore`.
- `useVectorResource().listByCursor()`, `useVectorCursorPager()`,
  `VxListPager` and the `VectorCursorPage` type. `VectorPage` gains an
  optional `hasMore`.

### Changed

- `VectorPage.total` and `lastPage` are `number | null`: they are
  `null` on a page of a `withoutCount` resource. So are the `count` prop
  of `VxActionDialog` and `VxListBulkEdit` and the `total` prop of
  `VxListBulkBar`, `null` meaning every matching record of a list that
  is not counted. Code that reads these, or renders these components,
  must handle `null`.

### Fixed

- A list returns to its first page on a new search, filter, sort, page
  size or saved view only once that page has arrived. A request that
  fails leaves the page number and the rows as they were, instead of
  showing page 1 over the old page's rows; the next step asks for the
  first page again. `VectorPageStep` gains `'first'`.
- Rich text under the hosted admin's CSP reports no violation. The
  sanitizer's self-test carries neither `onclick` nor `onerror`, which
  the browser checked against `script-src-attr` even in DOMPurify's inert
  document; its attributes still have to be stripped by the allow-list.

## [0.9.4] - 2026-10-19

### Changed

- Renamed the toast type `useVectorNotifications()` queues from
  `VectorNotification` to `VectorToast`. `VectorNotification` is only the
  inbox item from `/vector/notifications`, so Nuxt does not warn about a
  duplicated auto-import.

## [0.9.3] - 2026-10-18

### Changed

- Published to npm through a trusted publisher rather than with an
  access token. The package itself is unchanged from 0.9.2.

## [0.9.2] - 2026-10-18

### Changed

- Nuxt 4.6.1, Vue 3.5.44, Vuetify 4.2.6, Pinia 4.1.0 with `@pinia/nuxt`
  1.0.3, vue-i18n 11.4.14 and DOMPurify 3.4.17, with their lower bounds
  raised to match. The `nuxt`, `vue` and `vuetify` peer ranges are
  unchanged.

## [0.9.1] - 2026-10-18

### Changed

- Tiptap 3.32.0 for the rich-text editor, every `@tiptap/*` package
  together, and `@tiptap/suggestion` declared directly, since
  `@tiptap/extension-mention` requires that exact version as a peer.

## [0.9.0] - 2026-10-18

### Added

- A Nuxt 4 layer on Vuetify 4 that renders the `kinetis/vector`
  descriptor: navigation with badges, lists, record pages, generated
  forms, relation panels, actions, dashboards, jobs, notifications,
  settings and global search.
- Standalone mode with a bearer token and refresh, and hosted mode on
  the application's session cookie with CSRF, with an idle sign-out in
  both.
- A rich-text editor on Tiptap and a Markdown editor, rendered through
  DOMPurify.
- Overrides for cells, inputs and widget renderers in `app.config`, and
  runtime extensions through `window.Vector`, custom pages included.
- English and sixteen machine-translated languages, right to left for
  Hebrew and Arabic, with per-locale message overrides.
