<?php

declare(strict_types=1);

// Simplified Chinese (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => '必须是不含空格的可打印 ASCII，最多 {max} 个字符。',
    'vector_ai_invalid.approval_id' => '必须是审批 ID：“apr_”加 26 个字母或数字。',
    'vector_ai_invalid.conversation_id' => '必须是 1 到 {max} 个字母、数字、“-”或“_”。',
    'vector_ai_invalid.format' => '必须是 plain 或 markdown。',
    'vector_ai_invalid.last_message' => '必须以用户的消息或已决定的审批结尾。',
    'vector_ai_invalid.message_text' => '必须是 1 到 {max} 个字符的文本。',
    'vector_ai_invalid.messages' => '必须是 1 到 {max} 条消息的列表。',
    'vector_ai_invalid.operation' => '必须是以下之一：{choices}。',
    'vector_ai_invalid.record_id' => '必须是不超过 64 个字符的记录 ID。',
    'vector_ai_invalid.role' => '必须是“user”、“assistant”或“approval”。',
    'vector_ai_invalid.text_at_most' => '必须是不超过 {max} 个字符的文本。',
    'vector_ai_invalid_json.request_body_object' => '请求正文必须是 JSON 对象。',
    'vector_ai_model_not_allowed.models' => '不是 {provider} 允许的模型：{models}。',
    'vector_ai_required.locale' => 'translate 必须提供：例如 de 或 pt-BR 的语言标签。',
    'vector_ai_too_large.body' => '请求正文大于 {max} 字节。',
    'vector_ai_too_long.characters' => '最多 {max} 个字符。',
    'vector_ai_too_long.text_at_most' => '必须是不超过 {max} 个字符的文本。',
    'vector_ai_unknown_provider.known' => '不是已配置的提供商：{known}。',
    'vector_ai_unknown_provider.none' => '未配置任何 AI 提供商；运维人员在 VECTOR_AI_PROVIDERS 中列出它们。',
];
