<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Rebuild the test database from the migrations, so every run starts from
// the schema production actually has. Each test then runs inside a
// transaction that is rolled back (DAMA\DoctrineTestBundle).
(static function (): void {
    $console = escapeshellarg(dirname(__DIR__).'/bin/console');
    foreach ([
        'doctrine:database:create --if-not-exists',
        'doctrine:schema:drop --full-database --force',
        'doctrine:migrations:migrate --no-interaction --allow-no-migration',
    ] as $command) {
        passthru(sprintf('%s %s %s --env=test --quiet', escapeshellarg(PHP_BINARY), $console, $command), $exitCode);
        if (0 !== $exitCode) {
            fwrite(STDERR, "Test database setup failed: bin/console $command (exit $exitCode). Is PostgreSQL running, and does the test database exist? See setup.sh.\n");
            exit(1);
        }
    }
})();
