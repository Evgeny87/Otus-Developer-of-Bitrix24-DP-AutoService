<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Catalog\Model\Product;
use Bitrix\Crm\Service\Container;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Otus\Autoservice\Debug\EventJournal;
use Otus\Autoservice\Debug\ModuleLogger;

Loc::loadMessages(__FILE__);

class CBPOtusApprovePurchaseActivity extends CBPActivity
{
    public function __construct($name)
    {
        parent::__construct($name);
        $this->arProperties = array(
            'Title' => '',
            'UpdatedItemsCount' => 0,
        );
    }

    public function Execute()
    {
        if (!Loader::includeModule('crm') || !Loader::includeModule('catalog')) {
            return CBPActivityExecutionStatus::Closed;
        }

        $docId = $this->GetDocumentId();
        $rawDocCode = (string)($docId[2] ?? '');

        // Извлекаем ENTITY_TYPE_ID и ID элемента из строки вида DYNAMIC_1036_15
        if (!preg_match('/^DYNAMIC_(\d+)_(\d+)$/', $rawDocCode, $matches)) {
            return CBPActivityExecutionStatus::Closed;
        }

        $entityTypeId = (int)$matches[1];
        $itemId = (int)$matches[2];

        $factory = Container::getInstance()->getFactory($entityTypeId);
        if (!$factory) {
            return CBPActivityExecutionStatus::Closed;
        }

        $item = $factory->getItem($itemId);
        if (!$item) {
            return CBPActivityExecutionStatus::Closed;
        }

        $productRows = $item->getProductRows();
        $updatedCount = 0;
        $details = array();

        if ($productRows) {
            foreach ($productRows as $row) {
                $productId = (int)$row->getProductId();
                $addQty = (float)$row->getQuantity();
                $productName = (string)$row->getProductName();

                // Защита от дурака: пропускаем строки без привязки к товару каталога или с количеством <= 0
                if ($productId <= 0 || $addQty <= 0) {
                    continue;
                }

                $prodRecord = Product::getList(array(
                    'select' => array('ID', 'QUANTITY'),
                    'filter' => array('=ID' => $productId),
                    'limit' => 1,
                ))->fetch();

                if (!$prodRecord) {
                    continue;
                }

                $oldQty = (float)$prodRecord['QUANTITY'];
                $newQty = $oldQty + $addQty;

                $updRes = Product::update($productId, array(
                    'QUANTITY' => $newQty,
                    'QUANTITY_TRACE' => 'Y',
                    'CAN_BUY_ZERO' => 'Y',
                ));

                if ($updRes->isSuccess()) {
                    $updatedCount++;
                    $details[] = sprintf('%s (+%g шт., стало: %g)', $productName, $addQty, $newQty);
                }
            }
        }

        $this->UpdatedItemsCount = $updatedCount;

        if ($updatedCount === 0) {
            $msg = (string)Loc::getMessage('OTUS_ACT_APPROVE_LOG_EMPTY', array('#ID#' => $itemId));
            $this->WriteToTrackingService($msg);
            if (Loader::includeModule('otus.autoservice') && class_exists(ModuleLogger::class)) {
                (new ModuleLogger())->warning($msg, array('purchaseRequestId' => $itemId));
            }
        } else {
            $msg = (string)Loc::getMessage('OTUS_ACT_APPROVE_LOG_DONE', array(
                '#ID#' => $itemId,
                '#COUNT#' => $updatedCount,
                '#DETAILS#' => implode('; ', $details),
            ));
            $this->WriteToTrackingService($msg);
            if (Loader::includeModule('otus.autoservice')) {
                if (class_exists(ModuleLogger::class)) {
                    (new ModuleLogger())->info($msg, array('purchaseRequestId' => $itemId));
                }
                if (class_exists(EventJournal::class)) {
                    EventJournal::add(EventJournal::TYPE_AUTO_PURCHASE, $msg, $itemId, 'INFO');
                }
            }
        }

        return CBPActivityExecutionStatus::Closed;
    }

    public static function GetPropertiesDialog(
        $documentType,
        $activityName,
        $arWorkflowTemplate,
        $arWorkflowParameters,
        $arWorkflowVariables,
        $arCurrentValues = null,
        $formName = ''
    ) {
        return '';
    }

    public static function GetPropertiesDialogValues(
        $documentType,
        $activityName,
        &$arWorkflowTemplate,
        &$arWorkflowParameters,
        &$arWorkflowVariables,
        $arCurrentValues,
        &$errors
    ) {
        return true;
    }
}
