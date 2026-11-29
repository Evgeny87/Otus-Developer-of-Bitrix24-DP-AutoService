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
$hasOptions = file_exists(Application::getDocumentRoot() . '/local/modules/otus.autoservice/options.php');

if ($exception) {
    CAdminMessage::ShowMessage(array(
        'TYPE' => 'ERROR',
        'MESSAGE' => Loc::getMessage('OTUS_AUTOSERVICE_INSTALL_TITLE'),
        'DETAILS' => $exception->GetString(),
        'HTML' => true,
    ));
} else {
    CAdminMessage::ShowNote(Loc::getMessage('OTUS_AUTOSERVICE_INSTALL_SUCCESS'));
}
?>
<form action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>" method="get">
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="submit" class="adm-btn" value="<?= htmlspecialcharsbx(Loc::getMessage('OTUS_AUTOSERVICE_RETURN_TO_LIST')) ?>">
    <?php if (!$exception && $hasOptions): ?>
        <a href="/bitrix/admin/settings.php?lang=<?= LANGUAGE_ID ?>&mid=otus.autoservice" class="adm-btn adm-btn-save" style="margin-left: 10px;">
            <?= htmlspecialcharsbx(Loc::getMessage('OTUS_AUTOSERVICE_GO_TO_SETTINGS')) ?>
        </a>
    <?php endif; ?>
</form>
