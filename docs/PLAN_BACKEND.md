# Plan de développement du backend

Ce document liste tout ce qui reste à construire côté Laravel, lot par lot, dans l'ordre où nous allons le faire. On le suit étape par étape : un lot n'est commencé qu'après la validation du précédent.

Sources : cahier des charges v1.1 (CDC), maquette HTML, rapport d'audit `docs/audit/RAPPORT_AUDIT_PHASE_1.md`, journal `docs/DECISIONS.md`.

Dernière mise à jour : 27/11/2026.

## Comment lire ce plan

**Statuts possibles d'un lot :**

| Statut | Signification |
|--------|---------------|
| Terminé | Développé, testé, validé et commité |
| À valider | Développé et testé, en attente de votre validation ou du commit |
| En cours | Développement commencé |
| Prêt | Les décisions nécessaires sont prises, le lot peut démarrer |
| Bloqué | Une ou plusieurs questions doivent d'abord être tranchées (voir « Prérequis ») |
| En attente | Reporté par décision ; le code éventuel est conservé mais non activé |

**Déroulement de chaque lot :**

1. Audit du lot : ce que disent le CDC et la maquette, ce qui existe, les écarts, les décisions à prendre.
2. Vos décisions, consignées dans `docs/DECISIONS.md`.
3. Développement backend, puis écran React.
4. Tests, puis rapport : fichiers modifiés, fonctionnalités, tests réellement exécutés, anomalies restantes.
5. Validation, puis commit sur demande.

Les lots des phases 3 à 7 sont décrits à grands traits. Leur contenu exact sera précisé par l'audit du lot, au moment de le commencer.

## Règles communes à tous les lots

Un lot n'est terminé que si tous ces points sont respectés.

- **Droits vérifiés par le serveur (RG-08) :** chaque route est protégée par une permission ou une Policy Laravel, même si l'écran masque déjà le bouton.
- **Validation des entrées :** une Form Request par action d'écriture, avec des messages d'erreur en français.
- **Réponses :** API Resources ; erreurs au format commun (message en français et code : `FORBIDDEN`, `NOT_FOUND`…).
- **Journal d'audit :** toute action sensible écrit une entrée dans la table `audit_logs`, en ajout seul (`AuditLogger`, événements de l'enum `AuditEvent`).
- **Tests :**
  - PHPUnit pour chaque règle, chaque refus de droit et chaque cas limite ;
  - Vitest pour l'écran ;
  - une exécution réelle de la collection Postman.
- **Postman :** la collection est mise à jour uniquement pour les changements du lot (`docs/postman/scripts/build-collection.mjs`).
- **Données :**
  - aucune donnée fictive en production ;
  - les jeux de données de test restent limités aux environnements local et testing.
- **Interface :** les directives de design non négociables s'appliquent (pas de tiret long, pas de bouton en pilule, pas d'emoji, pas de faux chiffres).
- **Sécurité :** aucun secret dans le dépôt ; ne pas modifier les règles d'authentification validées.

## Vue d'ensemble

| Lot | Contenu | Phase | Statut | Prérequis |
|-----|---------|-------|--------|-----------|
| 1.1 | Authentification | 1. Socle | Terminé | - |
| 1.2 | Utilisateurs et rôles | 1. Socle | Terminé | - |
| 1.3 | Départements | 1. Socle | Terminé | D1 à D9 validées le 25/11/2026 |
| 2.1 | Clients | 2. Référentiels | Terminé | C1 à C4 validées le 25/11/2026 |
| 2.2 | Arborescence et modèle de dossier client | 2. Référentiels | À valider | Révisé le 29/11/2026 par la maquette du module documents (X1, X2) ; non commité |
| 2.0 | Évolutions A à E : multi-compagnies, Super Administrateur principal, logo, rôles et habilitations, tableau de bord | 2. Référentiels | En cours | Étapes A à E développées du 27 au 29/11/2026 (à valider) |
| 4.3 | Évolution F : délégations | 4. Validation | Bloqué | Lots 3.2 et 3.6 (classement, déplacement) |
| 2.3 | Exercices annuels | 2. Référentiels | À valider | Q-10 et MAN-05 tranchées le 27/11/2026 ; exécution Postman réelle à faire |
| 2.4 | Droits par périmètre | 2. Référentiels | En cours | Code écrit, à terminer après le lot 2.0 ; Q-11 à confirmer |
| 3.1 | Référentiels documentaires et nommage | 3. Documents | À valider | Types du dépôt guidé (X3) et nommage (X4) du 29/11/2026 |
| 3.2 | Dépôt et stockage sécurisés | 3. Documents | À valider | Développé le 29/11/2026 ; antivirus et hébergement (Q-03) avant la production |
| 3.3 | Versions et métadonnées | 3. Documents | À valider | Nouvelle version et historique développés le 30/11/2026 (V1 à V4) ; modification des métadonnées à faire (INC-07) |
| 3.4 | Consultation, aperçu, téléchargement | 3. Documents | À valider | Visionneuse et téléchargement journalisés, 29/11/2026 |
| 3.5 | Explorateur, recherche, filtres | 3. Documents | À valider | Espace Clients et Espace Cabinet, 29/11/2026 ; filtres avancés à compléter |
| 3.6 | Déplacement, suppression logique, corbeille | 3. Documents | À valider | Développé les 29 et 30/11/2026 ; aucune suppression définitive (X6) |
| 4.1 | Circuit de validation | 4. Validation | Bloqué | Q-12, MAN-06 |
| 4.2 | Notifications internes | 4. Validation | Bloqué | Canal de notification (CDC section 15) |
| 5.1 | Archivage et réouverture des exercices | 5. Archivage | Bloqué | Q-16, CDC-05, CDC-06 |
| 5.2 | Espace 99_ARCHIVES et radiation des clients | 5. Archivage | Bloqué | Q-17, INC-04, INC-06 |
| 6.1 | Journal d'activité (consultation) | 6. Pilotage | À valider | Développé le 30/11/2026 (J1 à J3) |
| 6.2 | Tableau de bord | 6. Pilotage | Bloqué | Lots 3 à 5 |
| 6.3 | Paramètres | 6. Pilotage | Bloqué | Q-19 |
| 6.4 | Alertes d'échéances CGA (optionnel) | 6. Pilotage | Bloqué | Q-18 |
| 7.1 | Durcissement et mise en production | 7. Production | Bloqué | Q-03, Q-08 |

---

## Phase 1 : socle

### Lot 1.1 : Authentification (Terminé)

Livré et publié (commit `f50eac6`). Conception : `docs/conception/AUTHENTIFICATION.md` (35 règles A1 à H1).

- Connexion et déconnexion, session Sanctum par cookie.
- Mot de passe : politique de complexité, changement obligatoire à la première connexion, réinitialisation par e-mail.
- Verrouillage après 5 échecs, sessions de 30 minutes d'inactivité.
- Journal d'audit en ajout seul.

### Lot 1.2 : Utilisateurs et rôles (Terminé)

Livré et publié le 25/11/2026. Rapport : `docs/rapports/RAPPORT_ACTIVITE_2026-11-25.md`.

- **Comptes :** liste, recherche, filtres, création avec mot de passe temporaire, modification, activation et désactivation, nouveau mot de passe temporaire, déverrouillage.
- **Règles A1 à A4 :**
  - pas de changement de son propre rôle ;
  - recherche littérale ;
  - indicateur de verrouillage par compte ;
  - auteur et date de la création affichés.
- **Rôles :** 7 rôles avec description, permissions appliquées et nombre de comptes, accompagnés de la mention « Répartition provisoire ».

### Lot 1.3 : Départements (Terminé)

Livré et publié le 25/11/2026. Rapport : `docs/rapports/RAPPORT_ACTIVITE_2026-11-25.md`.

**Objectif.** Créer et tenir à jour les départements du cabinet, désigner leur responsable et consulter leurs collaborateurs (CDC section 3, RG-01).

**Décisions appliquées (25/11/2026) :**

| # | Décision |
|---|----------|
| D1 | Consultation selon le rôle, sans nouvelle permission :<br>- Super Administrateur, Directeur et Responsable GED : tous les départements ;<br>- Responsable de Département : le sien ;<br>- autres rôles : refus 403. |
| D2 | Création, modification, activation et désactivation : permission `departments.manage`, qui revient au Super Administrateur seul. |
| D3 | Un seul département par compte (`users.department_id`), pas de table de liaison. |
| D4 | Conditions pour être responsable :<br>- compte actif, de rôle « Responsable de Département », déjà rattaché à ce département ;<br>- un seul responsable par département.<br>La désignation est retirée automatiquement, et journalisée, si ce compte est désactivé, change de rôle ou change de département. |
| D5 | Collaborateurs en consultation seule ; le rattachement se fait dans « Utilisateurs et rôles ». La gestion par le Responsable de Département attend Q-13. |
| D6 | Désactivation refusée tant que des comptes actifs sont rattachés au département. Aucune suppression ; réactivation possible. |
| D7 | Code : 2 à 20 caractères, lettres majuscules, chiffres et tirets (ex. `DEP-01`) ; unique ; non modifiable après la création. |
| D8 | Nombre de documents et dernière activité : non affichés avant le lot 3. Les clients suivis sont disponibles depuis le lot 2.1. |
| D9 | Aucun département réel créé automatiquement (intitulés à confirmer, CDC section 15). En local, `DEP-TEST` reçoit un responsable dans les jeux de données de test. |

