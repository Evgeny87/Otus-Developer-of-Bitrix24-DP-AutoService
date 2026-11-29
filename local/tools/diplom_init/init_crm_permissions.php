<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    define('NO_KEEP_STATISTIC', true);
    define('NOT_CHECK_PERMISSIONS', true);
    define('BX_NO_ACCELERATOR_RESET', true);
    require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
}

use Bitrix\Crm\Service\Container;
use Bitrix\Iblock\IblockTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Loader;

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск скрипта разрешен только администраторам.');
}

if (!Loader::includeModule('crm') || !Loader::includeModule('iblock')) {
    die('Ошибка: не удалось подключить модули crm и iblock.');
}

echo "<pre>\n";
echo "=========================================================\n";
echo " НАСТРОЙКА И ПРОВЕРКА РОЛЕВОЙ МОДЕЛИ ДОСТУПА CRM (ПО ТЗ)\n";
echo "=========================================================\n\n";


/**
 * Возвращает декларативную конфигурацию ролей, отделов и прав CRM по уточненным требованиям:
 * - Механики: только свои сделки + свои клиенты ('A')
 * - Менеджеры: все сделки + клиенты ('X') + доступ к "гаражу"
 * - Закупщики: видят заявки на закупку (сделки / закупки)
 * - Директор: полный доступ ('X')
 *
 * @param int $serviceCategoryId ID воронки "Сервисное обслуживание".
 * @param int $purchaseCategoryId ID воронки закупок (если используется отдельная воронка, иначе 0).
 * @return array
 */
