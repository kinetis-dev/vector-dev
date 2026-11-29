/**
 * The descriptor `GET /vector/schema` publishes, as the layer consumes it.
 * Mirrors packages/vector's ResourceDescriptor::toArray().
 */

export type VectorFieldType =
    | 'id' | 'string' | 'text' | 'markdown' | 'number' | 'money' | 'boolean'
    | 'select' | 'country' | 'booleanGroup' | 'date' | 'datetime' | 'email' | 'url' | 'password' | 'slug'
    | 'color' | 'json' | 'keyValue' | 'currency' | 'file' | 'image'
    | 'belongsTo' | 'hasOne' | 'hasMany' | 'manyToMany' | 'computed' | 'richtext'
    | 'repeater' | 'tag' | 'code' | 'dateRange'

/**
 * A repeater's rows. `json`: a JSON list of objects of `rowFields`.
 * `relationship`: child records of `relation.resource`, `fields` naming
 * the child fields a row writes. `sortable`: rows reorder by dragging
 * (always for `json`; for `relationship` when `orderBy` names the child
 * property that takes each row's index).
 */
export interface VectorRepeater {
    mode: 'json' | 'relationship'
    fields: string[]
    min: number
    max: number
    sortable: boolean
    orderBy: string | null
    rowFields?: VectorField[]
}

/** A tag field's suggestions (any other text is a tag too) and limits. */
export interface VectorTags {
    suggestions: string[]
    maxLength: number
    maxTags: number
}

/** A rich-text feature: a node or mark type the field's schema allows (or one a runtime extension added). */
export type VectorRichTextFeature = 'bold' | 'italic' | 'underline' | 'strike' | 'code' | 'heading' | 'list' | 'blockquote' | 'codeBlock' | 'horizontalRule' | 'link' | 'table' | 'image' | 'mention' | (string & {})

/** A rich-text field's schema and sources. */
export interface VectorRichText {
    features: VectorRichTextFeature[]
    /** The file or image field whose uploads images come from. */
    imageField: string | null
    /** The relation whose records `@` mentions. */
    mentions: string | null
    /** The stored value is HTML rendered through the schema, not the document. */
    storesHtml: boolean
    maxBytes: number
}

/** A language a code field highlights: one of Fields\Code::LANGUAGES; `plain` highlights nothing. */
export type VectorCodeLanguage = 'plain' | 'json' | 'html' | 'css' | 'javascript' | 'typescript' | 'sql' | 'php' | 'yaml' | 'markdown' | 'xml'

/** A code field's editor. */
export interface VectorCode {
    language: VectorCodeLanguage
    lineNumbers: boolean
    rows: number
}

/** A date range's ends: days (`date`) or instants (`datetime`), in the properties `from` and `to` name. */
export interface VectorDateRange {
    kind: 'date' | 'datetime'
    from: string
    to: string
}

/** What a computed field is shown as. */
export type VectorComputedAs = 'text' | 'number' | 'money' | 'boolean' | 'date' | 'datetime' | 'select'

export type VectorView = 'index' | 'show' | 'create' | 'update'

/** One choice of a select (or a currency): its stored value, label and chip colour. */
export interface VectorSelectOption {
    value: string | number
    label: string
    color: string | null
}

export interface VectorRule {
    constraint: string
    args: unknown[]
}

export interface VectorRelation {
    /** hasOne/hasMany: the target's field that points back at the owner */
    inverse?: string
    kind: 'belongsTo' | 'hasOne' | 'hasMany' | 'manyToMany'
    resource: string
    titleField: string | null
    /** belongsTo: the choices are the target records whose `on` equals this form's `field` */
    dependsOn?: { field: string, on: string, label: string } | null
}

/** `any` and `all` filter a list (a multiple select's options, tags) by a comma-separated list of values. */
export type VectorOperator = 'eq' | 'ne' | 'lt' | 'lte' | 'gt' | 'gte' | 'in' | 'nin' | 'like' | 'nlike' | 'between' | 'any' | 'all' | 'null' | 'nnull'

/**
 * A resource's or field's metadata bag, as `#[Resource(meta: ...)]` and
 * `Field::meta()` declared it: namespaced keys (`vendor.key`), scalar or
 * list values. Vector publishes it and never reads it. Absent when empty.
 */
export type VectorMeta = Record<string, string | number | boolean | null | (string | number | boolean | null)[]>

