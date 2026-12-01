# Traitements des documents en arrière-plan

Étape 3 de la feuille de route de l'audit. Choix validés le 01/12/2026 (T1 à T6) : voir `docs/DECISIONS.md`.

## Vue d'ensemble

| Traitement | Quand | Outil | Fichier en clair sur le disque |
|------------|-------|-------|--------------------------------|
| Antivirus | Au dépôt (synchrone) ; reprise en arrière-plan si le service était indisponible | ClamAV (démon `clamd`, commande INSTREAM) | Jamais : contenu envoyé en flux sur le socket |
| Texte des PDF | En arrière-plan | Bibliothèque PHP `smalot/pdfparser` | Jamais : lecture en mémoire |
| OCR des images | En arrière-plan | Tesseract (`tesseract stdin stdout`) | Jamais : image transmise sur l'entrée standard |
| OCR des PDF scannés | En arrière-plan | `pdftoppm` (poppler) puis Tesseract | Uniquement dans le dossier en mémoire vive, effacé aussitôt |
| Aperçu des fichiers Office | En arrière-plan | LibreOffice sans interface | Uniquement dans le dossier en mémoire vive, effacé aussitôt |
| Valeurs proposées (date, tiers, montant) | En arrière-plan | Règles locales (`FieldSuggester`) | Sans objet |

Chaque outil est facultatif. S'il est absent, l'application fonctionne normalement : fichier « Non analysé », texte non indexé, pas d'aperçu des fichiers Office. La fiche du document affiche l'état de chaque traitement.

## Déroulement

1. **Dépôt, nouvelle version ou restauration.** Le fichier reçu est analysé par l'antivirus en flux. S'il est infecté, il est refusé et l'incident est journalisé (`document.virus_detected`). S'il est sain, il est chiffré et enregistré. Si l'antivirus est indisponible, le fichier est enregistré « Non analysé ».
2. **File de traitements.** La tâche `ProcessDocumentVersion` est placée dans la file une fois la transaction validée. Seul l'identifiant de la version y circule, jamais de contenu ni de clé.
3. **Traitement.** Le fichier est déchiffré en mémoire, puis :
   - si l'analyse du dépôt n'a pas eu lieu, l'antivirus est relancé. Si le fichier est infecté, il est bloqué (affichage, téléchargement, ZIP et restauration refusés), retiré de l'index, l'incident est journalisé et les Responsables GED sont prévenus ;
   - un fichier Office est converti en PDF (si LibreOffice et le dossier en mémoire sont disponibles). L'aperçu est chiffré comme un fichier (`*.apercu.gedenc`, clé propre) ;
   - le texte est extrait, puis stocké **chiffré** dans `document_versions.extracted_text` (format `t1:{clé}:…`, avec le contexte de la version authentifié) ;
   - pour la version courante, les mots du texte sont indexés par leur empreinte HMAC propre à la compagnie (`document_search_tokens`). Aucun mot lisible n'est stocké ;
   - des valeurs comptables sont proposées. Elles s'affichent dans la fiche et ne sont appliquées que si l'utilisateur clique sur « Appliquer » (`document.suggestions_applied`).
4. **Reprise.** La commande `ged:documents-process`, planifiée toutes les 30 minutes, replace dans la file les fichiers non analysés et les textes en attente.

## Recherche dans le contenu

- La recherche globale et la recherche de l'Explorateur trouvent un document dont le contenu contient **tous les mots saisis** (mots entiers, sans accents ni majuscules, 2 caractères au moins), en plus de la recherche sur les métadonnées.
- Les fragments de mots ne sont pas trouvés (« plate » ne trouve pas « plateau ») : c'est le prix d'un index sans mot lisible.
- La visibilité du compte s'applique toujours. Les empreintes d'une compagnie ne correspondent à rien dans une autre.

## Configuration (`.env`)

```
GED_CLAMAV_ENABLED=true
GED_CLAMAV_SOCKET=unix:///var/run/clamav/clamd.ctl   # ou tcp://127.0.0.1:3310
GED_TESSERACT_BINARY=/usr/bin/tesseract
GED_TESSERACT_LANGUAGES=fra+eng
GED_PDFTOPPM_BINARY=/usr/bin/pdftoppm
GED_LIBREOFFICE_BINARY=/usr/bin/soffice
GED_MEMORY_TMP=/dev/shm/ged
```

`GED_MEMORY_TMP_TRUSTED` reste à `false`. Le type du dossier est vérifié dans `/proc/mounts` (tmpfs ou ramfs). Ne le passer à `true` que sur un système sans `/proc/mounts` dont le dossier est réellement en mémoire.

## Mise en production (lot 7.1)

1. Installer les outils : `clamav-daemon` (avec `freshclam` pour les signatures), `tesseract-ocr` et `tesseract-ocr-fra`, `poppler-utils`, `libreoffice-core`, `libreoffice-writer` et `libreoffice-calc`.
2. Créer le dossier en mémoire : `mkdir -p /dev/shm/ged && chown www-data: /dev/shm/ged && chmod 700 /dev/shm/ged`, puis le recréer au démarrage (systemd-tmpfiles).
3. Lancer un processus de traitement supervisé (Supervisor ou systemd) : `php artisan queue:work --tries=3 --timeout=900`, redémarré à chaque déploiement (`php artisan queue:restart`).
4. Activer le planificateur (`php artisan schedule:run` chaque minute).
5. Retraiter les fichiers existants : `php artisan ged:documents-process --all`.

## Développement local

- Les outils ne sont pas installés sur le poste : ils sont simulés dans les tests (`tests/Fixtures/processing`).
- La file utilise la base de données. Pour que les traitements aboutissent, lancer `php artisan queue:work`, ou `php artisan ged:documents-process --sync`.

## Limites connues

- Le texte extrait est chiffré, mais les **valeurs proposées** (date, tiers, montant) sont stockées en clair, comme les métadonnées de la fiche.
- La recherche par le contenu ne trouve que des mots entiers, et 8 mots au plus par recherche.
- Fichiers de plus de 50 Mo : pas d'extraction de texte (« Non indexé (fichier trop volumineux) »).
- OCR des PDF scannés : 10 pages au plus par fichier (`GED_OCR_MAX_PAGES`).
- La qualité de l'OCR et des valeurs proposées dépend des documents. Les valeurs ne sont jamais appliquées sans contrôle humain.
- La protection d'un fichier écrit dans le dossier en mémoire vive repose sur le système (droits du dossier, absence de swap non chiffré).
