<?php

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\UserTable;
use Bitrix\Rest\APAuth\PasswordTable;
use Bitrix\Rest\APAuth\PermissionTable;
use Bitrix\Rest\Preset\IntegrationTable;
use Otus\Autoservice\Model\CarTable;
use Otus\Autoservice\Rest\GarageRestService;

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск разрешен только администраторам портала.');
}

// =========================================================================
// НАСТРОЙКА ВЛАДЕЛЬЦА ВЕБХУКОВ В ОДНОМ МЕСТЕ:
// 1 = Разработчик (USER_ID = 1)
// 2 = Преподаватель (проверяющий администратор портала — по умолчанию)
// Если задано в настройках модуля (options.php), берется оттуда, иначе из константы ниже.
// =========================================================================
$defaultOwnerMode = 2;

foreach (array('rest', 'iblock', 'crm') as $sysMod) {
    if (!Loader::includeModule($sysMod)) {
        die('Ошибка окружения: не удалось подключить обязательный модуль «' . htmlspecialcharsbx($sysMod) . '».');
    }
}

$ourModuleId = 'otus.autoservice';
$precheckErrors = array();

if (!ModuleManager::isModuleInstalled($ourModuleId) || !Loader::includeModule($ourModuleId)) {
    $precheckErrors[] = 'Модуль <strong>otus.autoservice</strong> еще не установлен. Сначала установите его в админке (/bitrix/admin/partner_modules.php?lang=ru).';
} else {
    $connection = Application::getConnection();
    if (!$connection->isTableExists(CarTable::getTableName())) {
        $precheckErrors[] = 'Таблица БД <code>' . htmlspecialcharsbx(CarTable::getTableName()) . '</code> не найдена. Переустановите модуль <strong>otus.autoservice</strong>.';
    }

    \Bitrix\Main\Data\Cache::clearCache(true, '/rest/scope/');
    $description = GarageRestService::onRestServiceBuildDescription();
    if (!isset($description[GarageRestService::SCOPE])) {
        $precheckErrors[] = 'REST-скоуп <code>' . htmlspecialcharsbx(GarageRestService::SCOPE) . '</code> еще не зарегистрирован в ядре.';
    }
}

