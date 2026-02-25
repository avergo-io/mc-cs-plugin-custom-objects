<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

$includes = [];

if (PHP_VERSION_ID >= 80200) {
    $includes[] = __DIR__.'/phpstan-baseline-8.2.neon';
}

if (PHP_VERSION_ID >= 80000) {
    $includes[] = __DIR__.'/phpstan-baseline-8.0.neon';
}

if (PHP_VERSION_ID >= 70400) {
    $includes[] = __DIR__.'/phpstan-baseline-7.4.neon';
}

$config                             = [];
$config['includes']                 = $includes;
$config['parameters']['phpVersion'] = PHP_VERSION_ID;

return $config;