function getCrmPermissionsConfig(int $serviceCategoryId, string $purchaseSpKey = ''): array
{
    $serviceDealKey = $serviceCategoryId > 0 ? 'DEAL_C' . $serviceCategoryId : 'DEAL';

    $config = array(
        // 1. Директор: полный доступ ко всему (включая смарт-процесс закупок)
        'Директор' => array(
            'DEPARTMENTS' => array('Автосервис'),
            'PERMISSIONS' => array(
                'CONTACT' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'X'),
                    'DELETE' => array('-' => 'X'),
                    'EXPORT' => array('-' => 'X'),
                    'IMPORT' => array('-' => 'X'),
                ),
                'COMPANY' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'X'),
                    'DELETE' => array('-' => 'X'),
                    'EXPORT' => array('-' => 'X'),
                    'IMPORT' => array('-' => 'X'),
                ),
                'LEAD' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'X'),
                    'DELETE' => array('-' => 'X'),
                ),
                $serviceDealKey => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'X'),
                    'DELETE' => array('-' => 'X'),
                    'EXPORT' => array('-' => 'X'),
                    'IMPORT' => array('-' => 'X'),
                ),
            ),
        ),
        // 2. Менеджеры: все сделки + клиенты
        'Менеджер' => array(
            'DEPARTMENTS' => array('Отдел продаж'),
            'PERMISSIONS' => array(
                'CONTACT' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'X'),
                    'DELETE' => array('-' => ''),
                ),
                'COMPANY' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'X'),
                    'DELETE' => array('-' => ''),
                ),
                'LEAD' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'X'),
                    'DELETE' => array('-' => ''),
                ),
                $serviceDealKey => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'X'),
                    'DELETE' => array('-' => ''),
                ),
            ),
        ),
        // 3. Механики: только свои сделки ('A') и только свои клиенты ('A')
        'Механик' => array(
            'DEPARTMENTS' => array('Ремзона'),
            'PERMISSIONS' => array(
                'CONTACT' => array(
                    'READ' => array('-' => 'A'),
                    'ADD' => array('-' => ''),
                    'WRITE' => array('-' => 'A'),
                    'DELETE' => array('-' => ''),
                ),
                'COMPANY' => array(
                    'READ' => array('-' => 'A'),
                    'ADD' => array('-' => ''),
                    'WRITE' => array('-' => ''),
                    'DELETE' => array('-' => ''),
                ),
                $serviceDealKey => array(
                    'READ' => array('-' => 'A'),
                    'ADD' => array('-' => ''),
                    'WRITE' => array('-' => 'A'),
                    'DELETE' => array('-' => ''),
                ),
            ),
        ),
        // 4. Закупщики: видят и обрабатывают заявки на закупку + работают с поставщиками (Компании)
        'Закупщик' => array(
            'DEPARTMENTS' => array('Отдел закупок'),
            'PERMISSIONS' => array(
                'CONTACT' => array(
                    'READ' => array('-' => 'A'),
                    'ADD' => array('-' => ''),
                    'WRITE' => array('-' => ''),
                    'DELETE' => array('-' => ''),
                ),
                'COMPANY' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => 'X'),
                    'WRITE' => array('-' => 'F'),
                    'DELETE' => array('-' => ''),
                ),
            ),
        ),
        // 5. Бухгалтер: просмотр и экспорт сделок и закупок
        'Бухгалтер' => array(
            'DEPARTMENTS' => array('Бухгалтерия'),
            'PERMISSIONS' => array(
                'CONTACT' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => ''),
                    'WRITE' => array('-' => ''),
                    'DELETE' => array('-' => ''),
                    'EXPORT' => array('-' => 'X'),
                ),
                'COMPANY' => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => ''),
                    'WRITE' => array('-' => ''),
                    'DELETE' => array('-' => ''),
                    'EXPORT' => array('-' => 'X'),
                ),
                $serviceDealKey => array(
                    'READ' => array('-' => 'X'),
                    'ADD' => array('-' => ''),
                    'WRITE' => array('-' => 'F'),
                    'DELETE' => array('-' => ''),
                    'EXPORT' => array('-' => 'X'),
                ),
            ),
        ),
    );

    // Если смарт-процесс "Заявки на закупку" создан — добавляем права на него нужным ролям
    if ($purchaseSpKey !== '') {
        $config['Директор']['PERMISSIONS'][$purchaseSpKey] = array(
            'READ' => array('-' => 'X'),
            'ADD' => array('-' => 'X'),
            'WRITE' => array('-' => 'X'),
            'DELETE' => array('-' => 'X'),
            'EXPORT' => array('-' => 'X'),
            'IMPORT' => array('-' => 'X'),
        );
        $config['Закупщик']['PERMISSIONS'][$purchaseSpKey] = array(
            'READ' => array('-' => 'X'),
            'ADD' => array('-' => 'X'),
            'WRITE' => array('-' => 'X'),
            'DELETE' => array('-' => ''),
        );
        $config['Бухгалтер']['PERMISSIONS'][$purchaseSpKey] = array(
            'READ' => array('-' => 'X'),
            'ADD' => array('-' => ''),
            'WRITE' => array('-' => ''),
            'DELETE' => array('-' => ''),
            'EXPORT' => array('-' => 'X'),
        );
        // Менеджер может создать заявку на закупку при нехватке запчастей и видеть свои
        $config['Менеджер']['PERMISSIONS'][$purchaseSpKey] = array(
            'READ' => array('-' => 'A'),
            'ADD' => array('-' => 'X'),
            'WRITE' => array('-' => 'A'),
            'DELETE' => array('-' => ''),
        );
        // Механик также может вручную подать заявку на закупку и видеть свои
        $config['Механик']['PERMISSIONS'][$purchaseSpKey] = array(
            'READ' => array('-' => 'A'),
            'ADD' => array('-' => 'X'),
            'WRITE' => array('-' => 'A'),
            'DELETE' => array('-' => ''),
        );
    }

    return $config;
}


/**
 * Находит ID воронки CRM по названию.
 *
 * @param string $categoryName Название воронки.
 * @return int ID воронки или 0.
 */
function findCrmCategoryIdByName(string $categoryName): int
{
    $factory = Container::getInstance()->getFactory(\CCrmOwnerType::Deal);
    if (!$factory) {
        return 0;
    }

    foreach ($factory->getCategories() as $category) {
        if ($category->getName() === $categoryName) {
            return (int)$category->getId();
        }
    }

    return 0;
}


/**
 * Находит ключ прав CRM для смарт-процесса по его названию (формат DYNAMIC_{entityTypeId}_C{categoryId}).
 *
 * @param string $spTitle Название смарт-процесса.
 * @return string Ключ сущности для CCrmRole или пустая строка.
 */
