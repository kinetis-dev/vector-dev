<?php

declare(strict_types=1);

// Russian (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'должно быть печатаемым ASCII без пробелов, не более {max} символов.',
    'vector_ai_invalid.approval_id' => 'должно быть идентификатором одобрения: «apr_» и 26 букв или цифр.',
    'vector_ai_invalid.conversation_id' => 'должно содержать от 1 до {max} букв, цифр, «-» или «_».',
    'vector_ai_invalid.format' => 'должно быть plain или markdown.',
    'vector_ai_invalid.last_message' => 'должно заканчиваться сообщением пользователя или принятым решением по одобрению.',
    'vector_ai_invalid.message_text' => 'должно быть текстом длиной от 1 до {max} символов.',
    'vector_ai_invalid.messages' => 'должно быть списком от 1 до {max} сообщений.',
    'vector_ai_invalid.operation' => 'должно быть одним из: {choices}.',
    'vector_ai_invalid.record_id' => 'должно быть идентификатором записи длиной не более 64 символов.',
    'vector_ai_invalid.role' => 'должно быть «user», «assistant» или «approval».',
    'vector_ai_invalid.text_at_most' => 'должно быть текстом длиной не более {max} символов.',
    'vector_ai_invalid_json.request_body_object' => 'Тело запроса должно быть объектом JSON.',
    'vector_ai_model_not_allowed.models' => 'не является моделью, которую разрешает {provider}: {models}.',
    'vector_ai_required.locale' => 'обязательно для translate: языковой тег, например de или pt-BR.',
    'vector_ai_too_large.body' => 'Тело запроса больше {max} байт.',
    'vector_ai_too_long.characters' => 'может содержать не более {max} символов.',
    'vector_ai_too_long.text_at_most' => 'должно быть текстом длиной не более {max} символов.',
    'vector_ai_unknown_provider.known' => 'не является настроенным поставщиком: {known}.',
    'vector_ai_unknown_provider.none' => 'Не настроен ни один поставщик ИИ; оператор перечисляет их в VECTOR_AI_PROVIDERS.',
];