export interface VectorField {
    name: string
    type: VectorFieldType
    label: string
    meta?: VectorMeta
    sortable: boolean
    searchable: boolean
    filterable: boolean
    readonly: boolean
    /** Editable in place in the list (inlineEditable()). */
    inline?: boolean
    /** Unique among the resource's records: a duplicate starts without it; an import may match by it. */
    unique?: boolean
    /** A repeater: the rows edited inside the record's form. */
    repeater?: VectorRepeater | null
    /** A tag field: free-text strings shown as chips. */
    tags?: VectorTags
    help: string | null
    /** The hint the input shows inside its empty text box (placeholder()); absent when none. */
    placeholder?: string
    component: string | null
    views: VectorView[]
    rules: VectorRule[]
    props: Record<string, unknown> | []
    summary: 'sum' | 'avg' | 'min' | 'max' | 'count' | null
    default: unknown
    hasDefault: boolean
    operators: VectorOperator[]
    nullable?: boolean
    valueType?: 'string' | 'int' | 'float' | 'bool' | 'timestamp' | 'date' | 'json'
    options?: VectorSelectOption[]
    /** A select holding several options: a list, in the order the options are declared. */
    multiple?: boolean
    /** A select whose input searches its options (searchable()). */
    autocomplete?: boolean
    /** A select shown as coloured chips (badge()). */
    badge?: boolean
    /** A flag group's storage: a bool column per option (each also filtered and sorted as `group.key`), or one JSON object. */
    storage?: 'columns' | 'json'
    /** A columns-mode flag group whose flags sort as `group.key`. */
    flagsSortable?: boolean
    relation?: VectorRelation
    conditions?: VectorFieldConditions
    /** A computed field: shown as `as`, computed on the server from the `from` fields. */
    computed?: { as: VectorComputedAs, from: string[] }
    /** A rich-text field's schema. */
    richtext?: VectorRichText
    /** A Markdown field's toolbar. */
    markdown?: { toolbar: string[] }
    /** A code field's editor: the language it highlights, its line numbers, and how many lines it shows. */
    code?: VectorCode
    /** A date range: whether its ends are days or instants, and the properties holding them. Its value is `{from, to}` or null. */
    range?: VectorDateRange
}

/** One comparison against another field of the same form. */
export interface VectorCondition {
    field: string
    op: 'eq' | 'ne' | 'in' | 'nin' | 'null' | 'nnull'
    value: unknown
}

/** Form behaviour that depends on other fields; every condition of a kind must hold. */
export interface VectorFieldConditions {
    visible: VectorCondition[]
    required: VectorCondition[]
    disabled: VectorCondition[]
}

export interface VectorFieldState {
    visible: boolean
    required: boolean
    disabled: boolean
}

export interface VectorAction {
    name: string
    label: string
    icon: string | null
    confirmation: string | null
    destructive: boolean
    standalone: boolean
    showOnIndex: boolean
    showOnDetail: boolean
    fields: VectorField[]
}

export interface VectorActionResponse {
    type: 'message' | 'danger' | 'redirect' | 'url' | 'download' | 'job'
    message: string | null
    url: string | null
    affected: number
    jobId?: number | null
}

/** The built-in cards' types; `queues` is the queue dashboard's card, which loads its own figures. */
export type VectorBuiltInWidgetType = 'stat' | 'trend' | 'partition' | 'progress' | 'table' | 'queues'

/**
 * A built-in type, or an extension type: a kebab-case name whose card the
 * application registers, through defineWidget in its runtime extension or
 * vector.widgets in its app.config. Its data is whatever the widget
 * answered, beside `type`, `range` and `cached`.
 */
export type VectorWidgetType = VectorBuiltInWidgetType | (string & {})

export interface VectorWidget {
    name: string
    label: string
    type: VectorWidgetType
    icon: string | null
    ranges: Record<string, string>
    width: 3 | 4 | 6 | 12
    cacheSeconds: number
    /** Whether the cached result is shared by every user, or kept per user. */
    cacheShared?: boolean
}

export interface VectorWidgetData {
    type: VectorWidgetType
    range: string
    cached: boolean
    format?: string
    value?: number | null
    previous?: number | null
    caption?: string | null
    points?: { x: string, y: number }[]
    total?: number | null
    slices?: { label: string, value: number, color?: string | null }[]
    target?: number
    columns?: { key: string, label: string, align?: 'start' | 'end' }[]
    rows?: Record<string, unknown>[]
    link?: string | null
}

export interface VectorDashboard {
    name: string
    label: string
    icon: string | null
    widgets: VectorWidget[]
}

