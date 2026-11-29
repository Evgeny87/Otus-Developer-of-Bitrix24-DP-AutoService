<?php

use Bitrix\Main\Application;
use Bitrix\Main\Localization\Loc;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

global $APPLICATION;
?>
<form action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>" method="post">
    <?= bitrix_sessid_post() ?>
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="hidden" name="id" value="otus.autoservice">
    <input type="hidden" name="install" value="Y">
    <input type="hidden" name="step" value="2">

    <div class="adm-info-message-wrap">
        <div class="adm-info-message">
            <?= htmlspecialcharsbx(Loc::getMessage('OTUS_AUTOSERVICE_STEP1_DESC')) ?>
        </div>
    </div>

    <input type="submit" name="inst" class="adm-btn-save" value="<?= htmlspecialcharsbx(Loc::getMessage('OTUS_AUTOSERVICE_INSTALL_BTN')) ?>">
</form>
