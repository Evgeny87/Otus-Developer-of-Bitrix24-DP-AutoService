<?php

namespace Otus\Autoservice\Controller;

use Bitrix\Crm\Category\DealCategory;
use Bitrix\Crm\DealTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Engine\ActionFilter;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Error;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UserTable;
use Otus\Autoservice\Event\DealDuplicateGuard;
use Otus\Autoservice\Model\CarTable;

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

/**
 * D7 AJAX-контроллер для работы вкладки «Гараж» в карточке Контакта CRM.
 */
class GarageController extends Controller
{
    private const MODULE_ID = 'otus.autoservice';

    /**
     * Настраивает стандартные фильтры безопасности для всех AJAX-действий контроллера.
     *
     * @return array<string, array<string, mixed>>
     */
    public function configureActions(): array
    {
        $defaultFilters = array(
            new ActionFilter\Authentication(),
            new ActionFilter\HttpMethod(array(ActionFilter\HttpMethod::METHOD_POST)),
            new ActionFilter\Csrf(),
        );

        return array(
            'getContactGarage' => array('prefilters' => $defaultFilters),
            'saveCar' => array('prefilters' => $defaultFilters),
            'deleteCar' => array('prefilters' => $defaultFilters),
            'getCarDeals' => array('prefilters' => $defaultFilters),
            'getCarsForDealSelector' => array('prefilters' => $defaultFilters),
        );
    }

