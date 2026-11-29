<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__DIR__ . '/otusresolvepurchaseractivity.php');

$arActivityDescription = array(
    'NAME' => Loc::getMessage('OTUS_ACT_RESOLVE_PURCHASER_NAME'),
    'DESCRIPTION' => Loc::getMessage('OTUS_ACT_RESOLVE_PURCHASER_DESC'),
    'TYPE' => 'activity',
    'CLASS' => 'OtusResolvePurchaserActivity',
    'JSCLASS' => 'BizProcActivity',
    'CATEGORY' => array(
        'ID' => 'other',
    ),
    'RETURN' => array(
        'SelectedUserId' => array(
            'NAME' => Loc::getMessage('OTUS_ACT_RESOLVE_PURCHASER_RET_USER'),
            'TYPE' => 'user',
        ),
    ),
);
