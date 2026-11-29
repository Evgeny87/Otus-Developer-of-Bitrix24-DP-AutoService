<?php

namespace Otus\Autoservice\Rest;

use Bitrix\Crm\Category\DealCategory;
use Bitrix\Crm\DealTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Rest\RestException;
use Otus\Autoservice\Debug\ModuleLogger;
use Otus\Autoservice\Event\DealDuplicateGuard;
use Otus\Autoservice\Model\CarTable;

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

/**
 * REST-сервис модуля автосервиса (scope: otus.autoservice).
 * Предоставляет 7 методов для интеграции с внешними системами.
 */
class GarageRestService
{
    public const SCOPE = 'otus.autoservice';

    /**
     * Регистрирует скоуп otus.autoservice и все 7 REST-методов.
     * Обработчик системного события OnRestServiceBuildDescription.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function onRestServiceBuildDescription(): array
    {
        return array(
            self::SCOPE => array(
                'otus.autoservice.car.add' => array(
                    'callback' => array(__CLASS__, 'addCar'),
                    'options' => array(),
                ),
                'otus.autoservice.car.get' => array(
                    'callback' => array(__CLASS__, 'getCar'),
                    'options' => array(),
                ),
                'otus.autoservice.car.list' => array(
                    'callback' => array(__CLASS__, 'getCarList'),
                    'options' => array(),
                ),
                'otus.autoservice.car.update' => array(
                    'callback' => array(__CLASS__, 'updateCar'),
                    'options' => array(),
                ),
                'otus.autoservice.car.delete' => array(
                    'callback' => array(__CLASS__, 'deleteCar'),
                    'options' => array(),
                ),
                'otus.autoservice.car.deals' => array(
                    'callback' => array(__CLASS__, 'getCarDeals'),
                    'options' => array(),
                ),
                'otus.autoservice.dictionaries.get' => array(
                    'callback' => array(__CLASS__, 'getDictionaries'),
                    'options' => array(),
                ),
            ),
        );
    }

    /**
     * 1. Добавляет новый автомобиль в «Гараж» клиента.
     *
     * @param array<string, mixed> $params Входящие параметры (FIELDS).
     * @param int $navStart Смещение навигации.
     * @param \CRestServer $server Экземпляр REST-сервера.
     * @return int
     * @throws RestException
     */
    public static function addCar(array $params, $navStart, \CRestServer $server): int
    {
        self::logRestCall('otus.autoservice.car.add', 'REQUEST', $params);
        self::ensureEnvironment();

        $fields = $params['FIELDS'] ?? null;
        if (empty($fields) || !is_array($fields)) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_EMPTY_FIELDS'),
                RestException::ERROR_ARGUMENT,
                \CRestServer::STATUS_WRONG_REQUEST
            );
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

        $addResult = CarTable::add($cleanFields);
        if (!$addResult->isSuccess()) {
            $errorText = implode('; ', $addResult->getErrorMessages());
            self::logRestCall('otus.autoservice.car.add', 'ERROR', array('ERRORS' => $errorText));
            throw new RestException(
                $errorText,
                RestException::ERROR_ARGUMENT,
                \CRestServer::STATUS_WRONG_REQUEST
            );
        }

        $newId = (int)$addResult->getId();
        self::logRestCall('otus.autoservice.car.add', 'RESPONSE', array('ID' => $newId));

