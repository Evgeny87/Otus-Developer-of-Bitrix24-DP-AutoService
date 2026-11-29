<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UserTable;

Loc::loadMessages(__FILE__);

class CBPOtusResolvePurchaserActivity extends CBPActivity
{
    public function __construct($name)
    {
        parent::__construct($name);
        $this->arProperties = array(
            'Title' => '',
            'ResultVariable' => 'ApproverUser',
            'SelectedUserId' => 'user_1',
        );
    }

    public function Execute()
    {
        $resolved = $this->resolveApprover();
        $userValue = 'user_' . $resolved['userId'];

        $this->SelectedUserId = $userValue;

        $varName = trim((string)$this->ResultVariable);
        if ($varName !== '') {
            $rootActivity = $this->GetRootActivity();
            $rootActivity->SetVariable($varName, $userValue);
        }

        $this->WriteToTrackingService(
            (string)Loc::getMessage('OTUS_ACT_RESOLVE_LOG_FOUND', array(
                '#USER#' => $userValue,
                '#MODE#' => $resolved['mode'],
            ))
        );

        return CBPActivityExecutionStatus::Closed;
    }

    private function resolveApprover(): array
    {
        $purchasers = array();
        $departmentIds = array();

        $res = UserTable::getList(array(
            'select' => array('ID', 'WORK_POSITION', 'UF_DEPARTMENT'),
            'filter' => array(
                '=ACTIVE' => 'Y',
                '%=WORK_POSITION' => '%закуп%',
            ),
            'order' => array('ID' => 'ASC'),
        ));

        while ($row = $res->fetch()) {
            $uid = (int)$row['ID'];
            $pos = mb_strtolower((string)$row['WORK_POSITION']);
            $depts = is_array($row['UF_DEPARTMENT']) ? $row['UF_DEPARTMENT'] : array();
            foreach ($depts as $dId) {
                if ((int)$dId > 0) {
                    $departmentIds[] = (int)$dId;
                }
            }

            // Отделяем рядовых закупщиков от начальника отдела
            if (mb_strpos($pos, 'начальник') !== false || mb_strpos($pos, 'руководитель') !== false) {
                continue;
            }
            $purchasers[] = $uid;
        }

        // 1. Ищем первого доступного (не отсутствующего) рядового закупщика
        foreach ($purchasers as $purchaserId) {
            if (!$this->isUserAbsentNow($purchaserId)) {
                return array('userId' => $purchaserId, 'mode' => 'доступный сотрудник отдела закупок');
            }
        }

        // 2. Если все закупщики отсутствуют/недоступны — ищем начальника отдела закупок
        $departmentIds = array_values(array_unique($departmentIds));
        if (!empty($departmentIds) && Loader::includeModule('intranet') && class_exists('\CIntranetUtils')) {
            $managers = \CIntranetUtils::GetDepartmentManager($departmentIds, 0, true);
            if (is_array($managers)) {
                foreach ($managers as $mgr) {
                    $mgrId = (int)($mgr['ID'] ?? 0);
                    if ($mgrId > 0) {
                        return array('userId' => $mgrId, 'mode' => 'начальник отдела закупок (закупщики недоступны)');
                    }
                }
            }
        }

        // Резервный поиск начальника по должности, если оргструктура не заполнена
        $headRow = UserTable::getList(array(
            'select' => array('ID'),
            'filter' => array(
                '=ACTIVE' => 'Y',
                '%=WORK_POSITION' => '%закуп%',
            ),
            'order' => array('ID' => 'ASC'),
            'limit' => 1,
        ))->fetch();

        if ($headRow) {
            return array('userId' => (int)$headRow['ID'], 'mode' => 'руководитель/резервный закупщик');
        }

        // 3. Защита от дурака: если никого нет — назначаем администратора ID = 1
        return array('userId' => 1, 'mode' => 'резервный администратор (кадры закупок не найдены)');
    }

    private function isUserAbsentNow(int $userId): bool
    {
        if (!Loader::includeModule('iblock')) {
            return false;
        }

        $absenceIblock = IblockTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=CODE' => 'absence'),
            'limit' => 1,
        ))->fetch();

        if (!$absenceIblock) {
            return false;
        }

        $now = new DateTime();
        $res = \CIBlockElement::GetList(
            array('ID' => 'DESC'),
            array(
                'IBLOCK_ID' => (int)$absenceIblock['ID'],
                'ACTIVE' => 'Y',
                '=PROPERTY_USER' => $userId,
                '<=DATE_ACTIVE_FROM' => $now->toString(),
                '>=DATE_ACTIVE_TO' => $now->toString(),
            ),
            false,
            array('nTopCount' => 1),
            array('ID')
        );

        return (bool)$res->Fetch();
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
