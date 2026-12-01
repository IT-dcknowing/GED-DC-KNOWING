# Chiffrement des documents au repos

Exigence de sécurité du 01/12/2026. Choix validés le 01/12/2026 : voir `docs/DECISIONS.md`.

## Principe

- Chaque fichier déposé (dépôt guidé ou nouvelle version) est chiffré automatiquement avant d'être écrit sur le disque privé (`storage/app/private/documents/{compagnie}/{uuid}.gedenc`). Le nom sur le disque ne révèle ni le format ni le contenu.
- Algorithme : AES-256-GCM (chiffrement authentifié). Chaque fichier a sa propre clé aléatoire de 32 octets (clé de fichier).
- La clé de fichier est elle-même chiffrée (« emballée ») avec une clé propre à la compagnie, dérivée de la clé maîtresse par HKDF-SHA256 (`ged-document-kek|company:{id}`). Seule la clé emballée est enregistrée, dans `document_versions.wrapped_key`, avec l'identifiant de la clé maîtresse (`key_id`).
- Les clés maîtresses ne sont jamais dans la base, dans les fichiers ni dans le dépôt Git : elles sont lues dans l'environnement (`.env` ou coffre de secrets), à travers l'interface `KeyProvider`. Un autre fournisseur (Vault, KMS) peut remplacer `EnvKeyProvider` en changeant `documents.key_provider`.
- Le déchiffrement a lieu uniquement côté serveur, en flux, après authentification et contrôle des droits (visionneuse, téléchargement, téléchargement d'une version). Le navigateur ne reçoit jamais de clé.

## Format `GEDENC1`

| Élément | Taille | Contenu |
|---------|--------|---------|
| Signature | 8 octets | `GEDENC1\0` |
| Version du format | 1 octet | `1` |
| Taille des blocs | 4 octets | 1 Mo par défaut (`GED_DOCUMENT_CHUNK_SIZE`) |
| Préfixe de nonce | 8 octets | aléatoire, propre au fichier |
| Blocs | variable | texte chiffré puis étiquette d'authentification de 16 octets |

Le nonce d'un bloc est le préfixe suivi du numéro du bloc. Les données authentifiées de chaque bloc contiennent l'en-tête, le numéro du bloc, un drapeau « dernier bloc », la compagnie et le chemin du fichier. Conséquences : une modification, une troncature, un réordonnancement des blocs, l'échange de deux fichiers ou le passage d'un fichier dans une autre compagnie sont détectés et refusés.

La mémoire utilisée reste constante quelle que soit la taille du fichier. Tous les formats acceptés (PDF, images, bureautique, texte, archives) sont traités de la même façon, octet pour octet : le fichier restitué est identique au fichier déposé.

## Doublons

Le SHA-256 en clair n'est plus enregistré. Les doublons sont détectés par une empreinte HMAC-SHA256 dont la clé est propre à la compagnie (`GED_DOCUMENT_INDEX_KEY`, dérivée par compagnie) : l'empreinte ne permet pas de vérifier si un fichier connu est présent.

## Configuration

```
GED_DOCUMENT_KEYS=k20261201:<32 octets en base64>[,autre_id:<clé>]
GED_DOCUMENT_ACTIVE_KEY=k20261201
GED_DOCUMENT_INDEX_KEY=<32 octets en base64>
GED_DOCUMENT_CHUNK_SIZE=1048576
```

Sans configuration valide, le dépôt échoue avec une erreur explicite : aucun fichier n'est jamais écrit en clair par repli.

## Commandes

| Commande | Rôle |
|----------|------|
| `php artisan ged:keys-generate [--id=k2027]` | Affiche une nouvelle clé maîtresse. N'écrit rien. |
| `php artisan ged:keys-rotate [--dry-run]` | Ré-emballe les clés de fichier et d'aperçu avec la clé active et rechiffre les textes extraits. Les fichiers ne sont pas réécrits. Journalisé (`admin.document-keys.rotated`). |
| `php artisan ged:documents-encrypt [--dry-run] [--keep-originals]` | Chiffre les fichiers déposés avant la mise en place du chiffrement. Vérifie chaque fichier par déchiffrement complet (SHA-256 et taille) avant de supprimer l'original. Rejouable. Journalisé (`admin.documents.encrypted`). |
| `php artisan ged:documents-verify` | Déchiffre chaque fichier en mémoire et contrôle chaque bloc. N'affiche aucun contenu. |

## Procédures

### Mise en place sur un nouveau serveur

1. `php artisan ged:keys-generate` deux fois : une clé maîtresse, une clé d'empreinte.
2. Placer les valeurs dans le coffre de secrets et dans l'environnement du serveur.
3. Sauvegarder les clés dans un endroit distinct des sauvegardes de fichiers et de base.

### Rotation de la clé maîtresse

1. `php artisan ged:keys-generate --id=k2027`.
2. Ajouter la nouvelle clé à `GED_DOCUMENT_KEYS` **sans retirer l'ancienne**, puis mettre `GED_DOCUMENT_ACTIVE_KEY=k2027`.
3. `php artisan config:clear` (ou `config:cache` en production).
4. `php artisan ged:keys-rotate --dry-run`, puis `php artisan ged:keys-rotate`.
5. `php artisan ged:documents-verify`.
6. Retirer l'ancienne clé seulement quand aucune version ne l'utilise et que les sauvegardes antérieures, qui en dépendent, ne sont plus utiles.

La clé d'empreinte (`GED_DOCUMENT_INDEX_KEY`) ne se change pas sans recalculer les empreintes : la changer désactive seulement la détection des doublons pour les fichiers déjà déposés.

### Migration des fichiers existants (faite en local le 01/12/2026)

1. Sauvegarde de la base et du dossier `storage/app/private/documents`.
2. `php artisan migrate`.
3. `php artisan ged:documents-encrypt --dry-run`, puis `php artisan ged:documents-encrypt`.
4. `php artisan ged:documents-verify`.
5. Après contrôle, supprimer la copie de sauvegarde des fichiers en clair.

### Sauvegardes

- Une sauvegarde des fichiers chiffrés est inutile sans les clés : les clés doivent être sauvegardées, mais **séparément**.
- Perdre toutes les copies d'une clé maîtresse rend illisibles les fichiers qui en dépendent, définitivement.

## Journal

Les refus d'intégrité sont journalisés (`document.integrity_failed`) avec la référence du document, la version, l'identifiant de clé et le motif technique. Ni contenu, ni clé, ni clé emballée n'apparaissent dans le journal ou dans les réponses de l'API (`wrapped_key` et `storage_path` sont masqués).

Les routes de fichier (aperçu, téléchargement, téléchargement d'une version) sont limitées à 120 requêtes par minute et par compte.

## Limites connues

- Le fichier temporaire créé par PHP pendant l'envoi est en clair, le temps du chiffrement, puis supprimé. En production : dossier temporaire de PHP sur un volume chiffré ou en mémoire (`upload_tmp_dir`).
- La clé maîtresse est dans l'environnement du serveur : quelqu'un qui contrôle le serveur peut lire les documents. Un KMS ou un coffre de secrets réduit ce risque sans changer le code (nouveau `KeyProvider`).
- Les sauvegardes SQL contiennent les clés emballées (inutilisables sans la clé maîtresse) et les métadonnées en clair (noms, tiers, montants).
- Supprimer un fichier sur un disque SSD ne garantit pas son effacement physique : les anciennes copies en clair peuvent subsister jusqu'à leur réécriture. Le chiffrement du volume reste recommandé.
- Un bloc altéré au milieu d'un fichier est détecté pendant l'envoi : le téléchargement est interrompu (en-tête et premier bloc sont vérifiés avant l'envoi, ce qui donne alors un refus propre).
- Les requêtes par plage (`Range`) ne sont pas prises en charge : la reprise d'un téléchargement interrompu repart du début.
- Antivirus, OCR et aperçus Office (étape 3) : le texte extrait et les aperçus sont chiffrés avec les mêmes clés ; voir `docs/conception/TRAITEMENTS_DOCUMENTS.md`.
