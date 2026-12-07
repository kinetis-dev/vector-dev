<?php

declare(strict_types=1);

// Portuguese (Brazil) (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'deve ser ASCII imprimível sem espaços, com, no máximo, {max} caracteres.',
    'vector_ai_invalid.approval_id' => 'deve ser um id de aprovação, "apr_" e 26 letras ou dígitos.',
    'vector_ai_invalid.conversation_id' => 'deve ter de 1 a {max} letras, dígitos, "-" ou "_".',
    'vector_ai_invalid.format' => 'deve ser plain ou markdown.',
    'vector_ai_invalid.last_message' => 'deve terminar com a mensagem do usuário ou uma aprovação decidida.',
    'vector_ai_invalid.message_text' => 'deve ser texto de 1 a {max} caracteres.',
    'vector_ai_invalid.messages' => 'deve ser uma lista de 1 a {max} mensagens.',
    'vector_ai_invalid.operation' => 'deve ser um de {choices}.',
    'vector_ai_invalid.record_id' => 'deve ser um id de registro com, no máximo, 64 caracteres.',
    'vector_ai_invalid.role' => 'deve ser "user", "assistant" ou "approval".',
    'vector_ai_invalid.text_at_most' => 'deve ser texto com, no máximo, {max} caracteres.',
    'vector_ai_invalid_json.request_body_object' => 'O corpo da requisição deve ser um objeto JSON.',
    'vector_ai_model_not_allowed.models' => 'não é um modelo que {provider} permita: {models}.',
    'vector_ai_required.locale' => 'é obrigatório para translate: uma etiqueta de idioma como de ou pt-BR.',
    'vector_ai_too_large.body' => 'O corpo da requisição é maior do que {max} bytes.',
    'vector_ai_too_long.characters' => 'pode ter, no máximo, {max} caracteres.',
    'vector_ai_too_long.text_at_most' => 'deve ser texto com, no máximo, {max} caracteres.',
    'vector_ai_unknown_provider.known' => 'não é um provedor configurado: {known}.',
    'vector_ai_unknown_provider.none' => 'Nenhum provedor de IA está configurado; o operador os lista em VECTOR_AI_PROVIDERS.',
];
