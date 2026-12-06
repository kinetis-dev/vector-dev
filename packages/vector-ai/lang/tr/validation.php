<?php

declare(strict_types=1);

// Turkish (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'boşluk içermeyen yazdırılabilir ASCII olmalıdır, en fazla {max} karakter.',
    'vector_ai_invalid.approval_id' => 'bir onay kimliği olmalıdır, "apr_" ve 26 harf veya rakam.',
    'vector_ai_invalid.conversation_id' => '1 ile {max} arasında harf, rakam, "-" veya "_" olmalıdır.',
    'vector_ai_invalid.format' => 'plain veya markdown olmalıdır.',
    'vector_ai_invalid.last_message' => 'kullanıcının mesajıyla veya karara bağlanmış bir onayla bitmelidir.',
    'vector_ai_invalid.message_text' => '1 ile {max} karakter arasında metin olmalıdır.',
    'vector_ai_invalid.messages' => '1 ile {max} arasında mesajdan oluşan bir liste olmalıdır.',
    'vector_ai_invalid.operation' => 'şunlardan biri olmalıdır: {choices}.',
    'vector_ai_invalid.record_id' => 'en fazla 64 karakterlik bir kayıt kimliği olmalıdır.',
    'vector_ai_invalid.role' => '"user", "assistant" veya "approval" olmalıdır.',
    'vector_ai_invalid.text_at_most' => 'en fazla {max} karakterlik metin olmalıdır.',
    'vector_ai_invalid_json.request_body_object' => 'İstek gövdesi bir JSON nesnesi olmalıdır.',
    'vector_ai_model_not_allowed.models' => '{provider} sağlayıcısının izin verdiği bir model değil: {models}.',
    'vector_ai_required.locale' => 'translate için zorunludur: de veya pt-BR gibi bir dil etiketi.',
    'vector_ai_too_large.body' => 'İstek gövdesi {max} bayttan büyük.',
    'vector_ai_too_long.characters' => 'en fazla {max} karakter olabilir.',
    'vector_ai_too_long.text_at_most' => 'en fazla {max} karakterlik metin olmalıdır.',
    'vector_ai_unknown_provider.known' => 'yapılandırılmış bir sağlayıcı değil: {known}.',
    'vector_ai_unknown_provider.none' => 'Hiçbir yapay zekâ sağlayıcısı yapılandırılmamış; operatör bunları VECTOR_AI_PROVIDERS içinde listeler.',
];