function findSmartProcessPermissionKey(string $spTitle): string
{
    if (!class_exists('\Bitrix\Crm\Model\Dynamic\TypeTable')) {
        return '';
    }

    $spRow = \Bitrix\Crm\Model\Dynamic\TypeTable::getList(array(
        'select' => array('ENTITY_TYPE_ID'),
        'filter' => array('=TITLE' => $spTitle),
        'limit' => 1,
    ))->fetch();

    if (!$spRow) {
        return '';
    }

    $entityTypeId = (int)$spRow['ENTITY_TYPE_ID'];
    $factory = Container::getInstance()->getFactory($entityTypeId);
    if (!$factory) {
        return 'DYNAMIC_' . $entityTypeId;
    }

    $defaultCategory = $factory->getDefaultCategory();
    if ($defaultCategory) {
        return 'DYNAMIC_' . $entityTypeId . '_C' . $defaultCategory->getId();
    }

    return 'DYNAMIC_' . $entityTypeId;
}


/**
 * Находит ID отделов в инфоблоке структуры по их названиям через D7 ORM.
 *
 * @param array $departmentNames Список названий отделов.
 * @return array Карта [Название => ID].
 */
function resolveDepartmentIdsByNames(array $departmentNames): array
{
    $iblockRow = IblockTable::getList(array(
        'select' => array('ID'),
        'filter' => array(
            '=IBLOCK_TYPE_ID' => 'structure',
            '=CODE' => 'departments',
        ),
        'limit' => 1,
    ))->fetch();

    $iblockId = $iblockRow ? (int)$iblockRow['ID'] : 3;
    $result = array();

    $sectionsRes = SectionTable::getList(array(
        'select' => array('ID', 'NAME'),
        'filter' => array(
            '=IBLOCK_ID' => $iblockId,
            '=NAME' => $departmentNames,
        ),
    ));

    while ($row = $sectionsRes->fetch()) {
        $result[$row['NAME']] = (int)$row['ID'];
    }

    return $result;
}


/**
 * Шаги 1 и 2: Проверяет наличие ролей, создает недостающие и обновляет матрицу прав.
 *
 * @param array $config Конфигурация ролей и прав.
 * @return array Карта [Название роли => ID роли].
 */
function syncCrmRolesAndPermissions(array $config, string $purchaseSpKey = ''): array
{
    echo "--- Шаги 1–2: Проверка ролей, добавление недостающих и обновление прав ---\n";

    $roleManager = new \CCrmRole();
    $roleIdsMap = array();

    foreach ($config as $roleName => $roleData) {
        $existingRole = \CCrmRole::GetList(array(), array('NAME' => $roleName))->Fetch();

        if ($existingRole) {
            $roleId = (int)$existingRole['ID'];
            echo "✔ Роль '{$roleName}' найдена (ID: {$roleId}). Обновляем матрицу прав...\n";
        } else {
            // Передаем строго через переменную, так как CCrmRole::Add() принимает аргумент по ссылке
            $addFields = array('NAME' => $roleName);
            $roleId = (int)$roleManager->Add($addFields);
            if ($roleId <= 0) {
                echo "✖ Ошибка создания роли '{$roleName}': {$roleManager->LAST_ERROR}\n";
                continue;
            }
            echo "✔ Добавлена новая роль '{$roleName}' (ID: {$roleId}). Назначаем права...\n";
        }

        $updateFields = array(
            'NAME' => $roleName,
            'RELATION' => $roleData['PERMISSIONS'],
        );

        if ($roleManager->Update($roleId, $updateFields)) {
            $roleIdsMap[$roleName] = $roleId;
            echo "  ↳ Права для роли '{$roleName}' успешно применены.\n";
        } else {
            echo "  ✖ Ошибка обновления прав роли '{$roleName}': {$roleManager->LAST_ERROR}\n";
        }
    }

    // Дополняем права системной роли "Администратор" полным доступом к новому смарт-процессу
    if ($purchaseSpKey !== '') {
        $adminRole = \CCrmRole::GetList(array(), array('NAME' => 'Администратор'))->Fetch();
        if ($adminRole) {
            $adminId = (int)$adminRole['ID'];
            $adminPerms = \CCrmRole::GetRolePerms($adminId);

            $adminPerms[$purchaseSpKey] = array(
                'READ' => array('-' => 'X'),
                'ADD' => array('-' => 'X'),
                'WRITE' => array('-' => 'X'),
                'DELETE' => array('-' => 'X'),
                'EXPORT' => array('-' => 'X'),
                'IMPORT' => array('-' => 'X'),
            );

            $adminUpdate = array(
                'NAME' => 'Администратор',
                'RELATION' => $adminPerms,
            );
            $roleManager->Update($adminId, $adminUpdate);
            echo "✔ Системной роли 'Администратор' выдан полный доступ к '{$purchaseSpKey}'.\n";
        }
    }

    return $roleIdsMap;
}


