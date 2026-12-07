<?php

declare(strict_types=1);

// Italian (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'deve essere ASCII stampabile senza spazi, al massimo {max} caratteri.',
    'vector_ai_invalid.approval_id' => 'deve essere un id di approvazione, «apr_» e 26 lettere o cifre.',
    'vector_ai_invalid.conversation_id' => 'deve essere da 1 a {max} lettere, cifre, «-» o «_».',
    'vector_ai_invalid.format' => 'deve essere plain o markdown.',
    'vector_ai_invalid.last_message' => 'deve terminare con il messaggio dell\'\'utente o un\'\'approvazione decisa.',
    'vector_ai_invalid.message_text' => 'deve essere un testo da 1 a {max} caratteri.',
    'vector_ai_invalid.messages' => 'deve essere un elenco da 1 a {max} messaggi.',
    'vector_ai_invalid.operation' => 'deve essere uno tra {choices}.',
    'vector_ai_invalid.record_id' => 'deve essere un id di record di al massimo 64 caratteri.',
    'vector_ai_invalid.role' => 'deve essere «user», «assistant» o «approval».',
    'vector_ai_invalid.text_at_most' => 'deve essere un testo di al massimo {max} caratteri.',
    'vector_ai_invalid_json.request_body_object' => 'Il corpo della richiesta deve essere un oggetto JSON.',
    'vector_ai_model_not_allowed.models' => 'non è un modello consentito da {provider}: {models}.',
    'vector_ai_required.locale' => 'è obbligatorio per translate: un tag di lingua come de o pt-BR.',
    'vector_ai_too_large.body' => 'Il corpo della richiesta supera {max} byte.',
    'vector_ai_too_long.characters' => 'può essere lungo al massimo {max} caratteri.',
    'vector_ai_too_long.text_at_most' => 'deve essere un testo di al massimo {max} caratteri.',
    'vector_ai_unknown_provider.known' => 'non è un fornitore configurato: {known}.',
    'vector_ai_unknown_provider.none' => 'Nessun fornitore di IA è configurato; l\'\'operatore li elenca in VECTOR_AI_PROVIDERS.',
];
