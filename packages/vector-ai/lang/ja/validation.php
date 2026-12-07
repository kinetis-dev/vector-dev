<?php

declare(strict_types=1);

// Japanese (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => '空白を含まない印字可能な ASCII で、最大 {max} 文字である必要があります。',
    'vector_ai_invalid.approval_id' => '承認 ID である必要があります: 「apr_」と英数字 26 文字。',
    'vector_ai_invalid.conversation_id' => '英字、数字、「-」、「_」からなる 1 から {max} 文字である必要があります。',
    'vector_ai_invalid.format' => 'plain または markdown である必要があります。',
    'vector_ai_invalid.last_message' => 'ユーザーのメッセージまたは決定済みの承認で終わる必要があります。',
    'vector_ai_invalid.message_text' => '1 から {max} 文字のテキストである必要があります。',
    'vector_ai_invalid.messages' => '1 から {max} 件のメッセージのリストである必要があります。',
    'vector_ai_invalid.operation' => '次のいずれかである必要があります: {choices}。',
    'vector_ai_invalid.record_id' => '64 文字以内のレコード ID である必要があります。',
    'vector_ai_invalid.role' => '「user」、「assistant」、「approval」のいずれかである必要があります。',
    'vector_ai_invalid.text_at_most' => '{max} 文字以内のテキストである必要があります。',
    'vector_ai_invalid_json.request_body_object' => 'リクエスト本文は JSON オブジェクトである必要があります。',
    'vector_ai_model_not_allowed.models' => '{provider} が許可するモデルではありません: {models}。',
    'vector_ai_required.locale' => 'translate には必須です: de や pt-BR などの言語タグ。',
    'vector_ai_too_large.body' => 'リクエスト本文が {max} バイトを超えています。',
    'vector_ai_too_long.characters' => '最大 {max} 文字です。',
    'vector_ai_too_long.text_at_most' => '{max} 文字以内のテキストである必要があります。',
    'vector_ai_unknown_provider.known' => '設定済みのプロバイダーではありません: {known}。',
    'vector_ai_unknown_provider.none' => 'AI プロバイダーが設定されていません。運用者が VECTOR_AI_PROVIDERS に列挙します。',
];
