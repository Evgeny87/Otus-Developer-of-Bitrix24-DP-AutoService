<?php
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Crm\Service\Container;
use Bitrix\Crm\StatusTable;
use Bitrix\HumanResources\Item\Node;
use Bitrix\HumanResources\Model\NodeTable;
use Bitrix\HumanResources\Service\Container as HrContainer;
use Bitrix\HumanResources\Type\NodeEntityType;
use Bitrix\Iblock\IblockTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Loader;
use Bitrix\Group\UserGroupTable;
use Bitrix\HumanResources\Item\NodeMember;
use Bitrix\HumanResources\Model\NodeMemberTable;
use Bitrix\HumanResources\Type\MemberEntityType;
use Bitrix\Main\UserTable;
use Bitrix\Crm\Model\Dynamic\TypeTable;

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск скрипта разрешен только администраторам системы.');
}

if (
    !Loader::includeModule('crm')
    || !Loader::includeModule('iblock')
    || !Loader::includeModule('intranet')
    || !Loader::includeModule('humanresources')
) {
    die('Ошибка: не удалось подключить обязательные модули.');
}

echo "<pre>\n";
echo "=========================================================\n";
echo " СТАРТ АВТОМАТИЗАЦИИ СТРУКТУРЫ И CRM ДЛЯ ДИПЛОМНОГО ПРОЕКТА\n";
echo "=========================================================\n\n";

// =========================================================================
// БЛОК 1. СИНХРОННОЕ СОЗДАНИЕ ОТДЕЛОВ (АДМИНКА IBLOCK + HUMANRESOURCES D7)
// =========================================================================
echo "--- Блок 1: Настройка структуры подразделений ---\n";

$structureIblock = IblockTable::getList(array(
    'select' => array('ID'),
    'filter' => array(
        '=IBLOCK_TYPE_ID' => 'structure',
        '=CODE' => 'departments',
    ),
    'limit' => 1,
))->fetch();

$structureIblockId = $structureIblock ? (int)$structureIblock['ID'] : 3;

/**
 * Создает отдел одновременно в инфоблоке (для админки и UF_DEPARTMENT)
 * и в модуле humanresources (для визуальной схемы /hr/structure/).
 *
 * @param string $name Название отдела.
 * @param int $iblockId ID инфоблока "Подразделения".
 * @param int $iblockParentId ID родительского раздела в инфоблоке (0 для корня).
 * @param int $hrParentId ID родительского узла в b_hr_structure_node (0 для корня).
 * @param int $structureId ID дерева структуры в humanresources.
 * @return array{iblockId: int, hrId: int}
 * @throws \Throwable
 */
function ensureSyncedDepartment(
    string $name,
    int $iblockId,
    int $iblockParentId,
    int $hrParentId,
    int $structureId
): array {
    // 1. Создаем или находим раздел в инфоблоке (виден в админке)
    $iblockFilter = array(
        '=IBLOCK_ID' => $iblockId,
        '=IBLOCK_SECTION_ID' => $iblockParentId > 0 ? $iblockParentId : null,
    );
    if ($iblockParentId > 0) {
        $iblockFilter['=NAME'] = $name;
    }

    $existingSection = SectionTable::getList(array(
        'select' => array('ID', 'NAME'),
        'filter' => $iblockFilter,
        'order' => array('ID' => 'ASC'),
        'limit' => 1,
    ))->fetch();

    $sectionManager = new \CIBlockSection();
    if ($existingSection) {
        $sectionId = (int)$existingSection['ID'];
        if ($existingSection['NAME'] !== $name) {
            $sectionManager->Update($sectionId, array('NAME' => $name));
        }
    } else {
        $sectionId = (int)$sectionManager->Add(array(
            'IBLOCK_ID' => $iblockId,
            'NAME' => $name,
            'IBLOCK_SECTION_ID' => $iblockParentId > 0 ? $iblockParentId : false,
            'ACTIVE' => 'Y',
        ));
        if ($sectionId <= 0) {
            throw new \RuntimeException($sectionManager->LAST_ERROR ?: 'Ошибка создания раздела в инфоблоке');
        }
    }

    $accessCode = 'D' . $sectionId;

    // 2. Создаем или находим узел в humanresources (виден на /hr/structure/)
    $hrFilter = array(
        '=TYPE' => NodeEntityType::DEPARTMENT->value,
        '=PARENT_ID' => $hrParentId,
    );
    if ($hrParentId > 0) {
        $hrFilter['=NAME'] = $name;
    }

    $existingNode = NodeTable::getList(array(
        'select' => array('ID'),
        'filter' => $hrFilter,
        'order' => array('ID' => 'ASC'),
        'limit' => 1,
    ))->fetch();

    if ($existingNode) {
        return array(
            'iblockId' => $sectionId,
            'hrId' => (int)$existingNode['ID'],
        );
    }

    // Собираем DTO-объект Node через Reflection под текущую версию ядра
    $reflection = new \ReflectionClass(Node::class);
    $constructor = $reflection->getConstructor();
    $args = array();

    $valuesMap = array(
        'name' => $name,
        'type' => NodeEntityType::DEPARTMENT,
        'structureId' => $structureId,
        'parentId' => $hrParentId,
        'accessCode' => $accessCode,
    );

    if ($constructor) {
        foreach ($constructor->getParameters() as $param) {
            $paramName = $param->getName();
            if (array_key_exists($paramName, $valuesMap)) {
                $args[] = $valuesMap[$paramName];
            } elseif ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
            } else {
                $args[] = null;
            }
        }
    }

    $nodeItem = $reflection->newInstanceArgs($args);
    $nodeRepository = HrContainer::getNodeRepository();

    if (method_exists($nodeRepository, 'create')) {
        $savedNode = $nodeRepository->create($nodeItem);
        $hrId = (int)$savedNode->id;
    } else {
        $methods = implode(', ', get_class_methods($nodeRepository));
        throw new \RuntimeException("Метод create не найден в NodeRepository. Доступные методы: {$methods}");
    }

    return array(
        'iblockId' => $sectionId,
        'hrId' => $hrId,
    );
}

