<?php

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\GroupTable;
use Bitrix\Main\HttpApplication;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\UserGroupTable;
use Otus\Autoservice\Integration\StockSyncService;

global $USER;

// 1. Проверка прав: Администратор или Интегратор портала
$hasAccess = false;
if (is_object($USER) && $USER->IsAuthorized()) {
    if ($USER->IsAdmin()) {
        $hasAccess = true;
    } else {
        $userId = (int)$USER->GetID();
        $integratorGroup = GroupTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=STRING_ID' => 'integrator'),
            'limit' => 1,
        ))->fetch();

        if ($integratorGroup) {
            $inGroup = UserGroupTable::getList(array(
                'select' => array('USER_ID'),
                'filter' => array(
                    '=USER_ID' => $userId,
                    '=GROUP_ID' => (int)$integratorGroup['ID'],
                ),
                'limit' => 1,
            ))->fetch();
            if ($inGroup) {
                $hasAccess = true;
            }
        }
    }
}

if (!$hasAccess) {
    die('Ошибка доступа: запуск разрешен только администраторам и интеграторам портала.');
}

// 2. Проверка установки модуля: если не установлен — выводим предупреждение без загрузки lang-файлов
$moduleId = 'otus.autoservice';
$isModuleReady = ModuleManager::isModuleInstalled($moduleId) && Loader::includeModule($moduleId);

