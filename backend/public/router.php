<?php

// Routeur pour le serveur intégré de PHP (php -S 127.0.0.1:8000 -t public public/router.php) :
// sert les fichiers statiques existants et confie tout le reste à Symfony, y compris les URI
// contenant un point (ex. /api/v1/docs.jsonopenapi) que « php -S » traiterait sinon comme des fichiers.
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ('/' !== $chemin && is_file(__DIR__.$chemin)) {
    return false;
}

$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__.'/index.php';
