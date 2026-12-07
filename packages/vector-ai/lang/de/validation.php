<?php

declare(strict_types=1);

// German (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'muss druckbares ASCII ohne Leerzeichen sein, höchstens {max} Zeichen.',
    'vector_ai_invalid.approval_id' => 'muss eine Freigabe-ID sein, „apr_“ und 26 Buchstaben oder Ziffern.',
    'vector_ai_invalid.conversation_id' => 'muss 1 bis {max} Buchstaben, Ziffern, „-“ oder „_“ sein.',
    'vector_ai_invalid.format' => 'muss plain oder markdown sein.',
    'vector_ai_invalid.last_message' => 'muss mit der Nachricht des Benutzers oder einer entschiedenen Freigabe enden.',
    'vector_ai_invalid.message_text' => 'muss Text mit 1 bis {max} Zeichen sein.',
    'vector_ai_invalid.messages' => 'muss eine Liste von 1 bis {max} Nachrichten sein.',
    'vector_ai_invalid.operation' => 'muss eines von {choices} sein.',
    'vector_ai_invalid.record_id' => 'muss eine Datensatz-ID mit höchstens 64 Zeichen sein.',
    'vector_ai_invalid.role' => 'muss „user“, „assistant“ oder „approval“ sein.',
    'vector_ai_invalid.text_at_most' => 'muss Text mit höchstens {max} Zeichen sein.',
    'vector_ai_invalid_json.request_body_object' => 'Der Anfragetext muss ein JSON-Objekt sein.',
    'vector_ai_model_not_allowed.models' => 'ist kein Modell, das {provider} erlaubt: {models}.',
    'vector_ai_required.locale' => 'ist für translate erforderlich: ein Sprach-Tag wie de oder pt-BR.',
    'vector_ai_too_large.body' => 'Der Anfragetext ist größer als {max} Bytes.',
    'vector_ai_too_long.characters' => 'darf höchstens {max} Zeichen lang sein.',
    'vector_ai_too_long.text_at_most' => 'muss Text mit höchstens {max} Zeichen sein.',
    'vector_ai_unknown_provider.known' => 'ist kein konfigurierter Anbieter: {known}.',
    'vector_ai_unknown_provider.none' => 'Kein KI-Anbieter ist konfiguriert; der Betreiber führt sie in VECTOR_AI_PROVIDERS auf.',
];
