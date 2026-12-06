<?php

declare(strict_types=1);

// Hebrew (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'חייב להיות ASCII בר הדפסה ללא רווחים, {max} תווים לכל היותר.',
    'vector_ai_invalid.approval_id' => 'חייב להיות מזהה אישור, "apr_" ו־26 אותיות או ספרות.',
    'vector_ai_invalid.conversation_id' => 'חייב להכיל בין 1 ל־{max} אותיות, ספרות, "-" או "_".',
    'vector_ai_invalid.format' => 'חייב להיות plain או markdown.',
    'vector_ai_invalid.last_message' => 'חייב להסתיים בהודעת המשתמש או באישור שהוכרע.',
    'vector_ai_invalid.message_text' => 'חייב להיות טקסט של 1 עד {max} תווים.',
    'vector_ai_invalid.messages' => 'חייב להיות רשימה של 1 עד {max} הודעות.',
    'vector_ai_invalid.operation' => 'חייב להיות אחד מאלה: {choices}.',
    'vector_ai_invalid.record_id' => 'חייב להיות מזהה רשומה של 64 תווים לכל היותר.',
    'vector_ai_invalid.role' => 'חייב להיות "user", "assistant" או "approval".',
    'vector_ai_invalid.text_at_most' => 'חייב להיות טקסט של {max} תווים לכל היותר.',
    'vector_ai_invalid_json.request_body_object' => 'גוף הבקשה חייב להיות אובייקט JSON.',
    'vector_ai_model_not_allowed.models' => 'אינו מודל ש־{provider} מתיר: {models}.',
    'vector_ai_required.locale' => 'נדרש עבור translate: תג שפה כמו de או pt-BR.',
    'vector_ai_too_large.body' => 'גוף הבקשה גדול מ־{max} בתים.',
    'vector_ai_too_long.characters' => 'יכול להכיל {max} תווים לכל היותר.',
    'vector_ai_too_long.text_at_most' => 'חייב להיות טקסט של {max} תווים לכל היותר.',
    'vector_ai_unknown_provider.known' => 'אינו ספק מוגדר: {known}.',
    'vector_ai_unknown_provider.none' => 'לא מוגדר אף ספק בינה מלאכותית; המפעיל מפרט אותם ב־VECTOR_AI_PROVIDERS.',
];
