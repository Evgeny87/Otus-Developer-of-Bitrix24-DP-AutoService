<?php

namespace Otus\Autoservice\Integration;

use Bitrix\Catalog\CatalogIblockTable;
use Bitrix\Catalog\Model\Price;
use Bitrix\Catalog\Model\Product;
use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Crm\Service\Container;
use Bitrix\Crm\StatusTable;
use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UserTable;
use Bitrix\Main\Web\HttpClient;
use GuzzleHttp\Client as GuzzleClient;
use Otus\Autoservice\Debug\EventJournal;
use Otus\Autoservice\Debug\ModuleLogger;

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

/**
 * Сервис синхронизации остатков автозапчастей с внешним API и автоматического формирования закупок.
 */
class StockSyncService
{
    public const MODULE_ID = 'otus.autoservice';
    public const PURCHASE_SP_NAME = 'PurchaseRequest';
    public const AUTO_PURCHASE_QUANTITY = 10;
    public const MIN_BATCH_LIMIT = 1;
    public const MAX_BATCH_LIMIT = 50;
    public const MAX_PACKET_DELAY = 180;

    private ModuleLogger $logger;

    /**
     * Инициализирует сервис синхронизации и подключает модульный PSR-3 логгер.
     */
    public function __construct()
    {
        $this->logger = new ModuleLogger();
    }

