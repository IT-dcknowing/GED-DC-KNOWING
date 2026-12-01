<?php

namespace App\Services\Documents\Crypto;

/**
 * Fournisseur des clés maîtresses de chiffrement des documents.
 *
 * Interface volontairement réduite pour pouvoir brancher plus tard un coffre de clés externe
 * (HashiCorp Vault, KMS d'un hébergeur) sans modifier les fichiers ni le format chiffré.
 */
interface KeyProvider
{
    /** Identifiant de la clé maîtresse utilisée pour les nouveaux chiffrements. */
    public function activeKeyId(): string;

    /** Clé maîtresse brute (32 octets) d'un identifiant du trousseau. */
    public function masterKey(string $keyId): string;

    /** Identifiants disponibles (rotation : anciennes clés encore lisibles). */
    public function keyIds(): array;

    /** Clé des empreintes anti-doublon (32 octets), stable lors des rotations. */
    public function indexKey(): string;
}
