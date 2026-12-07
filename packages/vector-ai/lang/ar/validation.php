<?php

declare(strict_types=1);

// Arabic (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'يجب أن يكون ASCII قابلًا للطباعة بلا مسافات، {max} حرفًا على الأكثر.',
    'vector_ai_invalid.approval_id' => 'يجب أن يكون معرّف موافقة، "apr_" و26 حرفًا أو رقمًا.',
    'vector_ai_invalid.conversation_id' => 'يجب أن يكون من 1 إلى {max} من الحروف أو الأرقام أو "-" أو "_".',
    'vector_ai_invalid.format' => 'يجب أن يكون plain أو markdown.',
    'vector_ai_invalid.last_message' => 'يجب أن ينتهي برسالة المستخدم أو بموافقة تم البت فيها.',
    'vector_ai_invalid.message_text' => 'يجب أن يكون نصًا من 1 إلى {max} حرفًا.',
    'vector_ai_invalid.messages' => 'يجب أن يكون قائمة من 1 إلى {max} رسائل.',
    'vector_ai_invalid.operation' => 'يجب أن يكون واحدًا مما يلي: {choices}.',
    'vector_ai_invalid.record_id' => 'يجب أن يكون معرّف سجل لا يزيد على 64 حرفًا.',
    'vector_ai_invalid.role' => 'يجب أن يكون "user" أو "assistant" أو "approval".',
    'vector_ai_invalid.text_at_most' => 'يجب أن يكون نصًا لا يزيد على {max} حرفًا.',
    'vector_ai_invalid_json.request_body_object' => 'يجب أن يكون متن الطلب كائن JSON.',
    'vector_ai_model_not_allowed.models' => 'ليس نموذجًا يسمح به {provider}: {models}.',
    'vector_ai_required.locale' => 'مطلوب لـ translate: وسم لغة مثل de أو pt-BR.',
    'vector_ai_too_large.body' => 'متن الطلب أكبر من {max} بايت.',
    'vector_ai_too_long.characters' => 'يمكن أن يحتوي على {max} حرفًا على الأكثر.',
    'vector_ai_too_long.text_at_most' => 'يجب أن يكون نصًا لا يزيد على {max} حرفًا.',
    'vector_ai_unknown_provider.known' => 'ليس مزودًا مهيأً: {known}.',
    'vector_ai_unknown_provider.none' => 'لا يوجد مزود ذكاء اصطناعي مهيأ؛ يدرجهم المشغّل في VECTOR_AI_PROVIDERS.',
];
