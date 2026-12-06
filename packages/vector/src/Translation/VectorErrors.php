<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

/**
 * The refusals Vector words itself, a person reads and its catalogues
 * translate: each English ICU pattern under its key of the `vector`
 * domain, published by `lang/en/vector.php`. A refusal's message is read
 * back into the pattern's `{name}` arguments (ExceptionCatalogues), so
 * nothing at the throw site names a key. The list grammar's refusals,
 * which a client's developer reads, stay English.
 */
final class VectorErrors
{
    public const string DOMAIN = 'vector';

    /** @var array<string, string> key => English pattern */
    public const array MESSAGES = [
        'error.action_cannot_run' => 'The action "{name}" cannot run on record {id}.',
        'error.action_unavailable' => 'The action "{name}" is not available to this account.',
        'error.already_yourself' => 'You are already yourself.',
        'error.audit_entry_missing' => 'No audit entry {entry}.',
        'error.audit_entry_missing_for' => 'No audit entry {entry} for this {resource}.',
        'error.audit_forbidden' => 'This account may not browse the audit.',
        'error.bulk_limit' => 'At most {max} records can be handled at once.',
        'error.chosen_too_many' => 'At most {max} chosen records are resolved at once, not {count}.',
        'error.create_forbidden' => 'This account may not create records here.',
        'error.create_or_update_forbidden' => 'This account may not create or update records here.',
        'error.create_or_update_record_forbidden' => 'This account may not create records here or update this record.',
        'error.create_unsupported' => 'This resource cannot create records: {reason}',
        'error.csv_no_header' => 'The file has no header row.',
        'error.csv_too_many_rows' => 'The file has more than {max} rows; split it.',
        'error.dashboard_unavailable' => 'This dashboard is not available to this account.',
        'error.default_view_race' => 'Another default view was saved at the same time. Reload the views and choose the default again.',
        'error.export_too_large' => 'The selection matches {matches} records; this export serializes at most {limit}. Narrow the filter.',
        'error.impersonate_forbidden' => 'This account may not impersonate.',
        'error.impersonation_active' => 'Stop the current impersonation first.',
        'error.impersonation_unsupported' => 'This application does not support impersonation.',
        'error.import_no_record' => 'No {resource} has this {key}.',
        'error.jobs_need_actor_resolver' => 'Background jobs need an ActorResolverInterface bound by the application.',
        'error.jobs_need_queue' => 'Background jobs need a queue: set QUEUE_CONNECTION, or VECTOR_QUEUE_CONNECTION for a queue of Vector\'\'s own.',
        'error.no_admin_access' => 'This account has no access to the admin.',
        'error.no_soft_delete' => '{resource} does not soft-delete; only delete applies.',
        'error.nobody_impersonated' => 'Nobody is being impersonated.',
        'error.queue_cannot_clear' => 'This queue backend cannot discard waiting jobs.',
        'error.queue_connection_unset' => 'VECTOR_QUEUE_CONNECTION names the queue connection "{connection}", but {key} is not set.',
        'error.queue_forbidden' => 'This account may not do that on the queue dashboard.',
        'error.queue_missing' => 'No queue by that name is on this dashboard.',
        'error.queue_named_missing' => 'No queue named "{queue}" is on this dashboard.',
        'error.record_changed_since' => 'This {resource} record changed since that entry ({fields}). Revert those changes first, or edit it by hand.',
        'error.record_missing' => 'No {resource} record has the identifier "{id}".',
        'error.record_stale' => 'This {resource} record was changed by someone else. Reload it and apply your change again.',
        'error.repeater_too_many_rows' => 'This record holds more than {max} {field} rows, the most the repeater edits.',
        'error.resource_missing' => 'No resource is registered as "{slug}".',
        'error.selection_too_large' => 'The selection matches more than {limit} records; at most {limit} can be handled at once. Narrow the filter.',
        'error.settings_forbidden' => 'This account may not manage these settings.',
        'error.storage_connection_unset' => 'VECTOR_STORAGE_CONNECTION names the storage connection "{connection}", but {key} is not set.',
        'error.update_forbidden' => 'This account may not update records here.',
        'error.update_unsupported' => 'This resource\'\'s records cannot be changed once created: {reason}.',
        'error.uploads_need_filesystem' => 'Uploads need a filesystem: set FILESYSTEM_DRIVER, or VECTOR_STORAGE_CONNECTION for storage of Vector\'\'s own.',
        'error.uploads_need_storage' => 'Uploads need kinetis/storage.',
        'error.view_owner' => 'Only the owner of a view changes it.',
        'error.view_resource_forbidden' => 'This account may not view this resource.',
        'error.widget_no_range' => '{name} takes no range.',
        'error.widget_range' => '"{range}" is not a range of {name}; use {ranges}.',
        'error.widget_unavailable' => 'The widget {name} is not available to this account.',
    ];
}
