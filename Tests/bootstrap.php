<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap for Custom Objects Bundle tests.
 *
 * Attempts to load Mautic autoloader if available,
 * otherwise falls back to standalone mode for unit tests.
 */

// Try Mautic project autoloader first
$autoloaderPaths = [
    __DIR__ . '/../../../../autoload.php',      // Mautic plugins directory
    __DIR__ . '/../../vendor/autoload.php',      // Standalone vendor
    __DIR__ . '/../vendor/autoload.php',         // Bundle root vendor
];

$loaded = false;
foreach ($autoloaderPaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $loaded = true;
        break;
    }
}

if (!$loaded) {
    // Minimal PSR-4 autoloader for standalone testing
    spl_autoload_register(function (string $class): void {
        $prefix = 'MauticPlugin\\CustomObjectsBundle\\';
        if (str_starts_with($class, $prefix)) {
            $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
            $file = __DIR__ . '/../' . $relative . '.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
    });
}
