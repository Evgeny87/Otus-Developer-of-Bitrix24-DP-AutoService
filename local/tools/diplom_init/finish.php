<?php

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск разрешен только администраторам портала.');
}

echo "<pre style='font-family: Consolas, monospace; font-size: 13px; line-height: 1.5;'>";
echo "=========================================================\n";
echo " ФИНАЛЬНАЯ ИНИЦИАЛИЗАЦИЯ ПРОЕКТА (ПОСЛЕ УСТАНОВКИ МОДУЛЯ)\n";
echo "=========================================================\n\n";

/**
 * Преобразует HTML-вывод подключенного скрипта в ровный построчный список.
 *
 * @param string $rawHtml Исходный HTML-вывод скрипта.
 * @return array<int, string>
 */
function parseStepLines(string $rawHtml): array
{
    $noStyle = (string)preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $rawHtml);
    $withBreaks = (string)preg_replace('/<\/(tr|li|p|div|h1|h2|h3|br)\s*>/i', "\n", $noStyle);
    $plain = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $lines = array();
    foreach (explode("\n", $plain) as $line) {
        $trimmed = trim((string)preg_replace('/[ \t]+/u', ' ', $line));
        if ($trimmed !== '' && $trimmed !== 'Открыть в DevOps') {
            $lines[] = $trimmed;
        }
    }

    return $lines;
}

// =========================================================================
// БЛОК 1. ПОДКЛЮЧЕНИЕ БИЗНЕС-ПРОЦЕССА ЗАКУПОК (init_bp.php)
// =========================================================================
echo "--- Блок 1: Бизнес-процесс согласования закупок (init_bp.php) ---\n";
$bpScriptPath = __DIR__ . '/init_bp.php';
if (file_exists($bpScriptPath)) {
    ob_start();
    require_once $bpScriptPath;
    foreach (parseStepLines((string)ob_get_clean()) as $line) {
        echo "✓ {$line}\n";
    }
    echo "\n";
} else {
    echo "⚠ Файл БП закупок не найден: {$bpScriptPath}\n\n";
}

// =========================================================================
// БЛОК 2. ПОДКЛЮЧЕНИЕ НАПОЛНЕНИЯ ГАРАЖА И СПРАВОЧНИКОВ (init_garage_data.php)
// =========================================================================
echo "--- Блок 2: Справочники и автомобили клиентов (init_garage_data.php) ---\n";
$garageScriptPath = __DIR__ . '/init_garage_data.php';
if (file_exists($garageScriptPath)) {
    ob_start();
    require_once $garageScriptPath;
    foreach (parseStepLines((string)ob_get_clean()) as $line) {
        echo "✓ {$line}\n";
    }
    echo "\n";
} else {
    echo "⚠ Файл данных гаража не найден: {$garageScriptPath}\n\n";
}

// =========================================================================
// БЛОК 3. ПОДКЛЮЧЕНИЕ ГЕНЕРАЦИИ 7 ВХОДЯЩИХ REST-ВЕБХУКОВ (init_rest_webhooks.php)
// =========================================================================
echo "--- Блок 3: Генерация 7 входящих REST-вебхуков (init_rest_webhooks.php) ---\n";
$webhooksScriptPath = __DIR__ . '/init_rest_webhooks.php';
if (file_exists($webhooksScriptPath)) {
    ob_start();
    require_once $webhooksScriptPath;
    ob_end_clean();

    if (isset($ownerInfo['label'], $ownerMode)) {
        echo "✓ Владелец вебхуков (режим {$ownerMode}): " . htmlspecialcharsbx((string)$ownerInfo['label']) . "\n";
        echo "✓ Права доступа: только скоуп otus.autoservice (без доступа к CRM)\n\n";
    }

    if (!empty($createdReport) && is_array($createdReport)) {
        foreach ($createdReport as $hook) {
            $safeTitle = htmlspecialcharsbx((string)$hook['title']);
            $safeStatus = htmlspecialcharsbx((string)$hook['status']);
            $rawCallUrl = (string)$hook['call_url'];
            $decodedQuery = rawurldecode((string)parse_url($rawCallUrl, PHP_URL_QUERY));
            $safeCallUrl = htmlspecialcharsbx($rawCallUrl);
            $safeEditUrl = htmlspecialcharsbx((string)$hook['edit_url']);

            echo "✓ [ID={$hook['id']}] {$safeTitle} — <strong>{$safeStatus}</strong> (<a href=\"{$safeEditUrl}\" target=\"_blank\">настроить в DevOps</a>)\n";
            echo "   Тест: <a href=\"{$safeCallUrl}\" target=\"_blank\">{$safeCallUrl}</a>\n";
            if ($decodedQuery !== '') {
                echo "   (Параметры: " . htmlspecialcharsbx($decodedQuery) . ")\n";
            }
            echo "\n";
        }
    }
} else {
    echo "⚠ Файл REST-вебхуков не найден: {$webhooksScriptPath}\n\n";
}

// =========================================================================
// БЛОК 4. НАСТРОЙКА КАРТОЧЕК И СПИСКОВ CRM (init_crm_views.php)
// =========================================================================
echo "--- Блок 4: Настройка карточек и списков CRM (init_crm_views.php) ---\n";
$viewsScriptPath = __DIR__ . '/init_crm_views.php';
if (file_exists($viewsScriptPath)) {
    ob_start();
    require_once $viewsScriptPath;
    foreach (parseStepLines((string)ob_get_clean()) as $line) {
        echo "✓ {$line}\n";
    }
    echo "\n";
} else {
    echo "⚠ Файл настройки представлений CRM не найден: {$viewsScriptPath}\n\n";
}

echo "=========================================================\n";
echo " ФИНАЛЬНАЯ СБОРКА ЗАВЕРШЕНА!\n";
echo "=========================================================\n";
echo "</pre>";