    /**
     * Выполняет потоковый пакетный обход товаров (ID > курсор) с паузой sleep между HTTP-пакетами.
     *
     * @param int|null $batchLimit Размер одного пакета (1..50). Если null — берется из настроек модуля.
     * @param string $trigger Источник запуска ('agent' или 'manual').
     * @param int|null $packetDelay Пауза между пакетами в секундах (0..MAX_PACKET_DELAY). Если null — из настроек.
     * @return array<string, mixed>
     * @throws \InvalidArgumentException Если размер пакета или пауза выходят за допустимые границы.
     */
    public function syncBatch(?int $batchLimit = null, string $trigger = 'manual', ?int $packetDelay = null): array
    {
        $limit = $this->validateAndResolveBatchLimit($batchLimit);
        $delaySeconds = $this->validateAndResolvePacketDelay($packetDelay);

        $cursorBefore = (int)Option::get(self::MODULE_ID, 'last_synced_product_id', '0');
        $scopeMode = (string)Option::get(self::MODULE_ID, 'sync_scope_mode', 'all');
        $sectionId = $scopeMode === 'section' ? (int)Option::get(self::MODULE_ID, 'sync_section_id', '0') : 0;

        if ($scopeMode === 'section' && $sectionId <= 0) {
            $scopeMode = 'all';
            $sectionId = 0;
        }

        $report = array(
            'success' => false,
            'emptyCatalog' => false,
            'warningMessage' => '',
            'trigger' => $trigger,
            'scopeMode' => $scopeMode,
            'sectionId' => $sectionId,
            'requestedLimit' => $limit,
            'packetDelay' => $delaySeconds,
            'packetsCount' => 0,
            'processedCount' => 0,
            'autoPurchasedCount' => 0,
            'cursorBefore' => $cursorBefore,
            'cursorAfter' => $cursorBefore,
            'cycleCompleted' => false,
            'abortedByDisconnect' => false,
            'items' => array(),
            'errors' => array(),
        );

        if (!Loader::includeModule('iblock') || !Loader::includeModule('catalog') || !Loader::includeModule('crm')) {
            $err = (string)Loc::getMessage('OTUS_AS_ERR_MODULES');
            $report['errors'][] = $err;
            $this->logger->error($err);
            return $report;
        }

        $prevTimeLimit = (int)ini_get('max_execution_time');
        $prevIgnoreAbort = (bool)ignore_user_abort(true);
        @set_time_limit(0);

        try {
            $catalogIblockId = $this->resolveCatalogIblockId();
            if ($catalogIblockId <= 0) {
                throw new \RuntimeException((string)Loc::getMessage('OTUS_AS_ERR_CATALOG_NOT_FOUND'));
            }

            $sectionIds = $scopeMode === 'section'
                ? $this->resolveSubSectionIds($catalogIblockId, $sectionId)
                : array();

            $defaultQuery = http_build_query(array(
                'num' => $limit,
                'min' => 0,
                'max' => 10,
                'col' => 1,
                'base' => 10,
                'format' => 'plain',
                'rnd' => 'new',
            ));
            $serviceUrl = (string)Option::get(
                self::MODULE_ID,
                'stock_service_url',
                'https://' . 'www.random.org' . '/integers/?' . $defaultQuery
            );

            $currentCursor = $cursorBefore;

            while (true) {
                $products = $this->fetchNextProductsBatch($catalogIblockId, $sectionIds, $currentCursor, $limit);

                if (empty($products)) {
                    if ($report['packetsCount'] === 0 && $cursorBefore === 0) {
                        $warnText = (string)Loc::getMessage('OTUS_AS_WARN_NO_PRODUCTS');
                        $report['emptyCatalog'] = true;
                        $report['warningMessage'] = $warnText;
                        $report['success'] = true;
                        $this->logger->warning($warnText, array('trigger' => $trigger, 'scopeMode' => $scopeMode));
                        return $report;
                    }

                    // Дошли до конца каталога: сбрасываем курсор на 0 для следующего цикла
                    Option::set(self::MODULE_ID, 'last_synced_product_id', '0');
                    $report['cursorAfter'] = 0;
                    $report['cycleCompleted'] = true;
                    break;
                }

                $packetItems = $this->processProductsPacket($products, $serviceUrl);
                $report['packetsCount']++;

                foreach ($packetItems as $itemReport) {
                    $report['items'][] = $itemReport;
                    $report['processedCount']++;
                    if (!empty($itemReport['autoPurchased'])) {
                        $report['autoPurchasedCount']++;
                    }
                    if (!empty($itemReport['error'])) {
                        $report['errors'][] = (string)$itemReport['error'];
                    }
                    $currentCursor = (int)$itemReport['productId'];
                }

                // Сразу фиксируем курсор после каждого пакета на случай сбоя
                Option::set(self::MODULE_ID, 'last_synced_product_id', (string)$currentCursor);
                $report['cursorAfter'] = $currentCursor;

                // Если в пакете пришло меньше лимита — это был финальный хвост каталога
                if (count($products) < $limit) {
                    Option::set(self::MODULE_ID, 'last_synced_product_id', '0');
                    $report['cursorAfter'] = 0;
                    $report['cycleCompleted'] = true;
                    break;
                }

                // Отдыхаем между пакетами заданное число секунд
                if ($delaySeconds > 0) {
                    sleep($delaySeconds);
                    if (connection_aborted()) {
                        $report['abortedByDisconnect'] = true;
                        $this->logger->warning('Обход остановлен из-за разрыва соединения после паузы.', array(
                            'cursorSaved' => $currentCursor,
                        ));
                        break;
                    }
                }
            }

            $report['success'] = true;

            $summaryText = sprintf(
                'Потоковая синхронизация (%s, режим: %s): пакетов %d (по %d шт., пауза %d сек.), обработано %d шт., автозакупок: %d, курсор: %d -> %d',
                $trigger,
                $scopeMode,
                $report['packetsCount'],
                $limit,
                $delaySeconds,
                $report['processedCount'],
                $report['autoPurchasedCount'],
                $cursorBefore,
                $report['cursorAfter']
            );

            $this->logger->info($summaryText, array(
                'trigger' => $trigger,
                'packetsCount' => $report['packetsCount'],
                'processedCount' => $report['processedCount'],
                'autoPurchasedCount' => $report['autoPurchasedCount'],
                'cursorAfter' => $report['cursorAfter'],
            ));

            EventJournal::add(EventJournal::TYPE_STOCK_SYNC, $summaryText, $report['cursorAfter'], 'INFO');
        } catch (\Throwable $e) {
            $report['errors'][] = $e->getMessage();
            $this->logger->logException($e, array('trigger' => $trigger, 'limit' => $limit));
            EventJournal::add(EventJournal::TYPE_STOCK_ERROR, $e->getMessage(), 0, 'ERROR');
        } finally {
            ignore_user_abort($prevIgnoreAbort);
            @set_time_limit($prevTimeLimit > 0 ? $prevTimeLimit : 60);
        }

        return $report;
    }

    /**
     * Сбрасывает курсор очереди синхронизации на начало каталога (ID = 0).
     *
     * @return void
     */
    public function resetCursor(): void
    {
        Option::set(self::MODULE_ID, 'last_synced_product_id', '0');
        $this->logger->info('Курсор очереди синхронизации остатков сброшен на начало (ID = 0).');
    }

