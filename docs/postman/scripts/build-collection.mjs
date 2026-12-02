/**
 * Génère la collection et l'environnement Postman de GED-DC-KNOWING.
 *
 *   node docs/postman/scripts/build-collection.mjs
 *
 * Source unique : modifier ce fichier puis relancer la commande, ne pas éditer le JSON à la main.
 * Seules les routes réellement exposées par l'API (php artisan route:list --path=api) figurent ici.
 */
import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const OUT = join(dirname(fileURLToPath(import.meta.url)), '..');

/* ------------------------------------------------------------------ outils */

const test = (name, body) => `pm.test(${JSON.stringify(name)}, function () {\n${body}\n});`;
const status = (code) => test(`Code HTTP ${code}`, `    pm.response.to.have.status(${code});`);
const errorCode = (code) =>
    test(`Code d'erreur ${code}`, `    pm.expect(pm.response.json().code).to.eql(${JSON.stringify(code)});`);
const message = (fragment) =>
    test(`Message : « ${fragment} »`, `    pm.expect(pm.response.json().message).to.include(${JSON.stringify(fragment)});`);
const fieldError = (field, fragment) =>
    test(
        `Erreur sur le champ « ${field} »${fragment ? ` : « ${fragment} »` : ''}`,
        [
            '    const errors = pm.response.json().errors || {};',
            `    pm.expect(errors, 'erreurs de validation').to.have.property(${JSON.stringify(field)});`,
            fragment ? `    pm.expect(errors[${JSON.stringify(field)}].join(' ')).to.include(${JSON.stringify(fragment)});` : '',
        ]
            .filter(Boolean)
            .join('\n'),
    );
const profile = (role, mustChange) =>
    test(
        `Profil complet${role ? ` (rôle ${role})` : ''}`,
        [
            '    const d = pm.response.json().data;',
            "    pm.expect(d).to.include.all.keys('id', 'name', 'email', 'role', 'permissions', 'department', 'must_change_password', 'last_login_at');",
            "    pm.expect(d.permissions, 'permissions').to.be.an('array');",
            "    pm.expect(d, 'aucun mot de passe exposé').to.not.have.property('password');",
            role ? `    pm.expect(d.role.key).to.eql(${JSON.stringify(role)});` : '',
            mustChange === undefined ? '' : `    pm.expect(d.must_change_password, 'mot de passe à changer').to.eql(${mustChange});`,
        ]
            .filter(Boolean)
            .join('\n'),
    );
const policyCheck = (variable) =>
    test(
        'Mot de passe temporaire conforme à la politique (14 caractères, majuscule, minuscule, chiffre)',
        [
            `    const p = pm.response.json().temporary_password;`,
            "    pm.expect(p).to.be.a('string').with.lengthOf(14);",
            '    pm.expect(p).to.match(/[A-Z]/);',
            '    pm.expect(p).to.match(/[a-z]/);',
            '    pm.expect(p).to.match(/[0-9]/);',
            `    pm.collectionVariables.set(${JSON.stringify(variable)}, p);`,
        ].join('\n'),
    );

/** Rejoue la même requête jusqu'à `times` fois pendant une exécution (Runner ou Postman CLI). */
const loop = (times) =>
    [
        "const done = Number(pm.collectionVariables.get('loop_count') || 0) + 1;",
        `if (done < ${times}) {`,
        "    pm.collectionVariables.set('loop_count', done);",
        '    if (pm.execution && pm.execution.setNextRequest) { pm.execution.setNextRequest(pm.info.requestName); }',
        '    else { postman.setNextRequest(pm.info.requestName); }',
        '} else {',
        "    pm.collectionVariables.set('loop_count', 0);",
        '}',
    ].join('\n');

/** Ignore la requête (sans la compter comme réussie) tant que le jeton de réinitialisation n'est pas renseigné. */
const skipWithoutResetToken = [
    "if (!pm.environment.get('reset_token')) {",
    "    console.log('Requête ignorée : renseignez la variable reset_token (voir le guide, étape manuelle).');",
    '    pm.execution.skipRequest();',
    '}',
].join('\n');

const auditEntry = (result) =>
    [
        status(200),
        "const body = pm.response.json();",
        test('Au moins une entrée trouvée', "    pm.expect(body.data).to.be.an('array').that.is.not.empty;"),
        'const entry = body.data[0] || {};',
        test(
            'Entrée produite par cette exécution',
            [
                "    const start = pm.collectionVariables.get('run_started_at');",
                '    if (start) {',
                '        // Marge de 2 minutes pour un éventuel décalage d\'horloge entre Postman et le serveur.',
                '        pm.expect(new Date(entry.occurred_at).getTime()).to.be.at.least(new Date(start).getTime() - 120000);',
                '    }',
            ].join('\n'),
        ),
        test(
            "Date et heure, adresse e-mail et adresse IP présentes",
            [
                "    pm.expect(entry.occurred_at).to.be.a('string').and.not.empty;",
                "    pm.expect(entry.email).to.be.a('string').and.not.empty;",
                "    pm.expect(entry.ip).to.be.a('string').and.not.empty;",
            ].join('\n'),
        ),
        test(`Résultat « ${result} »`, `    pm.expect(entry.result).to.eql(${JSON.stringify(result)});`),
    ].join('\n');

const json = (body) => ({ mode: 'raw', raw: JSON.stringify(body, null, 4), options: { raw: { language: 'json' } } });

function request(name, method, path, { body, file, form, pre, tests, description } = {}) {
    const event = [];
    if (pre) event.push({ listen: 'prerequest', script: { type: 'text/javascript', exec: pre.split('\n') } });
    if (tests) event.push({ listen: 'test', script: { type: 'text/javascript', exec: tests.split('\n') } });

    // file : { key, src } pour un envoi multipart (src relatif au dossier docs/postman) ; form : champs texte joints.
    const payload = file
        ? { body: { mode: 'formdata', formdata: [{ key: file.key, type: 'file', src: file.src }, ...Object.entries(form ?? {}).map(([key, value]) => ({ key, value: String(value), type: 'text' }))] } }
        : body ? { body: json(body) } : {};

    return {
        name,
        event,
        request: {
            method,
            header: body && !file ? [{ key: 'Content-Type', value: 'application/json' }] : [],
            url: `{{base_url}}${path}`,
            ...payload,
            ...(description ? { description } : {}),
        },
    };
}

const folder = (name, description, item) => ({ name, description, item });

const LOGIN = '/api/v1/auth/login';
const login = (email, password) => ({ email: `{{${email}}}`, password: `{{${password}}}` });
const genericFailure = [status(422), fieldError('email', 'Adresse e-mail ou mot de passe incorrect.')].join('\n');

/* -------------------------------------------------------------- requêtes */