try {
    $rootNode = NodeTable::getList(array(
        'select' => array('ID', 'NAME', 'STRUCTURE_ID'),
        'filter' => array(
            '=PARENT_ID' => 0,
            '=TYPE' => NodeEntityType::DEPARTMENT->value,
        ),
        'order' => array('ID' => 'ASC'),
        'limit' => 1,
    ))->fetch();

    if (!$rootNode) {
        throw new \RuntimeException('Корневой узел оргструктуры не найден.');
    }

    $structureId = (int)$rootNode['STRUCTURE_ID'];
    $rootData = ensureSyncedDepartment('Otus разработчик', $structureIblockId, 0, 0, $structureId);
    echo "✔ Корень 'Otus разработчик' (Iblock ID: {$rootData['iblockId']}, HR ID: {$rootData['hrId']}).\n";

    $serviceData = ensureSyncedDepartment(
        'Автосервис',
        $structureIblockId,
        $rootData['iblockId'],
        $rootData['hrId'],
        $structureId
    );
    echo "✔ Отдел 'Автосервис' (Iblock ID: {$serviceData['iblockId']}, HR ID: {$serviceData['hrId']}).\n";

    $departments = array('Ремзона', 'Отдел продаж', 'Отдел закупок', 'Бухгалтерия');
    $deptMap = array(
        'Автосервис' => $serviceData,
    );

    foreach ($departments as $deptName) {
        $subData = ensureSyncedDepartment(
            $deptName,
            $structureIblockId,
            $serviceData['iblockId'],
            $serviceData['hrId'],
            $structureId
        );
        $deptMap[$deptName] = $subData;
        echo "✔ Подотдел '{$deptName}' (Iblock ID: {$subData['iblockId']}, HR ID: {$subData['hrId']}).\n";
    }
    echo "✔ Структура синхронизирована в админке и на схеме портала!\n";
} catch (\Throwable $e) {
    echo "✖ Ошибка структуры: " . $e->getMessage() . "\n";
}

// =========================================================================
// БЛОК 2. СОЗДАНИЕ CRM-ВОРОНКИ И СТАДИЙ РЕМОНТА ЧЕРЕЗ ФАБРИКУ D7
// =========================================================================
echo "\n--- Блок 2: Создание CRM-воронки и стадий ремонта ---\n";

$categoryName = 'Сервисное обслуживание';
$categoryId = null;

$factory = Container::getInstance()->getFactory(\CCrmOwnerType::Deal);
if ($factory) {
    foreach ($factory->getCategories() as $category) {
        if ($category->getName() === $categoryName) {
            $categoryId = $category->getId();
            echo "Воронка '{$categoryName}' уже существует (ID: {$categoryId}). Проверяем стадии...\n";
            break;
        }
    }

    if (!$categoryId) {
        $newCategory = $factory->createCategory(array(
            'NAME' => $categoryName,
            'SORT' => 100,
        ));
        $saveResult = $newCategory->save();

        if ($saveResult->isSuccess()) {
            $categoryId = $newCategory->getId();
            echo "✔ Создана новая воронка '{$categoryName}' (ID: {$categoryId}).\n";
        } else {
            echo "✖ Ошибка создания воронки: " . implode(', ', $saveResult->getErrorMessages()) . "\n";
        }
    }

    if ($categoryId) {
        $targetNames = array('Приемка', 'Диагностика', 'Ожидание запчастей', 'Ремонт', 'Проверка', 'Завершено');
        $statusDb = StatusTable::getList(array(
            'filter' => array('%=STATUS_ID' => 'C' . $categoryId . ':%'),
            'order' => array('SORT' => 'ASC'),
        ));

        $index = 0;
        while ($statusRow = $statusDb->fetch()) {
            if (isset($targetNames[$index])) {
                StatusTable::update($statusRow['ID'], array('NAME' => $targetNames[$index]));
                echo "✔ Стадия переименована в '{$targetNames[$index]}'\n";
            }
            $index++;
        }
    }
}


// =========================================================================
// БЛОК 3. СОЗДАНИЕ СМАРТ-ПРОЦЕССА "ЗАЯВКИ НА ЗАКУПКУ" (D7)
// =========================================================================
echo "\n--- Блок 3: Создание смарт-процесса 'Заявки на закупку' ---\n";

$spTitle = 'Заявки на закупку';
$spName = 'PurchaseRequest';
$spEntityTypeId = 0;

$existingSp = TypeTable::getList(array(
    'select' => array('ID', 'ENTITY_TYPE_ID', 'TITLE'),
    'filter' => array(
        'LOGIC' => 'OR',
        array('=TITLE' => $spTitle),
        array('=NAME' => $spName),
    ),
    'limit' => 1,
))->fetch();

