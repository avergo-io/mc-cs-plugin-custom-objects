<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

/*
 * PHPUnit Bootstrap File for CustomObjectsBundle
 *
 * This file is required by phpunit.xml and must be located in the plugin root.
 * It loads the Mautic vendor autoloader and sets up the test environment.
 */

// Check if we're running within Mautic context
// Path: /path/to/mautic/plugins/CustomObjectsBundle/autoload.php
// Need: /path/to/mautic/vendor/autoload.php
$mauticAutoloader = __DIR__.'/../../vendor/autoload.php';

if (!file_exists($mauticAutoloader)) {
    throw new \RuntimeException(
        'Mautic vendor autoloader not found. '.
        'This plugin must be installed in a Mautic installation at: '.
        realpath(__DIR__.'/../../').'/vendor/autoload.php'
    );
}

// Load Mautic's autoloader
$mauticLoader = require_once $mauticAutoloader;

// Register the plugin's PSR-4 autoloader for plugin classes
// This is necessary because the plugin isn't installed via Composer in the test environment
$mauticLoader->addPsr4('MauticPlugin\\CustomObjectsBundle\\', __DIR__);

// Explicitly load base test case classes and traits since they're not being autoloaded
// This is needed for test classes that extend or use these base classes/traits
$testCaseFiles = [
    __DIR__.'/Tests/Unit/CustomObjectTestCase.php',
    __DIR__.'/Tests/Unit/Controller/ControllerTestCase.php',
    __DIR__.'/Tests/ProjectVersionTrait.php',
];

foreach ($testCaseFiles as $file) {
    if (file_exists($file)) {
        require_once $file;
    }
}