    /**
     * Возвращает список автомобилей клиента, статистику по заказ-нарядам и актуальные справочники.
     *
     * @param int $contactId ID контакта CRM.
     * @return array<string, mixed>|null
     */
    public function getContactGarageAction(int $contactId): ?array
    {
        if (!$this->ensureGarageAccess()) {
            return null;
        }

        if ($contactId <= 0) {
            $this->addError(new Error((string)Loc::getMessage('OTUS_AS_AJAX_ERR_INVALID_CONTACT')));
            return null;
        }

        $colorsHexMap = $this->loadColorsHexMap();
        $dealsStatsMap = $this->loadDealsStatsByContactCars($contactId);
        $serviceCategoryId = $this->resolveServiceCategoryId();

        $cars = array();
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
            'filter' => array('=CONTACT_ID' => $contactId),
            'order' => array('ID' => 'DESC'),
        ));

        while ($row = $res->fetch()) {
            $carId = (int)$row['ID'];
            $colorId = (int)$row['COLOR_ID'];
            $stats = $dealsStatsMap[$carId] ?? array('total' => 0, 'active' => 0, 'active_deal_id' => 0);

            $cars[] = array(
                'ID' => $carId,
                'CONTACT_ID' => (int)$row['CONTACT_ID'],
                'BRAND_ID' => (int)$row['BRAND_ID'],
                'BRAND_NAME' => (string)$row['BRAND_NAME'],
                'MODEL_ID' => (int)$row['MODEL_ID'],
                'MODEL_NAME' => (string)$row['MODEL_NAME'],
                'COLOR_ID' => $colorId,
                'COLOR_NAME' => (string)$row['COLOR_NAME'],
                'COLOR_HEX' => $colorsHexMap[$colorId] ?? '#CCCCCC',
                'YEAR' => (int)$row['YEAR'],
                'LICENSE_PLATE' => (string)$row['LICENSE_PLATE'],
                'MILEAGE' => (int)$row['MILEAGE'],
                'VIN' => $row['VIN'] !== null ? (string)$row['VIN'] : '',
                'DEALS_TOTAL' => (int)$stats['total'],
                'HAS_ACTIVE_DEAL' => ((int)$stats['active'] > 0),
                'ACTIVE_DEAL_ID' => (int)$stats['active_deal_id'],
            );
        }

        return array(
            'CARS' => $cars,
            'DICTIONARIES' => $this->loadDictionaries(),
            'SERVICE_CATEGORY_ID' => $serviceCategoryId,
        );
    }

    /**
     * Создает новый или обновляет существующий автомобиль в «Гараже» клиента.
     *
     * @param array<string, mixed> $fields Поля автомобиля.
     * @param int $carId ID автомобиля (0 при создании нового).
     * @return array<string, mixed>|null
     */
    public function saveCarAction(array $fields, int $carId = 0): ?array
    {
        if (!$this->ensureGarageAccess()) {
            return null;
        }

        $allowedKeys = array(
            'CONTACT_ID',
            'BRAND_ID',
            'MODEL_ID',
            'COLOR_ID',
            'YEAR',
            'LICENSE_PLATE',
            'MILEAGE',
            'VIN',
        );
        $cleanFields = array_intersect_key($fields, array_flip($allowedKeys));

        if ($carId > 0) {
            unset($cleanFields['CONTACT_ID']);
            $result = CarTable::update($carId, $cleanFields);
            $savedId = $carId;
        } else {
            $result = CarTable::add($cleanFields);
            $savedId = $result->isSuccess() ? (int)$result->getId() : 0;
        }

        if (!$result->isSuccess()) {
            foreach ($result->getErrorMessages() as $errMessage) {
                $this->addError(new Error($errMessage));
            }
            return null;
        }

        return array(
            'ID' => $savedId,
            'SUCCESS' => true,
        );
    }

    /**
     * Удаляет автомобиль из гаража клиента (при отсутствии активных заказ-нарядов).
     *
     * @param int $carId ID автомобиля.
     * @return array<string, mixed>|null
     */
    public function deleteCarAction(int $carId): ?array
    {
        if (!$this->ensureGarageAccess()) {
            return null;
        }

        if ($carId <= 0) {
            $this->addError(new Error((string)Loc::getMessage('OTUS_AS_REST_ERR_EMPTY_ID')));
            return null;
        }

        if (Loader::includeModule('crm')) {
            $activeDeal = DealTable::getList(array(
                'select' => array('ID'),
                'filter' => array(
                    '=' . DealDuplicateGuard::CAR_FIELD_CODE => $carId,
                    '=STAGE_SEMANTIC_ID' => 'P',
                ),
                'limit' => 1,
            ))->fetch();

            if ($activeDeal) {
                $this->addError(new Error(
                    (string)Loc::getMessage('OTUS_AS_REST_ERR_DELETE_HAS_ACTIVE_DEALS', array(
                        '#ID#' => $carId,
                        '#DEAL_ID#' => (int)$activeDeal['ID'],
                    ))
                ));
                return null;
            }
        }

        $deleteResult = CarTable::delete($carId);
        if (!$deleteResult->isSuccess()) {
            foreach ($deleteResult->getErrorMessages() as $errMessage) {
                $this->addError(new Error($errMessage));
            }
            return null;
        }

        return array('SUCCESS' => true);
    }

    /**
     * Возвращает полную историю заказ-нарядов по выбранному автомобилю для модального окна.
     *
     * @param int $carId ID автомобиля.
     * @return array<string, mixed>|null
     */
    public function getCarDealsAction(int $carId): ?array
    {
        global $USER;
        if (!is_object($USER) || !$USER->IsAuthorized()) {
            $this->addError(new Error((string)Loc::getMessage('OTUS_AS_AJAX_ERR_ACCESS_DENIED')));
            return null;
        }

        if ($carId <= 0 || !Loader::includeModule('crm')) {
            $this->addError(new Error((string)Loc::getMessage('OTUS_AS_REST_ERR_EMPTY_ID')));
            return null;
        }

        $carRow = CarTable::getList(array(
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
                'CONTACT_NAME' => 'CONTACT.NAME',
                'CONTACT_LAST_NAME' => 'CONTACT.LAST_NAME',
            ),
            'filter' => array('=ID' => $carId),
            'limit' => 1,
        ))->fetch();

        if (!$carRow) {
            $this->addError(new Error((string)Loc::getMessage('OTUS_AS_REST_ERR_CAR_NOT_FOUND')));
            return null;
        }

        $colorsHexMap = $this->loadColorsHexMap();
        $stageNamesMap = $this->loadDealStageNamesMap();
        $deals = array();
        $dealIds = array();
        $userIds = array();

        $res = DealTable::getList(array(
            'select' => array(
                'ID',
                'TITLE',
                'STAGE_ID',
                'STAGE_SEMANTIC_ID',
                'OPPORTUNITY',
                'CURRENCY_ID',
                'DATE_CREATE',
                'ASSIGNED_BY_ID',
            ),
            'filter' => array(
                '=' . DealDuplicateGuard::CAR_FIELD_CODE => $carId,
            ),
            'order' => array('ID' => 'DESC'),
        ));

        while ($row = $res->fetch()) {
            $dId = (int)$row['ID'];
            $dealIds[] = $dId;
            $assignedId = (int)$row['ASSIGNED_BY_ID'];
            if ($assignedId > 0) {
                $userIds[$assignedId] = $assignedId;
            }
            $deals[] = $row;
        }

        $usersMap = $this->loadUsersMap($userIds);
        $productsMap = $this->loadDealProductsMap($dealIds);
        $formattedDeals = array();
        $hasActiveDeal = false;

        foreach ($deals as $row) {
            $dealId = (int)$row['ID'];
            $stageId = (string)$row['STAGE_ID'];
            $semanticId = (string)$row['STAGE_SEMANTIC_ID'];
            $assignedId = (int)$row['ASSIGNED_BY_ID'];
            if ($semanticId === 'P') {
                $hasActiveDeal = true;
            }

            $formattedDeals[] = array(
                'ID' => $dealId,
                'TITLE' => (string)$row['TITLE'],
                'URL' => '/crm/deal/details/' . $dealId . '/',
                'STAGE_ID' => $stageId,
                'STAGE_NAME' => $stageNamesMap[$stageId] ?? $stageId,
                'STAGE_SEMANTIC_ID' => $semanticId,
                'OPPORTUNITY' => number_format((float)$row['OPPORTUNITY'], 2, '.', ' '),
                'CURRENCY_ID' => (string)$row['CURRENCY_ID'],
                'DATE_CREATE' => is_object($row['DATE_CREATE']) ? $row['DATE_CREATE']->format('d.m.Y H:i') : (string)$row['DATE_CREATE'],
                'ASSIGNED_ID' => $assignedId,
                'ASSIGNED_NAME' => $usersMap[$assignedId] ?? ('ID ' . $assignedId),
                'ASSIGNED_URL' => $assignedId > 0 ? ('/company/personal/user/' . $assignedId . '/') : '',
                'PRODUCTS' => $productsMap[$dealId] ?? array(),
            );
        }

        $contactFullName = trim((string)$carRow['CONTACT_NAME'] . ' ' . (string)$carRow['CONTACT_LAST_NAME']);
        if ($contactFullName === '') {
            $contactFullName = 'Контакт #' . (int)$carRow['CONTACT_ID'];
        }
        $colorId = (int)$carRow['COLOR_ID'];

        $canEdit = self::userCanAccessGarage();

        return array(
            'CAR' => array(
                'ID' => (int)$carRow['ID'],
                'CONTACT_ID' => (int)$carRow['CONTACT_ID'],
                'CONTACT_NAME' => $contactFullName,
                'BRAND_ID' => (int)$carRow['BRAND_ID'],
                'MODEL_ID' => (int)$carRow['MODEL_ID'],
                'COLOR_ID' => $colorId,
                'BRAND_NAME' => (string)$carRow['BRAND_NAME'],
                'MODEL_NAME' => (string)$carRow['MODEL_NAME'],
                'TITLE' => trim((string)$carRow['BRAND_NAME'] . ' ' . (string)$carRow['MODEL_NAME']),
                'YEAR' => (int)$carRow['YEAR'],
                'LICENSE_PLATE' => (string)$carRow['LICENSE_PLATE'],
                'COLOR_NAME' => (string)$carRow['COLOR_NAME'],
                'COLOR_HEX' => $colorsHexMap[$colorId] ?? '#CCCCCC',
                'MILEAGE' => (int)$carRow['MILEAGE'],
                'VIN' => (string)($carRow['VIN'] ?? ''),
                'HAS_ACTIVE_DEAL' => $hasActiveDeal,
            ),
            'DEALS' => $formattedDeals,
            'CAN_EDIT' => $canEdit,
            'DICTIONARIES' => $canEdit ? $this->loadDictionaries() : array('BRANDS' => array(), 'MODELS' => array(), 'COLORS' => array()),
            'SERVICE_CATEGORY_ID' => $this->resolveServiceCategoryId(),
        );
    }

    /**
     * Проверяет, имеет ли текущий пользователь право работать со вкладкой «Гараж» (Админ, Директор, Менеджер).
     *
     * @return bool
     */
    public static function userCanAccessGarage(): bool
    {
        global $USER;

        if (!is_object($USER) || !$USER->IsAuthorized()) {
            return false;
        }
        if ($USER->IsAdmin()) {
            return true;
        }

        $userId = (int)$USER->GetID();
        $userRow = UserTable::getList(array(
            'select' => array('ID', 'UF_DEPARTMENT', 'WORK_POSITION'),
            'filter' => array('=ID' => $userId),
            'limit' => 1,
        ))->fetch();

        $position = mb_strtolower(trim((string)($userRow['WORK_POSITION'] ?? '')));
        if (
            $position !== ''
            && (
                mb_strpos($position, 'менеджер') !== false
                || mb_strpos($position, 'директор') !== false
                || mb_strpos($position, 'приемщик') !== false
                || mb_strpos($position, 'приёмщик') !== false
            )
        ) {
            return true;
        }

        $departments = is_array($userRow['UF_DEPARTMENT'] ?? null) ? $userRow['UF_DEPARTMENT'] : array();
        if (empty($departments) || !Loader::includeModule('iblock')) {
            return false;
        }

        $secRes = SectionTable::getList(array(
            'select' => array('ID', 'NAME', 'CODE'),
            'filter' => array('=ID' => array_map('intval', $departments)),
        ));

        while ($sec = $secRes->fetch()) {
            $name = mb_strtolower(trim((string)$sec['NAME']));
            $code = mb_strtolower(trim((string)$sec['CODE']));
            if (
                mb_strpos($name, 'менеджер') !== false
                || mb_strpos($name, 'продаж') !== false
                || mb_strpos($name, 'клиент') !== false
                || mb_strpos($name, 'директор') !== false
                || mb_strpos($name, 'руковод') !== false
                || mb_strpos($code, 'manager') !== false
                || mb_strpos($code, 'sales') !== false
                || mb_strpos($code, 'director') !== false
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Проверяет права доступа и при отказе добавляет ошибку в контроллер.
     *
     * @return bool
     */
    private function ensureGarageAccess(): bool
    {
        if (!self::userCanAccessGarage()) {
            $this->addError(new Error((string)Loc::getMessage('OTUS_AS_AJAX_ERR_ACCESS_DENIED')));
            return false;
        }

        return true;
    }

    /**
     * Загружает справочники марок, моделей и цветов для форм в интерфейсе.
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
    private function loadDealsStatsByContactCars(int $contactId): array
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
            'filter' => array(
                '=' . DealDuplicateGuard::CAR_FIELD_CODE => $carIds,
            ),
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
     * Возвращает карту человекочитаемых названий стадий сделок.
     *
     * @return array<string, string>
     */
    private function loadDealStageNamesMap(): array
    {
        $map = array();
        if (!Loader::includeModule('crm')) {
            return $map;
        }

        $res = \Bitrix\Crm\StatusTable::getList(array(
            'select' => array('STATUS_ID', 'NAME'),
            'filter' => array('%=ENTITY_ID' => 'DEAL_STAGE%'),
        ));
        while ($row = $res->fetch()) {
            $map[(string)$row['STATUS_ID']] = (string)$row['NAME'];
        }

        return $map;
    }

    /**
     * Возвращает карту ФИО сотрудников по их ID.
     *
     * @param array<int, int> $userIds Список ID пользователей.
     * @return array<int, string>
     */
    private function loadUsersMap(array $userIds): array
    {
        $map = array();
        if (empty($userIds)) {
            return $map;
        }

        $res = UserTable::getList(array(
            'select' => array('ID', 'NAME', 'LAST_NAME', 'LOGIN'),
            'filter' => array('=ID' => array_values($userIds)),
        ));
        while ($u = $res->fetch()) {
            $full = trim((string)$u['LAST_NAME'] . ' ' . (string)$u['NAME']);
            $map[(int)$u['ID']] = ($full !== '') ? $full : (string)$u['LOGIN'];
        }

        return $map;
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

    /**
     * Возвращает список автомобилей для AJAX-селектора в карточке сделки с приоритетом машин выбранных контактов.
     *
     * @param array<int, int|string> $contactIds Массив ID контактов, привязанных к сделке.
     * @return array<string, mixed>|null
     */
    public function getCarsForDealSelectorAction(array $contactIds = array()): ?array
    {
        if (!self::userCanAccessGarage()) {
            $this->addError(new Error((string)Loc::getMessage('OTUS_AS_AJAX_ERR_ACCESS_DENIED')));
            return null;
        }

        if (!Loader::includeModule('crm')) {
            $this->addError(new Error('Модуль CRM не подключен.'));
            return null;
        }

        $normalizedContactIds = array();
        foreach ($contactIds as $rawId) {
            $cid = (int)$rawId;
            if ($cid > 0) {
                $normalizedContactIds[$cid] = $cid;
            }
        }

        $res = CarTable::getList(array(
            'select' => array(
                'ID',
                'CONTACT_ID',
                'LICENSE_PLATE',
                'YEAR',
                'VIN',
                'BRAND_NAME' => 'BRAND.NAME',
                'MODEL_NAME' => 'MODEL.NAME',
                'CONTACT_NAME' => 'CONTACT.NAME',
                'CONTACT_LAST_NAME' => 'CONTACT.LAST_NAME',
            ),
            'order' => array('ID' => 'DESC'),
        ));

        $clientCars = array();
        $otherCars = array();

        while ($row = $res->fetch()) {
            $carId = (int)$row['ID'];
            $cid = (int)$row['CONTACT_ID'];
            $ownerName = trim((string)$row['CONTACT_LAST_NAME'] . ' ' . (string)$row['CONTACT_NAME']);
            if ($ownerName === '') {
                $ownerName = 'Контакт #' . $cid;
            }

            $brandModel = trim((string)$row['BRAND_NAME'] . ' ' . (string)$row['MODEL_NAME']);
            $plate = (string)$row['LICENSE_PLATE'];
            $year = (int)$row['YEAR'];
            $vin = (string)($row['VIN'] ?? '');

            $label = "{$brandModel} — {$plate} ({$year}) — {$ownerName}";
            $searchIndex = mb_strtolower("{$brandModel} {$plate} {$year} {$vin} {$ownerName}");
            $isClientCar = isset($normalizedContactIds[$cid]);

            $item = array(
                'ID' => $carId,
                'CONTACT_ID' => $cid,
                'LABEL' => $label,
                'VIN' => $vin,
                'SEARCH_INDEX' => $searchIndex,
                'IS_CLIENT_CAR' => $isClientCar,
            );

            if ($isClientCar) {
                $clientCars[] = $item;
            } else {
                $otherCars[] = $item;
            }
        }

        return array(
            'CARS' => array_merge($clientCars, $otherCars),
            'HAS_CLIENT_CARS' => !empty($clientCars),
        );
    }

    /**
     * Загружает товарные позиции (запчасти и работы) для списка заказ-нарядов.
     *
     * @param array<int, int> $dealIds Список ID сделок.
     * @return array<int, array<int, string>>
     */
    private function loadDealProductsMap(array $dealIds): array
    {
        $map = array();
        if (empty($dealIds) || !class_exists('\CCrmProductRow')) {
            return $map;
        }

        $res = \CCrmProductRow::GetList(
            array('ID' => 'ASC'),
            array(
                '@OWNER_ID' => array_values(array_unique($dealIds)),
                '=OWNER_TYPE' => 'D',
            ),
            false,
            false,
            array('ID', 'OWNER_ID', 'PRODUCT_NAME', 'QUANTITY', 'MEASURE_NAME')
        );

        while ($row = $res->Fetch()) {
            $ownerId = (int)$row['OWNER_ID'];
            $name = trim((string)($row['PRODUCT_NAME'] ?? ''));
            if ($name === '') {
                continue;
            }
            $qty = (float)($row['QUANTITY'] ?? 1);
            $measure = trim((string)($row['MEASURE_NAME'] ?? 'шт'));
            $formattedQty = (floor($qty) == $qty) ? (string)(int)$qty : (string)$qty;
            $map[$ownerId][] = "{$name} — {$formattedQty} {$measure}";
        }

        return $map;
    }
}


