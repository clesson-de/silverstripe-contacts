<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$loader = require $root . '/vendor/autoload.php';
$loader->addPsr4('Clesson\\Silverstripe\\Contacts\\', dirname(__DIR__) . '/src/');
require $root . '/vendor/silverstripe/framework/tests/bootstrap.php';