export interface VectorJob {
    id: number
    kind: 'action' | 'export' | 'import'
    resource: string
    name: string
    actorId: string
    status: 'queued' | 'running' | 'done' | 'failed' | 'stalled'
    total: number | null
    processed: number
    result: Record<string, unknown> | null
    failure: string | null
    hasFile: boolean
    fileName: string | null
    createdAt: string
    updatedAt: string
    finishedAt: string | null
}

/** One watched queue on the queue dashboard: `size` null when the backend cannot count, `failed` null without failed jobs. */
export interface VectorQueue {
    name: string
    size: number | null
    clearable: boolean
    failed: number | null
}

/** What the queue dashboard's policy lets this user do; `clear` per watched queue. */
export interface VectorQueuePermissions {
    view: true
    retry: boolean
    forget: boolean
    prune: boolean
    clear: Record<string, boolean>
}

/** A failed job as the list shows it; the detail adds its redacted `args` and an always-null `trace`. */
export interface VectorFailedJob {
    id: string
    connection: string | null
    queue: string
    class: string
    attempts: number
    maxAttempts: number | null
    exception: { class: string, message: string, trace?: string | null }
    /** RFC 3339, UTC */
    failedAt: string
    args?: unknown
}

export interface VectorFailedJobPage {
    data: VectorFailedJob[]
    nextCursor: string | null
    hasMore: boolean
    limit: number
}

/** The failed-job list's filters, as the user typed them: `failedFrom`/`failedTo` are `datetime-local` values. */
export interface VectorFailedJobFilters {
    queue: string
    class: string
    failedFrom: string
    failedTo: string
}

export interface VectorRetryResult {
    id: string
    status: 'retried' | 'not_found' | 'failed'
    class: string | null
    queue: string | null
    reason: string | null
}

export interface VectorQueueMetricsCounts {
    succeeded: number
    released: number
    failed: number
    averageDurationMs: number
    maxDurationMs: number
}

/** A queue's or a job class's totals over the window; `lastProcessedAt` in unix seconds. */
export interface VectorQueueMetricsTotals extends VectorQueueMetricsCounts {
    failureRate: number | null
    lastProcessedAt: number
}

/** GET /vector/queues/metrics: per-minute buckets (unix seconds), and totals per queue and per class. */
export interface VectorQueueMetrics {
    from: number
    to: number
    bucketSeconds: number
    buckets: (VectorQueueMetricsCounts & { bucket: number })[]
    queues: (VectorQueueMetricsTotals & { queue: string })[]
    classes: (VectorQueueMetricsTotals & { class: string })[]
}

export interface VectorNotification {
    id: number
    kind: 'info' | 'success' | 'warning' | 'error'
    title: string
    body: string | null
    link: string | null
    readAt: string | null
    createdAt: string
}

export interface VectorAuditEntry {
    id: number
    event: string
    actorId: string
    /** The actor's display name, as the application's actor resolver answers it; null when it has none. */
    actorName?: string | null
    impersonatorId: string | null
    impersonatorName?: string | null
    /** The channel the write came through when it was not the admin's own hand, such as `assistant`; null or absent otherwise. */
    origin?: string | null
    /** field => `{from, to}`, or field => value on a create */
    changes: Record<string, { from: unknown, to: unknown }>
    createdAt: string
}

/** An entry of the audit across resources (GET /vector/audit). */
export interface VectorGlobalAuditEntry extends VectorAuditEntry {
    /** A resource slug, or the name a feature records under (such as `vector-queues`). */
    resource: string
    recordId: string
    /** Whether the record can be linked to: false once it no longer exists, and for a feature's own rows. */
    linked: boolean
}

/** One page of GET /vector/audit, newest first; `nextCursor` null when nothing is left. */
export interface VectorAuditPage {
    data: VectorGlobalAuditEntry[]
    nextCursor: number | null
}

export type VectorExportFormat = 'csv' | 'xlsx'

/** A language the admin can be shown in: its tag, its name in itself, and its direction. */
export interface VectorLocale {
    code: string
    name: string
    dir: 'ltr' | 'rtl'
}

export interface VectorSchemaI18n {
    locale: string
    locales: VectorLocale[]
}

/** create adds every row; update changes the records a key column finds; upsert does either. */
export type VectorImportMode = 'create' | 'update' | 'upsert'

export interface VectorImportPreview {
    headers: string[]
    rows: number
    sample: Record<string, string>[]
    mapping: Record<string, string>
}

/** One condition set, `filter[field][op] = value`, all of which must hold; values as the query string carries them. */
export type VectorFilters = Record<string, Partial<Record<VectorOperator, string>>>

/** Alternatives: any one of these condition sets may hold. */
export type VectorFilterGroup = VectorFilters[]

