<?php

namespace Otus\Autoservice\Validation;

use Bitrix\Crm\ContactTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Error;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Result;
use Otus\Autoservice\Model\CarTable;

Loc::loadMessages(__FILE__);

/**
 * Единый центр конфигурации и строгой валидации данных автомобилей «Гаража».
 */
class CarValidator
{
    private const MODULE_ID = 'otus.autoservice';

    /**
     * Возвращает единую конфигурацию всех правил валидации автомобиля.
     * Все ограничения и регулярные выражения настраиваются исключительно здесь.
     *
     * @return array<string, mixed>
     */
    public static function getRulesConfig(): array
    {
        return array(
            'year' => array(
                'min' => 1950,
                'max' => (int)date('Y') + 1,
            ),
            'mileage' => array(
                'min' => 0,
                'max' => 5000000,
                'forbid_decrease' => true,
            ),
            'license_plate' => array(
                'min_length' => 6,
                'max_length' => 15,
                // Строгий формат гос. номеров (стандарт РФ: буква + 3 цифры + 2 буквы + 2-3 цифры региона, кириллица/латиница)
                'pattern' => '/^[АВЕКМНОРСТУХABEKMHOPCTYX]\d{3}[АВЕКМНОРСТУХABEKMHOPCTYX]{2}\d{2,3}$/u',
                'unique' => true,
            ),
            'vin' => array(
                'required' => false,
                'length' => 17,
                // Стандарт ISO 3779: только заглавные латинские буквы (без I, O, Q) и цифры
                'pattern' => '/^[A-HJ-NPR-Z0-9]{17}$/',
                'unique' => true,
            ),
        );
    }

    /**
     * Нормализует входные поля автомобиля перед валидацией и сохранением.
     *
     * @param array<string, mixed> $fields Массив полей записи.
     * @return array<string, mixed>
     */
    public static function normalizeFields(array $fields): array
    {
        if (array_key_exists('LICENSE_PLATE', $fields) && $fields['LICENSE_PLATE'] !== null) {
            $plate = mb_strtoupper(trim((string)$fields['LICENSE_PLATE']));
            $plate = (string)preg_replace('/[\s\-]+/u', '', $plate);
            $fields['LICENSE_PLATE'] = $plate;
        }

        if (array_key_exists('VIN', $fields)) {
            $vin = mb_strtoupper(trim((string)$fields['VIN']));
            $vin = (string)preg_replace('/[\s\-]+/u', '', $vin);
            $fields['VIN'] = ($vin === '') ? null : $vin;
        }

        if (array_key_exists('YEAR', $fields) && $fields['YEAR'] !== null && $fields['YEAR'] !== '') {
            $fields['YEAR'] = (int)$fields['YEAR'];
        }

        if (array_key_exists('MILEAGE', $fields) && $fields['MILEAGE'] !== null && $fields['MILEAGE'] !== '') {
            $fields['MILEAGE'] = (int)$fields['MILEAGE'];
        }

        foreach (array('CONTACT_ID', 'BRAND_ID', 'MODEL_ID', 'COLOR_ID') as $intKey) {
            if (array_key_exists($intKey, $fields) && $fields[$intKey] !== null && $fields[$intKey] !== '') {
                $fields[$intKey] = (int)$fields[$intKey];
            }
        }

        return $fields;
    }

