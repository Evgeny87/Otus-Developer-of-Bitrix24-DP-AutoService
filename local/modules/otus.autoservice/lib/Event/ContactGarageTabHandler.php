<?php

namespace Otus\Autoservice\Event;

use Bitrix\Main\Application;
use Bitrix\Main\Event;
use Bitrix\Main\EventResult;
use Bitrix\Main\Localization\Loc;
use Otus\Autoservice\Controller\GarageController;

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

class ContactGarageTabHandler
{
    public const TAB_ID = 'tab_otus_garage';

    public static function onEntityDetailsTabsInitialized(Event $event): EventResult
    {
        $params = $event->getParameters();
        $entityId = (int)($params['entityID'] ?? 0);
        $entityTypeId = (int)($params['entityTypeID'] ?? 0);
        $tabs = is_array($params['tabs'] ?? null) ? $params['tabs'] : array();

        if ($entityTypeId !== \CCrmOwnerType::Contact || $entityId <= 0) {
            return new EventResult(EventResult::UNDEFINED);
        }

        if (!GarageController::userCanAccessGarage()) {
            return new EventResult(EventResult::UNDEFINED);
        }

        $tabName = (string)Loc::getMessage('OTUS_AS_TAB_GARAGE_NAME');
        if ($tabName === '') {
            $tabName = 'Гараж';
        }

        $tabs[] = array(
            'id' => self::TAB_ID,
            'name' => $tabName,
            'loader' => array(
                'serviceUrl' => '/local/components/otus/autoservice.garage/lazyload.ajax.php?contact_id=' . $entityId . '&site=' . SITE_ID . '&' . bitrix_sessid_get(),
                'componentData' => array(
                    'CONTACT_ID' => $entityId,
                ),
            ),
        );

        return new EventResult(EventResult::SUCCESS, array('tabs' => $tabs));
    }
}
