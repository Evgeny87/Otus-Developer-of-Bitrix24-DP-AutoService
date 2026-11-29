<?php

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\ModuleManager;
use Bitrix\Rest\APAuth\PasswordTable;
use Otus\Autoservice\Model\CarTable;

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: пульт управления доступен только администраторам портала.');
}

$moduleId = 'otus.autoservice';
$isModuleInstalled = ModuleManager::isModuleInstalled($moduleId) && Loader::includeModule($moduleId);

$carsCount = 0;
$tableExists = false;
if ($isModuleInstalled) {
    $connection = Application::getConnection();
    $tableExists = $connection->isTableExists(CarTable::getTableName());
    if ($tableExists) {
        $carsCount = CarTable::getCount();
    }
}

$webhooksCount = 0;
if (Loader::includeModule('rest')) {
    $webhooksCount = PasswordTable::getCount(array(
        '%=TITLE' => '[OTUS Автосервис]%',
    ));
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Пульт развёртывания проекта — OTUS Автосервис</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: #f0f2f5; color: #1f2937; margin: 0; padding: 30px 16px; }
        .container { max-width: 920px; margin: 0 auto; }
        .header { background: #1e293b; color: #fff; padding: 24px 28px; border-radius: 10px 10px 0 0; }
        .header h1 { margin: 0 0 6px; font-size: 22px; }
        .header p { margin: 0; color: #94a3b8; font-size: 14px; }
        .status-bar { display: flex; gap: 12px; flex-wrap: wrap; background: #fff; padding: 14px 28px; border-bottom: 1px solid #e5e7eb; font-size: 13px; }
        .pill { padding: 4px 10px; border-radius: 999px; font-weight: 600; }
        .pill-ok { background: #dcfce7; color: #166534; }
        .pill-wait { background: #fef3c7; color: #92400e; }
        .steps { background: #fff; padding: 24px 28px; border-radius: 0 0 10px 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.06); }
        .step { display: flex; justify-content: space-between; align-items: center; gap: 20px; padding: 18px; border: 1px solid #e5e7eb; border-radius: 8px; margin-bottom: 14px; }
        .step:last-child { margin-bottom: 0; }
        .step-num { display: inline-block; width: 26px; height: 26px; line-height: 26px; text-align: center; border-radius: 50%; background: #2563eb; color: #fff; font-weight: 700; font-size: 13px; margin-right: 8px; }
        .step-num--manual { background: #475569; }
        .step-title { font-size: 16px; font-weight: 700; margin: 0 0 6px; }
        .step-desc { margin: 0; font-size: 13px; color: #4b5563; line-height: 1.45; }
        .step-url { display: inline-block; margin-top: 6px; font-family: Consolas, monospace; font-size: 12px; color: #6b7280; }
        .btn { display: inline-block; white-space: nowrap; padding: 10px 18px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 14px; background: #2563eb; color: #fff; }
        .btn:hover { background: #1d4ed8; }
        .btn-secondary { background: #475569; }
        .btn-secondary:hover { background: #334155; }
    </style>
</head>

<body>
<div class="container">
    <div class="header">
        <h1>Пульт управления развёртыванием: «Автосервис (OTUS)»</h1>
        <p>Портативный центр инициализации проекта (работает на любом домене после переноса)</p>
    </div>

    <div class="status-bar">
        <span class="pill <?= $isModuleInstalled ? 'pill-ok' : 'pill-wait' ?>">
            Модуль otus.autoservice: <?= $isModuleInstalled ? 'Установлен' : 'Не установлен' ?>
        </span>
        <span class="pill <?= $tableExists ? 'pill-ok' : 'pill-wait' ?>">
            БД Гаража: <?= $tableExists ? ('Создана (' . $carsCount . ' авто)') : 'Ожидает установки' ?>
        </span>
        <span class="pill <?= $webhooksCount >= 7 ? 'pill-ok' : 'pill-wait' ?>">
            REST-вебхуки: <?= $webhooksCount ?> / 7
        </span>
    </div>

    <div class="steps">
        <div class="step">
            <div>
                <h2 class="step-title"><span class="step-num">1</span>Первичная инициализация CRM и каталога</h2>
                <p class="step-desc">
                    Разворачивает оргструктуру автосервиса (отделы, руководителей, сотрудников и проверяющего админа),
                    настраивает воронки сделок, смарт-процесс закупок, ролевые права доступа и наполняет каталог запчастями.
                </p>
                <span class="step-url">/local/tools/diplom_init/start.php</span>
            </div>
            <a href="/local/tools/diplom_init/start.php" target="_blank" class="btn">Запустить Шаг 1</a>
        </div>

        <div class="step">
            <div>
                <h2 class="step-title"><span class="step-num">2</span>Установка модуля <code>otus.autoservice</code></h2>
                <p class="step-desc">
                    Устанавливает модуль в административной панели: создаёт таблицу автомобилей <code>b_otus_autoservice_car</code>,
                    справочники марок/моделей/цветов, пользовательское поле сделки, компонент вкладки «Гараж», события CRM и REST API.
                </p>
                <span class="step-url">/bitrix/admin/partner_modules.php?lang=ru</span>
            </div>
            <a href="/bitrix/admin/partner_modules.php?lang=ru" target="_blank" class="btn">Открыть модули</a>
        </div>

        <div class="step">
            <div>
                <h2 class="step-title"><span class="step-num">3</span>Финальная сборка БП, данных гаража и вебхуков</h2>
                <p class="step-desc">
                    Собирает бизнес-процесс согласования закупок на кастомных активити, наполняет справочники и 13 демо-автомобилей
                    по клиентам, а также создаёт 7 входящих REST-вебхуков с предзаполненными тестовыми параметрами.
                </p>
                <span class="step-url">/local/tools/diplom_init/finish.php</span>
            </div>
            <a href="/local/tools/diplom_init/finish.php" target="_blank" class="btn">Запустить Шаг 3</a>
        </div>

        <div class="step">
            <div>
                <h2 class="step-title"><span class="step-num step-num--manual">4</span>Ручной запуск синхронизации склада (сервисный инструмент)</h2>
                <p class="step-desc">
                    Внепланово запускает обмен остатками запчастей с внешним API (<code>random.org</code>) без ожидания суточного
                    агента и при обнулении позиций автоматически запускает процесс закупки.
                </p>
                <span class="step-url">/local/tools/diplom_init/sync_stock_manual.php</span>
            </div>
            <a href="/local/tools/diplom_init/sync_stock_manual.php" target="_blank" class="btn btn-secondary">Запустить тест склада</a>
        </div>
    </div>
</div>
</body>
</html>