/**
 * Находит ID узлов отделов в новом модуле humanresources (b_hr_structure_node)
 * для формирования актуальных кодов доступа SNDR{ID} в новом UI прав CRM.
 *
 * @param array $departmentNames Список названий отделов.
 * @return array Карта [Название => HR_ID].
 */
function resolveHrNodeIdsByNames(array $departmentNames): array
{
    $result = array();

    if (\Bitrix\Main\Loader::includeModule('humanresources') && class_exists('\Bitrix\HumanResources\Model\NodeTable')) {
        $nodesRes = \Bitrix\HumanResources\Model\NodeTable::getList(array(
            'select' => array('ID', 'NAME'),
            'filter' => array(
                '=NAME' => $departmentNames,
                '=TYPE' => \Bitrix\HumanResources\Type\NodeEntityType::DEPARTMENT->value,
            ),
        ));

        while ($row = $nodesRes->fetch()) {
            $result[$row['NAME']] = (int)$row['ID'];
        }
    }

    return $result;
}

/**
 * Шаг 3: Полностью перезаписывает привязки ролей CRM (очищает "Скрыто",
 * настраивает Администратора и привязывает отделы SNDR к рабочим ролям).
 *
 * @param array $config Конфигурация ролей.
 * @param array $roleIdsMap Карта [Название роли => ID роли].
 * @return void
 */
function syncCrmRoleDepartments(array $config, array $roleIdsMap): void
{
    echo "\n--- Шаг 3: Полная перезапись привязок ролей и отделов CRM ---\n";

    $allDeptNames = array('Otus разработчик');
    foreach ($config as $roleData) {
        foreach ($roleData['DEPARTMENTS'] as $deptName) {
            $allDeptNames[$deptName] = $deptName;
        }
    }

    $hrNodesMap = resolveHrNodeIdsByNames(array_values($allDeptNames));

    // Начинаем с чистого массива, чтобы полностью перезаписать все привязки и убрать "Скрыто"
    $relations = array();

    // 1. Настраиваем роль "Администратор"
    $adminRole = \CCrmRole::GetList(array(), array('NAME' => 'Администратор'))->Fetch();
    if ($adminRole) {
        $adminRoleId = (int)$adminRole['ID'];

        // Группа 1: Администраторы (G1)
        $relations['G1'][] = $adminRoleId;
        echo "✔ Роль 'Администратор': привязана группа 'Администраторы' (G1).\n";

        // Группа 2: "Otus разработчик: Сотрудники" (ищем ID группы через D7 GroupTable)
        $deptGroupRow = \Bitrix\Main\GroupTable::getList(array(
            'select' => array('ID', 'NAME'),
            'filter' => array('%=NAME' => 'Otus разработчик%'),
            'limit' => 1,
        ))->fetch();

        if ($deptGroupRow) {
            $gCode = 'G' . (int)$deptGroupRow['ID'];
            $relations[$gCode][] = $adminRoleId;
            echo "✔ Роль 'Администратор': привязана группа '{$deptGroupRow['NAME']}' ({$gCode}).\n";
        } else {
            echo "⚠ Группа пользователей 'Otus разработчик: Сотрудники' не найдена в GroupTable.\n";
        }

        // Отдел: "Otus разработчик - Только сотрудники отдела" (формат SND{HR_ID} без R)
        if (isset($hrNodesMap['Otus разработчик'])) {
            $sndCode = 'SND' . $hrNodesMap['Otus разработчик'];
            $relations[$sndCode][] = $adminRoleId;
            echo "✔ Роль 'Администратор': привязан отдел 'Otus разработчик' только сотрудники ({$sndCode}).\n";
        }
    }

    // 2. Привязываем рабочие отделы к остальным ролям (формат SNDR{HR_ID} — отдел + подотделы)
    foreach ($config as $roleName => $roleData) {
        if (!isset($roleIdsMap[$roleName])) {
            continue;
        }
        $roleId = $roleIdsMap[$roleName];

        foreach ($roleData['DEPARTMENTS'] as $deptName) {
            if (!isset($hrNodesMap[$deptName])) {
                echo "⚠ Узел отдела '{$deptName}' не найден в humanresources.\n";
                continue;
            }
            $prefix = ($deptName === 'Автосервис') ? 'SND' : 'SNDR';
            $deptCode = $prefix . $hrNodesMap[$deptName];
            $relations[$deptCode][] = $roleId;
            echo "✔ Роль '{$roleName}': привязан отдел '{$deptName}' ({$deptCode}).\n";
        }
    }

    $roleManager = new \CCrmRole();
    $roleManager->SetRelation($relations);

    \CCrmRole::ClearCache();
    \Bitrix\Main\Application::getInstance()->getTaggedCache()->clearByTag('crm_role_relation');
}

