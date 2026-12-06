<?php

declare(strict_types=1);

namespace Kinetis\VectorAi\Translation;

use Kinetis\Validation\Violation;
use Kinetis\Vector\Translation\ViolationCatalogues;

/**
 * What kinetis/vector-ai words itself, in English ICU patterns its
 * catalogues under `lang/` translate: the violations it raises, keyed in
 * the shared `validation` domain with the `vector_ai_` prefix and keeping
 * their wire codes, and the refusals and failures a person reads, keyed
 * in its own `vector-ai` domain. Vector's locale middleware puts both in
 * the request's language.
 */
final class AiMessages
{
    public const string DOMAIN = 'vector-ai';

    /** @var array<string, array{string, string}> key => [code, English pattern] */
    public const array VIOLATIONS = [
        'vector_ai_invalid.api_key' => ['invalid', 'must be printable ASCII without spaces, at most {max} characters.'],
        'vector_ai_invalid.approval_id' => ['invalid', 'must be an approval id, "apr_" and 26 letters or digits.'],
        'vector_ai_invalid.conversation_id' => ['invalid', 'must be 1 to {max} letters, digits, "-" or "_".'],
        'vector_ai_invalid.format' => ['invalid', 'must be plain or markdown.'],
        'vector_ai_invalid.last_message' => ['invalid', 'must end with the user\'\'s message or a decided approval.'],
        'vector_ai_invalid.message_text' => ['invalid', 'must be text of 1 to {max} characters.'],
        'vector_ai_invalid.messages' => ['invalid', 'must be a list of 1 to {max} messages.'],
        'vector_ai_invalid.operation' => ['invalid', 'must be one of {choices}.'],
        'vector_ai_invalid.record_id' => ['invalid', 'must be a record id of at most 64 characters.'],
        'vector_ai_invalid.role' => ['invalid', 'must be "user", "assistant" or "approval".'],
        'vector_ai_invalid.text_at_most' => ['invalid', 'must be text of at most {max} characters.'],
        'vector_ai_invalid_json.request_body_object' => ['invalid_json', 'The request body must be a JSON object.'],
        'vector_ai_model_not_allowed.models' => ['model_not_allowed', 'is not a model {provider} allows: {models}.'],
        'vector_ai_required.locale' => ['required', 'is required for translate: a language tag such as de or pt-BR.'],
        'vector_ai_too_large.body' => ['too_large', 'The request body is larger than {max} bytes.'],
        'vector_ai_too_long.characters' => ['too_long', 'must be at most {max} characters.'],
        'vector_ai_too_long.text_at_most' => ['too_long', 'must be text of at most {max} characters.'],
        'vector_ai_unknown_provider.known' => ['unknown_provider', 'is not a configured provider: {known}.'],
        'vector_ai_unknown_provider.none' => ['unknown_provider', 'No AI provider is configured; the operator lists them in VECTOR_AI_PROVIDERS.'],
    ];

    /** @var array<string, string> key => English pattern, in the `vector-ai` domain */
    public const array ERRORS = [
        'error.approvals_forbidden' => 'The assistant may not make changes for this account.',
        'error.assistant_unavailable' => 'The assistant is not available to this account.',
        'error.assistant_unconfigured' => 'The assistant is not configured: {reason}',
        'error.body_too_large' => 'The request body is larger than {max} bytes.',
        'error.configure_forbidden' => 'This account may not configure AI.',
        'error.field_kept_from_ai' => 'This field of {resource} is kept from AI.',
        'error.field_not_on_detail' => 'This field of {resource} is not on its detail view, so its text cannot be read for proposals: show it there, or propose rewrites of another field.',
        'error.field_not_on_form' => 'This field of {resource} cannot be written on the {view} form.',
        'error.filters_unavailable' => 'Plain-language filters are not available to this account.',
        'error.filters_unconfigured' => 'Plain-language filters are not configured: {reason}',
        'error.key_from_environment' => 'The key of "{provider}" is managed by the environment.',
        'error.list_forbidden' => 'This account may not list {resource}.',
        'error.no_api_key_type' => 'A {type} provider takes no API key.',
        'error.no_field' => '{resource} has no field {field}.',
        'error.no_fields_to_filter' => '{resource} has no field a filter could name.',
        'error.no_proposal' => 'There is no such proposal.',
        'error.no_record' => '{resource} has no record {id}.',
        'error.nothing_matches' => '{field}: nothing matches "{words}".',
        'error.password_never_sent' => 'A password field is never sent to AI.',
        'error.proposal_expired' => 'This proposal expired before it was decided.',
        'error.resource_kept_from_ai' => '{resource} is kept from AI.',
        'error.secret_key_missing' => 'Set {key} to store provider keys.',
        'error.several_match' => '{field}: several records match "{words}"; name one of them.',
        'error.text_fields_only' => 'Writing help works on text, Markdown and rich-text fields only.',
        'error.unknown_provider' => '"{provider}" is not a configured AI provider.',
        'error.update_record_forbidden' => 'This account may not update this record of {resource}.',
        'error.view_forbidden' => 'This account may not {view} {resource}.',
        'error.writing_off' => 'Writing help is off for this field of {resource}.',
        'error.writing_unavailable' => 'Writing help is not available to this account.',
        'error.writing_unconfigured' => 'Writing help is not configured: {reason}',
        'failure.invalid_request' => 'The AI provider could not use the request.',
        'failure.model_not_allowed' => 'The model "{model}" is not one {provider} allows.',
        'failure.no_key' => 'The AI provider "{provider}" has no API key: set it in the environment, or store one in the AI settings.',
        'failure.no_model' => 'No model is chosen for {feature}.',
        'failure.no_provider' => 'No AI provider is configured.',
        'failure.no_provider_chosen' => 'No AI provider is chosen for {feature}.',
        'failure.provider_not_configured' => 'The AI provider "{provider}" the settings name is not configured.',
        'failure.refused' => 'The AI provider refused the request.',
        'failure.run_failed' => 'The run failed.',
        'failure.timeout' => 'The AI provider did not answer in time.',
        'failure.too_large' => 'The AI provider\'\'s answer was larger than allowed.',
        'failure.unavailable' => 'The AI provider is not available.',
    ];

    /**
     * @var array<string, array<string, list<string>>> key => argument => the only values
     *     vector-ai gives it, so the pattern reads no sentence the application worded
     */
    public const array ERROR_CHOICES = [
        // WritingGuard::writable(): the form a field is written on
        'error.view_forbidden' => ['view' => ['create', 'update']],
    ];

    /**
     * @param list<string|int> $path
     * @param array<string, scalar|list<scalar>|null> $parameters
     */
    public static function violation(array $path, string $key, array $parameters = []): Violation
    {
        return ViolationCatalogues::violation(self::VIOLATIONS, $path, $key, $parameters);
    }

    /** @return array<string, string> key => English pattern, the `en` validation catalogue */
    public static function englishViolations(): array
    {
        return array_map(static fn (array $message): string => $message[1], self::VIOLATIONS);
    }
}
