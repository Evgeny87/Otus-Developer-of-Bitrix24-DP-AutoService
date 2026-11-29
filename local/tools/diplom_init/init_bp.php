<?php

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('BX_NO_ACCELERATOR_RESET', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Crm\Service\Container;
use Bitrix\Crm\StatusTable;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\UserFieldTable;

global $USER;
if (!is_object($USER) || !$USER->IsAdmin()) {
    die('Ошибка доступа: запуск разрешен только администраторам портала.');
}

// 1. Защита от дурака: проверяем обязательные системные модули
$requiredSystemModules = array('crm', 'bizproc', 'iblock', 'catalog');
foreach ($requiredSystemModules as $sysMod) {
    if (!Loader::includeModule($sysMod)) {
        die('Ошибка окружения: не удалось подключить обязательный модуль ядра «' . htmlspecialcharsbx($sysMod) . '».');
    }
}

// 2. Защита от дурака: проверяем, установлен ли наш модуль otus.autoservice и скопированы ли кастомные активити
$ourModuleId = 'otus.autoservice';
$docRoot = Application::getDocumentRoot();
$activity1Path = $docRoot . '/local/activities/otusresolvepurchaseractivity/otusresolvepurchaseractivity.php';
$activity2Path = $docRoot . '/local/activities/otusapprovepurchaseactivity/otusapprovepurchaseactivity.php';

$precheckErrors = array();

if (!ModuleManager::isModuleInstalled($ourModuleId) || !Loader::includeModule($ourModuleId)) {
    $precheckErrors[] = 'Модуль <strong>otus.autoservice</strong> еще не установлен. Сначала установите его в админке (/bitrix/admin/partner_modules.php?lang=ru).';
}

if (!file_exists($activity1Path) || !file_exists($activity2Path)) {
    $precheckErrors[] = 'Кастомные активити модуля (OtusResolvePurchaserActivity / OtusApprovePurchaseActivity) не найдены в папке <code>/local/activities/</code>. Переустановите модуль otus.autoservice, чтобы скопировать файлы активити.';
}

// 3. Защита от дурака: проверяем, развернут ли смарт-процесс "Заявки на закупку" (PurchaseRequest)
$spRow = TypeTable::getList(array(
    'select' => array('ID', 'ENTITY_TYPE_ID', 'TITLE'),
    'filter' => array('=NAME' => 'PurchaseRequest'),
    'limit' => 1,
))->fetch();

$entityTypeId = 0;
$categoryId = 0;
$newStageId = '';
$approvalStageId = '';
$successStageId = '';
$failStageId = '';
$rejectReasonField = '';

if (!$spRow) {
    $precheckErrors[] = 'Смарт-процесс «Заявки на закупку» (<code>PurchaseRequest</code>) не найден в CRM. Сначала запустите скрипт <code>/local/tools/diplom_init/init_crm.php</code>.';
} else {
    $entityTypeId = (int)$spRow['ENTITY_TYPE_ID'];
    $factory = Container::getInstance()->getFactory($entityTypeId);

    if (!$factory) {
        $precheckErrors[] = 'Не удалось получить D7-фабрику для смарт-процесса PurchaseRequest (ENTITY_TYPE_ID = ' . $entityTypeId . ').';
    } else {
        $defaultCategory = $factory->getDefaultCategory();
        $categoryId = $defaultCategory ? (int)$defaultCategory->getId() : 0;
        $stageEntityId = 'DYNAMIC_' . $entityTypeId . '_STAGE_' . $categoryId;

        $stagesRes = StatusTable::getList(array(
            'select' => array('STATUS_ID', 'NAME', 'SEMANTICS', 'SORT'),
            'filter' => array('=ENTITY_ID' => $stageEntityId),
            'order' => array('SORT' => 'ASC'),
        ));

        while ($st = $stagesRes->fetch()) {
            $semantics = (string)$st['SEMANTICS'];
            if ($semantics === '' && $newStageId === '') {
                $newStageId = (string)$st['STATUS_ID'];
            } elseif ($semantics === '' && $approvalStageId === '') {
                $approvalStageId = (string)$st['STATUS_ID'];
            } elseif ($semantics === 'S' && $successStageId === '') {
                $successStageId = (string)$st['STATUS_ID'];
            } elseif ($semantics === 'F' && $failStageId === '') {
                $failStageId = (string)$st['STATUS_ID'];
            }
        }

        if ($approvalStageId === '') {
            $approvalStageId = $newStageId;
        }

        if ($newStageId === '' || $successStageId === '' || $failStageId === '') {
            $precheckErrors[] = 'В воронке смарт-процесса PurchaseRequest не найдены обязательные стадии (Новая, Успешная «Выполнено», Провальная «Отклонено»). Проверьте настройки стадий или перезапустите <code>init_crm.php</code>.';
        }

        // Ищем пользовательское поле причины отказа (UF_CRM_<ID>_REJECT_REASON)
        $ufEntityId = 'CRM_' . (int)$spRow['ID'];
        $ufRow = UserFieldTable::getList(array(
            'select' => array('FIELD_NAME'),
            'filter' => array(
                '=ENTITY_ID' => $ufEntityId,
                '%=FIELD_NAME' => '%REJECT_REASON%',
            ),
            'limit' => 1,
        ))->fetch();

        if ($ufRow) {
            $rejectReasonField = (string)$ufRow['FIELD_NAME'];
        } else {
            $precheckErrors[] = 'В смарт-процессе PurchaseRequest не найдено поле причины отказа (<code>REJECT_REASON</code>). Перезапустите <code>init_crm.php</code>.';
        }
    }
}

// Если предварительные проверки не пройдены — останавливаемся безопасно и показываем понятную инструкцию
if (!empty($precheckErrors)):
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Инициализация БП закупок — проверка окружения</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f8; color: #222; padding: 30px; }
        .card { background: #fff; border-radius: 8px; padding: 24px; max-width: 820px; margin: 0 auto; box-shadow: 0 2px 6px rgba(0,0,0,0.08); border-left: 5px solid #d32f2f; }
        h1 { margin-top: 0; font-size: 20px; color: #b71c1c; }
        li { margin-bottom: 10px; line-height: 1.5; }
    </style>
</head>
<body>
<div class="card">
    <h1>Развертывание бизнес-процесса остановлено (проверка предварительных условий)</h1>
    <p>Перед созданием шаблона бизнес-процесса необходимо устранить следующие пункты:</p>
    <ul>
        <?php foreach ($precheckErrors as $err): ?>
            <li><?= $err ?></li>
        <?php endforeach; ?>
    </ul>
</div>
</body>
</html>
<?php
    exit;
endif;

function buildApprovedSequence(string $successStageId, int $entityTypeId): array
{
    $dealLink = '[url=/crm/type/' . $entityTypeId . '/details/{=Document:ID}/]{=Document:TITLE}[/url]';

    return array(
        'Type' => 'SequenceActivity',
        'Name' => 'A_SeqApproved',
        'Activated' => 'Y',
        'Properties' => array('Title' => 'Ветка: Заявка утверждена'),
        'Children' => array(
            array(
                'Type' => 'OtusApprovePurchaseActivity',
                'Name' => 'A_ApplyStock',
                'Activated' => 'Y',
                'Properties' => array('Title' => 'Увеличить остатки запчастей по заявке'),
                'Children' => array(),
            ),
            array(
                'Type' => 'SetFieldActivity',
                'Name' => 'A_SetStageSuccess',
                'Activated' => 'Y',
                'Properties' => array(
                    'Title' => 'Перевести заявку в статус «Выполнено»',
                    'FieldValue' => array('STAGE_ID' => $successStageId),
                ),
                'Children' => array(),
            ),
            array(
                'Type' => 'SocNetMessageActivity',
                'Name' => 'A_NotifySuccess',
                'Activated' => 'Y',
                'Properties' => array(
                    'Title' => 'Уведомить инициатора об успешной закупке',
                    'MessageUserFrom' => array('{=Variable:ApproverUser}'),
                    'MessageUserTo' => array('{=Document:CREATED_BY}'),
                    'MessageText' => 'Ваша заявка на закупку №{=Document:ID} (' . $dealLink . ') одобрена. Остатки запчастей увеличены, статус: «Выполнено».',
                    'MessageFormat' => 'robot',
                ),
                'Children' => array(),
            ),
        ),
    );
}
function buildRejectedSequence(string $failStageId, string $rejectReasonField, int $entityTypeId): array
{
    $dealLink = '[url=/crm/type/' . $entityTypeId . '/details/{=Document:ID}/]{=Document:TITLE}[/url]';

    return array(
        'Type' => 'SequenceActivity',
        'Name' => 'A_SeqRejected',
        'Activated' => 'Y',
        'Properties' => array('Title' => 'Ветка: Заявка отклонена'),
        'Children' => array(
            array(
                'Type' => 'SetFieldActivity',
                'Name' => 'A_SetStageFail',
                'Activated' => 'Y',
                'Properties' => array(
                    'Title' => 'Записать причину отказа и перевести в «Отклонено»',
                    'FieldValue' => array(
                        $rejectReasonField => '{=A_Approve:Comments > users, friends}',
                        'STAGE_ID' => $failStageId,
                    ),
                ),
                'Children' => array(),
            ),
            array(
                'Type' => 'SocNetMessageActivity',
                'Name' => 'A_NotifyFail',
                'Activated' => 'Y',
                'Properties' => array(
                    'Title' => 'Уведомить инициатора об отказе',
                    'MessageUserFrom' => array('{=Variable:ApproverUser}'),
                    'MessageUserTo' => array('{=Document:CREATED_BY}'),
                    'MessageText' => "Ваша заявка на закупку №{=Document:ID} (" . $dealLink . ") отклонена отделом закупок.\nПричина: {=A_Approve:Comments > users, friends}",
                    'MessageFormat' => 'robot',
                ),
                'Children' => array(),
            ),
        ),
    );
}

$documentType = array(
    'crm',
    'Bitrix\\Crm\\Integration\\BizProc\\Document\\Dynamic',
    'DYNAMIC_' . $entityTypeId,
);

$templateName = 'Согласование заявки на закупку запчастей (OTUS)';
$variables = array(
    'ApproverUser' => array(
        'Name' => 'Согласующий (закупщик или начальник отдела)',
        'Type' => 'user',
        'Required' => 0,
        'Multiple' => 0,
        'Default' => 'user_1',
    ),
);

$taskDealLink = '[url=/crm/type/' . $entityTypeId . '/details/{=Document:ID}/]{=Document:TITLE}[/url]';

$approveActivity = array(
    'Type' => 'ApproveActivity',
    'Name' => 'A_Approve',
    'Activated' => 'Y',
    'Properties' => array(
        'Title' => 'Утверждение заявки на закупку запчастей',
        'Users' => array('{=Variable:ApproverUser}'),
        'ApproveType' => 'any',
        'Name' => 'Утвердите заявку на закупку: {=Document:TITLE}',
        'Description' => 'Заявка №{=Document:ID} (' . $taskDealLink . ') от {=Document:CREATED_BY_PRINTABLE}. Проверьте вкладку «Товары» и примите решение.',
        'ApproveMinPercent' => 50,
        'ApproveWaitForAll' => 'N',
        'TaskButton1Message' => 'Утвердить закупку',
        'TaskButton2Message' => 'Отклонить',
        'CommentLabelMessage' => 'Причина отказа (обязательно при отклонении)',
        'ShowComment' => 'Y',
        'CommentRequired' => 'YR',
        'AccessControl' => 'N',
    ),
    'Children' => array(
        buildApprovedSequence($successStageId, $entityTypeId),
        buildRejectedSequence($failStageId, $rejectReasonField, $entityTypeId),
    ),
);

$templateTree = array(
    array(
        'Type' => 'SequentialWorkflowActivity',
        'Name' => 'Template',
        'Activated' => 'Y',
        'Properties' => array('Title' => 'Последовательный бизнес-процесс'),
        'Children' => array(
            array(
                'Type' => 'IfElseActivity',
                'Name' => 'A_CheckManual',
                'Activated' => 'Y',
                'Properties' => array('Title' => 'Проверка: ручная заявка (не автозакупка)?'),
                'Children' => array(
                    array(
                        'Type' => 'IfElseBranchActivity',
                        'Name' => 'A_BranchManual',
                        'Activated' => 'Y',
                        'Properties' => array(
                            'Title' => 'Ручная заявка (требует согласования)',
                            'fieldcondition' => array(array('STAGE_ID', '!=', $successStageId)),
                        ),
                        'Children' => array(
                            array(
                                'Type' => 'OtusResolvePurchaserActivity',
                                'Name' => 'A_ResolvePurchaser',
                                'Activated' => 'Y',
                                'Properties' => array(
                                    'Title' => 'Выбор доступного закупщика или начальника отдела',
                                    'ResultVariable' => 'ApproverUser',
                                ),
                                'Children' => array(),
                            ),
                            array(
                                'Type' => 'SetFieldActivity',
                                'Name' => 'A_SetStageApproval',
                                'Activated' => 'Y',
                                'Properties' => array(
                                    'Title' => 'Перевести заявку в статус «На согласовании» и назначить согласующего',
                                    'FieldValue' => array(
                                        'STAGE_ID' => $approvalStageId,
                                        'ASSIGNED_BY_ID' => '{=Variable:ApproverUser}',
                                    ),
                                ),
                                'Children' => array(),
                            ),
                            $approveActivity,
                        ),
                    ),
                    array(
                        'Type' => 'IfElseBranchActivity',
                        'Name' => 'A_BranchAutoSkip',
                        'Activated' => 'Y',
                        'Properties' => array('Title' => 'Автозакупка (пропустить)', 'truecondition' => '1'),
                        'Children' => array(),
                    ),
                ),
            ),
        ),
    ),
);

$existing = \CBPWorkflowTemplateLoader::GetList(
    array('ID' => 'DESC'),
    array('DOCUMENT_TYPE' => $documentType, 'NAME' => $templateName),
    false,
    false,
    array('ID')
)->Fetch();

$fields = array(
    'DOCUMENT_TYPE' => $documentType,
    'AUTO_EXECUTE' => \CBPDocumentEventType::Create,
    'NAME' => $templateName,
    'DESCRIPTION' => 'Маршрут согласования ручной заявки на закупку запчастей.',
    'TEMPLATE' => $templateTree,
    'PARAMETERS' => array(),
    'VARIABLES' => $variables,
    'CONSTANTS' => array(),
    'ACTIVE' => 'Y',
    'USER_ID' => (int)$USER->GetID(),
    'MODIFIER_USER' => new \CBPWorkflowTemplateUser((int)$USER->GetID()),
);

if ($existing) {
    $templateId = (int)$existing['ID'];
    \CBPWorkflowTemplateLoader::Update($templateId, $fields);
    $statusLabel = 'ОБНОВЛЕН (UPDATED)';
} else {
    $templateId = (int)\CBPWorkflowTemplateLoader::Add($fields);
    $statusLabel = 'СОЗДАН (CREATED)';
}

$resolvedEntityTypeId = $entityTypeId > 0
    ? (string)$entityTypeId
    : (preg_match('/^DT(\d+)_/', $successStageId, $m) ? $m[1] : '');
$spDynamicCode = isset($documentType[2]) && is_string($documentType[2])
    ? $documentType[2]
    : ('DYNAMIC_' . $resolvedEntityTypeId);
$spBpListUrl = '/crm/configs/bp/CRM_' . $spDynamicCode . '/';
$designerUrl = $spBpListUrl . 'edit/' . $templateId . '/';
?>
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><title>Инициализация БП закупок</title></head>
<body style="font-family: Arial, sans-serif; padding: 30px; background: #f4f6f8;">
<div style="background: #fff; padding: 24px; border-radius: 8px; max-width: 760px; margin: 0 auto; border-left: 5px solid #4caf50;">
    <h2 style="margin-top: 0; color: #1b5e20;">Шаблон БП закупок <?= htmlspecialcharsbx($statusLabel) ?> (ID = <?= $templateId ?>)</h2>
    <p>Смарт-процесс: <strong>PurchaseRequest</strong> (ENTITY_TYPE_ID = <strong><?= htmlspecialcharsbx($resolvedEntityTypeId) ?></strong>)</p>
    <p>Стадия «Выполнено»: <code><?= htmlspecialcharsbx($successStageId) ?></code> | Стадия «Отклонено»: <code><?= htmlspecialcharsbx($failStageId) ?></code> | Поле причины: <code><?= htmlspecialcharsbx($rejectReasonField) ?></code></p>
    <p>
        <a href="<?= htmlspecialcharsbx($designerUrl) ?>" target="_blank" style="display: inline-block; padding: 9px 16px; background: #2fc6f6; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold;">Открыть шаблон в дизайнере БП</a>
        &nbsp;
        <a href="<?= htmlspecialcharsbx($spBpListUrl) ?>" target="_blank">Все БП СП «Заявки на закупку»</a>
    </p>
</div>
</body>
</html>
