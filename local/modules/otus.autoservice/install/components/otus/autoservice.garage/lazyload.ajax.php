<?php

define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');
define('NO_AGENT_CHECK', true);
define('PUBLIC_AJAX_MODE', true);
define('DisableEventsCheck', true);

$siteId = isset($_REQUEST['site']) ? mb_substr(preg_replace('/[^a-z0-9_]/i', '', (string)$_REQUEST['site']), 0, 2) : '';
if ($siteId !== '') {
    define('SITE_ID', $siteId);
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

$request = \Bitrix\Main\Application::getInstance()->getContext()->getRequest();
$componentData = $request->get('PARAMS');
if (!is_array($componentData)) {
    $componentData = array();
}

$template = (string)($componentData['template'] ?? '.default');
$params = is_array($componentData['params'] ?? null) ? $componentData['params'] : $componentData;

$contactId = (int)(
    $request->get('contact_id')
    ?: ($params['CONTACT_ID'] ?? 0)
    ?: $request->get('CONTACT_ID')
    ?: ($_SESSION['OTUS_AUTOSERVICE_LAST_GARAGE_CONTACT_ID'] ?? 0)
);
if ($contactId > 0) {
    $_SESSION['OTUS_AUTOSERVICE_LAST_GARAGE_CONTACT_ID'] = $contactId;
}
$params['CONTACT_ID'] = $contactId;

/** @var CMain $APPLICATION */
$APPLICATION->ShowAjaxHead();
$APPLICATION->IncludeComponent(
    'otus:autoservice.garage',
    $template,
    $params,
    false,
    array('HIDE_ICONS' => 'Y')
);

\CMain::FinalActions();