if ($existingSp) {
    $spEntityTypeId = (int)$existingSp['ENTITY_TYPE_ID'];
    echo "Смарт-процесс '{$spTitle}' уже существует (ENTITY_TYPE_ID: {$spEntityTypeId}).\n";
} else {
    $nextEntityTypeId = method_exists(TypeTable::class, 'getNextAvailableEntityTypeId')
        ? (int)TypeTable::getNextAvailableEntityTypeId()
        : 0;

    if ($nextEntityTypeId <= 0) {
        $maxRow = TypeTable::getList(array(
            'select' => array('ENTITY_TYPE_ID'),
            'order' => array('ENTITY_TYPE_ID' => 'DESC'),
            'limit' => 1,
        ))->fetch();
        $nextEntityTypeId = $maxRow ? ((int)$maxRow['ENTITY_TYPE_ID'] + 2) : 1030;
    }

    // В свежем ядре D7 BooleanField в TypeTable строго требует bool (true / false), а не 'Y' / 'N'
    $addResult = TypeTable::add(array(
        'ENTITY_TYPE_ID' => $nextEntityTypeId,
        'NAME' => $spName,
        'TITLE' => $spTitle,
        'IS_STAGES_ENABLED' => true,
        'IS_LINK_WITH_PRODUCTS_ENABLED' => true,
        'IS_CLIENT_ENABLED' => true,
        'IS_MYCOMPANY_ENABLED' => true,
        'IS_BIZ_PROC_ENABLED' => true,
        'IS_AUTOMATION_ENABLED' => true,
        'IS_BEGIN_CLOSE_DATES_ENABLED' => true,
        'IS_OBSERVERS_ENABLED' => true,
        'IS_RECYCLEBIN_ENABLED' => true,
        'IS_SET_OPEN_PERMISSIONS' => false,
    ));

    if ($addResult->isSuccess()) {
        $spEntityTypeId = $nextEntityTypeId;
        echo "✔ Создан смарт-процесс '{$spTitle}' (ENTITY_TYPE_ID: {$spEntityTypeId}).\n";
    } else {
        echo "✖ Ошибка создания смарт-процесса: " . implode(', ', $addResult->getErrorMessages()) . "\n";
    }
}

// Настраиваем стадии смарт-процесса закупок строго по ТЗ
if ($spEntityTypeId > 0) {
    $spFactory = Container::getInstance()->getFactory($spEntityTypeId);
    if ($spFactory) {
        $defaultCategory = $spFactory->getDefaultCategory();
        $spCategoryId = $defaultCategory ? $defaultCategory->getId() : 0;

        if ($spCategoryId > 0) {
            $spStageEntityId = 'DYNAMIC_' . $spEntityTypeId . '_STAGE_' . $spCategoryId;

            $spStatusDb = StatusTable::getList(array(
                'filter' => array('=ENTITY_ID' => $spStageEntityId),
                'order' => array('SORT' => 'ASC'),
            ));

            $workStages = array('Новая заявка', 'На согласовании');
            $workIdx = 0;

            while ($stRow = $spStatusDb->fetch()) {
                $semantics = (string)$stRow['SEMANTICS'];

                if ($semantics === 'S') {
                    // Финальная успешная стадия
                    StatusTable::update($stRow['ID'], array('NAME' => 'Выполнено'));
                    echo "  ✔ Финальная успешная стадия переименована в 'Выполнено'\n";
                } elseif ($semantics === 'F') {
                    // Финальная провальная стадия
                    StatusTable::update($stRow['ID'], array('NAME' => 'Отклонено'));
                    echo "  ✔ Финальная провальная стадия переименована в 'Отклонено'\n";
                } else {
                    // Рабочие стадии
                    if (isset($workStages[$workIdx])) {
                        StatusTable::update($stRow['ID'], array('NAME' => $workStages[$workIdx]));
                        echo "  ✔ Рабочая стадия переименована в '{$workStages[$workIdx]}'\n";
                        $workIdx++;
                    } else {
                        // Удаляем лишнюю промежуточную стадию из шаблона, чтобы остались только 2 рабочие
                        StatusTable::delete($stRow['ID']);
                    }
                }
            }
        }
    }
}

// =========================================================================
// БЛОК 4: Идемпотентное создание поля «Причина отказа (OTUS)» и настройка «Показывать всегда»
// =========================================================================
echo "\n--- БЛОК 4: Настройка поля причины отказа для PurchaseRequest ---\n";

$purchaseSpRow = \Bitrix\Crm\Model\Dynamic\TypeTable::getList(array(
    'select' => array('ID', 'ENTITY_TYPE_ID'),
    'filter' => array('=NAME' => 'PurchaseRequest'),
    'limit' => 1,
))->fetch();

