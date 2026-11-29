<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__DIR__ . '/otusapprovepurchaseactivity.php');

$arActivityDescription = array(
    'NAME' => Loc::getMessage('OTUS_ACT_APPROVE_PURCHASE_NAME'),
    'DESCRIPTION' => Loc::getMessage('OTUS_ACT_APPROVE_PURCHASE_DESC'),
    'TYPE' => 'activity',
    'CLASS' => 'OtusApprovePurchaseActivity',
    'JSCLASS' => 'BizProcActivity',
    'CATEGORY' => array(
        'ID' => 'other',
    ),
    'RETURN' => array(
        'UpdatedItemsCount' => array(
            'NAME' => Loc::getMessage('OTUS_ACT_APPROVE_PURCHASE_RET_COUNT'),
            'TYPE' => 'int',
        ),
    ),
);
