<?php

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Crm\Service\Container;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\UserFieldTable;

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск скрипта разрешен только администраторам системы.');
}

if (!Loader::includeModule('crm')) {
    die('Ошибка: модуль crm не подключен.');
}

echo "<pre>\n";
echo "=========================================================\n";
echo " НАСТРОЙКА КАРТОЧЕК И СПИСКОВ CRM (init_crm_views.php)\n";
echo "=========================================================\n\n";

$connection = Application::getConnection();
$sqlHelper = $connection->getSqlHelper();

// =========================================================================
// ЗАДАЧА №1. КАРТОЧКА И СПИСОК СДЕЛОК ВОРОНКИ «СЕРВИСНОЕ ОБСЛУЖИВАНИЕ»
// =========================================================================
echo "--- Задача 1: Карточка и список сделок («Сервисное обслуживание») ---\n";

$carFieldCode = 'UF_CRM_OTUS_CAR_ID';
$carUfExists = UserFieldTable::getList(array(
    'select' => array('ID'),
    'filter' => array(
        '=ENTITY_ID' => 'CRM_DEAL',
        '=FIELD_NAME' => $carFieldCode,
    ),
    'limit' => 1,
))->fetch();

$serviceCatId = 0;
$dealFactory = Container::getInstance()->getFactory(\CCrmOwnerType::Deal);
if ($dealFactory) {
    foreach ($dealFactory->getCategories() as $category) {
        if ($category->getName() === 'Сервисное обслуживание') {
            $serviceCatId = (int)$category->getId();
            break;
        }
    }
}

