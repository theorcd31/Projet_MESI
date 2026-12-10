<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Base SQLite de test (var/test.db) recréée et remplie par les fixtures à chaque exécution.
// Chaque test est ensuite isolé dans une transaction annulée (DAMADoctrineTestBundle).
if (!getenv('SKIP_TEST_DB_RESET')) {
    $console = escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/bin/console');
    foreach ([
        'doctrine:schema:drop --force --full-database',
        'doctrine:schema:create',
        'doctrine:fixtures:load -n',
    ] as $commande) {
        exec($console.' '.$commande.' --env=test --quiet', $sortie, $code);
        if (0 !== $code) {
            fwrite(STDERR, "Échec de la préparation de la base de test : $commande\n");
            exit(1);
        }
    }
}
