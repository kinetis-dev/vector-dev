<?php

declare(strict_types=1);

// Ukrainian (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'має бути друкованим ASCII без пробілів, не більше {max} символів.',
    'vector_ai_invalid.approval_id' => 'має бути ідентифікатором схвалення: «apr_» і 26 літер або цифр.',
    'vector_ai_invalid.conversation_id' => 'має містити від 1 до {max} літер, цифр, «-» або «_».',
    'vector_ai_invalid.format' => 'має бути plain або markdown.',
    'vector_ai_invalid.last_message' => 'має закінчуватися повідомленням користувача або ухваленим рішенням щодо схвалення.',
    'vector_ai_invalid.message_text' => 'має бути текстом довжиною від 1 до {max} символів.',
    'vector_ai_invalid.messages' => 'має бути списком від 1 до {max} повідомлень.',
    'vector_ai_invalid.operation' => 'має бути одним із: {choices}.',
    'vector_ai_invalid.record_id' => 'має бути ідентифікатором запису довжиною не більше 64 символів.',
    'vector_ai_invalid.role' => 'має бути «user», «assistant» або «approval».',
    'vector_ai_invalid.text_at_most' => 'має бути текстом довжиною не більше {max} символів.',
    'vector_ai_invalid_json.request_body_object' => 'Тіло запиту має бути об’єктом JSON.',
    'vector_ai_model_not_allowed.models' => 'не є моделлю, яку дозволяє {provider}: {models}.',
    'vector_ai_required.locale' => 'обов’язкове для translate: мовний тег, наприклад de або pt-BR.',
    'vector_ai_too_large.body' => 'Тіло запиту більше за {max} байтів.',
    'vector_ai_too_long.characters' => 'може містити не більше {max} символів.',
    'vector_ai_too_long.text_at_most' => 'має бути текстом довжиною не більше {max} символів.',
    'vector_ai_unknown_provider.known' => 'не є налаштованим постачальником: {known}.',
    'vector_ai_unknown_provider.none' => 'Не налаштовано жодного постачальника ШІ; оператор перелічує їх у VECTOR_AI_PROVIDERS.',
];