if ($carUfExists && $serviceCatId > 0) {
    // Точный формат ключа ядра для карточки сделки воронки: deal_details_c_<ID>_common
    $editorConfigId = 'deal_details_c_' . $serviceCatId;
    $commonConfigName = $editorConfigId . '_common';

    $currentSections = \CUserOptions::GetOption('crm.entity.editor', $commonConfigName, false, 0);
    if (!is_array($currentSections) || empty($currentSections)) {
        $currentSections = array(
            array(
                'name' => 'default_column',
                'type' => 'column',
                'elements' => array(
                    array(
                        'name' => 'main',
                        'title' => 'О сделке',
                        'type' => 'section',
                        'elements' => array(
                            array('name' => 'TITLE', 'optionFlags' => '0'),
                            array('name' => 'STAGE_ID', 'optionFlags' => '0'),
                            array('name' => 'OPPORTUNITY_WITH_CURRENCY', 'optionFlags' => '0'),
                            array('name' => 'CLOSEDATE', 'optionFlags' => '0'),
                            array('name' => 'CLIENT', 'optionFlags' => '1'),
                            array('name' => $carFieldCode, 'optionFlags' => '1'),
                        ),
                    ),
                    array(
                        'name' => 'additional',
                        'title' => 'Дополнительно',
                        'type' => 'section',
                        'elements' => array(
                            array('name' => 'ASSIGNED_BY_ID', 'optionFlags' => '0'),
                            array('name' => 'COMMENTS', 'optionFlags' => '0'),
                        ),
                    ),
                    array(
                        'name' => 'products',
                        'title' => 'Товары',
                        'type' => 'section',
                        'elements' => array(
                            array('name' => 'PRODUCT_ROW_SUMMARY', 'optionFlags' => '0'),
                        ),
                    ),
                ),
            ),
        );
    }

    // Проверяем наличие поля в любой секции карточки и выставляем optionFlags = '1' («Показывать всегда»)
    $hasCarField = false;
    foreach ($currentSections as &$col) {
        if (!isset($col['elements']) || !is_array($col['elements'])) {
            continue;
        }
        foreach ($col['elements'] as &$section) {
            if (!isset($section['elements']) || !is_array($section['elements'])) {
                continue;
            }
            foreach ($section['elements'] as &$fieldItem) {
                if (($fieldItem['name'] ?? '') === $carFieldCode) {
                    $hasCarField = true;
                    $fieldItem['optionFlags'] = '1';
                }
            }
            unset($fieldItem);
        }
        unset($section);
    }
    unset($col);

    // Если поля еще нет ни в одной секции — добавляем в секцию 'main' (или первую секцию) с optionFlags = '1'
    if (!$hasCarField) {
        foreach ($currentSections as &$col) {
            if (!isset($col['elements']) || !is_array($col['elements'])) {
                continue;
            }
            foreach ($col['elements'] as &$section) {
                if (($section['name'] ?? '') === 'main' || ($section['type'] ?? '') === 'section') {
                    if (!isset($section['elements']) || !is_array($section['elements'])) {
                        $section['elements'] = array();
                    }
                    $section['elements'][] = array(
                        'name' => $carFieldCode,
                        'optionFlags' => '1',
                    );
                    $hasCarField = true;
                    break 2;
                }
            }
            unset($section);
        }
        unset($col);
    }

    \CUserOptions::SetOption('crm.entity.editor', $commonConfigName, $currentSections, true);
    \CUserOptions::SetOption('ui.form.editor', $commonConfigName, $currentSections, true);

    // Удаляем персональные переопределения карточки пользователей (COMMON = 'N'), чтобы применилась общая схема
    $safeEditorPrefix = $sqlHelper->forSql($editorConfigId . '%');
    $connection->queryExecute(
        "DELETE FROM b_user_option WHERE CATEGORY IN ('crm.entity.editor', 'ui.form.editor') AND COMMON = 'N' AND NAME LIKE '{$safeEditorPrefix}'"
    );

    // Настраиваем колонки списка сделок воронки «Сервисное обслуживание»
    $dealGridId = 'crm_deal_list_v12_c_' . $serviceCatId;
    $dealGridColumns = implode(',', array(
        'TITLE',
        'STAGE_ID',
        $carFieldCode,
        'OPPORTUNITY_WITH_CURRENCY',
        'CLIENT',
        'DATE_CREATE',
        'ASSIGNED_BY',
    ));
    $dealGridOptions = array(
        'views' => array(
            'default' => array(
                'columns' => $dealGridColumns,
            ),
        ),
        'current_view' => 'default',
    );
    $dealCommonGridOptions = array(
        'view' => array(
            'name' => '',
            'columns' => $dealGridColumns,
            'sort_by' => '',
            'sort_order' => '',
            'page_size' => '',
            'saved_filter' => '',
            'custom_names' => array(),
        ),
    );
    \CUserOptions::SetOption('main.interface.grid', $dealGridId, $dealGridOptions, true);
    \CUserOptions::SetOption('main.interface.grid.common', $dealGridId, $dealCommonGridOptions, true);

    $safeDealGridId = $sqlHelper->forSql($dealGridId);
    $connection->queryExecute(
        "DELETE FROM b_user_option WHERE CATEGORY = 'main.interface.grid' AND COMMON = 'N' AND NAME = '{$safeDealGridId}'"
    );

    // Настраиваем поля карточки в Канбане сделок (актуальный ключ ядра crm / kanban_select_more_v4_deal_<CAT>_common)
    $dealKanbanOptionName = 'kanban_select_more_v4_deal_' . $serviceCatId . '_common';
    $dealKanbanFields = array(
        'TITLE' => 'Название',
        'OPPORTUNITY' => 'Сумма и валюта',
        'CLIENT' => 'Клиент',
        'ASSIGNED_BY_ID' => 'Ответственный',
        'DATE_CREATE' => 'Дата создания',
        $carFieldCode => 'Автомобиль',
    );
    \CUserOptions::SetOption('crm', $dealKanbanOptionName, $dealKanbanFields, true);

    // Удаляем устаревшие/персональные настройки канбана сделки
    $safeDealKanbanMask = $sqlHelper->forSql('kanban_select_more_v4_deal_' . $serviceCatId . '%');
    $connection->queryExecute(
        "DELETE FROM b_user_option WHERE CATEGORY = 'crm' AND COMMON = 'N' AND NAME LIKE '{$safeDealKanbanMask}'"
    );
    $safeOldDealKanban = $sqlHelper->forSql('crm_deal_c_' . $serviceCatId . '%');
    $connection->queryExecute(
        "DELETE FROM b_user_option WHERE CATEGORY = 'crm.kanban' AND NAME LIKE '{$safeOldDealKanban}'"
    );

    echo "✔ Карточка сделки ({$commonConfigName}): поле {$carFieldCode} закреплено с флагом «Показывать всегда».\n";
    echo "✔ Список сделок ({$dealGridId}): настроены колонки (Автомобиль, Дата создания, Ответственный и др.).\n";
    echo "✔ Канбан сделок ({$dealKanbanOptionName}): выведены Автомобиль и Ответственный для всех ролей.\n";
} else {
    echo "⚠ Поле {$carFieldCode} или воронка «Сервисное обслуживание» не найдены.\n";
}

// =========================================================================
// ЗАДАЧА №2. СПИСОК И КАНБАН СМАРТ-ПРОЦЕССА «ЗАЯВКИ НА ЗАКУПКУ»
// =========================================================================
echo "\n--- Задача 2: Список и канбан СП «Заявки на закупку» (PurchaseRequest) ---\n";

