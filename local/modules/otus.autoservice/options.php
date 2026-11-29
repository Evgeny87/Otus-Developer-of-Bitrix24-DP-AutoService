<?php

use Bitrix\Catalog\CatalogIblockTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\HttpApplication;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

$moduleId = 'otus.autoservice';
$agentFunctionName = '\\Otus\\Autoservice\\Agent\\StockSyncAgent::run();';

Loader::includeModule($moduleId);
Loader::includeModule('iblock');
Loader::includeModule('catalog');

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

$request = HttpApplication::getInstance()->getContext()->getRequest();
$errorMessage = '';
$successMessage = '';

$defaultQuery = http_build_query(array(
    'num' => 1,
    'min' => 0,
    'max' => 10,
    'col' => 1,
    'base' => 10,
    'format' => 'plain',
    'rnd' => 'new',
));
$defaultServiceUrl = 'https://www.random.org/integers/?' . $defaultQuery;

if ($request->isPost() && check_bitrix_sessid()) {
    if ($request->getPost('RestoreDefaults') !== null) {
        Option::delete($moduleId);
        $installer = \CModule::CreateModuleObject($moduleId);
        if (is_object($installer) && method_exists($installer, 'InstallOptions')) {
            $installer->InstallOptions();
        }
        $successMessage = (string)Loc::getMessage('OTUS_AS_OPT_RESTORE_DONE');
    } elseif ($request->getPost('reset_cursor') !== null) {
        Option::set($moduleId, 'last_synced_product_id', '0');
        $successMessage = (string)Loc::getMessage('OTUS_AS_OPT_CURSOR_RESET_DONE');
    } elseif ($request->getPost('shift_agent_tomorrow') !== null) {
        $rawTime = trim((string)$request->getPost('agent_tomorrow_time'));
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $rawTime, $matches)) {
            $rawTime = '00:00';
            $matches = array('00:00', '00', '00');
        }

        Option::set($moduleId, 'agent_tomorrow_time', $rawTime);

        $agentRow = \CAgent::GetList(
            array('ID' => 'DESC'),
            array('MODULE_ID' => $moduleId, 'NAME' => $agentFunctionName)
        )->Fetch();

        if ($agentRow) {
            $tomorrowTimestamp = mktime(
                (int)$matches[1],
                (int)$matches[2],
                0,
                (int)date('n', strtotime('+1 day')),
                (int)date('j', strtotime('+1 day')),
                (int)date('Y', strtotime('+1 day'))
            );
            $nextExecFormatted = ConvertTimeStamp($tomorrowTimestamp, 'FULL');

            \CAgent::Update((int)$agentRow['ID'], array(
                'NEXT_EXEC' => $nextExecFormatted,
                'ACTIVE' => 'Y',
            ));

            $successMessage = (string)Loc::getMessage('OTUS_AS_OPT_AGENT_SHIFT_DONE', array(
                '#DATETIME#' => $nextExecFormatted,
            ));
        } else {
            $errorMessage = (string)Loc::getMessage('OTUS_AS_OPT_AGENT_NOT_FOUND');
        }
    } elseif ($request->getPost('Update') !== null) {
        $maxPacketDelay = defined('\Otus\Autoservice\Integration\StockSyncService::MAX_PACKET_DELAY')
            ? (int)\Otus\Autoservice\Integration\StockSyncService::MAX_PACKET_DELAY
            : 180;

        $rawLimit = trim((string)$request->getPost('sync_batch_limit'));
        $rawDelay = trim((string)$request->getPost('sync_packet_delay'));

        if (!preg_match('/^\d+$/', $rawLimit) || (int)$rawLimit < 1 || (int)$rawLimit > 50) {
            $errorMessage = (string)Loc::getMessage('OTUS_AS_OPT_ERR_BATCH_RANGE');
        } elseif (!preg_match('/^\d+$/', $rawDelay) || (int)$rawDelay < 0 || (int)$rawDelay > $maxPacketDelay) {
            $errorMessage = (string)Loc::getMessage('OTUS_AS_OPT_ERR_PACKET_DELAY') . ' (0–' . $maxPacketDelay . ' сек.)';
        } else {
            $prevScopeMode = (string)Option::get($moduleId, 'sync_scope_mode', 'all');
            $prevSectionId = (int)Option::get($moduleId, 'sync_section_id', '0');

            $newScopeMode = $request->getPost('sync_scope_mode') === 'section' ? 'section' : 'all';
            $newSectionId = $newScopeMode === 'section' ? (int)$request->getPost('sync_section_id') : 0;

            if ($newScopeMode === 'section' && $newSectionId <= 0) {
                $newScopeMode = 'all';
                $newSectionId = 0;
            }

            Option::set($moduleId, 'sync_batch_limit', (string)(int)$rawLimit);
            Option::set($moduleId, 'sync_packet_delay', (string)(int)$rawDelay);
            Option::set($moduleId, 'sync_scope_mode', $newScopeMode);
            Option::set($moduleId, 'sync_section_id', (string)$newSectionId);

            if ($prevScopeMode !== $newScopeMode || $prevSectionId !== $newSectionId) {
                Option::set($moduleId, 'last_synced_product_id', '0');
            }

            $serviceUrl = trim((string)$request->getPost('stock_service_url'));
            if ($serviceUrl !== '') {
                Option::set($moduleId, 'stock_service_url', $serviceUrl);
            }
            $requireCarFlag = ($request->getPost('require_car_in_service_deal') === 'Y') ? 'Y' : 'N';
            Option::set($moduleId, 'require_car_in_service_deal', $requireCarFlag);
            $ownerMode = ((string)$request->getPost('rest_webhook_owner_mode') === '1') ? '1' : '2';
            Option::set($moduleId, 'rest_webhook_owner_mode', $ownerMode);
            $successMessage = (string)Loc::getMessage('OTUS_AS_OPT_SAVED');
        }
    }
}