if ($purchaseSpRow) {
    $spInternalId = (int)$purchaseSpRow['ID'];
    $spEntityTypeId = (int)$purchaseSpRow['ENTITY_TYPE_ID'];
    $ufEntityId = 'CRM_' . $spInternalId;
    $rejectFieldName = 'UF_CRM_' . $spInternalId . '_OTUS_REJECT_REASON';

    $existingRejectUf = \Bitrix\Main\UserFieldTable::getList(array(
        'select' => array('ID', 'FIELD_NAME'),
        'filter' => array(
            '=ENTITY_ID' => $ufEntityId,
            '=FIELD_NAME' => $rejectFieldName,
        ),
        'limit' => 1,
    ))->fetch();

    if (!$existingRejectUf) {
        $userTypeEntity = new \CUserTypeEntity();
        $newUfId = (int)$userTypeEntity->Add(array(
            'ENTITY_ID' => $ufEntityId,
            'FIELD_NAME' => $rejectFieldName,
            'USER_TYPE_ID' => 'string',
            'XML_ID' => 'OTUS_PURCHASE_REJECT_REASON',
            'SORT' => 500,
            'MULTIPLE' => 'N',
            'MANDATORY' => 'N',
            'SHOW_FILTER' => 'I',
            'SHOW_IN_LIST' => 'Y',
            'EDIT_IN_LIST' => 'Y',
            'IS_SEARCHABLE' => 'Y',
            'SETTINGS' => array(
                'SIZE' => 60,
                'ROWS' => 3,
            ),
            'EDIT_FORM_LABEL' => array('ru' => 'Причина отказа (OTUS)', 'en' => 'Rejection Reason'),
            'LIST_COLUMN_LABEL' => array('ru' => 'Причина отказа', 'en' => 'Rejection Reason'),
            'LIST_FILTER_LABEL' => array('ru' => 'Причина отказа', 'en' => 'Rejection Reason'),
        ));
        echo $newUfId > 0
            ? "✔ Поле {$rejectFieldName} успешно создано (ID = {$newUfId}).\n"
            : "✖ Ошибка создания поля {$rejectFieldName}.\n";
    } else {
        echo "ℹ Поле {$rejectFieldName} уже существует (ID = {$existingRejectUf['ID']}).\n";
    }

    $spFactory = \Bitrix\Crm\Service\Container::getInstance()->getFactory($spEntityTypeId);
    $defaultCat = $spFactory ? $spFactory->getDefaultCategory() : null;
    $catId = $defaultCat ? (int)$defaultCat->getId() : 0;

    $editorConfigId = 'dynamic_' . $spEntityTypeId . '_details_c' . $catId;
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
                        'title' => 'Об элементе',
                        'type' => 'section',
                        'elements' => array(
                            array('name' => 'TITLE'),
                            array('name' => 'STAGE_ID'),
                            array('name' => 'OPPORTUNITY_WITH_CURRENCY'),
                            array('name' => 'ASSIGNED_BY_ID'),
                            array('name' => $rejectFieldName),
                        ),
                    ),
                    array(
                        'name' => 'products',
                        'title' => 'Товары',
                        'type' => 'section',
                        'elements' => array(
                            array('name' => 'PRODUCT_ROW_SUMMARY'),
                        ),
                    ),
                ),
            ),
        );
    }

    $hasRejectField = false;
    foreach ($currentSections as &$col) {
        if (!isset($col['elements']) || !is_array($col['elements'])) {
            continue;
        }
        foreach ($col['elements'] as &$section) {
            if (!isset($section['elements']) || !is_array($section['elements'])) {
                continue;
            }
            foreach ($section['elements'] as &$fieldItem) {
                if (($fieldItem['name'] ?? '') === $rejectFieldName) {
                    $hasRejectField = true;
                    $fieldItem['optionFlags'] = '1';
                }
            }
            unset($fieldItem);

            if (!$hasRejectField && ($section['name'] ?? '') === 'main') {
                $section['elements'][] = array(
                    'name' => $rejectFieldName,
                    'optionFlags' => '1',
                );
                $hasRejectField = true;
            }
        }
        unset($section);
    }
    unset($col);

    \CUserOptions::SetOption('crm.entity.editor', $commonConfigName, $currentSections, true);
    \CUserOptions::SetOption('ui.form.editor', $commonConfigName, $currentSections, true);

    $connection = \Bitrix\Main\Application::getConnection();
    $sqlHelper = $connection->getSqlHelper();
    $lowerPrefix = $sqlHelper->forSql($editorConfigId . '%');
    $connection->queryExecute(
        "DELETE FROM b_user_option WHERE CATEGORY IN ('crm.entity.editor', 'ui.form.editor') AND COMMON = 'N' AND NAME LIKE '{$lowerPrefix}'"
    );

    \Bitrix\Main\Application::getInstance()->getManagedCache()->cleanDir('user_option');
    echo "✔ Карточка {$commonConfigName} настроена: поле {$rejectFieldName} закреплено с флагом «Показывать всегда».\n";
} else {
    echo "⚠ Смарт-процесс PurchaseRequest не найден, настройка поля пропущена.\n";
}

// =========================================================================
// БЛОК 5. СОЗДАНИЕ РОЛЕЙ ДОСТУПА В CRM
// =========================================================================
echo "\n--- Блок 5: Настройка ролей и прав доступа CRM ---\n";

$crmRoles = array('Механик', 'Менеджер', 'Закупщик');
$roleObj = new \CCrmRole();

foreach ($crmRoles as $roleName) {
    $roleCheck = \CCrmRole::GetList(array(), array('NAME' => $roleName))->Fetch();
    if ($roleCheck) {
        echo "Роль CRM '{$roleName}' уже существует (ID: {$roleCheck['ID']}).\n";
    } else {
        $roleFields = array('NAME' => $roleName);
        $roleId = $roleObj->Add($roleFields);
        echo "✔ Создана роль CRM: '{$roleName}' (ID: {$roleId}).\n";
    }
}

// =========================================================================
// БЛОК 6. СОЗДАНИЕ СОТРУДНИКОВ ПО ТЗ И ПРОВЕРЯЮЩЕГО (С ПРИВЯЗКОЙ К HR)
// =========================================================================
echo "\n--- Блок 6: Создание сотрудников автосервиса и файла доступов ---\n";

