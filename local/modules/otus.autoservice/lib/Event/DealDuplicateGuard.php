<?php

namespace Otus\Autoservice\Event;

use Bitrix\Crm\Category\DealCategory;
use Bitrix\Crm\DealTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Otus\Autoservice\Debug\EventJournal;
use Otus\Autoservice\Debug\ModuleLogger;
use Otus\Autoservice\Model\CarTable;

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

/**
 * Контроль обязательности автомобиля, сверка владельца и блокировка дублей незакрытых заказ-нарядов.
 */
class DealDuplicateGuard
{
    public const MODULE_ID = 'otus.autoservice';
    public const CAR_FIELD_CODE = 'UF_CRM_OTUS_CAR_ID';

    /**
     * Выполняет проверку выбранного автомобиля для штатного метода checkFields пользовательского поля.
     *
     * @param int $carId ID автомобиля.
     * @param int $dealId ID сделки (0 при создании/копировании).
     * @return string|null Текст ошибки или null, если проверка пройдена.
     */
    public static function checkCarForUserField(int $carId, int $dealId = 0): ?string
    {
        if ($carId <= 0 || !Loader::includeModule('crm') || !Loader::includeModule('otus.autoservice')) {
            return null;
        }

        $serviceCategoryId = self::resolveServiceCategoryId();
        if ($serviceCategoryId < 0) {
            return null;
        }

        $duplicateFilter = array(
            '=CATEGORY_ID' => $serviceCategoryId,
            '=STAGE_SEMANTIC_ID' => 'P',
            '=' . self::CAR_FIELD_CODE => $carId,
        );
        if ($dealId > 0) {
            $duplicateFilter['!=ID'] = $dealId;
        }

        $activeDeal = DealTable::getList(array(
            'select' => array('ID', 'TITLE', 'ASSIGNED_BY_ID'),
            'filter' => $duplicateFilter,
            'order' => array('ID' => 'DESC'),
            'limit' => 1,
        ))->fetch();

        if (!$activeDeal) {
            return null;
        }

        $carRow = CarTable::getList(array(
            'select' => array('ID', 'LICENSE_PLATE', 'BRAND_NAME' => 'BRAND.NAME', 'MODEL_NAME' => 'MODEL.NAME'),
            'filter' => array('=ID' => $carId),
            'limit' => 1,
        ))->fetch();

        $carTitle = $carRow
            ? trim((string)$carRow['BRAND_NAME'] . ' ' . (string)$carRow['MODEL_NAME']) . ' (' . (string)$carRow['LICENSE_PLATE'] . ')'
            : 'ID #' . $carId;
        $activeDealId = (int)$activeDeal['ID'];
        $activeDealTitle = (string)$activeDeal['TITLE'];

        $errorText = "Автомобиль {$carTitle} уже находится в работе по незакрытому заказ-наряду #{$activeDealId} («{$activeDealTitle}»).";

        self::notifyResponsibleAboutDuplicate(
            array(),
            array('ASSIGNED_BY_ID' => (int)($activeDeal['ASSIGNED_BY_ID'] ?? 0)),
            $carTitle,
            $activeDealId,
            $activeDealTitle
        );

        return $errorText;
    }

    /**
     * Перехватывает добавление новой сделки в CRM.
     *
     * @param array<string, mixed> $fields Поля создаваемой сделки.
     * @return bool
     */
    public static function onBeforeDealAdd(array &$fields): bool
    {
        return self::validateDeal($fields, 0);
    }

    /**
     * Перехватывает изменение существующей сделки в CRM.
     *
     * @param array<string, mixed> $fields Поля обновляемой сделки.
     * @return bool
     */
    public static function onBeforeDealUpdate(array &$fields): bool
    {
        $dealId = (int)($fields['ID'] ?? 0);
        return self::validateDeal($fields, $dealId);
    }

