<?php

declare(strict_types=1);

namespace Kinetis\Vector\Translation;

use Kinetis\Validation\Violation;

/**
 * Every violation message Vector raises: its kinetis/i18n key in the
 * `validation` domain, prefixed `vector_` because every package shares
 * that domain, the wire code its clients switch on, and the English ICU
 * pattern, which `lang/en/validation.php` publishes and every other
 * locale's catalogue translates. A violation's parameters are the
 * pattern's arguments, so the sentence is rebuilt in any language from
 * them alone.
 */
final class VectorViolations
{
    /** @var array<string, array{string, string}> key => [code, English pattern] */
    public const array MESSAGES = [
        'vector_confirmation_mismatch.name_queue_clear_exactly' => ['confirmation_mismatch', 'must be the name of the queue to clear, exactly.'],
        'vector_count_out_of_range.most_rows' => ['count_out_of_range', 'holds more than {max} rows, the most this repeater edits.'],
        'vector_count_out_of_range.rows' => ['count_out_of_range', 'must hold {min} to {max} rows.'],
        'vector_date_too_early.day' => ['date_too_early', 'must be on or after {min}.'],
        'vector_date_too_early.instant' => ['date_too_early', 'must be at or after {min}.'],
        'vector_date_too_late.day' => ['date_too_late', 'must be on or before {max}.'],
        'vector_date_too_late.instant' => ['date_too_late', 'must be at or before {max}.'],
        'vector_duplicate.mapped_twice' => ['duplicate', '"{field}" is mapped twice.'],
        'vector_invalid.cursor' => ['invalid', 'must be the nextCursor of a page.'],
        'vector_invalid.date_or_instant' => ['invalid', 'must be a date (YYYY-MM-DD) or an ISO 8601 date and time with its offset.'],
        'vector_invalid.identifier' => ['invalid', 'must be an identifier of at most 191 characters.'],
        'vector_invalid.names' => ['invalid', 'must be a name or a list of at most 50 names.'],
        'vector_invalid.not_value_field_accepts' => ['invalid', 'is not a value this field accepts.'],
        'vector_invalid.true_false' => ['invalid', 'must be true or false.'],
        'vector_invalid_attribute.align' => ['invalid_attribute', 'must be left, center, right or null.'],
        'vector_invalid_attribute.cells' => ['invalid_attribute', 'must be a whole number of cells.'],
        'vector_invalid_attribute.empty' => ['invalid_attribute', 'must be empty.'],
        'vector_invalid_attribute.heading_level' => ['invalid_attribute', 'must be a heading level from 1 to 6.'],
        'vector_invalid_attribute.image' => ['invalid_attribute', 'is not an image uploaded for this field.'],
        'vector_invalid_attribute.language' => ['invalid_attribute', 'is not a language name.'],
        'vector_invalid_attribute.link' => ['invalid_attribute', 'must be an http(s), mailto or relative link.'],
        'vector_invalid_attribute.pixels' => ['invalid_attribute', 'must be a size in pixels.'],
        'vector_invalid_attribute.rel' => ['invalid_attribute', 'must be noopener, noreferrer or nofollow.'],
        'vector_invalid_attribute.target' => ['invalid_attribute', 'must be _blank or null.'],
        'vector_invalid_attribute.text' => ['invalid_attribute', 'must be text.'],
        'vector_invalid_attribute.url' => ['invalid_attribute', 'must be a URL.'],
        'vector_invalid_attribute.whole_number' => ['invalid_attribute', 'must be a whole number.'],
        'vector_invalid_attribute.widths' => ['invalid_attribute', 'must be a list of widths.'],
        'vector_invalid_choice.create_update_upsert' => ['invalid_choice', 'must be create, update or upsert.'],
        'vector_invalid_choice.delete_restore_forcedelete_update' => ['invalid_choice', 'must be delete, restore, forceDelete or update.'],
        'vector_invalid_choice.depends_on' => ['invalid_choice', 'is not a choice for this {field}.'],
        'vector_invalid_choice.export_format' => ['invalid_choice', 'must be one of: {choices}.'],
        'vector_invalid_choice.export_format_queue' => ['invalid_choice', 'must be one of: {choices}. An XLSX export runs in the queue, which is not configured.'],
        'vector_invalid_choice.import_key' => ['invalid_choice', 'must be the resource\'\'s key or a unique field: {keys}.'],
        'vector_invalid_choice.key_not_mapped' => ['invalid_choice', '"{key}" must be mapped to a column.'],
        'vector_invalid_choice.language_switched_on' => ['invalid_choice', 'must be a language that is switched on.'],
        'vector_invalid_choice.list_mode' => ['invalid_choice', 'must be one of the list modes this resource offers: {modes}.'],
        'vector_invalid_choice.mapping_not_accepted' => ['invalid_choice', '"{field}" is not a field this resource accepts on {mode, select, upsert {create or update} other {{mode}}}.'],
        'vector_invalid_choice.month_week_day' => ['invalid_choice', 'must be month, week or day.'],
        'vector_invalid_choice.not_language_on_offer' => ['invalid_choice', 'is not a language on offer.'],
        'vector_invalid_choice.not_one_allowed_currencies' => ['invalid_choice', 'is not one of the allowed currencies.'],
        'vector_invalid_choice.not_one_allowed_values' => ['invalid_choice', 'is not one of the allowed values.'],
        'vector_invalid_choice.not_one_options' => ['invalid_choice', 'is not one of the options.'],
        'vector_invalid_choice.not_queue_dashboard_watches' => ['invalid_choice', 'is not a queue this dashboard watches.'],
        'vector_invalid_date.not_valid_date' => ['invalid_date', 'is not a valid date.'],
        'vector_invalid_document.document_json_text' => ['invalid_document', 'must be the document as JSON text.'],
        'vector_invalid_document.not_document_not_valid' => ['invalid_document', 'is not a document: it is not valid JSON, or it nests too deeply.'],
        'vector_invalid_document.not_document_root_type' => ['invalid_document', 'is not a document: its root must be \'{\'"type": "doc", "content": [...]\'}\'.'],
        'vector_invalid_file.media_type' => ['invalid_file', 'must be {accept}.'],
        'vector_invalid_file.not_file_uploaded_field' => ['invalid_file', 'is not a file uploaded for this field.'],
        'vector_invalid_file.partial' => ['invalid_file', 'did not arrive whole; upload it again.'],
        'vector_invalid_file.too_large' => ['invalid_file', 'is larger than {size}.'],
        'vector_invalid_format.fully_qualified_class_name' => ['invalid_format', 'must be a fully-qualified class name.'],
        'vector_invalid_format.not_cursor_endpoint_returned' => ['invalid_format', 'is not a cursor this endpoint returned.'],
        'vector_invalid_format.rfc_3339_date_time' => ['invalid_format', 'must be an RFC 3339 date and time in whole seconds, such as 2026-11-02T09:30:00Z.'],
        'vector_invalid_format.unix_time_in_whole' => ['invalid_format', 'must be a unix time in whole seconds, such as 1800000000.'],
        'vector_invalid_json.json_object' => ['invalid_json', 'must be a JSON object.'],
        'vector_invalid_json.request_body_not_valid' => ['invalid_json', 'The request body is not valid JSON.'],
        'vector_invalid_key.key_value' => ['invalid_key', 'has a key that is empty, holds a NUL character or is longer than {max} characters.'],
        'vector_invalid_key.not_preference_key' => ['invalid_key', 'is not a preference key.'],
        'vector_invalid_node.extra_keys' => ['invalid_node', 'carries {keys}, which a node does not have.'],
        'vector_invalid_node.list' => ['invalid_node', 'must be a list.'],
        'vector_invalid_node.list_nodes' => ['invalid_node', 'must be a list of nodes.'],
        'vector_invalid_node.node' => ['invalid_node', 'must be a node.'],
        'vector_invalid_node.non_empty_text' => ['invalid_node', 'must be non-empty text.'],
        'vector_invalid_node.object' => ['invalid_node', 'must be an object.'],
        'vector_not_allowed.attribute' => ['not_allowed', 'is not an attribute of {type}.'],
        'vector_not_allowed.missing' => ['not_allowed', 'is missing.'],
        'vector_not_allowed.type' => ['not_allowed', 'is "{type}", which this field does not allow.'],
        'vector_not_found.no_record' => ['not_found', 'names no {resource} record.'],
        'vector_not_found.record' => ['not_found', 'names a {resource} record that does not exist.'],
        'vector_not_revertable.changed_no_field_you' => ['not_revertable', 'changed no field you can edit.'],
        'vector_not_revertable.event' => ['not_revertable', 'is a {event}; only an update can be reverted.'],
        'vector_not_revertable.truncated' => ['not_revertable', 'recorded no earlier value of {field}: it nested too deeply to store.'],
        'vector_null_not_allowed.may_not_null' => ['null_not_allowed', 'may not be null.'],
        'vector_out_of_range.column' => ['out_of_range', 'is outside the range the database column allows.'],
        'vector_out_of_range.metrics_window' => ['out_of_range', 'the window from from to to spans at most {max} minutes (7 days).'],
        'vector_out_of_range.not_before_failedfrom' => ['out_of_range', 'must not be before failedFrom.'],
        'vector_out_of_range.not_before_from' => ['out_of_range', 'must not be before from.'],
        'vector_out_of_range.whole_number' => ['out_of_range', 'must be a whole number from 1 to {max}.'],
        'vector_range_incomplete.required_when_other_end' => ['range_incomplete', 'is required when the other end of the range is set.'],
        'vector_range_reversed.not_before_start_range' => ['range_reversed', 'must not be before the start of the range.'],
        'vector_read_only.not_edited_here' => ['read_only', 'is not edited here.'],
        'vector_read_only.read_only' => ['read_only', 'is read-only.'],
        'vector_required.1_80_characters' => ['required', 'must be 1 to 80 characters.'],
        'vector_required.give_exactly_one_hours' => ['required', 'give exactly one of hours or days.'],
        'vector_required.map_least_one_column' => ['required', 'must map at least one column.'],
        'vector_required.matches_row_record_cannot' => ['required', 'matches the row to a record and cannot be empty.'],
        'vector_required.min_rows' => ['required', 'must hold at least {min} rows.'],
        'vector_required.name_least_one_field' => ['required', 'must name at least one field to change.'],
        'vector_required.required' => ['required', 'is required.'],
        'vector_required.while_value' => ['required', 'is required while {field} holds a value.'],
        'vector_requires_one_resource.record_needs_exactly_one' => ['requires_one_resource', 'record needs exactly one resource.'],
        'vector_requires_shared.needs_view_shared_with' => ['requires_shared', 'needs the view to be shared with every admin.'],
        'vector_too_deep.levels' => ['too_deep', 'nests deeper than {max} levels.'],
        'vector_too_deep.nests_too_deeply' => ['too_deep', 'nests too deeply.'],
        'vector_too_large.kib' => ['too_large', 'is larger than {max} KiB.'],
        'vector_too_large.most_16_kib' => ['too_large', 'must be at most 16 KiB.'],
        'vector_too_large.nodes' => ['too_large', 'holds more than {max} nodes.'],
        'vector_too_long.characters' => ['too_long', 'may be at most {max} characters.'],
        'vector_too_long.column' => ['too_long', 'is longer than the database column allows.'],
        'vector_too_many.preference_keys' => ['too_many', 'An account holds at most {max} preference keys.'],
        'vector_too_many_entries.entries' => ['too_many_entries', 'may hold at most {max} entries.'],
        'vector_too_many_entries.tags' => ['too_many_entries', 'may hold at most {max} tags.'],
        'vector_type_mismatch.changes' => ['type_mismatch', 'must hold 1 to {max} changes.'],
        'vector_type_mismatch.date' => ['type_mismatch', 'must be a date as YYYY-MM-DD.'],
        'vector_type_mismatch.date_range' => ['type_mismatch', 'must be a date range.'],
        'vector_type_mismatch.date_range_from_to' => ['type_mismatch', 'must be a date range as from/to.'],
        'vector_type_mismatch.failed_job_ids' => ['type_mismatch', 'must be a list of 1 to {max} failed-job ids, each 32 lowercase hex digits.'],
        'vector_type_mismatch.from_to' => ['type_mismatch', 'must be an object of from and to.'],
        'vector_type_mismatch.identifier' => ['type_mismatch', 'must be an identifier.'],
        'vector_type_mismatch.ids' => ['type_mismatch', 'must be a list of 1 to {max} identifiers.'],
        'vector_type_mismatch.ids_or_all' => ['type_mismatch', 'must be a list of 1 to {max} identifiers, or pass all: \'{\'filter, q\'}\'.'],
        'vector_type_mismatch.instant' => ['type_mismatch', 'must be an ISO 8601 date or date-time.'],
        'vector_type_mismatch.integer' => ['type_mismatch', 'must be an integer.'],
        'vector_type_mismatch.json_document' => ['type_mismatch', 'must be a JSON object or array.'],
        'vector_type_mismatch.json_no_nul' => ['type_mismatch', 'must be a JSON document with no key starting with a NUL character.'],
        'vector_type_mismatch.json_object' => ['type_mismatch', 'must be a JSON object.'],
        'vector_type_mismatch.json_rows' => ['type_mismatch', 'must be a JSON list of rows.'],
        'vector_type_mismatch.json_text_values' => ['type_mismatch', 'must be a JSON object of text values.'],
        'vector_type_mismatch.list_id_version_values' => ['type_mismatch', 'must be a list of \'{\'id, version, values\'}\' objects.'],
        'vector_type_mismatch.list_identifiers' => ['type_mismatch', 'must be a list of identifiers.'],
        'vector_type_mismatch.list_rows' => ['type_mismatch', 'must be a list of rows.'],
        'vector_type_mismatch.number' => ['type_mismatch', 'must be a number.'],
        'vector_type_mismatch.object' => ['type_mismatch', 'must be an object.'],
        'vector_type_mismatch.object_field_values' => ['type_mismatch', 'must be an object of field values.'],
        'vector_type_mismatch.option_flags' => ['type_mismatch', 'must be an object of option keys to true or false.'],
        'vector_type_mismatch.option_values' => ['type_mismatch', 'must be a list of option values.'],
        'vector_type_mismatch.request_body_json_object' => ['type_mismatch', 'The request body must be a JSON object.'],
        'vector_type_mismatch.request_body_object_preference' => ['type_mismatch', 'The request body must be an object of preference keys.'],
        'vector_type_mismatch.single_value' => ['type_mismatch', 'must be a single value.'],
        'vector_type_mismatch.string' => ['type_mismatch', 'must be a string.'],
        'vector_type_mismatch.tags' => ['type_mismatch', 'must be a list of tags.'],
        'vector_type_mismatch.text' => ['type_mismatch', 'must be text.'],
        'vector_type_mismatch.text_values' => ['type_mismatch', 'must be an object of text values.'],
        'vector_type_mismatch.true_false' => ['type_mismatch', 'must be true or false.'],
        'vector_type_mismatch.value_not_text' => ['type_mismatch', 'has a value under "{key}" that is not text.'],
        'vector_unexpected_field.matches_rows_records_which' => ['unexpected_field', 'matches rows to records, which a create-only import does not do.'],
        'vector_unexpected_field.not_end_date_range' => ['unexpected_field', 'is not an end of a date range; send from and to.'],
        'vector_unexpected_field.not_field_resource_accepts' => ['unexpected_field', 'is not a field this resource accepts.'],
        'vector_unexpected_field.not_field_row' => ['unexpected_field', 'is not a field of this row.'],
        'vector_unexpected_field.not_file_field' => ['unexpected_field', 'is not a file or image field of {resource}.'],
        'vector_unexpected_field.not_input_accepts' => ['unexpected_field', 'is not an input this accepts.'],
        'vector_unexpected_field.not_many_many_field' => ['unexpected_field', 'is not a many-to-many field this resource edits.'],
        'vector_unique.already_taken' => ['unique', 'is already taken.'],
        'vector_unique.already_used_by_another' => ['unique', 'is already used by another row.'],
        'vector_unique.conflicts_with_existing_record' => ['unique', 'conflicts with an existing record.'],
        'vector_unique.has_row_conflicts_with' => ['unique', 'has a row that conflicts with an existing record.'],
        'vector_unknown_parameter.filter' => ['unknown_parameter', 'is not a filter; the filters are {known}.'],
        'vector_unknown_parameter.metrics' => ['unknown_parameter', 'is not a metrics parameter; the parameters are {known}.'],
        'vector_unknown_row.not_row_record' => ['unknown_row', 'is not a row of this record.'],
        'vector_url.http_https_url' => ['url', 'must be an http or https URL.'],
    ];

    /**
     * The violation for one of Vector's messages, in English; the
     * request's language replaces it on the way out (ViolationTranslator).
     *
     * @param list<string|int> $path
     * @param array<string, scalar|list<scalar>|null> $parameters
     */
    public static function of(array $path, string $key, array $parameters = []): Violation
    {
        return ViolationCatalogues::violation(self::MESSAGES, $path, $key, $parameters);
    }

    /** @return array<string, string> key => English pattern, the `en` catalogue */
    public static function english(): array
    {
        return array_map(static fn (array $message): string => $message[1], self::MESSAGES);
    }
}