const preparation = folder(
    '00 · Préparation',
    "Vérifie que l'API répond, obtient le cookie CSRF de Sanctum et ferme une éventuelle session laissée par une exécution précédente.",
    [
        request("00.1 Santé de l'API", 'GET', '/api/v1/health', {
            pre: [
                "pm.collectionVariables.set('run_started_at', new Date().toISOString());",
                "pm.collectionVariables.set('loop_count', 0);",
            ].join('\n'),
            tests: [
                status(200),
                test('API et base de données opérationnelles', [
                    '    const b = pm.response.json();',
                    "    pm.expect(b.status).to.eql('ok');",
                    "    pm.expect(b.database).to.eql('ok');",
                ].join('\n')),
            ].join('\n'),
        }),
        request('00.2 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', {
            tests: [
                status(204),
                test('Jeton XSRF récupéré', "    pm.expect(pm.collectionVariables.get('xsrf_token')).to.be.a('string').and.not.empty;"),
            ].join('\n'),
        }),
        request("00.3 Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
    ],
);

const withoutSession = folder(
    '01 · Accès sans session (E4, H1)',
    'Les routes protégées refusent toute requête sans session ; aucune inscription publique n\'existe.',
    [
        request('01.1 Profil sans session (E4)', 'GET', '/api/v1/auth/me', {
            tests: [status(401), errorCode('UNAUTHENTICATED'), message('Reconnectez-vous')].join('\n'),
        }),
        request('01.2 Administration sans session (E4)', 'GET', '/api/v1/admin/users', {
            tests: [status(401), errorCode('UNAUTHENTICATED')].join('\n'),
        }),
        request("01.3 Journal d'audit sans session (E4)", 'GET', '/api/v1/admin/audit-logs', {
            tests: [status(401), errorCode('UNAUTHENTICATED')].join('\n'),
        }),
        request('01.4 Changement de mot de passe sans session (C5)', 'PUT', '/api/v1/auth/password', {
            body: { current_password: 'x', password: 'x', password_confirmation: 'x' },
            tests: [status(401), errorCode('UNAUTHENTICATED')].join('\n'),
        }),
        request("01.5 Pas d'inscription publique (H1)", 'POST', '/api/v1/auth/register', {
            body: { name: 'Inconnu', email: '{{unknown_email}}', password: 'Inscription2026' },
            tests: [status(404), errorCode('NOT_FOUND')].join('\n'),
        }),
    ],
);

const connexion = folder(
    '02 · Connexion (A1 à A7, E2, E4, F1, F5)',
    'Connexion, messages d\'erreur, remise à zéro du compteur d\'échecs, profil, contrôle des permissions et déconnexion.',
    [
        request('02.1 Champs manquants (A2, A3)', 'POST', LOGIN, {
            body: {},
            tests: [status(422), fieldError('email', 'Saisissez votre adresse e-mail.'), fieldError('password', 'Saisissez votre mot de passe.')].join('\n'),
        }),
        request('02.2 Mot de passe incorrect (A3, A4)', 'POST', LOGIN, {
            body: { email: '{{standard_email}}', password: 'Mauvais2026x' },
            tests: [genericFailure, "pm.collectionVariables.set('invalid_credentials_body', pm.response.text());"].join('\n'),
        }),
        request('02.3 Adresse inconnue : réponse identique (A4)', 'POST', LOGIN, {
            body: { email: '{{unknown_email}}', password: 'Mauvais2026x' },
            tests: [
                genericFailure,
                test('Réponse strictement identique à celle d\'un mot de passe incorrect', "    pm.expect(pm.response.text()).to.eql(pm.collectionVariables.get('invalid_credentials_body'));"),
            ].join('\n'),
        }),
        request('02.4 Sans en-tête Referer : refus explicite', 'POST', LOGIN, {
            description: 'Sans en-tête Referer (ou Origin) d\'un domaine autorisé, Laravel n\'ouvre pas de session : la connexion est refusée avant toute vérification.',
            pre: ["pm.request.headers.remove('Referer');", "pm.request.headers.remove('X-XSRF-TOKEN');"].join('\n'),
            body: login('standard_email', 'standard_password'),
            tests: [status(400), errorCode('SESSION_REQUIRED')].join('\n'),
        }),
        request('02.5 Trois échecs supplémentaires (A6, préparation)', 'POST', LOGIN, {
            description: 'Rejouée 3 fois pendant une exécution : avec 02.2, le compte standard cumule 4 échecs consécutifs.',
            body: { email: '{{standard_email}}', password: 'Mauvais2026x' },
            tests: [genericFailure, loop(3)].join('\n'),
        }),
        request('02.6 Connexion réussie (A1, A2, A7)', 'POST', LOGIN, {
            body: login('standard_email', 'standard_password'),
            tests: [
                status(200),
                profile('collaborateur', false),
                test('Autorisations chargées (A7)', [
                    '    const p = pm.response.json().data.permissions;',
                    "    pm.expect(p).to.include('documents.upload');",
                    "    pm.expect(p).to.not.include('documents.validate');",
                ].join('\n')),
                "pm.environment.set('user_id', pm.response.json().data.id);",
            ].join('\n'),
        }),
        request("02.7 Profil de l'utilisateur connecté", 'GET', '/api/v1/auth/me', {
            tests: [
                status(200),
                profile('collaborateur', false),
                test('Même utilisateur que celui connecté', "    pm.expect(String(pm.response.json().data.id)).to.eql(String(pm.environment.get('user_id')));"),
            ].join('\n'),
        }),
        request('02.8 Administration refusée sans permission (E4)', 'GET', '/api/v1/admin/users', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('02.9 Journal refusé sans permission (E4)', 'GET', '/api/v1/admin/audit-logs', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('02.10 Déconnexion (E2, F5)', 'POST', '/api/v1/auth/logout', { tests: status(204) }),
        request('02.11 Profil après déconnexion (E2)', 'GET', '/api/v1/auth/me', {
            tests: [status(401), errorCode('UNAUTHENTICATED')].join('\n'),
        }),
        request('02.12 Compteur remis à zéro après la connexion réussie (A6)', 'POST', LOGIN, {
            description: 'Sans remise à zéro, ce serait le 5e échec consécutif et le compte serait verrouillé.',
            body: { email: '{{standard_email}}', password: 'Mauvais2026x' },
            tests: genericFailure,
        }),
    ],
);

const disabled = folder('03 · Compte désactivé (A3, E3)', 'Un compte désactivé ne peut pas se connecter.', [
    request("03.1 Connexion d'un compte désactivé (A3, E3)", 'POST', LOGIN, {
        body: login('inactive_email', 'inactive_password'),
        tests: [status(422), fieldError('email', 'Ce compte est désactivé.')].join('\n'),
    }),
]);

const lockout = folder(
    '04 · Verrouillage (A5, F2)',
    'Cinq échecs consécutifs verrouillent l\'adresse pendant 15 minutes, même avec le bon mot de passe. Le compte est déverrouillé en 05.5.',
    [
        request('04.1 Quatre échecs consécutifs (A5)', 'POST', LOGIN, {
            description: 'Rejouée 4 fois pendant une exécution.',
            body: { email: '{{lockout_email}}', password: 'Mauvais2026x' },
            tests: [genericFailure, loop(4)].join('\n'),
        }),
        request('04.2 Cinquième échec : verrouillage (A5, F2)', 'POST', LOGIN, {
            body: { email: '{{lockout_email}}', password: 'Mauvais2026x' },
            tests: [status(422), fieldError('email', 'bloquée pendant 15 minutes')].join('\n'),
        }),
        request('04.3 Bon mot de passe pendant le verrouillage (A5)', 'POST', LOGIN, {
            body: login('lockout_email', 'lockout_password'),
            tests: [status(422), fieldError('email', 'bloquée pendant 15 minutes')].join('\n'),
        }),
    ],
);

const administration = folder(
    '05 · Administration des comptes (B1, B2, E3, G1)',
    'Réservé à l\'Administrateur de compagnie : listes de référence, création avec mot de passe temporaire, rôle, activation, déverrouillage.',
    [
        request('05.1 Connexion de l\'Administrateur de compagnie', 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false), "pm.collectionVariables.set('admin_id', pm.response.json().data.id);"].join('\n'),
        }),
        request('05.2 Liste des rôles avec permissions et nombre de comptes', 'GET', '/api/v1/admin/roles', {
            tests: [
                status(200),
                test('Les 7 rôles avec libellé, description, permissions et nombre de comptes', [
                    '    const roles = pm.response.json().data;',
                    '    pm.expect(roles).to.have.lengthOf(7);',
                    '    roles.forEach(r => {',
                    "        pm.expect(r).to.have.all.keys('key', 'label', 'description', 'users_count', 'permissions');",
                    "        pm.expect(r.description).to.be.a('string').and.not.empty;",
                    "        pm.expect(r.users_count).to.be.a('number').and.at.least(0);",
                    "        r.permissions.forEach(p => pm.expect(p).to.have.all.keys('key', 'label'));",
                    '    });',
                ].join('\n')),
                test('Catalogue des permissions, cohérent avec celles des rôles', [
                    '    const body = pm.response.json();',
                    '    const all = body.meta.permissions.map(p => p.key);',
                    "    pm.expect(all).to.include.members(['companies.manage', 'users.manage', 'exercises.create']);",
                    "    pm.expect(body.data.map(r => r.key), 'le rôle de la plateforme est masqué').to.not.include('super_admin');",
                    '    body.data.forEach(r => r.permissions.forEach(p => pm.expect(all).to.include(p.key)));',
                    "    const admin = body.data.find(r => r.key === 'admin_compagnie');",
                    '    pm.expect(admin.permissions, \'toutes les permissions sauf la gestion des compagnies\').to.have.lengthOf(body.meta.permissions.length - 1);',
                    "    pm.expect(admin.users_count, 'au moins le compte Postman').to.be.at.least(1);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('05.3 Liste des départements', 'GET', '/api/v1/admin/departments', {
            tests: [status(200), test('Liste de départements', "    pm.expect(pm.response.json().data).to.be.an('array');")].join('\n'),
        }),
        request('05.4 Compte verrouillé visible dans la liste (A5, F2)', 'GET', '/api/v1/admin/users?search={{lockout_email}}', {
            tests: [
                status(200),
                test('Liste paginée', "    pm.expect(pm.response.json()).to.include.all.keys('data', 'meta', 'links');"),
                test('Le compte apparaît verrouillé', [
                    '    const u = pm.response.json().data[0];',
                    "    pm.expect(u.email).to.eql(pm.environment.get('lockout_email'));",
                    "    pm.expect(u.locked_until, 'fin du verrouillage').to.be.a('string');",
                    "    pm.collectionVariables.set('lockout_user_id', u.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('05.4b Recherche : « % » cherché tel quel (A2)', 'GET', '/api/v1/admin/users?search=%25', {
            description: 'Le caractère « % » saisi n\'est pas un joker : seuls les comptes dont le nom ou l\'adresse contient « % » sont renvoyés.',
            tests: [
                status(200),
                test('Aucun compte renvoyé sans « % » dans son nom ou son adresse', [
                    '    pm.response.json().data.forEach(u => pm.expect(u.name + u.email).to.include(\'%\'));',
                ].join('\n')),
            ].join('\n'),
        }),
        request('05.5 Déverrouillage du compte (A5)', 'POST', '/api/v1/admin/users/{{lockout_user_id}}/unlock', {
            tests: [status(200), message('déverrouillé')].join('\n'),
        }),
        request('05.6 Création refusée : données invalides', 'POST', '/api/v1/admin/users', {
            body: { name: '', email: '{{admin_email}}', role: 'role-inexistant' },
            tests: [status(422), fieldError('name'), fieldError('email', 'existe déjà'), fieldError('role')].join('\n'),
        }),
        request("05.7 Création d'un compte (B1, B2)", 'POST', '/api/v1/admin/users', {
            pre: "pm.collectionVariables.set('created_user_email', 'postman.cree.' + Date.now() + '@postman.test');",
            body: { name: 'Postman · Compte créé', email: '{{created_user_email}}', role: 'collaborateur' },
            tests: [
                status(201),
                test('Compte actif, mot de passe à changer à la première connexion', [
                    '    const d = pm.response.json().data;',
                    "    pm.expect(d.email).to.eql(pm.collectionVariables.get('created_user_email'));",
                    '    pm.expect(d.is_active).to.eql(true);',
                    '    pm.expect(d.must_change_password).to.eql(true);',
                    "    pm.collectionVariables.set('created_user_id', d.id);",
                ].join('\n')),
                test('Créateur du compte renseigné (A4)', "    pm.expect(String(pm.response.json().data.created_by.id)).to.eql(String(pm.collectionVariables.get('admin_id')));"),
                policyCheck('temporary_password'),
            ].join('\n'),
        }),
        request("05.8 Le mot de passe temporaire n'est plus renvoyé (B2)", 'GET', '/api/v1/admin/users/{{created_user_id}}', {
            tests: [
                status(200),
                test('Aucun mot de passe dans la fiche', "    pm.expect(pm.response.text()).to.not.include('temporary_password');\n    pm.expect(pm.response.json().data).to.not.have.property('password');"),
                test('Date et auteur de la création affichés (A4)', [
                    '    const d = pm.response.json().data;',
                    "    pm.expect(d.created_at).to.be.a('string').and.not.empty;",
                    "    pm.expect(d.created_by).to.have.all.keys('id', 'name');",
                    "    pm.expect(String(d.created_by.id)).to.eql(String(pm.collectionVariables.get('admin_id')));",
                ].join('\n')),
            ].join('\n'),
        }),
        request('05.9 Changement de rôle (E3)', 'PATCH', '/api/v1/admin/users/{{created_user_id}}', {
            body: { role: 'stagiaire' },
            tests: [status(200), test('Nouveau rôle appliqué', "    pm.expect(pm.response.json().data.role.key).to.eql('stagiaire');")].join('\n'),
        }),
        request("05.10 Désactivation d'un compte (E3)", 'POST', '/api/v1/admin/users/{{created_user_id}}/deactivate', {
            tests: [status(200), test('Compte désactivé', '    pm.expect(pm.response.json().data.is_active).to.eql(false);')].join('\n'),
        }),
        request('05.11 Interdiction de désactiver son propre compte (G1)', 'POST', '/api/v1/admin/users/{{admin_id}}/deactivate', {
            tests: [status(422), fieldError('user', 'propre compte')].join('\n'),
        }),
        request('05.11b Interdiction de modifier son propre rôle (A1)', 'PATCH', '/api/v1/admin/users/{{admin_id}}', {
            body: { role: 'directeur' },
            tests: [status(422), fieldError('role', 'Vous ne pouvez pas modifier votre propre rôle.')].join('\n'),
        }),
        request("05.12 Réactivation d'un compte", 'POST', '/api/v1/admin/users/{{created_user_id}}/activate', {
            tests: [status(200), test('Compte réactivé', '    pm.expect(pm.response.json().data.is_active).to.eql(true);')].join('\n'),
        }),
        request('05.13 Nouveau mot de passe temporaire (B2, B3)', 'POST', '/api/v1/admin/users/{{created_user_id}}/reset-password', {
            tests: [status(200), policyCheck('temporary_password'), message('sessions de ce compte ont été fermées')].join('\n'),
        }),
        request('05.14 Déconnexion de l\'Administrateur de compagnie', 'POST', '/api/v1/auth/logout', { tests: status(204) }),
    ],
);

const afterUnlock = folder('06 · Après déverrouillage (A5)', 'Le compte déverrouillé par l\'administrateur peut de nouveau se connecter.', [
    request('06.1 Connexion du compte déverrouillé (A5)', 'POST', LOGIN, {
        body: login('lockout_email', 'lockout_password'),
        tests: [status(200), profile('collaborateur', false)].join('\n'),
    }),
    request('06.2 Déconnexion du compte déverrouillé', 'POST', '/api/v1/auth/logout', { tests: status(204) }),
]);

const firstLogin = folder(
    '07 · Première connexion et politique des mots de passe (B3, B4, C1, C2, C4, C5, F4)',
    'Le mot de passe temporaire doit être changé avant tout accès ; la politique et l\'historique sont vérifiés par le serveur.',
    [
        request('07.1 Connexion avec le mot de passe temporaire (B3)', 'POST', LOGIN, {
            body: login('first_login_email', 'first_login_password'),
            tests: [status(200), profile('collaborateur', true)].join('\n'),
        }),
        request('07.2 Autres fonctionnalités bloquées (B4)', 'GET', '/api/v1/admin/audit-logs', {
            tests: [status(403), errorCode('PASSWORD_CHANGE_REQUIRED')].join('\n'),
        }),
        request('07.3 Profil accessible pendant le changement obligatoire (B4)', 'GET', '/api/v1/auth/me', {
            tests: [status(200), profile('collaborateur', true)].join('\n'),
        }),
        request('07.4 Mot de passe actuel incorrect (C5)', 'PUT', '/api/v1/auth/password', {
            body: { current_password: 'Faux2026Secret', password: '{{first_login_new_password}}', password_confirmation: '{{first_login_new_password}}' },
            tests: [status(422), fieldError('current_password', 'Le mot de passe actuel est incorrect.')].join('\n'),
        }),
        request('07.5 Moins de 10 caractères (C1)', 'PUT', '/api/v1/auth/password', {
            body: { current_password: '{{first_login_password}}', password: 'Court1Ab', password_confirmation: 'Court1Ab' },
            tests: [status(422), fieldError('password', 'au moins 10 caractères')].join('\n'),
        }),
        request('07.6 Sans majuscule ni chiffre (C2)', 'PUT', '/api/v1/auth/password', {
            body: { current_password: '{{first_login_password}}', password: 'minusculesseulement', password_confirmation: 'minusculesseulement' },
            tests: [status(422), fieldError('password', 'majuscule'), fieldError('password', 'chiffre')].join('\n'),
        }),
        request('07.7 Réutilisation du mot de passe actuel (C4)', 'PUT', '/api/v1/auth/password', {
            body: { current_password: '{{first_login_password}}', password: '{{first_login_password}}', password_confirmation: '{{first_login_password}}' },
            tests: [status(422), fieldError('password', '3 derniers mots de passe')].join('\n'),
        }),
        request('07.8 Choix du nouveau mot de passe (B3, C5, F4)', 'PUT', '/api/v1/auth/password', {
            body: { current_password: '{{first_login_password}}', password: '{{first_login_new_password}}', password_confirmation: '{{first_login_new_password}}' },
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('07.9 Accès rétabli après le changement (B4)', 'GET', '/api/v1/admin/audit-logs', {
            description: 'Le blocage « mot de passe à changer » est levé ; la permission manquante du rôle Collaborateur s\'applique désormais (FORBIDDEN).',
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('07.10 Déconnexion après la première connexion', 'POST', '/api/v1/auth/logout', { tests: status(204) }),
    ],
);

const changePassword = folder('08 · Modification du mot de passe (C5, F4)', 'Depuis le profil, avec vérification du mot de passe actuel.', [
    request('08.1 Connexion du compte standard', 'POST', LOGIN, {
        body: login('standard_email', 'standard_password'),
        tests: status(200),
    }),
    request('08.2 Modification du mot de passe depuis le profil (C5)', 'PUT', '/api/v1/auth/password', {
        body: { current_password: '{{standard_password}}', password: '{{new_password}}', password_confirmation: '{{new_password}}' },
        tests: [status(200), profile('collaborateur', false)].join('\n'),
    }),
    request('08.3 Déconnexion après la modification', 'POST', '/api/v1/auth/logout', { tests: status(204) }),
    request("08.4 L'ancien mot de passe est refusé", 'POST', LOGIN, {
        body: login('standard_email', 'standard_password'),
        tests: genericFailure,
    }),
    request('08.5 Connexion avec le nouveau mot de passe', 'POST', LOGIN, {
        body: login('standard_email', 'new_password'),
        tests: [status(200), profile('collaborateur', false)].join('\n'),
    }),
    request('08.6 Déconnexion du compte standard', 'POST', '/api/v1/auth/logout', { tests: status(204) }),
]);

const forgot = folder(
    '09 · Mot de passe oublié (D1, D3, D4, F3)',
    'Demande de lien (réponse identique dans tous les cas) et refus d\'un lien invalide. La requête 09.3 envoie un e-mail au compte postman.reinit@postman.test : son jeton sert au dossier 11 (étape manuelle).',
    [
        request('09.1 Adresse invalide (D1)', 'POST', '/api/v1/auth/forgot-password', {
            body: { email: 'pas-une-adresse' },
            tests: [status(422), fieldError('email', "n'est pas valide")].join('\n'),
        }),
        request('09.2 Demande pour une adresse inconnue (D3)', 'POST', '/api/v1/auth/forgot-password', {
            body: { email: '{{unknown_email}}' },
            tests: [
                status(200),
                message('Si un compte actif correspond à cette adresse'),
                "pm.collectionVariables.set('forgot_response', pm.response.text());",
            ].join('\n'),
        }),
        request('09.3 Demande pour un compte actif (D1, D2, D3, F3)', 'POST', '/api/v1/auth/forgot-password', {
            body: { email: '{{reset_email}}' },
            tests: [
                status(200),
                test('Réponse identique à celle d\'une adresse inconnue (D3)', "    pm.expect(pm.response.text()).to.eql(pm.collectionVariables.get('forgot_response'));"),
            ].join('\n'),
        }),
        request('09.4 Demande pour un compte désactivé (D3)', 'POST', '/api/v1/auth/forgot-password', {
            body: { email: '{{inactive_email}}' },
            tests: [
                status(200),
                test('Réponse identique (D3)', "    pm.expect(pm.response.text()).to.eql(pm.collectionVariables.get('forgot_response'));"),
            ].join('\n'),
        }),
        request('09.5 Lien invalide refusé (D4)', 'POST', '/api/v1/auth/reset-password', {
            body: { token: 'jeton-invalide', email: '{{reset_email}}', password: '{{reset_new_password}}', password_confirmation: '{{reset_new_password}}' },
            tests: [status(422), fieldError('token', 'invalide ou a expiré')].join('\n'),
        }),
    ],
);

const manualReset = folder(
    '11 · [Manuel] Réinitialisation avec le lien reçu (D2, D4, D6)',
    [
        'Étape manuelle, à exécuter SEULE après une exécution complète :',
        '1. Ouvrir storage/logs/laravel.log et copier la valeur « token » du dernier lien « /reinitialisation?token=…&email=postman.reinit%40postman.test ».',
        '2. La coller dans la variable d\'environnement reset_token.',
        '3. Exécuter uniquement ce dossier (ne pas relancer le dossier 09, qui demanderait un nouveau lien et invaliderait le jeton).',
        'Sans jeton, ces requêtes sont ignorées : elles ne sont pas comptées comme réussies.',
    ].join('\n'),
    [
        request('11.0 Cookie CSRF (étape manuelle)', 'GET', '/sanctum/csrf-cookie', {
            description: 'Ce dossier est exécuté seul : il obtient son propre cookie CSRF.',
            tests: status(204),
        }),
        request('11.1 Réinitialisation avec le lien reçu (D2, D4, D6)', 'POST', '/api/v1/auth/reset-password', {
            pre: skipWithoutResetToken,
            body: { token: '{{reset_token}}', email: '{{reset_email}}', password: '{{reset_new_password}}', password_confirmation: '{{reset_new_password}}' },
            tests: [status(200), message('réinitialisé')].join('\n'),
        }),
        request('11.2 Lien déjà utilisé refusé (D4)', 'POST', '/api/v1/auth/reset-password', {
            pre: skipWithoutResetToken,
            body: { token: '{{reset_token}}', email: '{{reset_email}}', password: 'Encore2026Secret', password_confirmation: 'Encore2026Secret' },
            tests: [status(422), fieldError('token', 'invalide ou a expiré')].join('\n'),
        }),
        request('11.3 Connexion avec le mot de passe réinitialisé (D2)', 'POST', LOGIN, {
            pre: skipWithoutResetToken,
            body: login('reset_email', 'reset_new_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('11.4 Déconnexion après la réinitialisation', 'POST', '/api/v1/auth/logout', {
            pre: skipWithoutResetToken,
            tests: status(204),
        }),
    ],
);

const audit = folder(
    "10 · Journal d'audit (E4, F1 à F5)",
    'Consultation par le Directeur (permission journal.view). Chaque contrôle vérifie que l\'entrée la plus récente date de cette exécution.',
    [
        request('10.1 Connexion du Directeur', 'POST', LOGIN, {
            body: login('director_email', 'director_password'),
            tests: [status(200), profile('directeur', false)].join('\n'),
        }),
        request('10.2 Administration des comptes refusée au Directeur (E4)', 'GET', '/api/v1/admin/users', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('10.3 Journal : connexions réussies (F1)', 'GET', '/api/v1/admin/audit-logs?event=auth.login.succeeded&email={{standard_email}}', {
            tests: auditEntry('success'),
        }),
        // Étape A : une tentative sur une adresse inconnue n'appartient à aucune compagnie ; elle figure
        // dans le journal de la plateforme, lu par le Super Administrateur.
        request('10.4 Connexion du Super Administrateur (plateforme)', 'POST', LOGIN, {
            body: login('platform_email', 'platform_password'),
            tests: [status(200), profile('super_admin', false)].join('\n'),
        }),
        request('10.4b Journal de la plateforme : connexions échouées (F1)', 'GET', '/api/v1/admin/audit-logs?event=auth.login.failed&email={{unknown_email}}', {
            tests: auditEntry('failure'),
        }),
        request('10.4c Reconnexion du Directeur', 'POST', LOGIN, {
            body: login('director_email', 'director_password'),
            tests: [status(200), profile('directeur', false)].join('\n'),
        }),
        request('10.5 Journal : verrouillage (F2)', 'GET', '/api/v1/admin/audit-logs?event=auth.account.locked&email={{lockout_email}}', {
            tests: auditEntry('failure'),
        }),
        request('10.6 Journal : demande de réinitialisation (F3)', 'GET', '/api/v1/admin/audit-logs?event=auth.password.reset.requested&email={{reset_email}}', {
            tests: auditEntry('success'),
        }),
        request('10.7 Journal : modification du mot de passe (F4)', 'GET', '/api/v1/admin/audit-logs?event=auth.password.changed&result=success&email={{first_login_email}}', {
            tests: auditEntry('success'),
        }),
        request('10.8 Journal : déconnexion (F5)', 'GET', '/api/v1/admin/audit-logs?event=auth.logout&email={{standard_email}}', {
            tests: auditEntry('success'),
        }),
        request('10.9 Aucun mot de passe dans le journal', 'GET', '/api/v1/admin/audit-logs', {
            tests: [
                status(200),
                test('Aucun des mots de passe utilisés par les tests n\'apparaît', [
                    '    const text = pm.response.text();',
                    "    ['standard_password', 'new_password', 'first_login_password', 'first_login_new_password', 'lockout_password', 'reset_new_password']",
                    '        .map(k => pm.environment.get(k)).filter(Boolean)',
                    '        .forEach(p => pm.expect(text).to.not.include(p));',
                    "    const temp = pm.collectionVariables.get('temporary_password');",
                    '    if (temp) { pm.expect(text).to.not.include(temp); }',
                ].join('\n')),
            ].join('\n'),
        }),
        request('10.10 Déconnexion du Directeur', 'POST', '/api/v1/auth/logout', { tests: status(204) }),
    ],
);

/* ------------------------------------------------- départements (lot 1.3) */

const logout = (name) => request(name, 'POST', '/api/v1/auth/logout', { tests: status(204) });

/** Entrée la plus récente du journal pour un événement de département, produite par cette exécution. */
const departmentAuditEntry = (event, check) =>
    [
        status(200),
        'const entry = pm.response.json().data[0] || {};',
        test(`Entrée « ${event} » produite par cette exécution`, [
            `    pm.expect(entry.event && entry.event.key).to.eql(${JSON.stringify(event)});`,
            "    const start = pm.collectionVariables.get('run_started_at');",
            '    if (start) { pm.expect(new Date(entry.occurred_at).getTime()).to.be.at.least(new Date(start).getTime() - 120000); }',
        ].join('\n')),
        test('Auteur et département renseignés', [
            "    pm.expect(String(entry.actor && entry.actor.id)).to.eql(String(pm.collectionVariables.get('admin_id')));",
            "    pm.expect(entry.details.department.code).to.eql(pm.collectionVariables.get('dep_code'));",
            check ?? '',
        ].filter(Boolean).join('\n')),
    ].join('\n');

const departments = folder(
    'DÉPARTEMENTS (lot 1.3)',
    'Consultation selon le rôle (D1), gestion par l\'Administrateur de compagnie (D2), responsable (D4), désactivation (D6), code (D7). '
        + 'Les départements créés ici ont un code « PM-… », effacé à chaque remise à zéro des comptes de test.',
    [
        // Rend le dossier exécutable seul (option -i), sans dépendre du dossier 00 de l'authentification.
        request('DEP.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', {
            pre: "if (!pm.collectionVariables.get('run_started_at')) { pm.collectionVariables.set('run_started_at', new Date().toISOString()); }",
            tests: [
                status(204),
                test('Jeton XSRF récupéré', "    pm.expect(pm.collectionVariables.get('xsrf_token')).to.be.a('string').and.not.empty;"),
            ].join('\n'),
        }),
        request('DEP.00b Fermeture d\'une session précédente', 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('DEP.01 Connexion du Directeur', 'POST', LOGIN, {
            body: login('director_email', 'director_password'),
            tests: [status(200), profile('directeur', false)].join('\n'),
        }),
        request('DEP.02 Liste de tous les départements (D1)', 'GET', '/api/v1/departments', {
            tests: [
                status(200),
                test('Départements avec code, nom, état, responsable et nombre de collaborateurs actifs', [
                    '    const list = pm.response.json().data;',
                    "    pm.expect(list).to.be.an('array').that.is.not.empty;",
                    "    list.forEach(d => pm.expect(d).to.include.all.keys('id', 'code', 'name', 'is_active', 'manager', 'active_members_count', 'created_at'));",
                    "    list.forEach(d => pm.expect(d, 'pas de liste de membres dans la liste').to.not.have.property('members'));",
                ].join('\n')),
                test('Département de test présent, avec son responsable', [
                    "    const dep = pm.response.json().data.find(d => d.code === 'DEP-TEST');",
                    "    pm.expect(dep, 'DEP-TEST').to.be.an('object');",
                    "    pm.expect(dep.manager.name).to.include('Responsable de Département');",
                    "    pm.collectionVariables.set('dep_test_id', dep.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('DEP.03 Création refusée au Directeur (D2)', 'POST', '/api/v1/departments', {
            body: { code: 'PM-REFUS', name: 'Postman · Refus' },
            tests: [status(403), errorCode('FORBIDDEN'), message('pas les droits')].join('\n'),
        }),
        logout('DEP.04 Déconnexion du Directeur'),
        request('DEP.05 Connexion du Responsable de Département', 'POST', LOGIN, {
            body: login('dept_manager_email', 'dept_manager_password'),
            tests: [status(200), profile('resp_dept', false)].join('\n'),
        }),
        request('DEP.06 Liste limitée à son département (D1)', 'GET', '/api/v1/departments', {
            tests: [
                status(200),
                test('Un seul département : le sien', [
                    '    const list = pm.response.json().data;',
                    '    pm.expect(list).to.have.lengthOf(1);',
                    "    pm.expect(list[0].code).to.eql('DEP-TEST');",
                ].join('\n')),
            ].join('\n'),
        }),
        request('DEP.07 Détail de son département avec ses collaborateurs', 'GET', '/api/v1/departments/{{dep_test_id}}', {
            tests: [
                status(200),
                test('Collaborateurs avec rôle, état et indicateur de responsable', [
                    '    const members = pm.response.json().data.members;',
                    "    pm.expect(members).to.be.an('array').that.is.not.empty;",
                    "    members.forEach(m => pm.expect(m).to.have.all.keys('id', 'name', 'role', 'is_active', 'is_manager'));",
                    '    const manager = members.find(m => m.is_manager);',
                    "    pm.expect(manager.role.key).to.eql('resp_dept');",
                    "    pm.collectionVariables.set('dept_manager_id', manager.id);",
                    "    const collaborator = members.find(m => m.is_active && m.role && m.role.key === 'collaborateur');",
                    "    pm.collectionVariables.set('collab_member_id', collaborator.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('DEP.08 Déconnexion du Responsable de Département'),
        // Compte collaborateur dont le mot de passe n'est jamais modifié par la collection
        // (celui de standard_email change au dossier 08) ; verrouillé au dossier 04, il est déverrouillé en 05.5.
        request('DEP.09 Connexion du collaborateur', 'POST', LOGIN, {
            body: login('lockout_email', 'lockout_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('DEP.10 Liste refusée au collaborateur (D1)', 'GET', '/api/v1/departments', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('DEP.11 Déconnexion du collaborateur'),
        request('DEP.12 Connexion de l\'Administrateur de compagnie', 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false), "pm.collectionVariables.set('admin_id', pm.response.json().data.id);"].join('\n'),
        }),
        request('DEP.13 Création refusée : code et nom invalides (D7)', 'POST', '/api/v1/departments', {
            body: { code: 'PM_01 invalide', name: '' },
            tests: [status(422), fieldError('code', 'lettres majuscules, des chiffres et des tirets'), fieldError('name')].join('\n'),
        }),
        request("DEP.14 Création d'un département (D2, D7)", 'POST', '/api/v1/departments', {
            pre: [
                "const code = 'PM-' + Date.now().toString(36).toUpperCase().slice(-8);",
                "pm.collectionVariables.set('dep_code', code);",
                "pm.collectionVariables.set('dep_code_input', code.toLowerCase());",
            ].join('\n'),
            body: { code: '{{dep_code_input}}', name: 'Postman · Département {{dep_code}}' },
            tests: [
                status(201),
                test('Code mis en majuscules, actif, sans responsable', [
                    '    const d = pm.response.json().data;',
                    "    pm.expect(d.code).to.eql(pm.collectionVariables.get('dep_code'));",
                    '    pm.expect(d.is_active).to.eql(true);',
                    '    pm.expect(d.manager).to.eql(null);',
                    '    pm.expect(d.members).to.eql([]);',
                    "    pm.collectionVariables.set('dep_id', d.id);",
                ].join('\n')),
                test('Auteur de la création renseigné', "    pm.expect(String(pm.response.json().data.created_by.id)).to.eql(String(pm.collectionVariables.get('admin_id')));"),
                message('désignez son responsable'),
            ].join('\n'),
        }),
        request('DEP.15 Code déjà utilisé (D7)', 'POST', '/api/v1/departments', {
            body: { code: '{{dep_code}}', name: 'Postman · Doublon {{dep_code}}' },
            tests: [status(422), fieldError('code', 'déjà ce code')].join('\n'),
        }),
        request('DEP.16 Code non modifiable (D7)', 'PATCH', '/api/v1/departments/{{dep_id}}', {
            body: { code: 'PM-AUTRE' },
            tests: [status(422), fieldError('code', 'ne peut pas être modifié')].join('\n'),
        }),
        request("DEP.17 Responsable refusé : rattaché à un autre département (D4)", 'PATCH', '/api/v1/departments/{{dep_id}}', {
            body: { manager_id: '{{dept_manager_id}}' },
            tests: [status(422), fieldError('manager_id', "pas rattaché à ce département")].join('\n'),
        }),
        request('DEP.18 Responsable refusé : rôle Collaborateur (D4)', 'PATCH', '/api/v1/departments/{{dep_test_id}}', {
            body: { manager_id: '{{collab_member_id}}' },
            tests: [status(422), fieldError('manager_id', 'Responsable de Département')].join('\n'),
        }),
        request('DEP.19 Retrait du responsable', 'PATCH', '/api/v1/departments/{{dep_test_id}}', {
            body: { manager_id: null },
            tests: [status(200), test('Aucun responsable', '    pm.expect(pm.response.json().data.manager).to.eql(null);')].join('\n'),
        }),
        request('DEP.20 Désignation du responsable (D4)', 'PATCH', '/api/v1/departments/{{dep_test_id}}', {
            body: { manager_id: '{{dept_manager_id}}' },
            tests: [
                status(200),
                test('Responsable désigné', "    pm.expect(String(pm.response.json().data.manager.id)).to.eql(String(pm.collectionVariables.get('dept_manager_id')));"),
            ].join('\n'),
        }),
        request('DEP.21 Désactivation refusée : comptes actifs rattachés (D6)', 'POST', '/api/v1/departments/{{dep_test_id}}/deactivate', {
            tests: [status(422), fieldError('department', 'encore rattaché')].join('\n'),
        }),
        request("DEP.22 Désactivation d'un département sans compte actif (D6)", 'POST', '/api/v1/departments/{{dep_id}}/deactivate', {
            tests: [status(200), test('Département désactivé', '    pm.expect(pm.response.json().data.is_active).to.eql(false);')].join('\n'),
        }),
        request('DEP.23 Réactivation', 'POST', '/api/v1/departments/{{dep_id}}/activate', {
            tests: [status(200), test('Département réactivé', '    pm.expect(pm.response.json().data.is_active).to.eql(true);')].join('\n'),
        }),
        request('DEP.24 Aucune suppression possible (D6)', 'DELETE', '/api/v1/departments/{{dep_id}}', {
            tests: [status(405), errorCode('METHOD_NOT_ALLOWED')].join('\n'),
        }),
        request('DEP.25 Journal : création du département', 'GET', '/api/v1/admin/audit-logs?event=admin.department.created', {
            tests: departmentAuditEntry('admin.department.created'),
        }),
        request('DEP.26 Journal : désactivation du département', 'GET', '/api/v1/admin/audit-logs?event=admin.department.deactivated', {
            tests: departmentAuditEntry('admin.department.deactivated'),
        }),
        logout('DEP.27 Déconnexion de l\'Administrateur de compagnie'),
    ],
);

/* --------------------------------------------------------------- clients (lot 2.1) */

/** Entrée du journal du client suivi pour un événement, produite par cette exécution. */
const clientAuditEntry = (event, extra = '') =>
    [
        status(200),
        'const entries = pm.response.json().data || [];',
        "const expected = pm.collectionVariables.get('client_code');",
        'const entry = entries.find(e => e.details && e.details.client && e.details.client.code === expected) || {};',
        test(`Entrée « ${event} » produite par cette exécution`, [
            `    pm.expect(entry.event && entry.event.key).to.eql(${JSON.stringify(event)});`,
            "    const start = pm.collectionVariables.get('run_started_at');",
            '    if (start) { pm.expect(new Date(entry.occurred_at).getTime()).to.be.at.least(new Date(start).getTime() - 120000); }',
        ].join('\n')),
        test('Client et auteur renseignés', [
            "    pm.expect(entry.details.client.code).to.eql(pm.collectionVariables.get('client_code'));",
            "    pm.expect(String(entry.actor && entry.actor.id)).to.eql(String(pm.collectionVariables.get('admin_id')));",
            extra,
        ].filter(Boolean).join('\n')),
    ].join('\n');

const clients = folder(
    'CLIENTS (lot 2.1)',
    'Référentiel clients : champs obligatoires (C1), code généré (C2), visibilité selon le rôle (C3), '
        + 'code non modifiable et conservé (C4). Les clients créés portent le préfixe « POSTMAN », '
        + 'effacé à chaque remise à zéro des comptes de test.',
    [
        // Rend le dossier exécutable seul (option -i), sans dépendre des dossiers précédents.
        request('CLI.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', {
            pre: "if (!pm.collectionVariables.get('run_started_at')) { pm.collectionVariables.set('run_started_at', new Date().toISOString()); }",
            tests: [
                status(204),
                test('Jeton XSRF récupéré', "    pm.expect(pm.collectionVariables.get('xsrf_token')).to.be.a('string').and.not.empty;"),
            ].join('\n'),
        }),
        request('CLI.00b Fermeture d\'une session précédente', 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('CLI.01 Connexion de l\'Administrateur de compagnie', 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false), "pm.collectionVariables.set('admin_id', pm.response.json().data.id);"].join('\n'),
        }),
        request('CLI.02 Département de suivi', 'GET', '/api/v1/departments', {
            tests: [
                status(200),
                test('Département de test retrouvé', [
                    "    const dep = pm.response.json().data.find(d => d.code === 'DEP-TEST');",
                    "    pm.expect(dep, 'DEP-TEST').to.be.an('object');",
                    "    pm.collectionVariables.set('dep_test_id', dep.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CLI.03 Création refusée : champs invalides (C1, C2)', 'POST', '/api/v1/clients', {
            body: { name: 'AB', code: 'CLI-9999', department_ids: [] },
            tests: [
                status(422),
                fieldError('name', 'au moins 3 caractères'),
                fieldError('code', 'généré automatiquement'),
                test('Département facultatif (02/12/2026) : aucune erreur sur department_ids', "    pm.expect(pm.response.json().errors).to.not.have.property('department_ids');"),
            ].join('\n'),
        }),
        request('CLI.04 Création refusée : département inconnu (C1)', 'POST', '/api/v1/clients', {
            body: { name: 'POSTMAN INCONNU', department_ids: [999999] },
            tests: [status(422), fieldError('department_ids.0', "n'existe pas")].join('\n'),
        }),
        request('CLI.05 Département de suivi distinct', 'POST', '/api/v1/departments', {
            pre: [
                "const code = 'PM-CLI-' + Date.now().toString(36).toUpperCase().slice(-7);",
                "pm.collectionVariables.set('client_other_dep_code', code);",
            ].join('\n'),
            body: { code: '{{client_other_dep_code}}', name: 'Postman · Clients {{client_other_dep_code}}' },
            tests: [
                status(201),
                test('Département créé et identifiant conservé', [
                    "    pm.collectionVariables.set('client_other_dep_id', pm.response.json().data.id);",
                    "    pm.expect(pm.response.json().data.is_active).to.eql(true);",
                ].join('\n')),
            ].join('\n'),
        }),
        request("CLI.06 Création d'un client (C1, C2)", 'POST', '/api/v1/clients', {
            pre: [
                "const suffix = Date.now().toString(36).toUpperCase().slice(-6);",
                "pm.collectionVariables.set('client_name', 'POSTMAN CLIENT ' + suffix);",
                "pm.collectionVariables.set('client_name_input', ('postman client ' + suffix).toLowerCase());",
            ].join('\n'),
            body: {
                name: '{{client_name_input}}',
                legal_form: 'SARL',
                sector: 'Commerce de gros',
                tax_regime: 'Réel normal',
                rccm: 'CI-ABJ-2026-B-00000',
                dfe: '0000000 X 0',
                address: 'Cocody Riviera 3, Abidjan',
                phone: '+225 27 22 00 11 01',
                email: 'CONTACT@POSTMAN.TEST',
                contact_name: 'Adjoa KOUASSI',
                department_ids: ['{{dep_test_id}}'],
            },
            tests: [
                status(201),
                test('Code CLI généré, dénomination en majuscules et champs conservés', [
                    '    const c = pm.response.json().data;',
                    "    pm.expect(c.code).to.match(/^CLI-\\d{4,}$/);",
                    "    pm.expect(c.name).to.eql(pm.collectionVariables.get('client_name'));",
                    "    pm.expect(c.email).to.eql('contact@postman.test');",
                    "    pm.expect(c.legal_form).to.eql('SARL');",
                    "    pm.expect(c.sector).to.eql('Commerce de gros');",
                    "    pm.expect(c.tax_regime).to.eql('Réel normal');",
                    "    pm.expect(c.is_active).to.eql(true);",
                    "    pm.expect(c.departments).to.have.lengthOf(1);",
                    "    pm.expect(c.departments[0].code).to.eql('DEP-TEST');",
                    "    pm.expect(c.documents_count).to.eql(null);",
                    "    pm.expect(c.last_activity_at).to.eql(null);",
                    "    pm.collectionVariables.set('client_id', c.id);",
                    "    pm.collectionVariables.set('client_code', c.code);",
                ].join('\n')),
                test('Auteur de la création renseigné', "    pm.expect(String(pm.response.json().data.created_by.id)).to.eql(String(pm.collectionVariables.get('admin_id')));"),
                message('Client créé'),
            ].join('\n'),
        }),
        request("CLI.07 Création d'un client d'un autre département (C3)", 'POST', '/api/v1/clients', {
            pre: [
                "const suffix = Date.now().toString(36).toUpperCase().slice(-6);",
                "pm.collectionVariables.set('other_client_name', 'POSTMAN AUTRE DEPARTEMENT ' + suffix);",
            ].join('\n'),
            body: {
                name: '{{other_client_name}}',
                sector: 'Industrie',
                department_ids: ['{{client_other_dep_id}}'],
            },
            tests: [
                status(201),
                test('Client rattaché au département distinct', [
                    '    const c = pm.response.json().data;',
                    "    pm.expect(c.departments).to.have.lengthOf(1);",
                    "    pm.expect(String(c.departments[0].id)).to.eql(String(pm.collectionVariables.get('client_other_dep_id')));",
                    "    pm.collectionVariables.set('other_client_id', c.id);",
                    "    pm.collectionVariables.set('other_client_code', c.code);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CLI.08 Code non modifiable (C4)', 'PATCH', '/api/v1/clients/{{client_id}}', {
            body: { code: 'CLI-9999' },
            tests: [status(422), fieldError('code', 'pas modifiable')].join('\n'),
        }),
        request('CLI.09 Modification des champs et des départements', 'PATCH', '/api/v1/clients/{{client_id}}', {
            body: {
                name: '{{client_name}} MODIFIÉ',
                sector: 'Industrie',
                department_ids: ['{{dep_test_id}}'],
            },
            tests: [
                status(200),
                test('Code inchangé, nouveaux champs appliqués', [
                    '    const c = pm.response.json().data;',
                    "    pm.expect(c.code).to.eql(pm.collectionVariables.get('client_code'));",
                    "    pm.expect(c.name).to.eql(pm.collectionVariables.get('client_name') + ' MODIFIÉ');",
                    "    pm.expect(c.sector).to.eql('Industrie');",
                    "    pm.expect(c.departments).to.have.lengthOf(1);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CLI.10 Détail d\'un client', 'GET', '/api/v1/clients/{{client_id}}', {
            tests: [
                status(200),
                test('Fiche complète et compteurs encore nuls', [
                    '    const c = pm.response.json().data;',
                    "    pm.expect(c).to.include.all.keys('id', 'code', 'name', 'legal_form', 'sector', 'tax_regime', 'rccm', 'dfe', 'address', 'phone', 'email', 'contact_name', 'is_active', 'departments', 'created_at', 'documents_count', 'last_activity_at');",
                    "    pm.expect(c.code).to.eql(pm.collectionVariables.get('client_code'));",
                    "    pm.expect(c.documents_count).to.eql(null);",
                    "    pm.expect(c.last_activity_at).to.eql(null);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CLI.11 Recherche par code', 'GET', '/api/v1/clients?search={{client_code}}', {
            tests: [
                status(200),
                test('Un seul client correspond au code', [
                    '    const list = pm.response.json().data;',
                    '    pm.expect(list).to.have.lengthOf(1);',
                    "    pm.expect(list[0].code).to.eql(pm.collectionVariables.get('client_code'));",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CLI.12 Filtre par département', 'GET', '/api/v1/clients?department={{dep_test_id}}', {
            tests: [
                status(200),
                test('Le client du département est présent, celui de l\'autre département est absent', [
                    '    const list = pm.response.json().data;',
                    "    pm.expect(list.map(c => c.code)).to.include(pm.collectionVariables.get('client_code'));",
                    "    pm.expect(list.map(c => c.code)).to.not.include(pm.collectionVariables.get('other_client_code'));",
                ].join('\n')),
                test('Départements proposés dans le filtre', [
                    '    const deps = pm.response.json().departments;',
                    "    pm.expect(deps).to.be.an('array').that.is.not.empty;",
                    "    pm.expect(deps.map(d => d.code)).to.include('DEP-TEST');",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CLI.13 Aucune suppression possible (C4)', 'DELETE', '/api/v1/clients/{{client_id}}', {
            tests: [status(405), errorCode('METHOD_NOT_ALLOWED')].join('\n'),
        }),
        request('CLI.14 Journal : création du client', 'GET', '/api/v1/admin/audit-logs?event=admin.client.created', {
            tests: clientAuditEntry('admin.client.created', "    pm.expect(entry.details.departments).to.include('DEP-TEST');"),
        }),
        request('CLI.15 Journal : modification du client', 'GET', '/api/v1/admin/audit-logs?event=admin.client.updated', {
            tests: clientAuditEntry('admin.client.updated', "    pm.expect(entry.details.changes).to.have.property('sector');"),
        }),
        logout('CLI.16 Déconnexion de l\'Administrateur de compagnie'),
        request('CLI.17 Connexion du Directeur', 'POST', LOGIN, {
            body: login('director_email', 'director_password'),
            tests: [status(200), profile('directeur', false)].join('\n'),
        }),
        request('CLI.18 Le Directeur voit tout le cabinet (C3)', 'GET', '/api/v1/clients', {
            tests: [
                status(200),
                test('Les deux clients sont visibles', [
                    "    const codes = pm.response.json().data.map(c => c.code);",
                    "    pm.expect(codes).to.include(pm.collectionVariables.get('client_code'));",
                    "    pm.expect(codes).to.include(pm.collectionVariables.get('other_client_code'));",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CLI.19 Création refusée au Directeur (C3)', 'POST', '/api/v1/clients', {
            body: { name: 'POSTMAN REFUS DIRECTEUR', department_ids: ['{{dep_test_id}}'] },
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('CLI.20 Modification refusée au Directeur (C3)', 'PATCH', '/api/v1/clients/{{client_id}}', {
            body: { name: 'POSTMAN REFUS DIRECTEUR' },
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('CLI.21 Déconnexion du Directeur'),
        request('CLI.22 Connexion du collaborateur', 'POST', LOGIN, {
            body: login('lockout_email', 'lockout_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('CLI.23 Le collaborateur ne voit que son département (C3)', 'GET', '/api/v1/clients', {
            tests: [
                status(200),
                test('Client de son département présent, client extérieur absent', [
                    "    const codes = pm.response.json().data.map(c => c.code);",
                    "    pm.expect(codes).to.include(pm.collectionVariables.get('client_code'));",
                    "    pm.expect(codes).to.not.include(pm.collectionVariables.get('other_client_code'));",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CLI.24 Fiche autorisée dans son département', 'GET', '/api/v1/clients/{{client_id}}', {
            tests: [status(200), test('Code attendu', "    pm.expect(pm.response.json().data.code).to.eql(pm.collectionVariables.get('client_code'));")].join('\n'),
        }),
        request('CLI.25 Fiche refusée hors de son département (C3)', 'GET', '/api/v1/clients/{{other_client_id}}', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('CLI.26 Création refusée au collaborateur (C3)', 'POST', '/api/v1/clients', {
            body: { name: 'POSTMAN REFUS COLLABORATEUR', department_ids: ['{{dep_test_id}}'] },
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('CLI.27 Déconnexion du collaborateur'),
    ],
);

/* ------------------------------------------------------------ arborescence */

const folders = folder(
    'ARBORESCENCE (lot 2.2)',
    'Arborescence de référence (Q-06), dossier client généré depuis le modèle (RG-03 à RG-05), '
        + 'espaces restreints et règle des 4 niveaux (Q-05). Les dossiers créés portent le préfixe '
        + '« POSTMAN » ou sont rattachés à un client « POSTMAN », effacés à chaque remise à zéro.',
    [
        request('ARB.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', {
            pre: "if (!pm.collectionVariables.get('run_started_at')) { pm.collectionVariables.set('run_started_at', new Date().toISOString()); }",
            tests: [status(204), test('Jeton XSRF récupéré', "    pm.expect(pm.collectionVariables.get('xsrf_token')).to.be.a('string').and.not.empty;")].join('\n'),
        }),
        request('ARB.00b Fermeture d\'une session précédente', 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('ARB.01 Connexion de l\'Administrateur de compagnie', 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false), "pm.collectionVariables.set('admin_id', pm.response.json().data.id);"].join('\n'),
        }),
        request('ARB.02 Département de test', 'GET', '/api/v1/departments', {
            tests: [
                status(200),
                test('Département DEP-TEST retrouvé', [
                    "    const dep = pm.response.json().data.find(d => d.code === 'DEP-TEST');",
                    "    pm.expect(dep, 'DEP-TEST').to.be.an('object');",
                    "    pm.collectionVariables.set('dep_test_id', dep.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request("ARB.03 Client de test pour l'arborescence", 'POST', '/api/v1/clients', {
            pre: [
                "const suffix = Date.now().toString(36).toUpperCase().slice(-6);",
                "pm.collectionVariables.set('arb_client_name', 'POSTMAN ARBORESCENCE ' + suffix);",
            ].join('\n'),
            body: {
                name: '{{arb_client_name}}',
                sector: 'Conseil',
                department_ids: ['{{dep_test_id}}'],
            },
            tests: [
                status(201),
                test('Client créé et identifiants conservés', [
                    '    const c = pm.response.json().data;',
                    "    pm.expect(c.code).to.match(/^CLI-\\d{4,}$/);",
                    "    pm.collectionVariables.set('arb_client_id', c.id);",
                    "    pm.collectionVariables.set('arb_client_code', c.code);",
                ].join('\n')),
                message('Client créé'),
            ].join('\n'),
        }),
        request('ARB.04 Racines de l\'arborescence', 'GET', '/api/v1/folders', {
            tests: [
                status(200),
                test('Les 8 espaces existent, les espaces restreints sont masqués à l\'Administrateur de compagnie', [
                    '    const roots = pm.response.json().data;',
                    '    const paths = roots.map(f => f.path);',
                    '    pm.expect(paths).to.include.members([',
                    "        '01_CLIENTS', '02_FORMATION_ACADEMY', '04_DIGITAL_SUITE-FLOW',",
                    "        '05_COMMERCIAL_COMMUNICATION', '06_RESSOURCES_VEILLE',",
                    '    ]);',
                    "    pm.expect(paths).to.not.include('00_DIRECTION');",
                    "    pm.expect(paths).to.not.include('03_RH_CABINET');",
                    "    pm.expect(paths).to.not.include('99_ARCHIVES');",
                    "    const clients = roots.find(f => f.path === '01_CLIENTS');",
                    "    pm.expect(clients, '01_CLIENTS').to.be.an('object');",
                    "    pm.expect(clients.level).to.eql(0);",
                    "    pm.collectionVariables.set('clients_root_id', clients.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('ARB.05 Dossier du client généré depuis le modèle', 'GET', '/api/v1/folders?parent_id={{clients_root_id}}', {
            tests: [
                status(200),
                test('Dossier CLI généré et rattaché au client', [
                    "    const folder = pm.response.json().data.find(f => String(f.client_id) === String(pm.collectionVariables.get('arb_client_id')));",
                    "    pm.expect(folder, 'dossier client').to.be.an('object');",
                    "    pm.expect(folder.kind).to.eql('client');",
                    '    pm.expect(folder.level).to.eql(1);',
                    "    pm.expect(folder.path).to.match(/^01_CLIENTS\\/CLI-\\d{4,}_/);",
                    "    pm.collectionVariables.set('arb_client_folder_id', folder.id);",
                    "    pm.collectionVariables.set('arb_client_folder_path', folder.path);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('ARB.06 Contenu du dossier client', 'GET', '/api/v1/folders/{{arb_client_folder_id}}', {
            tests: [
                status(200),
                test('A_PERMANENT et B_EXERCICES présents', [
                    '    const d = pm.response.json().data;',
                    '    const names = d.children.map(c => c.name);',
                    "    pm.expect(names).to.include('A_PERMANENT');",
                    "    pm.expect(names).to.include('B_EXERCICES');",
                    "    const perm = d.children.find(c => c.name === 'A_PERMANENT');",
                    "    pm.collectionVariables.set('arb_permanent_id', perm.id);",
                ].join('\n')),
                test('Fil d\'Ariane depuis 01_CLIENTS', [
                    "    const crumb = pm.response.json().breadcrumb.map(b => b.name);",
                    "    pm.expect(crumb[0]).to.eql('01_CLIENTS');",
                    "    pm.expect(crumb[crumb.length - 1]).to.eql(pm.collectionVariables.get('arb_client_folder_path').split('/').pop());",
                ].join('\n')),
            ].join('\n'),
        }),
        request('ARB.07 Rubriques permanentes A1 à A4', 'GET', '/api/v1/folders/{{arb_permanent_id}}', {
            tests: [
                status(200),
                test('Les 4 rubriques permanentes sont ordonnées', [
                    '    const names = pm.response.json().data.children.map(c => c.name);',
                    "    pm.expect(names).to.eql(['A1_Juridique', 'A2_Contrat', 'A3_Identifiants', 'A4_Banques_Contacts']);",
                    "    pm.collectionVariables.set('arb_category_id', pm.response.json().data.children[0].id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('ARB.08 Création d\'un dossier de niveau 3', 'POST', '/api/v1/folders', {
            pre: "pm.collectionVariables.set('arb_folder_name', 'POSTMAN-Dossier-' + Date.now().toString(36).toUpperCase().slice(-6));",
            body: { parent_id: '{{arb_permanent_id}}', name: '{{arb_folder_name}}' },
            tests: [
                status(201),
                test('Dossier créé au niveau 3', [
                    '    const d = pm.response.json().data;',
                    "    pm.expect(String(d.parent_id)).to.eql(String(pm.collectionVariables.get('arb_permanent_id')));",
                    '    pm.expect(d.level).to.eql(3);',
                    "    pm.expect(d.kind).to.eql('free');",
                    "    pm.collectionVariables.set('arb_folder_id', d.id);",
                ].join('\n')),
                message('Dossier créé'),
            ].join('\n'),
        }),
        request('ARB.09 Création d\'un dossier de niveau 4', 'POST', '/api/v1/folders', {
            pre: "pm.collectionVariables.set('arb_folder4_name', 'Sous-dossier-' + Date.now().toString(36).toUpperCase().slice(-6));",
            body: { parent_id: '{{arb_folder_id}}', name: '{{arb_folder4_name}}' },
            tests: [
                status(201),
                test('Dossier créé au niveau 4, limite atteinte', [
                    '    const d = pm.response.json().data;',
                    "    pm.expect(String(d.parent_id)).to.eql(String(pm.collectionVariables.get('arb_folder_id')));",
                    '    pm.expect(d.level).to.eql(4);',
                    "    pm.collectionVariables.set('arb_folder4_id', d.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('ARB.10 Refus au-delà de 4 niveaux (Q-05)', 'POST', '/api/v1/folders', {
            body: { parent_id: '{{arb_folder4_id}}', name: 'Trop-profond' },
            tests: [status(422), fieldError('parent_id', 'profondeur maximale')].join('\n'),
        }),
        request('ARB.11 Refus d\'un dossier de niveau 2 (CDC 4.3)', 'POST', '/api/v1/folders', {
            body: { parent_id: '{{arb_client_folder_id}}', name: 'Niveau-Deux' },
            tests: [status(422), fieldError('parent_id', 'niveau 1 ou 2')].join('\n'),
        }),
        request('ARB.12 Refus d\'un doublon au même emplacement', 'POST', '/api/v1/folders', {
            body: { parent_id: '{{arb_permanent_id}}', name: '{{arb_folder_name}}' },
            tests: [status(422), fieldError('name', 'porte déjà ce nom')].join('\n'),
        }),
        request('ARB.13 Connexion du Directeur', 'POST', LOGIN, {
            body: login('director_email', 'director_password'),
            tests: [status(200), profile('directeur', false)].join('\n'),
        }),
        request('ARB.14 Racines vues par le Directeur', 'GET', '/api/v1/folders', {
            tests: [
                status(200),
                test('Direction et RH visibles, archives fermées par défaut (Q-11)', [
                    '    const roots = pm.response.json().data;',
                    "    const paths = roots.map(f => f.path);",
                    "    pm.expect(paths).to.include('00_DIRECTION');",
                    "    pm.expect(paths).to.include('03_RH_CABINET');",
                    "    pm.expect(paths).to.not.include('99_ARCHIVES');",
                    "    pm.collectionVariables.set('direction_id', roots.find(f => f.path === '00_DIRECTION').id);",
                    "    pm.collectionVariables.set('rh_id', roots.find(f => f.path === '03_RH_CABINET').id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('ARB.15 Directeur : Direction autorisée', 'GET', '/api/v1/folders/{{direction_id}}', {
            tests: [status(200), test('Sous-dossiers de Direction visibles', "    pm.expect(pm.response.json().data.children.map(c => c.name)).to.include('01_Gouvernance');")].join('\n'),
        }),
        request('ARB.16 Directeur : RH autorisées', 'GET', '/api/v1/folders/{{rh_id}}', {
            tests: [status(200), test('Espace RH visible', "    pm.expect(pm.response.json().data.path).to.eql('03_RH_CABINET');")].join('\n'),
        }),
        request('ARB.17 Connexion du Responsable GED', 'POST', LOGIN, {
            body: login('ged_email', 'ged_password'),
            tests: [status(200), profile('resp_ged', false)].join('\n'),
        }),
        request('ARB.18 Responsable GED : Direction autorisée', 'GET', '/api/v1/folders/{{direction_id}}', {
            tests: [status(200)].join('\n'),
        }),
        request('ARB.19 Responsable GED : RH refusées', 'GET', '/api/v1/folders/{{rh_id}}', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('ARB.20 Connexion de l\'Administrateur de compagnie', 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false)].join('\n'),
        }),
        request('ARB.21 Administrateur de compagnie : Direction refusée par défaut', 'GET', '/api/v1/folders/{{direction_id}}', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('ARB.22 Administrateur de compagnie : RH refusées par défaut', 'GET', '/api/v1/folders/{{rh_id}}', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('ARB.23 Connexion du Collaborateur', 'POST', LOGIN, {
            body: login('lockout_email', 'lockout_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('ARB.24 Collaborateur : Direction refusée', 'GET', '/api/v1/folders/{{direction_id}}', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('ARB.25 Collaborateur : création de dossier refusée', 'POST', '/api/v1/folders', {
            body: { parent_id: '{{arb_category_id}}', name: 'Refus-Collaborateur' },
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('ARB.26 Déconnexion du Collaborateur'),
    ],
);

/* --------------------------------------------------------- exercices (lot 2.3) */

const exercises = folder(
    'EXERCICES (lot 2.3)',
    'Exercices annuels (RG-06, Q-10, MAN-05, décisions E1 à E4) : ouverture automatique avec le client, '
        + 'création manuelle des années passées, clôture à partir du 1er janvier N+1 avec dossier en lecture seule, '
        + 'réouverture motivée et droits par rôle. Le client créé porte le préfixe « POSTMAN », effacé à chaque remise à zéro.',
    [
        request('EX.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', {
            pre: [
                "if (!pm.collectionVariables.get('run_started_at')) { pm.collectionVariables.set('run_started_at', new Date().toISOString()); }",
                'const year = new Date().getFullYear();',
                "pm.collectionVariables.set('ex_year', String(year));",
                "pm.collectionVariables.set('ex_previous_year', String(year - 1));",
                "pm.collectionVariables.set('ex_older_year', String(year - 2));",
                "pm.collectionVariables.set('ex_future_year', String(year + 1));",
            ].join('\n'),
            tests: [status(204), test('Jeton XSRF récupéré', "    pm.expect(pm.collectionVariables.get('xsrf_token')).to.be.a('string').and.not.empty;")].join('\n'),
        }),
        request('EX.00b Fermeture d\'une session précédente', 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('EX.01 Connexion du Responsable GED', 'POST', LOGIN, {
            body: login('ged_email', 'ged_password'),
            tests: [status(200), profile('resp_ged', false)].join('\n'),
        }),
        request('EX.02 Département de test', 'GET', '/api/v1/departments', {
            tests: [
                status(200),
                test('Département DEP-TEST retrouvé', [
                    "    const dep = pm.response.json().data.find(d => d.code === 'DEP-TEST');",
                    "    pm.expect(dep, 'DEP-TEST').to.be.an('object');",
                    "    pm.collectionVariables.set('dep_test_id', dep.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('EX.03 Client de test (ouvre l\'exercice de l\'année)', 'POST', '/api/v1/clients', {
            pre: [
                "const suffix = Date.now().toString(36).toUpperCase().slice(-6);",
                "pm.collectionVariables.set('ex_client_name', 'POSTMAN EXERCICES ' + suffix);",
            ].join('\n'),
            body: { name: '{{ex_client_name}}', department_ids: ['{{dep_test_id}}'] },
            tests: [
                status(201),
                test('Client créé', "    pm.collectionVariables.set('ex_client_id', pm.response.json().data.id);"),
            ].join('\n'),
        }),
        request('EX.04 Exercice de l\'année ouvert automatiquement (Q-10)', 'GET', '/api/v1/clients/{{ex_client_id}}/exercises', {
            tests: [
                status(200),
                test('Un seul exercice : l\'année en cours, actif, avec son dossier', [
                    '    const list = pm.response.json().data;',
                    '    pm.expect(list).to.have.lengthOf(1);',
                    '    const ex = list[0];',
                    "    pm.expect(String(ex.annee)).to.eql(pm.collectionVariables.get('ex_year'));",
                    "    pm.expect(ex.statut).to.eql('actif');",
                    "    pm.expect(ex.folder.path).to.match(new RegExp('/B_EXERCICES/' + pm.collectionVariables.get('ex_year') + '$'));",
                    '    pm.expect(ex.documents_count).to.eql(null);',
                    "    pm.expect(ex.can.close, 'année en cours non clôturable').to.eql(false);",
                    "    pm.collectionVariables.set('ex_current_id', ex.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('EX.05 Création manuelle d\'une année passée', 'POST', '/api/v1/clients/{{ex_client_id}}/exercises', {
            body: { annee: '{{ex_previous_year}}' },
            tests: [
                status(201),
                test('Exercice actif, dossier modifiable', [
                    '    const ex = pm.response.json().data;',
                    "    pm.expect(String(ex.annee)).to.eql(pm.collectionVariables.get('ex_previous_year'));",
                    "    pm.expect(ex.statut).to.eql('actif');",
                    '    pm.expect(ex.folder.is_read_only).to.eql(false);',
                    "    pm.collectionVariables.set('ex_previous_id', ex.id);",
                    "    pm.collectionVariables.set('ex_previous_folder_id', ex.folder.id);",
                ].join('\n')),
                message('7 rubriques'),
            ].join('\n'),
        }),
        request('EX.06 Rubriques de l\'exercice créées', 'GET', '/api/v1/folders/{{ex_previous_folder_id}}', {
            tests: [
                status(200),
                test('Les 7 rubriques métier existent', [
                    '    const names = pm.response.json().data.children.map(c => c.name);',
                    "    pm.expect(names).to.include.members(['1_Pieces', '2_Comptabilite', '3_Fiscal', '4_Social_Paie', '5_CGA', '6_Missions', '7_Courriers_Honoraires']);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('EX.07 Refus d\'un doublon client et année', 'POST', '/api/v1/clients/{{ex_client_id}}/exercises', {
            body: { annee: '{{ex_previous_year}}' },
            tests: [status(422), fieldError('annee', 'existe déjà')].join('\n'),
        }),
        request('EX.08 Refus d\'une année future', 'POST', '/api/v1/clients/{{ex_client_id}}/exercises', {
            body: { annee: '{{ex_future_year}}' },
            tests: [status(422), fieldError('annee', 'automatiquement le 1er janvier')].join('\n'),
        }),
        request('EX.09 Liste et filtres', 'GET', '/api/v1/exercises?search={{ex_client_name}}', {
            tests: [
                status(200),
                test('Deux exercices, triés par année décroissante, actions permises indiquées', [
                    '    const body = pm.response.json();',
                    '    pm.expect(body.data).to.have.lengthOf(2);',
                    "    pm.expect(String(body.data[0].annee)).to.eql(pm.collectionVariables.get('ex_year'));",
                    '    pm.expect(body.data[0].can.close).to.eql(false);',
                    '    pm.expect(body.data[1].can.close).to.eql(true);',
                    "    pm.expect(body.creatable_clients.map(c => String(c.id))).to.include(String(pm.collectionVariables.get('ex_client_id')));",
                ].join('\n')),
            ].join('\n'),
        }),
        request('EX.10 Refus de clôturer l\'année en cours', 'POST', '/api/v1/exercises/{{ex_current_id}}/cloture', {
            tests: [status(422), fieldError('exercise', 'à partir du 1er janvier')].join('\n'),
        }),
        request('EX.11 Clôture de l\'année passée (MAN-05)', 'POST', '/api/v1/exercises/{{ex_previous_id}}/cloture', {
            tests: [
                status(200),
                test('Exercice clôturé, dossier en lecture seule', [
                    '    const ex = pm.response.json().data;',
                    "    pm.expect(ex.statut).to.eql('cloture');",
                    '    pm.expect(ex.date_cloture).to.be.a(\'string\');',
                    '    pm.expect(ex.folder.is_read_only).to.eql(true);',
                    '    pm.expect(ex.can.reopen).to.eql(true);',
                ].join('\n')),
                message('lecture seule'),
            ].join('\n'),
        }),
        request('EX.12 Création de dossier refusée dans l\'exercice clôturé', 'POST', '/api/v1/folders', {
            body: { parent_id: '{{ex_previous_folder_id}}', name: 'POSTMAN Inventaire' },
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('EX.13 Refus d\'une seconde clôture', 'POST', '/api/v1/exercises/{{ex_previous_id}}/cloture', {
            tests: [status(422), fieldError('exercise', 'Seul un exercice actif')].join('\n'),
        }),
        request('EX.14 Réouverture sans motif refusée', 'POST', '/api/v1/exercises/{{ex_previous_id}}/reouverture', {
            body: { reason: '' },
            tests: [status(422), fieldError('reason', 'motif')].join('\n'),
        }),
        request('EX.15 Réouverture motivée', 'POST', '/api/v1/exercises/{{ex_previous_id}}/reouverture', {
            body: { reason: 'Écriture de régularisation demandée par le CGA (Postman)' },
            tests: [
                status(200),
                test('Exercice actif, dossier modifiable, motif conservé', [
                    '    const ex = pm.response.json().data;',
                    "    pm.expect(ex.statut).to.eql('actif');",
                    '    pm.expect(ex.folder.is_read_only).to.eql(false);',
                    "    pm.expect(ex.reopen_reason).to.include('régularisation');",
                    '    pm.expect(ex.reopened_at).to.be.a(\'string\');',
                ].join('\n')),
            ].join('\n'),
        }),
        request('EX.16 Journal : réouverture tracée avec son motif', 'GET', '/api/v1/admin/audit-logs?event=admin.exercise.reopened', {
            tests: [
                status(200),
                test('Entrée de réouverture pour ce client', [
                    "    const entry = pm.response.json().data.find(e => e.details && e.details.reason && e.details.reason.includes('(Postman)'));",
                    "    pm.expect(entry, 'entrée du journal').to.be.an('object');",
                    "    pm.expect(entry.result).to.eql('success');",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('EX.17 Déconnexion du Responsable GED'),
        // Le compte « standard » change de mot de passe au dossier 08 : on utilise un autre collaborateur de DEP-TEST.
        request('EX.18 Connexion du Collaborateur (DEP-TEST)', 'POST', LOGIN, {
            body: login('lockout_email', 'lockout_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('EX.19 Collaborateur : consultation sans action', 'GET', '/api/v1/exercises?search={{ex_client_name}}', {
            tests: [
                status(200),
                test('Exercices visibles, aucune action ni création', [
                    '    const body = pm.response.json();',
                    '    pm.expect(body.data).to.have.lengthOf(2);',
                    '    body.data.forEach(e => { pm.expect(e.can.close).to.eql(false); pm.expect(e.can.reopen).to.eql(false); });',
                    '    pm.expect(body.creatable_clients).to.eql([]);',
                ].join('\n')),
            ].join('\n'),
        }),
        request('EX.20 Collaborateur : clôture refusée', 'POST', '/api/v1/exercises/{{ex_previous_id}}/cloture', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('EX.21 Collaborateur : création refusée', 'POST', '/api/v1/clients/{{ex_client_id}}/exercises', {
            body: { annee: '{{ex_older_year}}' },
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('EX.22 Déconnexion du Collaborateur'),
        request('EX.23 Connexion du Responsable de Département (DEP-TEST)', 'POST', LOGIN, {
            body: login('dept_manager_email', 'dept_manager_password'),
            tests: [status(200), profile('resp_dept', false)].join('\n'),
        }),
        request('EX.24 Responsable de Département : création pour un client de son département', 'POST', '/api/v1/clients/{{ex_client_id}}/exercises', {
            body: { annee: '{{ex_older_year}}' },
            tests: [status(201), test('Année créée', "    pm.expect(String(pm.response.json().data.annee)).to.eql(pm.collectionVariables.get('ex_older_year'));")].join('\n'),
        }),
        request('EX.25 Responsable de Département : clôture refusée', 'POST', '/api/v1/exercises/{{ex_previous_id}}/cloture', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('EX.26 Déconnexion du Responsable de Département'),
        request('EX.27 Connexion du Directeur', 'POST', LOGIN, {
            body: login('director_email', 'director_password'),
            tests: [status(200), profile('directeur', false)].join('\n'),
        }),
        request('EX.28 Directeur : clôture autorisée', 'POST', '/api/v1/exercises/{{ex_previous_id}}/cloture', {
            tests: [status(200), test('Exercice clôturé', "    pm.expect(pm.response.json().data.statut).to.eql('cloture');")].join('\n'),
        }),
        logout('EX.29 Déconnexion du Directeur'),
        request('EX.30 Sans session : accès refusé', 'GET', '/api/v1/exercises', {
            tests: [status(401)].join('\n'),
        }),
    ],
);

/* ------------------------------------------------- multi-compagnies (étape A) */

const companies = folder(
    'MULTI-COMPAGNIES (étape A)',
    'Plusieurs compagnies isolées (décisions M1 à M3) : gestion des compagnies par le Super Administrateur '
        + 'de la plateforme, sans accès au contenu ; création d\'un administrateur de compagnie ; isolation des '
        + 'départements et des comptes entre DC-KNOWING et la compagnie de test PMTEST. Les compagnies créées '
        + 'par la collection portent un code « PM… » et sont laissées désactivées.',
    [
        request('MC.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', {
            pre: [
                "if (!pm.collectionVariables.get('run_started_at')) { pm.collectionVariables.set('run_started_at', new Date().toISOString()); }",
                "pm.collectionVariables.set('mc_code', 'PM' + Date.now().toString(36).toUpperCase().slice(-6));",
            ].join('\n'),
            tests: [status(204), test('Jeton XSRF récupéré', "    pm.expect(pm.collectionVariables.get('xsrf_token')).to.be.a('string').and.not.empty;")].join('\n'),
        }),
        request('MC.00b Fermeture d\'une session précédente', 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('MC.01 Connexion du Super Administrateur (plateforme)', 'POST', LOGIN, {
            body: login('platform_email', 'platform_password'),
            tests: [status(200), profile('super_admin', false), test('Compte de la plateforme, sans compagnie', "    pm.expect(pm.response.json().data.company).to.eql(null);")].join('\n'),
        }),
        request('MC.02 Liste des compagnies', 'GET', '/api/v1/companies', {
            tests: [
                status(200),
                test('DC-KNOWING et la compagnie de test sont listées', [
                    '    const codes = pm.response.json().data.map(c => c.code);',
                    "    pm.expect(codes).to.include.members(['DCK', 'PMTEST']);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('MC.03 Création d\'une compagnie', 'POST', '/api/v1/companies', {
            body: { code: '{{mc_code}}', name: 'POSTMAN COMPAGNIE {{mc_code}}', type: 'cabinet', email: 'contact@postman.test' },
            tests: [
                status(201),
                test('Compagnie active, code en majuscules', [
                    '    const c = pm.response.json().data;',
                    "    pm.expect(c.code).to.eql(pm.collectionVariables.get('mc_code'));",
                    '    pm.expect(c.is_active).to.eql(true);',
                    '    pm.expect(c.users_count).to.eql(0);',
                    "    pm.expect(c.type).to.eql('cabinet');",
                    "    pm.expect(c.type_label).to.eql('Cabinet');",
                    "    pm.collectionVariables.set('mc_company_id', c.id);",
                ].join('\n')),
                message('arborescence'),
            ].join('\n'),
        }),
        request('MC.04 Refus d\'un code déjà utilisé', 'POST', '/api/v1/companies', {
            body: { code: 'DCK', name: 'POSTMAN DOUBLON', type: 'cabinet' },
            tests: [status(422), fieldError('code', 'déjà ce code')].join('\n'),
        }),
        request('MC.04b Refus d\'une compagnie sans type', 'POST', '/api/v1/companies', {
            body: { code: 'PMNOTYPE', name: 'POSTMAN SANS TYPE' },
            tests: [status(422), test('Erreur sur le type d\'organisation', '    pm.expect(pm.response.json().errors).to.have.property("type");')].join('\n'),
        }),
        request('MC.05 Le code d\'une compagnie est définitif', 'PATCH', '/api/v1/companies/{{mc_company_id}}', {
            body: { code: 'AUTRE' },
            tests: [status(422), fieldError('code', 'ne peut pas être modifié')].join('\n'),
        }),
        request('MC.06 Création de l\'administrateur de la compagnie', 'POST', '/api/v1/companies/{{mc_company_id}}/administrators', {
            pre: "pm.collectionVariables.set('mc_admin_email', 'postman.mc.' + Date.now() + '@postman.test');",
            body: { name: 'Postman · Administrateur créé', email: '{{mc_admin_email}}' },
            tests: [
                status(201),
                test('Administrateur de compagnie, mot de passe temporaire affiché une fois', [
                    '    const body = pm.response.json();',
                    "    pm.expect(body.data.role.key).to.eql('admin_compagnie');",
                    "    pm.expect(body.data.company.code).to.eql(pm.collectionVariables.get('mc_code'));",
                    "    pm.expect(body.temporary_password).to.be.a('string').and.have.length.of.at.least(10);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('MC.07 Le Super Administrateur ne voit aucun client', 'GET', '/api/v1/clients', {
            tests: [status(200), test('Aucun contenu de compagnie', '    pm.expect(pm.response.json().data).to.have.lengthOf(0);')].join('\n'),
        }),
        request('MC.08 Le Super Administrateur ne crée pas de client', 'POST', '/api/v1/clients', {
            body: { name: 'POSTMAN REFUS', department_ids: [1] },
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        request('MC.09 Désactivation de la compagnie créée', 'POST', '/api/v1/companies/{{mc_company_id}}/deactivate', {
            tests: [status(200), test('Compagnie désactivée', '    pm.expect(pm.response.json().data.is_active).to.eql(false);')].join('\n'),
        }),
        logout('MC.10 Déconnexion du Super Administrateur'),
        request('MC.11 Connexion de l\'administrateur de la compagnie de test', 'POST', LOGIN, {
            body: login('other_admin_email', 'other_admin_password'),
            tests: [
                status(200),
                profile('admin_compagnie', false),
                test('Compagnie de test', "    pm.expect(pm.response.json().data.company.code).to.eql('PMTEST');"),
            ].join('\n'),
        }),
        request('MC.12 Même code de département que DC-KNOWING, dans une autre compagnie', 'POST', '/api/v1/departments', {
            body: { code: 'DEP-TEST', name: 'Département de test PMTEST' },
            tests: [
                status(201),
                test('Département créé dans la compagnie de test', "    pm.collectionVariables.set('mc_department_id', pm.response.json().data.id);"),
            ].join('\n'),
        }),
        request('MC.13 Seuls les départements de sa compagnie', 'GET', '/api/v1/departments', {
            tests: [
                status(200),
                test('Un seul DEP-TEST : celui de la compagnie de test', [
                    '    const list = pm.response.json().data;',
                    "    const deps = list.filter(d => d.code === 'DEP-TEST');",
                    '    pm.expect(deps).to.have.lengthOf(1);',
                    "    pm.expect(String(deps[0].id)).to.eql(String(pm.collectionVariables.get('mc_department_id')));",
                ].join('\n')),
            ].join('\n'),
        }),
        request('MC.14 Seuls les comptes de sa compagnie', 'GET', '/api/v1/admin/users?search=postman', {
            tests: [
                status(200),
                test('Aucun compte de DC-KNOWING ni de la plateforme', [
                    '    const emails = pm.response.json().data.map(u => u.email);',
                    "    pm.expect(emails).to.include(pm.environment.get('other_admin_email'));",
                    "    pm.expect(emails).to.not.include(pm.environment.get('admin_email'));",
                    "    pm.expect(emails).to.not.include(pm.environment.get('platform_email'));",
                ].join('\n')),
            ].join('\n'),
        }),
        request('MC.15 Gestion des compagnies refusée', 'GET', '/api/v1/companies', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('MC.16 Déconnexion de l\'administrateur de la compagnie de test'),
        request('MC.17 Connexion de l\'Administrateur de compagnie (DC-KNOWING)', 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false)].join('\n'),
        }),
        request('MC.18 Département d\'une autre compagnie : introuvable', 'GET', '/api/v1/departments/{{mc_department_id}}', {
            tests: [status(404), errorCode('NOT_FOUND')].join('\n'),
        }),
        request('MC.19 Liste des compagnies refusée', 'GET', '/api/v1/companies', {
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('MC.20 Déconnexion de l\'Administrateur de compagnie'),
    ],
);

/* --------------------------------------------- compte principal (étape B) */

const skipWithoutPrimary = "if (!pm.collectionVariables.get('primary_id')) { console.log('Aucun compte principal sur cette base : requête ignorée.'); pm.execution.skipRequest(); }";

const primary = folder(
    'COMPTE PRINCIPAL (étape B)',
    'Protection du Super Administrateur principal (décision M4) : un autre Super Administrateur ne peut ni le désactiver, '
        + 'ni le modifier, ni réinitialiser son mot de passe, ni transmettre son statut. Aucune modification n\'est faite.',
    [
        request('CP.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', {
            tests: [status(204)].join('\n'),
        }),
        request('CP.00b Fermeture d\'une session précédente', 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('CP.01 Connexion d\'un Super Administrateur non principal', 'POST', LOGIN, {
            body: login('platform_email', 'platform_password'),
            tests: [status(200), profile('super_admin', false), test('Ce compte n\'est pas le compte principal', '    pm.expect(pm.response.json().data.is_primary).to.eql(false);')].join('\n'),
        }),
        request('CP.02 Compte principal repéré', 'GET', '/api/v1/admin/users?role=super_admin', {
            tests: [
                status(200),
                test('Un seul compte principal au plus', [
                    '    const primaries = pm.response.json().data.filter(u => u.is_primary);',
                    '    pm.expect(primaries.length).to.be.at.most(1);',
                    "    pm.collectionVariables.set('primary_id', primaries.length ? primaries[0].id : '');",
                ].join('\n')),
            ].join('\n'),
        }),
        request('CP.03 Désactivation du compte principal refusée', 'POST', '/api/v1/admin/users/{{primary_id}}/deactivate', {
            pre: skipWithoutPrimary,
            tests: [status(422), fieldError('user', 'ne peut pas être désactivé')].join('\n'),
        }),
        request('CP.04 Modification du compte principal refusée', 'PATCH', '/api/v1/admin/users/{{primary_id}}', {
            pre: skipWithoutPrimary,
            body: { name: 'Tentative de modification' },
            tests: [status(422), fieldError('user', 'est protégé')].join('\n'),
        }),
        request('CP.05 Nouveau mot de passe du compte principal refusé', 'POST', '/api/v1/admin/users/{{primary_id}}/reset-password', {
            pre: skipWithoutPrimary,
            tests: [status(422), fieldError('user', 'est protégé')].join('\n'),
        }),
        request('CP.06 Transmission par un autre compte refusée', 'POST', '/api/v1/admin/users/{{primary_id}}/transfer-primary', {
            pre: skipWithoutPrimary,
            body: { current_password: '{{platform_password}}' },
            tests: [status(422), fieldError('user', 'Seul le compte Super Administrateur principal')].join('\n'),
        }),
        logout('CP.07 Déconnexion'),
    ],
);

/* ---------------------------------------------- rôles et habilitations (étape D) */

const rolesFolder = folder(
    'RÔLES ET HABILITATIONS (étape D)',
    "Groupes d'utilisateurs (décision M3) : catalogue, groupe créé par le Super Administrateur de la plateforme (code postman_groupe, "
        + "réutilisé d'une exécution à l'autre), droits verrouillés, refus pour un administrateur de compagnie, habilitations "
        + "supplémentaires d'un collaborateur (retirées en fin de dossier) et règles de connexion.",
    [
        request('RH.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("RH.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('RH.01 Connexion du Super Administrateur de la plateforme', 'POST', LOGIN, {
            body: login('platform_email', 'platform_password'),
            tests: [status(200), profile('super_admin', false)].join('\n'),
        }),
        request('RH.02 Création du groupe postman_groupe (ou groupe déjà présent)', 'POST', '/api/v1/admin/roles', {
            body: { key: 'postman_groupe', label: 'Groupe Postman', description: 'Groupe de test', scope: 'departement', permissions: ['documents.download'] },
            tests: test('Groupe créé (201) ou code déjà utilisé (422)', [
                '    pm.expect(pm.response.code).to.be.oneOf([201, 422]);',
                '    if (pm.response.code === 422) {',
                "        pm.expect(pm.response.json().errors.key.join(' ')).to.include('déjà');",
                '    } else {',
                '        pm.expect(pm.response.json().data.is_system).to.eql(false);',
                '    }',
            ].join('\n')),
        }),
        request('RH.03 Catalogue complet pour la plateforme', 'GET', '/api/v1/admin/roles', {
            tests: [
                status(200),
                test('Groupes, modules, portées et droit de gestion', [
                    '    const body = pm.response.json();',
                    '    const keys = body.data.map(r => r.key);',
                    "    pm.expect(keys).to.include.members(['super_admin', 'admin_compagnie', 'collaborateur', 'postman_groupe']);",
                    '    pm.expect(body.meta.can_manage).to.eql(true);',
                    "    pm.expect(body.meta.scopes.map(s => s.key)).to.eql(['cabinet', 'departement', 'nominatif']);",
                    "    const locked = body.data.find(r => r.key === 'admin_compagnie');",
                    '    pm.expect(locked.locked).to.eql(true);',
                    "    pm.collectionVariables.set('locked_role_id', locked.id);",
                    "    pm.collectionVariables.set('postman_role_id', body.data.find(r => r.key === 'postman_groupe').id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('RH.04 Modification des droits du groupe', 'PATCH', '/api/v1/admin/roles/{{postman_role_id}}', {
            body: { label: 'Groupe Postman', scope: 'departement', permissions: ['documents.download', 'documents.upload'] },
            tests: [
                status(200),
                test('Droits enregistrés', "    pm.expect(pm.response.json().data.permissions.map(p => p.key)).to.eql(['documents.download', 'documents.upload']);"),
            ].join('\n'),
        }),
        request('RH.05 Permission de plateforme refusée pour un groupe', 'PATCH', '/api/v1/admin/roles/{{postman_role_id}}', {
            body: { permissions: ['companies.manage'] },
            tests: [status(422), fieldError('permissions', 'réservée à la plateforme')].join('\n'),
        }),
        request("RH.06 Droits d'un groupe verrouillé non modifiables", 'PATCH', '/api/v1/admin/roles/{{locked_role_id}}', {
            body: { permissions: [] },
            tests: [status(422), fieldError('permissions', 'verrouillés')].join('\n'),
        }),
        request("RH.07 Code d'un groupe non modifiable", 'PATCH', '/api/v1/admin/roles/{{postman_role_id}}', {
            body: { key: 'autre_code' },
            tests: [status(422), fieldError('key')].join('\n'),
        }),
        logout('RH.08 Déconnexion de la plateforme'),
        request("RH.09 Connexion de l'Administrateur de compagnie", 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false)].join('\n'),
        }),
        request('RH.10 Catalogue en consultation, sans le groupe de la plateforme', 'GET', '/api/v1/admin/roles', {
            tests: [
                status(200),
                test('Consultation seule', [
                    '    const body = pm.response.json();',
                    '    pm.expect(body.meta.can_manage).to.eql(false);',
                    "    pm.expect(body.data.map(r => r.key)).to.not.include('super_admin');",
                ].join('\n')),
            ].join('\n'),
        }),
        request("RH.11 Création d'un groupe refusée", 'POST', '/api/v1/admin/roles', {
            body: { key: 'groupe_refuse', label: 'Refusé', scope: 'nominatif' },
            tests: [status(403)].join('\n'),
        }),
        request('RH.12 Collaborateur repéré', 'GET', '/api/v1/admin/users?search={{standard_email}}', {
            tests: [
                status(200),
                test('Compte du collaborateur trouvé', [
                    '    const row = pm.response.json().data[0];',
                    "    pm.expect(row, 'collaborateur').to.be.an('object');",
                    "    pm.collectionVariables.set('collaborator_id', row.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('RH.13 Habilitation supplémentaire accordée', 'PUT', '/api/v1/admin/users/{{collaborator_id}}/permissions', {
            body: { permissions: ['espaces.direction'] },
            tests: [status(200), test('Habilitation enregistrée', "    pm.expect(pm.response.json().data.extra_permissions).to.eql(['espaces.direction']);")].join('\n'),
        }),
        request('RH.14 Permission de plateforme refusée pour un compte', 'PUT', '/api/v1/admin/users/{{collaborator_id}}/permissions', {
            body: { permissions: ['roles.manage'] },
            tests: [status(422), fieldError('permissions')].join('\n'),
        }),
        request('RH.15 Habilitations supplémentaires retirées', 'PUT', '/api/v1/admin/users/{{collaborator_id}}/permissions', {
            body: { permissions: [] },
            tests: [status(200), test('Aucune habilitation supplémentaire', '    pm.expect(pm.response.json().data.extra_permissions).to.eql([]);')].join('\n'),
        }),
        request('RH.16 Règles de connexion', 'GET', '/api/v1/admin/login-rules', {
            tests: [
                status(200),
                test('Règles listées', "    pm.expect(pm.response.json().data.map(r => r.key)).to.include.members(['password_length', 'lockout', 'password_history']);"),
            ].join('\n'),
        }),
        logout('RH.17 Déconnexion'),
    ],
);

/* ------------------------------------------------------ tableau de bord (étape E) */

const dashboardFolder = folder(
    'TABLEAU DE BORD (étape E)',
    "Indicateurs du périmètre du compte : collaborateur (sans journal), Administrateur de compagnie (journal et alertes), "
        + "Super Administrateur de la plateforme (compagnies et comptes, sans contenu). Aucune modification.",
    [
        request('TB.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("TB.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('TB.01 Tableau de bord sans session refusé', 'GET', '/api/v1/dashboard', { tests: [status(401)].join('\n') }),
        request('TB.02 Connexion du collaborateur', 'POST', LOGIN, {
            body: login('standard_email', 'standard_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('TB.03 Tableau de bord du collaborateur', 'GET', '/api/v1/dashboard', {
            tests: [
                status(200),
                test('Indicateurs de compagnie, sans journal', [
                    '    const d = pm.response.json().data;',
                    "    pm.expect(d.scope).to.eql('company');",
                    "    const keys = d.kpis.map(k => k.key);",
                    "    pm.expect(keys).to.eql(['clients', 'documents', 'pending', 'rejected', 'active_exercises', 'closed_exercises']);",
                    "    pm.expect(d.kpis.find(k => k.key === 'clients').value).to.be.a('number');",
                    "    pm.expect(d.kpis.find(k => k.key === 'documents').value, 'module Documents à venir').to.eql(null);",
                    '    pm.expect(d.activity).to.eql(null);',
                ].join('\n')),
            ].join('\n'),
        }),
        logout('TB.04 Déconnexion du collaborateur'),
        request("TB.05 Connexion de l'Administrateur de compagnie", 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false)].join('\n'),
        }),
        request("TB.06 Tableau de bord de l'Administrateur de compagnie", 'GET', '/api/v1/dashboard', {
            tests: [
                status(200),
                test('Journal récent et alertes', [
                    '    const d = pm.response.json().data;',
                    "    pm.expect(d.scope).to.eql('company');",
                    "    pm.expect(d.activity).to.be.an('array');",
                    '    pm.expect(d.activity.length).to.be.at.most(7);',
                    "    pm.expect(d.alerts).to.be.an('array');",
                    "    pm.expect(d.departments).to.be.an('array');",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('TB.07 Déconnexion'),
        request('TB.08 Connexion du Super Administrateur de la plateforme', 'POST', LOGIN, {
            body: login('platform_email', 'platform_password'),
            tests: [status(200), profile('super_admin', false)].join('\n'),
        }),
        request('TB.09 Tableau de bord de la plateforme', 'GET', '/api/v1/dashboard', {
            tests: [
                status(200),
                test('Compagnies et comptes, sans contenu documentaire', [
                    '    const d = pm.response.json().data;',
                    "    pm.expect(d.scope).to.eql('platform');",
                    "    const keys = d.kpis.map(k => k.key);",
                    "    pm.expect(keys).to.include('companies');",
                    "    pm.expect(keys).to.not.include('clients');",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('TB.10 Déconnexion'),
    ],
);

/* ------------------------------------------------- explorateur documentaire */

const explorerFolder = folder(
    'EXPLORATEUR DOCUMENTAIRE',
    "Espace Clients et Espace Cabinet (décisions X1 à X7) : arborescence, types du dépôt guidé, dépôt d'un modèle dans "
        + "l'Espace Cabinet (fichier fixtures/document-test.pdf : lancer depuis docs/postman), nommage automatique, visionneuse, "
        + "téléchargement, refus d'un format interdit, rubriques restreintes et compte de la plateforme. Le dépôt est rejoué "
        + "sans doublon : à partir de la 2e exécution, le même fichier est refusé dans le même dossier.",
    [
        request('XP.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("XP.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('XP.01 Connexion du Responsable GED', 'POST', LOGIN, {
            body: login('ged_email', 'ged_password'),
            tests: [status(200), profile('resp_ged', false)].join('\n'),
        }),
        request("XP.02 Arborescence de l'Espace Cabinet", 'GET', '/api/v1/explorer/tree?space=cabinet', {
            tests: [
                status(200),
                test('Rubriques du cabinet, Direction visible (espaces.direction), RH masquée', [
                    '    const body = pm.response.json();',
                    '    const names = body.data.map(f => f.name);',
                    "    pm.expect(names).to.include.members(['Direction', 'Finance cabinet', 'Modèles', 'Documentation']);",
                    "    pm.expect(names).to.not.include('Ressources humaines');",
                    '    pm.expect(body.meta.max_level).to.eql(3);',
                    "    pm.collectionVariables.set('cab_models_id', body.data.find(f => f.model_key === 'cab/mod').id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('XP.03 Types du dépôt guidé', 'GET', '/api/v1/explorer/types', {
            tests: [
                status(200),
                test('Types client et cabinet reliés à leur dossier', [
                    '    const types = pm.response.json().data;',
                    "    const achat = types.find(t => t.code === 'FACT-ACH');",
                    "    pm.expect(achat.target).to.eql('ex/pc/ach');",
                    "    pm.expect(types.find(t => t.code === 'NC').target).to.eql('inbox');",
                    "    const modele = types.find(t => t.code === 'MODELE');",
                    "    pm.expect(modele.space).to.eql('cabinet');",
                    "    pm.collectionVariables.set('type_modele_id', modele.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('XP.04 Clients du périmètre', 'GET', '/api/v1/explorer/clients', {
            tests: [status(200), test('Liste et accès à l\'Espace Cabinet', "    pm.expect(pm.response.json().data).to.be.an('array');\n    pm.expect(pm.response.json().meta.cabinet).to.eql(true);")].join('\n'),
        }),
        request("XP.05 Dépôt d'un modèle dans l'Espace Cabinet (ou doublon refusé)", 'POST', '/api/v1/documents', {
            file: { key: 'files[]', src: 'fixtures/document-test.pdf' },
            form: { space: 'cabinet', document_type_id: '{{type_modele_id}}', document_date: '2026-11-03', label: 'Lettre de mission type Postman' },
            tests: test('Déposé et renommé (201), ou doublon refusé (422)', [
                '    pm.expect(pm.response.code).to.be.oneOf([201, 422]);',
                '    if (pm.response.code === 201) {',
                "        pm.expect(pm.response.json().data[0].name).to.eql('2026-11-03_CAB_MODELE_Divers_Lettre-de-mission-type-Postman.pdf');",
                '    } else {',
                "        pm.expect(pm.response.json().errors.files.join(' ')).to.include('déjà été déposé');",
                '    }',
            ].join('\n')),
        }),
        request('XP.06 Documents du dossier Modèles', 'GET', '/api/v1/explorer/documents?folder_id={{cab_models_id}}', {
            tests: [
                status(200),
                test('Le document déposé est listé', [
                    "    const doc = pm.response.json().data.find(d => d.name.startsWith('2026-11-03_CAB_MODELE_Divers_Lettre-de-mission-type-Postman'));",
                    "    pm.expect(doc, 'document Postman').to.be.an('object');",
                    '    pm.expect(doc.file.previewable).to.eql(true);',
                    "    pm.collectionVariables.set('document_id', doc.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('XP.07 Visionneuse (PDF affiché par le navigateur)', 'GET', '/api/v1/documents/{{document_id}}/preview', {
            tests: [status(200), test('PDF en ligne, sans détection de type', "    pm.expect(pm.response.headers.get('Content-Type')).to.include('application/pdf');\n    pm.expect(pm.response.headers.get('X-Content-Type-Options')).to.eql('nosniff');")].join('\n'),
        }),
        request('XP.08 Téléchargement sous le nom calculé', 'GET', '/api/v1/documents/{{document_id}}/download', {
            tests: [status(200), test('Nom du fichier', "    pm.expect(pm.response.headers.get('Content-Disposition')).to.include('2026-11-03_CAB_MODELE_Divers');")].join('\n'),
        }),
        request('XP.08b Document placé dans la corbeille', 'DELETE', '/api/v1/documents/{{document_id}}', {
            body: { reason: 'Contrôle Postman de la corbeille' },
            tests: [status(200), message('corbeille')].join('\n'),
        }),
        request("XP.08c Corbeille de l'Espace Cabinet", 'GET', '/api/v1/explorer/trash?space=cabinet', {
            tests: [
                status(200),
                test('Le document est dans la corbeille, restaurable', [
                    "    const doc = pm.response.json().data.find(d => d.id === Number(pm.collectionVariables.get('document_id')));",
                    "    pm.expect(doc, 'document supprimé').to.be.an('object');",
                    '    pm.expect(doc.can.restore).to.eql(true);',
                    "    pm.expect(doc.deleted_at).to.be.a('string');",
                ].join('\n')),
            ].join('\n'),
        }),
        request('XP.08d Document supprimé non téléchargeable', 'GET', '/api/v1/documents/{{document_id}}/download', { tests: [status(404)].join('\n') }),
        request("XP.08e Restauration dans le dossier d'origine", 'POST', '/api/v1/documents/{{document_id}}/restore', {
            tests: [status(200), test('Dossier Modèles', "    pm.expect(pm.response.json().data.folder_id).to.eql(Number(pm.collectionVariables.get('cab_models_id')));")].join('\n'),
        }),
        request('XP.08f Nouvelle version sans note refusée', 'POST', '/api/v1/documents/{{document_id}}/versions', {
            file: { key: 'file', src: 'fixtures/document-version-test.pdf' },
            tests: [status(422), fieldError('note')].join('\n'),
        }),
        request('XP.08g Nouvelle version depuis la fiche (ou déjà déposée)', 'POST', '/api/v1/documents/{{document_id}}/versions', {
            file: { key: 'file', src: 'fixtures/document-version-test.pdf' },
            form: { note: 'Mise à jour du modèle (contrôle Postman du lot 3.3)' },
            tests: test('Version enregistrée (201), ou fichier déjà déposé lors d\'une exécution précédente (422)', [
                '    pm.expect(pm.response.code).to.be.oneOf([201, 422]);',
                '    if (pm.response.code === 201) {',
                "        pm.expect(pm.response.json().message).to.include('enregistrée');",
                '        pm.expect(pm.response.json().data.versions_count).to.be.at.least(2);',
                '    } else {',
                "        pm.expect(pm.response.json().errors.file.join(' ')).to.match(/déjà été déposé|identique/);",
                '    }',
            ].join('\n')),
        }),
        request('XP.08h Historique des versions', 'GET', '/api/v1/documents/{{document_id}}/versions', {
            tests: [
                status(200),
                test('Versions de la plus récente à la plus ancienne, note et version courante', [
                    '    const versions = pm.response.json().data;',
                    '    pm.expect(versions.length).to.be.at.least(2);',
                    '    pm.expect(versions[0].current).to.eql(true);',
                    "    pm.expect(versions[0].note).to.include('contrôle Postman');",
                    '    pm.expect(versions[versions.length - 1].number).to.eql(1);',
                    "    pm.collectionVariables.set('first_version_id', versions[versions.length - 1].id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('XP.08i Téléchargement de la version 1', 'GET', '/api/v1/documents/{{document_id}}/versions/{{first_version_id}}/download', {
            tests: [status(200), test('Nom suffixé « _v1 »', "    pm.expect(pm.response.headers.get('Content-Disposition')).to.include('_v1.pdf');")].join('\n'),
        }),
        request("XP.09 Format interdit refusé", 'POST', '/api/v1/documents', {
            file: { key: 'files[]', src: 'fixtures/page-test.html' },
            form: { space: 'cabinet', document_type_id: '{{type_modele_id}}', document_date: '2026-11-03', label: 'Page interdite' },
            tests: [status(422), fieldError('files', 'Format refusé')].join('\n'),
        }),
        logout('XP.10 Déconnexion'),
        request('XP.11 Connexion du collaborateur', 'POST', LOGIN, {
            body: login('standard_email', 'standard_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('XP.12 Rubriques restreintes masquées au collaborateur', 'GET', '/api/v1/explorer/tree?space=cabinet', {
            tests: [status(200), test('Ni Direction ni RH ni Archives', "    const names = pm.response.json().data.map(f => f.name);\n    pm.expect(names).to.not.include.members(['Direction']);\n    pm.expect(names).to.not.include('Ressources humaines');\n    pm.expect(names).to.not.include('Archives clients');")].join('\n'),
        }),
        request('XP.12b Suppression refusée au collaborateur', 'DELETE', '/api/v1/documents/{{document_id}}', { tests: [status(403)].join('\n') }),
        logout('XP.13 Déconnexion'),
        request('XP.14 Connexion du Super Administrateur de la plateforme', 'POST', LOGIN, {
            body: login('platform_email', 'platform_password'),
            tests: [status(200), profile('super_admin', false)].join('\n'),
        }),
        request('XP.15 Aucun accès au contenu pour la plateforme', 'GET', '/api/v1/explorer/tree?space=cabinet', { tests: [status(403)].join('\n') }),
        logout('XP.16 Déconnexion'),
    ],
);

/* ------------------------------------------------- journal d'activité */

const journalFolder = folder(
    "JOURNAL D'ACTIVITÉ",
    "Écran Journal d'activité (maquette : vJournal) : listes des filtres, objet concerné et catégorie, filtres, export CSV "
        + "filtré et journalisé, période incohérente refusée, accès refusé au collaborateur.",
    [
        request('JR.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("JR.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('JR.01 Connexion du Directeur', 'POST', LOGIN, {
            body: login('director_email', 'director_password'),
            tests: [status(200), profile('directeur', false)].join('\n'),
        }),
        request('JR.02 Listes des filtres', 'GET', '/api/v1/admin/audit-logs/options', {
            tests: [
                status(200),
                test('Catégories, actions et utilisateurs de la compagnie', [
                    '    const o = pm.response.json();',
                    "    pm.expect(o.categories.map(c => c.key)).to.include.members(['auth', 'documents', 'accounts']);",
                    "    pm.expect(o.events.map(e => e.key)).to.include('journal.exported');",
                    "    pm.expect(o.users).to.be.an('array').and.not.empty;",
                    '    pm.expect(o.companies).to.eql([]);',
                    '    pm.expect(o.export_limit).to.eql(10000);',
                ].join('\n')),
            ].join('\n'),
        }),
        request('JR.03 Entrées de la catégorie Connexion et sécurité', 'GET', '/api/v1/admin/audit-logs?category=auth', {
            tests: [
                status(200),
                test('Catégorie, objet concerné et pagination', [
                    '    const b = pm.response.json();',
                    "    pm.expect(b.data).to.be.an('array').and.not.empty;",
                    "    b.data.forEach(e => pm.expect(e.category.key).to.eql('auth'));",
                    "    pm.expect(b.data[0]).to.have.property('target');",
                    '    pm.expect(b.meta.per_page).to.eql(50);',
                ].join('\n')),
            ].join('\n'),
        }),
        request('JR.04 Période incohérente refusée', 'GET', '/api/v1/admin/audit-logs?from=2026-12-01&to=2026-11-01', {
            tests: [status(422), fieldError('to', 'date de fin')].join('\n'),
        }),
        request('JR.05 Export CSV des connexions', 'GET', '/api/v1/admin/audit-logs/export?category=auth', {
            tests: [
                status(200),
                test('Fichier CSV avec en-tête', [
                    "    pm.expect(pm.response.headers.get('Content-Type')).to.include('text/csv');",
                    "    pm.expect(pm.response.headers.get('Content-Disposition')).to.include('journal-activite_');",
                    "    pm.expect(pm.response.text()).to.include('Horodatage;Utilisateur;E-mail;Catégorie;Action');",
                ].join('\n')),
            ].join('\n'),
        }),
        request("JR.06 L'export est inscrit au journal", 'GET', '/api/v1/admin/audit-logs?event=journal.exported', {
            tests: [
                status(200),
                test('Dernier export : filtres et nombre de lignes', [
                    '    const e = pm.response.json().data[0];',
                    "    pm.expect(e.event.label).to.eql('Export du journal d\\'activité');",
                    "    pm.expect(e.details.filters).to.eql({ category: 'auth' });",
                    "    pm.expect(e.details.count).to.be.a('number');",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('JR.07 Déconnexion'),
        request('JR.08 Connexion du collaborateur', 'POST', LOGIN, {
            body: login('standard_email', 'standard_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('JR.09 Export refusé au collaborateur', 'GET', '/api/v1/admin/audit-logs/export', { tests: [status(403)].join('\n') }),
        logout('JR.10 Déconnexion'),
    ],
);

/* ------------------------------------------------------------ validations */

const VL_DEPOSIT = (key, typeVar, extra = {}) => ({
    file: { key: 'files[]', src: 'fixtures/document-test.pdf' },
    form: { space: 'client', client_id: '{{vl_client_id}}', document_type_id: '{{' + typeVar + '}}', exercise: '{{vl_year}}', document_date: '{{vl_year}}-10-31', label: 'Validation Postman ' + key, ...extra },
});

const validationsFolder = folder(
    'VALIDATIONS',
    "Circuit de validation (maquette : vValidations) : un client de test est créé à chaque exécution (préfixe POSTMAN, "
        + "effacé à la remise à zéro). Le collaborateur dépose une déclaration de TVA (soumise) et une déclaration de retenues "
        + "(brouillon puis soumise) ; le responsable du département prend en charge, refuse un motif trop court, rejette, valide ; "
        + "le collaborateur corrige par une nouvelle version qui repasse en attente. Lancer depuis docs/postman (fichiers fixtures).",
    [
        request('VL.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("VL.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('VL.01 Connexion du collaborateur (département de test)', 'POST', LOGIN, {
            body: login('standard_email', 'standard_password'),
            tests: [
                status(200),
                profile('collaborateur', false),
                test('Département conservé', [
                    '    const d = pm.response.json().data.department;',
                    "    pm.expect(d, 'département du collaborateur').to.be.an('object');",
                    "    pm.collectionVariables.set('vl_department_id', d.id);",
                    "    pm.collectionVariables.set('vl_year', new Date().getFullYear());",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('VL.02 Déconnexion'),
        request("VL.03 Connexion de l'administrateur", 'POST', LOGIN, { body: login('admin_email', 'admin_password'), tests: [status(200)].join('\n') }),
        request('VL.04 Client de test suivi par le département', 'POST', '/api/v1/clients', {
            pre: "pm.collectionVariables.set('vl_client_name', 'POSTMAN VALIDATION ' + Date.now().toString(36).toUpperCase().slice(-6));",
            body: { name: '{{vl_client_name}}', department_ids: ['{{vl_department_id}}'] },
            tests: [status(201), test('Client créé', "    pm.collectionVariables.set('vl_client_id', pm.response.json().data.id);")].join('\n'),
        }),
        logout('VL.05 Déconnexion'),
        request('VL.06 Connexion du collaborateur', 'POST', LOGIN, { body: login('standard_email', 'standard_password'), tests: [status(200)].join('\n') }),
        request('VL.07 Types : la TVA demande une validation, pas la facture', 'GET', '/api/v1/explorer/types', {
            tests: [
                status(200),
                test('Validation selon le type (X3)', [
                    '    const types = pm.response.json().data;',
                    "    const tva = types.find(t => t.code === 'DECL-TVA');",
                    "    const its = types.find(t => t.code === 'DECL-ITS');",
                    '    pm.expect(tva.requires_validation).to.eql(true);',
                    "    pm.expect(types.find(t => t.code === 'FACT-ACH').requires_validation).to.eql(false);",
                    "    pm.collectionVariables.set('vl_type_tva', tva.id);",
                    "    pm.collectionVariables.set('vl_type_its', its.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('VL.08 Dépôt soumis à validation (En attente)', 'POST', '/api/v1/documents', {
            ...VL_DEPOSIT('TVA', 'vl_type_tva'),
            tests: [
                status(201),
                test('Statut En attente', [
                    '    const d = pm.response.json().data[0];',
                    "    pm.expect(d.status).to.eql('attente');",
                    '    pm.expect(d.validation.own_deposit).to.eql(true);',
                    "    pm.collectionVariables.set('vl_doc_id', d.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('VL.09 Dépôt gardé en brouillon', 'POST', '/api/v1/documents', {
            ...VL_DEPOSIT('ITS', 'vl_type_its', { submit: '0' }),
            tests: [
                status(201),
                test('Statut Brouillon', [
                    '    const d = pm.response.json().data[0];',
                    "    pm.expect(d.status).to.eql('brouillon');",
                    '    pm.expect(d.can.submit).to.eql(true);',
                    "    pm.collectionVariables.set('vl_draft_id', d.id);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('VL.10 Mes dépôts : onglets et pastille', 'GET', '/api/v1/validations', {
            tests: [
                status(200),
                test('Mode déposant, brouillon compté', [
                    '    const m = pm.response.json().meta;',
                    "    pm.expect(m.mode).to.eql('depositor');",
                    "    pm.expect(m.tab).to.eql('mes');",
                    '    pm.expect(m.counts.brouillon).to.be.at.least(1);',
                ].join('\n')),
            ].join('\n'),
        }),
        request('VL.11 Soumission du brouillon', 'POST', '/api/v1/documents/{{vl_draft_id}}/submit', {
            tests: [status(200), test('En attente', "    pm.expect(pm.response.json().data.status).to.eql('attente');")].join('\n'),
        }),
        request('VL.12 Le collaborateur ne valide pas', 'POST', '/api/v1/documents/{{vl_doc_id}}/approve', { tests: [status(403)].join('\n') }),
        logout('VL.13 Déconnexion'),
        request('VL.14 Connexion du responsable du département', 'POST', LOGIN, {
            body: login('dept_manager_email', 'dept_manager_password'),
            tests: [status(200), profile('resp_dept', false)].join('\n'),
        }),
        request('VL.15 File du valideur', 'GET', '/api/v1/validations?tab=attente', {
            tests: [
                status(200),
                test('Le dépôt du collaborateur est à examiner', [
                    '    const b = pm.response.json();',
                    "    pm.expect(b.meta.mode).to.eql('validator');",
                    "    const d = b.data.find(x => x.id === Number(pm.collectionVariables.get('vl_doc_id')));",
                    "    pm.expect(d, 'document à valider').to.be.an('object');",
                    '    pm.expect(d.can.validate).to.eql(true);',
                ].join('\n')),
            ].join('\n'),
        }),
        request('VL.16 Prise en charge', 'POST', '/api/v1/documents/{{vl_doc_id}}/take', {
            tests: [status(200), test('En cours de vérification', "    pm.expect(pm.response.json().data.status).to.eql('verification');\n    pm.expect(pm.response.json().data.validation.validator).to.be.a('string');")].join('\n'),
        }),
        request('VL.17 Rejet sans motif suffisant refusé', 'POST', '/api/v1/documents/{{vl_doc_id}}/reject', {
            body: { reason: 'Court' },
            tests: [status(422), fieldError('reason', '10 caractères')].join('\n'),
        }),
        request('VL.18 Rejet motivé', 'POST', '/api/v1/documents/{{vl_doc_id}}/reject', {
            body: { reason: 'Annexes manquantes (contrôle Postman)' },
            tests: [status(200), test('Rejeté avec motif', "    const d = pm.response.json().data;\n    pm.expect(d.status).to.eql('rejete');\n    pm.expect(d.validation.reject_reason).to.include('Annexes manquantes');")].join('\n'),
        }),
        request('VL.19 Validation du second document', 'POST', '/api/v1/documents/{{vl_draft_id}}/approve', {
            tests: [status(200), test('Validé', "    pm.expect(pm.response.json().data.status).to.eql('valide');")].join('\n'),
        }),
        request('VL.20 Historique des décisions', 'GET', '/api/v1/documents/{{vl_doc_id}}/decisions', {
            tests: [
                status(200),
                test('Soumission, prise en charge, rejet', [
                    '    const actions = pm.response.json().data.map(d => d.action);',
                    "    pm.expect(actions).to.eql(['rejet', 'prise_en_charge', 'soumission']);",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('VL.21 Déconnexion'),
        request('VL.22 Connexion du collaborateur', 'POST', LOGIN, { body: login('standard_email', 'standard_password'), tests: [status(200)].join('\n') }),
        request('VL.23 Correction : nouvelle version, retour En attente', 'POST', '/api/v1/documents/{{vl_doc_id}}/versions', {
            file: { key: 'file', src: 'fixtures/document-version-test.pdf' },
            form: { note: 'Annexes ajoutées (contrôle Postman)' },
            tests: [status(201), test('En attente, motif effacé', "    const d = pm.response.json().data;\n    pm.expect(d.status).to.eql('attente');\n    pm.expect(d.validation.reject_reason).to.eql(null);")].join('\n'),
        }),
        logout('VL.24 Déconnexion'),
    ],
);

/* --------------------------------------------------------------- archives */

const AR_URL = (action) => '/api/v1/exercises/{{ar_exercise_id}}/archive/' + action;

const archivesFolder = folder(
    'ARCHIVES',
    "Archivage contrôlé (maquette : vArchives, décisions A1 à A4) : un client de test est créé à chaque exécution (préfixe "
        + "POSTMAN), son exercice de l'année précédente est ouvert puis clôturé par le Responsable GED, qui propose l'archivage ; "
        + "le Directeur refuse avec motif, le Responsable GED propose à nouveau et ne peut pas confirmer lui-même (double contrôle), "
        + "le Directeur confirme puis rouvre exceptionnellement avec motif.",
    [
        request('AR.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("AR.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('AR.01 Connexion du collaborateur (département de test)', 'POST', LOGIN, {
            body: login('standard_email', 'standard_password'),
            tests: [
                status(200),
                test('Département conservé', [
                    "    pm.collectionVariables.set('ar_department_id', pm.response.json().data.department.id);",
                    "    pm.collectionVariables.set('ar_year', new Date().getFullYear() - 1);",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('AR.02 Déconnexion'),
        request('AR.03 Connexion du Responsable GED', 'POST', LOGIN, { body: login('ged_email', 'ged_password'), tests: [status(200), profile('resp_ged', false)].join('\n') }),
        request('AR.04 Client de test', 'POST', '/api/v1/clients', {
            pre: "pm.collectionVariables.set('ar_client_name', 'POSTMAN ARCHIVE ' + Date.now().toString(36).toUpperCase().slice(-6));",
            body: { name: '{{ar_client_name}}', department_ids: ['{{ar_department_id}}'] },
            tests: [status(201), test('Client créé', "    pm.collectionVariables.set('ar_client_id', pm.response.json().data.id);")].join('\n'),
        }),
        request("AR.05 Exercice de l'année précédente", 'POST', '/api/v1/clients/{{ar_client_id}}/exercises', {
            body: { annee: '{{ar_year}}' },
            tests: [status(201), test('Exercice ouvert', "    pm.collectionVariables.set('ar_exercise_id', pm.response.json().data.id);")].join('\n'),
        }),
        request('AR.06 Proposition refusée : exercice encore actif', 'POST', AR_URL('propose'), {
            tests: [status(422), fieldError('exercise', 'clôturé')].join('\n'),
        }),
        request("AR.07 Clôture de l'exercice", 'POST', '/api/v1/exercises/{{ar_exercise_id}}/cloture', {
            tests: [status(200), test('Clôturé', "    pm.expect(pm.response.json().data.statut).to.eql('cloture');")].join('\n'),
        }),
        request("AR.08 Proposition d'archivage", 'POST', AR_URL('propose'), {
            tests: [status(200), test('Proposition en attente, confirmation par un autre compte', "    const d = pm.response.json().data;\n    pm.expect(d.proposal.own).to.eql(true);\n    pm.expect(d.can.confirm).to.eql(false);\n    pm.expect(d.can.withdraw).to.eql(true);")].join('\n'),
        }),
        request('AR.09 Double contrôle : confirmation par son auteur refusée', 'POST', AR_URL('confirm'), { tests: [status(403)].join('\n') }),
        logout('AR.10 Déconnexion'),
        request('AR.11 Connexion du Directeur', 'POST', LOGIN, { body: login('director_email', 'director_password'), tests: [status(200), profile('directeur', false)].join('\n') }),
        request('AR.12 Archives : candidat et pastille', 'GET', '/api/v1/archives', {
            tests: [
                status(200),
                test('Exercice candidat avec proposition, droits du Directeur', [
                    '    const b = pm.response.json();',
                    "    const e = b.candidates.find(x => x.id === Number(pm.collectionVariables.get('ar_exercise_id')));",
                    "    pm.expect(e, 'exercice candidat').to.be.an('object');",
                    "    pm.expect(e.proposal.by).to.be.a('string');",
                    '    pm.expect(e.can.confirm).to.eql(true);',
                    '    pm.expect(b.can.confirm).to.eql(true);',
                    '    pm.expect(b.can.reopen).to.eql(true);',
                ].join('\n')),
            ].join('\n'),
        }),
        request('AR.13 Refus motivé de la proposition', 'POST', AR_URL('refuse'), {
            body: { reason: 'Pièces justificatives à compléter (contrôle Postman)' },
            tests: [status(200), test('Proposition effacée', "    pm.expect(pm.response.json().data.proposal).to.eql(null);")].join('\n'),
        }),
        logout('AR.14 Déconnexion'),
        request('AR.15 Connexion du Responsable GED', 'POST', LOGIN, { body: login('ged_email', 'ged_password'), tests: [status(200)].join('\n') }),
        request('AR.16 Nouvelle proposition', 'POST', AR_URL('propose'), { tests: [status(200)].join('\n') }),
        logout('AR.17 Déconnexion'),
        request('AR.18 Connexion du Directeur', 'POST', LOGIN, { body: login('director_email', 'director_password'), tests: [status(200)].join('\n') }),
        request("AR.19 Confirmation de l'archivage", 'POST', AR_URL('confirm'), {
            tests: [status(200), test('Archivé, lecture seule', "    const d = pm.response.json().data;\n    pm.expect(d.status).to.eql('archive');\n    pm.expect(d.archived_by).to.be.a('string');")].join('\n'),
        }),
        request('AR.20 Réouverture sans motif suffisant refusée', 'POST', AR_URL('reopen'), {
            body: { reason: 'Court' },
            tests: [status(422), fieldError('reason', '10 caractères')].join('\n'),
        }),
        request('AR.21 Réouverture exceptionnelle motivée', 'POST', AR_URL('reopen'), {
            body: { reason: 'Correction demandée par le commissaire aux comptes (contrôle Postman)' },
            tests: [status(200), test('Exercice redevenu clôturé', "    pm.expect(pm.response.json().data.status).to.eql('cloture');")].join('\n'),
        }),
        request('AR.22 Journal : archivage confirmé puis réouverture', 'GET', '/api/v1/admin/audit-logs?category=organisation', {
            tests: [
                status(200),
                test('Événements journalisés', [
                    '    const keys = pm.response.json().data.map(e => e.event.key);',
                    "    pm.expect(keys).to.include.members(['archive.confirmed', 'archive.reopened', 'archive.refused']);",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('AR.23 Déconnexion'),
    ],
);

/* ---------------------------------------------------- dossiers permanents */

const permanentFolder = folder(
    'DOSSIERS PERMANENTS',
    "Écran Dossiers permanents (maquette : vPermanent) : une ligne par client du périmètre, rubriques de 00_PERMANENT avec leur "
        + "nombre de documents, recherche, clients inactifs, accès refusé au compte de la plateforme.",
    [
        request('DP.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("DP.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('DP.01 Connexion du Responsable GED', 'POST', LOGIN, {
            body: login('ged_email', 'ged_password'),
            tests: [status(200), test('Portée du rôle exposée', "    pm.expect(pm.response.json().data.role.scope).to.eql('cabinet');")].join('\n'),
        }),
        request('DP.02 Dossiers permanents des clients', 'GET', '/api/v1/permanent-folders', {
            tests: [
                status(200),
                test('Rubriques 01 à 06 avec leur nombre de documents', [
                    '    const b = pm.response.json();',
                    "    pm.expect(b.data).to.be.an('array').and.not.empty;",
                    '    const row = b.data.find(r => r.folder_id !== null);',
                    "    pm.expect(row.rubrics.map(r => r.code)).to.eql(['01', '02', '03', '04', '05', '06']);",
                    "    row.rubrics.forEach(r => pm.expect(r.documents).to.be.a('number'));",
                    "    pm.expect(row.client.is_active).to.eql(true);",
                    '    pm.expect(b.meta.per_page).to.eql(25);',
                    "    pm.collectionVariables.set('dp_client_code', row.client.code);",
                ].join('\n')),
            ].join('\n'),
        }),
        request('DP.03 Recherche par code client', 'GET', '/api/v1/permanent-folders?search={{dp_client_code}}', {
            tests: [status(200), test('Client trouvé', "    pm.expect(pm.response.json().data.map(r => r.client.code)).to.include(pm.collectionVariables.get('dp_client_code'));")].join('\n'),
        }),
        request('DP.04 Avec les clients inactifs', 'GET', '/api/v1/permanent-folders?inactive=1', {
            tests: [status(200), test('Au moins autant de clients', "    pm.expect(pm.response.json().meta.total).to.be.at.least(1);")].join('\n'),
        }),
        logout('DP.05 Déconnexion'),
        request('DP.06 Connexion du Super Administrateur de la plateforme', 'POST', LOGIN, { body: login('platform_email', 'platform_password'), tests: [status(200)].join('\n') }),
        request('DP.07 Aucun accès pour la plateforme', 'GET', '/api/v1/permanent-folders', { tests: [status(403)].join('\n') }),
        logout('DP.08 Déconnexion'),
    ],
);

/* -------------------------------------------------------------- paramètres */

const settingsFolder = folder(
    'PARAMÈTRES',
    "Écran Paramètres (maquette : vSettings, décisions S1 à S4) : vue d'ensemble, réglages de dépôt (valeurs contrôlées, "
        + "remis à l'état initial en fin de dossier), notifications réservées à l'Administrateur, testeur de nommage, type de "
        + "document PM-TEST (créé une fois, puis désactivé), renommage d'une catégorie (rétabli ensuite).",
    [
        request('PA.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("PA.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('PA.01 Connexion du Responsable GED', 'POST', LOGIN, { body: login('ged_email', 'ged_password'), tests: [status(200), profile('resp_ged', false)].join('\n') }),
        request("PA.02 Vue d'ensemble des paramètres", 'GET', '/api/v1/settings', {
            tests: [
                status(200),
                test('Sections documentaires, réglages et référentiels', [
                    '    const b = pm.response.json();',
                    '    pm.expect(b.can).to.eql({ manage: false, documentary: true });',
                    "    pm.expect(b.settings).to.have.property('deposit.max_mb');",
                    "    pm.expect(b.deposit.allowed).to.include('PDF');",
                    "    pm.expect(b.deposit.refused).to.include('ZIP');",
                    '    pm.expect(b.types.length).to.be.at.least(39);',
                    "    pm.expect(b.targets.map(t => t.key)).to.include('perm/jur');",
                    "    pm.collectionVariables.set('pa_max_mb', b.settings['deposit.max_mb']);",
                    "    pm.collectionVariables.set('pa_multiple', b.settings['deposit.multiple']);",
                    "    pm.collectionVariables.set('pa_category_id', b.categories[0].id);",
                    "    pm.collectionVariables.set('pa_category_name', b.categories[0].name);",
                    "    const t = b.types.find(x => x.code === 'PM-TEST');",
                    "    pm.collectionVariables.set('pa_type_id', t ? t.id : '');",
                ].join('\n')),
            ].join('\n'),
        }),
        request('PA.03 Taille non admise refusée', 'PATCH', '/api/v1/settings', {
            body: { settings: { 'deposit.max_mb': 300 } },
            tests: [status(422), fieldError('deposit.max_mb', 'Valeur non admise')].join('\n'),
        }),
        request('PA.04 Notifications réservées à l\'Administrateur', 'PATCH', '/api/v1/settings', {
            body: { settings: { 'notify.digest': true } },
            tests: [status(403)].join('\n'),
        }),
        request('PA.05 Réglages de dépôt enregistrés', 'PATCH', '/api/v1/settings', {
            body: { settings: { 'deposit.max_mb': 100, 'deposit.multiple': false } },
            tests: [status(200), test('Valeurs enregistrées', "    const v = pm.response.json().settings;\n    pm.expect(v['deposit.max_mb']).to.eql(100);\n    pm.expect(v['deposit.multiple']).to.eql(false);")].join('\n'),
        }),
        request("PA.06 Retour à l'état initial", 'PATCH', '/api/v1/settings', {
            pre: [
                "const body = { settings: { 'deposit.max_mb': Number(pm.collectionVariables.get('pa_max_mb')) || 500, 'deposit.multiple': pm.collectionVariables.get('pa_multiple') !== 'false' } };",
                "pm.request.body.raw = JSON.stringify(body);",
            ].join('\n'),
            body: { settings: {} },
            tests: [status(200)].join('\n'),
        }),
        request('PA.07 Testeur de nommage', 'POST', '/api/v1/document-types/compute-name', {
            body: { document_date: '2026-03-15', client_code: 'CLI-0001', type_code: 'FACT-ACH', tiers: 'Orange CI', label: 'Abonnement fibre mars', extension: 'pdf' },
            tests: [status(200), test('Nom calculé (X4)', "    pm.expect(pm.response.json().file_name).to.eql('2026-03-15_CLI-0001_FACT-ACH_Orange-CI_Abonnement-fibre-mars.pdf');")].join('\n'),
        }),
        request('PA.08 Code de type invalide refusé', 'POST', '/api/v1/document-types', {
            body: { document_category_id: '{{pa_category_id}}', code: 'PM_TEST', name: 'Type de contrôle Postman', target: 'perm/jur' },
            tests: [status(422), fieldError('code', 'sans « _ »')].join('\n'),
        }),
        request('PA.09 Type PM-TEST (créé ou déjà présent)', 'POST', '/api/v1/document-types', {
            body: { document_category_id: '{{pa_category_id}}', code: 'PM-TEST', name: 'Type de contrôle Postman', target: 'perm/jur', requires_validation: true },
            tests: test('Créé (201) ou code déjà utilisé (422)', [
                '    pm.expect(pm.response.code).to.be.oneOf([201, 422]);',
                '    if (pm.response.code === 201) {',
                "        pm.expect(pm.response.json().data.space).to.eql('client');",
                "        pm.collectionVariables.set('pa_type_id', pm.response.json().data.id);",
                '    } else {',
                "        pm.expect(pm.response.json().errors.code.join(' ')).to.include('déjà utilisé');",
                '    }',
            ].join('\n')),
        }),
        request('PA.10 Le code ne change pas, le type est désactivé', 'PATCH', '/api/v1/document-types/{{pa_type_id}}', {
            body: { name: 'Type de contrôle Postman', is_active: false },
            tests: [status(200), test('Désactivé, code conservé', "    const d = pm.response.json().data;\n    pm.expect(d.code).to.eql('PM-TEST');\n    pm.expect(d.is_active).to.eql(false);")].join('\n'),
        }),
        request('PA.11 Type désactivé absent du dépôt guidé', 'GET', '/api/v1/explorer/types', {
            tests: [status(200), test('PM-TEST absent', "    pm.expect(pm.response.json().data.map(t => t.code)).to.not.include('PM-TEST');")].join('\n'),
        }),
        request("PA.12 Renommage d'une catégorie", 'PATCH', '/api/v1/document-categories/{{pa_category_id}}', {
            body: { name: 'Catégorie renommée par Postman' },
            tests: [status(200), test('Nouveau nom', "    pm.expect(pm.response.json().data.name).to.eql('Catégorie renommée par Postman');")].join('\n'),
        }),
        request('PA.13 Nom de la catégorie rétabli', 'PATCH', '/api/v1/document-categories/{{pa_category_id}}', {
            body: { name: '{{pa_category_name}}' },
            tests: [status(200)].join('\n'),
        }),
        logout('PA.14 Déconnexion'),
        request("PA.15 Connexion de l'administrateur", 'POST', LOGIN, { body: login('admin_email', 'admin_password'), tests: [status(200)].join('\n') }),
        request('PA.16 Notifications réglées par l\'Administrateur', 'PATCH', '/api/v1/settings', {
            body: { settings: { 'notify.digest': true } },
            tests: [status(200), test('Synthèse activée', "    pm.expect(pm.response.json().settings['notify.digest']).to.eql(true);")].join('\n'),
        }),
        request('PA.17 Synthèse désactivée (état initial)', 'PATCH', '/api/v1/settings', {
            body: { settings: { 'notify.digest': false } },
            tests: [status(200)].join('\n'),
        }),
        logout('PA.18 Déconnexion'),
    ],
);

/* ---------------------------------------------------------------- en-tête */

const headerFolder = folder(
    'EN-TÊTE',
    "En-tête (maquette : renderHeader, décisions N1 à N3) : recherche globale dans le périmètre (documents, clients, "
        + "dossiers), notifications internes du compte, lecture d'une notification et de toutes, compte de la plateforme.",
    [
        request('HD.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("HD.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('HD.01 Connexion du Responsable GED', 'POST', LOGIN, { body: login('ged_email', 'ged_password'), tests: [status(200)].join('\n') }),
        request('HD.02 Recherche globale : clients de test', 'GET', '/api/v1/search?q=POSTMAN', {
            tests: [
                status(200),
                test('Trois familles de résultats, clients trouvés', [
                    '    const b = pm.response.json();',
                    "    pm.expect(b).to.include.all.keys('documents', 'clients', 'folders');",
                    "    pm.expect(b.clients.length).to.be.at.least(1);",
                    "    b.clients.forEach(c => pm.expect(c.name.toUpperCase()).to.include('POSTMAN'));",
                ].join('\n')),
            ].join('\n'),
        }),
        request('HD.03 Recherche globale : dossiers', 'GET', '/api/v1/search?q=TVA', {
            tests: [status(200), test('Rubrique TVA trouvée', "    pm.expect(pm.response.json().folders.map(f => f.name)).to.include('01 TVA');")].join('\n'),
        }),
        request('HD.04 Recherche trop courte refusée', 'GET', '/api/v1/search?q=t', { tests: [status(422), fieldError('q', '2 caractères')].join('\n') }),
        logout('HD.05 Déconnexion'),
        request('HD.06 Connexion du responsable du département', 'POST', LOGIN, { body: login('dept_manager_email', 'dept_manager_password'), tests: [status(200)].join('\n') }),
        request('HD.07 Notifications du compte', 'GET', '/api/v1/notifications', {
            tests: [
                status(200),
                test('Liste et nombre de non lues', [
                    '    const b = pm.response.json();',
                    "    pm.expect(b.data).to.be.an('array');",
                    "    pm.expect(b.unread).to.be.a('number');",
                    "    if (b.data.length) { pm.expect(b.data[0]).to.include.all.keys('id', 'text', 'link', 'read', 'icon'); pm.collectionVariables.set('hd_notification_id', b.data[0].id); }",
                ].join('\n')),
            ].join('\n'),
        }),
        request('HD.08 Tout marquer comme lu', 'POST', '/api/v1/notifications/read-all', { tests: [status(200)].join('\n') }),
        request('HD.09 Plus aucune notification non lue', 'GET', '/api/v1/notifications', {
            tests: [status(200), test('Aucune non lue', '    pm.expect(pm.response.json().unread).to.eql(0);')].join('\n'),
        }),
        logout('HD.10 Déconnexion'),
        request('HD.11 Connexion du Super Administrateur de la plateforme', 'POST', LOGIN, { body: login('platform_email', 'platform_password'), tests: [status(200)].join('\n') }),
        request('HD.12 Recherche sans contenu pour la plateforme', 'GET', '/api/v1/search?q=POSTMAN', {
            tests: [status(200), test('Aucun résultat', "    const b = pm.response.json();\n    pm.expect(b.documents).to.eql([]);\n    pm.expect(b.clients).to.eql([]);")].join('\n'),
        }),
        logout('HD.13 Déconnexion'),
    ],
);

/* ------------------------------------------------- étape 1 : verrou, périmètre */

const E1_DEPOSIT = (type, label, client = '{{e1_client_id}}') => ({
    file: { key: 'files[]', src: 'fixtures/document-test.pdf' },
    form: { space: 'client', client_id: client, document_type_id: '{{' + type + '}}', exercise: '{{e1_year}}', document_date: '{{e1_year}}-03-15', tiers: 'Orange CI', label },
});

const step1Folder = folder(
    'MÉTADONNÉES, VERROU ET PÉRIMÈTRE',
    "Étape 1 de la feuille de route (décisions L1 à L4, P1 à P5) : modification des métadonnées avec nom recalculé, "
        + "document validé modifiable par son valideur, déplacement et corbeille réservés au Responsable GED avec motif ; "
        + "accès nominatif « consultation » sur un client d'un autre département (visible, dépôt refusé), puis retrait. "
        + "Clients et département de test créés à chaque exécution (préfixes POSTMAN et PM-). Lancer depuis docs/postman.",
    [
        request('E1.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("E1.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('E1.01 Connexion du collaborateur (département de test)', 'POST', LOGIN, {
            body: login('standard_email', 'standard_password'),
            tests: [status(200), test('Département et compte conservés', [
                '    const d = pm.response.json().data;',
                "    pm.collectionVariables.set('e1_department_id', d.department.id);",
                "    pm.collectionVariables.set('e1_collaborator_id', d.id);",
                "    pm.collectionVariables.set('e1_year', new Date().getFullYear());",
            ].join('\n'))].join('\n'),
        }),
        logout('E1.02 Déconnexion'),
        request("E1.03 Connexion de l'administrateur", 'POST', LOGIN, { body: login('admin_email', 'admin_password'), tests: [status(200)].join('\n') }),
        request('E1.04 Client de test suivi par le département', 'POST', '/api/v1/clients', {
            pre: "pm.collectionVariables.set('e1_suffix', Date.now().toString(36).toUpperCase().slice(-6));",
            body: { name: 'POSTMAN ETAPE1 {{e1_suffix}}', department_ids: ['{{e1_department_id}}'] },
            tests: [status(201), test('Client créé', "    pm.collectionVariables.set('e1_client_id', pm.response.json().data.id);")].join('\n'),
        }),
        request('E1.05 Autre département', 'POST', '/api/v1/departments', {
            body: { code: 'PM-E1{{e1_suffix}}', name: 'Postman · Étape 1 {{e1_suffix}}' },
            tests: [status(201), test('Département créé', "    pm.collectionVariables.set('e1_other_department_id', pm.response.json().data.id);")].join('\n'),
        }),
        request('E1.06 Client hors du département du collaborateur', 'POST', '/api/v1/clients', {
            body: { name: 'POSTMAN ETAPE1 AUTRE {{e1_suffix}}', department_ids: ['{{e1_other_department_id}}'] },
            tests: [status(201), test('Client créé', "    pm.collectionVariables.set('e1_other_client_id', pm.response.json().data.id);")].join('\n'),
        }),
        logout('E1.07 Déconnexion'),
        request('E1.08 Connexion du collaborateur', 'POST', LOGIN, { body: login('standard_email', 'standard_password'), tests: [status(200)].join('\n') }),
        request('E1.09 Types du dépôt guidé', 'GET', '/api/v1/explorer/types', {
            tests: [status(200), test('Types conservés', "    const t = pm.response.json().data;\n    pm.collectionVariables.set('e1_type_fact', t.find(x => x.code === 'FACT-ACH').id);\n    pm.collectionVariables.set('e1_type_tva', t.find(x => x.code === 'DECL-TVA').id);")].join('\n'),
        }),
        request('E1.10 Dépôt d\'une facture', 'POST', '/api/v1/documents', {
            ...E1_DEPOSIT('e1_type_fact', 'Abonnement fibre'),
            tests: [status(201), test('Document créé', "    pm.collectionVariables.set('e1_doc_id', pm.response.json().data[0].id);")].join('\n'),
        }),
        request('E1.11 Métadonnées modifiées, nom recalculé (L1)', 'PATCH', '/api/v1/documents/{{e1_doc_id}}', {
            body: { tiers: 'MTN CI', amount: 52000 },
            tests: [status(200), test('Tiers dans le nom, pas de nouvelle version', [
                '    const d = pm.response.json().data;',
                "    pm.expect(d.name).to.include('_MTN-CI_');",
                '    pm.expect(d.amount).to.eql(52000);',
                '    pm.expect(d.versions_count).to.eql(1);',
            ].join('\n'))].join('\n'),
        }),
        request('E1.12 Dépôt d\'une déclaration de TVA (à valider)', 'POST', '/api/v1/documents', {
            ...E1_DEPOSIT('e1_type_tva', 'TVA mars'),
            tests: [status(201), test('En attente', "    const d = pm.response.json().data[0];\n    pm.expect(d.status).to.eql('attente');\n    pm.collectionVariables.set('e1_tva_id', d.id);")].join('\n'),
        }),
        request('E1.13 Accès refusé au client d\'un autre département', 'GET', '/api/v1/clients/{{e1_other_client_id}}', { tests: [status(403)].join('\n') }),
        logout('E1.14 Déconnexion'),
        request('E1.15 Connexion du responsable du département', 'POST', LOGIN, { body: login('dept_manager_email', 'dept_manager_password'), tests: [status(200)].join('\n') }),
        request('E1.16 Validation de la déclaration', 'POST', '/api/v1/documents/{{e1_tva_id}}/approve', { tests: [status(200)].join('\n') }),
        request('E1.17 Le valideur modifie un document validé (INC-07)', 'PATCH', '/api/v1/documents/{{e1_tva_id}}', {
            body: { tiers: 'DGI' },
            tests: [status(200), test('Toujours validé', "    pm.expect(pm.response.json().data.status).to.eql('valide');")].join('\n'),
        }),
        request('E1.18 Corbeille d\'un document validé refusée au responsable (L3)', 'DELETE', '/api/v1/documents/{{e1_tva_id}}', {
            body: { reason: 'Essai de suppression Postman' },
            tests: [status(403)].join('\n'),
        }),
        logout('E1.19 Déconnexion'),
        request('E1.20 Connexion du Responsable GED', 'POST', LOGIN, { body: login('ged_email', 'ged_password'), tests: [status(200)].join('\n') }),
        request('E1.21 Corbeille sans motif refusée (L3)', 'DELETE', '/api/v1/documents/{{e1_tva_id}}', {
            tests: [status(422), fieldError('reason', 'obligatoire')].join('\n'),
        }),
        request('E1.22 Corbeille avec motif', 'DELETE', '/api/v1/documents/{{e1_tva_id}}', {
            body: { reason: 'Doublon validé par erreur (contrôle Postman)' },
            tests: [status(200)].join('\n'),
        }),
        logout('E1.23 Déconnexion'),
        request("E1.24 Connexion de l'administrateur", 'POST', LOGIN, { body: login('admin_email', 'admin_password'), tests: [status(200)].join('\n') }),
        request('E1.25 Accès « consultation » sur le client de l\'autre département (P1)', 'POST', '/api/v1/admin/access-grants', {
            body: { user_id: '{{e1_collaborator_id}}', type: 'client', target_id: '{{e1_other_client_id}}', mode: 'consultation' },
            tests: [status(201), test('Accès attribué', "    const d = pm.response.json().data;\n    pm.expect(d.mode_label).to.eql('Consultation');\n    pm.collectionVariables.set('e1_grant_id', d.id);")].join('\n'),
        }),
        request('E1.26 Second accès sur le même périmètre refusé', 'POST', '/api/v1/admin/access-grants', {
            body: { user_id: '{{e1_collaborator_id}}', type: 'client', target_id: '{{e1_other_client_id}}', mode: 'depot' },
            tests: [status(422), fieldError('target_id', 'déjà un accès')].join('\n'),
        }),
        logout('E1.27 Déconnexion'),
        request('E1.28 Connexion du collaborateur', 'POST', LOGIN, { body: login('standard_email', 'standard_password'), tests: [status(200)].join('\n') }),
        request('E1.29 Le client accordé est visible', 'GET', '/api/v1/clients/{{e1_other_client_id}}', { tests: [status(200)].join('\n') }),
        request('E1.30 Dépôt refusé en mode consultation', 'POST', '/api/v1/documents', {
            ...E1_DEPOSIT('e1_type_fact', 'Essai consultation', '{{e1_other_client_id}}'),
            tests: [status(422), fieldError('folder_id', 'consultation seule')].join('\n'),
        }),
        logout('E1.31 Déconnexion'),
        request("E1.32 Connexion de l'administrateur", 'POST', LOGIN, { body: login('admin_email', 'admin_password'), tests: [status(200)].join('\n') }),
        request("E1.33 Retrait de l'accès", 'DELETE', '/api/v1/admin/access-grants/{{e1_grant_id}}', { tests: [status(200)].join('\n') }),
        logout('E1.34 Déconnexion'),
        request('E1.35 Connexion du collaborateur', 'POST', LOGIN, { body: login('standard_email', 'standard_password'), tests: [status(200)].join('\n') }),
        request("E1.36 Le client n'est plus visible", 'GET', '/api/v1/clients/{{e1_other_client_id}}', { tests: [status(403)].join('\n') }),
        logout('E1.37 Déconnexion'),
    ],
);

/* ------------------------------------- étape 2 : actions groupées, restauration, quota */

const E2_DEPOSIT = (type, label, src) => ({
    file: { key: 'files[]', src },
    form: { space: 'client', client_id: '{{e2_client_id}}', document_type_id: '{{' + type + '}}', exercise: '{{e2_year}}', document_date: '{{e2_year}}-03-15', tiers: 'Orange CI', label },
});

const rawJson = (req, placeholder, variable) => {
    req.request.body.raw = req.request.body.raw.replace(JSON.stringify(placeholder), '{{' + variable + '}}');

    return req;
};

const step2Folder = folder(
    'ACTIONS GROUPÉES, RESTAURATION ET QUOTA',
    "Étape 2 de la feuille de route (décisions B1 à B4) : ZIP en flux des versions courantes (contrôle préalable puis "
        + "téléchargement), restauration d'une ancienne version en nouvelle version, déplacement, soumission et corbeille "
        + "groupés avec liste des documents ignorés, quota de stockage fixé par la plateforme. Client de test créé à chaque "
        + "exécution (préfixe POSTMAN). Lancer depuis docs/postman.",
    [
        request('E2.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("E2.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('E2.01 Connexion du collaborateur', 'POST', LOGIN, {
            body: login('standard_email', 'standard_password'),
            tests: [status(200), test('Département conservé', [
                '    const d = pm.response.json().data;',
                "    pm.collectionVariables.set('e2_department_id', d.department.id);",
                "    pm.collectionVariables.set('e2_year', new Date().getFullYear());",
            ].join('\n'))].join('\n'),
        }),
        logout('E2.02 Déconnexion'),
        request("E2.03 Connexion de l'administrateur", 'POST', LOGIN, { body: login('admin_email', 'admin_password'), tests: [status(200)].join('\n') }),
        request('E2.04 Client de test suivi par le département', 'POST', '/api/v1/clients', {
            pre: "pm.collectionVariables.set('e2_suffix', Date.now().toString(36).toUpperCase().slice(-6));",
            body: { name: 'POSTMAN ETAPE2 {{e2_suffix}}', department_ids: ['{{e2_department_id}}'] },
            tests: [status(201), test('Client créé', "    pm.collectionVariables.set('e2_client_id', pm.response.json().data.id);")].join('\n'),
        }),
        logout('E2.06 Déconnexion'),
        request('E2.07 Connexion du collaborateur', 'POST', LOGIN, { body: login('standard_email', 'standard_password'), tests: [status(200)].join('\n') }),
        request('E2.08 Types du dépôt guidé', 'GET', '/api/v1/explorer/types', {
            tests: [status(200), test('Types conservés', "    const t = pm.response.json().data;\n    pm.collectionVariables.set('e2_type_fact', t.find(x => x.code === 'FACT-ACH').id);\n    pm.collectionVariables.set('e2_type_bq', t.find(x => x.code === 'REL-BQ').id);")].join('\n'),
        }),
        request('E2.09 Dépôt d\'une facture', 'POST', '/api/v1/documents', {
            ...E2_DEPOSIT('e2_type_fact', 'Abonnement fibre', 'fixtures/document-test.pdf'),
            tests: [status(201), test('Document créé', "    const d = pm.response.json();\n    pm.collectionVariables.set('e2_doc_a', d.data[0].id);\n    pm.collectionVariables.set('e2_folder_ach', d.folder_id);")].join('\n'),
        }),
        request('E2.10 Dépôt d\'un relevé bancaire', 'POST', '/api/v1/documents', {
            ...E2_DEPOSIT('e2_type_bq', 'Releve mars', 'fixtures/document-version-test.pdf'),
            tests: [status(201), test('Document créé', "    pm.collectionVariables.set('e2_doc_b', pm.response.json().data[0].id);")].join('\n'),
        }),
        request('E2.11 Contrôle préalable du ZIP (B2)', 'POST', '/api/v1/documents/bulk/zip-check', {
            body: { ids: ['{{e2_doc_a}}', '{{e2_doc_b}}', 999999999] },
            tests: [status(200), test('Deux documents retenus, un écarté', [
                '    const d = pm.response.json();',
                '    pm.expect(d.count).to.eql(2);',
                '    pm.expect(d.total_bytes).to.be.above(0);',
                '    pm.expect(d.skipped).to.have.length(1);',
                "    pm.expect(d.skipped[0].reason).to.include('introuvable');",
            ].join('\n'))].join('\n'),
        }),
        request('E2.12 Téléchargement du ZIP en flux', 'GET', '/api/v1/documents/bulk/zip?ids={{e2_doc_a}},{{e2_doc_b}}', {
            tests: [status(200), test('Archive ZIP, jamais mise en cache', [
                "    pm.expect(pm.response.headers.get('Content-Type')).to.include('application/zip');",
                "    pm.expect(pm.response.headers.get('Cache-Control')).to.include('no-store');",
                "    pm.expect(pm.response.headers.get('Content-Disposition')).to.include('.zip');",
                '    pm.expect(pm.response.responseSize).to.be.above(100);',
            ].join('\n'))].join('\n'),
        }),
        request('E2.13 Nouvelle version de la facture', 'POST', '/api/v1/documents/{{e2_doc_a}}/versions', {
            file: { key: 'file', src: 'fixtures/document-version-test.pdf' },
            form: { note: 'Version de contrôle Postman' },
            tests: [status(201), test('Version 2', '    pm.expect(pm.response.json().data.versions_count).to.eql(2);')].join('\n'),
        }),
        request('E2.14 Historique des versions', 'GET', '/api/v1/documents/{{e2_doc_a}}/versions', {
            tests: [status(200), test('Version 1 conservée', "    const v = pm.response.json().data;\n    pm.collectionVariables.set('e2_v1_id', v.find(x => x.number === 1).id);\n    pm.collectionVariables.set('e2_versions', v.length);")].join('\n'),
        }),
        request('E2.15 Restauration de la version 1 en nouvelle version (B3)', 'POST', '/api/v1/documents/{{e2_doc_a}}/versions/{{e2_v1_id}}/restore', {
            body: { comment: 'Contrôle Postman' },
            tests: [status(201), test('Version 1 restaurée en version 3', "    const d = pm.response.json();\n    pm.expect(d.message).to.eql('Version 1 restaurée en version 3.');\n    pm.expect(d.data.versions_count).to.eql(3);")].join('\n'),
        }),
        request('E2.15b Note automatique de la restauration', 'GET', '/api/v1/documents/{{e2_doc_a}}/versions', {
            tests: [status(200), test('Historique intact et note de restauration', "    const v = pm.response.json().data;\n    pm.expect(v).to.have.length(3);\n    pm.expect(v.find(x => x.number === 3).note).to.eql('Restauration de la version 1 : Contrôle Postman');")].join('\n'),
        }),
        request('E2.16 Déplacement groupé vers les achats (B1)', 'POST', '/api/v1/documents/bulk/move', {
            body: { ids: ['{{e2_doc_a}}', '{{e2_doc_b}}'], destination_id: '{{e2_folder_ach}}' },
            tests: [status(200), test('Le relevé est déplacé, la facture y est déjà', [
                '    const d = pm.response.json();',
                '    pm.expect(d.done).to.have.length(1);',
                "    pm.expect(d.done[0].id).to.eql(Number(pm.collectionVariables.get('e2_doc_b')));",
                "    pm.expect(d.skipped[0].reason).to.include('déjà dans ce dossier');",
            ].join('\n'))].join('\n'),
        }),
        request('E2.17 Soumission groupée : aucun brouillon', 'POST', '/api/v1/documents/bulk/submit', {
            body: { ids: ['{{e2_doc_a}}', '{{e2_doc_b}}'] },
            tests: [status(200), test('Les deux documents sont ignorés avec leur motif', "    const d = pm.response.json();\n    pm.expect(d.done).to.have.length(0);\n    pm.expect(d.skipped).to.have.length(2);\n    pm.expect(d.skipped[0].reason).to.include('brouillon');")].join('\n'),
        }),
        request('E2.18 Corbeille groupée sans le droit de suppression', 'POST', '/api/v1/documents/bulk/trash', {
            body: { ids: ['{{e2_doc_a}}', '{{e2_doc_b}}'] },
            tests: [status(200), test('Rien n\'est supprimé', "    const d = pm.response.json();\n    pm.expect(d.done).to.have.length(0);\n    pm.expect(d.skipped[0].reason).to.include('Droit de suppression');")].join('\n'),
        }),
        rawJson(request('E2.19 Lot de plus de cent documents refusé', 'POST', '/api/v1/documents/bulk/trash', {
            pre: "pm.variables.set('e2_many', JSON.stringify(Array.from({ length: 101 }, (_, i) => i + 1)));",
            body: { ids: '__MANY__' },
            tests: [status(422), fieldError('ids', 'Cent documents au plus')].join('\n'),
        }), '__MANY__', 'e2_many'),
        logout('E2.20 Déconnexion'),
        request('E2.21 Connexion du Responsable GED', 'POST', LOGIN, { body: login('ged_email', 'ged_password'), tests: [status(200)].join('\n') }),
        request('E2.22 Jauge de stockage dans les Paramètres (B4)', 'GET', '/api/v1/settings', {
            tests: [status(200), test('Espace utilisé et seuil d\'alerte', "    const s = pm.response.json().storage;\n    pm.expect(s.used_bytes).to.be.above(0);\n    pm.expect(s.alert_percent).to.eql(80);")].join('\n'),
        }),
        request("E2.22b Nouvelle rubrique de l'Espace Cabinet (D1)", 'POST', '/api/v1/folders', {
            body: { space: 'cabinet', name: 'POSTMAN RUBRIQUE {{e2_suffix}}' },
            tests: [status(201), test('Rubrique de premier niveau', "    const d = pm.response.json().data;\n    pm.expect(d.parent_id).to.eql(null);\n    pm.collectionVariables.set('e2_rubric_id', d.id);")].join('\n'),
        }),
        request('E2.22c Nom déjà utilisé refusé', 'POST', '/api/v1/folders', {
            body: { space: 'cabinet', name: 'postman rubrique {{e2_suffix}}' },
            tests: [status(422), fieldError('name', 'porte déjà ce nom')].join('\n'),
        }),
        request('E2.22d Suppression de la rubrique vide', 'DELETE', '/api/v1/folders/{{e2_rubric_id}}', { tests: [status(200)].join('\n') }),
        request('E2.23 Corbeille groupée par le Responsable GED', 'POST', '/api/v1/documents/bulk/trash', {
            body: { ids: ['{{e2_doc_a}}', '{{e2_doc_b}}'] },
            tests: [status(200), test('Les deux documents partent à la corbeille', "    const d = pm.response.json();\n    pm.expect(d.done).to.have.length(2);\n    pm.expect(d.message).to.include('placé(s) dans la corbeille');")].join('\n'),
        }),
        request('E2.24 Journal : actions groupées tracées', 'GET', '/api/v1/admin/audit-logs?event=document.bulk_action', {
            tests: [status(200), test('Au moins une action groupée', '    pm.expect(pm.response.json().data.length).to.be.above(0);')].join('\n'),
        }),
        logout('E2.25 Déconnexion'),
        request('E2.26 Connexion du Super Administrateur de la plateforme', 'POST', LOGIN, { body: login('platform_email', 'platform_password'), tests: [status(200)].join('\n') }),
        request('E2.27 Compagnie DCK et espace utilisé', 'GET', '/api/v1/companies?search=DCK', {
            tests: [status(200), test('Espace utilisé fourni', "    const c = pm.response.json().data.find(x => x.code === 'DCK');\n    pm.expect(c.storage_used_bytes).to.be.above(0);\n    pm.collectionVariables.set('e2_company_id', c.id);\n    pm.collectionVariables.set('e2_previous_quota', c.storage_quota_gb === null ? '' : String(c.storage_quota_gb));")].join('\n'),
        }),
        request('E2.28 Quota invalide refusé', 'PATCH', '/api/v1/companies/{{e2_company_id}}', {
            body: { storage_quota_gb: 0 },
            tests: [status(422), fieldError('storage_quota_gb', 'au moins 1 Go')].join('\n'),
        }),
        request('E2.29 Quota fixé à 500 Go', 'PATCH', '/api/v1/companies/{{e2_company_id}}', {
            body: { storage_quota_gb: 500 },
            tests: [status(200), test('Quota enregistré', '    pm.expect(pm.response.json().data.storage_quota_gb).to.eql(500);')].join('\n'),
        }),
        rawJson(request('E2.30 Quota précédent rétabli', 'PATCH', '/api/v1/companies/{{e2_company_id}}', {
            pre: "const previous = pm.collectionVariables.get('e2_previous_quota');\npm.variables.set('e2_quota_body', previous === '' ? 'null' : previous);",
            body: { storage_quota_gb: '__QUOTA__' },
            tests: [status(200)].join('\n'),
        }), '__QUOTA__', 'e2_quota_body'),
        logout('E2.31 Déconnexion'),
    ],
);

/* --------------------------------------------- étape 3 : traitements des documents */

const step3Folder = folder(
    'TRAITEMENTS DES DOCUMENTS',
    "Étape 3 de la feuille de route (décisions T1 à T6) : statut antivirus et indexation exposés par la fiche, valeurs "
        + "détectées, recherche globale dans le contenu (index de mots chiffrés). Les traitements passent par la file : "
        + "lancer « php artisan queue:work » (ou « php artisan ged:documents-process --sync ») pour qu'ils aboutissent. "
        + "En local, sans ClamAV, les fichiers restent « non analysés ». Lancer depuis docs/postman.",
    [
        request('E3.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request("E3.00b Fermeture d'une session précédente", 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('E3.01 Connexion du Responsable GED', 'POST', LOGIN, { body: login('ged_email', 'ged_password'), tests: [status(200)].join('\n') }),
        request("E3.02 Documents de l'Espace Cabinet", 'GET', '/api/v1/explorer/documents?space=cabinet', {
            tests: [status(200), test('Statuts de traitement exposés, sans texte ni clé', [
                '    const docs = pm.response.json().data;',
                "    const statuses = ['en_attente', 'indexe', 'sans_texte', 'ocr_indisponible', 'conversion_indisponible', 'trop_volumineux', 'erreur'];",
                '    docs.filter(d => d.file).forEach(d => {',
                "        pm.expect(['non_analyse', 'sain', 'infecte']).to.include(d.file.scan_status);",
                '        pm.expect(statuses).to.include(d.file.text_status);',
                "        pm.expect(d).to.have.property('suggestions');",
                "        pm.expect(JSON.stringify(d)).to.not.include('extracted_text');",
                "        pm.expect(JSON.stringify(d)).to.not.include('wrapped_key');",
                '    });',
                "    if (docs.length) pm.collectionVariables.set('e3_doc_id', docs[0].id);",
            ].join('\n'))].join('\n'),
        }),
        request('E3.03 Recherche globale : résultats marqués « contenu »', 'GET', '/api/v1/search?q=document', {
            tests: [status(200), test('Chaque document indique s\'il a été trouvé dans le contenu', "    pm.response.json().documents.forEach(d => pm.expect(d.in_content).to.be.a('boolean'));")].join('\n'),
        }),
        request('E3.04 Recherche sans mot exploitable', 'GET', '/api/v1/search?q=a%20b', {
            tests: [status(200), test('Aucune erreur, résultats par les métadonnées seulement', "    pm.expect(pm.response.json()).to.have.property('documents');")].join('\n'),
        }),
        request('E3.05 Valeurs détectées appliquées : refusées sans droit de modification', 'PATCH', '/api/v1/documents/999999999', {
            body: { tiers: 'Orange CI', from_suggestions: true },
            tests: [status(404)].join('\n'),
        }),
        logout('E3.06 Déconnexion'),
    ],
);

/* ------------------------------------------------------- logo (étape C) */

const logo = folder(
    'LOGO DE LA COMPAGNIE (étape C)',
    'Logo par compagnie (décision M9) : import par l\'Administrateur de compagnie, affichage pour les comptes de la compagnie, '
        + 'refus pour un collaborateur, retrait. Lancer la collection depuis le dossier docs/postman (fichier fixtures/logo-test.png). '
        + 'Le logo de DC-KNOWING est retiré en fin de dossier.',
    [
        request('LG.00 Cookie CSRF (Sanctum)', 'GET', '/sanctum/csrf-cookie', { tests: [status(204)].join('\n') }),
        request('LG.00b Fermeture d\'une session précédente', 'POST', '/api/v1/auth/logout', {
            tests: test('Aucune session ouverte après cette requête (204 ou 401)', '    pm.expect(pm.response.code).to.be.oneOf([204, 401]);'),
        }),
        request('LG.01 Connexion de l\'Administrateur de compagnie', 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200), profile('admin_compagnie', false)].join('\n'),
        }),
        request('LG.02 Import du logo', 'POST', '/api/v1/company/logo', {
            file: { key: 'logo', src: 'fixtures/logo-test.png' },
            tests: [
                status(200),
                test('Adresse du logo renvoyée', "    pm.expect(pm.response.json().data.own_logo_url).to.match(/^\\/api\\/v1\\/company\\/logo\\?v=\\d+$/);"),
            ].join('\n'),
        }),
        request('LG.03 Le profil expose le logo', 'GET', '/api/v1/auth/me', {
            tests: [status(200), test('logo_url renseigné', "    pm.expect(pm.response.json().data.company.logo_url).to.be.a('string');")].join('\n'),
        }),
        request('LG.04 Affichage du logo', 'GET', '/api/v1/company/logo', {
            tests: [
                status(200),
                test('Image PNG, sans interprétation par le navigateur', [
                    "    pm.expect(pm.response.headers.get('Content-Type')).to.include('image/png');",
                    "    pm.expect(pm.response.headers.get('X-Content-Type-Options')).to.eql('nosniff');",
                ].join('\n')),
            ].join('\n'),
        }),
        logout('LG.05 Déconnexion de l\'Administrateur de compagnie'),
        request('LG.06 Connexion du Collaborateur', 'POST', LOGIN, {
            body: login('lockout_email', 'lockout_password'),
            tests: [status(200), profile('collaborateur', false)].join('\n'),
        }),
        request('LG.07 Le collaborateur voit le logo', 'GET', '/api/v1/company/logo', { tests: [status(200)].join('\n') }),
        request('LG.08 Le collaborateur ne change pas le logo', 'POST', '/api/v1/company/logo', {
            file: { key: 'logo', src: 'fixtures/logo-test.png' },
            tests: [status(403), errorCode('FORBIDDEN')].join('\n'),
        }),
        logout('LG.09 Déconnexion du Collaborateur'),
        request('LG.10 Reconnexion de l\'Administrateur de compagnie', 'POST', LOGIN, {
            body: login('admin_email', 'admin_password'),
            tests: [status(200)].join('\n'),
        }),
        request('LG.11 Retrait du logo', 'DELETE', '/api/v1/company/logo', {
            tests: [status(200), test('Plus de logo', '    pm.expect(pm.response.json().data.own_logo_url).to.eql(null);')].join('\n'),
        }),
        request('LG.12 Sans logo : introuvable', 'GET', '/api/v1/company/logo', { tests: [status(404)].join('\n') }),
        logout('LG.13 Déconnexion'),
    ],
);

/* ------------------------------------------------------------ collection */

const collectionPreRequest = [
    "// Authentification Sanctum par cookie : Postman conserve le cookie de session ;",
    "// ces en-têtes permettent à Laravel d'ouvrir la session et de vérifier le jeton CSRF.",
    "const origin = pm.environment.get('frontend_origin') || 'http://localhost:5173';",
    "pm.request.headers.upsert({ key: 'Accept', value: 'application/json' });",
    "pm.request.headers.upsert({ key: 'Referer', value: origin.replace(/\\/$/, '') + '/' });",
    "const xsrf = pm.collectionVariables.get('xsrf_token');",
    "if (xsrf) { pm.request.headers.upsert({ key: 'X-XSRF-TOKEN', value: xsrf }); }",
].join('\n');

const collectionTest = [
    '// Le cookie XSRF-TOKEN est renouvelé par Laravel : on garde toujours la dernière valeur, décodée.',
    'pm.response.headers.each(function (h) {',
    "    if (h.key.toLowerCase() === 'set-cookie' && h.value.indexOf('XSRF-TOKEN=') === 0) {",
    "        pm.collectionVariables.set('xsrf_token', decodeURIComponent(h.value.split(';')[0].substring('XSRF-TOKEN='.length)));",
    '    }',
    '});',
    "pm.test('Aucune trace technique exposée', function () {",
    "    pm.expect(pm.response.text()).to.not.include('\"trace\"');",
    "    pm.expect(pm.response.text()).to.not.include('\"exception\"');",
    '});',
].join('\n');

const runtimeVariables = [
    'xsrf_token', 'run_started_at', 'loop_count', 'invalid_credentials_body', 'forgot_response',
    'admin_id', 'lockout_user_id', 'created_user_id', 'created_user_email', 'temporary_password',
    'dep_test_id', 'dep_id', 'dep_code', 'dep_code_input', 'dept_manager_id', 'collab_member_id',
    'client_id', 'client_code', 'client_name', 'client_name_input',
    'other_client_id', 'other_client_code', 'other_client_name',
    'client_other_dep_id', 'client_other_dep_code',
    'arb_client_name', 'arb_client_id', 'arb_client_code', 'clients_root_id',
    'arb_client_folder_id', 'arb_client_folder_path', 'arb_permanent_id', 'arb_category_id',
    'arb_folder_name', 'arb_folder_id', 'arb_folder4_name', 'arb_folder4_id',
    'direction_id', 'rh_id', 'archives_id',
    'ex_year', 'ex_previous_year', 'ex_older_year', 'ex_future_year', 'ex_client_name', 'ex_client_id',
    'ex_current_id', 'ex_previous_id', 'ex_previous_folder_id',
    'mc_code', 'mc_company_id', 'mc_admin_email', 'mc_department_id', 'primary_id',
].map((key) => ({ key, value: '', type: 'string' }));

const collection = {
    info: {
        _postman_id: '9a6f4c2e-3b1d-4f6a-9c0e-6d2b7e1a5f40',
        name: 'GED-DC-KNOWING-API',
        description: [
            'Tests de l\'API REST de GED-DC-KNOWING (Laravel). Mode d\'emploi : docs/postman/GUIDE-TESTS-API.md.',
            '',
            '**Avant chaque exécution complète** : `php artisan db:seed --class=PostmanTestAccountsSeeder` (remet les comptes de test à zéro).',
            '',
            '**Authentification** : Sanctum en mode SPA (cookie de session + jeton CSRF). Il n\'y a pas de jeton « Bearer » :',
            'la requête 00.2 récupère le cookie CSRF, les scripts de la collection ajoutent les en-têtes Referer et X-XSRF-TOKEN.',
            '',
            '**Exécution** : dans l\'ordre, avec un délai de 3 500 ms entre les requêtes (limites anti-abus de l\'API).',
            '',
            'Les numéros entre parenthèses (A1… H1) renvoient aux 35 règles d\'authentification (RG-AUTH-01 à RG-AUTH-35).',
        ].join('\n'),
        schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    },
    event: [
        { listen: 'prerequest', script: { type: 'text/javascript', exec: collectionPreRequest.split('\n') } },
        { listen: 'test', script: { type: 'text/javascript', exec: collectionTest.split('\n') } },
    ],
    variable: runtimeVariables,
    item: [
        folder('AUTHENTIFICATION', 'Toutes les fonctionnalités d\'authentification réellement implémentées.', [
            preparation, withoutSession, connexion, disabled, lockout, administration, afterUnlock, firstLogin, changePassword, forgot, audit,
            manualReset,
        ]),
        departments,
        clients,
        folders,
        exercises,
        companies,
        primary,
        logo,
        rolesFolder,
        dashboardFolder,
        explorerFolder,
        journalFolder,
        validationsFolder,
        archivesFolder,
        permanentFolder,
        settingsFolder,
        headerFolder,
        step1Folder,
        step2Folder,
        step3Folder,
    ],
};

/* ----------------------------------------------------------- environnement */

const v = (key, value, type = 'default') => ({ key, value, type, enabled: true });

const environment = {
    id: '4d1c7b2a-8e5f-4a3b-b6d9-2f0e8c1a7b35',
    name: 'GED-DC-KNOWING-LOCAL',
    values: [
        v('base_url', 'http://localhost:8004'),
        v('frontend_origin', 'http://localhost:5173'),
        // Comptes créés par PostmanTestAccountsSeeder (environnements local et testing uniquement).
        v('admin_email', 'postman.admin@postman.test'),
        v('admin_password', 'PostmanAdmin2026', 'secret'),
        v('standard_email', 'postman.collaborateur@postman.test'),
        v('standard_password', 'PostmanCollab2026', 'secret'),
        v('director_email', 'postman.directeur@postman.test'),
        v('director_password', 'PostmanDirect2026', 'secret'),
        v('inactive_email', 'postman.desactive@postman.test'),
        v('inactive_password', 'PostmanInactif2026', 'secret'),
        v('first_login_email', 'postman.premiere@postman.test'),
        v('first_login_password', 'PostmanTemp2026a', 'secret'),
        v('lockout_email', 'postman.verrouillage@postman.test'),
        v('lockout_password', 'PostmanVerrou2026', 'secret'),
        v('reset_email', 'postman.reinit@postman.test'),
        v('dept_manager_email', 'postman.responsable@postman.test'),
        v('dept_manager_password', 'PostmanRespDep2026', 'secret'),
        v('ged_email', 'postman.ged@postman.test'),
        v('ged_password', 'PostmanGed2026', 'secret'),
        v('platform_email', 'postman.plateforme@postman.test'),
        v('platform_password', 'PostmanPlateforme2026', 'secret'),
        v('other_admin_email', 'postman.autre@postman.test'),
        v('other_admin_password', 'PostmanAutre2026', 'secret'),
        v('unknown_email', 'postman.inconnu@postman.test'),
        // Nouveaux mots de passe choisis pendant les tests (conformes à la politique).
        v('new_password', 'PostmanNouveau2026', 'secret'),
        v('first_login_new_password', 'PostmanPremiere2026', 'secret'),
        v('reset_new_password', 'PostmanReinitOk2026', 'secret'),
        // À renseigner localement : jeton du lien de réinitialisation (storage/logs/laravel.log).
        v('reset_token', '', 'secret'),
        // Renseigné automatiquement par la requête 02.6.
        v('user_id', ''),
    ],
    _postman_variable_scope: 'environment',
};

writeFileSync(join(OUT, 'GED-DC-KNOWING-API.postman_collection.json'), JSON.stringify(collection, null, 4) + '\n');
writeFileSync(join(OUT, 'GED-DC-KNOWING-LOCAL.postman_environment.json'), JSON.stringify(environment, null, 4) + '\n');

const count = (items) => items.reduce((n, i) => n + (i.item ? count(i.item) : 1), 0);
console.log(`Collection générée : ${count(collection.item)} requêtes ; environnement : ${environment.values.length} variables.`);
