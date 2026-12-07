<?php

declare(strict_types=1);

// Dutch (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'moet afdrukbare ASCII zonder spaties zijn, hoogstens {max} tekens.',
    'vector_ai_invalid.approval_id' => 'moet een goedkeurings-id zijn, "apr_" en 26 letters of cijfers.',
    'vector_ai_invalid.conversation_id' => 'moet 1 tot {max} letters, cijfers, "-" of "_" zijn.',
    'vector_ai_invalid.format' => 'moet plain of markdown zijn.',
    'vector_ai_invalid.last_message' => 'moet eindigen met het bericht van de gebruiker of een beslissing over een goedkeuring.',
    'vector_ai_invalid.message_text' => 'moet tekst van 1 tot {max} tekens zijn.',
    'vector_ai_invalid.messages' => 'moet een lijst van 1 tot {max} berichten zijn.',
    'vector_ai_invalid.operation' => 'moet een van {choices} zijn.',
    'vector_ai_invalid.record_id' => 'moet een record-id van hoogstens 64 tekens zijn.',
    'vector_ai_invalid.role' => 'moet "user", "assistant" of "approval" zijn.',
    'vector_ai_invalid.text_at_most' => 'moet tekst van hoogstens {max} tekens zijn.',
    'vector_ai_invalid_json.request_body_object' => 'De body van het verzoek moet een JSON-object zijn.',
    'vector_ai_model_not_allowed.models' => 'is geen model dat {provider} toestaat: {models}.',
    'vector_ai_required.locale' => 'is verplicht voor translate: een taaltag zoals de of pt-BR.',
    'vector_ai_too_large.body' => 'De body van het verzoek is groter dan {max} bytes.',
    'vector_ai_too_long.characters' => 'mag hoogstens {max} tekens lang zijn.',
    'vector_ai_too_long.text_at_most' => 'moet tekst van hoogstens {max} tekens zijn.',
    'vector_ai_unknown_provider.known' => 'is geen geconfigureerde provider: {known}.',
    'vector_ai_unknown_provider.none' => 'Er is geen AI-provider geconfigureerd; de beheerder somt ze op in VECTOR_AI_PROVIDERS.',
];