    /**
     * Выполняет полную строгую проверку полей автомобиля при добавлении или обновлении.
     *
     * @param array<string, mixed> $fields Проверяемые поля.
     * @param int|null $excludeCarId ID текущей записи при обновлении (null при создании).
     * @return Result
     */
    public static function validate(array $fields, ?int $excludeCarId = null): Result
    {
        $result = new Result();
        $rules = self::getRulesConfig();
        $isUpdate = ($excludeCarId !== null && $excludeCarId > 0);

        $currentRow = array();
        if ($isUpdate) {
            $currentRow = CarTable::getByPrimary($excludeCarId)->fetch() ?: array();
            if (empty($currentRow)) {
                $result->addError(new Error(Loc::getMessage('OTUS_AS_VAL_CAR_NOT_FOUND')));
                return $result;
            }
        }

        $effectiveData = array_merge($currentRow, $fields);

        self::validateRequiredFields($effectiveData, $result);
        self::validateContact($effectiveData, $result);
        self::validateReferences($effectiveData, $result);
        self::validateYear($effectiveData, $rules['year'], $result);
        self::validateMileage($effectiveData, $currentRow, $isUpdate, $rules['mileage'], $result);
        self::validateLicensePlate($effectiveData, $excludeCarId, $rules['license_plate'], $result);
        self::validateVin($effectiveData, $excludeCarId, $rules['vin'], $result);

        return $result;
    }

    /**
     * Проверяет заполненность всех обязательных полей автомобиля.
     *
     * @param array<string, mixed> $data Итоговые данные записи.
     * @param Result $result Объект результата валидации.
     * @return void
     */
    private static function validateRequiredFields(array $data, Result $result): void
    {
        $requiredMap = array(
            'CONTACT_ID' => 'OTUS_AS_VAL_REQ_CONTACT',
            'BRAND_ID' => 'OTUS_AS_VAL_REQ_BRAND',
            'MODEL_ID' => 'OTUS_AS_VAL_REQ_MODEL',
            'COLOR_ID' => 'OTUS_AS_VAL_REQ_COLOR',
            'YEAR' => 'OTUS_AS_VAL_REQ_YEAR',
            'LICENSE_PLATE' => 'OTUS_AS_VAL_REQ_PLATE',
            'MILEAGE' => 'OTUS_AS_VAL_REQ_MILEAGE',
        );

        foreach ($requiredMap as $fieldCode => $langCode) {
            if (!isset($data[$fieldCode]) || $data[$fieldCode] === '' || $data[$fieldCode] === null) {
                $result->addError(new Error(Loc::getMessage($langCode)));
            }
        }
    }