**Données.**
- La table `departments` existe déjà : code, nom, `manager_id`, `is_active`.
- À ajouter :
  - `created_by` (auteur de la création, comme pour les comptes) ;
  - un contrôle en base que `manager_id` n'est attribué qu'à un seul département.

**API.**

| Méthode et route | Droit | Rôle |
|------------------|-------|------|
| `GET /api/v1/departments` | Policy `viewAny` (D1) | Liste avec code, nom, statut, responsable, nombre de collaborateurs actifs. Le Responsable de Département ne reçoit que le sien. |
| `GET /api/v1/departments/{id}` | Policy `view` (D1) | Détail avec la liste des membres : nom, rôle, statut du compte. |
| `POST /api/v1/departments` | `departments.manage` | Création : code et nom. Le responsable est désigné ensuite par une modification, car il doit déjà être rattaché au département (D4). |
| `PATCH /api/v1/departments/{id}` | `departments.manage` | Modification du nom et du responsable. Le code ne peut pas être modifié. |
| `POST /api/v1/departments/{id}/deactivate` | `departments.manage` | Refusée si des comptes actifs sont rattachés (D6). |
| `POST /api/v1/departments/{id}/activate` | `departments.manage` | Réactivation. |

La route `GET /api/v1/admin/departments`, utilisée par le formulaire des comptes, reste inchangée.

**Règles serveur.**
- **Policy `DepartmentPolicy`**, la première Policy du projet : elle porte D1 et D2.
- **Validation du responsable (D4) :** le compte désigné doit être actif, avoir le rôle `resp_dept`, être rattaché à ce département, et ne diriger aucun autre département.
- **Retrait automatique de la désignation (D4),** dans `UserAdministrationService`. C'est la seule modification du lot 1.2 ; elle a lieu quand le responsable :
  - est désactivé ;
  - change de rôle ;
  - change de département.

**Journal d'audit.** Nouveaux événements :
- `admin.department.created` ;
- `admin.department.updated` (le détail du changement de responsable y figure) ;
- `admin.department.deactivated` ;
- `admin.department.activated` ;
- `admin.department.manager_removed` (retrait automatique, D4).

**Tests.**
- **PHPUnit :**
  - droits de chaque rôle en consultation et en gestion ;
  - règles D4, D6 et D7 ;
  - retrait automatique de la désignation ;
  - entrées du journal.
- **Postman :** nouveau dossier « DÉPARTEMENTS ».
- **Écran associé :** `/departements`, dans le groupe « Documents » du menu, comme dans la maquette. Il montre des cartes accessibles au clavier, une fenêtre de détail et un formulaire de création et de modification.

---

## Phase 2 : référentiels

### Lot 2.1 : Clients (Terminé)

Livré et publié le 25/11/2026. Décisions C1 à C4 : voir `docs/DECISIONS.md`. Rapport : `docs/rapports/RAPPORT_ACTIVITE_2026-11-25.md`.

**Objectif.** Tenir le référentiel des clients du cabinet et leurs départements de suivi (CDC section 3, RG-02 à RG-04).

**Contenu livré.**
- **Table `clients` :** code unique, dénomination, forme juridique, secteur, régime fiscal, RCCM, DFÉ, adresse, téléphone, e-mail, contact dirigeant, date de début de la relation, état actif ou radié.
- **Table `client_department` (RG-02) :** un client est suivi par un ou plusieurs départements ; le même dossier est partagé (RG-07).
- **API :**
  - liste paginée avec recherche littérale (nom, code, secteur, contact) et filtre par département ;
  - fiche détaillée ;
  - création et modification réservées à `clients.manage` ;
  - rattachement aux départements ;
  - aucune route de suppression : un client sera radié au lot 5.2, avec conservation de son code.
- **Code (C2, C4) :** généré par le serveur au format `CLI-0001`, refusé en entrée, jamais modifiable.
- **Champs obligatoires (C1) :** dénomination de 3 à 160 caractères ; les autres champs restent facultatifs, y compris les départements de suivi depuis le 02/12/2026 (un client sans département est suivi par les comptes qui voient toute la compagnie ; un compte limité à son département y rattache le sien). La dénomination est enregistrée en majuscules.
- **Visibilité (C3, Q-14 provisoire) :** Super Administrateur, Directeur et Responsable GED voient tout le cabinet ; Responsable de Département et Collaborateur voient les clients de leur département ; Stagiaire et Auditeur ne voient aucun client avant le lot 2.4.
- **Journal :** `admin.client.created` et `admin.client.updated`, avec l'auteur, le client et les changements.
- **Écran associé :** `/clients`, dans le groupe « Documents » du menu. Tableau Code, Client, Départements associés, Documents, Dernière activité et Actions ; recherche, filtre département, formulaire de création et de modification, fiche détaillée. Les compteurs de documents et la dernière activité restent à « — » tant que le lot 3 n'existe pas.
- **Tests :** 13 tests backend (126 assertions) et 6 tests frontend.
- **Postman :** dossier « CLIENTS (lot 2.1) ».

### Lot 2.2 : Arborescence et modèle de dossier client (Terminé)

Livré le 25/11/2026. Décisions Q-05 et Q-06 : voir `docs/DECISIONS.md`.

**Objectif.** Représenter en base l'arborescence de référence (CDC section 4) et générer le dossier de chaque client (RG-03 à RG-05).

**Contenu livré.**
- **Table `folders` :** parent, client, nom, chemin unique, profondeur absolue (`depth`), niveau relatif (`level`), nature (`FolderKind`), marqueurs « restreint », « lecture seule » et « système », auteur.
- **Huit espaces :** 00_DIRECTION, 01_CLIENTS, 02 à 06, 99_ARCHIVES.
- **Q-06 :** `00_DIRECTION` reçoit ses 4 sous-dossiers nommés dans le CDC. Aucun sous-dossier inventé dans les espaces 02 à 06 ni dans 99_ARCHIVES.
- **Modèle `_MODELE_DOSSIER_CLIENT` :** A_PERMANENT (A1 à A4) et B_EXERCICES, verrouillé en lecture seule.
- **Dossier client :** généré automatiquement à la création, au format `CLI-0001_NOM-DU-CLIENT`, avec copie du modèle. Le nom est figé à la création ; le code client reste la référence définitive (C4).
- **Clients existants :** `php artisan ged:folders-sync` et `FolderTreeSeeder`, tous deux idempotents.
- **API :**

| Méthode et route | Droit | Rôle |
|------------------|-------|------|
| `GET /api/v1/folders` | Policy `viewAny` | Racines, ou enfants d'un dossier avec `?parent_id=`. Filtrage selon le rôle et le périmètre client. |
| `GET /api/v1/folders/{id}` | Policy `view` | Détail, enfants visibles et fil d'Ariane. |
| `POST /api/v1/folders` | `folders.create` + Policy `create` | Création d'un dossier libre. |

- **Q-05 :** les 4 niveaux se comptent depuis le dossier client (niveau 1), `01_CLIENTS` ne compte pas. Aucun dossier de niveau 1 ou 2 n'est créé par un utilisateur ; le niveau 4 est la limite absolue.
- **Espaces restreints :** `00_DIRECTION` pour le Directeur et le Responsable GED, `03_RH_CABINET` pour le Directeur seul, `99_ARCHIVES` fermé par défaut en attendant Q-11.
- **Journal :** `admin.folder.created` pour les dossiers libres. Le chemin du dossier est ajouté à l'entrée de création du client.
- **Tests :** 16 tests backend (110 assertions) et un dossier Postman « ARBORESCENCE (lot 2.2) » de 28 requêtes (84 assertions).

### Lot 2.0, étape A : socle multi-compagnies (À valider)

Développé le 27/11/2026. Décisions M1 à M3 : voir `docs/DECISIONS.md`.