$maxPacketDelay = defined('\Otus\Autoservice\Integration\StockSyncService::MAX_PACKET_DELAY')
    ? (int)\Otus\Autoservice\Integration\StockSyncService::MAX_PACKET_DELAY
    : 180;
$currentBatchLimit = (int)Option::get($moduleId, 'sync_batch_limit', '10');
$currentPacketDelay = (int)Option::get($moduleId, 'sync_packet_delay', '0');
$currentScopeMode = (string)Option::get($moduleId, 'sync_scope_mode', 'all');
$currentSectionId = (int)Option::get($moduleId, 'sync_section_id', '0');
$currentCursor = (int)Option::get($moduleId, 'last_synced_product_id', '0');
$currentUrl = (string)Option::get($moduleId, 'stock_service_url', $defaultServiceUrl);
$currentTomorrowTime = (string)Option::get($moduleId, 'agent_tomorrow_time', '00:00');
$currentRequireCar = (string)Option::get($moduleId, 'require_car_in_service_deal', 'Y');
$currentWebhookOwnerMode = (string)Option::get($moduleId, 'rest_webhook_owner_mode', '2');

$agentInfo = \CAgent::GetList(
    array('ID' => 'DESC'),
    array('MODULE_ID' => $moduleId, 'NAME' => $agentFunctionName)
)->Fetch();

$sectionsList = array();
$catalogIblockId = 0;
if (class_exists('\CCrmCatalog')) {
    $catalogIblockId = (int)\CCrmCatalog::EnsureDefaultExists();
}
if ($catalogIblockId <= 0) {
    $catRow = CatalogIblockTable::getList(array(
        'select' => array('IBLOCK_ID'),
        'filter' => array('=PRODUCT_IBLOCK_ID' => 0),
        'order' => array('IBLOCK_ID' => 'ASC'),
        'limit' => 1,
    ))->fetch();
    $catalogIblockId = $catRow ? (int)$catRow['IBLOCK_ID'] : 0;
}