    /**
     * Проверяет существование клиента (контакта CRM).
     *
     * @param array<string, mixed> $data Итоговые данные записи.
     * @param Result $result Объект результата валидации.
     * @return void
     */
    private static function validateContact(array $data, Result $result): void
    {
        $contactId = (int)($data['CONTACT_ID'] ?? 0);
        if ($contactId <= 0) {
            return;
        }

        if (!Loader::includeModule('crm')) {
            $result->addError(new Error(Loc::getMessage('OTUS_AS_ERR_MODULES')));
            return;
        }

        $exists = ContactTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=ID' => $contactId),
            'limit' => 1,
        ))->fetch();

        if (!$exists) {
            $result->addError(new Error(
                (string)Loc::getMessage('OTUS_AS_VAL_CONTACT_NOT_EXISTS', array('#ID#' => $contactId))
            ));
        }
    }

    /**
     * Проверяет существование марки, модели, цвета и строгую принадлежность модели выбранной марке.
     *
     * @param array<string, mixed> $data Итоговые данные записи.
     * @param Result $result Объект результата валидации.
     * @return void
     */
    private static function validateReferences(array $data, Result $result): void
    {
        if (!Loader::includeModule('iblock')) {
            $result->addError(new Error(Loc::getMessage('OTUS_AS_ERR_MODULES')));
            return;
        }

        $brandsIblockId = (int)Option::get(self::MODULE_ID, 'brands_iblock_id', '0');
        $modelsIblockId = (int)Option::get(self::MODULE_ID, 'models_iblock_id', '0');
        $colorsIblockId = (int)Option::get(self::MODULE_ID, 'colors_iblock_id', '0');

        $brandId = (int)($data['BRAND_ID'] ?? 0);
        $modelId = (int)($data['MODEL_ID'] ?? 0);
        $colorId = (int)($data['COLOR_ID'] ?? 0);

        if ($brandId > 0 && !self::iblockElementExists($brandsIblockId, $brandId)) {
            $result->addError(new Error(Loc::getMessage('OTUS_AS_VAL_INVALID_BRAND')));
        }

        if ($colorId > 0 && !self::iblockElementExists($colorsIblockId, $colorId)) {
            $result->addError(new Error(Loc::getMessage('OTUS_AS_VAL_INVALID_COLOR')));
        }

        if ($modelId > 0) {
            if (!self::iblockElementExists($modelsIblockId, $modelId)) {
                $result->addError(new Error(Loc::getMessage('OTUS_AS_VAL_INVALID_MODEL')));
            } elseif ($brandId > 0 && $modelsIblockId > 0) {
                $propRes = \CIBlockElement::GetProperty(
                    $modelsIblockId,
                    $modelId,
                    array('sort' => 'asc'),
                    array('CODE' => 'BRAND')
                );
                $propRow = $propRes->Fetch();
                $linkedBrandId = $propRow ? (int)$propRow['VALUE'] : 0;

                if ($linkedBrandId !== $brandId) {
                    $result->addError(new Error(Loc::getMessage('OTUS_AS_VAL_MODEL_BRAND_MISMATCH')));
                }
            }
        }
    }

    /**
     * Проверяет наличие элемента в указанном инфоблоке.
     *
     * @param int $iblockId ID инфоблока.
     * @param int $elementId ID элемента.
     * @return bool
     */
    private static function iblockElementExists(int $iblockId, int $elementId): bool
    {
        if ($iblockId <= 0 || $elementId <= 0) {
            return false;
        }

        $row = ElementTable::getList(array(
            'select' => array('ID'),
            'filter' => array(
                '=IBLOCK_ID' => $iblockId,
                '=ID' => $elementId,
            ),
            'limit' => 1,
        ))->fetch();

        return (bool)$row;
    }

    /**
     * Проверяет диапазон года выпуска автомобиля.
     *
     * @param array<string, mixed> $data Итоговые данные записи.
     * @param array<string, int> $yearRules Правила проверки года.
     * @param Result $result Объект результата валидации.
     * @return void
     */
    private static function validateYear(array $data, array $yearRules, Result $result): void
    {
        if (!isset($data['YEAR']) || $data['YEAR'] === '' || $data['YEAR'] === null) {
            return;
        }

        $year = (int)$data['YEAR'];
        if ($year < $yearRules['min'] || $year > $yearRules['max']) {
            $result->addError(new Error(
                (string)Loc::getMessage('OTUS_AS_VAL_YEAR_RANGE', array(
                    '#MIN#' => $yearRules['min'],
                    '#MAX#' => $yearRules['max'],
                ))
            ));
        }
    }

    /**
     * Проверяет корректность пробега и запрет на его уменьшение при обновлении.
     *
     * @param array<string, mixed> $data Итоговые данные записи.
     * @param array<string, mixed> $currentRow Текущая запись из БД.
     * @param bool $isUpdate Признак обновления записи.
     * @param array<string, mixed> $mileageRules Правила проверки пробега.
     * @param Result $result Объект результата валидации.
     * @return void
     */
    private static function validateMileage(
        array $data,
        array $currentRow,
        bool $isUpdate,
        array $mileageRules,
        Result $result
    ): void {
        if (!isset($data['MILEAGE']) || $data['MILEAGE'] === '' || $data['MILEAGE'] === null) {
            return;
        }

        $mileage = (int)$data['MILEAGE'];
        if ($mileage < (int)$mileageRules['min'] || $mileage > (int)$mileageRules['max']) {
            $result->addError(new Error(
                (string)Loc::getMessage('OTUS_AS_VAL_MILEAGE_RANGE', array(
                    '#MIN#' => $mileageRules['min'],
                    '#MAX#' => $mileageRules['max'],
                ))
            ));
            return;
        }

        if ($isUpdate && !empty($mileageRules['forbid_decrease']) && isset($currentRow['MILEAGE'])) {
            $oldMileage = (int)$currentRow['MILEAGE'];
            if ($mileage < $oldMileage) {
                $result->addError(new Error(
                    (string)Loc::getMessage('OTUS_AS_VAL_MILEAGE_DECREASE', array(
                        '#OLD#' => $oldMileage,
                        '#NEW#' => $mileage,
                    ))
                ));
            }
        }
    }

    /**
     * Проверяет формат и уникальность государственного регистрационного номера.
     *
     * @param array<string, mixed> $data Итоговые данные записи.
     * @param int|null $excludeCarId Исключаемый ID автомобиля при обновлении.
     * @param array<string, mixed> $plateRules Правила проверки гос. номера.
     * @param Result $result Объект результата валидации.
     * @return void
     */
    private static function validateLicensePlate(
        array $data,
        ?int $excludeCarId,
        array $plateRules,
        Result $result
    ): void {
        $plate = (string)($data['LICENSE_PLATE'] ?? '');
        if ($plate === '') {
            return;
        }

        $length = mb_strlen($plate);
        if (
            $length < (int)$plateRules['min_length']
            || $length > (int)$plateRules['max_length']
            || !preg_match((string)$plateRules['pattern'], $plate)
        ) {
            $result->addError(new Error(
                (string)Loc::getMessage('OTUS_AS_VAL_PLATE_FORMAT', array('#PLATE#' => $plate))
            ));
            return;
        }

        if (!empty($plateRules['unique'])) {
            $filter = array('=LICENSE_PLATE' => $plate);
            if ($excludeCarId !== null && $excludeCarId > 0) {
                $filter['!=ID'] = $excludeCarId;
            }

            $duplicate = CarTable::getList(array(
                'select' => array('ID'),
                'filter' => $filter,
                'limit' => 1,
            ))->fetch();

            if ($duplicate) {
                $result->addError(new Error(
                    (string)Loc::getMessage('OTUS_AS_VAL_PLATE_DUPLICATE', array('#PLATE#' => $plate))
                ));
            }
        }
    }

    /**
     * Проверяет формат и уникальность VIN-кода (если он заполнен).
     *
     * @param array<string, mixed> $data Итоговые данные записи.
     * @param int|null $excludeCarId Исключаемый ID автомобиля при обновлении.
     * @param array<string, mixed> $vinRules Правила проверки VIN.
     * @param Result $result Объект результата валидации.
     * @return void
     */
    private static function validateVin(
        array $data,
        ?int $excludeCarId,
        array $vinRules,
        Result $result
    ): void {
        $vin = (string)($data['VIN'] ?? '');
        if ($vin === '') {
            if (!empty($vinRules['required'])) {
                $result->addError(new Error(Loc::getMessage('OTUS_AS_VAL_VIN_REQUIRED')));
            }
            return;
        }

        if (
            mb_strlen($vin) !== (int)$vinRules['length']
            || !preg_match((string)$vinRules['pattern'], $vin)
        ) {
            $result->addError(new Error(
                (string)Loc::getMessage('OTUS_AS_VAL_VIN_FORMAT', array('#VIN#' => $vin))
            ));
            return;
        }

        if (!empty($vinRules['unique'])) {
            $filter = array('=VIN' => $vin);
            if ($excludeCarId !== null && $excludeCarId > 0) {
                $filter['!=ID'] = $excludeCarId;
            }

            $duplicate = CarTable::getList(array(
                'select' => array('ID'),
                'filter' => $filter,
                'limit' => 1,
            ))->fetch();

            if ($duplicate) {
                $result->addError(new Error(
                    (string)Loc::getMessage('OTUS_AS_VAL_VIN_DUPLICATE', array('#VIN#' => $vin))
                ));
            }
        }
    }
}
