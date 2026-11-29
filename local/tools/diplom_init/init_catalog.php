<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    define('NO_KEEP_STATISTIC', true);
    define('NOT_CHECK_PERMISSIONS', true);
    define('BX_NO_ACCELERATOR_RESET', true);
    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
}

use Bitrix\Catalog\CatalogIblockTable;
use Bitrix\Catalog\Model\Price;
use Bitrix\Catalog\Model\Product;
use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Loader;

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск скрипта разрешен только администраторам.');
}

if (!Loader::includeModule('iblock') || !Loader::includeModule('catalog') || !Loader::includeModule('crm')) {
    die('Ошибка: не удалось подключить модули iblock, catalog, crm.');
}

echo "<pre>\n";
echo "=========================================================\n";
echo " НАПОЛНЕНИЕ КАТАЛОГА ЗАПЧАСТЕЙ (100 ПОЗИЦИЙ С РАЗДЕЛАМИ)\n";
echo "=========================================================\n\n";

/**
 * Находит ID основного товарного каталога CRM через D7 ORM.
 *
 * @return int ID инфоблока каталога или 0.
 */
function resolveCrmCatalogIblockId(): int
{
    // Сначала пробуем получить штатный каталог CRM через CCrmCatalog
    if (class_exists('\CCrmCatalog')) {
        $defaultId = (int)\CCrmCatalog::EnsureDefaultExists();
        if ($defaultId > 0) {
            return $defaultId;
        }
    }

    // Резервный поиск через D7 CatalogIblockTable
    $catalogRow = CatalogIblockTable::getList(array(
        'select' => array('IBLOCK_ID'),
        'filter' => array('=PRODUCT_IBLOCK_ID' => 0),
        'order' => array('IBLOCK_ID' => 'ASC'),
        'limit' => 1,
    ))->fetch();

    return $catalogRow ? (int)$catalogRow['IBLOCK_ID'] : 0;
}

/**
 * Создает или находит раздел каталога по символьному коду.
 *
 * @param int $iblockId ID инфоблока каталога.
 * @param string $name Название раздела.
 * @param string $code Символьный код раздела.
 * @param int $parentId ID родительского раздела (0 для корня).
 * @return int ID раздела.
 */
function ensureCatalogSection(int $iblockId, string $name, string $code, int $parentId = 0): int
{
    $existing = SectionTable::getList(array(
        'select' => array('ID', 'NAME'),
        'filter' => array(
            '=IBLOCK_ID' => $iblockId,
            '=CODE' => $code,
        ),
        'limit' => 1,
    ))->fetch();

    $sectionManager = new \CIBlockSection();

    if ($existing) {
        $sectionId = (int)$existing['ID'];
        if ($existing['NAME'] !== $name) {
            $sectionManager->Update($sectionId, array('NAME' => $name));
        }

        return $sectionId;
    }

    $newId = (int)$sectionManager->Add(array(
        'IBLOCK_ID' => $iblockId,
        'NAME' => $name,
        'CODE' => $code,
        'IBLOCK_SECTION_ID' => $parentId > 0 ? $parentId : false,
        'ACTIVE' => 'Y',
    ));

    if ($newId <= 0) {
        throw new \RuntimeException($sectionManager->LAST_ERROR ?: "Ошибка создания раздела '{$name}'");
    }

    return $newId;
}

/**
 * Возвращает справочник из 10 категорий по 10 запчастей (итого 100 уникальных позиций).
 *
 * @return array
 */