if (!$isModuleReady):
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Синхронизация остатков — модуль не установлен</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f8; color: #222; padding: 40px 20px; }
        .card { background: #fff; border-radius: 8px; padding: 24px; max-width: 680px; margin: 0 auto; box-shadow: 0 2px 6px rgba(0,0,0,0.08); border-left: 5px solid #ffa000; }
        h1 { margin-top: 0; font-size: 20px; color: #b26a00; }
        .btn { display: inline-block; margin-top: 14px; padding: 10px 18px; background: #2fc6f6; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold; }
    </style>
</head>
<body>
<div class="card">
    <h1>Модуль «<?= htmlspecialcharsbx($moduleId) ?>» не установлен</h1>
    <p>Для запуска синхронизации остатков запчастей необходимо сначала установить модуль <strong>otus.autoservice</strong> в административной части портала.</p>
    <a href="/bitrix/admin/partner_modules.php?lang=ru" class="btn">Перейти к установке модуля</a>
</div>
</body>
</html>
<?php
    exit;
endif;

// 3. Модуль установлен — подключаем единый языковой файл модуля и запускаем пульт
Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');
Loader::includeModule('iblock');

$request = HttpApplication::getInstance()->getContext()->getRequest();
$service = new StockSyncService();
$report = null;
$notice = '';
$validationError = '';

$defaultLimit = (int)Option::get($moduleId, 'sync_batch_limit', '10');
$currentPacketDelay = (int)Option::get($moduleId, 'sync_packet_delay', '0');

$inputLimitRaw = $request->isPost()
    ? trim((string)$request->getPost('batch_limit'))
    : (string)$defaultLimit;

if ($request->isPost() && check_bitrix_sessid()) {
    $action = (string)$request->getPost('action');

    if ($action === 'reset_cursor') {
        $service->resetCursor();
        $notice = 'Курсор очереди успешно сброшен в начало (ID = 0). Следующий запуск начнется с первого товара выборки.';
    } elseif ($action === 'run_sync') {
        if (!preg_match('/^\d+$/', $inputLimitRaw) || (int)$inputLimitRaw < 1 || (int)$inputLimitRaw > 50) {
            $validationError = (string)Loc::getMessage('OTUS_AS_ERR_BATCH_RANGE');
        } else {
            $validLimit = (int)$inputLimitRaw;
            if ($request->getPost('save_for_agent') === 'Y') {
                Option::set($moduleId, 'sync_batch_limit', (string)$validLimit);
            }
            $report = $service->syncBatch($validLimit, 'manual');
        }
    }
}

$currentCursor = (int)Option::get($moduleId, 'last_synced_product_id', '0');
$currentScopeMode = (string)Option::get($moduleId, 'sync_scope_mode', 'all');
$currentSectionId = (int)Option::get($moduleId, 'sync_section_id', '0');

$scopeLabel = (string)Loc::getMessage('OTUS_AS_OPT_SCOPE_ALL');
if ($currentScopeMode === 'section' && $currentSectionId > 0) {
    $secRow = SectionTable::getList(array(
        'select' => array('ID', 'NAME'),
        'filter' => array('=ID' => $currentSectionId),
        'limit' => 1,
    ))->fetch();
    $secName = $secRow ? (string)$secRow['NAME'] : 'Раздел #' . $currentSectionId;
    $scopeLabel = (string)Loc::getMessage('OTUS_AS_OPT_SCOPE_SECTION') . ': «' . $secName . '» [ID: ' . $currentSectionId . ']';
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Пульт потоковой синхронизации остатков (random.org)</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f8; color: #222; padding: 20px; }
        .card { background: #fff; border-radius: 8px; padding: 20px; max-width: 1120px; margin: 0 auto 20px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); }
        h1 { margin-top: 0; font-size: 20px; }
        .row { margin-bottom: 14px; }
        input[type="number"] { padding: 6px 10px; font-size: 15px; width: 95px; }
        button { padding: 8px 16px; font-size: 14px; cursor: pointer; border: none; border-radius: 4px; }
        .btn-primary { background: #2fc6f6; color: #fff; font-weight: bold; }
        .btn-secondary { background: #e1e5ea; color: #333; margin-left: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 14px; }
        th, td { border: 1px solid #dde2e7; padding: 8px 10px; text-align: left; }
        th { background: #f0f3f6; }
        .badge-zero { background: #ffe4e4; color: #b71c1c; padding: 2px 6px; border-radius: 4px; font-weight: bold; }
        .badge-ok { background: #e6f7ed; color: #1b5e20; padding: 2px 6px; border-radius: 4px; }
        .notice { background: #e8f4fd; border-left: 4px solid #2196f3; padding: 10px 14px; margin-bottom: 15px; }
        .warn-box { background: #fff8e1; border-left: 4px solid #ffa000; color: #6d4c00; padding: 12px 14px; margin-bottom: 15px; font-weight: bold; }
        .error-box { background: #ffebee; border-left: 4px solid #d32f2f; color: #b71c1c; padding: 10px 14px; margin-bottom: 15px; font-weight: bold; }
    </style>
</head>
<body>
<div class="card">
    <h1>Потоковая синхронизация остатков запчастей (StockSyncService)</h1>
    <p>
        Область каталога: <strong><?= htmlspecialcharsbx($scopeLabel) ?></strong><br>
        Пауза между пакетами (из настроек модуля): <strong><?= $currentPacketDelay ?> сек.</strong>
        (<a href="/bitrix/admin/settings.php?lang=ru&mid=otus.autoservice" target="_blank">изменить в настройках модуля</a>)<br>
        Текущая точка восстановления (курсор): <strong>ID = <?= $currentCursor ?></strong> (0 — старт с начала выборки)<br>
        Операционный лог: <code>/local/logs/otus_autoservice_operations.log</code> |
        Лог ошибок: <code>/local/logs/otus_autoservice_exceptions.log</code>
    </p>

    <?php if ($validationError !== ''): ?>
        <div class="error-box"><?= htmlspecialcharsbx($validationError) ?></div>
    <?php endif; ?>

    <?php if ($notice !== ''): ?>
        <div class="notice"><?= htmlspecialcharsbx($notice) ?></div>
    <?php endif; ?>

    <form method="post">
        <?= bitrix_sessid_post() ?>
        <div class="row">
            <label for="batch_limit"><strong>Размер одного HTTP-пакета (от 1 до 50 товаров):</strong></label>
            <input type="number" id="batch_limit" name="batch_limit" min="1" max="50" required value="<?= htmlspecialcharsbx($inputLimitRaw) ?>">
        </div>
        <div class="row">
            <label>
                <input type="checkbox" name="save_for_agent" value="Y" checked>
                Также сохранить этот размер пакета в настройках модуля для агента на хитах
            </label>
        </div>
        <div class="row">
            <button type="submit" name="action" value="run_sync" class="btn-primary">Запустить потоковый обмен</button>
            <button type="submit" name="action" value="reset_cursor" class="btn-secondary">Сбросить курсор в начало</button>
        </div>
    </form>
</div>

<?php if ($report !== null): ?>
<div class="card">
    <h2>Отчет выполнения (источник: <?= htmlspecialcharsbx($report['trigger']) ?>)</h2>

    <?php if (!empty($report['emptyCatalog'])): ?>
        <div class="warn-box"><?= htmlspecialcharsbx((string)$report['warningMessage']) ?></div>
    <?php endif; ?>

    <p>
        Отправлено HTTP-пакетов: <strong><?= (int)$report['packetsCount'] ?></strong> (по <?= (int)$report['requestedLimit'] ?> шт., пауза <?= (int)$report['packetDelay'] ?> сек.) |
        Обработано товаров: <strong><?= (int)$report['processedCount'] ?></strong> |
        Автозакупок при нулевом остатке: <strong><?= (int)$report['autoPurchasedCount'] ?></strong> |
        Курсор: <strong><?= (int)$report['cursorBefore'] ?> &rarr; <?= (int)$report['cursorAfter'] ?></strong>
        <?= $report['cycleCompleted'] ? '(полный круг по каталогу завершен, курсор сброшен в 0)' : '' ?>
    </p>

    <?php if (!empty($report['errors'])): ?>
        <div class="error-box">
            Ошибки при обмене:<br>
            <?php foreach ($report['errors'] as $err): ?>
                <?= htmlspecialcharsbx($err) ?><br>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($report['items'])): ?>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>XML_ID</th>
                <th>Название запчасти</th>
                <th>Было шт.</th>
                <th>Ответ random.org</th>
                <th>Стало шт.</th>
                <th>Автозакупка (Смарт-процесс + Уведомление)</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($report['items'] as $row): ?>
            <tr>
                <td><?= (int)$row['productId'] ?></td>
                <td><?= htmlspecialcharsbx((string)$row['xmlId']) ?></td>
                <td><?= htmlspecialcharsbx((string)$row['name']) ?></td>
                <td><?= (float)$row['oldQuantity'] ?></td>
                <td>
                    <?php if ($row['externalQuantity'] === 0): ?>
                        <span class="badge-zero">0 (закончилась!)</span>
                    <?php else: ?>
                        <span class="badge-ok"><?= htmlspecialcharsbx((string)$row['externalQuantity']) ?></span>
                    <?php endif; ?>
                </td>
                <td><strong><?= (int)$row['finalQuantity'] ?></strong></td>
                <td>
                    <?php if (!empty($row['autoPurchased'])): ?>
                        &#10004; Создана и выполнена заявка <strong>№<?= (int)$row['purchaseRequestId'] ?></strong> (+10 шт.),
                        отправлено уведомлений закупщикам: <strong><?= (int)$row['notifiedUsersCount'] ?></strong>
                    <?php elseif (!empty($row['error'])): ?>
                        &#10006; <?= htmlspecialcharsbx((string)$row['error']) ?>
                    <?php else: ?>
                        — Не требуется
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php endif; ?>
</body>
</html>