$request = \Bitrix\Main\Context::getCurrent()->getRequest();
$protocol = $request->isHttps() ? 'https://' : 'http://';
$host = $request->getHttpHost() ?: (string)\Bitrix\Main\Config\Option::get('main', 'server_name', 'localhost');
$portalUrl = $protocol . $host . '/';

$credentialsFile = $_SERVER['DOCUMENT_ROOT'] . '/local/tools/credentials.txt';
$credentialsContent = "=== ДОСТУПЫ ДЛЯ ТЕСТИРОВАНИЯ И ПРОВЕРКИ ДИПЛОМА ===\n";
$credentialsContent .= 'Сгенерировано: ' . date('Y-m-d H:i:s') . "\n";
$credentialsContent .= 'Адрес портала: ' . $portalUrl . "\n\n";

// Находим системные группы сотрудников Интранета строго по STRING_ID (исключая EXTRANET)
$employeeGroupIds = array();
$extranetGroupId = 0;

$groupRes = \Bitrix\Main\GroupTable::getList(array(
    'select' => array('ID', 'STRING_ID', 'NAME'),
    'filter' => array(
        '=STRING_ID' => array('EMPLOYEES', 'PORTAL_EMPLOYEES', 'EXTRANET'),
    ),
    'order' => array('ID' => 'ASC'),
));
while ($groupRow = $groupRes->fetch()) {
    $gId = (int)$groupRow['ID'];
    $strId = (string)$groupRow['STRING_ID'];
    if ($strId === 'EXTRANET') {
        $extranetGroupId = $gId;
    } elseif ($gId > 0) {
        $employeeGroupIds[] = $gId;
    }
}

$employeeGroupIds = array_values(array_unique($employeeGroupIds));
$employeeGroupId = !empty($employeeGroupIds) ? (int)$employeeGroupIds[0] : 12;
if (empty($employeeGroupIds)) {
    $employeeGroupIds = array($employeeGroupId);
}

/**
 * Привязывает сотрудника к отделу в humanresources и старой админке,
 * а также назначает руководителем в обеих системах по реальной схеме полей БД.
 *
 * @param int $userId ID пользователя.
 * @param int $iblockSectionId ID раздела в инфоблоке структуры.
 * @param int $hrNodeId ID узла в b_hr_structure_node.
 * @param bool $isHead Назначить руководителем отдела.
 * @return void
 */
function syncDepartmentMemberAndHead(int $userId, int $iblockSectionId, int $hrNodeId, bool $isHead = false): void
{
    if ($userId <= 0 || $hrNodeId <= 0) {
        return;
    }

    // 1. Обновляем руководителя в старой админке через $USER_FIELD_MANAGER
    if ($isHead && $iblockSectionId > 0) {
        global $USER_FIELD_MANAGER;
        $structureIblockId = (int)\Bitrix\Main\Config\Option::get('intranet', 'iblock_structure', 3);
        if ($structureIblockId <= 0) {
            $structureIblockId = 3;
        }
        $USER_FIELD_MANAGER->Update(
            'IBLOCK_' . $structureIblockId . '_SECTION',
            $iblockSectionId,
            array('UF_HEAD' => $userId)
        );
    }

    // 2. Ищем реальный ID роли руководителя (HEAD / DEPARTMENT_HEAD) или сотрудника в RoleTable
    $roleId = null;
    if (class_exists('\Bitrix\HumanResources\Model\RoleTable')) {
        $rolesRes = \Bitrix\HumanResources\Model\RoleTable::getList(array(
            'select' => array('ID', 'XML_ID'),
        ));
        while ($rRow = $rolesRes->fetch()) {
            $xml = strtoupper((string)$rRow['XML_ID']);
            if ($isHead && strpos($xml, 'HEAD') !== false && strpos($xml, 'DEPUTY') === false) {
                $roleId = (int)$rRow['ID'];
                break;
            }
            if (!$isHead && strpos($xml, 'EMPLOYEE') !== false) {
                $roleId = (int)$rRow['ID'];
                break;
            }
        }
    }

    // 3. Находим или создаем привязку сотрудника к узлу в b_hr_structure_node_member
    $existingMember = NodeMemberTable::getList(array(
        'select' => array('ID'),
        'filter' => array(
            '=ENTITY_TYPE' => MemberEntityType::USER->value,
            '=ENTITY_ID' => $userId,
            '=NODE_ID' => $hrNodeId,
        ),
        'limit' => 1,
    ))->fetch();

    $memberId = 0;

    if ($existingMember) {
        $memberId = (int)$existingMember['ID'];
    } else {
        $reflection = new \ReflectionClass(NodeMember::class);
        $constructor = $reflection->getConstructor();
        $args = array();

        $valuesMap = array(
            'entityType' => MemberEntityType::USER,
            'entityId' => $userId,
            'nodeId' => $hrNodeId,
            'active' => true,
            'role' => $roleId,
            'roles' => $roleId !== null ? array($roleId) : array(),
        );

        if ($constructor) {
            foreach ($constructor->getParameters() as $param) {
                $paramName = $param->getName();
                if (array_key_exists($paramName, $valuesMap)) {
                    $args[] = $valuesMap[$paramName];
                } elseif ($param->isDefaultValueAvailable()) {
                    $args[] = $param->getDefaultValue();
                } else {
                    $args[] = null;
                }
            }
        }

        $memberItem = $reflection->newInstanceArgs($args);
        $memberRepository = HrContainer::getNodeMemberRepository();
        if (method_exists($memberRepository, 'create')) {
            $createdMember = $memberRepository->create($memberItem);
            $memberId = (int)$createdMember->id;
        }
    }

    // 4. Записываем роль только в связующую таблицу NodeMemberRoleTable (поле ROLE в NodeMemberTable является ManyToMany)
    if ($memberId > 0 && $roleId !== null && class_exists('\Bitrix\HumanResources\Model\NodeMemberRoleTable')) {
        $roleLinkFields = \Bitrix\HumanResources\Model\NodeMemberRoleTable::getEntity()->getFields();
        $memberCol = isset($roleLinkFields['MEMBER_ID']) ? 'MEMBER_ID' : 'NODE_MEMBER_ID';

        $oldLinks = \Bitrix\HumanResources\Model\NodeMemberRoleTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=' . $memberCol => $memberId),
        ));
        while ($oldLink = $oldLinks->fetch()) {
            \Bitrix\HumanResources\Model\NodeMemberRoleTable::delete((int)$oldLink['ID']);
        }

        \Bitrix\HumanResources\Model\NodeMemberRoleTable::add(array(
            $memberCol => $memberId,
            'ROLE_ID' => $roleId,
        ));
    }

    // 5. Сбрасываем тегированный кеш и кэш статуса сотрудника в модуле humanresources
    $taggedCache = \Bitrix\Main\Application::getInstance()->getTaggedCache();
    $taggedCache->clearByTag('hr_node_' . $hrNodeId);
    $taggedCache->clearByTag('humanresources_structure');
    if (class_exists('\Bitrix\HumanResources\Service\UserService')) {
        HrContainer::getCacheManager()->clean(
            sprintf(\Bitrix\HumanResources\Service\UserService::USER_DEPARTMENT_EXISTS_KEY, $userId)
        );
    }
}