/**
 * The list grammar's whole filter object: field conditions, `trashed`,
 * and `or` / `and` holding more filter objects, `(a or b) and c` is
 * `{c: …, or: [{a: …}, {b: …}]}`.
 */
export interface VectorFilterQuery {
    [key: string]: Partial<Record<VectorOperator, string>> | string | VectorFilterQuery[] | undefined
}

/** The list grammar a saved view stores and a bulk "all matching" selection sends. */
export interface VectorListState {
    filter?: VectorFilterQuery
    q?: string
    sort?: string
    group?: string
    columns?: string
    perPage?: number
    summaries?: boolean
    /** The list mode the view opens in; the table when absent. */
    mode?: VectorListMode
    /** The calendar's grid, when the view opens on the calendar. */
    calendarView?: VectorCalendarView
}

export interface VectorSelection {
    ids?: (number | string)[]
    all?: { filter?: VectorFilterQuery, q?: string }
}

export interface VectorSavedView {
    id: number
    resource: string
    ownerId: string
    name: string
    shared: boolean
    isDefault: boolean
    /** the default of everyone who has none of their own */
    resourceDefault: boolean
    state: VectorListState
    mine: boolean
}

export interface VectorSettingsGroup {
    name: string
    label: string
    icon: string | null
    fields: VectorField[]
    values: Record<string, unknown>
}

export interface VectorBranding {
    title: string
    logoUrl: string | null
    primaryColor: string | null
    primaryColorDark: string | null
    theme: 'system' | 'light' | 'dark' | null
    footerText: string | null
}

export interface VectorSearchResult {
    resource: string
    resourceLabel: string
    id: number | string
    title: string
    /** the resource's searchSubtitle() field, as stored */
    subtitle?: string | null
    /** the image field to fetch the thumbnail from, when the record has one */
    image?: string | null
}

export interface VectorSort {
    field: string
    order: 'asc' | 'desc'
}

/**
 * One node of a resource's layout. Every key is present; the ones a kind
 * does not use are null or false. A `field` node names a field of the
 * resource; the others hold `children`.
 */
export interface VectorLayoutNode {
    kind: 'section' | 'tabs' | 'tab' | 'field'
    label: string | null
    description: string | null
    collapsible: boolean
    collapsed: boolean
    /** A section's or tab's grid columns (1 to 4). */
    columns: number | null
    /** A field's width: 1 or 2 columns, or the whole row; null sizes it by its type. */
    span: 1 | 2 | 'full' | null
    name: string | null
    children: VectorLayoutNode[] | null
}

/** How the form and the show page group the fields, per view. */
export interface VectorLayout {
    form: VectorLayoutNode[]
    show: VectorLayoutNode[]
}

export interface VectorResource {
    slug: string
    label: string
    labelSingular: string
    group: string | null
    icon: string | null
    meta?: VectorMeta
    primaryKey: { field: string, column?: string, type: 'int' | 'string' }
    titleField: string
    version: string | null
    fields: VectorField[]
    table: {
        columns: string[]
        defaultSort: VectorSort[]
        perPage: number
        perPageOptions: number[]
        maxPerPage: number
        search: string[]
        groupable: string[]
        summaries: string[]
        exportLimit: number
        bulkLimit: number
        /** The list's offset pages carry no total: previous and next only. Optional for a descriptor from before it existed. */
        withoutCount?: boolean
        /** The list pages by cursor: no sort, grouping, page numbers, total or summaries. Optional for a descriptor from before it existed. */
        cursorPaging?: boolean
    }
    show: { fields: string[] }
    /** Whether a record may be duplicated into a new one's form. */
    replicable?: boolean
    /** Sections, tabs and spans; null when the resource declares none. Optional for a descriptor from before layout existed. */
    layout?: VectorLayout | null
    softDelete: { field: string } | null
    /** what a global search result shows besides its title */
    searchResult?: { subtitle: string | null, image: string | null }
    /** Whether global search covers this resource. */
    globallySearchable?: boolean
    actions: VectorAction[]
    widgets: VectorWidget[]
    permissions: { viewAny: boolean, create: boolean, update: boolean, delete: boolean, export: boolean, setDefaultView?: boolean }
    /** The calendar the list offers beside the table; null or absent for none. */
    calendar?: VectorCalendar | null
    /** The board the list offers beside the table; null or absent for none. */
    board?: VectorBoard | null
}

/** A resource's calendar: the records as events, placed by a date or datetime field. */
export interface VectorCalendar {
    start: string
    /** The field an event ends at, of the start's type; null for events that last an instant or a day. */
    end: string | null
    title: string
    /** A single select whose option colours colour the events; null for the primary colour. */
    color: string | null
    /** Events show on the days they span, without a time of day: always for date fields. */
    allDay: boolean
}

