<?php

declare(strict_types=1);

// Korean (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => '공백 없는 인쇄 가능한 ASCII여야 하며 최대 {max}자입니다.',
    'vector_ai_invalid.approval_id' => '승인 ID여야 합니다: "apr_"와 문자 또는 숫자 26자.',
    'vector_ai_invalid.conversation_id' => '문자, 숫자, "-" 또는 "_"로 된 1~{max}자여야 합니다.',
    'vector_ai_invalid.format' => 'plain 또는 markdown이어야 합니다.',
    'vector_ai_invalid.last_message' => '사용자의 메시지 또는 결정된 승인으로 끝나야 합니다.',
    'vector_ai_invalid.message_text' => '1~{max}자의 텍스트여야 합니다.',
    'vector_ai_invalid.messages' => '1~{max}개의 메시지 목록이어야 합니다.',
    'vector_ai_invalid.operation' => '다음 중 하나여야 합니다: {choices}.',
    'vector_ai_invalid.record_id' => '최대 64자의 레코드 ID여야 합니다.',
    'vector_ai_invalid.role' => '"user", "assistant" 또는 "approval"이어야 합니다.',
    'vector_ai_invalid.text_at_most' => '최대 {max}자의 텍스트여야 합니다.',
    'vector_ai_invalid_json.request_body_object' => '요청 본문은 JSON 객체여야 합니다.',
    'vector_ai_model_not_allowed.models' => '{provider}에서 허용하는 모델이 아닙니다: {models}.',
    'vector_ai_required.locale' => 'translate에 필수입니다: de 또는 pt-BR 같은 언어 태그.',
    'vector_ai_too_large.body' => '요청 본문이 {max}바이트보다 큽니다.',
    'vector_ai_too_long.characters' => '최대 {max}자까지 가능합니다.',
    'vector_ai_too_long.text_at_most' => '최대 {max}자의 텍스트여야 합니다.',
    'vector_ai_unknown_provider.known' => '구성된 제공자가 아닙니다: {known}.',
    'vector_ai_unknown_provider.none' => '구성된 AI 제공자가 없습니다. 운영자가 VECTOR_AI_PROVIDERS에 나열합니다.',
];