    /**
     * Проверяет, что размер пакета находится строго в диапазоне 1..50.
     *
     * @param int|null $batchLimit Переданный размер пакета.
     * @return int
     * @throws \InvalidArgumentException Если значение меньше 1 или больше 50.
     */
    private function validateAndResolveBatchLimit(?int $batchLimit): int
    {
        $limit = $batchLimit ?? (int)Option::get(self::MODULE_ID, 'sync_batch_limit', '10');

        if ($limit < self::MIN_BATCH_LIMIT || $limit > self::MAX_BATCH_LIMIT) {
            throw new \InvalidArgumentException((string)Loc::getMessage('OTUS_AS_ERR_BATCH_RANGE'));
        }

        return $limit;
    }

    /**
     * Проверяет, что пауза между пакетами находится в диапазоне 0..MAX_PACKET_DELAY.
     *
     * @param int|null $packetDelay Переданная пауза в секундах.
     * @return int
     * @throws \InvalidArgumentException Если пауза отрицательная или превышает верхний лимит.
     */
    private function validateAndResolvePacketDelay(?int $packetDelay): int
    {
        $delay = $packetDelay ?? (int)Option::get(self::MODULE_ID, 'sync_packet_delay', '0');

        if ($delay < 0 || $delay > self::MAX_PACKET_DELAY) {
            throw new \InvalidArgumentException(
                (string)Loc::getMessage('OTUS_AS_ERR_PACKET_DELAY') . ' (0–' . self::MAX_PACKET_DELAY . ')'
            );
        }

        return $delay;
    }

    /**
     * Обрабатывает целый пакет товаров за 1 HTTP-запрос к внешнему сервису.
     *
     * @param array<int, array<string, mixed>> $products Список товаров текущего пакета.
     * @param string $baseServiceUrl Базовый URL сервиса остатков.
     * @return array<int, array<string, mixed>>
     */
    private function processProductsPacket(array $products, string $baseServiceUrl): array
    {
        $packetSize = count($products);
        $firstItem = reset($products);
        $firstId = is_array($firstItem) ? (int)($firstItem['ID'] ?? 0) : 0;
        $results = array();

        try {
            $quantities = $this->requestExternalStockBatch($packetSize, $firstId, $baseServiceUrl);

            foreach ($products as $index => $productRow) {
                $productId = (int)$productRow['ID'];
                $productName = (string)$productRow['NAME'];
                $xmlId = (string)$productRow['XML_ID'];
                $oldQuantity = $this->getCurrentProductQuantity($productId);
                $externalQuantity = (int)$quantities[$index];

                $itemResult = array(
                    'productId' => $productId,
                    'xmlId' => $xmlId,
                    'name' => $productName,
                    'oldQuantity' => $oldQuantity,
                    'externalQuantity' => $externalQuantity,
                    'finalQuantity' => $externalQuantity,
                    'autoPurchased' => false,
                    'purchaseRequestId' => null,
                    'notifiedUsersCount' => 0,
                    'error' => null,
                );

                try {
                    $this->updateProductQuantity($productId, $externalQuantity);

                    if ($externalQuantity === 0) {
                        $purchaseData = $this->executeAutoPurchase($productId, $productName);
                        $itemResult['autoPurchased'] = true;
                        $itemResult['purchaseRequestId'] = $purchaseData['requestId'];
                        $itemResult['notifiedUsersCount'] = $purchaseData['notifiedCount'];
                        $itemResult['finalQuantity'] = self::AUTO_PURCHASE_QUANTITY;
                    }
                } catch (\Throwable $itemEx) {
                    $itemResult['error'] = $itemEx->getMessage();
                    $this->logger->logException($itemEx, array('productId' => $productId, 'xmlId' => $xmlId));
                }

                $results[] = $itemResult;
            }
        } catch (\Throwable $packetEx) {
            $this->logger->logException($packetEx, array('packetSize' => $packetSize, 'firstProductId' => $firstId));

            foreach ($products as $productRow) {
                $productId = (int)$productRow['ID'];
                $results[] = array(
                    'productId' => $productId,
                    'xmlId' => (string)$productRow['XML_ID'],
                    'name' => (string)$productRow['NAME'],
                    'oldQuantity' => $this->getCurrentProductQuantity($productId),
                    'externalQuantity' => null,
                    'finalQuantity' => $this->getCurrentProductQuantity($productId),
                    'autoPurchased' => false,
                    'purchaseRequestId' => null,
                    'notifiedUsersCount' => 0,
                    'error' => $packetEx->getMessage(),
                );
            }
        }

        return $results;
    }