$purchaseSpRow = TypeTable::getList(array(
    'select' => array('ID', 'ENTITY_TYPE_ID'),
    'filter' => array('=NAME' => 'PurchaseRequest'),
    'limit' => 1,
))->fetch();

if ($purchaseSpRow) {
    $spInternalId = (int)$purchaseSpRow['ID'];
    $spEntityTypeId = (int)$purchaseSpRow['ENTITY_TYPE_ID'];
    $rejectFieldName = 'UF_CRM_' . $spInternalId . '_OTUS_REJECT_REASON';

    $spFactory = Container::getInstance()->getFactory($spEntityTypeId);
    $defaultCat = $spFactory ? $spFactory->getDefaultCategory() : null;
    $spCatId = $defaultCat ? (int)$defaultCat->getId() : 0;

    // Утвержденный состав колонок списка СП (включая «Когда создан» — CREATED_TIME)
    $spGridColumns = implode(',', array(
        'ID',
        'TITLE',
        'CREATED_BY',
        'ASSIGNED_BY_ID',
        'STAGE_ID',
        $rejectFieldName,
        'CREATED_TIME',
    ));

    // Общая конфигурация грида смарт-процесса (main.interface.grid.common)
    $spCommonGridOptions = array(
        'view' => array(
            'name' => '',
            'columns' => $spGridColumns,
            'sort_by' => '',
            'sort_order' => '',
            'page_size' => '',
            'saved_filter' => '',
            'custom_names' => array(),
        ),
    );

    // Покрываем основную воронку СП (crm-type-item-list-<ID>-<CAT_ID>) и общий список (-0)
    $spGridIds = array_unique(array(
        'crm-type-item-list-' . $spEntityTypeId . '-' . $spCatId,
        'crm-type-item-list-' . $spEntityTypeId . '-0',
    ));

    foreach ($spGridIds as $spGridId) {
        \CUserOptions::SetOption('main.interface.grid.common', $spGridId, $spCommonGridOptions, true);
        $safeSpGridId = $sqlHelper->forSql($spGridId);
        $connection->queryExecute(
            "DELETE FROM b_user_option WHERE CATEGORY = 'main.interface.grid' AND COMMON = 'N' AND NAME = '{$safeSpGridId}'"
        );
    }

    // Настраиваем поля карточки в Канбане СП (актуальный ключ ядра crm / kanban_select_more_v4_dynamic_<TYPE>_<CAT>_common)
    $spKanbanOptionName = 'kanban_select_more_v4_dynamic_' . $spEntityTypeId . '_' . $spCatId . '_common';
    $spKanbanFields = array(
        'TITLE' => 'Название',
        'OPPORTUNITY' => 'Сумма и валюта',
        'CREATED_TIME' => 'Когда создан',
        'ASSIGNED_BY_ID' => 'Ответственный',
        $rejectFieldName => 'Причина отказа',
    );
    \CUserOptions::SetOption('crm', $spKanbanOptionName, $spKanbanFields, true);

    // Удаляем устаревшие/персональные настройки канбана СП
    $safeSpKanbanMask = $sqlHelper->forSql('kanban_select_more_v4_dynamic_' . $spEntityTypeId . '_' . $spCatId . '%');
    $connection->queryExecute(
        "DELETE FROM b_user_option WHERE CATEGORY = 'crm' AND COMMON = 'N' AND NAME LIKE '{$safeSpKanbanMask}'"
    );
    $safeOldSpKanban = $sqlHelper->forSql('crm_dynamic_' . $spEntityTypeId . '_c_' . $spCatId . '%');
    $connection->queryExecute(
        "DELETE FROM b_user_option WHERE CATEGORY = 'crm.kanban' AND NAME LIKE '{$safeOldSpKanban}'"
    );

    echo "✔ Список СП (ENTITY_TYPE_ID={$spEntityTypeId}): колонка «Когда создан» (CREATED_TIME) включена для всех пользователей.\n";
    echo "✔ Канбан СП ({$spKanbanOptionName}): настроены дата создания, ответственный и причина отказа для всех ролей.\n";
} else {
    echo "⚠ Смарт-процесс PurchaseRequest не найден.\n";
}

// Сбрасываем кэш CUserOptions в памяти и управляемый кэш ядра
if (method_exists('\CUserOptions', 'DropCache')) {
    \CUserOptions::DropCache();
}
$managedCache = Application::getInstance()->getManagedCache();
$managedCache->cleanDir('user_option');
$managedCache->cleanDir('b_user_option');

echo "\n✔ Настройка представлений CRM завершена!\n";
echo "</pre>";
