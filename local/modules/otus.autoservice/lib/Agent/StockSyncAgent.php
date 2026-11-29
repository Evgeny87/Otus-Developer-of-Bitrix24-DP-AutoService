<?php

namespace Otus\Autoservice\Agent;

use Otus\Autoservice\Integration\StockSyncService;

/**
 * Агент Битрикс24 для периодической синхронизации остатков запчастей на хитах.
 */
class StockSyncAgent
{
    /**
     * Запускает пакетный обмен остатками согласно настройкам модуля и возвращает строку для повторного вызова.
     *
     * @return string
     */
    public static function run(): string
    {
        $service = new StockSyncService();
        $service->syncBatch(null, 'agent');

        return '\\Otus\\Autoservice\\Agent\\StockSyncAgent::run();';
    }
}