**Contenu livré.**
- **Table `compagnies`** (conservée) complétée : code court définitif (2 à 10 majuscules ou chiffres), RCCM, DFÉ, adresse, téléphone, e-mail, actif, auteur. Compagnie « DC-KNOWING » (code `DCK`) créée par la migration ; toutes les données existantes y sont rattachées.
- **`company_id`** sur les comptes, départements, clients, dossiers, exercices, accès exceptionnels, catégories et types documentaires, délégations et journal ; clé étrangère vers `compagnies`. Codes de départements et de clients, chemins de dossiers et codes documentaires uniques **par compagnie** ; numérotation des clients propre à chaque compagnie (`CLI-0001`).
- **Isolation :** filtre automatique (`BelongsToCompany`, `CompanyScope`) sur chaque donnée métier, contrôle de compagnie dans les Policies et les règles de validation ; une donnée d'une autre compagnie répond 404.
- **Rôles :** le Super Administrateur devient un compte de la plateforme, sans compagnie et sans accès au contenu ; nouveau rôle système « Administrateur de compagnie » (`admin_compagnie`) avec les pouvoirs de l'ancien Super Administrateur, limités à sa compagnie ; permission `companies.manage`. Au moins un Administrateur de compagnie actif par compagnie (règle G2 étendue).
- **Compagnies (API `/api/v1/companies`, Super Administrateur) :** liste, création (avec l'arborescence de référence et les 38 types documentaires de la liste type), modification, désactivation (sessions fermées, connexion refusée) et réactivation, création des administrateurs.
- **Comptes :** l'Administrateur de compagnie ne voit et ne gère que les comptes de sa compagnie ; le Super Administrateur choisit la compagnie d'un nouveau compte. `/auth/me` renvoie la compagnie.
- **Journal :** chaque entrée porte sa compagnie ; un compte de compagnie ne lit que le journal de sa compagnie.
- **Écrans :** module « Compagnies » (menu Administration), nom de la compagnie dans la barre latérale, compagnie dans le formulaire et la liste des comptes pour le Super Administrateur.
- **Tests :** 19 tests d'isolation et de gestion des compagnies ; suite complète 194 tests PHP ; 5 tests frontend du module (suite complète 56) ; dossier Postman « MULTI-COMPAGNIES (étape A) » de 22 requêtes.
- **Base locale :** sauvegarde `storage/backups/ged-dc-knowing_avant_etape_A_2026-11-27.sql` (non versionnée). Des colonnes `company_id` avaient été ajoutées hors migration le 26 ou le 27/11 ; le correctif `2026_11_27_120100` les a rattachées et reliées. Une table `documents` existe aussi hors migration : à traiter au lot 3.2.

### Lot 2.0, étape B : Super Administrateur principal (À valider)

Développé le 27/11/2026. Décision M4 : voir `docs/DECISIONS.md`.

- **`users.is_primary` :** un seul compte principal ; la migration désigne le plus ancien Super Administrateur actif ; `ged:create-admin` désigne le premier Super Administrateur créé.
- **Protections serveur :** le compte principal n'est jamais désactivé ; il garde toujours son rôle ; aucun autre compte, même Super Administrateur, ne peut le modifier ni réinitialiser son mot de passe. Aucune route de suppression de compte n'existe.
- **Transmission :** `POST /api/v1/admin/users/{id}/transfer-primary`, par le compte principal lui-même, avec son mot de passe, vers un autre Super Administrateur actif de la plateforme ; journalisée (`admin.user.primary_transferred`). Il existe donc toujours un compte principal actif.
- **Écrans :** badge « Compte principal protégé » ; interrupteur d'activation désactivé et bouton « Modifier » masqué pour les autres comptes ; bouton « Transmettre le compte principal » dans la fiche, visible du seul compte principal.
- **Tests :** 6 tests backend (suite 201), 1 test frontend (suite 57), dossier Postman « COMPTE PRINCIPAL (étape B) » de 9 requêtes.

### Lot 2.0, étape C : logo par compagnie (À valider)

Développé les 27 et 29/11/2026. Décision M9 : voir `docs/DECISIONS.md`.

- **Stockage :** disque privé `storage/app/private/logos/{compagnie}`, nom technique ; l'ancien fichier est supprimé au remplacement. Le logo est servi par l'API (aucun dossier public, en-tête `nosniff`).
- **Contrôles :** PNG, JPG ou WebP, 2 Mo au plus, 64 à 4 000 pixels de côté ; SVG refusé.
- **API :** `GET /api/v1/company/logo` (tout compte de la compagnie) ; `POST` et `DELETE /api/v1/company/logo` (Administrateur de compagnie, `settings.manage`) ; `GET`, `POST`, `DELETE /api/v1/companies/{id}/logo` (Super Administrateur). `/auth/me` et la liste des compagnies renvoient l'adresse du logo, avec un paramètre de version.
- **Journal :** `admin.company.logo_updated` (import ou remplacement), `admin.company.logo_removed`.
- **Écrans :** logo dans la barre latérale (à défaut, monogramme aux initiales de la compagnie) ; page « Paramètres » de l'Administrateur de compagnie (informations, logo) ; logo dans la fiche d'une compagnie pour le Super Administrateur ; aperçu avant validation, remplacement, retrait confirmé.
- **Tests :** 6 tests backend, 3 tests frontend (suite 60), dossier Postman « LOGO DE LA COMPAGNIE (étape C) » de 15 requêtes (image `docs/postman/fixtures/logo-test.png`).

### Lot 2.0, étape D : rôles et habilitations (À valider)

Développé le 29/11/2026. Décision M3 et capture de référence : voir `docs/DECISIONS.md`.

- **Groupes (rôles) :** catalogue commun géré par le Super Administrateur de la plateforme (`roles.manage`) ; chaque groupe a un code figé, une description, des responsabilités, une portée (« Toute la compagnie », « Son département », « Accès nominatifs uniquement ») et ses droits classés par module. Les rôles système gardent leur code et leur portée ; le Super Administrateur et l'Administrateur de compagnie ont des droits verrouillés. Une permission de plateforme n'est jamais donnée à un groupe de compagnie.
- **Portée :** les contrôles d'accès lisent la portée du groupe et non plus son nom (clients, départements, exercices, périmètre) ; les espaces restreints s'ouvrent par `espaces.direction`, `espaces.rh`, `espaces.archives`.
- **Habilitations supplémentaires :** droits ajoutés à un compte en plus de son groupe (`habilitations.manage`, Administrateur de compagnie) ; seuls les droits non donnés par le groupe sont enregistrés.
- **Seeder :** ne réécrit plus un groupe modifié depuis l'interface ; seuls les groupes verrouillés sont resynchronisés.
- **API :** `GET/POST /api/v1/admin/roles`, `PATCH /api/v1/admin/roles/{id}`, `GET /api/v1/admin/roles/{id}/members`, `PUT /api/v1/admin/users/{id}/permissions`, `GET /api/v1/admin/login-rules`.
- **Journal :** `admin.role.created`, `admin.role.updated` (droits ajoutés et retirés), `admin.user.permissions_updated`.
- **Écrans :** page « Utilisateurs et rôles » à trois onglets : Groupes d'utilisateurs (liste Code, Description, Membres ; fiche du groupe avec portée, droits par module et membres ; consultation seule pour l'Administrateur de compagnie), Utilisateurs (avec les habilitations supplémentaires dans la fiche d'un compte), Règles de connexion (consultation).
- **Tests :** 9 tests backend, 3 tests frontend (suite 62), dossier Postman « RÔLES ET HABILITATIONS (étape D) » de 19 requêtes.
- **Suite possible :** découpage plus fin des permissions (consultation, création, modification séparées pour les comptes et les clients), à décider.

### Lot 2.0, étape E : tableau de bord et corrections d'affichage (À valider)

Développé le 29/11/2026, sur le modèle de la maquette (« vDashboard ») et des corrections de conformité approuvées.

- **Tableau de bord :** « Accueil » devient « Tableau de bord » (groupe « Pilotage »). Carte d'accueil, six indicateurs, activité récente, derniers documents, répartition, alertes. Tous les chiffres viennent du serveur, dans le périmètre du compte (portée du groupe) : clients suivis, exercices actifs, exercices à archiver, clients par département. Les indicateurs documentaires (documents visibles, en attente de validation, rejetés) affichent « — » avec la mention du module à venir : aucune valeur inventée. L'ancien contrôleur (valeur 24 codée en dur, inutilisable) est remplacé.
- **Alertes :** clients actifs sans exercice de l'année (exercises.create), exercices clôturés à archiver (archives.propose), comptes verrouillés ou désactivés (users.manage), profil à accès nominatifs. Plateforme : compagnie active sans administrateur actif, compagnies désactivées, comptes verrouillés ou désactivés.
- **Activité récente :** sept dernières entrées du journal de la compagnie, réservées à journal.view.
- **Compte de la plateforme :** compagnies actives et désactivées, comptes actifs et verrouillés, groupes d'accès, administrateurs de compagnie, comptes actifs par compagnie ; aucun contenu documentaire.
- **API :** `GET /api/v1/dashboard` (remplace `/dashboard/stats`).
- **Affichage :** pastille de code ébène et or clair (clients, exercices) ; fiche client en panneau latéral droit ; fil d'Ariane dans la barre du haut ; pied de la barre latérale (profil, déconnexion, réduction du menu mémorisée) ; groupes de menu Pilotage, Documents, Administration (Traitement apparaîtra avec les validations et les archives).
- **Tests :** 6 tests backend, 3 tests frontend (suite 65), dossier Postman « TABLEAU DE BORD (étape E) » de 12 requêtes.
- **Point relevé :** SQLite accepte une colonne inconnue écrite entre guillemets (il la lit comme une chaîne) ; une erreur sur `locked_until` n'est apparue qu'à l'exécution Postman sur MySQL. Le dossier Postman de chaque lot reste donc nécessaire.

### Explorateur documentaire : lots 2.2 (révisé), 3.1, 3.2, 3.4, 3.5 et une partie du 3.6 (À valider)

Développé le 29/11/2026 d'après `docs/maquettes/maquette-module-documents.html`, aux couleurs de l'application. Décisions X1 à X7 : voir `docs/DECISIONS.md`.

- **Arborescence (X1, X2) :** Espace Clients (par client : « À classer », `00_PERMANENT` et ses 6 rubriques, un `EX_AAAA` par exercice avec 6 rubriques et 19 sous-rubriques) et Espace Cabinet (8 rubriques). Modèle défini dans `app/Support/DocumentTree.php` ; dossiers retrouvés par leur clé de modèle. Dossiers ajoutés : 4 niveaux sous le dossier client, 3 dans le cabinet ; renommage (dossiers du modèle pour un seul client), déplacement avec contenu et suppression si vide pour les dossiers ajoutés. Migration `2026_11_29_120000_adopt_explorer_tree` (refusée si un document existe) ; sauvegarde MySQL `storage/backups/ged-dc-knowing_avant_explorateur_2026-11-29.sql`.
- **Accès restreints (X7) :** Direction (espaces.direction), Ressources humaines (espaces.rh), Archives clients (espaces.archives), KYC / LBC-FT de chaque client (nouvelle permission espaces.kyc, Directeur et Responsable GED par défaut, à confirmer). La restriction s'étend au contenu du dossier.
- **Types et dépôt guidé (X3) :** 31 types client et 8 types cabinet, chacun relié à son dossier de rangement ; le dépôt choisit le client, le type, l'exercice et éventuellement un sous-dossier de la rubrique. Jusqu'à 20 fichiers par dépôt, tous contrôlés avant tout enregistrement.
- **Nommage (X4) :** `AAAA-MM-JJ_CLIENT_TYPE_TIERS_LIBELLE.ext` (CAB pour le cabinet, Divers sans tiers), suffixe « -2 » si le nom existe déjà dans le dossier.
- **Stockage (lot 3.2, Q-04, D1, D3) :** disque privé, nom technique aléatoire par compagnie, liste blanche et 500 Mo, type réel lu dans le contenu du fichier (un faux PDF est refusé), doublon refusé dans un même dossier, statut antivirus « non analysé » en local. Migration des documents corrigée ; les deux migrations retirées par D1 sont laissées sans effet (aucun fichier supprimé).
- **Consultation (lot 3.4) :** fiche du document, visionneuse plein écran (PDF, images, texte affichés par le navigateur ; autres formats à télécharger), téléchargement sous le nom calculé (documents.download). Consultations et téléchargements journalisés.
- **Explorateur (lot 3.5) :** onglets Espace Clients et Espace Cabinet, liste des clients avec compteur « À classer », arborescence, contenu du dossier (fil, actions, cartes des sous-dossiers, zone de dépôt, tableau), fiche à droite, recherche par nom, libellé ou tiers.
- **Déplacement et corbeille (lot 3.6) :** déplacement d'un document dans le même client ou dans le cabinet (documents.edit). Suppression logique depuis la fiche (documents.delete, motif facultatif journalisé), refusée dans un exercice clôturé ; le fichier est conservé. Corbeille par client ou pour l'Espace Cabinet, restauration dans le dossier d'origine (suffixe « -2 » si le nom a été repris). Aucune suppression définitive tant que les durées de conservation ne sont pas fixées (X6). Un dossier ajouté qui contient des documents à la corbeille ne se supprime pas.
- **Non repris de la maquette :** portail client (X5), durées de conservation (X6), nouveau client et nouvel exercice depuis l'explorateur (restent dans les modules Clients et Exercices).
- **API :** `GET /api/v1/explorer/clients|tree|types|documents|trash`, `DELETE /api/v1/documents/{id}`, `POST /api/v1/documents/{id}/restore`,, `POST /api/v1/documents` (multipart), `GET /api/v1/documents/{id}`, `/preview`, `/download`, `POST /api/v1/documents/{id}/move`, `POST|PATCH|DELETE /api/v1/folders`, `POST /api/v1/folders/{id}/move`.
- **Journal :** dossiers créés, renommés, déplacés, supprimés ; documents déposés, consultés, téléchargés, déplacés, supprimés et restaurés.
- **Contrôle visuel (30/11/2026) :** version de production, Edge sans interface, ordinateur, tablette et téléphone (aucun débordement horizontal, aucune erreur console hors favicon absent). Corrigé à cette occasion : code en double sur « 00_PERMANENT », barre de défilement sous les onglets, tableau compact quand la fiche est ouverte, messages de chargement.
- **Nouvelle version (lot 3.3, décisions V1 à V4) :** bouton « Nouvelle version » dans la fiche (documents.edit), fichier et note de version obligatoire (5 caractères au moins). La version précédente est conservée ; la fiche (type, date, tiers, libellé, statut) ne change pas (INC-07). Autre format accepté : le nom garde sa base et prend la nouvelle extension. Refus d'un fichier identique à la version courante ou déjà déposé dans le dossier, d'un exercice clôturé et d'un document à la corbeille. Historique des versions dans la fiche (numéro, auteur, date, note, format, taille), téléchargement de chaque version (documents.download, journalisé avec le numéro ; nom suffixé « _v1 » pour une ancienne version). API : `GET|POST /api/v1/documents/{id}/versions`, `GET /api/v1/documents/{id}/versions/{version}/download`. Colonne `document_versions.note` ajoutée (migration du 30/11/2026, base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_lot_3.3_2026-11-30.sql`).
- **Tests :** 13 tests d'arborescence, 19 tests de documents (dont 5 pour la corbeille et 5 pour les versions) ; 5 tests frontend ; dossier Postman « EXPLORATEUR DOCUMENTAIRE » de 27 requêtes (fichiers `fixtures/document-test.pdf`, `fixtures/document-version-test.pdf` et `fixtures/page-test.html`).
- **Point relevé, hors lot :** `DelegationController` (lot 4.3 bloqué) hérite d'une classe inexistante, ce qui fait échouer `php artisan route:list` ; il n'est pas utilisé et n'a pas été modifié.

### Lot 2.3 : Exercices annuels (À valider)

Développé le 27/11/2026. Décisions Q-10, MAN-05 et E1 à E4 : voir `docs/DECISIONS.md`.

**Objectif.** Gérer les exercices de chaque client et leurs 7 rubriques (RG-06).

**Contenu livré.**
- **Table `exercises` :** client, année civile, statut (actif, clôturé, archivé), dossier de l'année (`folder_id`), clôture (date, auteur), dernière réouverture (date, auteur, motif). Un exercice par client et par année.
- **Ouverture automatique (Q-10) :** à la création d'un client (année en cours) et chaque 1er janvier pour les clients actifs (`php artisan ged:exercises-open`, planifiée ; rejouable sans doublon).
- **Création manuelle :** années en cours ou passées, jamais future ; permission `exercises.create` (Responsable GED ; Responsable de Département pour les clients de son département). Refusée pour un client radié.
- **Clôture (MAN-05) :** permission `exercises.close` (Responsable GED, Directeur), à partir du 1er janvier N+1 ; le dossier de l'année et ses 7 rubriques passent en lecture seule.
- **Réouverture :** motif obligatoire (10 à 500 caractères), dossier de nouveau modifiable.
- **API :**

| Méthode et route | Droit | Rôle |
|------------------|-------|------|
| `GET /api/v1/exercises` | Clients visibles | Liste triée par code client puis année, recherche, filtres statut et année ; années disponibles ; clients pour lesquels le compte peut créer. |
| `GET /api/v1/clients/{id}/exercises` | Policy du client | Exercices d'un client (fiche client). |
| `GET /api/v1/exercises/{id}` | Policy `view` | Détail. |
| `POST /api/v1/clients/{id}/exercises` | `exercises.create` + Policy `create` | Création manuelle. |
| `POST /api/v1/exercises/{id}/cloture` | `exercises.close` + Policy | Clôture. |
| `POST /api/v1/exercises/{id}/reouverture` | `exercises.close` + Policy | Réouverture motivée. |

- **Journal :** `admin.exercise.created` (mode automatique ou manuel), `admin.exercise.closed`, `admin.exercise.reopened` (avec le motif).
- **Écran associé :** `/exercices`, groupe « Documents », fidèle à la maquette (Code, Client, Exercice, Statut, Documents, Clôture, Archivage, Actions), avec les actions « Clôturer » et « Rouvrir » ajoutées ; fiche client : exercices en pastilles.
- **Tests :** 22 tests backend, 7 tests frontend ; dossier Postman « EXERCICES (lot 2.3) » de 32 requêtes.
- **Exécution réelle (Newman, 27/11/2026) :** dossier EXERCICES, 32 requêtes, 92 vérifications, 0 échec. Le CLI Postman du poste est bloqué par une règle du registre Windows.

### Lot 2.4 : Droits par périmètre (Bloqué)

**Objectif.** Appliquer le modèle validé en Q-01 : le rôle donne les actions, le périmètre (département, client, dossier) donne l'endroit.

**Contenu prévu.**
- **Service de périmètre :** il calcule pour chaque utilisateur les clients et dossiers visibles et modifiables.
- **Table `access_grants` :** autorisations exceptionnelles par utilisateur et par périmètre (`access-grants.manage`, Super Administrateur), par exemple pour un auditeur ou un stagiaire.
- **Règles déjà décidées :** héritage vers le bas de l'arborescence ; espaces restreints fermés par défaut ; lecture seule prioritaire ; pas d'interdiction explicite.
- **Policies :** sur les clients, les dossiers, puis les documents.
- **Journal :** tout changement de droits (CDC section 9).

**Prérequis :**
- Lots 2.1 à 2.3.
- Confirmation des réglages provisoires Q-11 (espaces restreints) et Q-14 (visibilité des clients).
- Rattachement à un département obligatoire ou non pour les rôles Collaborateur, Stagiaire et Responsable de Département.

---

## Phase 3 : documents

### Lot 3.1 : Référentiels documentaires et nommage (Bloqué)

- Tables `document_types` et `document_categories`, liées aux rubriques (`settings.documentary`).
- **Nommage `AAAAMMJJ_CodeClient_TypeDoc_Objet_Statut` :** le nom de fichier est calculé à partir des métadonnées (recommandation INC-01) ; code d'espace pour les documents internes (INC-02).
- **Prérequis :** Q-07 (liste des types et catégories, types soumis à validation), INC-01, INC-02.

### Lot 3.2 : Dépôt et stockage sécurisés (Bloqué)

- **Stockage :** fichiers sur un disque privé, sous un identifiant technique, jamais dans `public/`.
- **Contrôles :**
  - extension, type MIME réel et cohérence ;
  - taille maximale paramétrable ;
  - formats interdits ;
  - empreinte du fichier pour signaler les doublons (ARB-07).
- **Fichiers suspects :** quarantaine (MAN-11) et analyse antivirus, traitée dans une file d'attente.
- **Dépôt multiple** (MAN-10).
- **Prérequis :** Q-03 (hébergement, antivirus), Q-04 (taille maximale, formats interdits), CDC-02.

### Lot 3.3 : Versions et métadonnées (À valider pour les versions ; métadonnées à faire)

- Tables `documents` et `document_versions` (fichier, empreinte, type MIME, taille, auteur, note).
- **RG-09 :** un document validé n'est jamais écrasé ; un nouveau fichier crée une nouvelle version.
- **Métadonnées minimales** (CDC section 9) : type, client ou espace, dossier, département, date du document, déposant, statut, commentaire.
- **Prérequis :** INC-07 (la modification des métadonnées crée-t-elle une version ?).

### Lot 3.4 : Consultation, aperçu, téléchargement (Bloqué)

- Téléchargement par un contrôleur qui vérifie les droits (`documents.download`).
- Aperçu des formats compatibles uniquement.
- Aucune exécution possible des fichiers déposés : en-têtes `Content-Disposition` et `nosniff`.
- Journal des accès sensibles.

### Lot 3.5 : Explorateur, recherche, filtres (Bloqué)

- Contenu d'un dossier, chemin complet, accès au dossier parent.
- Recherche par nom, mot-clé et code client.
- Filtres : client, département, exercice, dossier, type, statut, période.
- Tris : nom, date de dépôt, date du document, dernière mise à jour.
- Compteurs calculés uniquement sur les documents autorisés (DEF-07).
- **À décider :** recherche plein texte et reconnaissance de texte dans les images (CDC section 15).

### Lot 3.6 : Déplacement, suppression logique, corbeille (Bloqué)

- Déplacer un document (MAN-02).
- Suppression logique (`documents.delete`) et restauration (MAN-04).
- Toutes ces actions sont journalisées.

---

## Phase 4 : validation

### Module Validations (maquette : vValidations) : À valider

- **Décisions V5 à V8 (30/11/2026) :** statuts de la maquette (Brouillon, En attente, En cours de vérification, Validé, Rejeté) pour les types qui demandent une validation, les autres restant « Déposé » (X3) ; choix « Soumettre à validation » ou « Garder en brouillon » au dépôt, puis « Soumettre » (documents.submit, déposant seulement) ; valideurs : portée cabinet avec documents.validate (Directeur, Administrateur de compagnie) partout où ils voient, portée département (Responsable de département) pour les clients de son département ; Direction et RH restent réservées par la visibilité ; personne ne valide son propre dépôt ni la version qu'il a déposée ; une nouvelle version d'un document du circuit (hors brouillon) repasse En attente.
- **Écran `/validations`** (menu Traitement, pastille du nombre à traiter) : valideur, onglets En attente, En cours de vérification, Validés, Rejetés, Mes brouillons ; autres comptes, « Mes dépôts et validations » (À suivre, En attente, En vérification, Validés, Rejetés, Brouillons). Fenêtre « Examen du document » : informations, visionneuse, historique des décisions, Prendre en charge, Rejeter (motif de 10 caractères au moins, RG-10), Approuver, Soumettre, « Corriger et soumettre » (nouvelle version) après un rejet.
- **Explorateur :** choix brouillon ou soumission dans le dépôt guidé, statut, valideur et motif de rejet dans la fiche, accès à l'examen.
- **Tableau de bord :** indicateurs Documents visibles, En attente de validation et Documents rejetés désormais calculés (périmètre de validation, ou ses propres dépôts).
- **Données :** migration `2026_11_30_120000_add_validation_workflow` (documents : valideur, dates de soumission et de décision, motif ; table `document_decisions`) ; les documents déjà déposés dont le type demande une validation passent En attente. Base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_validations_2026-11-30.sql`.
- **API :** `GET /api/v1/validations`, `GET /api/v1/validations/summary`, `GET /api/v1/documents/{id}/decisions`, `POST /api/v1/documents/{id}/submit|take|approve|reject`. Journal : soumission, prise en charge, validation, rejet (statut avant et après, motif).
- **Tests :** 8 tests backend, 2 tests frontend ; dossier Postman « VALIDATIONS » de 26 requêtes (client de test créé à chaque exécution).
- **Reste :** notifications (module de l'en-tête), validation en lot, modification des métadonnées d'un document validé (INC-07).

### Lot 4.1 : Circuit de validation (Bloqué)

- **Statuts :** Brouillon, En attente, En cours de vérification, Validé, Rejeté, Archivé (CDC section 7).
- **Transitions :**
  - soumission d'un brouillon (MAN-01, `documents.submit`) ;
  - prise en charge ;
  - approbation ;
  - rejet avec un motif obligatoire (RG-10) ;
  - correction et nouvelle soumission.
- **Table `document_decisions` :** action, auteur, date, motif.
- **Prérequis :**
  - Q-12 (qui valide, et si l'on peut valider son propre dépôt) ;
  - MAN-06 et CDC-04 (circuit variable selon le type documentaire).

### Lot 4.2 : Notifications internes (Bloqué)

- Table `notifications` ; notifications marquées comme lues.
- Événements déclencheurs : soumission, décision, proposition d'archivage.
- **Prérequis :** canal de notification (CDC section 15 : interne seulement, ou aussi par e-mail).

---

## Phase 5 : archivage

### Module Dossiers permanents (maquette : vPermanent) : À valider

- **Décisions P6 à P8 (30/11/2026) :** accès comme la maquette (comptes de compagnie sauf les profils nominatifs, Stagiaire et Auditeur), chacun limité aux clients de son périmètre ; rubriques de 00_PERMANENT avec leur nombre de documents visibles, rubrique vide grisée ; clients actifs par défaut, recherche (nom, code) et case « Inclure les clients inactifs ».
- **Écran `/dossiers-permanents`** (menu Documents, entre Départements et Exercices annuels) : code, client, rubriques 01 à 06, nombre de documents, dernière mise à jour, bouton « Ouvrir » qui ouvre l'Explorateur sur le 00_PERMANENT du client (`/explorateur?client=…&folder=…`).
- **API :** `GET /api/v1/permanent-folders` (recherche, inactifs, pagination par 25) ; le profil `/auth/me` expose la portée du rôle (`role.scope`).
- **Page Clients :** la note du bas décrit désormais l'arborescence actuelle (« À classer », 00_PERMANENT, EX_AAAA) au lieu de l'ancienne (A_PERMANENT, 7 rubriques).
- **Tests :** 3 tests backend, 2 tests frontend (dont l'ouverture de l'Explorateur sur le dossier) ; dossier Postman « DOSSIERS PERMANENTS » de 10 requêtes.

### Lot 5.1 : Archivage et réouverture des exercices (À valider, module Archives du 30/11/2026)

- **Décisions A1 à A4 :** double contrôle (la confirmation vient d'un autre compte que l'auteur de la proposition) ; proposition refusée tant que l'exercice contient des documents non finalisés (brouillon, en attente, en vérification, rejeté), les documents gardant leur statut une fois archivés ; retrait par l'auteur ou refus par un compte qui confirme, motif de 10 caractères au moins ; proposition possible dès la clôture.
- **Écran `/archives`** (menu Traitement, pastille des propositions à confirmer) : exercices clôturés candidats (documents, non finalisés, date de clôture, proposition), Proposer, Retirer, Refuser, Confirmer (case à cocher obligatoire) ; dossiers archivés en lecture seule, Rouvrir (réouverture exceptionnelle motivée, RG-12 : l'exercice redevient clôturé).
- **Droits :** archives.propose (Responsable GED, Administrateur de compagnie), archives.confirm et archives.reopen (Directeur, Responsable GED, Administrateur de compagnie), dans le périmètre de visibilité des exercices.
- **Exercices :** les colonnes Documents et Archivage de l'écran `/exercices` sont désormais renseignées.
- **Données :** migration `2026_11_30_140000_add_archiving_to_exercises_table` (proposition et archivage : auteur, date). Base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_archives_2026-11-30.sql`.
- **API :** `GET /api/v1/archives`, `GET /api/v1/archives/summary`, `POST /api/v1/exercises/{id}/archive/propose|withdraw|refuse|confirm|reopen`. Journal : proposition, retrait, refus, confirmation, réouverture.
- **Tests :** 6 tests backend, 3 tests frontend ; dossier Postman « ARCHIVES » de 25 requêtes (client de test créé à chaque exécution).
- **Reste (lot 5.2) :** espace 99_ARCHIVES et radiation des clients (rubrique « 08 Archives clients » de l'Espace Cabinet), paramètres d'archivage et durées de conservation (X6).

#### Notes du plan initial

- **Table `archive_requests` :** proposition (`archives.propose`), confirmation manuelle (`archives.confirm`), réouverture motivée (`archives.reopen`).
- **Règles :** exercice archivé en lecture seule (RG-11) ; réouverture autorisée, motivée et journalisée (RG-12).
- **Signalement des exercices** susceptibles d'être archivés, selon des critères paramétrables.
- **Prérequis :**
  - Q-16 : le proposant peut-il confirmer sa propre proposition ?
  - CDC-05 : critères de signalement ;
  - CDC-06 : règle de clôture.

### Lot 5.2 : Espace 99_ARCHIVES et radiation des clients (Bloqué)

- Radiation d'un client, avec conservation de son code (INC-06).
- Transfert, ou simple marquage, vers 99_ARCHIVES au-delà de la durée de conservation.
- **Prérequis :** Q-17 (règle et durées légales de conservation), INC-04.

---

## Phase 6 : pilotage

### Lot 6.1 : Journal d'activité (À valider)

- **Écran `/journal`** (maquette : vJournal), menu Administration, permission `journal.view` (Directeur, Responsable GED, Administrateur de compagnie ; Super Administrateur de la plateforme avec filtre par compagnie) : tableau horodatage, utilisateur, action (couleur selon l'action), objet concerné et catégorie, résultat ; pagination par 50.
- **Filtres :** compagnie (plateforme), utilisateur (auteur ou compte concerné), catégorie (Connexion et sécurité, Comptes et droits, Organisation, Documents, Compagnie et plateforme, Journal), action, résultat, période (période incohérente refusée).
- **Détail d'une entrée (J2) :** panneau latéral avec auteur, compte concerné, adresse IP, navigateur et informations enregistrées (motif, version, ancienne et nouvelle valeur...). Clés sensibles (jeton, mot de passe) jamais renvoyées.
- **Export CSV (J1) :** entrées filtrées, 10 000 lignes au plus, séparateur « ; », UTF-8 lisible par Excel, valeurs commençant par = + - @ neutralisées (injection de formules). L'export est inscrit au journal (événement « Export du journal d'activité », filtres et nombre de lignes).
- **API :** `GET /api/v1/admin/audit-logs` (filtres `category`, `user_id` ajoutés), `GET /api/v1/admin/audit-logs/options`, `GET /api/v1/admin/audit-logs/export`. Présentation commune dans `app/Support/AuditLogPresenter.php`.
- **Tests :** 6 tests backend, 4 tests frontend ; dossier Postman « JOURNAL D'ACTIVITÉ » de 12 requêtes. Contrôle visuel fait (ordinateur et téléphone).

### Lot 6.2 : Tableau de bord (Bloqué)

- Indicateurs calculés selon le profil et limités au périmètre de l'utilisateur.
- Contenu : documents récents, validations en attente, activité récente, exercices à archiver (CDC section 3).
- Aucun chiffre affiché sans donnée réelle derrière.

### Lot 6.3 : Paramètres (À valider, module Paramètres du 30/11/2026)

- **Décisions S1 à S4 :** S1 types de documents : modifier le libellé et « validation requise », désactiver ou réactiver (absent du dépôt guidé, documents conservés), créer un type (code définitif sans « _ », catégorie, rubrique de rangement) ; ni suppression ni changement de code (T5). S2 catégories : consultation avec le nombre de types et renommage, sans ajout ni retrait. S3 dépôt : taille maximale (25, 50, 100, 200 ou 500 Mo) et dépôt multiple modifiables, formats autorisés et refusés en lecture seule (Q-04), statut antivirus affiché. S4 notifications enregistrées dès maintenant (appliquées par le futur module Notifications) et délai avant proposition d'archivage (dès la clôture, 1, 5, 7 ou 10 ans, compté depuis la fin de l'exercice), appliqué tout de suite.
- **Écran `/parametres`** : Administrateur de compagnie (settings.manage, tout) et Responsable GED (settings.documentary, sections documentaires ; notifications en lecture seule, comme la maquette). Sections : informations et logo de la compagnie, départements (résumé et lien), catégories, types de documents (onglets Espace Clients et Espace Cabinet), règle de nommage avec testeur, dépôt, notifications, archivage.
- **Données :** migration `2026_11_30_160000_add_company_settings_and_type_activation` (table `company_settings`, colonne `document_types.is_active`). Base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_parametres_2026-11-30.sql`.
- **API :** `GET|PATCH /api/v1/settings`, `PATCH /api/v1/document-categories/{id}`, `POST|PATCH /api/v1/document-types` (création avec rubrique ; modification limitée au libellé, à la validation et à l'activation). Journal : modification des paramètres (avant, après), création et modification d'un type, renommage d'une catégorie.
- **Correctif :** la relation `DocumentType::category` pointait sur une colonne inexistante (`category_id`) : la catégorie des types était toujours vide (regroupement du dépôt guidé compris).
- **Tests :** 6 tests backend, 2 tests frontend ajoutés ; dossier Postman « PARAMÈTRES » de 20 requêtes (réglages remis à l'état initial, type PM-TEST créé une fois puis désactivé).

#### Notes du plan initial

- **Informations du cabinet** (Q-19 : données officielles à fournir).
- **Paramètres de dépôt :** taille, formats.
- **Paramètres d'archivage et de notification.**
- **Droits :** `settings.manage` pour l'ensemble des paramètres ; `settings.documentary` pour les paramètres documentaires.

### Module En-tête : recherche globale et notifications (À valider, 30/11/2026)

- **Décisions N1 à N3 :** N1 un document soumis prévient les Responsables des départements qui suivent le client (Espace Cabinet : le Directeur) ; validation et rejet préviennent le déposant (motif compris). N2 archivage comme la maquette : proposition aux comptes qui confirment (sauf l'auteur), confirmation et refus à l'auteur de la proposition, réouverture au Directeur et au Responsable GED. N3 synthèse hebdomadaire le lundi à 7 h (commande `ged:weekly-digest`), seulement si elle est activée et pour les comptes qui ont des éléments à traiter. Chaque famille obéit à son interrupteur des Paramètres ; l'auteur d'une action n'est jamais notifié ; une notification ne fait jamais échouer l'action.
- **Écran :** cloche avec le nombre de notifications non lues (rafraîchie chaque minute), panneau « Notifications », « Tout marquer comme lu », clic qui ouvre le module concerné. Recherche globale (2 caractères au moins) sur les documents (nom, libellé, tiers, type), les clients et les dossiers du périmètre, tous clients confondus ; un résultat ouvre l'Explorateur sur le client, le dossier ou la fiche du document (`/explorateur?space=&client=&folder=&document=`). Le contenu des fichiers (OCR) n'est pas encore indexé.
- **Données :** table `user_notifications` (migration `2026_11_30_180000`). Base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_entete_2026-11-30.sql`.
- **API :** `GET /api/v1/search`, `GET /api/v1/notifications`, `POST /api/v1/notifications/{id}/read`, `POST /api/v1/notifications/read-all`.
- **Tests :** 4 tests backend, 2 tests frontend ; dossier Postman « EN-TÊTE » de 15 requêtes.

### Étape 1 de la feuille de route de l'audit (1er/12/2026, À valider)

- **Métadonnées (INC-07, L1 et L2) :** bouton « Modifier » dans la fiche (date, tiers, libellé, montant), sans nouvelle version ; le nom est recalculé selon X4 (suffixe « -2 » si besoin) ; journal avant et après (`document.metadata_updated`) ; refusé dans un exercice clôturé ou archivé. `PATCH /api/v1/documents/{id}`.
- **Verrou des documents validés (L3) :** modification réservée à son valideur et au Responsable GED ; déplacement et corbeille réservés au Responsable GED et à l'Administrateur de compagnie (settings.documentary), avec un motif obligatoire de 10 caractères au moins, journalisé. Une nouvelle version reste possible et repasse en attente (V8).
- **Droits par périmètre (lot 2.4, P1 à P5) :** `access_grants` alignée (types client, département, dossier ; mode consultation ou consultation et dépôt ; date de fin) ; `PerimeterService` branché sur `Client::visibleTo`, `Folder::visibleTo` (dossiers parents visibles pour la navigation), `Folder::accessibleTo` et `Document::visibleTo` (documents du sous-dossier accordé seulement) ; dépôt, nouvelle version et déplacement refusés en mode consultation. Panneau « Périmètre » dans la fiche d'un compte (access-grants.manage), pour les comptes qui ne voient pas toute la compagnie. API `GET|POST /api/v1/admin/access-grants`, `GET /api/v1/admin/access-grants/targets`, `DELETE /api/v1/admin/access-grants/{id}`. Migration `2026_11_30_200000`.
- **Correctifs (L4) :** `DelegationController` réparé (héritage et constructeur) et routes de délégation désactivées jusqu'à l'étape F ; `route:list` fonctionne de nouveau. Disque privé : `'serve' => false`. Icône d'onglet (`frontend/public/favicon.svg`, monogramme DC).
- **Données :** base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_etape1_2026-12-01.sql`.
- **Tests :** 4 tests de métadonnées et de verrou, 6 tests de périmètre (remplacent les 11 anciens tests des accès) ; 2 tests frontend ; dossier Postman « MÉTADONNÉES, VERROU ET PÉRIMÈTRE » de 39 requêtes.

### Chiffrement des documents au repos (1er/12/2026, À valider)

- **Décisions C1 à C8** (voir `docs/DECISIONS.md`) ; procédure complète dans `docs/conception/CHIFFREMENT_DOCUMENTS.md`.
- **Stockage :** chaque fichier est chiffré en AES-256-GCM au dépôt et à chaque nouvelle version (format `GEDENC1`, blocs de 1 Mo authentifiés, clé par fichier emballée par une clé de compagnie dérivée par HKDF). Fichiers `documents/{compagnie}/{uuid}.gedenc` sur le disque privé ; aucune copie en clair dans storage ; le fichier temporaire de PHP est supprimé après chiffrement.
- **Restitution :** visionneuse et téléchargements déchiffrés en flux côté serveur après contrôle des droits ; fichier altéré refusé (409, `FILE_INTEGRITY`) et journalisé (`document.integrity_failed`) ; `Cache-Control: private, no-store` ; 120 requêtes par minute et par compte (`throttle:document-files`).
- **Doublons :** empreinte HMAC-SHA256 propre à la compagnie (`content_hmac`) ; le SHA-256 en clair n'est plus enregistré.
- **Commandes :** `ged:keys-generate`, `ged:keys-rotate`, `ged:documents-encrypt`, `ged:documents-verify`.
- **Données :** migration `2026_12_01_100000` (`company_id`, `encryption`, `key_id`, `wrapped_key`, `content_hmac` sur `document_versions`). Base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_chiffrement_2026-12-01.sql`, fichiers d'origine dans `storage/backups/fichiers_avant_chiffrement_2026-12-01` (à supprimer après contrôle). Les 15 fichiers locaux sont chiffrés et vérifiés.
- **Tests :** 16 tests (fichier illisible sur le disque, restitution identique y compris sur plusieurs blocs, altération, troncature, échange de fichiers, isolation entre compagnies, doublons, rotation, migration, vérification, configuration absente, limitation de débit).
- **Limites :** voir la section « Limites connues » de la procédure.

### Étape 2 de la feuille de route de l'audit (1er/12/2026, À valider)

- **Décisions B1 à B4 et D1 à D3** (voir `docs/DECISIONS.md`).
- **Sélection multiple (B1) :** cases à cocher dans les listes de l'Explorateur et barre de sélection de la maquette (Télécharger, Déplacer, Soumettre, Supprimer, Désélectionner), chaque bouton n'apparaissant que si un document coché le permet. Chaque document est contrôlé comme s'il était seul (droits, périmètre, exercice clôturé, verrou L3 avec motif commun) ; les documents refusés sont ignorés et listés avec leur motif. 100 documents au plus par lot. Journal : action individuelle par document et résumé du lot (`document.bulk_action`). API `POST /api/v1/documents/bulk/{trash,move,submit,zip-check}`.
- **ZIP (B2) :** contrôle préalable (documents retenus, taille, écartés), puis `GET /api/v1/documents/bulk/zip?ids=` : archive produite en flux, fichiers déchiffrés bloc par bloc et compressés à la volée (formats déjà compressés stockés tels quels), aucun fichier temporaire. Rangement Client/Dossier/nom ; 1 Go en clair au plus ; budget de 120 documents par minute et par compte ; fichier illisible écarté et journalisé ; `document.zip_downloaded` et un `document.downloaded` par fichier.
- **Restauration d'une version (B3) :** bouton dans l'historique de la fiche ; la version choisie est re-chiffrée (nouvelle clé) en version n+1, note « Restauration de la version k » et commentaire facultatif ; mêmes contrôles qu'une nouvelle version ; un document du circuit repasse En attente. `POST /api/v1/documents/{id}/versions/{v}/restore`, `document.version_restored`.
- **Quota (B4) :** `compagnies.storage_quota_gb` (migration `2026_12_01_120000`, vide : illimité), fixé par le Super Administrateur dans le module Compagnies (colonne « Stockage », champ « Quota de stockage (Go) ») ; espace utilisé = taille en clair de toutes les versions, corbeille comprise ; dépôt, nouvelle version et restauration refusés au-delà ; alerte (`storage.alert`) aux comptes settings.documentary au franchissement de 80 % ; carte « Espace de stockage » dans les Paramètres.
- **Rubriques de l'Espace Cabinet (D1 à D3) :** bouton « Nouvelle rubrique » à la racine de l'Espace Cabinet (`POST /api/v1/folders` avec `space=cabinet` sans parent), numérotée après les rubriques existantes, visible par toute la compagnie.
- **Correctifs :** déplacement d'un document vers un dossier où son nom existe déjà : suffixe « -2 » (règle X4) ; débordement horizontal de la page quand le tableau des documents est plus large que sa colonne ; tailles affichées en Go au-delà de 1 Go et « 0 Ko » pour un espace vide.
- **Données :** base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_etape2_2026-12-01.sql`.
- **Tests :** 15 tests backend (actions groupées, ZIP, restauration, quota, rubriques), 4 tests frontend ; dossier Postman « ACTIONS GROUPÉES, RESTAURATION ET QUOTA » de 36 requêtes.

### Étape 3 de la feuille de route de l'audit : traitements en arrière-plan (1er/12/2026, À valider)

- **Décisions T1 à T6** (voir `docs/DECISIONS.md`) ; procédure complète dans `docs/conception/TRAITEMENTS_DOCUMENTS.md`.
- **Antivirus (T1) :** ClamAV en flux (INSTREAM) au dépôt, à chaque nouvelle version ; fichier infecté refusé et journalisé (`document.virus_detected`) ; service indisponible : « Non analysé », réanalyse en arrière-plan ; fichier infecté découvert plus tard : bloqué (affichage, téléchargement, ZIP, restauration), retiré de l'index, Responsables GED prévenus.
- **File de traitements :** tâche `ProcessDocumentVersion` après chaque dépôt, nouvelle version ou restauration (identifiant seul dans la file) ; commande `ged:documents-process [--all] [--sync]` planifiée toutes les 30 minutes.
- **Texte et recherche (T3, T5) :** texte des PDF lu en mémoire (smalot/pdfparser), OCR des images en flux (Tesseract), OCR des PDF scannés et aperçu PDF des fichiers Office via le seul dossier en mémoire vive (T2) ; texte stocké chiffré ; index de mots chiffrés (table `document_search_tokens`) utilisé par la recherche globale (« trouvé dans le contenu ») et la recherche de l'Explorateur.
- **Valeurs proposées (T4) :** date, tiers, montant détectés par règles locales, affichés dans la fiche avec « Appliquer » (`document.suggestions_applied`).
- **Rotation des clés :** `ged:keys-rotate` couvre aussi les aperçus et les textes extraits.
- **Données :** migration `2026_12_01_140000` ; dépendance `smalot/pdfparser`. Base locale sauvegardée dans `storage/backups/ged-dc-knowing_avant_etape3_2026-12-01.sql` ; 34 versions locales traitées (4 indexées ; les autres sans texte exploitable sans OCR).
- **Tests :** 11 tests backend (antivirus simulé, texte chiffré, index, recherche, OCR et LibreOffice simulés, dossier en mémoire, rotation, valeurs proposées), 2 tests frontend ; dossier Postman « TRAITEMENTS DES DOCUMENTS » de 8 requêtes.
- **Outils :** ClamAV, Tesseract, pdftoppm et LibreOffice non installés sur le poste local : vérification réelle au lot 7.1.

### Optimisation des performances (1er/12/2026, À valider)

- **Mesures** de chaque écran (nombre de requêtes SQL, durée en processus et à travers le serveur) et des enregistrements ; détail et recommandations dans `docs/conception/PERFORMANCE.md`.
- **Backend :** journal d'audit sans relecture de la structure de la table à chaque écriture (environ −450 ms par action journalisée) ; droits calculés une fois par requête (`App\Support\AccessCache`) et listes sans requête par ligne (Explorateur, Validations, Corbeille, Dossiers permanents) ; session réécrite seulement si elle change (`LazyDatabaseSessionHandler`) ; une transaction par requête d'écriture (`SingleTransactionWrites`) ; tâche de traitement insérée dans la transaction pour une file en base ; index `audit_logs(company_id, occurred_at)` (migration `2026_12_01_160000`).
- **Frontend :** recherche de l'Explorateur envoyée après la saisie ; données fraîches 30 s, marquées périmées après toute modification.
- **Tests :** 7 tests de performance (budget de requêtes par écran, session, transaction unique).
- **Reste à décider :** réglages de l'environnement local (MySQL de Laragon, cache, serveur web) et de production (lot 7.1), listés dans la note.

### Types d'organisation : Cabinet et Entreprise (02/12/2026, À valider)

- **Type obligatoire à la création** (`compagnies.type`, `App\Enums\OrganizationType`), définitif ensuite ; migration `2026_12_02_100000` (colonne `type`, cabinet par défaut pour les organisations existantes, et `folders.department_id` pour les dossiers de service).
- **Paramétrage par type :** arborescence interne (`DocumentTree::internal`), référentiel documentaire (`DocumentReferentialService::ENTREPRISE`), services ou départements créés d'office, nommage avec le code de l'entreprise (`DocumentNamingService::internalOwner`).
- **Modules :** clients, exercices, dossiers permanents et archives refusés à une entreprise par le middleware `organization.modules` (403 `MODULE_UNAVAILABLE`), espace client refusé dans l'Explorateur et au dépôt ; menus, routes et onglets masqués côté interface (`hasOrganizationModule`, garde `RequireModule`).
- **Services d'une entreprise :** dossier par service dans « Services », créé ou renommé avec le service ; visible par le service et par les comptes qui voient toute l'organisation ; validation et notification de dépôt par le responsable du service.
- **Tableau de bord entreprise :** services actifs, documents, en attente, rejetés, dépôts du mois, contrats ; documents par service ; pas d'alertes d'exercices.
- **Identité :** plus d'organisation codée en dur (e-mails au nom de l'organisation du compte, `GED_PLATFORM_NAME` et `VITE_PLATFORM_NAME` sinon) ; DC-KNOWING n'est plus créée par les migrations sur une installation neuve ; les seeders de test la créent au besoin.
- **Super Administrateur :** commande `ged:admin-password` pour définir sur le serveur le mot de passe du Super Administrateur existant.
- **Tests :** `EnterpriseOrganizationTest` (8 tests : paramétrage, modules refusés, nommage, type figé, visibilité et validation par service, tableau de bord, isolation), `PlatformAdminPasswordCommandTest` (3), seeders sur installation neuve ; interface : formulaire de type, menu et tableau de bord d'une entreprise, accès direct refusé, Explorateur à un seul espace.
- **Premier administrateur :** voir « Identifiants du premier administrateur » ci-dessous.

### Fiche d'identité de l'organisation (02/12/2026, À valider)

- **Champs :** raison sociale, sigle, forme juridique, RCCM, DFE, adresse, téléphone, e-mail, signataire (nom et fonction), logo et cachet ; migration `2026_12_02_140000` (`short_name`, `legal_form`, `signatory_name`, `signatory_title`, `stamp_path`).
- **Qui la tient :** le Super Administrateur à la création et dans le module Compagnies ; l'Administrateur de l'organisation dans Paramètres (`GET` et `PATCH /api/v1/company/identity`, permission `settings.manage`). Code, type et quota restent au Super Administrateur.
- **Cachet :** image PNG, JPG ou WebP de 2 Mo au plus, sur le disque privé (`stamps/{compagnie}`), servie uniquement à l'Administrateur de l'organisation (`/api/v1/company/stamp`) et au Super Administrateur (`/api/v1/companies/{id}/stamp`) ; import et retrait journalisés. Conservé pour les futurs documents générés.
- **Utilisation :** sigle dans la barre latérale et le fil d'Ariane ; e-mail de réinitialisation au nom du sigle, avec raison sociale, immatriculation et coordonnées ; export du journal nommé avec le code de l'organisation, raison sociale et date d'export en tête du fichier.
- **Tests :** `CompanyIdentityTest` (5 tests : création, mise à jour par l'Administrateur, accès réservé, cachet, e-mail), export du journal ; interface : fiche dans Paramètres, champs à la création d'une organisation.

### Identifiants du premier administrateur (02/12/2026, À valider)

- **Parcours :** la fenêtre « Ajouter un administrateur » s'ouvre dès l'organisation créée (et reste accessible depuis la liste des compagnies).
- **Mot de passe initial :** généré (renvoyé une seule fois par `POST /api/v1/companies/{id}/administrators`, champ `temporary_password`) ou défini par le Super Administrateur (`password`, `password_confirmation`, même politique que partout : 10 à 64 caractères, majuscule, minuscule, chiffre ; rien n'est renvoyé).
- **Changement à la première connexion :** case « Exiger un changement » (`must_change_password`), décochée par défaut dans l'interface ; sans précision, l'API garde l'ancien comportement (changement exigé). Récupération par « Mot de passe oublié ».
- **Journal :** création journalisée avec l'origine du mot de passe (`generated` ou `defined`) et l'obligation de changement, jamais sa valeur.
- **Tests :** `CompanyAdministratorCredentialsTest` (3 tests) ; interface : mot de passe défini, politique vérifiée avant l'envoi, case de changement.

### Codes, groupes et droits par organisation (02/12/2026, À valider)

- **Codes générés :** `App\Support\CodeGenerator` (trois premières lettres du nom et un numéro : TRA-01, ABS-01) pour les compagnies, départements ou services, types documentaires et groupes ; les formulaires n'ont plus de champ Code ; un code fourni reste accepté par l'API.
- **Suppression d'un groupe avec membres :** `DELETE /api/v1/admin/roles/{role}` avec `replacement` ; membres déplacés, puis groupe supprimé ; groupes système non supprimables.
- **Droits propres à chaque organisation :** table `company_role_permissions` (migration `2026_12_02_160000`), service `CompanyRoleService` ; `User::hasPermissionViaRole` et `getPermissionsViaRoles` lisent les droits adaptés de l'organisation du compte, sinon ceux du catalogue ; `PUT` et `DELETE /api/v1/admin/roles/{role}/organisation` (habilitations.manage) ; catalogue des groupes avec `customized` et `can_customize`.
- **Tests :** `GeneratedCodesTest` (4), `OrganizationRolePermissionsTest` (4), suppression avec réaffectation dans `RoleManagementTest` ; interface : codes annoncés, réaffectation, droits adaptés et retour aux droits par défaut.

### Lot 6.4 : Alertes d'échéances CGA (optionnel, Bloqué)

- Échéances du 31/01, du 30/04 et du 30/06 (ARB-09).
- **Prérequis :** Q-18 (ces alertes sont-elles souhaitées ?).

---

## Phase 7 : mise en production

### Lot 7.1 : Durcissement et mise en production (Bloqué)

- Hébergement, HTTPS, configuration de production, serveur d'envoi des e-mails.
- Sauvegardes et tests de restauration.
- Antivirus, OCR et conversion Office : installer ClamAV, Tesseract, poppler et LibreOffice, dossier en mémoire vive, processus de traitement supervisé (voir `docs/conception/TRAITEMENTS_DOCUMENTS.md`).
- Performances de production : PHP-FPM, OPcache, `php artisan optimize`, Redis pour le cache et la file, réglages MySQL (voir `docs/conception/PERFORMANCE.md`).
- Secrets du chiffrement des documents dans un coffre (clés hors du serveur, sauvegarde séparée), dossier temporaire de PHP sur un volume chiffré ou en mémoire, chiffrement du volume (voir `docs/conception/CHIFFREMENT_DOCUMENTS.md`).
- Files d'attente supervisées, journaux techniques.
- Performances selon la volumétrie (Q-08).
- Vérifications avant la mise en ligne : favicon, pages légales avec les textes validés par le cabinet, pages d'erreur.
- **Prérequis :** Q-03 (hébergement, stockage, sauvegardes), Q-08 (volumétrie).

---

## Hors de la version 1, sauf décision contraire

- Intégrations Google Drive, CRM, Task Flow, Compta Flow (Q-02).
- Double authentification.