function getAutoPartsDataset(): array
{
    return array(
        'engine' => array(
            'TITLE' => 'Двигатель и система смазки',
            'ITEMS' => array(
                array('Комплект ремня ГРМ с роликами', 6800),
                array('Цепь привода ГРМ усиленная', 8400),
                array('Прокладка клапанной крышки', 1250),
                array('Прокладка головки блока цилиндров (ГБЦ)', 2900),
                array('Сальник коленвала передний', 650),
                array('Масляный насос двигателя', 7500),
                array('Гидрокомпенсатор клапана (комплект 8 шт.)', 4200),
                array('Опора двигателя правая гидравлическая', 5100),
                array('Шкив коленвала демпферный', 4900),
                array('Поддон картера двигателя стальной', 3800),
            ),
        ),
        'brakes' => array(
            'TITLE' => 'Тормозная система',
            'ITEMS' => array(
                array('Колодки тормозные передние дисковые (комплект)', 2400),
                array('Колодки тормозные задние дисковые (комплект)', 1950),
                array('Диск тормозной передний вентилируемый', 3600),
                array('Диск тормозной задний', 2700),
                array('Суппорт тормозной передний левый', 6900),
                array('Ремкомплект направляющих тормозного суппорта', 850),
                array('Шланг тормозной передний армированный', 1100),
                array('Главный тормозной цилиндр', 5400),
                array('Трос стояночного тормоза (ручника)', 1450),
                array('Датчик износа тормозных колодок', 750),
            ),
        ),
        'suspension' => array(
            'TITLE' => 'Подвеска и рулевое управление',
            'ITEMS' => array(
                array('Амортизатор передний газомасляный', 5200),
                array('Амортизатор задний газомасляный', 3900),
                array('Рычаг передней подвески нижний в сборе', 4800),
                array('Шаровая опора переднего рычага', 1350),
                array('Стойка стабилизатора переднего', 1150),
                array('Втулка стабилизатора полиуретановая', 480),
                array('Ступичный подшипник передний с магнитным кольцом', 2850),
                array('Рулевой наконечник правый', 1200),
                array('Рулевая тяга с пыльником', 1550),
                array('Пружина подвески передняя усиленная', 3100),
            ),
        ),
        'filters' => array(
            'TITLE' => 'Фильтры и расходники',
            'ITEMS' => array(
                array('Фильтр масляный двигателя корпусной', 620),
                array('Фильтр воздушный двигателя панельный', 890),
                array('Фильтр салонный угольный антибактериальный', 950),
                array('Фильтр топливный тонкой очистки', 1400),
                array('Фильтр автоматической коробки передач (АКПП)', 2300),
                array('Щетка стеклоочистителя бескаркасная 600 мм', 780),
                array('Щетка стеклоочистителя бескаркасная 450 мм', 650),
                array('Кольцо уплотнительное сливной пробки поддона', 90),
                array('Ремень поликлиновой привода агрегатов 6PK1880', 1150),
                array('Ролик натяжителя приводного ремня', 1750),
            ),
        ),
        'electrics' => array(
            'TITLE' => 'Электрика и зажигание',
            'ITEMS' => array(
                array('Свеча зажигания иридиевая (1 шт.)', 1100),
                array('Катушка зажигания индивидуальная', 3200),
                array('Комплект высоковольтных проводов зажигания', 2100),
                array('Датчик массового расхода воздуха (ДМРВ)', 5800),
                array('Датчик положения коленчатого вала', 1650),
                array('Датчик кислорода (лямбда-зонд верхний)', 4400),
                array('Генератор 12В 110А восстановленный', 11500),
                array('Стартер редукторный 1.4 кВт', 8900),
                array('Аккумулятор автомобильный 60 Ач обратная полярность', 7400),
                array('Датчик антиблокировочной системы (ABS) передний', 1850),
            ),
        ),
        'cooling' => array(
            'TITLE' => 'Система охлаждения и отопления',
            'ITEMS' => array(
                array('Радиатор охлаждения двигателя алюминиевый', 6700),
                array('Насос водяной (помпа) с прокладкой', 2950),
                array('Термостат в корпусе с датчиком температуры', 2450),
                array('Патрубок радиатора верхний силиконовый', 1100),
                array('Бачок расширительный системы охлаждения', 1600),
                array('Крышка расширительного бачка с клапаном 1.4 бар', 450),
                array('Вентилятор охлаждения радиатора в сборе с кожухом', 7200),
                array('Радиатор отопителя салона (печки)', 3400),
                array('Датчик температуры охлаждающей жидкости', 790),
                array('Радиатор кондиционера (конденсор)', 6100),
            ),
        ),
        'transmission' => array(
            'TITLE' => 'Трансмиссия и сцепление',
            'ITEMS' => array(
                array('Комплект сцепления (корзина, диск, выжимной)', 9800),
                array('Цилиндр сцепления главный', 2750),
                array('Цилиндр сцепления рабочий', 1900),
                array('ШРУС наружный с пыльником и смазкой', 3300),
                array('ШРУС внутренний трипоидный', 3950),
                array('Пыльник ШРУСа термопластовый комплект', 820),
                array('Сальник приводного вала правый', 590),
                array('Подвесной подшипник карданного вала', 2600),
                array('Крестовина карданного вала с тавотницей', 1250),
                array('Подушка (опора) коробки передач', 2200),
            ),
        ),
        'exhaust' => array(
            'TITLE' => 'Выхлопная система',
            'ITEMS' => array(
                array('Гофра глушителя трехслойная 50х200 мм', 1350),
                array('Резонатор выхлопной системы алюминизированный', 4500),
                array('Глушитель основной задняя часть', 5600),
                array('Прокладка приемной трубы (кольцо графитовое)', 380),
                array('Подвес глушителя резиновый усиленный', 290),
                array('Хомут выхлопной системы 55 мм', 420),
                array('Пламегаситель коллекторный нержавеющий', 3700),
                array('Шпилька выпускного коллектора с медной гайкой', 240),
                array('Прокладка выпускного коллектора металлическая', 950),
                array('Термоэкран выхлопной системы алюминиевый', 1500),
            ),
        ),
        'body' => array(
            'TITLE' => 'Кузовные детали и оптика',
            'ITEMS' => array(
                array('Фара передняя левая галоген/линза', 11200),
                array('Фара передняя правая галоген/линза', 11200),
                array('Фонарь задний внешний левый светодиодный', 6400),
                array('Фонарь задний внешний правый светодиодный', 6400),
                array('Противотуманная фара (ПТФ) универсальная', 1950),
                array('Лампа автомобильная H7 12V 55W +130%', 890),
                array('Бампер передний под покраску грунтованный', 8500),
                array('Подкрылок передний левый пластиковый', 1450),
                array('Зеркало боковое правое с электроприводом и обогревом', 4700),
                array('Амортизатор (упор) крышки багажника газовый', 980),
            ),
        ),
        'fluids' => array(
            'TITLE' => 'Технические жидкости и автохимия',
            'ITEMS' => array(
                array('Масло моторное синтетическое 5W-30 (4 л)', 3600),
                array('Масло моторное синтетическое 5W-40 (4 л)', 3450),
                array('Масло моторное синтетическое 5W-30 (1 л доливка)', 1050),
                array('Масло трансмиссионное ATF Dexron VI (4 л)', 4100),
                array('Масло трансмиссионное механическое 75W-90 GL-4/5 (1 л)', 1150),
                array('Антифриз концентрат G12++ красный (1.5 л)', 980),
                array('Антифриз готовый G12+ красный -40C (5 кг)', 1250),
                array('Жидкость тормозная DOT-4 Class 6 (1 л)', 790),
                array('Жидкость гидроусилителя руля (ГУР) зеленая (1 л)', 1100),
                array('Очиститель тормозов и деталей аэрозоль (500 мл)', 450),
            ),
        ),
    );
}

