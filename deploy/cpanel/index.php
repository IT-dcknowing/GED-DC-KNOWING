<?php

/*
| Point d'entrée de l'API pour un hébergement cPanel (à copier dans public_html).
|
| L'application Laravel est installée HORS du dossier web, dans ~/ged-dc-knowing : ni le .env, ni
| les clés, ni les fichiers chiffrés ne sont accessibles depuis le navigateur. Seuls ce fichier et
| l'interface compilée (index.html, assets/) se trouvent dans public_html.
|
| Adapter $base si l'application est installée dans un autre dossier.
*/

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = dirname(__DIR__).'/ged-dc-knowing';

if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