/** A resource's board: one column per option of the single select `field`. */
export interface VectorBoard {
    field: string
    title: string
    /** The integer field that orders a column's cards and enables reordering; null for the default sort. */
    position: string | null
}

/** How the list shows its records: the table, the calendar or the board. */
export type VectorListMode = 'table' | 'calendar' | 'board'

/** The calendar's grid: a month, a week, or one day. */
export type VectorCalendarView = 'month' | 'week' | 'day'

export interface VectorRecordPermissions {
    update: boolean
    delete: boolean
    restore: boolean
    forceDelete: boolean
    actions: string[]
}

export interface VectorMenuGroup {
    label: string
    resources: string[]
}

/**
 * `capabilities.ai` as GET /vector/schema publishes it for the signed-in
 * user (kinetis/vector-ai's AiShellContributor): which AI features the
 * admin offers them (each flag the very check its endpoint makes) and
 * what is kept from the model.
 */
export interface AiCapabilities {
    filters?: boolean
    assistant?: boolean
    assistantWrites?: boolean
    writing?: boolean
    /** The resources kept from the model whole, `{slug: true}`. */
    excluded?: Record<string, unknown>
    /** The fields kept back of the others, `{slug: [field, …]}`. */
    excludedFields?: Record<string, unknown>
    /**
     * The text fields writing help is not offered on, `{slug: [field, …]}`:
     * kept back, a unique string (an identifier, such as a SKU), or a field
     * with the `ai.writing` meta false. When absent, writing help is off
     * only where something is kept back.
     */
    noWriting?: Record<string, unknown>
}

export interface VectorSchema {
    version: number
    resources: Record<string, VectorResource>
    menu: VectorMenuGroup[]
    settings: { name: string, label: string, icon: string | null }[]
    dashboards: { name: string, label: string, icon: string | null }[]
    /**
     * `exportFormats`: what the export menu offers, csv always, xlsx where the server can write it (in the queue).
     * `queues`: the queue dashboard is there for this user (a queue configured, the policy lets them view);
     * `failedJobs`: it shows failed jobs too (kinetis/queue-failed-jobs installed and wired). Absent is false.
     * `queueMetrics`: it shows the job metrics too (VECTOR_QUEUE_METRICS not turned off). Absent is false.
     * `ai`: the AI features kinetis/vector-ai offers this user; absent where it is not installed.
     * Any other key is a package's own, published by its #[ShellContributor] under its name: an object.
     */
    capabilities: { audit?: boolean, impersonation: boolean, queue: boolean, uploads?: boolean, exportFormats?: VectorExportFormat[], queues?: boolean, failedJobs?: boolean, queueMetrics?: boolean, ai?: AiCapabilities } & { [contributor: string]: unknown }
    branding: VectorBranding | null
    /** The language this descriptor is in, and the ones this user may switch to. */
    i18n?: VectorSchemaI18n
    /** ISO 4217 exponents of the currencies whose minor unit is not a hundredth */
    minorUnits?: Record<string, number>
    /** The @kinetis/vector-ui release kinetis/vector pins; null when it pins none. */
    ui: { expected: string | null }
}

export interface VectorMe {
    id: number | string
    name: string | null
    preferences: Record<string, unknown>
    impersonator: number | string | null
    unreadNotifications: number
}

export interface VectorRelationValue {
    id: number | string
    label: string
    /** A choice list's option only: the target's search subtitle, when declared and visible. */
    subtitle?: string | null
    /** A choice list's option only: the image field to fetch its thumbnail from, when the record has one. */
    image?: string | null
}

export interface VectorUploaded {
    key: string
    name: string | null
    size: number
    type: string
}

export interface VectorCountValue {
    count: number
}

export type VectorRecord = Record<string, unknown> & { id: number | string }

/** An offset page. A withoutCount resource's has `total` and `lastPage` null and says whether another page follows. */
export interface VectorPage {
    data: VectorRecord[]
    currentPage: number
    perPage: number
    total: number | null
    lastPage: number | null
    hasMore?: boolean
    summaries?: Record<string, number | null>
}

/** A keyset page: the cursor of the next one, null after the last. */
export interface VectorCursorPage {
    data: VectorRecord[]
    nextCursor: string | null
    hasMore: boolean
    perPage: number
}

export function fieldProps(field: VectorField): Record<string, unknown> {
    return Array.isArray(field.props) ? {} : field.props
}
