# Performance de l'application

Optimisation du 01/12/2026, après mesure de chaque écran et de chaque enregistrement.

## Corrections apportées

| Problème mesuré | Correction | Effet mesuré en local |
|-----------------|------------|-----------------------|
| `AuditLog` déclarait `$guarded` : Laravel relisait la structure de `audit_logs` dans `information_schema` à chaque écriture du journal | Liste explicite `$fillable` | Environ −450 ms sur chaque action journalisée (connexion, dépôt, téléchargement, modification…) |
| Une liste de documents recalculait les dossiers accessibles pour chaque document et chaque droit (voir, télécharger, déplacer, modifier, supprimer, valider) | `App\Support\AccessCache` : droits calculés une fois par requête ; droit de valider évalué en mémoire ; dossier, valideur et auteur de la corbeille chargés en une fois | Explorateur : 91 requêtes pour 12 documents, ramenées à un nombre constant ; idem pour les Validations (83 requêtes) |
| Dossiers permanents : trois requêtes par client affiché | Trois requêtes pour toute la page | 47 requêtes ramenées à un nombre constant |
| Session réécrite en base à la fin de chaque requête, même inchangée | `App\Session\LazyDatabaseSessionHandler` : réécriture seulement si le contenu change, ou une fois par minute pour l'activité | Une écriture disque de moins par clic |
| Plusieurs validations (commits) par enregistrement : la donnée, le journal, la notification… | Middleware `SingleTransactionWrites` : une transaction par requête d'écriture de l'API | Modification et corbeille : environ 550-730 ms ramenées à 310-430 ms en local |
| Tâche de traitement insérée dans la file après la transaction (écriture séparée) | File en base : insertion dans la transaction (invisible jusqu'à sa validation) | Environ −300 ms par dépôt en local |
| Recherche de l'Explorateur envoyée à chaque frappe | Envoi après 300 ms sans frappe ; résultats précédents conservés pendant le chargement | Moins de requêtes en attente pendant la saisie |
| Données relues à chaque retour sur une page | Données considérées fraîches 30 s ; toute modification les marque périmées | Retour sur une page sans attente |
| Journal d'activité lu par compagnie et par date | Index composite `audit_logs(company_id, occurred_at)` | Évite un tri de toute la table quand le journal grossit |

Les tests `tests/Feature/Performance` vérifient que le nombre de requêtes des écrans ne grandit pas avec le nombre de documents ou de clients, que la session n'est pas réécrite inutilement et que les écritures passent par une transaction unique.

## Ce qui reste lent sur le poste de développement

Une fois MySQL chaud, l'application traite un écran en 5 à 50 ms. Le temps restant, de 100 à 300 ms par clic en local, vient de l'environnement :

1. **MySQL de Laragon** : chaque écriture synchronise deux fois le disque (journal binaire actif avec `sync_binlog=1`, `innodb_flush_log_at_trx_commit=1`), et le nom de l'hôte est résolu à chaque connexion (`skip_name_resolve=OFF`). Sur ce disque, une simple écriture coûte de 100 à 300 ms.
2. **`php artisan serve`** traite une requête à la fois (le mode multiprocessus de PHP n'existe pas sous Windows) : les appels lancés en parallèle par l'interface attendent leur tour.
3. **Cache en base** (`CACHE_STORE=database`) : chaque limite de débit écrit dans la table `cache`.

### Réglages appliqués au poste local le 01/12/2026 (hors du dépôt)

- **MySQL de Laragon** (`C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini`, sauvegarde `my.ini.avant-optimisation-2026-12-01`) : `innodb_flush_log_at_trx_commit=2`, `innodb_buffer_pool_size=512M` et `sync_binlog=0` appliqués à chaud ; `skip-log-bin` actif au prochain redémarrage de MySQL. `skip-name-resolve` n'est **pas** activé : le seul compte `root` est `root@localhost`, et l'application se connecte par `127.0.0.1`.
- **Cache** : `CACHE_STORE=file` dans `.env` (sauvegarde `storage/backups/env_avant_optimisation_2026-12-01.bak`).
- **Serveur web** : l'API est servie par l'hôte virtuel Apache de Laragon `http://GED-DC-KNOWING.test`, qui traite plusieurs requêtes en parallèle. Le serveur de développement de l'interface y renvoie les appels (`frontend/.env.local` : `VITE_BACKEND_URL=http://GED-DC-KNOWING.test`, ignoré par Git). `php artisan serve` (port 8004) reste utilisable, notamment pour Postman.
- **Configuration en cache** (`php artisan config:cache`) : **obligatoire avec Apache sous Windows**. Sans elle, sous plusieurs requêtes simultanées, PHP charge parfois mal le fichier `.env` (fils d'exécution d'Apache), et des appels échouent au hasard en 401 ou 500 (« No application encryption key »). Mesure : 120 appels simultanés sans erreur une fois la configuration en cache.

> **À retenir** : après toute modification du `.env` ou d'un fichier de `config/`, lancer `php artisan config:cache`.
>
> Les tests ne lisent jamais ce cache (`APP_CONFIG_CACHE` et `APP_ROUTES_CACHE` dans `phpunit.xml`, test de garde `test_tests_never_use_a_cached_configuration`). Ils utilisent toujours leur base SQLite en mémoire.

## Liste de contrôle pour la production (lot 7.1)

- `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`.
- `composer install --no-dev --optimize-autoloader`, puis `php artisan optimize` (configuration, routes, événements, vues) à chaque déploiement.
- PHP-FPM avec OPcache (`opcache.validate_timestamps=0`, mémoire suffisante) derrière Nginx ; HTTP/2, compression gzip ou brotli, cache long des fichiers du frontend (noms avec empreinte).
- Redis pour le cache, les verrous et la file (`CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`). Les sessions restent en base : le décompte des sessions ouvertes en dépend. Avec Redis, les tâches de traitement sont envoyées après la validation de la transaction (géré par l'application).
- MySQL : `skip-name-resolve`, tampon InnoDB dimensionné sur la volumétrie (Q-08). Journal binaire et `innodb_flush_log_at_trx_commit` selon la politique de sauvegarde et de réplication.
- Processus de traitement de la file supervisé (voir `docs/conception/TRAITEMENTS_DOCUMENTS.md`).
- Coût du hachage des mots de passe : 12 tours bcrypt (environ 330 ms ici, beaucoup moins sur un serveur). À garder pour la sécurité : il ne joue qu'à la connexion.
