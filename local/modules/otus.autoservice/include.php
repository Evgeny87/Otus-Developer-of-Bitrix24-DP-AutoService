<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Application;
use Bitrix\Main\Loader;

$vendorAutoload = Application::getDocumentRoot() . '/vendor/autoload.php';
if (file_exists($vendorAutoload)) {
    require_once $vendorAutoload;
}

Loader::registerAutoLoadClasses(
    'otus.autoservice',
    array(
        'Otus\\Autoservice\\Model\\CarTable' => 'lib/Model/CarTable.php',
        'Otus\\Autoservice\\Event\\ContactGarageTabHandler' => 'lib/Event/ContactGarageTabHandler.php',
        'Otus\\Autoservice\\Event\\DealDuplicateGuard' => 'lib/Event/DealDuplicateGuard.php',
        'Otus\\Autoservice\\Rest\\GarageRestService' => 'lib/Rest/GarageRestService.php',
        'Otus\\Autoservice\\UserField\\CarUserFieldType' => 'lib/UserField/CarUserFieldType.php',
        'Otus\\Autoservice\\Controller\\GarageController' => 'lib/Controller/GarageController.php',
        'Otus\\Autoservice\\Agent\\StockSyncAgent' => 'lib/Agent/StockSyncAgent.php',
        'Otus\\Autoservice\\Integration\\StockSyncService' => 'lib/Integration/StockSyncService.php',
    )
);
