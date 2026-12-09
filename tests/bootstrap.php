<?php

declare(strict_types=1);

/**
 * Test bootstrap.
 *
 * The KERNEL autoloader is required only by the integration suite
 * (`MigratedSqlite`, `ModuleContainer`, `TransactionManager`). It is absent in a
 * checkout with no kernel beside it, and then the unit suite still runs, which
 * is why the two are kept apart.
 */
$kernel = '/Users/user/Documents/HKMCODE/PHP/vendor/autoload.php';
if (is_file($kernel)) {
    require $kernel;
}

spl_autoload_register(static function (string $class): void {
    foreach ([
        'Plugins\\SchoolClasses\\Tests\\' => __DIR__ . '/',
        'Plugins\\SchoolClasses\\'        => dirname(__DIR__) . '/',
    ] as $prefix => $base) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }
        $rel  = substr($class, strlen($prefix));
        $file = $base . str_replace('\\', '/', $rel) . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});