    /**
     * Выполняет комплексную проверку заказ-наряда перед сохранением.
     *
     * @param array<string, mixed> $fields Поля сделки.
     * @param int $dealId ID сделки (0 при создании).
     * @return bool
     */
    private static function validateDeal(array &$fields, int $dealId): bool
    {
        try {
            return self::doValidateDeal($fields, $dealId);
        } catch (\Throwable $e) {
            ModuleLogger::error('Ошибка в DealDuplicateGuard::validateDeal: ' . $e->getMessage());
            return self::rejectSave($fields, 'Ошибка проверки заказ-наряда: ' . $e->getMessage());
        }
    }

    private static function doValidateDeal(array &$fields, int $dealId): bool
    {
        if (!Loader::includeModule('crm') || !Loader::includeModule('otus.autoservice')) {
            return true;
        }

        $serviceCategoryId = self::resolveServiceCategoryId();
        if ($serviceCategoryId < 0) {
            return true;
        }

        $currentDeal = array();
        if ($dealId > 0) {
            $currentDeal = DealTable::getList(array(
                'select' => array('ID', 'CATEGORY_ID', 'STAGE_SEMANTIC_ID', 'CONTACT_ID', 'ASSIGNED_BY_ID', self::CAR_FIELD_CODE),
                'filter' => array('=ID' => $dealId),
                'limit' => 1,
            ))->fetch() ?: array();
        }

        $categoryId = array_key_exists('CATEGORY_ID', $fields)
            ? (int)$fields['CATEGORY_ID']
            : (int)($currentDeal['CATEGORY_ID'] ?? 0);

        if ($categoryId !== $serviceCategoryId) {
            return true;
        }

        $stageSemantic = self::resolveStageSemantic($fields, $currentDeal);
        if ($stageSemantic !== '' && $stageSemantic !== 'P') {
            return true;
        }

        $carId = array_key_exists(self::CAR_FIELD_CODE, $fields)
            ? (int)$fields[self::CAR_FIELD_CODE]
            : (int)($currentDeal[self::CAR_FIELD_CODE] ?? 0);

        if ($carId <= 0 && $dealId === 0) {
            if (!empty($_REQUEST[self::CAR_FIELD_CODE])) {
                $carId = (int)$_REQUEST[self::CAR_FIELD_CODE];
            } elseif (!empty($_SERVER['HTTP_REFERER'])) {
                $refQuery = (string)parse_url((string)$_SERVER['HTTP_REFERER'], PHP_URL_QUERY);
                parse_str($refQuery, $refParams);
                if (!empty($refParams[self::CAR_FIELD_CODE])) {
                    $carId = (int)$refParams[self::CAR_FIELD_CODE];
                }
            }
            if ($carId > 0) {
                $fields[self::CAR_FIELD_CODE] = $carId;
            }
        }

        $isCarRequired = Option::get(self::MODULE_ID, 'require_car_in_service_deal', 'Y') === 'Y';
        if ($carId <= 0) {
            if ($isCarRequired) {
                $errMsg = (string)Loc::getMessage('OTUS_AS_GUARD_ERR_CAR_REQUIRED');
                if ($errMsg === '') {
                    $errMsg = 'Для заказ-наряда в воронке «Сервисное обслуживание» необходимо выбрать автомобиль клиента!';
                }
                return self::rejectSave($fields, $errMsg);
            }
            return true;
        }

        $carRow = CarTable::getList(array(
            'select' => array(
                'ID',
                'CONTACT_ID',
                'LICENSE_PLATE',
                'BRAND_NAME' => 'BRAND.NAME',
                'MODEL_NAME' => 'MODEL.NAME',
            ),
            'filter' => array('=ID' => $carId),
            'limit' => 1,
        ))->fetch();

        if (!$carRow) {
            return self::rejectSave(
                $fields,
                (string)Loc::getMessage('OTUS_AS_GUARD_ERR_CAR_NOT_FOUND', array('#ID#' => $carId))
            );
        }

        $contactId = array_key_exists('CONTACT_ID', $fields)
            ? (int)$fields['CONTACT_ID']
            : (int)($currentDeal['CONTACT_ID'] ?? 0);

        $carOwnerId = (int)$carRow['CONTACT_ID'];
        if ($contactId > 0 && $carOwnerId > 0 && $contactId !== $carOwnerId) {
            return self::rejectSave(
                $fields,
                (string)Loc::getMessage('OTUS_AS_GUARD_ERR_OWNER_MISMATCH')
            );
        }

        $duplicateFilter = array(
            '=CATEGORY_ID' => $serviceCategoryId,
            '=STAGE_SEMANTIC_ID' => 'P',
            '=' . self::CAR_FIELD_CODE => $carId,
        );
        if ($dealId > 0) {
            $duplicateFilter['!=ID'] = $dealId;
        }

        $activeDeal = DealTable::getList(array(
            'select' => array('ID', 'TITLE', 'STAGE_ID', 'ASSIGNED_BY_ID'),
            'filter' => $duplicateFilter,
            'order' => array('ID' => 'DESC'),
            'limit' => 1,
        ))->fetch();

        if ($activeDeal) {
            $carTitle = trim((string)$carRow['BRAND_NAME'] . ' ' . (string)$carRow['MODEL_NAME'])
                . ' (' . (string)$carRow['LICENSE_PLATE'] . ')';
            $activeDealId = (int)$activeDeal['ID'];
            $activeDealTitle = (string)$activeDeal['TITLE'];

            $errorText = (string)Loc::getMessage('OTUS_AS_GUARD_ERR_DUPLICATE_DEAL', array(
                '#CAR#' => $carTitle,
                '#DEAL_ID#' => $activeDealId,
                '#DEAL_TITLE#' => $activeDealTitle,
            ));
            if ($errorText === '') {
                $errorText = "Автомобиль {$carTitle} уже находится в работе по незакрытому заказ-наряду #{$activeDealId} («{$activeDealTitle}»).";
            }

            $assignedById = (int)($fields['ASSIGNED_BY_ID'] ?? $currentDeal['ASSIGNED_BY_ID'] ?? 0);
            $lightFields = array('ASSIGNED_BY_ID' => $assignedById);
            $lightCurrent = array('ASSIGNED_BY_ID' => $assignedById);
            \Bitrix\Main\Application::getInstance()->addBackgroundJob(function () use (
                $lightFields,
                $lightCurrent,
                $carTitle,
                $activeDealId,
                $activeDealTitle
            ) {
                self::notifyResponsibleAboutDuplicate(
                    $lightFields,
                    $lightCurrent,
                    $carTitle,
                    $activeDealId,
                    $activeDealTitle
                );
            });

            ModuleLogger::warning('Блокировка дубля заказ-наряда по автомобилю.', array(
                'car_id' => $carId,
                'plate' => $carRow['LICENSE_PLATE'],
                'existing_deal_id' => $activeDealId,
                'attempted_deal_id' => $dealId,
            ));
            EventJournal::add(
                'OTUS_AS_DEAL_DUPLICATE_BLOCKED',
                'CRM_DEAL',
                (string)$activeDealId,
                $errorText,
                'WARNING'
            );
            return self::rejectSave($fields, $errorText);
        }

        return true;
    }

