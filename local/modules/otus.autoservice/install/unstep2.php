<?php

use Bitrix\Main\Application;
use Bitrix\Main\Localization\Loc;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

if (!check_bitrix_sessid()) {
    return;
}

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

global $APPLICATION;

$exception = $APPLICATION->GetException();
if ($exception) {
    CAdminMessage::ShowMessage(array(
        'TYPE' => 'ERROR',
        'MESSAGE' => Loc::getMessage('OTUS_AUTOSERVICE_UNINSTALL_TITLE'),
        'DETAILS' => $exception->GetString(),
        'HTML' => true,
    ));
} else {
    CAdminMessage::ShowNote(Loc::getMessage('OTUS_AUTOSERVICE_UNINSTALL_SUCCESS'));
}
?>
<form action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>" method="get">
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="submit" class="adm-btn" value="<?= htmlspecialcharsbx(Loc::getMessage('OTUS_AUTOSERVICE_RETURN_TO_LIST')) ?>">
</form>
