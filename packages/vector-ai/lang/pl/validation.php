<?php

declare(strict_types=1);

// Polish (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'musi być drukowalnym ASCII bez spacji, najwyżej {max} znaków.',
    'vector_ai_invalid.approval_id' => 'musi być identyfikatorem zatwierdzenia, „apr_” i 26 liter lub cyfr.',
    'vector_ai_invalid.conversation_id' => 'musi mieć od 1 do {max} liter, cyfr, „-” lub „_”.',
    'vector_ai_invalid.format' => 'musi być plain lub markdown.',
    'vector_ai_invalid.last_message' => 'musi kończyć się wiadomością użytkownika lub rozstrzygniętym zatwierdzeniem.',
    'vector_ai_invalid.message_text' => 'musi być tekstem od 1 do {max} znaków.',
    'vector_ai_invalid.messages' => 'musi być listą od 1 do {max} wiadomości.',
    'vector_ai_invalid.operation' => 'musi być jednym z {choices}.',
    'vector_ai_invalid.record_id' => 'musi być identyfikatorem rekordu o długości najwyżej 64 znaków.',
    'vector_ai_invalid.role' => 'musi być „user”, „assistant” lub „approval”.',
    'vector_ai_invalid.text_at_most' => 'musi być tekstem o długości najwyżej {max} znaków.',
    'vector_ai_invalid_json.request_body_object' => 'Treść żądania musi być obiektem JSON.',
    'vector_ai_model_not_allowed.models' => 'nie jest modelem dozwolonym przez {provider}: {models}.',
    'vector_ai_required.locale' => 'jest wymagane dla translate: znacznik języka, np. de lub pt-BR.',
    'vector_ai_too_large.body' => 'Treść żądania jest większa niż {max} bajtów.',
    'vector_ai_too_long.characters' => 'może mieć najwyżej {max} znaków.',
    'vector_ai_too_long.text_at_most' => 'musi być tekstem o długości najwyżej {max} znaków.',
    'vector_ai_unknown_provider.known' => 'nie jest skonfigurowanym dostawcą: {known}.',
    'vector_ai_unknown_provider.none' => 'Nie skonfigurowano żadnego dostawcy AI; operator wymienia ich w VECTOR_AI_PROVIDERS.',
];
