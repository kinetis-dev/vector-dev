<?php

declare(strict_types=1);

// Spanish (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'debe ser ASCII imprimible sin espacios, de {max} caracteres como máximo.',
    'vector_ai_invalid.approval_id' => 'debe ser un id de aprobación, «apr_» y 26 letras o dígitos.',
    'vector_ai_invalid.conversation_id' => 'debe tener de 1 a {max} letras, dígitos, «-» o «_».',
    'vector_ai_invalid.format' => 'debe ser plain o markdown.',
    'vector_ai_invalid.last_message' => 'debe terminar con el mensaje del usuario o una aprobación decidida.',
    'vector_ai_invalid.message_text' => 'debe ser texto de 1 a {max} caracteres.',
    'vector_ai_invalid.messages' => 'debe ser una lista de 1 a {max} mensajes.',
    'vector_ai_invalid.operation' => 'debe ser uno de {choices}.',
    'vector_ai_invalid.record_id' => 'debe ser un id de registro de 64 caracteres como máximo.',
    'vector_ai_invalid.role' => 'debe ser «user», «assistant» o «approval».',
    'vector_ai_invalid.text_at_most' => 'debe ser texto de {max} caracteres como máximo.',
    'vector_ai_invalid_json.request_body_object' => 'El cuerpo de la solicitud debe ser un objeto JSON.',
    'vector_ai_model_not_allowed.models' => 'no es un modelo que permita {provider}: {models}.',
    'vector_ai_required.locale' => 'es obligatorio para translate: una etiqueta de idioma como de o pt-BR.',
    'vector_ai_too_large.body' => 'El cuerpo de la solicitud supera los {max} bytes.',
    'vector_ai_too_long.characters' => 'puede tener como máximo {max} caracteres.',
    'vector_ai_too_long.text_at_most' => 'debe ser texto de {max} caracteres como máximo.',
    'vector_ai_unknown_provider.known' => 'no es un proveedor configurado: {known}.',
    'vector_ai_unknown_provider.none' => 'No hay ningún proveedor de IA configurado; el operador los indica en VECTOR_AI_PROVIDERS.',
];
