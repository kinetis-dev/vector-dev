<?php

declare(strict_types=1);

// Portuguese (Portugal) (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'tem de ser ASCII imprimível sem espaços, com, no máximo, {max} carateres.',
    'vector_ai_invalid.approval_id' => 'tem de ser um id de aprovação, «apr_» e 26 letras ou dígitos.',
    'vector_ai_invalid.conversation_id' => 'tem de ter de 1 a {max} letras, dígitos, «-» ou «_».',
    'vector_ai_invalid.format' => 'tem de ser plain ou markdown.',
    'vector_ai_invalid.last_message' => 'tem de terminar com a mensagem do utilizador ou uma aprovação decidida.',
    'vector_ai_invalid.message_text' => 'tem de ser texto de 1 a {max} carateres.',
    'vector_ai_invalid.messages' => 'tem de ser uma lista de 1 a {max} mensagens.',
    'vector_ai_invalid.operation' => 'tem de ser um de {choices}.',
    'vector_ai_invalid.record_id' => 'tem de ser um id de registo com, no máximo, 64 carateres.',
    'vector_ai_invalid.role' => 'tem de ser «user», «assistant» ou «approval».',
    'vector_ai_invalid.text_at_most' => 'tem de ser texto com, no máximo, {max} carateres.',
    'vector_ai_invalid_json.request_body_object' => 'O corpo do pedido tem de ser um objeto JSON.',
    'vector_ai_model_not_allowed.models' => 'não é um modelo que {provider} permita: {models}.',
    'vector_ai_required.locale' => 'é obrigatório para translate: uma etiqueta de idioma como de ou pt-BR.',
    'vector_ai_too_large.body' => 'O corpo do pedido é maior do que {max} bytes.',
    'vector_ai_too_long.characters' => 'pode ter, no máximo, {max} carateres.',
    'vector_ai_too_long.text_at_most' => 'tem de ser texto com, no máximo, {max} carateres.',
    'vector_ai_unknown_provider.known' => 'não é um fornecedor configurado: {known}.',
    'vector_ai_unknown_provider.none' => 'Nenhum fornecedor de IA está configurado; o operador indica-os em VECTOR_AI_PROVIDERS.',
];
