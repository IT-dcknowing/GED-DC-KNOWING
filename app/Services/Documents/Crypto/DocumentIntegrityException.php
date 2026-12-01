<?php

namespace App\Services\Documents\Crypto;

use RuntimeException;

/**
 * Fichier chiffré illisible : altéré, tronqué, déplacé vers un autre document ou une autre
 * compagnie, ou clé incorrecte. Aucun octet déchiffré n'est rendu pour un bloc invalide.
 */
class DocumentIntegrityException extends RuntimeException {}