$catalogIblockId = resolveCrmCatalogIblockId();
if ($catalogIblockId <= 0) {
    die("Ошибка: не удалось найти товарный каталог CRM.\n</pre>");
}

echo "✔ Найден товарный каталог CRM (IBLOCK_ID: {$catalogIblockId}).\n\n";

try {
    // 1. Создаем корневой раздел "Автозапчасти"
    $rootSectionId = ensureCatalogSection($catalogIblockId, 'Автозапчасти', 'otus_auto_parts', 0);
    echo "✔ Корневой раздел 'Автозапчасти' готов (ID: {$rootSectionId}).\n\n";

    // Получаем базовый тип цены
    $basePriceType = \CCatalogGroup::GetBaseGroup();
    $basePriceGroupId = $basePriceType ? (int)$basePriceType['ID'] : 1;

    $dataset = getAutoPartsDataset();
    $elManager = new \CIBlockElement();

    $counter = 0;
    $createdCount = 0;
    $updatedCount = 0;

    foreach ($dataset as $sectionCode => $sectionData) {
        $subSectionId = ensureCatalogSection(
            $catalogIblockId,
            $sectionData['TITLE'],
            'otus_part_' . $sectionCode,
            $rootSectionId
        );
        echo "--- Раздел: {$sectionData['TITLE']} (ID: {$subSectionId}) ---\n";

        foreach ($sectionData['ITEMS'] as $itemTuple) {
            $counter++;
            $itemName = (string)reset($itemTuple);
            $itemPrice = (float)end($itemTuple);
            $xmlId = sprintf('OTUS_PART_%03d', $counter);
            $elementCode = 'otus-part-' . sprintf('%03d', $counter);

            // Стартовый остаток: у каждой 10-й запчасти ставим 0 для проверки автозакупки, у остальных 2..6
            $initialQuantity = ($counter % 10 === 0) ? 0 : (($counter % 5) + 2);

            // Проверяем наличие товара по уникальному XML_ID через D7 ElementTable
            $existingElement = ElementTable::getList(array(
                'select' => array('ID', 'NAME'),
                'filter' => array(
                    '=IBLOCK_ID' => $catalogIblockId,
                    '=XML_ID' => $xmlId,
                ),
                'limit' => 1,
            ))->fetch();

            $elementId = 0;
            if ($existingElement) {
                $elementId = (int)$existingElement['ID'];
                $elManager->Update($elementId, array(
                    'NAME' => $itemName,
                    'IBLOCK_SECTION_ID' => $subSectionId,
                    'ACTIVE' => 'Y',
                ));
                $updatedCount++;
            } else {
                $elementId = (int)$elManager->Add(array(
                    'IBLOCK_ID' => $catalogIblockId,
                    'IBLOCK_SECTION_ID' => $subSectionId,
                    'NAME' => $itemName,
                    'CODE' => $elementCode,
                    'XML_ID' => $xmlId,
                    'ACTIVE' => 'Y',
                ));

                if ($elementId <= 0) {
                    echo "  ✖ Ошибка создания '{$itemName}': {$elManager->LAST_ERROR}\n";
                    continue;
                }
                $createdCount++;
            }

            // Записываем параметры товара и начальный остаток через D7 Catalog\Model\Product
            $productExists = Product::getList(array(
                'select' => array('ID'),
                'filter' => array('=ID' => $elementId),
                'limit' => 1,
            ))->fetch();

            if ($productExists) {
                Product::update($elementId, array(
                    'QUANTITY' => $initialQuantity,
                    'QUANTITY_TRACE' => 'Y',
                    'CAN_BUY_ZERO' => 'Y',
                ));
            } else {
                Product::add(array(
                    'ID' => $elementId,
                    'QUANTITY' => $initialQuantity,
                    'QUANTITY_TRACE' => 'Y',
                    'CAN_BUY_ZERO' => 'Y',
                ));
            }

            // Записываем базовую цену в рублях через D7 Catalog\Model\Price
            $existingPrice = Price::getList(array(
                'select' => array('ID'),
                'filter' => array(
                    '=PRODUCT_ID' => $elementId,
                    '=CATALOG_GROUP_ID' => $basePriceGroupId,
                ),
                'limit' => 1,
            ))->fetch();

            if ($existingPrice) {
                Price::update((int)$existingPrice['ID'], array(
                    'PRICE' => $itemPrice,
                    'CURRENCY' => 'RUB',
                ));
            } else {
                Price::add(array(
                    'PRODUCT_ID' => $elementId,
                    'CATALOG_GROUP_ID' => $basePriceGroupId,
                    'PRICE' => $itemPrice,
                    'CURRENCY' => 'RUB',
                ));
            }
        }

        echo "  ✔ Обработано 10 позиций.\n";
    }

    \CIBlockSection::ReSort($catalogIblockId);

    echo "\n=========================================================\n";
    echo " ИТОГО: Создано новых товаров: {$createdCount}, обновлено: {$updatedCount} (Всего: {$counter})\n";
    echo "=========================================================\n";
} catch (\Throwable $e) {
    echo "\n✖ Критическая ошибка: " . $e->getMessage() . "\n";
}

echo "</pre>";
