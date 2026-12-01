<?php

/*
|--------------------------------------------------------------------------
| Chiffrement des documents (exigence de sécurité du 01/12/2026, choix 1 à 3)
|--------------------------------------------------------------------------
|
| Chiffrement à deux niveaux : chaque fichier est chiffré (AES-256-GCM, par blocs) avec une clé
| aléatoire propre au fichier ; cette clé est « emballée » avec une clé de compagnie, dérivée
| (HKDF-SHA256) d'une clé maîtresse et de l'identifiant de la compagnie.
|
| Les clés maîtresses ne sont JAMAIS dans le dépôt Git ni dans la base : elles viennent de
| l'environnement (.env, ignoré par Git) ou d'un fournisseur de clés (évolution vers un KMS).
|
| GED_DOCUMENT_KEYS        trousseau « identifiant:clé_base64 » séparé par des virgules
|                          (clés de 32 octets ; générer avec : php artisan ged:keys-generate)
| GED_DOCUMENT_ACTIVE_KEY  identifiant de la clé utilisée pour les nouveaux dépôts
| GED_DOCUMENT_INDEX_KEY   clé (32 octets, base64) des empreintes anti-doublon (HMAC par compagnie)
|
| Perdre ces clés rend les documents illisibles : elles se sauvegardent À PART, hors du serveur.
*/

return [
    'keys' => env('GED_DOCUMENT_KEYS', ''),
    'active_key' => env('GED_DOCUMENT_ACTIVE_KEY', ''),
    'index_key' => env('GED_DOCUMENT_INDEX_KEY', ''),

    // Taille des blocs chiffrés (octets) : mémoire constante quelle que soit la taille du fichier.
    'chunk_size' => (int) env('GED_DOCUMENT_CHUNK_SIZE', 1048576),

    // Fournisseur de clés : remplaçable (Vault, KMS d'un hébergeur) sans toucher aux fichiers.
    'key_provider' => App\Services\Documents\Crypto\EnvKeyProvider::class,
];