/**
 * Безопасно назначает руководителя в новом интерфейсе /hr/structure/ через сервис HumanResources
 * и сбрасывает кеш прав CRM.
 *
 * @param int $userId ID сотрудника-руководителя.
 * @param int $hrNodeId ID узла отдела в b_hr_structure_node.
 * @return void
 */
function setHrDepartmentHeadSafe(int $userId, int $hrNodeId): void
{
    if ($userId <= 0 || $hrNodeId <= 0) {
        return;
    }

    // 1. Используем штатный сервис участников структуры вместо прямого ORM-обновления
    if (method_exists(HrContainer::class, 'getNodeMemberService')) {
        $memberService = HrContainer::getNodeMemberService();

        // В разных версиях ядра метод называется setHead или assignHead
        if (method_exists($memberService, 'setHead')) {
            $memberService->setHead($hrNodeId, $userId);
        } elseif (method_exists($memberService, 'assignHead')) {
            $memberService->assignHead($hrNodeId, $userId);
        }
    }

    // 2. Сбрасываем кеш доступа и структуры, чтобы CRM подхватил нового руководителя
    if (class_exists('\CAccess')) {
        $access = new \CAccess();
        $access->UpdateCodes(array('USER_ID' => $userId));
    }
}


// 1. Проверяющий преподаватель
$staffList = array(
    array(
        'LOGIN' => 'bitrix24@otus.ru',
        'EMAIL' => 'bitrix24@otus.ru',
        'PASSWORD' => 'JneC-2026-',
        'NAME' => 'Проверяющий',
        'LAST_NAME' => 'Преподаватель',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Проверяющий преподаватель (Администратор)',
        'DEPT_IBLOCK_ID' => $rootData['iblockId'],
        'DEPT_HR_ID' => $rootData['hrId'],
        'GROUPS' => array(1, $employeeGroupId),
        'IS_HEAD' => false,
    ),
    // 2. Директор автосервиса (1)
    array(
        'LOGIN' => 'director_otus',
        'EMAIL' => 'director@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Сергей',
        'LAST_NAME' => 'Директоров',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Директор автосервиса',
        'DEPT_IBLOCK_ID' => $deptMap['Автосервис']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Автосервис']['hrId'],
        'GROUPS' => array(1, $employeeGroupId),
        'IS_HEAD' => true,
    ),
    // 3. Менеджеры (2)
    array(
        'LOGIN' => 'manager1_otus',
        'EMAIL' => 'manager1@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Алексей',
        'LAST_NAME' => 'Менеджеров',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Менеджер-приемщик',
        'DEPT_IBLOCK_ID' => $deptMap['Отдел продаж']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Отдел продаж']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => true,
    ),
    array(
        'LOGIN' => 'manager2_otus',
        'EMAIL' => 'manager2@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Елена',
        'LAST_NAME' => 'Клиентская',
        'PERSONAL_GENDER' => 'F',
        'WORK_POSITION' => 'Менеджер сервиса',
        'DEPT_IBLOCK_ID' => $deptMap['Отдел продаж']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Отдел продаж']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => false,
    ),
    // 4. Механики (5)
    array(
        'LOGIN' => 'mechanic1_otus',
        'EMAIL' => 'mechanic1@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Иван',
        'LAST_NAME' => 'Механиков',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Старший механик',
        'DEPT_IBLOCK_ID' => $deptMap['Ремзона']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Ремзона']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => true,
    ),
    array(
        'LOGIN' => 'mechanic2_otus',
        'EMAIL' => 'mechanic2@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Петр',
        'LAST_NAME' => 'Мотористов',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Механик-моторист',
        'DEPT_IBLOCK_ID' => $deptMap['Ремзона']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Ремзона']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => false,
    ),
    array(
        'LOGIN' => 'mechanic3_otus',
        'EMAIL' => 'mechanic3@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Андрей',
        'LAST_NAME' => 'Ходовиков',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Механик по ходовой части',
        'DEPT_IBLOCK_ID' => $deptMap['Ремзона']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Ремзона']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => false,
    ),
    array(
        'LOGIN' => 'mechanic4_otus',
        'EMAIL' => 'mechanic4@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Максим',
        'LAST_NAME' => 'Электриков',
            'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Автоэлектрик-диагност',
        'DEPT_IBLOCK_ID' => $deptMap['Ремзона']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Ремзона']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => false,
    ),
    array(
        'LOGIN' => 'mechanic5_otus',
        'EMAIL' => 'mechanic5@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Денис',
        'LAST_NAME' => 'Слесарев',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Автомеханик',
        'DEPT_IBLOCK_ID' => $deptMap['Ремзона']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Ремзона']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => false,
    ),
    // 5. Бухгалтер (1)
    array(
        'LOGIN' => 'accountant_otus',
        'EMAIL' => 'accountant@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Ольга',
        'LAST_NAME' => 'Бухгалтерова',
        'PERSONAL_GENDER' => 'F',
        'WORK_POSITION' => 'Бухгалтер',
        'DEPT_IBLOCK_ID' => $deptMap['Бухгалтерия']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Бухгалтерия']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => true,
    ),
    // 6. Начальник отдела закупок (1) и Закупщики (2)
    array(
        'LOGIN' => 'purchaser_head_otus',
        'EMAIL' => 'purchaser_head@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Виктор',
        'LAST_NAME' => 'Снабженцев',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Начальник отдела закупок',
        'DEPT_IBLOCK_ID' => $deptMap['Отдел закупок']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Отдел закупок']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => true,
    ),
    array(
        'LOGIN' => 'purchaser1_otus',
        'EMAIL' => 'purchaser1@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Дмитрий',
        'LAST_NAME' => 'Закупщиков',
        'PERSONAL_GENDER' => 'M',
        'WORK_POSITION' => 'Закупщик',
        'DEPT_IBLOCK_ID' => $deptMap['Отдел закупок']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Отдел закупок']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => false,
    ),
    array(
        'LOGIN' => 'purchaser2_otus',
        'EMAIL' => 'purchaser2@autoservice.local',
        'PASSWORD' => 'OtusPass2026!',
        'NAME' => 'Наталья',
        'LAST_NAME' => 'Поставкина',
        'PERSONAL_GENDER' => 'F',
        'WORK_POSITION' => 'Закупщик',
        'DEPT_IBLOCK_ID' => $deptMap['Отдел закупок']['iblockId'],
        'DEPT_HR_ID' => $deptMap['Отдел закупок']['hrId'],
        'GROUPS' => array($employeeGroupId),
        'IS_HEAD' => false,
    ),
);

