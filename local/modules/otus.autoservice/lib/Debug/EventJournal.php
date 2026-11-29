<?php

namespace Otus\Autoservice\Debug;

/**
 * Класс для записи ключевых бизнес-событий модуля в штатный Журнал событий Битрикс24 (b_event_log).
 */
class EventJournal
{
    public const MODULE_ID = 'otus.autoservice';

    public const TYPE_STOCK_SYNC = 'OTUS_AS_STOCK_SYNC';
    public const TYPE_AUTO_PURCHASE = 'OTUS_AS_AUTO_PURCHASE';
    public const TYPE_STOCK_ERROR = 'OTUS_AS_STOCK_ERROR';
    public const TYPE_DEAL_BLOCKED = 'OTUS_AS_DEAL_BLOCKED';
    public const TYPE_PURCHASE_DECISION = 'OTUS_AS_PURCHASE_DECISION';

    /**
     * Добавляет запись в штатный журнал событий Битрикс24.
     *
     * @param string $auditTypeId Код типа события (константы TYPE_*).
     * @param string $description Подробное описание события.
     * @param string|int $itemId Идентификатор связанной сущности (ID товара, сделки или заявки).
     * @param string $severity Уровень важности ('INFO', 'WARNING', 'ERROR').
     * @return void
     */
    public static function add(
        string $auditTypeId,
        string $description,
        string|int $itemId = '',
        string $severity = 'INFO'
    ): void {
        \CEventLog::Add(array(
            'SEVERITY' => $severity,
            'AUDIT_TYPE_ID' => $auditTypeId,
            'MODULE_ID' => self::MODULE_ID,
            'ITEM_ID' => (string)$itemId,
            'DESCRIPTION' => $description,
        ));
    }
}
