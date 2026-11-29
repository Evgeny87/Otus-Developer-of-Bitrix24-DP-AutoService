<?php

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Crm\ContactTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\ModuleManager;
use Otus\Autoservice\Model\CarTable;

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск разрешен только администраторам портала.');
}

foreach (array('crm', 'iblock') as $sysMod) {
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

    $brandsIblockId = (int)Option::get($ourModuleId, 'brands_iblock_id', '0');
    $modelsIblockId = (int)Option::get($ourModuleId, 'models_iblock_id', '0');
    $colorsIblockId = (int)Option::get($ourModuleId, 'colors_iblock_id', '0');

    if (
        $brandsIblockId <= 0
        || $modelsIblockId <= 0
        || $colorsIblockId <= 0
        || !IblockTable::getByPrimary($brandsIblockId)->fetch()
        || !IblockTable::getByPrimary($modelsIblockId)->fetch()
        || !IblockTable::getByPrimary($colorsIblockId)->fetch()
    ) {
        $precheckErrors[] = 'Инфоблоки-справочники гаража (Марки, Модели, Цвета) не найдены. Переустановите модуль <strong>otus.autoservice</strong>.';
    }
}

if (!empty($precheckErrors)):
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Наполнение гаража — проверка окружения</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f8; color: #222; padding: 30px; }
        .card { background: #fff; border-radius: 8px; padding: 24px; max-width: 820px; margin: 0 auto; box-shadow: 0 2px 6px rgba(0,0,0,0.08); border-left: 5px solid #d32f2f; }
        h1 { margin-top: 0; font-size: 20px; color: #b71c1c; }
        li { margin-bottom: 10px; line-height: 1.5; }
    </style>
</head>
<body>
<div class="card">
    <h1>Наполнение данных гаража остановлено (проверка предварительных условий)</h1>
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
 * Создает или находит элемент инфоблока по имени и (опционально) свойству BRAND.
 *
 * @param int $iblockId ID инфоблока.
 * @param string $name Название элемента.
 * @param array<string, mixed> $props Свойства элемента.
 * @param int|null $filterBrandId ID марки для поиска модели.
 * @return int
 */
function ensureIblockElement(int $iblockId, string $name, array $props = array(), ?int $filterBrandId = null): int
{
    if ($filterBrandId !== null && $filterBrandId > 0) {
        $res = \CIBlockElement::GetList(
            array('ID' => 'ASC'),
            array(
                'IBLOCK_ID' => $iblockId,
                '=NAME' => $name,
                '=PROPERTY_BRAND' => $filterBrandId,
            ),
            false,
            array('nTopCount' => 1),
            array('ID')
        );
        if ($row = $res->Fetch()) {
            return (int)$row['ID'];
        }
    } else {
        $row = ElementTable::getList(array(
            'select' => array('ID'),
            'filter' => array(
                '=IBLOCK_ID' => $iblockId,
                '=NAME' => $name,
            ),
            'limit' => 1,
        ))->fetch();
        if ($row) {
            return (int)$row['ID'];
        }
    }

    $el = new \CIBlockElement();
    $fields = array(
        'IBLOCK_ID' => $iblockId,
        'NAME' => $name,
        'ACTIVE' => 'Y',
    );
    if (!empty($props)) {
        $fields['PROPERTY_VALUES'] = $props;
    }

    return (int)$el->Add($fields);
}

$colorsCatalog = array(
    'Белый' => '#FFFFFF',
    'Чёрный' => '#1C1C1C',
    'Серебристый' => '#C0C0C0',
    'Серый' => '#808080',
    'Синий' => '#1E4D9B',
    'Красный' => '#C62828',
    'Зелёный' => '#2E7D32',
    'Коричневый' => '#5D4037',
);

$colorIds = array();
foreach ($colorsCatalog as $colorName => $hexCode) {
    $colorIds[$colorName] = ensureIblockElement($colorsIblockId, $colorName, array('HEX_CODE' => $hexCode));
}

$brandsAndModels = array(
    'Toyota' => array('Camry', 'RAV4', 'Land Cruiser 300', 'Corolla'),
    'BMW' => array('X5', '5 Series', '3 Series'),
    'Lada' => array('Vesta', 'Granta', 'Niva Travel'),
    'Kia' => array('Rio', 'Sportage', 'K5'),
    'Hyundai' => array('Solaris', 'Tucson', 'Santa Fe'),
    'Volkswagen' => array('Tiguan', 'Polo', 'Passat'),
);

$brandIds = array();
$modelIds = array();

foreach ($brandsAndModels as $brandName => $modelsList) {
    $bId = ensureIblockElement($brandsIblockId, $brandName);
    $brandIds[$brandName] = $bId;
    $modelIds[$brandName] = array();

    foreach ($modelsList as $modelName) {
        $mId = ensureIblockElement($modelsIblockId, $modelName, array('BRAND' => $bId), $bId);
        $modelIds[$brandName][$modelName] = $mId;
    }
}

$demoCars = array(
    // Клиент ID 1 — 4 машины
    array('CONTACT_ID' => 1, 'BRAND' => 'Toyota', 'MODEL' => 'Camry', 'COLOR' => 'Чёрный', 'YEAR' => 2021, 'PLATE' => 'А101АА116', 'MILEAGE' => 64500, 'VIN' => 'XW7BF4FK10S100001'),
    array('CONTACT_ID' => 1, 'BRAND' => 'BMW', 'MODEL' => 'X5', 'COLOR' => 'Синий', 'YEAR' => 2022, 'PLATE' => 'В202ВВ116', 'MILEAGE' => 41200, 'VIN' => 'WBAJU810909100002'),
    array('CONTACT_ID' => 1, 'BRAND' => 'Lada', 'MODEL' => 'Niva Travel', 'COLOR' => 'Зелёный', 'YEAR' => 2023, 'PLATE' => 'Е303ЕЕ116', 'MILEAGE' => 18900, 'VIN' => 'X9L212300P0100003'),
    array('CONTACT_ID' => 1, 'BRAND' => 'Toyota', 'MODEL' => 'Land Cruiser 300', 'COLOR' => 'Белый', 'YEAR' => 2024, 'PLATE' => 'К404КК116', 'MILEAGE' => 12300, 'VIN' => 'JTMAB7BJ104100004'),

    // Клиент ID 2 — 3 машины
    array('CONTACT_ID' => 2, 'BRAND' => 'Kia', 'MODEL' => 'Sportage', 'COLOR' => 'Серебристый', 'YEAR' => 2020, 'PLATE' => 'М505ММ116', 'MILEAGE' => 87400, 'VIN' => 'U5YPH81ADLL100005'),
    array('CONTACT_ID' => 2, 'BRAND' => 'Hyundai', 'MODEL' => 'Tucson', 'COLOR' => 'Серый', 'YEAR' => 2021, 'PLATE' => 'Н606НН116', 'MILEAGE' => 53100, 'VIN' => 'TMAJ3812BMJ100006'),
    array('CONTACT_ID' => 2, 'BRAND' => 'Volkswagen', 'MODEL' => 'Tiguan', 'COLOR' => 'Белый', 'YEAR' => 2019, 'PLATE' => 'О707ОО116', 'MILEAGE' => 112000, 'VIN' => 'XW8ZZZ5NZKG100007'),

    // Клиент ID 3 — 2 машины
    array('CONTACT_ID' => 3, 'BRAND' => 'BMW', 'MODEL' => '5 Series', 'COLOR' => 'Чёрный', 'YEAR' => 2020, 'PLATE' => 'Р808РР116', 'MILEAGE' => 76800, 'VIN' => 'WBAJC31050B100008'),
    array('CONTACT_ID' => 3, 'BRAND' => 'Toyota', 'MODEL' => 'RAV4', 'COLOR' => 'Красный', 'YEAR' => 2022, 'PLATE' => 'С909СС116', 'MILEAGE' => 34900, 'VIN' => 'XW7R44FV00S100009'),

    // Клиент ID 4 — 2 машины
    array('CONTACT_ID' => 4, 'BRAND' => 'Lada', 'MODEL' => 'Vesta', 'COLOR' => 'Белый', 'YEAR' => 2023, 'PLATE' => 'Т010ТТ116', 'MILEAGE' => 24500, 'VIN' => 'XTAGFL110PY100010'),
    array('CONTACT_ID' => 4, 'BRAND' => 'Kia', 'MODEL' => 'Rio', 'COLOR' => 'Коричневый', 'YEAR' => 2018, 'PLATE' => 'У111УУ116', 'MILEAGE' => 134000, 'VIN' => 'Z94C241BBJR100011'),

    // Клиент ID 5 — 1 машина
    array('CONTACT_ID' => 5, 'BRAND' => 'Hyundai', 'MODEL' => 'Solaris', 'COLOR' => 'Серебристый', 'YEAR' => 2021, 'PLATE' => 'Х212ХХ116', 'MILEAGE' => 61000, 'VIN' => 'Z94K241CBMR100012'),

    // Клиент ID 6 — 1 машина
    array('CONTACT_ID' => 6, 'BRAND' => 'Volkswagen', 'MODEL' => 'Polo', 'COLOR' => 'Синий', 'YEAR' => 2022, 'PLATE' => 'А313ВМ116', 'MILEAGE' => 39700, 'VIN' => 'XW8ZZZ61ZNG100013'),

    // Клиент ID 7 — 0 машин
);

$addedCount = 0;
$skippedCount = 0;
$errorsList = array();

foreach ($demoCars as $item) {
    $contactId = (int)$item['CONTACT_ID'];
    if (!ContactTable::getByPrimary($contactId)->fetch()) {
        $errorsList[] = 'Контакт ID=' . $contactId . ' не найден, машина ' . $item['PLATE'] . ' пропущена.';
        continue;
    }

    $existingCar = CarTable::getList(array(
        'select' => array('ID'),
        'filter' => array('=LICENSE_PLATE' => $item['PLATE']),
        'limit' => 1,
    ))->fetch();

    if ($existingCar) {
        $skippedCount++;
        continue;
    }

    $addResult = CarTable::add(array(
        'CONTACT_ID' => $contactId,
        'BRAND_ID' => $brandIds[$item['BRAND']],
        'MODEL_ID' => $modelIds[$item['BRAND']][$item['MODEL']],
        'COLOR_ID' => $colorIds[$item['COLOR']],
        'YEAR' => $item['YEAR'],
        'LICENSE_PLATE' => $item['PLATE'],
        'MILEAGE' => $item['MILEAGE'],
        'VIN' => $item['VIN'],
    ));

    if ($addResult->isSuccess()) {
        $addedCount++;
    } else {
        $errorsList[] = $item['PLATE'] . ': ' . implode('; ', $addResult->getErrorMessages());
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><title>Инициализация данных Гаража</title></head>
<body style="font-family: Arial, sans-serif; padding: 30px; background: #f4f6f8;">
<div style="background: #fff; padding: 24px; border-radius: 8px; max-width: 760px; margin: 0 auto; border-left: 5px solid #4caf50;">
    <h2 style="margin-top: 0; color: #1b5e20;">Справочники и демо-данные «Гаража» готовы</h2>
    <p>Инфоблок марок ID = <strong><?= $brandsIblockId ?></strong> | Моделей ID = <strong><?= $modelsIblockId ?></strong> | Цветов ID = <strong><?= $colorsIblockId ?></strong></p>
    <p>Добавлено автомобилей: <strong><?= $addedCount ?></strong> | Уже существовало (пропущено): <strong><?= $skippedCount ?></strong></p>
    <?php if (!empty($errorsList)): ?>
        <div style="background: #ffebee; color: #b71c1c; padding: 12px; border-radius: 4px; margin-top: 12px;">
            <strong>Предупреждения:</strong>
            <ul>
                <?php foreach ($errorsList as $errText): ?>
                    <li><?= htmlspecialcharsbx($errText) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
