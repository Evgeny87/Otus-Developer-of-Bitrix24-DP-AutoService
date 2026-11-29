<?php

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск разрешен только администраторам портала.');
}

// =========================================================================
// БЛОК 1. РАЗВЁРТЫВАНИЕ СТРУКТУРЫ КОМПАНИИ, ВОРОНОК, СП И СОТРУДНИКОВ
// =========================================================================
$crmScriptPath = __DIR__ . '/init_crm.php';
if (file_exists($crmScriptPath)) {
    require_once $crmScriptPath;
} else {
    echo "<pre>⚠ Файл инициализации CRM не найден: {$crmScriptPath}\n";
}

// =========================================================================
// БЛОК 2. ПОДКЛЮЧЕНИЕ МОДУЛЬНОЙ НАСТРОЙКИ РОЛЕЙ И ПРАВ CRM
// =========================================================================
$permissionsScriptPath = __DIR__ . '/init_crm_permissions.php';
if (file_exists($permissionsScriptPath)) {
    require_once $permissionsScriptPath;
} else {
    echo "⚠ Файл настройки прав не найден: {$permissionsScriptPath}\n";
}

// =========================================================================
// БЛОК 3. ПОДКЛЮЧЕНИЕ МОДУЛЬНОГО НАПОЛНЕНИЯ КАТАЛОГА ЗАПЧАСТЯМИ
// =========================================================================
$catalogScriptPath = __DIR__ . '/init_catalog.php';
if (file_exists($catalogScriptPath)) {
    require_once $catalogScriptPath;
} else {
    echo "⚠ Файл наполнения каталога товаров не найден: {$catalogScriptPath}\n";
}

echo "\n=========================================================\n";
echo " ПЕРВИЧНАЯ АВТОМАТИЗАЦИЯ (START) ЗАВЕРШЕНА УСПЕШНО!\n";
echo " СЛЕДУЮЩИЙ ШАГ: УСТАНОВИТЕ МОДУЛЬ otus.autoservice В АДМИНКЕ\n";
echo " И ЗАПУСТИТЕ /local/tools/diplom_init/finish.php\n";
echo "=========================================================\n";
echo "</pre>";
