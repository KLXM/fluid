<?php

/*
 * fluid baut auf dem Core auf – alle Tests brauchen eine gestartete REDAXO-Installation (Pfad zu deren Bootstrap in
 * REDAXO_BOOTSTRAP), zum Beispiel:
 *
 *     REDAXO_BOOTSTRAP=/pfad/zum/projekt/.tools/bootstrap.php vendor/bin/phpunit -c /pfad/zu/fluid/phpunit.dist.xml
 *
 * Die Tests ändern keine Daten: Sie lesen nur oder prüfen Regeln ohne Datenbank.
 */

$bootstrap = getenv('REDAXO_BOOTSTRAP');
if (!is_string($bootstrap) || '' === $bootstrap || !is_file($bootstrap)) {
    fwrite(STDERR, "REDAXO_BOOTSTRAP fehlt – Pfad zum Bootstrap einer REDAXO-Installation mit fluid.\n");
    exit(1);
}
require $bootstrap;

// Testklassen des AddOns (autoload-dev greift nicht, wenn ein anderes Projekt den Autoloader stellt)
spl_autoload_register(static function (string $class): void {
    $prefix = 'Klxm\\Fluid\\Tests\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
