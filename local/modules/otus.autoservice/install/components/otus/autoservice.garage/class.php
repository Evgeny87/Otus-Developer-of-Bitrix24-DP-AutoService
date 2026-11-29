<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Crm\Category\DealCategory;
use Bitrix\Crm\DealTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Grid\Options as GridOptions;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UI\Filter\Options as FilterOptions;
use Otus\Autoservice\Controller\GarageController;
use Otus\Autoservice\Event\DealDuplicateGuard;
use Otus\Autoservice\Model\CarTable;

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

/**
 * Компонент вывода списка автомобилей клиента («Гараж») на базе штатного bitrix:main.ui.grid.
 */
class OtusAutoserviceGarageComponent extends CBitrixComponent
{
    public const GRID_ID = 'otus_autoservice_garage_grid';
    private const MODULE_ID = 'otus.autoservice';

    /**
     * Подготавливает входные параметры компонента.
     *
     * @param array<string, mixed> $arParams Входные параметры.
     * @return array<string, mixed>
     */
    public function onPrepareComponentParams($arParams): array
    {
        $arParams['CONTACT_ID'] = (int)($arParams['CONTACT_ID'] ?? 0);
        return $arParams;
    }

    /**
     * Выполняет логику компонента и подключает шаблон.
     *
     * @return void
     */
    public function executeComponent(): void
    {
        if (!Loader::includeModule(self::MODULE_ID)) {
            ShowError('Module otus.autoservice is not installed.');
            return;
        }

        if (!GarageController::userCanAccessGarage()) {
            ShowError((string)Loc::getMessage('OTUS_AS_AJAX_ERR_ACCESS_DENIED'));
            return;
        }

        $contactId = (int)$this->arParams['CONTACT_ID'];
        if ($contactId <= 0) {
            ShowError((string)Loc::getMessage('OTUS_AS_AJAX_ERR_INVALID_CONTACT'));
            return;
        }

        $gridOptions = new GridOptions(self::GRID_ID);
        $sorting = $gridOptions->getSorting(array(
            'sort' => array('ID' => 'DESC'),
            'vars' => array('by' => 'by', 'order' => 'order'),
        ));

        $allowedSortFields = array('ID', 'YEAR', 'LICENSE_PLATE', 'MILEAGE');
        $order = array('ID' => 'DESC');
        if (!empty($sorting['sort']) && is_array($sorting['sort'])) {
            $sortField = (string)array_key_first($sorting['sort']);
            $sortDir = mb_strtoupper((string)$sorting['sort'][$sortField]) === 'ASC' ? 'ASC' : 'DESC';
            if (in_array($sortField, $allowedSortFields, true)) {
                $order = array($sortField => $sortDir);
            }
        }

        $dictionaries = $this->loadDictionaries();
        $brandsFilterItems = array();
        foreach ($dictionaries['BRANDS'] as $brand) {
            $brandsFilterItems[(string)$brand['ID']] = (string)$brand['NAME'];
        }
        $colorsFilterItems = array();
        foreach ($dictionaries['COLORS'] as $color) {
            $colorsFilterItems[(string)$color['ID']] = (string)$color['NAME'];
        }

        $filterFields = array(
            array(
                'id' => 'BRAND_ID',
                'name' => (string)Loc::getMessage('OTUS_AS_JS_FIELD_BRAND'),
                'type' => 'list',
                'items' => $brandsFilterItems,
                'default' => true,
            ),
            array(
                'id' => 'COLOR_ID',
                'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_COLOR'),
                'type' => 'list',
                'items' => $colorsFilterItems,
                'default' => true,
            ),
            array(
                'id' => 'LICENSE_PLATE',
                'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_PLATE'),
                'type' => 'string',
                'default' => true,
            ),
            array(
                'id' => 'VIN',
                'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_VIN'),
                'type' => 'string',
                'default' => true,
            ),
            array(
                'id' => 'YEAR',
                'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_YEAR'),
                'type' => 'number',
                'default' => true,
            ),
            array(
                'id' => 'MILEAGE',
                'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_MILEAGE'),
                'type' => 'number',
                'default' => true,
            ),
            array(
                'id' => 'STATUS',
                'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_STATUS'),
                'type' => 'list',
                'items' => array(
                    'IN_REPAIR' => (string)Loc::getMessage('OTUS_AS_JS_STATUS_IN_REPAIR'),
                    'FREE' => (string)Loc::getMessage('OTUS_AS_JS_STATUS_FREE'),
                ),
                'default' => true,
            ),
        );

        $filterOptions = new FilterOptions(self::GRID_ID);
        $filterData = $filterOptions->getFilter($filterFields);

        $ormFilter = array('=CONTACT_ID' => $contactId);
        if (!empty($filterData['BRAND_ID'])) {
            $ormFilter['=BRAND_ID'] = (int)$filterData['BRAND_ID'];
        }
        if (!empty($filterData['COLOR_ID'])) {
            $ormFilter['=COLOR_ID'] = (int)$filterData['COLOR_ID'];
        }
        if (!empty($filterData['LICENSE_PLATE'])) {
            $ormFilter['%LICENSE_PLATE'] = trim((string)$filterData['LICENSE_PLATE']);
        }
        if (!empty($filterData['VIN'])) {
            $ormFilter['%VIN'] = trim((string)$filterData['VIN']);
        }
        if (($filterData['YEAR_numsel'] ?? '') === 'exact' && !empty($filterData['YEAR_from'])) {
            $ormFilter['=YEAR'] = (int)$filterData['YEAR_from'];
        } else {
            if (!empty($filterData['YEAR_from'])) {
                $ormFilter['>=YEAR'] = (int)$filterData['YEAR_from'];
            }
            if (!empty($filterData['YEAR_to'])) {
                $ormFilter['<=YEAR'] = (int)$filterData['YEAR_to'];
            }
        }

        if (($filterData['MILEAGE_numsel'] ?? '') === 'exact' && !empty($filterData['MILEAGE_from'])) {
            $ormFilter['=MILEAGE'] = (int)$filterData['MILEAGE_from'];
        } else {
            if (!empty($filterData['MILEAGE_from'])) {
                $ormFilter['>=MILEAGE'] = (int)$filterData['MILEAGE_from'];
            }
            if (!empty($filterData['MILEAGE_to'])) {
                $ormFilter['<=MILEAGE'] = (int)$filterData['MILEAGE_to'];
            }
        }

        $searchQuery = trim((string)($filterData['FIND'] ?? ''));
        if ($searchQuery !== '') {
            $findConditions = array(
                'LOGIC' => 'OR',
                array('%BRAND.NAME' => $searchQuery),
                array('%MODEL.NAME' => $searchQuery),
                array('%COLOR.NAME' => $searchQuery),
                array('%LICENSE_PLATE' => $searchQuery),
                array('%VIN' => $searchQuery),
            );
            if (ctype_digit($searchQuery)) {
                $numVal = (int)$searchQuery;
                $findConditions[] = array('=YEAR' => $numVal);
                $findConditions[] = array('=MILEAGE' => $numVal);
            }
            $ormFilter[] = $findConditions;
        }

        $statusFilter = (string)($filterData['STATUS'] ?? '');

        $colorsHexMap = $this->loadColorsHexMap();
        $dealsStatsMap = $this->loadDealsStats($contactId);
        $serviceCategoryId = $this->resolveServiceCategoryId();
        $rows = array();
        $carsRaw = array();
        $res = CarTable::getList(array(
            'select' => array(
                'ID',
                'CONTACT_ID',
                'BRAND_ID',
                'MODEL_ID',
                'COLOR_ID',
                'YEAR',
                'LICENSE_PLATE',
                'MILEAGE',
                'VIN',
                'BRAND_NAME' => 'BRAND.NAME',
                'MODEL_NAME' => 'MODEL.NAME',
                'COLOR_NAME' => 'COLOR.NAME',
            ),
            'filter' => $ormFilter,
            'order' => $order,
        ));
        while ($car = $res->fetch()) {
            $carId = (int)$car['ID'];
            $colorId = (int)$car['COLOR_ID'];
            $hex = $colorsHexMap[$colorId] ?? '#CCCCCC';
            $stats = $dealsStatsMap[$carId] ?? array('total' => 0, 'active' => 0, 'active_deal_id' => 0);
            $hasActive = ((int)$stats['active'] > 0);
            $activeDealId = (int)$stats['active_deal_id'];

            if ($statusFilter === 'IN_REPAIR' && !$hasActive) {
                continue;
            }
            if ($statusFilter === 'FREE' && $hasActive) {
                continue;
            }

            $carData = array(
                'ID' => $carId,
                'CONTACT_ID' => (int)$car['CONTACT_ID'],
                'BRAND_ID' => (int)$car['BRAND_ID'],
                'BRAND_NAME' => (string)$car['BRAND_NAME'],
                'MODEL_ID' => (int)$car['MODEL_ID'],
                'MODEL_NAME' => (string)$car['MODEL_NAME'],
                'COLOR_ID' => $colorId,
                'COLOR_NAME' => (string)$car['COLOR_NAME'],
                'COLOR_HEX' => $hex,
                'YEAR' => (int)$car['YEAR'],
                'LICENSE_PLATE' => (string)$car['LICENSE_PLATE'],
                'MILEAGE' => (int)$car['MILEAGE'],
                'VIN' => $car['VIN'] !== null ? (string)$car['VIN'] : '',
                'DEALS_TOTAL' => (int)$stats['total'],
                'HAS_ACTIVE_DEAL' => $hasActive,
                'ACTIVE_DEAL_ID' => $activeDealId,
            );
            $carsRaw[$carId] = $carData;

            $carTitleHtml = '<a href="javascript:void(0);" class="otus-garage-car-link"'
                . ' onclick="BX.Otus.Autoservice.Garage.openHistoryPopup(' . $carId . '); return false;">'
                . htmlspecialcharsbx($carData['BRAND_NAME'] . ' ' . $carData['MODEL_NAME'])
                . '</a>';
            $plateHtml = '<span class="otus-garage-plate">' . htmlspecialcharsbx($carData['LICENSE_PLATE']) . '</span>';
            $colorHtml = '<span class="otus-garage-color-dot" style="background:' . htmlspecialcharsbx($hex) . ';"></span> '
                . htmlspecialcharsbx($carData['COLOR_NAME']);
            $mileageHtml = number_format($carData['MILEAGE'], 0, '.', ' ') . ' км';
            $vinHtml = $carData['VIN'] !== '' ? '<code>' . htmlspecialcharsbx($carData['VIN']) . '</code>' : '—';
            if ($hasActive) {
                $statusHtml = '<a href="/crm/deal/details/' . $activeDealId . '/" class="otus-garage-badge otus-garage-badge--repair">'
                    . htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_JS_STATUS_IN_REPAIR')) . ' (#' . $activeDealId . ')</a>';
            } else {
                $statusHtml = '<span class="otus-garage-badge otus-garage-badge--free">'
                    . htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_JS_STATUS_FREE')) . '</span>';
            }
            $historyText = (string)Loc::getMessage('OTUS_AS_JS_BTN_HISTORY') . ' (' . (int)$stats['total'] . ')';
            $actions = array(
                array(
                    'text' => (string)Loc::getMessage('OTUS_AS_JS_BTN_VIEW'),
                    'default' => true,
                    'onclick' => 'BX.Otus.Autoservice.Garage.openHistoryPopup(' . $carId . ');',
                ),
                array(
                    'text' => $historyText,
                    'onclick' => 'BX.Otus.Autoservice.Garage.openHistoryPopup(' . $carId . ');',
                ),
            );

            if (!$hasActive) {
                $dealUrl = '/crm/deal/details/0/?category_id=' . $serviceCategoryId
                    . '&contact_id=' . $contactId
                    . '&' . DealDuplicateGuard::CAR_FIELD_CODE . '=' . $carId;
                $actions[] = array(
                    'text' => (string)Loc::getMessage('OTUS_AS_JS_BTN_NEW_DEAL'),
                    'onclick' => 'BX.SidePanel.Instance.open("' . \CUtil::JSEscape($dealUrl) . '");',
                );
            }

            $actions[] = array(
                'text' => (string)Loc::getMessage('OTUS_AS_JS_BTN_EDIT'),
                'onclick' => 'BX.Otus.Autoservice.Garage.openCarFormPopup(' . $carId . ');',
            );

            if (!$hasActive) {
                $actions[] = array(
                    'text' => (string)Loc::getMessage('OTUS_AS_JS_BTN_DELETE'),
                    'onclick' => 'BX.Otus.Autoservice.Garage.confirmDeleteCar(' . $carId . ');',
                );
            }

            $rows[] = array(
                'id' => (string)$carId,
                'data' => array(
                    'ID' => $carId,
                    'CAR' => $carTitleHtml,
                    'LICENSE_PLATE' => $plateHtml,
                    'COLOR' => $colorHtml,
                    'YEAR' => $carData['YEAR'],
                    'MILEAGE' => $mileageHtml,
                    'VIN' => $vinHtml,
                    'STATUS' => $statusHtml,
                ),
                'actions' => $actions,
            );
        }

        $this->arResult = array(
            'GRID_ID' => self::GRID_ID,
            'FILTER_ID' => self::GRID_ID,
            'FILTER_FIELDS' => $filterFields,
            'CONTACT_ID' => $contactId,
            'SERVICE_CATEGORY_ID' => $serviceCategoryId,
            'COLUMNS' => $this->getGridColumns(),
            'ROWS' => $rows,
            'TOTAL_COUNT' => count($rows),
            'CARS_MAP' => $carsRaw,
            'DICTIONARIES' => $dictionaries,
        );


        $this->includeComponentTemplate();
    }

    /**
     * Возвращает описание колонок штатного грида main.ui.grid.
     *
     * @return array<int, array<string, mixed>>
     */
    private function getGridColumns(): array
    {
        return array(
            array('id' => 'ID', 'name' => 'ID', 'sort' => 'ID', 'default' => false),
            array('id' => 'CAR', 'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_CAR'), 'default' => true),
            array('id' => 'LICENSE_PLATE', 'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_PLATE'), 'sort' => 'LICENSE_PLATE', 'default' => true),
            array('id' => 'COLOR', 'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_COLOR'), 'default' => true),
            array('id' => 'YEAR', 'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_YEAR'), 'sort' => 'YEAR', 'default' => true),
            array('id' => 'MILEAGE', 'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_MILEAGE'), 'sort' => 'MILEAGE', 'default' => true),
            array('id' => 'VIN', 'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_VIN'), 'default' => true),
            array('id' => 'STATUS', 'name' => (string)Loc::getMessage('OTUS_AS_JS_COL_STATUS'), 'default' => true),
        );
    }

    /**
     * Загружает справочники марок, моделей и цветов для формы добавления/редактирования.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function loadDictionaries(): array
    {
        if (!Loader::includeModule('iblock')) {
            return array('BRANDS' => array(), 'MODELS' => array(), 'COLORS' => array());
        }

        $brandsIblockId = (int)Option::get(self::MODULE_ID, 'brands_iblock_id', '0');
        $modelsIblockId = (int)Option::get(self::MODULE_ID, 'models_iblock_id', '0');
        $colorsIblockId = (int)Option::get(self::MODULE_ID, 'colors_iblock_id', '0');

        $brands = array();
        if ($brandsIblockId > 0) {
            $res = ElementTable::getList(array(
                'select' => array('ID', 'NAME'),
                'filter' => array('=IBLOCK_ID' => $brandsIblockId, '=ACTIVE' => 'Y'),
                'order' => array('NAME' => 'ASC'),
            ));
            while ($row = $res->fetch()) {
                $brands[] = array('ID' => (int)$row['ID'], 'NAME' => (string)$row['NAME']);
            }
        }

        $models = array();
        if ($modelsIblockId > 0) {
            $res = \CIBlockElement::GetList(
                array('NAME' => 'ASC'),
                array('IBLOCK_ID' => $modelsIblockId, 'ACTIVE' => 'Y'),
                false,
                false,
                array('ID', 'NAME', 'PROPERTY_BRAND')
            );
            while ($row = $res->Fetch()) {
                $models[] = array(
                    'ID' => (int)$row['ID'],
                    'NAME' => (string)$row['NAME'],
                    'BRAND_ID' => (int)$row['PROPERTY_BRAND_VALUE'],
                );
            }
        }

        $colors = array();
        if ($colorsIblockId > 0) {
            $res = \CIBlockElement::GetList(
                array('NAME' => 'ASC'),
                array('IBLOCK_ID' => $colorsIblockId, 'ACTIVE' => 'Y'),
                false,
                false,
                array('ID', 'NAME', 'PROPERTY_HEX_CODE')
            );
            while ($row = $res->Fetch()) {
                $colors[] = array(
                    'ID' => (int)$row['ID'],
                    'NAME' => (string)$row['NAME'],
                    'HEX_CODE' => (string)($row['PROPERTY_HEX_CODE_VALUE'] ?? '#CCCCCC'),
                );
            }
        }

        return array(
            'BRANDS' => $brands,
            'MODELS' => $models,
            'COLORS' => $colors,
        );
    }

    /**
     * Загружает карту HEX-кодов цветов кузова.
     *
     * @return array<int, string>
     */
    private function loadColorsHexMap(): array
    {
        $map = array();
        if (!Loader::includeModule('iblock')) {
            return $map;
        }

        $colorsIblockId = (int)Option::get(self::MODULE_ID, 'colors_iblock_id', '0');
        if ($colorsIblockId <= 0) {
            return $map;
        }

        $res = \CIBlockElement::GetList(
            array('ID' => 'ASC'),
            array('IBLOCK_ID' => $colorsIblockId),
            false,
            false,
            array('ID', 'PROPERTY_HEX_CODE')
        );
        while ($row = $res->Fetch()) {
            $hex = trim((string)($row['PROPERTY_HEX_CODE_VALUE'] ?? ''));
            if ($hex !== '') {
                $map[(int)$row['ID']] = $hex;
            }
        }

        return $map;
    }

    /**
     * Подсчитывает количество всех и активных заказ-нарядов по машинам контакта.
     *
     * @param int $contactId ID контакта CRM.
     * @return array<int, array<string, int>>
     */
    private function loadDealsStats(int $contactId): array
    {
        $stats = array();
        if (!Loader::includeModule('crm')) {
            return $stats;
        }

        $carIds = array();
        $carRes = CarTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=CONTACT_ID' => $contactId),
        ));
        while ($c = $carRes->fetch()) {
            $carIds[] = (int)$c['ID'];
        }

        if (empty($carIds)) {
            return $stats;
        }

        $dealRes = DealTable::getList(array(
            'select' => array('ID', 'STAGE_SEMANTIC_ID', DealDuplicateGuard::CAR_FIELD_CODE),
            'filter' => array('=' . DealDuplicateGuard::CAR_FIELD_CODE => $carIds),
            'order' => array('ID' => 'DESC'),
        ));

        while ($d = $dealRes->fetch()) {
            $cId = (int)$d[DealDuplicateGuard::CAR_FIELD_CODE];
            if (!isset($stats[$cId])) {
                $stats[$cId] = array('total' => 0, 'active' => 0, 'active_deal_id' => 0);
            }
            $stats[$cId]['total']++;
            if ((string)$d['STAGE_SEMANTIC_ID'] === 'P') {
                $stats[$cId]['active']++;
                if ($stats[$cId]['active_deal_id'] === 0) {
                    $stats[$cId]['active_deal_id'] = (int)$d['ID'];
                }
            }
        }

        return $stats;
    }

    /**
     * Возвращает ID воронки сделок «Сервисное обслуживание».
     *
     * @return int
     */
    private function resolveServiceCategoryId(): int
    {
        $savedId = (int)Option::get(self::MODULE_ID, 'service_deal_category_id', '-1');
        if ($savedId >= 0) {
            return $savedId;
        }

        if (Loader::includeModule('crm') && class_exists(DealCategory::class)) {
            foreach (DealCategory::getAll(true) as $category) {
                $name = mb_strtolower(trim((string)($category['NAME'] ?? '')));
                if (mb_strpos($name, 'сервисн') !== false) {
                    $catId = (int)$category['ID'];
                    Option::set(self::MODULE_ID, 'service_deal_category_id', (string)$catId);
                    return $catId;
                }
            }
        }

        return 0;
    }
}