    /**
     * Запрашивает у внешнего сервиса сразу $count целых чисел за 1 HTTP-запрос.
     *
     * @param int $count Количество товаров в пакете (1..50).
     * @param int $firstProductId ID первого товара пакета (для диагностики ошибок).
     * @param string $serviceUrl Базовый URL сервиса.
     * @return array<int, int>
     */
    private function requestExternalStockBatch(int $count, int $firstProductId, string $serviceUrl): array
    {
        $requestUrl = $this->buildPacketRequestUrl($serviceUrl, $count);
        $rawBody = '';

        if (class_exists(GuzzleClient::class)) {
            $client = new GuzzleClient(array(
                'timeout' => 15.0,
                'connect_timeout' => 5.0,
                'verify' => false,
            ));
            $response = $client->request('GET', $requestUrl);
            $rawBody = trim((string)$response->getBody()->getContents());
        } else {
            $httpClient = new HttpClient(array(
                'socketTimeout' => 15,
                'streamTimeout' => 15,
                'disableSslVerification' => true,
            ));
            $rawBody = trim((string)$httpClient->get($requestUrl));
        }

        if ($rawBody === '') {
            throw new \RuntimeException(
                (string)Loc::getMessage('OTUS_AS_ERR_HTTP_EMPTY', array(
                    '#ID#' => $firstProductId,
                    '#RESPONSE#' => 'empty',
                ))
            );
        }

        $lines = preg_split('/\R+/', $rawBody) ?: array();
        $numbers = array();
        foreach ($lines as $line) {
            $clean = trim($line);
            if ($clean === '') {
                continue;
            }
            if (!preg_match('/^\d+$/', $clean)) {
                throw new \RuntimeException(
                    (string)Loc::getMessage('OTUS_AS_ERR_HTTP_EMPTY', array(
                        '#ID#' => $firstProductId,
                        '#RESPONSE#' => mb_substr($rawBody, 0, 60),
                    ))
                );
            }
            $numbers[] = (int)$clean;
        }

        if (count($numbers) !== $count) {
            throw new \RuntimeException(
                (string)Loc::getMessage('OTUS_AS_ERR_HTTP_COUNT_MISMATCH', array(
                    '#ACTUAL#' => count($numbers),
                    '#EXPECTED#' => $count,
                ))
            );
        }

        return $numbers;
    }