if ($catalogIblockId > 0) {
    $secRes = SectionTable::getList(array(
        'select' => array('ID', 'NAME', 'DEPTH_LEVEL'),
        'filter' => array('=IBLOCK_ID' => $catalogIblockId, '=ACTIVE' => 'Y'),
        'order' => array('LEFT_MARGIN' => 'ASC'),
    ));
    while ($sec = $secRes->fetch()) {
        $sectionsList[] = $sec;
    }
}

if ($errorMessage !== '') {
    CAdminMessage::ShowMessage($errorMessage);
}
if ($successMessage !== '') {
    CAdminMessage::ShowNote($successMessage);
}

$aTabs = array(
    array(
        'DIV' => 'edit1',
        'TAB' => (string)Loc::getMessage('OTUS_AS_OPT_TAB_NAME'),
        'ICON' => 'ib_settings',
        'TITLE' => (string)Loc::getMessage('OTUS_AS_OPT_TAB_TITLE'),
    ),
);

$tabControl = new \CAdminTabControl('tabControl', $aTabs);
$tabControl->Begin();
?>
<form method="post" action="<?= htmlspecialcharsbx($request->getRequestUri()) ?>">
    <?= bitrix_sessid_post() ?>
    <?php $tabControl->BeginNextTab(); ?>
    <tr class="heading">
        <td colspan="2"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_HEADING_SYNC')) ?></td>
    </tr>
    <tr>
        <td width="45%">
            <label for="sync_batch_limit"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_BATCH_LIMIT')) ?></label>
        </td>
        <td width="55%">
            <input type="number" id="sync_batch_limit" name="sync_batch_limit" min="1" max="50" required value="<?= $currentBatchLimit ?>">
        </td>
    </tr>
    <tr>
        <td>
            <label for="sync_packet_delay"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_PACKET_DELAY')) ?></label>
        </td>
        <td>
            <input type="number" id="sync_packet_delay" name="sync_packet_delay" min="0" max="<?= $maxPacketDelay ?>" required value="<?= $currentPacketDelay ?>">
            <span style="color: #666; font-size: 12px;">(0–<?= $maxPacketDelay ?> сек.)</span>
        </td>
    </tr>
    <tr>
        <td valign="top"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_SCOPE_MODE')) ?></td>
        <td>
            <div style="margin-bottom: 6px;">
                <label>
                    <input type="radio" name="sync_scope_mode" value="all" <?= $currentScopeMode === 'all' ? 'checked' : '' ?> onchange="document.getElementById('sync_section_id').disabled = true;">
                    <?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_SCOPE_ALL')) ?>
                </label>
            </div>
            <div>
                <label>
                    <input type="radio" name="sync_scope_mode" value="section" <?= $currentScopeMode === 'section' ? 'checked' : '' ?> onchange="document.getElementById('sync_section_id').disabled = false;">
                    <?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_SCOPE_SECTION')) ?>
                </label>
            </div>
        </td>
    </tr>
    <tr>
        <td>
            <label for="sync_section_id"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_TARGET_SECTION')) ?></label>
        </td>
        <td>
            <select id="sync_section_id" name="sync_section_id" <?= $currentScopeMode !== 'section' ? 'disabled' : '' ?>>
                <?php if (empty($sectionsList)): ?>
                    <option value="0"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_NO_SECTIONS')) ?></option>
                <?php else: ?>
                    <?php foreach ($sectionsList as $sec): ?>
                        <?php
                        $secId = (int)$sec['ID'];
                        $depth = max(0, (int)$sec['DEPTH_LEVEL'] - 1);
                        $prefix = str_repeat('.. ', $depth);
                        ?>
                        <option value="<?= $secId ?>" <?= $currentSectionId === $secId ? 'selected' : '' ?>>
                            <?= htmlspecialcharsbx($prefix . $sec['NAME'] . ' [ID: ' . $secId . ']') ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </td>
    </tr>
    <tr>
        <td>
            <label for="stock_service_url"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_SERVICE_URL')) ?></label>
        </td>
        <td>
            <input type="text" id="stock_service_url" name="stock_service_url" size="70" value="<?= htmlspecialcharsbx($currentUrl) ?>">
        </td>
    </tr>
    <tr>
        <td><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_CURSOR_POS')) ?></td>
        <td>
            <strong><?= $currentCursor ?></strong>
            &nbsp;
            <input type="submit" name="reset_cursor" class="adm-btn" value="<?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_RESET_CURSOR')) ?>">
        </td>
    </tr>
    <tr>
        <td valign="top"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_AGENT_STATUS')) ?></td>
        <td>
            <?php if ($agentInfo): ?>
                ID: <strong><?= (int)$agentInfo['ID'] ?></strong> |
                Последний запуск: <strong><?= htmlspecialcharsbx((string)($agentInfo['LAST_EXEC'] ?: 'еще не запускался')) ?></strong> |
                Следующий хит: <strong><?= htmlspecialcharsbx((string)$agentInfo['NEXT_EXEC']) ?></strong>
            <?php else: ?>
                <span style="color: #b71c1c;"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_AGENT_NOT_FOUND')) ?></span>
            <?php endif; ?>
        </td>
    </tr>
    <tr>
        <td>
            <label for="agent_tomorrow_time"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_AGENT_NEXT_TOMORROW')) ?></label>
        </td>
        <td>
            <input type="time" id="agent_tomorrow_time" name="agent_tomorrow_time" value="<?= htmlspecialcharsbx($currentTomorrowTime) ?>">
            &nbsp;
            <input type="submit" name="shift_agent_tomorrow" class="adm-btn" value="<?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_AGENT_SHIFT_BTN')) ?>">
        </td>
    </tr>
    <tr class="heading">
        <td colspan="2"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_HEADING_CRM')) ?></td>
    </tr>
    <tr>
        <td width="45%">
            <label for="require_car_in_service_deal"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_REQUIRE_CAR')) ?></label>
        </td>
        <td width="55%">
            <input type="checkbox" id="require_car_in_service_deal" name="require_car_in_service_deal" value="Y" <?= $currentRequireCar === 'Y' ? 'checked' : '' ?>>
        </td>
    </tr>
    <tr>
        <td>
            <label for="rest_webhook_owner_mode"><?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_WEBHOOK_OWNER_MODE')) ?></label>
        </td>
        <td>
            <select id="rest_webhook_owner_mode" name="rest_webhook_owner_mode">
                <option value="2" <?= $currentWebhookOwnerMode === '2' ? 'selected' : '' ?>>
                    <?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_OWNER_TEACHER')) ?>
                </option>
                <option value="1" <?= $currentWebhookOwnerMode === '1' ? 'selected' : '' ?>>
                    <?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_OWNER_DEVELOPER')) ?>
                </option>
            </select>
        </td>
    </tr>
    <?php $tabControl->Buttons(); ?>
    <input type="submit" name="Update" value="<?= GetMessage('MAIN_SAVE') ?>" title="<?= GetMessage('MAIN_OPT_SAVE_TITLE') ?>" class="adm-btn-save">
    <input type="reset" name="reset" value="<?= GetMessage('MAIN_RESET') ?>" title="<?= GetMessage('MAIN_RESET') ?>">
    <input type="submit" name="RestoreDefaults" title="<?= GetMessage('MAIN_HINT_RESTORE_DEFAULTS') ?>" onclick="return confirm('<?= AddSlashes(GetMessage('MAIN_HINT_RESTORE_DEFAULTS_WARNING')) ?>')" value="<?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_OPT_RESTORE_DEFAULTS')) ?>">
    <?php $tabControl->End(); ?>
</form>