$userManager = new \CUser();

foreach ($staffList as $person) {
    $existingUser = UserTable::getList(array(
        'select' => array('ID'),
        'filter' => array('=LOGIN' => $person['LOGIN']),
        'limit' => 1,
    ))->fetch();

    $userId = 0;
    if ($existingUser) {
        $userId = (int)$existingUser['ID'];

        // Получаем текущие группы пользователя через D7 ORM
        $currentGroups = array();
        $groupRes = \Bitrix\Main\UserGroupTable::getList(array(
            'select' => array('GROUP_ID'),
            'filter' => array('=USER_ID' => $userId),
        ));
        while ($gRow = $groupRes->fetch()) {
            $currentGroups[] = (int)$gRow['GROUP_ID'];
        }

        // Объединяем текущие группы с системными группами Интранета и принудительно исключаем Экстранет
        $targetPersonGroups = array_values(array_unique(array_merge($person['GROUPS'], $employeeGroupIds)));
        $mergedGroups = array_values(array_unique(array_merge($currentGroups, $targetPersonGroups)));
        if ($extranetGroupId > 0) {
            $mergedGroups = array_values(array_diff($mergedGroups, array($extranetGroupId)));
        }

        $userManager->Update($userId, array(
            'PERSONAL_GENDER' => $person['PERSONAL_GENDER'],
            'WORK_POSITION' => $person['WORK_POSITION'],
            'UF_DEPARTMENT' => array($person['DEPT_IBLOCK_ID']),
            'GROUP_ID' => $mergedGroups,
            'ACTIVE' => 'Y',
        ));
        echo "Пользователь {$person['LAST_NAME']} ({$person['LOGIN']}) обновлен (ID: {$userId}), переведён в Интранет, отдел проверен.\n";
    } else {
        $createGroups = array_values(array_unique(array_merge($person['GROUPS'], $employeeGroupIds)));
        if ($extranetGroupId > 0) {
            $createGroups = array_values(array_diff($createGroups, array($extranetGroupId)));
        }

        $userId = (int)$userManager->Add(array(
            'LOGIN' => $person['LOGIN'],
            'EMAIL' => $person['EMAIL'],
            'PASSWORD' => $person['PASSWORD'],
            'CONFIRM_PASSWORD' => $person['PASSWORD'],
            'NAME' => $person['NAME'],
            'LAST_NAME' => $person['LAST_NAME'],
            'PERSONAL_GENDER' => $person['PERSONAL_GENDER'],
            'WORK_POSITION' => $person['WORK_POSITION'],
            'ACTIVE' => 'Y',
            'GROUP_ID' => $createGroups,
            'UF_DEPARTMENT' => array($person['DEPT_IBLOCK_ID']),
        ), false);

        if ($userId > 0) {
            echo "✔ Создан: {$person['LAST_NAME']} {$person['NAME']} — {$person['WORK_POSITION']} (ID: {$userId}).\n";
        } else {
            echo "✖ Ошибка создания {$person['LOGIN']}: {$userManager->LAST_ERROR}\n";
            continue;
        }
    }

    // Проверяем оба варианта ключа, чтобы сработало и для 'HR_ROLE' => 'HEAD', и для 'IS_HEAD' => true
    $isHead = !empty($person['IS_HEAD']) || (isset($person['HR_ROLE']) && $person['HR_ROLE'] === 'HEAD');

    try {
        syncDepartmentMemberAndHead(
            $userId,
            (int)$person['DEPT_IBLOCK_ID'],
            (int)$person['DEPT_HR_ID'],
            !empty($person['IS_HEAD'])
        );
        if ($isHead) {
            // Безопасно обновляем руководителя в новом сервисе HR и сбрасываем кеш прав CRM
            setHrDepartmentHeadSafe($userId, (int)$person['DEPT_HR_ID']);
            echo "  ★ Назначен руководителем отдела (админка + CRM): {$person['LAST_NAME']} {$person['NAME']}.\n";
        }
    } catch (\Throwable $e) {
        echo "⚠ Предупреждение HR для {$person['LOGIN']}: " . $e->getMessage() . "\n";
    }

    $credentialsContent .= "Должность: {$person['WORK_POSITION']}\n";
    $credentialsContent .= "ФИО: {$person['LAST_NAME']} {$person['NAME']}\n";
    $credentialsContent .= "Логин: {$person['LOGIN']}\n";
    $credentialsContent .= "Пароль: {$person['PASSWORD']}\n";
    $credentialsContent .= "-------------------------------------------------\n";
}