/**
 * Шаг 4: Проверяет итоговую конфигурацию прав и привязок (SND / SNDR / G) в базе по ТЗ.
 *
 * @param array $config Эталонная конфигурация по ТЗ.
 * @return void
 */
function verifyCrmPermissions(array $config): void
{
    echo "\n--- Шаг 4: Верификация итоговой настройки по ТЗ ---\n";

    $deptNames = array('Otus разработчик');
    foreach ($config as $roleData) {
        foreach ($roleData['DEPARTMENTS'] as $dName) {
            $deptNames[$dName] = $dName;
        }
    }
    $resolvedNodes = resolveHrNodeIdsByNames(array_values($deptNames));

    $actualRelations = array();
    $relRes = \CCrmRole::GetRelation();
    while ($row = $relRes->Fetch()) {
        $actualRelations[(int)$row['ROLE_ID']][] = $row['RELATION'];
    }

    $allPassed = true;

    // Проверяем роль "Администратор"
    $adminRole = \CCrmRole::GetList(array(), array('NAME' => 'Администратор'))->Fetch();
    if ($adminRole) {
        $adminId = (int)$adminRole['ID'];
        $adminCodes = $actualRelations[$adminId] ?? array();
        $expectedSnd = isset($resolvedNodes['Otus разработчик']) ? 'SND' . $resolvedNodes['Otus разработчик'] : '';

        if (in_array('G1', $adminCodes, true) && ($expectedSnd === '' || in_array($expectedSnd, $adminCodes, true))) {
            echo "✔ ОК: Роль 'Администратор' (ID: {$adminId}) очищена от 'Скрыто' и настроена корректно.\n";
        } else {
            $allPassed = false;
            echo "✖ ОШИБКА В РОЛИ 'Администратор': не найдены привязки G1 или {$expectedSnd}.\n";
        }
    }

    // Проверяем рабочие роли по ТЗ
    foreach ($config as $roleName => $expectedData) {
        $roleRow = \CCrmRole::GetList(array(), array('NAME' => $roleName))->Fetch();
        if (!$roleRow) {
            echo "✖ ПРОВАЛ: Роль '{$roleName}' отсутствует в БД!\n";
            $allPassed = false;
            continue;
        }

        $roleId = (int)$roleRow['ID'];
        $actualPerms = \CCrmRole::GetRolePerms($roleId);
        $roleErrors = array();

        foreach ($expectedData['PERMISSIONS'] as $entity => $actions) {
            foreach ($actions as $action => $stages) {
                foreach ($stages as $stage => $expectedLevel) {
                    $actualLevel = $actualPerms[$entity][$action][$stage] ?? '';
                    if ($actualLevel !== $expectedLevel) {
                        $roleErrors[] = "{$entity}.{$action}[{$stage}]: ожидалось '{$expectedLevel}', получено '{$actualLevel}'";
                    }
                }
            }
        }

        $assignedCodes = $actualRelations[$roleId] ?? array();
        foreach ($expectedData['DEPARTMENTS'] as $deptName) {
            $prefix = ($deptName === 'Автосервис') ? 'SND' : 'SNDR';
            $expectedCode = isset($resolvedNodes[$deptName]) ? $prefix . $resolvedNodes[$deptName] : '';
            if ($expectedCode === '' || !in_array($expectedCode, $assignedCodes, true)) {
                $roleErrors[] = "Не привязан отдел '{$deptName}' ({$expectedCode})";
            }
        }

        if (empty($roleErrors)) {
            echo "✔ ОК: Роль '{$roleName}' (ID: {$roleId}) полностью соответствует ТЗ.\n";
        } else {
            $allPassed = false;
            echo "✖ ОШИБКИ В РОЛИ '{$roleName}' (ID: {$roleId}):\n";
            foreach ($roleErrors as $err) {
                echo "   - {$err}\n";
            }
        }
    }

    echo "\n---------------------------------------------------------\n";
    if ($allPassed) {
        echo " ИТОГ ПРОВЕРКИ: ВСЕ ПРАВА И ОТДЕЛЫ НАСТРОЕНЫ КОРРЕКТНО!\n";
    } else {
        echo " ИТОГ ПРОВЕРКИ: ОБНАРУЖЕНЫ РАСХОЖДЕНИЯ (СМ. СПИСОК ВЫШЕ).\n";
    }
    echo "---------------------------------------------------------\n";
}