    /**
     * Подставляет в URL параметр num=<размер пакета> с защитой пути /integers/.
     *
     * @param string $baseUrl Исходный URL из настроек.
     * @param int $count Размер текущего пакета.
     * @return string
     */
    private function buildPacketRequestUrl(string $baseUrl, int $count): string
    {
        $parts = parse_url($baseUrl);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? 'www.random.org';
        $path = $parts['path'] ?? '/integers/';
        if ($path === '' || $path === '/') {
            $path = '/integers/';
        }

        $queryParams = array();
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $queryParams);
        }

        $queryParams['num'] = $count;
        if (!isset($queryParams['min'])) {
            $queryParams['min'] = 0;
        }
        if (!isset($queryParams['max'])) {
            $queryParams['max'] = 10;
        }
        if (!isset($queryParams['col'])) {
            $queryParams['col'] = 1;
        }
        if (!isset($queryParams['base'])) {
            $queryParams['base'] = 10;
        }
        if (!isset($queryParams['format'])) {
            $queryParams['format'] = 'plain';
        }
        if (!isset($queryParams['rnd'])) {
            $queryParams['rnd'] = 'new';
        }

        return $scheme . '://' . $host . $path . '?' . http_build_query($queryParams);
    }

    /**
     * Выполняет регламент при остатке 0: создает заявку в смарт-процессе со штатной товарной позицией (10 шт.),
     * переводит в "Выполнено", пополняет склад и уведомляет закупщиков.
     *
     * @param int $productId ID запчасти.
     * @param string $productName Название запчасти.
     * @return array{requestId: int, notifiedCount: int}
     */
    private function executeAutoPurchase(int $productId, string $productName): array
    {
        $spRow = TypeTable::getList(array(
            'select' => array('ENTITY_TYPE_ID'),
            'filter' => array('=NAME' => self::PURCHASE_SP_NAME),
            'limit' => 1,
        ))->fetch();

        if (!$spRow) {
            throw new \RuntimeException((string)Loc::getMessage('OTUS_AS_ERR_SP_NOT_FOUND'));
        }

        $entityTypeId = (int)$spRow['ENTITY_TYPE_ID'];
        $factory = Container::getInstance()->getFactory($entityTypeId);
        if (!$factory) {
            throw new \RuntimeException((string)Loc::getMessage('OTUS_AS_ERR_SP_NOT_FOUND'));
        }

        $purchaserIds = $this->resolvePurchaserUserIds();
        $assignedById = !empty($purchaserIds) ? (int)$purchaserIds[0] : 1;

        global $USER;
        if (is_object($USER) && $USER->IsAuthorized() && (int)$USER->GetID() > 0) {
            $creatorId = (int)$USER->GetID();
        } else {
            // Если запуск идет от фонового агента — ставим пользователя ID = 1, если он не уволен (ACTIVE = 'Y')
            $adminRow = \Bitrix\Main\UserTable::getList(array(
                'select' => array('ID', 'ACTIVE'),
                'filter' => array('=ID' => 1),
                'limit' => 1,
            ))->fetch();

            $creatorId = ($adminRow && (string)$adminRow['ACTIVE'] === 'Y')
                ? 1
                : $assignedById;
        }

        $item = $factory->createItem();
        $item->setTitle(
            (string)Loc::getMessage('OTUS_AS_PURCHASE_TITLE', array('#NAME#' => $productName))
        );
        $item->setAssignedById($assignedById);
        $item->setCreatedBy($creatorId);
        $item->setUpdatedBy($creatorId);

        $unitPrice = $this->getProductBasePrice($productId);
        $productRow = \Bitrix\Crm\ProductRow::createFromArray(array(
            'PRODUCT_ID' => $productId,
            'PRODUCT_NAME' => $productName,
            'PRICE' => $unitPrice,
            'QUANTITY' => self::AUTO_PURCHASE_QUANTITY,
        ));
        $item->setProductRows(array($productRow));

        $successStageId = $this->resolveSuccessStageId($entityTypeId, (int)$item->getCategoryId());
        if ($successStageId !== '') {
            $item->setStageId($successStageId);
        }

        $context = new \Bitrix\Crm\Service\Context();
        $context->setUserId($creatorId);

        $saveOperation = $factory->getAddOperation($item, $context);
        $saveOperation->disableCheckAccess();
        $saveResult = $saveOperation->launch();

        if (!$saveResult->isSuccess()) {
            throw new \RuntimeException(
                (string)Loc::getMessage('OTUS_AS_ERR_SP_CREATE', array(
                    '#ERROR#' => implode('; ', $saveResult->getErrorMessages()),
                ))
            );
        }

        $requestId = (int)$item->getId();

        $this->updateProductQuantity($productId, self::AUTO_PURCHASE_QUANTITY);
        $notifiedCount = $this->notifyPurchasers($purchaserIds, $productId, $productName, $requestId);

        $logDescription = (string)Loc::getMessage('OTUS_AS_NOTIFY_AUTO_PURCHASE', array(
            '#NAME#' => $productName,
            '#PRODUCT_ID#' => $productId,
            '#REQUEST_ID#' => $requestId,
        ));

        $this->logger->info($logDescription, array(
            'productId' => $productId,
            'purchaseRequestId' => $requestId,
            'notifiedUsers' => $purchaserIds,
        ));

        EventJournal::add(EventJournal::TYPE_AUTO_PURCHASE, $logDescription, $requestId, 'INFO');

        $statePayload = json_encode(array(
            'productId' => $productId,
            'productName' => $productName,
            'purchaseRequestId' => $requestId,
            'quantity' => self::AUTO_PURCHASE_QUANTITY,
            'createdAt' => date('Y-m-d H:i:s'),
        ), JSON_UNESCAPED_UNICODE);
        Option::set(self::MODULE_ID, 'last_auto_purchase_state', (string)$statePayload);

        return array(
            'requestId' => $requestId,
            'notifiedCount' => $notifiedCount,
        );
    }

    /**
     * Отправляет системное уведомление закупщикам через модуль im.
     *
     * @param array<int, int> $userIds Список ID получателей.
     * @param int $productId ID запчасти.
     * @param string $productName Название запчасти.
     * @param int $requestId ID созданной заявки.
     * @return int Количество отправленных уведомлений.
     */
    private function notifyPurchasers(array $userIds, int $productId, string $productName, int $requestId): int
    {
        if (empty($userIds) || !Loader::includeModule('im')) {
            return 0;
        }

        $messageText = (string)Loc::getMessage('OTUS_AS_NOTIFY_AUTO_PURCHASE', array(
            '#NAME#' => $productName,
            '#PRODUCT_ID#' => $productId,
            '#REQUEST_ID#' => $requestId,
        ));

        $sent = 0;
        foreach ($userIds as $recipientId) {
            $notifyFields = array(
                'TO_USER_ID' => (int)$recipientId,
                'FROM_USER_ID' => 0,
                'NOTIFY_TYPE' => IM_NOTIFY_SYSTEM,
                'NOTIFY_MODULE' => self::MODULE_ID,
                'NOTIFY_EVENT' => 'auto_purchase',
                'NOTIFY_TAG' => 'OTUS_AUTO_PURCHASE_' . $requestId . '_' . $recipientId,
                'NOTIFY_MESSAGE' => $messageText,
            );

            if (\CIMNotify::Add($notifyFields)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Находит активных сотрудников отдела закупок по должности.
     *
     * @return array<int, int>
     */
    private function resolvePurchaserUserIds(): array
    {
        $ids = array();
        $usersRes = UserTable::getList(array(
            'select' => array('ID', 'WORK_POSITION'),
            'filter' => array(
                '=ACTIVE' => 'Y',
                '%=WORK_POSITION' => '%закуп%',
            ),
            'order' => array('ID' => 'ASC'),
        ));

        while ($row = $usersRes->fetch()) {
            $ids[] = (int)$row['ID'];
        }

        if (empty($ids)) {
            $ids[] = 1;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Находит ID финальной успешной стадии ("Выполнено", SEMANTICS = 'S') для смарт-процесса.
     *
     * @param int $entityTypeId ID типа смарт-процесса.
     * @param int $categoryId ID воронки смарт-процесса.
     * @return string Символьный код стадии или пустая строка.
     */
    private function resolveSuccessStageId(int $entityTypeId, int $categoryId): string
    {
        $entityId = 'DYNAMIC_' . $entityTypeId . '_STAGE_' . $categoryId;
        $statusRow = StatusTable::getList(array(
            'select' => array('STATUS_ID'),
            'filter' => array(
                '=ENTITY_ID' => $entityId,
                '=SEMANTICS' => 'S',
            ),
            'limit' => 1,
        ))->fetch();

        return $statusRow ? (string)$statusRow['STATUS_ID'] : '';
    }

    /**
     * Возвращает следующую порцию товаров либо по всему каталогу (если $sectionIds пуст),
     * либо строго внутри выбранного раздела и всех его вложенных подразделов.
     *
     * @param int $iblockId ID инфоблока каталога.
     * @param array<int, int> $sectionIds Список ID разделов (пустой массив = весь каталог).
     * @param int $afterProductId Выбирать товары строго с ID больше указанного.
     * @param int $limit Размер пакета.
     * @return array<int, array<string, mixed>>
     */
    private function fetchNextProductsBatch(
        int $iblockId,
        array $sectionIds,
        int $afterProductId,
        int $limit
    ): array {
        $filter = array(
            '=IBLOCK_ID' => $iblockId,
            '=ACTIVE' => 'Y',
        );

        if (!empty($sectionIds)) {
            $filter['=IBLOCK_SECTION_ID'] = $sectionIds;
        }
        if ($afterProductId > 0) {
            $filter['>ID'] = $afterProductId;
        }

        $res = ElementTable::getList(array(
            'select' => array('ID', 'NAME', 'XML_ID'),
            'filter' => $filter,
            'order' => array('ID' => 'ASC'),
            'limit' => $limit,
        ));

        $items = array();
        while ($row = $res->fetch()) {
            $items[] = $row;
        }

        return $items;
    }

    /**
     * Возвращает максимальный ID товара в выбранной области (весь каталог или конкретный раздел).
     *
     * @param int $iblockId ID инфоблока каталога.
     * @param array<int, int> $sectionIds Список ID разделов (пустой массив = весь каталог).
     * @return int
     */
    private function resolveMaxProductId(int $iblockId, array $sectionIds): int
    {
        $filter = array(
            '=IBLOCK_ID' => $iblockId,
            '=ACTIVE' => 'Y',
        );
        if (!empty($sectionIds)) {
            $filter['=IBLOCK_SECTION_ID'] = $sectionIds;
        }

        $row = ElementTable::getList(array(
            'select' => array('ID'),
            'filter' => $filter,
            'order' => array('ID' => 'DESC'),
            'limit' => 1,
        ))->fetch();

        return $row ? (int)$row['ID'] : 0;
    }

    /**
     * Собирает ID выбранного раздела и всех его дочерних разделов любого уровня вложенности
     * через стандартное дерево LEFT_MARGIN / RIGHT_MARGIN.
     *
     * @param int $iblockId ID инфоблока.
     * @param int $targetSectionId ID выбранного в настройках раздела.
     * @return array<int, int>
     */
    private function resolveSubSectionIds(int $iblockId, int $targetSectionId): array
    {
        $parentRow = SectionTable::getList(array(
            'select' => array('ID', 'LEFT_MARGIN', 'RIGHT_MARGIN'),
            'filter' => array(
                '=IBLOCK_ID' => $iblockId,
                '=ID' => $targetSectionId,
            ),
            'limit' => 1,
        ))->fetch();

        if (!$parentRow) {
            return array($targetSectionId);
        }

        $ids = array();
        $res = SectionTable::getList(array(
            'select' => array('ID'),
            'filter' => array(
                '=IBLOCK_ID' => $iblockId,
                '>=LEFT_MARGIN' => (int)$parentRow['LEFT_MARGIN'],
                '<=RIGHT_MARGIN' => (int)$parentRow['RIGHT_MARGIN'],
            ),
            'order' => array('LEFT_MARGIN' => 'ASC'),
        ));
        while ($row = $res->fetch()) {
            $ids[] = (int)$row['ID'];
        }

        return !empty($ids) ? $ids : array($targetSectionId);
    }

    /**
     * Находит ID инфоблока основного товарного каталога CRM.
     *
     * @return int
     */
    private function resolveCatalogIblockId(): int
    {
        if (class_exists('\CCrmCatalog')) {
            $defaultId = (int)\CCrmCatalog::EnsureDefaultExists();
            if ($defaultId > 0) {
                return $defaultId;
            }
        }

        $catalogRow = CatalogIblockTable::getList(array(
            'select' => array('IBLOCK_ID'),
            'filter' => array('=PRODUCT_IBLOCK_ID' => 0),
            'order' => array('IBLOCK_ID' => 'ASC'),
            'limit' => 1,
        ))->fetch();

        return $catalogRow ? (int)$catalogRow['IBLOCK_ID'] : 0;
    }

    /**
     * Возвращает текущий остаток товара в каталоге.
     *
     * @param int $productId ID товара.
     * @return float
     */
    private function getCurrentProductQuantity(int $productId): float
    {
        $row = Product::getList(array(
            'select' => array('QUANTITY'),
            'filter' => array('=ID' => $productId),
            'limit' => 1,
        ))->fetch();

        return $row ? (float)$row['QUANTITY'] : 0.0;
    }

    /**
     * Обновляет остаток товара через D7 Catalog\Model\Product.
     *
     * @param int $productId ID товара.
     * @param int $quantity Новое количество.
     * @return void
     */
    private function updateProductQuantity(int $productId, int $quantity): void
    {
        $exists = Product::getList(array(
            'select' => array('ID'),
            'filter' => array('=ID' => $productId),
            'limit' => 1,
        ))->fetch();

        if ($exists) {
            Product::update($productId, array(
                'QUANTITY' => $quantity,
                'QUANTITY_TRACE' => 'Y',
                'CAN_BUY_ZERO' => 'Y',
            ));
        } else {
            Product::add(array(
                'ID' => $productId,
                'QUANTITY' => $quantity,
                'QUANTITY_TRACE' => 'Y',
                'CAN_BUY_ZERO' => 'Y',
            ));
        }
    }

    /**
     * Получает базовую цену товара из каталога.
     *
     * @param int $productId ID товара.
     * @return float
     */
    private function getProductBasePrice(int $productId): float
    {
        $priceRow = Price::getList(array(
            'select' => array('PRICE'),
            'filter' => array('=PRODUCT_ID' => $productId),
            'order' => array('ID' => 'ASC'),
            'limit' => 1,
        ))->fetch();

        return $priceRow ? (float)$priceRow['PRICE'] : 0.0;
    }
}