        return $newId;
    }

    /**
     * 2. Возвращает детальную карточку автомобиля по ID, гос. номеру (LICENSE_PLATE) или VIN.
     *
     * @param array<string, mixed> $params Параметры поиска (ID, LICENSE_PLATE или VIN).
     * @param int $navStart Смещение навигации.
     * @param \CRestServer $server Экземпляр REST-сервера.
     * @return array<string, mixed>
     * @throws RestException
     */
    public static function getCar(array $params, $navStart, \CRestServer $server): array
    {
        self::logRestCall('otus.autoservice.car.get', 'REQUEST', $params);
        self::ensureEnvironment();

        $id = (int)($params['ID'] ?? 0);
        $plate = mb_strtoupper(trim((string)($params['LICENSE_PLATE'] ?? '')));
        $plate = (string)preg_replace('/[\s\-]+/u', '', $plate);
        $vin = mb_strtoupper(trim((string)($params['VIN'] ?? '')));
        $vin = (string)preg_replace('/[\s\-]+/u', '', $vin);

        $filter = array();
        if ($id > 0) {
            $filter['=ID'] = $id;
        } elseif ($plate !== '') {
            $filter['=LICENSE_PLATE'] = $plate;
        } elseif ($vin !== '') {
            $filter['=VIN'] = $vin;
        } else {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_SEARCH_CRITERIA'),
                RestException::ERROR_ARGUMENT,
                \CRestServer::STATUS_WRONG_REQUEST
            );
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
                'DATE_CREATE',
                'BRAND_NAME' => 'BRAND.NAME',
                'MODEL_NAME' => 'MODEL.NAME',
                'COLOR_NAME' => 'COLOR.NAME',
                'CONTACT_NAME' => 'CONTACT.NAME',
                'CONTACT_LAST_NAME' => 'CONTACT.LAST_NAME',
            ),
            'filter' => $filter,
            'limit' => 1,
        ))->fetch();

        if (!$carRow) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_CAR_NOT_FOUND'),
                'CAR_NOT_FOUND',
                \CRestServer::STATUS_NOT_FOUND
            );
        }

        $formatted = self::formatCarRecord($carRow);
        self::logRestCall('otus.autoservice.car.get', 'RESPONSE', $formatted);

        return $formatted;
    }

    /**
     * 3. Возвращает список автомобилей с фильтрацией и постраничной навигацией.
     *
     * @param array<string, mixed> $params Параметры фильтрации (FILTER, ORDER).
     * @param int $navStart Смещение выборки для постраничной навигации.
     * @param \CRestServer $server Экземпляр REST-сервера.
     * @return array<string, mixed>
     * @throws RestException
     */
    public static function getCarList(array $params, $navStart, \CRestServer $server): array
    {
        self::logRestCall('otus.autoservice.car.list', 'REQUEST', $params);
        self::ensureEnvironment();

        $rawFilter = (isset($params['FILTER']) && is_array($params['FILTER'])) ? $params['FILTER'] : array();
        $filter = array();

        if (!empty($rawFilter['CONTACT_ID'])) {
            $filter['=CONTACT_ID'] = (int)$rawFilter['CONTACT_ID'];
        }
        if (!empty($rawFilter['BRAND_ID'])) {
            $filter['=BRAND_ID'] = (int)$rawFilter['BRAND_ID'];
        }
        if (!empty($rawFilter['MODEL_ID'])) {
            $filter['=MODEL_ID'] = (int)$rawFilter['MODEL_ID'];
        }
        if (!empty($rawFilter['COLOR_ID'])) {
            $filter['=COLOR_ID'] = (int)$rawFilter['COLOR_ID'];
        }
        if (!empty($rawFilter['YEAR'])) {
            $filter['=YEAR'] = (int)$rawFilter['YEAR'];
        }
        if (!empty($rawFilter['LICENSE_PLATE'])) {
            $plate = mb_strtoupper(trim((string)$rawFilter['LICENSE_PLATE']));
            $filter['%=LICENSE_PLATE'] = '%' . $plate . '%';
        }

        $limit = 50;
        $offset = max(0, (int)$navStart);

        $totalCount = CarTable::getCount($filter);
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
                'DATE_CREATE',
                'BRAND_NAME' => 'BRAND.NAME',
                'MODEL_NAME' => 'MODEL.NAME',
                'COLOR_NAME' => 'COLOR.NAME',
                'CONTACT_NAME' => 'CONTACT.NAME',
                'CONTACT_LAST_NAME' => 'CONTACT.LAST_NAME',
            ),
            'filter' => $filter,
            'order' => array('ID' => 'ASC'),
            'limit' => $limit,
            'offset' => $offset,
        ));

        $items = array();
        while ($row = $res->fetch()) {
            $items[] = self::formatCarRecord($row);
        }

        $response = array(
            'ITEMS' => $items,
            'TOTAL' => $totalCount,
        );
        if (($offset + $limit) < $totalCount) {
            $response['NEXT'] = $offset + $limit;
        }

        self::logRestCall('otus.autoservice.car.list', 'RESPONSE', array('TOTAL' => $totalCount, 'COUNT' => count($items)));

        return $response;
    }

    /**
     * 4. Обновляет данные автомобиля по ID.
     *
     * @param array<string, mixed> $params Параметры запроса (ID и FIELDS).
     * @param int $navStart Смещение навигации.
     * @param \CRestServer $server Экземпляр REST-сервера.
     * @return bool
     * @throws RestException
     */
    public static function updateCar(array $params, $navStart, \CRestServer $server): bool
    {
        self::logRestCall('otus.autoservice.car.update', 'REQUEST', $params);
        self::ensureEnvironment();

        $id = (int)($params['ID'] ?? 0);
        if ($id <= 0) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_EMPTY_ID'),
                RestException::ERROR_ARGUMENT,
                \CRestServer::STATUS_WRONG_REQUEST
            );
        }

        $fields = $params['FIELDS'] ?? null;
        if (empty($fields) || !is_array($fields)) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_EMPTY_FIELDS'),
                RestException::ERROR_ARGUMENT,
                \CRestServer::STATUS_WRONG_REQUEST
            );
        }

        $existingCar = CarTable::getByPrimary($id)->fetch();
        if (!$existingCar) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_CAR_NOT_FOUND'),
                'CAR_NOT_FOUND',
                \CRestServer::STATUS_NOT_FOUND
            );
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
        $cleanFields = array();
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $fields) && trim((string)$fields[$key]) !== '') {
                $cleanFields[$key] = $fields[$key];
            }
        }

        // Если цвет, пробег или гос. номер не переданы или пришли пустыми из вебхука — берём актуальные значения из БД
        foreach (array('COLOR_ID', 'MILEAGE', 'LICENSE_PLATE') as $fallbackKey) {
            if (!isset($cleanFields[$fallbackKey])) {
                $dbValue = $existingCar[$fallbackKey] ?? null;
                if ($dbValue !== null && trim((string)$dbValue) !== '') {
                    $cleanFields[$fallbackKey] = $dbValue;
                }
            }
        }

        $updateResult = CarTable::update($id, $cleanFields);
        if (!$updateResult->isSuccess()) {
            $errorText = implode('; ', $updateResult->getErrorMessages());
            self::logRestCall('otus.autoservice.car.update', 'ERROR', array('ID' => $id, 'ERRORS' => $errorText));
            throw new RestException(
                $errorText,
                RestException::ERROR_ARGUMENT,
                \CRestServer::STATUS_WRONG_REQUEST
            );
        }
        self::logRestCall('otus.autoservice.car.update', 'RESPONSE', array('ID' => $id, 'SUCCESS' => true));
        return true;
    }

    /**
     * 5. Удаляет автомобиль из гаража по ID (если по нему нет активных заказ-нарядов).
     *
     * @param array<string, mixed> $params Параметры запроса (ID).
     * @param int $navStart Смещение навигации.
     * @param \CRestServer $server Экземпляр REST-сервера.
     * @return bool
     * @throws RestException
     */
    public static function deleteCar(array $params, $navStart, \CRestServer $server): bool
    {
        self::logRestCall('otus.autoservice.car.delete', 'REQUEST', $params);
        self::ensureEnvironment();

        $id = (int)($params['ID'] ?? 0);
        if ($id <= 0) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_EMPTY_ID'),
                RestException::ERROR_ARGUMENT,
                \CRestServer::STATUS_WRONG_REQUEST
            );
        }

        $carExists = CarTable::getByPrimary($id)->fetch();
        if (!$carExists) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_CAR_NOT_FOUND'),
                'CAR_NOT_FOUND',
                \CRestServer::STATUS_NOT_FOUND
            );
        }

        $activeDeals = self::fetchDealsByCarId($id, true);
        if (!empty($activeDeals)) {
            $firstDeal = $activeDeals[0];
            $msg = (string)Loc::getMessage('OTUS_AS_REST_ERR_DELETE_HAS_ACTIVE_DEALS', array(
                '#ID#' => $id,
                '#DEAL_ID#' => $firstDeal['ID'],
            ));
            throw new RestException($msg, 'CAR_HAS_ACTIVE_DEALS', \CRestServer::STATUS_WRONG_REQUEST);
        }

        $deleteResult = CarTable::delete($id);
        if (!$deleteResult->isSuccess()) {
            $errorText = implode('; ', $deleteResult->getErrorMessages());
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_DELETE_FAILED', array('#ID#' => $id, '#ERROR#' => $errorText)),
                RestException::ERROR_CORE
            );
        }

        self::logRestCall('otus.autoservice.car.delete', 'RESPONSE', array('ID' => $id, 'SUCCESS' => true));

        return true;
    }

    /**
     * 6. Проверяет активные заказ-наряды и возвращает историю сделок по автомобилю.
     *
     * @param array<string, mixed> $params Параметры (CAR_ID или LICENSE_PLATE, ONLY_ACTIVE = Y/N).
     * @param int $navStart Смещение навигации.
     * @param \CRestServer $server Экземпляр REST-сервера.
     * @return array<string, mixed>
     * @throws RestException
     */
    public static function getCarDeals(array $params, $navStart, \CRestServer $server): array
    {
        self::logRestCall('otus.autoservice.car.deals', 'REQUEST', $params);
        self::ensureEnvironment();

        $carId = (int)($params['CAR_ID'] ?? $params['ID'] ?? 0);
        $plate = mb_strtoupper(trim((string)($params['LICENSE_PLATE'] ?? '')));
        $plate = (string)preg_replace('/[\s\-]+/u', '', $plate);

        if ($carId <= 0 && $plate !== '') {
            $carByPlate = CarTable::getList(array(
                'select' => array('ID'),
                'filter' => array('=LICENSE_PLATE' => $plate),
                'limit' => 1,
            ))->fetch();
            $carId = $carByPlate ? (int)$carByPlate['ID'] : 0;
        }

        if ($carId <= 0) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_CAR_NOT_FOUND'),
                'CAR_NOT_FOUND',
                \CRestServer::STATUS_NOT_FOUND
            );
        }

        $onlyActive = mb_strtoupper(trim((string)($params['ONLY_ACTIVE'] ?? 'N'))) === 'Y';
        $deals = self::fetchDealsByCarId($carId, $onlyActive);
        $hasActive = false;
        foreach ($deals as $deal) {
            if ($deal['STAGE_SEMANTIC_ID'] === 'P') {
                $hasActive = true;
                break;
            }
        }

        $response = array(
            'CAR_ID' => $carId,
            'HAS_ACTIVE_DEAL' => $hasActive,
            'TOTAL' => count($deals),
            'DEALS' => $deals,
        );

        self::logRestCall('otus.autoservice.car.deals', 'RESPONSE', array(
            'CAR_ID' => $carId,
            'HAS_ACTIVE_DEAL' => $hasActive,
            'TOTAL' => count($deals),
        ));

        return $response;
    }

    /**
     * 7. Возвращает актуальные справочники марок, моделей (с привязкой к марке) и цветов.
     *
     * @param array<string, mixed> $params Параметры запроса (опционально BRAND_ID для фильтрации моделей).
     * @param int $navStart Смещение навигации.
     * @param \CRestServer $server Экземпляр REST-сервера.
     * @return array<string, mixed>
     * @throws RestException
     */
    public static function getDictionaries(array $params, $navStart, \CRestServer $server): array
    {
        self::logRestCall('otus.autoservice.dictionaries.get', 'REQUEST', $params);
        self::ensureEnvironment();

        $brandsIblockId = (int)Option::get('otus.autoservice', 'brands_iblock_id', '0');
        $modelsIblockId = (int)Option::get('otus.autoservice', 'models_iblock_id', '0');
        $colorsIblockId = (int)Option::get('otus.autoservice', 'colors_iblock_id', '0');
        $filterBrandId = (int)($params['BRAND_ID'] ?? 0);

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
            $elFilter = array('IBLOCK_ID' => $modelsIblockId, 'ACTIVE' => 'Y');
            if ($filterBrandId > 0) {
                $elFilter['=PROPERTY_BRAND'] = $filterBrandId;
            }
            $res = \CIBlockElement::GetList(
                array('NAME' => 'ASC'),
                $elFilter,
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
                    'HEX_CODE' => (string)($row['PROPERTY_HEX_CODE_VALUE'] ?? ''),
                );
            }
        }

        $response = array(
            'BRANDS' => $brands,
            'MODELS' => $models,
            'COLORS' => $colors,
        );

        self::logRestCall('otus.autoservice.dictionaries.get', 'RESPONSE', array(
            'BRANDS_COUNT' => count($brands),
            'MODELS_COUNT' => count($models),
            'COLORS_COUNT' => count($colors),
        ));

        return $response;
    }

    /**
     * Проверяет авторизацию пользователя, наличие модулей и физической таблицы гаража.
     *
     * @return void
     * @throws RestException
     */
    private static function ensureEnvironment(): void
    {
        global $USER;

        if (!is_object($USER) || !$USER->IsAuthorized()) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_UNAUTHORIZED'),
                'ACCESS_DENIED',
                \CRestServer::STATUS_FORBIDDEN
            );
        }

        if (!Loader::includeModule('iblock') || !Loader::includeModule('crm')) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_ERR_MODULES'),
                'MODULE_NOT_FOUND',
                \CRestServer::STATUS_INTERNAL
            );
        }

        $connection = Application::getConnection();
        if (!$connection->isTableExists(CarTable::getTableName())) {
            throw new RestException(
                (string)Loc::getMessage('OTUS_AS_REST_ERR_TABLE_MISSING'),
                'TABLE_NOT_FOUND',
                \CRestServer::STATUS_INTERNAL
            );
        }
    }

    /**
     * Выбирает сделки CRM по ID автомобиля без проверки прав доступа к разделу CRM.
     *
     * @param int $carId ID автомобиля.
     * @param bool $onlyActive Выбирать только незакрытые сделки (STAGE_SEMANTIC_ID = P).
     * @return array<int, array<string, mixed>>
     */
    private static function fetchDealsByCarId(int $carId, bool $onlyActive): array
    {
        $filter = array(
            '=' . DealDuplicateGuard::CAR_FIELD_CODE => $carId,
        );
        if ($onlyActive) {
            $filter['=STAGE_SEMANTIC_ID'] = 'P';
        }

        if (class_exists(DealCategory::class)) {
            $savedCatId = (int)Option::get('otus.autoservice', 'service_deal_category_id', '-1');
            if ($savedCatId >= 0) {
                $filter['=CATEGORY_ID'] = $savedCatId;
            }
        }

        $deals = array();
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
            'filter' => $filter,
            'order' => array('ID' => 'DESC'),
        ));

        while ($row = $res->fetch()) {
            $deals[] = array(
                'ID' => (int)$row['ID'],
                'TITLE' => (string)$row['TITLE'],
                'STAGE_ID' => (string)$row['STAGE_ID'],
                'STAGE_SEMANTIC_ID' => (string)$row['STAGE_SEMANTIC_ID'],
                'OPPORTUNITY' => (float)$row['OPPORTUNITY'],
                'CURRENCY_ID' => (string)$row['CURRENCY_ID'],
                'DATE_CREATE' => is_object($row['DATE_CREATE']) ? $row['DATE_CREATE']->format('Y-m-d H:i:s') : (string)$row['DATE_CREATE'],
                'ASSIGNED_BY_ID' => (int)$row['ASSIGNED_BY_ID'],
            );
        }

        return $deals;
    }

    /**
     * Форматирует запись автомобиля для ответа REST API.
     *
     * @param array<string, mixed> $row Строка из выборки CarTable.
     * @return array<string, mixed>
     */
    private static function formatCarRecord(array $row): array
    {
        return array(
            'ID' => (int)$row['ID'],
            'CONTACT_ID' => (int)$row['CONTACT_ID'],
            'OWNER_NAME' => trim((string)($row['CONTACT_LAST_NAME'] ?? '') . ' ' . (string)($row['CONTACT_NAME'] ?? '')),
            'BRAND_ID' => (int)$row['BRAND_ID'],
            'BRAND_NAME' => (string)($row['BRAND_NAME'] ?? ''),
            'MODEL_ID' => (int)$row['MODEL_ID'],
            'MODEL_NAME' => (string)($row['MODEL_NAME'] ?? ''),
            'COLOR_ID' => (int)$row['COLOR_ID'],
            'COLOR_NAME' => (string)($row['COLOR_NAME'] ?? ''),
            'YEAR' => (int)$row['YEAR'],
            'LICENSE_PLATE' => (string)$row['LICENSE_PLATE'],
            'MILEAGE' => (int)$row['MILEAGE'],
            'VIN' => $row['VIN'] !== null ? (string)$row['VIN'] : '',
            'DATE_CREATE' => is_object($row['DATE_CREATE']) ? $row['DATE_CREATE']->format('Y-m-d H:i:s') : (string)$row['DATE_CREATE'],
        );
    }

    /**
     * Выполняет сквозное JSON-логирование запросов и ответов REST API через ModuleLogger.
     *
     * @param string $method Название REST-метода.
     * @param string $direction Тип записи (REQUEST, RESPONSE, ERROR).
     * @param array<string, mixed> $payload Данные для логирования.
     * @return void
     */
    private static function logRestCall(string $method, string $direction, array $payload): void
    {
        global $USER;

        $userId = (is_object($USER) && $USER->IsAuthorized()) ? (int)$USER->GetID() : 0;
        $jsonPayload = (string)json_encode($payload, JSON_UNESCAPED_UNICODE);

        (new ModuleLogger())->info('REST ' . $direction . ' [' . $method . '] (USER_ID=' . $userId . '): ' . $jsonPayload);
    }
}