// =========================================================================
// ЗАПУСК МОДУЛЬНОГО БЛОКА НАСТРОЙКИ ПРАВ CRM
// =========================================================================
$serviceCategoryId = findCrmCategoryIdByName('Сервисное обслуживание');
echo "Найдена воронка 'Сервисное обслуживание' (ID: {$serviceCategoryId}).\n";

$purchaseSpKey = findSmartProcessPermissionKey('Заявки на закупку');
echo "Найден ключ смарт-процесса 'Заявки на закупку': " . ($purchaseSpKey ?: 'не найден') . "\n\n";

/**
 * Шаг 5: Настраивает права доступа к Торговому каталогу (в админке IBlock и в /shop/settings/permissions/)
 * для всех сотрудников автосервиса, чтобы работали кнопки «Добавить товар» и «Выбрать товар» в CRM.
 *
 * @return void
 */
function syncCatalogPermissionsForStaff(): void
{
    echo "\n--- Шаг 5: Настройка прав доступа к Торговому каталогу (Админка + Битрикс24) ---\n";

    if (!Loader::includeModule('catalog') || !Loader::includeModule('iblock')) {
        echo "⚠ Модуль catalog или iblock не подключен.\n";
        return;
    }

    // 1. Находим группу пользователей "Сотрудники"
    $employeeGroupId = 0;
    $groupRes = \Bitrix\Main\GroupTable::getList(array(
        'select' => array('ID', 'NAME'),
        'filter' => array(
            'LOGIC' => 'OR',
            array('=STRING_ID' => 'EMPLOYEES'),
            array('=STRING_ID' => 'PORTAL_EMPLOYEES'),
            array('%=NAME' => '%Сотрудники%'),
        ),
        'order' => array('ID' => 'ASC'),
        'limit' => 1,
    ));
    if ($gRow = $groupRes->fetch()) {
        $employeeGroupId = (int)$gRow['ID'];
    }

    // 2. Выдаем группе "Сотрудники" право "Чтение" (R) на инфоблок каталога в админке
    $catIbRow = \Bitrix\Catalog\CatalogIblockTable::getList(array(
        'select' => array('IBLOCK_ID'),
        'limit' => 1,
    ))->fetch();

    if ($catIbRow && $employeeGroupId > 0) {
        $catalogIblockId = (int)$catIbRow['IBLOCK_ID'];
        $perms = \CIBlock::GetGroupPermissions($catalogIblockId);
        if (!is_array($perms)) {
            $perms = array();
        }
        $curRight = (string)($perms[$employeeGroupId] ?? '');
        if ($curRight === '' || $curRight === 'D') {
            $perms[$employeeGroupId] = 'R';
            \CIBlock::SetPermission($catalogIblockId, $perms);
            echo "✔ Админка (IBlock ID: {$catalogIblockId}): группе 'Сотрудники' (ID: {$employeeGroupId}) выдано право 'Чтение' (R).\n";
        } else {
            echo "ℹ Админка (IBlock ID: {$catalogIblockId}): у группы 'Сотрудники' уже установлено право '{$curRight}'.\n";
        }
    }

    // 3. Приводим роли Каталога/Склада (/shop/settings/permissions/) к единому виду с CRM
    $connection = \Bitrix\Main\Application::getConnection();
    $sqlHelper = $connection->getSqlHelper();

    if ($connection->isTableExists('b_catalog_role') && $connection->isTableExists('b_catalog_role_relation')) {
        $allDeptNames = array('Otus разработчик', 'Автосервис', 'Ремзона', 'Отдел продаж', 'Отдел закупок', 'Бухгалтерия');
        $hrNodes = resolveHrNodeIdsByNames($allDeptNames);

        // 3.1. Роль "Руководитель" (первая роль) — как роль "Администратор" в CRM (G1 + группа корня + SND корня)
        $chiefRole = $connection->query(
            "SELECT ID FROM b_catalog_role WHERE NAME LIKE '%CHIEF%' OR NAME LIKE '%ADMIN%' OR NAME = 'Руководитель' ORDER BY ID ASC LIMIT 1"
        )->fetch();
        if (!$chiefRole) {
            $chiefRole = $connection->query("SELECT ID FROM b_catalog_role ORDER BY ID ASC LIMIT 1")->fetch();
        }

        if ($chiefRole) {
            $chiefRoleId = (int)$chiefRole['ID'];
            $chiefRelations = array('G1');

            $deptGroupRow = \Bitrix\Main\GroupTable::getList(array(
                'select' => array('ID'),
                'filter' => array('%=NAME' => 'Otus разработчик%'),
                'limit' => 1,
            ))->fetch();
            if ($deptGroupRow) {
                $chiefRelations[] = 'G' . (int)$deptGroupRow['ID'];
            }
            if (!empty($hrNodes['Otus разработчик'])) {
                $chiefRelations[] = 'SND' . (int)$hrNodes['Otus разработчик'];
            }

            $connection->queryExecute("DELETE FROM b_catalog_role_relation WHERE ROLE_ID = {$chiefRoleId}");
            foreach (array_unique($chiefRelations) as $relCode) {
                $safeRel = $sqlHelper->forSql($relCode);
                $connection->queryExecute("INSERT INTO b_catalog_role_relation (ROLE_ID, RELATION) VALUES ({$chiefRoleId}, '{$safeRel}')");
            }
            echo "✔ Каталог: роль 'Руководитель' (ID: {$chiefRoleId}) приведена к виду CRM (" . implode(', ', $chiefRelations) . ").\n";
        }

        // 3.2. Роль "Менеджер" (вторая роль) — явный список всех 5 отделов (включая отдел директора)
        $managerRole = $connection->query(
            "SELECT ID FROM b_catalog_role WHERE NAME LIKE '%MANAGER%' OR NAME = 'Менеджер' ORDER BY ID ASC LIMIT 1"
        )->fetch();
        if (!$managerRole) {
            $managerRole = $connection->query("SELECT ID FROM b_catalog_role ORDER BY ID ASC LIMIT 1 OFFSET 1")->fetch();
        }

        if ($managerRole) {
            $managerRoleId = (int)$managerRole['ID'];
            $managerRelations = array();

            // Отдел директора (только сотрудники отдела, без дублирования подотделов)
            if (!empty($hrNodes['Автосервис'])) {
                $managerRelations[] = 'SND' . (int)$hrNodes['Автосервис'];
            }
            // Остальные 4 рабочих отдела (с подотделами)
            foreach (array('Ремзона', 'Отдел продаж', 'Отдел закупок', 'Бухгалтерия') as $subDept) {
                if (!empty($hrNodes[$subDept])) {
                    $managerRelations[] = 'SNDR' . (int)$hrNodes[$subDept];
                }
            }

            $connection->queryExecute("DELETE FROM b_catalog_role_relation WHERE ROLE_ID = {$managerRoleId}");
            foreach (array_unique($managerRelations) as $relCode) {
                $safeRel = $sqlHelper->forSql($relCode);
                $connection->queryExecute("INSERT INTO b_catalog_role_relation (ROLE_ID, RELATION) VALUES ({$managerRoleId}, '{$safeRel}')");
            }
            echo "✔ Каталог: в роль 'Менеджер' (ID: {$managerRoleId}) добавлены все 5 отделов (" . implode(', ', $managerRelations) . ").\n";
        }

        \Bitrix\Main\Application::getInstance()->getManagedCache()->cleanDir('catalog_access');
    }
}

$permissionsConfig = getCrmPermissionsConfig($serviceCategoryId, $purchaseSpKey);
$roleIdsMap = syncCrmRolesAndPermissions($permissionsConfig, $purchaseSpKey);
syncCrmRoleDepartments($permissionsConfig, $roleIdsMap);
verifyCrmPermissions($permissionsConfig);
syncCatalogPermissionsForStaff();
echo "</pre>";