    /**
     * Возвращает ID воронки сделок «Сервисное обслуживание».
     *
     * @return int
     */
    private static function resolveServiceCategoryId(): int
    {
        $savedId = (int)Option::get(self::MODULE_ID, 'service_deal_category_id', '-1');
        if ($savedId >= 0) {
            return $savedId;
        }

        if (!class_exists(DealCategory::class)) {
            return -1;
        }

        foreach (DealCategory::getAll(true) as $category) {
            $name = mb_strtolower(trim((string)($category['NAME'] ?? '')));
            if (mb_strpos($name, 'сервисн') !== false) {
                $catId = (int)$category['ID'];
                Option::set(self::MODULE_ID, 'service_deal_category_id', (string)$catId);
                return $catId;
            }
        }

        return -1;
    }

    /**
     * Определяет семантику стадии сделки (P — в работе, S — успех, F — провал).
     *
     * @param array<string, mixed> $fields Входные поля сделки.
     * @param array<string, mixed> $currentDeal Текущая запись сделки из БД.
     * @return string
     */
    private static function resolveStageSemantic(array $fields, array $currentDeal): string
    {
        if (!empty($fields['STAGE_ID'])) {
            $semantics = \CCrmDeal::GetStageSemantics((string)$fields['STAGE_ID']);
            if ($semantics === 'process') {
                return 'P';
            }
            if ($semantics === 'success') {
                return 'S';
            }
            if ($semantics === 'failure') {
                return 'F';
            }
        }

        return (string)($currentDeal['STAGE_SEMANTIC_ID'] ?? 'P');
    }