file_put_contents($credentialsFile, $credentialsContent);
echo "\n✔ Все 13 учетных записей готовы, файл доступов сохранен: /local/tools/credentials.txt\n";


// =========================================================================
// ПРОВЕРКА ПОЛЬЗОВАТЕЛЯ ID = 1 (sun_nik_off@mail.ru) — АДМИН И ГЛАВА КОРНЯ
// =========================================================================
echo "\n--- Настройка главного администратора и руководителя корня (ID: 1) ---\n";

$mainAdminId = 1;
$mainAdminEmail = 'sun_nik_off@mail.ru';

$mainAdminRow = UserTable::getList(array(
    'select' => array('ID', 'LOGIN', 'EMAIL', 'NAME', 'LAST_NAME'),
    'filter' => array('=ID' => $mainAdminId),
    'limit' => 1,
))->fetch();

if ($mainAdminRow) {
    // 1. Собираем текущие группы через D7 и добавляем группу 1 (Администраторы) и сотрудников
    $currentAdminGroups = array();
    $adminGroupRes = \Bitrix\Main\UserGroupTable::getList(array(
        'select' => array('GROUP_ID'),
        'filter' => array('=USER_ID' => $mainAdminId),
    ));
    while ($gRow = $adminGroupRes->fetch()) {
        $currentAdminGroups[] = (int)$gRow['GROUP_ID'];
    }

    $targetAdminGroups = array_values(array_unique(array_merge(
        $currentAdminGroups,
        array(1),
        $employeeGroupIds
    )));
    if ($extranetGroupId > 0) {
        $targetAdminGroups = array_values(array_diff($targetAdminGroups, array($extranetGroupId)));
    }

    // 2. Обновляем email, активность, права админа и привязку к корневому отделу
    $updateFields = array(
        'EMAIL' => $mainAdminEmail,
        'ACTIVE' => 'Y',
        'GROUP_ID' => $targetAdminGroups,
        'UF_DEPARTMENT' => array($rootData['iblockId']),
    );

    if ($userManager->Update($mainAdminId, $updateFields)) {
        echo "✔ Пользователь ID=1 ({$mainAdminEmail}) подтвержден как Администратор и привязан к 'Otus разработчик'.\n";
    } else {
        echo "✖ Ошибка обновления пользователя ID=1: {$userManager->LAST_ERROR}\n";
    }

    // 3. Ставим во главу корневого отдела в старой админке (UF_HEAD) и в новом HR-модуле (HEAD)
    try {
        syncDepartmentMemberAndHead(
            $mainAdminId,
            (int)$rootData['iblockId'],
            (int)$rootData['hrId'],
            true
        );
        setHrDepartmentHeadSafe($mainAdminId, (int)$rootData['hrId']);
        echo "✔ Пользователь ID=1 ({$mainAdminEmail}) назначен руководителем 'Otus разработчик' в админке и CRM.\n";
    } catch (\Throwable $e) {
        echo "⚠ Предупреждение HR для пользователя ID=1: " . $e->getMessage() . "\n";
    }
} else {
    echo "✖ Пользователь с ID = 1 не найден в базе данных.\n";
}

// Принудительный пересчет дерева инфоблока, чтобы CRM сразу увидел всех руководителей и подчиненных
\CIBlockSection::ReSort($structureIblockId);
\CIBlock::clearIblockTagCache($structureIblockId);