if (!empty($precheckErrors)):
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Создание REST-вебхуков — проверка окружения</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f8; color: #222; padding: 30px; }
        .card { background: #fff; border-radius: 8px; padding: 24px; max-width: 820px; margin: 0 auto; box-shadow: 0 2px 6px rgba(0,0,0,0.08); border-left: 5px solid #d32f2f; }
        h1 { margin-top: 0; font-size: 20px; color: #b71c1c; }
        li { margin-bottom: 10px; line-height: 1.5; }
    </style>
</head>
<body>
<div class="card">
    <h1>Генерация REST-вебхуков остановлена (проверка предварительных условий)</h1>
    <ul>
        <?php foreach ($precheckErrors as $err): ?>
            <li><?= $err ?></li>
        <?php endforeach; ?>
    </ul>
</div>
</body>
</html>
<?php
    exit;
endif;

/**
 * Определяет ID пользователя-владельца входящих вебхуков согласно выбранному режиму (1 или 2).
 *
 * @param int $mode Режим (1 — разработчик USER_ID=1, 2 — проверяющий преподаватель).
 * @return array{id: int, label: string}
 */
function resolveWebhookOwnerUser(int $mode): array
{
    if ($mode === 1) {
        $devUser = UserTable::getList(array(
            'select' => array('ID', 'LOGIN', 'NAME', 'LAST_NAME'),
            'filter' => array('=ID' => 1, '=ACTIVE' => 'Y'),
            'limit' => 1,
        ))->fetch();

        if ($devUser) {
            $fullName = trim((string)$devUser['LAST_NAME'] . ' ' . (string)$devUser['NAME']);
            return array(
                'id' => (int)$devUser['ID'],
                'label' => 'Разработчик: ' . ($fullName !== '' ? $fullName : $devUser['LOGIN']) . ' (ID=' . $devUser['ID'] . ')',
            );
        }
    }

    // Режим 2: ищем учетку проверяющего преподавателя (созданную в init_crm.php или из credentials.txt)
    $teacherLogin = '';
    $credFile = Application::getDocumentRoot() . '/local/tools/credentials.txt';
    if (file_exists($credFile)) {
        $content = (string)file_get_contents($credFile);
        if (preg_match('/Логин:\s*([^\s\r\n]+)/u', $content, $m)) {
            $teacherLogin = trim($m[1]);
        }
    }

    if ($teacherLogin !== '') {
        $teacherByLogin = UserTable::getList(array(
            'select' => array('ID', 'LOGIN', 'NAME', 'LAST_NAME'),
            'filter' => array('=LOGIN' => $teacherLogin, '=ACTIVE' => 'Y'),
            'limit' => 1,
        ))->fetch();

        if ($teacherByLogin) {
            $fullName = trim((string)$teacherByLogin['LAST_NAME'] . ' ' . (string)$teacherByLogin['NAME']);
            return array(
                'id' => (int)$teacherByLogin['ID'],
                'label' => 'Преподаватель: ' . ($fullName !== '' ? $fullName : $teacherByLogin['LOGIN']) . ' (ID=' . $teacherByLogin['ID'] . ')',
            );
        }
    }

    // Резервный поиск другого активного администратора (кроме ID=1)
    $adminRes = \CUser::GetList(
        'ID',
        'ASC',
        array('GROUPS_ID' => array(1), 'ACTIVE' => 'Y', '!ID' => 1),
        array('FIELDS' => array('ID', 'LOGIN', 'NAME', 'LAST_NAME'))
    );
    if ($adm = $adminRes->Fetch()) {
        $fullName = trim((string)$adm['LAST_NAME'] . ' ' . (string)$adm['NAME']);
        return array(
            'id' => (int)$adm['ID'],
            'label' => 'Преподаватель (Админ): ' . ($fullName !== '' ? $fullName : $adm['LOGIN']) . ' (ID=' . $adm['ID'] . ')',
        );
    }

    return array(
        'id' => 1,
        'label' => 'Администратор по умолчанию (ID=1)',
    );
}

$savedMode = (int)Option::get($ourModuleId, 'rest_webhook_owner_mode', (string)$defaultOwnerMode);
$ownerMode = ($savedMode === 1 || $savedMode === 2) ? $savedMode : $defaultOwnerMode;
$ownerInfo = resolveWebhookOwnerUser($ownerMode);
$ownerUserId = (int)$ownerInfo['id'];

// Получаем актуальные ID из справочников и базы для предзаполненных тестовых полей
$brandsIblockId = (int)Option::get($ourModuleId, 'brands_iblock_id', '0');
$modelsIblockId = (int)Option::get($ourModuleId, 'models_iblock_id', '0');
$colorsIblockId = (int)Option::get($ourModuleId, 'colors_iblock_id', '0');

$sampleBrandRow = \Bitrix\Iblock\ElementTable::getList(array(
    'select' => array('ID'),
    'filter' => array('=IBLOCK_ID' => $brandsIblockId, '=ACTIVE' => 'Y'),
    'order' => array('ID' => 'ASC'),
    'limit' => 1,
))->fetch();
$sampleBrandId = $sampleBrandRow ? (int)$sampleBrandRow['ID'] : 1;

$sampleModelRes = \CIBlockElement::GetList(
    array('ID' => 'ASC'),
    array('IBLOCK_ID' => $modelsIblockId, '=PROPERTY_BRAND' => $sampleBrandId, 'ACTIVE' => 'Y'),
    false,
    array('nTopCount' => 1),
    array('ID')
);
$sampleModelRow = $sampleModelRes->Fetch();
$sampleModelId = $sampleModelRow ? (int)$sampleModelRow['ID'] : 1;

$sampleColorRow = \Bitrix\Iblock\ElementTable::getList(array(
    'select' => array('ID'),
    'filter' => array('=IBLOCK_ID' => $colorsIblockId, '=ACTIVE' => 'Y'),
    'order' => array('ID' => 'ASC'),
    'limit' => 1,
))->fetch();
$sampleColorId = $sampleColorRow ? (int)$sampleColorRow['ID'] : 1;

$firstCarRow = CarTable::getList(array(
    'select' => array('ID', 'LICENSE_PLATE', 'MILEAGE'),
    'order' => array('ID' => 'ASC'),
    'limit' => 1,
))->fetch();
$sampleCarId = $firstCarRow ? (int)$firstCarRow['ID'] : 1;
$samplePlate = $firstCarRow ? (string)$firstCarRow['LICENSE_PLATE'] : 'А101АА116';
$sampleNextMileage = $firstCarRow ? ((int)$firstCarRow['MILEAGE'] + 500) : 70000;

$lastCarRow = CarTable::getList(array(
    'select' => array('ID'),
    'order' => array('ID' => 'DESC'),
    'limit' => 1,
))->fetch();
$sampleDeleteCarId = $lastCarRow ? (int)$lastCarRow['ID'] : 13;

// Описание 7 входящих вебхуков с предзаполненными тестовыми полями и единственным правом otus.autoservice
$webhooksBlueprint = array(
    array(
        'title' => '[OTUS Автосервис] 1. Добавление авто (car.add)',
        'comment' => 'CRUD (Create): добавление автомобиля клиента с валидацией.',
        'method' => 'otus.autoservice.car.add',
        'query' => http_build_query(array(
            'FIELDS' => array(
                'CONTACT_ID' => 7,
                'BRAND_ID' => $sampleBrandId,
                'MODEL_ID' => $sampleModelId,
                'COLOR_ID' => $sampleColorId,
                'YEAR' => 2023,
                'LICENSE_PLATE' => 'Х999ХХ116',
                'MILEAGE' => 15000,
                'VIN' => 'XW7BF4FK10S999999',
            ),
        )),
    ),
    array(
        'title' => '[OTUS Автосервис] 2. Поиск авто по номеру/VIN/ID (car.get)',
        'comment' => 'CRUD (Read One): поиск карточки автомобиля по гос. номеру, VIN или ID.',
        'method' => 'otus.autoservice.car.get',
        'query' => http_build_query(array(
            'ID' => '',
            'LICENSE_PLATE' => $samplePlate,
            'VIN' => '',
        )),
    ),
    array(
        'title' => '[OTUS Автосервис] 3. Список авто клиента (car.list)',
        'comment' => 'CRUD (Read List): получение всех автомобилей клиента с фильтрацией.',
        'method' => 'otus.autoservice.car.list',
        'query' => http_build_query(array(
            'FILTER' => array(
                'CONTACT_ID' => 1,
                'LICENSE_PLATE' => '',
                'BRAND_ID' => '',
            ),
        )),
    ),
    array(
        'title' => '[OTUS Автосервис] 4. Обновление данных авто (car.update)',
        'comment' => 'CRUD (Update): обновление пробега, цвета или гос. номера автомобиля по ID.',
        'method' => 'otus.autoservice.car.update',
        'query' => http_build_query(array(
            'ID' => $sampleCarId,
            'FIELDS' => array(
                'MILEAGE' => $sampleNextMileage,
                'COLOR_ID' => $sampleColorId,
                'LICENSE_PLATE' => $samplePlate,
            ),
        )),
    ),
    array(
        'title' => '[OTUS Автосервис] 5. Удаление авто (car.delete)',
        'comment' => 'CRUD (Delete): удаление автомобиля (с защитой от активных сделок).',
        'method' => 'otus.autoservice.car.delete',
        'query' => http_build_query(array(
            'ID' => $sampleDeleteCarId,
        )),
    ),
    array(
        'title' => '[OTUS Автосервис] 6. Проверка заказ-нарядов по авто (car.deals)',
        'comment' => 'Бизнес-метод: проверка открытых сделок и истории ремонтов автомобиля.',
        'method' => 'otus.autoservice.car.deals',
        'query' => http_build_query(array(
            'CAR_ID' => $sampleCarId,
            'LICENSE_PLATE' => '',
            'ONLY_ACTIVE' => 'N',
        )),
    ),
    array(
        'title' => '[OTUS Автосервис] 7. Справочники марок, моделей и цветов (dictionaries.get)',
        'comment' => 'Справочный метод: актуальные ID марок, моделей и цветов для внешних систем.',
        'method' => 'otus.autoservice.dictionaries.get',
        'query' => http_build_query(array(
            'BRAND_ID' => $sampleBrandId,
        )),
    ),
);

$request = Context::getCurrent()->getRequest();
$server = Context::getCurrent()->getServer();
$protocol = $request->isHttps() ? 'https' : 'http';
$host = (string)$server->getHttpHost();
$basePortalUrl = $protocol . '://' . $host;

$createdReport = array();

foreach ($webhooksBlueprint as $spec) {
    $existingHook = PasswordTable::getList(array(
        'select' => array('ID', 'PASSWORD', 'USER_ID'),
        'filter' => array('=TITLE' => $spec['title']),
        'limit' => 1,
    ))->fetch();

    $optionsPayload = array(
        'METHOD' => $spec['method'],
        'QUERY' => $spec['query'],
    );

    if ($existingHook) {
        $hookId = (int)$existingHook['ID'];
        $passwordToken = (string)$existingHook['PASSWORD'];

        PasswordTable::update($hookId, array(
            'USER_ID' => $ownerUserId,
            'ACTIVE' => 'Y',
            'COMMENT' => $spec['comment'],
            'OPTIONS' => $optionsPayload,
        ));
        $actionLabel = 'ОБНОВЛЕН';
    } else {
        $passwordToken = PasswordTable::generatePassword();
        $addHookRes = PasswordTable::add(array(
            'USER_ID' => $ownerUserId,
            'PASSWORD' => $passwordToken,
            'ACTIVE' => 'Y',
            'TITLE' => $spec['title'],
            'COMMENT' => $spec['comment'],
            'DATE_CREATE' => new \Bitrix\Main\Type\DateTime(),
            'OPTIONS' => $optionsPayload,
        ));

        $hookId = $addHookRes->isSuccess() ? (int)$addHookRes->getId() : 0;
        $actionLabel = $hookId > 0 ? 'СОЗДАН' : 'ОШИБКА';
    }

    if ($hookId > 0) {
        // Очищаем старые права вебхука и назначаем СТРОГО один скоуп otus.autoservice (без crm)
        $oldPerms = PermissionTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=PASSWORD_ID' => $hookId),
        ));
        while ($permRow = $oldPerms->fetch()) {
            PermissionTable::delete((int)$permRow['ID']);
        }

        PermissionTable::add(array(
            'PASSWORD_ID' => $hookId,
            'PERM' => GarageRestService::SCOPE,
        ));

        // Формируем массив ITEMS для «Генератора запросов» в DevOps (/devops/edit/in-hook/<ID>/)
        $queryItems = array();
        $decodedPairs = explode('&', rawurldecode($spec['query']));
        foreach ($decodedPairs as $pair) {
            if ($pair === '') {
                continue;
            }
            $parts = explode('=', $pair, 2);
            $queryItems[] = array(
                'title' => $parts[0],
                'value' => $parts[1] ?? '',
            );
        }

        $integrationQuery = array(
            'params' => array(
                'METHOD' => $spec['method'],
                'ITEMS' => $queryItems,
            ),
        );

        $existingIntegration = IntegrationTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=PASSWORD_ID' => $hookId),
            'limit' => 1,
        ))->fetch();

        $integrationFields = array(
            'USER_ID' => $ownerUserId,
            'ELEMENT_CODE' => 'in-hook',
            'TITLE' => $spec['title'],
            'PASSWORD_ID' => $hookId,
            'SCOPE' => array(GarageRestService::SCOPE),
            'QUERY' => $integrationQuery,
        );

        if ($existingIntegration) {
            $integrationId = (int)$existingIntegration['ID'];
            IntegrationTable::update($integrationId, $integrationFields);
        } else {
            $addIntRes = IntegrationTable::add($integrationFields);
            $integrationId = $addIntRes->isSuccess() ? (int)$addIntRes->getId() : $hookId;
        }
    }

    $fullCallUrl = $basePortalUrl . '/rest/' . $ownerUserId . '/' . $passwordToken . '/' . $spec['method'] . '.json?' . $spec['query'];

    $createdReport[] = array(
        'id' => $hookId,
        'status' => $actionLabel,
        'title' => $spec['title'],
        'method' => $spec['method'],
        'edit_url' => '/devops/edit/in-hook/' . ($integrationId ?? $hookId) . '/',
        'call_url' => $fullCallUrl,
    );
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>7 входящих REST-вебхуков Автосервиса</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f8; color: #222; padding: 24px; }
        .wrap { max-width: 1120px; margin: 0 auto; background: #fff; padding: 24px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); }
        h1 { margin-top: 0; font-size: 20px; color: #1b5e20; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 13px; }
        th, td { border: 1px solid #dce1e6; padding: 10px; text-align: left; vertical-align: top; }
        th { background: #eef3f7; }
        code { word-break: break-all; background: #f7f9fa; padding: 2px 5px; border-radius: 3px; display: block; margin-top: 4px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; background: #e8f5e9; color: #2e7d32; font-weight: bold; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>7 входящих REST-вебхуков созданы (Скоуп: <code><?= htmlspecialcharsbx(GarageRestService::SCOPE) ?></code>)</h1>
    <p>Активный владелец вебхуков (режим <strong><?= $ownerMode ?></strong>): <strong><?= htmlspecialcharsbx($ownerInfo['label']) ?></strong></p>
    <p>Права доступа каждого вебхука: <strong>только <code>otus.autoservice</code></strong> (без доступа к CRM).</p>
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Статус</th>
                <th>Название в DevOps</th>
                <th>Предзаполненный тестовый URL</th>
                <th>Управление</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($createdReport as $item): ?>
                <tr>
                    <td><strong><?= (int)$item['id'] ?></strong></td>
                    <td><span class="badge"><?= htmlspecialcharsbx($item['status']) ?></span></td>
                    <td><?= htmlspecialcharsbx($item['title']) ?></td>
                    <td><code><?= htmlspecialcharsbx($item['call_url']) ?></code></td>
                    <td><a href="<?= htmlspecialcharsbx($item['edit_url']) ?>" target="_blank">Открыть в DevOps</a></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
</body>
</html>