    /**
     * Отправляет уведомление ответственному о попытке создать дублирующий заказ-наряд.
     *
     * @param array<string, mixed> $fields Входные поля сделки.
     * @param array<string, mixed> $currentDeal Текущие поля сделки.
     * @param string $carTitle Название и номер автомобиля.
     * @param int $activeDealId ID уже открытой сделки.
     * @param string $activeDealTitle Название уже открытой сделки.
     * @return void
     */
    private static function notifyResponsibleAboutDuplicate(
        array $fields,
        array $currentDeal,
        string $carTitle,
        int $activeDealId,
        string $activeDealTitle
    ): void {
        global $USER;

        if (!Loader::includeModule('im')) {
            return;
        }

        $targetUserId = (int)($fields['ASSIGNED_BY_ID'] ?? $currentDeal['ASSIGNED_BY_ID'] ?? 0);
        if ($targetUserId <= 0 && is_object($USER)) {
            $targetUserId = (int)$USER->GetID();
        }
        if ($targetUserId <= 0) {
            return;
        }

        $dealUrl = '/crm/deal/details/' . $activeDealId . '/';
        $message = (string)Loc::getMessage('OTUS_AS_GUARD_NOTIFY_DUPLICATE', array(
            '#CAR#' => $carTitle,
            '#DEAL_LINK#' => '[url=' . $dealUrl . ']#' . $activeDealId . ' «' . $activeDealTitle . '»[/url]',
        ));
        if ($message === '') {
            $message = "Заблокирована попытка создать дублирующий заказ-наряд по автомобилю {$carTitle}. Активный заказ-наряд: [url={$dealUrl}]#{$activeDealId} «{$activeDealTitle}»[/url].";
        }

        try {
            if (class_exists('\CIMNotify')) {
                \CIMNotify::Add(array(
                    'TO_USER_ID' => $targetUserId,
                    'FROM_USER_ID' => 0,
                    'NOTIFY_TYPE' => defined('IM_NOTIFY_SYSTEM') ? IM_NOTIFY_SYSTEM : 4,
                    'NOTIFY_MODULE' => self::MODULE_ID,
                    'NOTIFY_EVENT' => 'duplicate_deal_blocked',
                    'NOTIFY_MESSAGE' => $message,
                ));
            }
        } catch (\Throwable $e) {
            ModuleLogger::warning('Не удалось отправить уведомление im о дубле заказ-наряда.', array(
                'error' => $e->getMessage(),
            ));
        }
    }

    /**
     * Записывает сообщение об ошибке в механизм CRM и прерывает сохранение сделки.
     *
     * @param array<string, mixed> $fields Поля сделки.
     * @param string $message Текст ошибки.
     * @return bool
     */
    private static function rejectSave(array &$fields, string $message): bool
    {
        global $APPLICATION;
        $cleanMessage = trim(preg_replace('/\s+/u', ' ', strip_tags($message)));
        if ($cleanMessage === '') {
            $cleanMessage = 'Сохранение заказ-наряда заблокировано правилами контроля автосервиса.';
        }
        $taggedMessage = '[OTUS_DUPLICATE_BLOCKED] ' . $cleanMessage;
        $fields['RESULT_MESSAGE'] = $taggedMessage;
        if (is_object($APPLICATION)) {
            $APPLICATION->ResetException();
            $APPLICATION->ThrowException($taggedMessage);
        }
        return false;
    }
}
