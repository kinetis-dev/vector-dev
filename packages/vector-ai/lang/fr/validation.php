<?php

declare(strict_types=1);

// French (machine translation). The violation messages kinetis/vector-ai words itself;
// the English patterns are in lang/en. Messages are ICU patterns.
return [
    'vector_ai_invalid.api_key' => 'doit être de l\'\'ASCII imprimable sans espaces, d\'\'au plus {max} caractères.',
    'vector_ai_invalid.approval_id' => 'doit être un identifiant d\'\'approbation, « apr_ » et 26 lettres ou chiffres.',
    'vector_ai_invalid.conversation_id' => 'doit faire de 1 à {max} lettres, chiffres, « - » ou « _ ».',
    'vector_ai_invalid.format' => 'doit être plain ou markdown.',
    'vector_ai_invalid.last_message' => 'doit se terminer par le message de l\'\'utilisateur ou une approbation décidée.',
    'vector_ai_invalid.message_text' => 'doit être un texte de 1 à {max} caractères.',
    'vector_ai_invalid.messages' => 'doit être une liste de 1 à {max} messages.',
    'vector_ai_invalid.operation' => 'doit être l\'\'un de {choices}.',
    'vector_ai_invalid.record_id' => 'doit être un identifiant d\'\'enregistrement d\'\'au plus 64 caractères.',
    'vector_ai_invalid.role' => 'doit être « user », « assistant » ou « approval ».',
    'vector_ai_invalid.text_at_most' => 'doit être un texte d\'\'au plus {max} caractères.',
    'vector_ai_invalid_json.request_body_object' => 'Le corps de la requête doit être un objet JSON.',
    'vector_ai_model_not_allowed.models' => 'n\'\'est pas un modèle autorisé par {provider} : {models}.',
    'vector_ai_required.locale' => 'est obligatoire pour translate : une étiquette de langue comme de ou pt-BR.',
    'vector_ai_too_large.body' => 'Le corps de la requête dépasse {max} octets.',
    'vector_ai_too_long.characters' => 'peut faire au plus {max} caractères.',
    'vector_ai_too_long.text_at_most' => 'doit être un texte d\'\'au plus {max} caractères.',
    'vector_ai_unknown_provider.known' => 'n\'\'est pas un fournisseur configuré : {known}.',
    'vector_ai_unknown_provider.none' => 'Aucun fournisseur d\'\'IA n\'\'est configuré ; l\'\'opérateur les liste dans VECTOR_AI_PROVIDERS.',
];
