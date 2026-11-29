<?php

use Bitrix\Iblock\IblockTable;
use Bitrix\Iblock\PropertyTable;
use Bitrix\Iblock\TypeTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Data\Cache;
use Bitrix\Main\EventManager;
use Bitrix\Main\HttpApplication;
use Bitrix\Main\IO\Directory;
use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\UserFieldTable;
use Otus\Autoservice\Event\ContactGarageTabHandler;
use Otus\Autoservice\Event\DealDuplicateGuard;
use Otus\Autoservice\Model\CarTable;
use Otus\Autoservice\Rest\GarageRestService;
use Otus\Autoservice\UserField\CarUserFieldType;

Loc::loadMessages(Application::getDocumentRoot() . '/local/modules/otus.autoservice/install/index.php');

/**
 * Установщик локального модуля автоматизации автосервиса.
 */
class otus_autoservice extends CModule
{
    public $MODULE_ID = 'otus.autoservice';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME;
    public $PARTNER_URI;

    /**
     * Загружает версию и языковые метаданные модуля.
     */
    public function __construct()
    {
        $arModuleVersion = array();
        include __DIR__ . '/version.php';

        $this->MODULE_VERSION = $arModuleVersion['VERSION'] ?? '1.0.0';
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'] ?? '2026-11-17 14:00:00';
        $this->MODULE_NAME = Loc::getMessage('OTUS_AUTOSERVICE_MODULE_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('OTUS_AUTOSERVICE_MODULE_DESC');
        $this->PARTNER_NAME = Loc::getMessage('OTUS_AUTOSERVICE_PARTNER_NAME');
        $this->PARTNER_URI = Loc::getMessage('OTUS_AUTOSERVICE_PARTNER_URI');
    }

    /**
     * Выполняет многошаговую установку модуля.
     *
     * @return bool
     */
    public function DoInstall(): bool
    {
        global $APPLICATION;

        if (!CheckVersion(ModuleManager::getVersion('main'), '22.00.00')) {
            $APPLICATION->ThrowException(Loc::getMessage('OTUS_AUTOSERVICE_INSTALL_ERROR_VERSION'));
            return false;
        }

        $request = HttpApplication::getInstance()->getContext()->getRequest();
        $step = (int)$request->get('step');

        if ($step < 2) {
            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('OTUS_AUTOSERVICE_INSTALL_TITLE'),
                __DIR__ . '/step1.php'
            );
        } elseif ($step === 2) {
            ModuleManager::registerModule($this->MODULE_ID);
            $includeFile = dirname(__DIR__) . '/include.php';
            if (file_exists($includeFile)) {
                require_once $includeFile;
            }
            Loader::includeModule($this->MODULE_ID);
            $this->InstallOptions();
            $this->InstallEvents();
            $this->InstallDB();
            $this->InstallFiles();
            $this->InstallAgents();

            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('OTUS_AUTOSERVICE_INSTALL_TITLE'),
                __DIR__ . '/step2.php'
            );
        }

        return true;
    }

    /**
     * Выполняет многошаговое удаление модуля с сохранением данных по выбору администратора.
     *
     * @return bool
     */
    public function DoUninstall(): bool
    {
        global $APPLICATION;

        $request = HttpApplication::getInstance()->getContext()->getRequest();
        $step = (int)$request->get('step');

        if ($step < 2) {
            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('OTUS_AUTOSERVICE_UNINSTALL_TITLE'),
                __DIR__ . '/unstep1.php'
            );
        } elseif ($step === 2) {
            $saveData = $request->get('savedata') === 'Y';

            $this->UnInstallFiles();
            $this->UnInstallAgents();
            $this->UnInstallEvents();
            $this->UnInstallDB(array('savedata' => $saveData));

            if (!$saveData) {
                $this->UnInstallOptions();
            }

            ModuleManager::unRegisterModule($this->MODULE_ID);

            $APPLICATION->IncludeAdminFile(
                Loc::getMessage('OTUS_AUTOSERVICE_UNINSTALL_TITLE'),
                __DIR__ . '/unstep2.php'
            );
        }

        return true;
    }

    /**
     * Устанавливает базовые настройки модуля (единая точка инициализации дефолтов).
     *
     * @return void
     */
    public function InstallOptions(): void
    {
        if (Option::get($this->MODULE_ID, 'sync_batch_limit', '') === '') {
            Option::set($this->MODULE_ID, 'sync_batch_limit', '10');
        }

        if (Option::get($this->MODULE_ID, 'sync_packet_delay', '') === '') {
            Option::set($this->MODULE_ID, 'sync_packet_delay', '6');
        }

        if (Option::get($this->MODULE_ID, 'sync_scope_mode', '') === '') {
            $autoPartsId = $this->resolveAutoPartsSectionId();
            if ($autoPartsId > 0) {
                Option::set($this->MODULE_ID, 'sync_scope_mode', 'section');
                Option::set($this->MODULE_ID, 'sync_section_id', (string)$autoPartsId);
            } else {
                Option::set($this->MODULE_ID, 'sync_scope_mode', 'all');
                Option::set($this->MODULE_ID, 'sync_section_id', '0');
            }
        }

        if (Option::get($this->MODULE_ID, 'agent_tomorrow_time', '') === '') {
            Option::set($this->MODULE_ID, 'agent_tomorrow_time', '07:00');
        }
        if (Option::get($this->MODULE_ID, 'require_car_in_service_deal', '') === '') {
            Option::set($this->MODULE_ID, 'require_car_in_service_deal', 'Y');
        }
        if (Option::get($this->MODULE_ID, 'require_car_in_service_deal', '') === '') {
            Option::set($this->MODULE_ID, 'require_car_in_service_deal', 'Y');
        }
        if (Option::get($this->MODULE_ID, 'rest_webhook_owner_mode', '') === '') {
            Option::set($this->MODULE_ID, 'rest_webhook_owner_mode', '2');
        }

        if (Option::get($this->MODULE_ID, 'last_synced_product_id', '') === '') {
            Option::set($this->MODULE_ID, 'last_synced_product_id', '0');
        }

        if (Option::get($this->MODULE_ID, 'stock_service_url', '') === '') {
            $query = http_build_query(array(
                'num' => 1,
                'min' => 0,
                'max' => 10,
                'col' => 1,
                'base' => 10,
                'format' => 'plain',
                'rnd' => 'new',
            ));
            Option::set(
                $this->MODULE_ID,
                'stock_service_url',
                'https://www.random.org/integers/?' . $query
            );
        }
    }

    /**
     * Ищет ID раздела «Автозапчасти» (otus_auto_parts) в основном каталоге CRM.
     *
     * @return int
     */
    private function resolveAutoPartsSectionId(): int
    {
        if (!\Bitrix\Main\Loader::includeModule('iblock') || !\Bitrix\Main\Loader::includeModule('catalog')) {
            return 0;
        }

        $catalogIblockId = 0;
        if (class_exists('\CCrmCatalog')) {
            $catalogIblockId = (int)\CCrmCatalog::EnsureDefaultExists();
        }
        if ($catalogIblockId <= 0) {
            $catRow = \Bitrix\Catalog\CatalogIblockTable::getList(array(
                'select' => array('IBLOCK_ID'),
                'filter' => array('=PRODUCT_IBLOCK_ID' => 0),
                'order' => array('IBLOCK_ID' => 'ASC'),
                'limit' => 1,
            ))->fetch();
            $catalogIblockId = $catRow ? (int)$catRow['IBLOCK_ID'] : 0;
        }

        if ($catalogIblockId <= 0) {
            return 0;
        }

        $sectionRow = \Bitrix\Iblock\SectionTable::getList(array(
            'select' => array('ID'),
            'filter' => array(
                '=IBLOCK_ID' => $catalogIblockId,
                '=CODE' => 'otus_auto_parts',
            ),
            'limit' => 1,
        ))->fetch();

        return $sectionRow ? (int)$sectionRow['ID'] : 0;
    }

    /**
     * Удаляет все настройки модуля из базы данных.
     *
     * @return void
     */
    public function UnInstallOptions(): void
    {
        Option::delete($this->MODULE_ID);
    }

    /**
     * Создает физическую таблицу автомобилей в БД и пустые инфоблоки-справочники марок, моделей и цветов.
     *
     * @return bool
     */
    public function InstallDB(): bool
    {
        Loader::includeModule($this->MODULE_ID);

        $connection = Application::getConnection();
        $tableName = CarTable::getTableName();

        if (!$connection->isTableExists($tableName)) {
            CarTable::getEntity()->createDbTable();
        }

        $this->installGarageReferenceIblocks();
        $this->installDealCarUserField();

        return true;
    }

    /**
     * Удаляет таблицу автомобилей и справочники при снятой галочке сохранения данных.
     *
     * @param array<string, mixed> $arParams Параметры удаления.
     * @return bool
     */
    public function UnInstallDB(array $arParams = array()): bool
    {
        if (!empty($arParams['savedata'])) {
            return true;
        }

        $includeFile = dirname(__DIR__) . '/include.php';
        if (file_exists($includeFile)) {
            require_once $includeFile;
        }
        Loader::includeModule($this->MODULE_ID);

        $this->uninstallDealCarUserField();

        $connection = Application::getConnection();
        $tableName = CarTable::getTableName();

        if ($connection->isTableExists($tableName)) {
            $connection->dropTable($tableName);
        }

        $this->uninstallGarageReferenceIblocks();

        return true;
    }

    /**
     * Создает пользовательское поле UF_CRM_OTUS_CAR_ID в сделках CRM для привязки автомобиля.
     *
     * @return void
     */
    private function installDealCarUserField(): void
    {
        $fieldName = DealDuplicateGuard::CAR_FIELD_CODE;
        $entityId = 'CRM_DEAL';

        $exists = UserFieldTable::getList(array(
            'select' => array('ID'),
            'filter' => array(
                '=ENTITY_ID' => $entityId,
                '=FIELD_NAME' => $fieldName,
            ),
            'limit' => 1,
        ))->fetch();

        if ($exists) {
            return;
        }

        AddEventHandler(
            'main',
            'OnUserTypeBuildList',
            array(CarUserFieldType::class, 'getUserTypeDescription')
        );

        global $USER_FIELD_MANAGER;
        if (is_object($USER_FIELD_MANAGER) && method_exists($USER_FIELD_MANAGER, 'CleanCache')) {
            $USER_FIELD_MANAGER->CleanCache();
        }

        $label = (string)Loc::getMessage('OTUS_AS_UF_DEAL_CAR_LABEL') ?: 'Автомобиль клиента (OTUS)';
        $userTypeEntity = new \CUserTypeEntity();
        $userTypeEntity->Add(array(
            'ENTITY_ID' => $entityId,
            'FIELD_NAME' => $fieldName,
            'USER_TYPE_ID' => CarUserFieldType::USER_TYPE_ID,
            'XML_ID' => 'OTUS_AUTOSERVICE_CAR_ID',
            'SORT' => 150,
            'MULTIPLE' => 'N',
            'MANDATORY' => 'N',
            'SHOW_FILTER' => 'I',
            'SHOW_IN_LIST' => 'Y',
            'EDIT_IN_LIST' => 'Y',
            'IS_SEARCHABLE' => 'Y',
            'EDIT_FORM_LABEL' => array('ru' => $label, 'en' => 'Client Car (OTUS)'),
            'LIST_COLUMN_LABEL' => array('ru' => 'Автомобиль', 'en' => 'Car'),
            'LIST_FILTER_LABEL' => array('ru' => 'Автомобиль', 'en' => 'Car'),
        ));
    }

    /**
     * Удаляет пользовательское поле UF_CRM_OTUS_CAR_ID из сделок CRM.
     *
     * @return void
     */
    private function uninstallDealCarUserField(): void
    {
        $ufRow = UserFieldTable::getList(array(
            'select' => array('ID'),
            'filter' => array(
                '=ENTITY_ID' => 'CRM_DEAL',
                '=FIELD_NAME' => DealDuplicateGuard::CAR_FIELD_CODE,
            ),
            'limit' => 1,
        ))->fetch();

        if ($ufRow) {
            $userTypeEntity = new \CUserTypeEntity();
            $userTypeEntity->Delete((int)$ufRow['ID']);
        }
    }

    /**
     * Идемпотентно создает 3 инфоблока-справочника (Марки, Модели, Цвета) и сохраняет их ID в настройки модуля.
     *
     * @return void
     */
    private function installGarageReferenceIblocks(): void
    {
        if (!Loader::includeModule('iblock')) {
            return;
        }

        $iblockTypeId = $this->ensureListsIblockType();

        $brandsId = $this->ensureReferenceIblock(
            $iblockTypeId,
            'otus_car_brands',
            (string)Loc::getMessage('OTUS_AS_IBLOCK_BRANDS_NAME')
        );
        Option::set($this->MODULE_ID, 'brands_iblock_id', (string)$brandsId);

        $modelsId = $this->ensureReferenceIblock(
            $iblockTypeId,
            'otus_car_models',
            (string)Loc::getMessage('OTUS_AS_IBLOCK_MODELS_NAME')
        );
        Option::set($this->MODULE_ID, 'models_iblock_id', (string)$modelsId);

        if ($modelsId > 0 && $brandsId > 0) {
            $this->ensureIblockProperty(
                $modelsId,
                'BRAND',
                (string)Loc::getMessage('OTUS_AS_IBLOCK_PROP_BRAND_NAME'),
                'E',
                $brandsId,
                true
            );
        }

        $colorsId = $this->ensureReferenceIblock(
            $iblockTypeId,
            'otus_car_colors',
            (string)Loc::getMessage('OTUS_AS_IBLOCK_COLORS_NAME')
        );
        Option::set($this->MODULE_ID, 'colors_iblock_id', (string)$colorsId);

        if ($colorsId > 0) {
            $this->ensureIblockProperty(
                $colorsId,
                'HEX_CODE',
                (string)Loc::getMessage('OTUS_AS_IBLOCK_PROP_HEX_NAME'),
                'S',
                0,
                false
            );
        }
    }

    /**
     * Удаляет инфоблоки-справочники гаража при полной деинсталляции модуля.
     *
     * @return void
     */
    private function uninstallGarageReferenceIblocks(): void
    {
        if (!Loader::includeModule('iblock')) {
            return;
        }

        $codes = array('otus_car_models', 'otus_car_brands', 'otus_car_colors');
        foreach ($codes as $code) {
            $row = IblockTable::getList(array(
                'select' => array('ID'),
                'filter' => array('=CODE' => $code),
            ))->fetch();

            if ($row) {
                \CIBlock::Delete((int)$row['ID']);
            }
        }
    }

    /**
     * Гарантирует существование типа инфоблоков для списков (lists).
     *
     * @return string
     */
    private function ensureListsIblockType(): string
    {
        $typeRow = TypeTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=ID' => 'lists'),
            'limit' => 1,
        ))->fetch();

        if ($typeRow) {
            return 'lists';
        }

        $typeObj = new \CIBlockType();
        $typeObj->Add(array(
            'ID' => 'lists',
            'SECTIONS' => 'Y',
            'IN_RSS' => 'N',
            'SORT' => 500,
            'LANG' => array(
                'ru' => array(
                    'NAME' => Loc::getMessage('OTUS_AS_IBLOCK_TYPE_LISTS_NAME'),
                ),
            ),
        ));

        return 'lists';
    }

    /**
     * Создает инфоблок-справочник по символьному коду, если он еще не существует.
     *
     * @param string $iblockTypeId Тип инфоблока.
     * @param string $code Символьный код инфоблока.
     * @param string $name Название инфоблока.
     * @return int
     */
    private function ensureReferenceIblock(string $iblockTypeId, string $code, string $name): int
    {
        $existing = IblockTable::getList(array(
            'select' => array('ID'),
            'filter' => array('=CODE' => $code),
            'limit' => 1,
        ))->fetch();

        if ($existing) {
            return (int)$existing['ID'];
        }

        $ib = new \CIBlock();
        $id = (int)$ib->Add(array(
            'ACTIVE' => 'Y',
            'NAME' => $name,
            'CODE' => $code,
            'IBLOCK_TYPE_ID' => $iblockTypeId,
            'SITE_ID' => array('s1'),
            'SORT' => 500,
            'VERSION' => 2,
            'INDEX_ELEMENT' => 'N',
            'INDEX_SECTION' => 'N',
            'RIGHTS_MODE' => 'S',
            'GROUP_ID' => array(
                '1' => 'X',
                '2' => 'R',
            ),
        ));

        return $id;
    }

    /**
     * Добавляет свойство в инфоблок, если свойство с таким кодом еще отсутствует.
     *
     * @param int $iblockId ID инфоблока.
     * @param string $code Код свойства.
     * @param string $name Название свойства.
     * @param string $propertyType Тип свойства (S, E и т.д.).
     * @param int $linkIblockId ID связанного инфоблока (для типа E).
     * @param bool $isRequired Обязательность свойства.
     * @return void
     */
    private function ensureIblockProperty(
        int $iblockId,
        string $code,
        string $name,
        string $propertyType,
        int $linkIblockId = 0,
        bool $isRequired = false
    ): void {
        $exists = PropertyTable::getList(array(
            'select' => array('ID'),
            'filter' => array(
                '=IBLOCK_ID' => $iblockId,
                '=CODE' => $code,
            ),
            'limit' => 1,
        ))->fetch();

        if ($exists) {
            return;
        }

        $fields = array(
            'IBLOCK_ID' => $iblockId,
            'NAME' => $name,
            'CODE' => $code,
            'ACTIVE' => 'Y',
            'SORT' => 100,
            'PROPERTY_TYPE' => $propertyType,
            'IS_REQUIRED' => $isRequired ? 'Y' : 'N',
        );

        if ($linkIblockId > 0) {
            $fields['LINK_IBLOCK_ID'] = $linkIblockId;
        }

        $prop = new \CIBlockProperty();
        $prop->Add($fields);
    }

    /**
     * Регистрирует обработчики событий кастомного поля и защиты от дублей заказ-нарядов.
     *
     * @return bool
     */
    public function InstallEvents(): bool
    {
        $eventManager = EventManager::getInstance();

        $eventManager->registerEventHandlerCompatible(
            'main',
            'OnUserTypeBuildList',
            $this->MODULE_ID,
            CarUserFieldType::class,
            'getUserTypeDescription'
        );

        $eventManager->registerEventHandler(
            'crm',
            'OnBeforeCrmDealAdd',
            $this->MODULE_ID,
            DealDuplicateGuard::class,
            'onBeforeDealAdd'
        );

        $eventManager->registerEventHandler(
            'crm',
            'OnBeforeCrmDealUpdate',
            $this->MODULE_ID,
            DealDuplicateGuard::class,
            'onBeforeDealUpdate'
        );

        $eventManager->registerEventHandler(
            'crm',
            'onEntityDetailsTabsInitialized',
            $this->MODULE_ID,
            ContactGarageTabHandler::class,
            'onEntityDetailsTabsInitialized'
        );

        $eventManager->registerEventHandlerCompatible(
            'rest',
            'OnRestServiceBuildDescription',
            $this->MODULE_ID,
            GarageRestService::class,
            'onRestServiceBuildDescription'
        );

        Cache::clearCache(true, '/rest/scope/');

        return true;
    }

    /**
     * Снимает регистрацию всех обработчиков событий модуля.
     *
     * @return bool
     */
    public function UnInstallEvents(): bool
    {
        $eventManager = EventManager::getInstance();

        $eventManager->unRegisterEventHandler(
            'main',
            'OnUserTypeBuildList',
            $this->MODULE_ID,
            CarUserFieldType::class,
            'getUserTypeDescription'
        );

        $eventManager->unRegisterEventHandler(
            'crm',
            'OnBeforeCrmDealAdd',
            $this->MODULE_ID,
            DealDuplicateGuard::class,
            'onBeforeDealAdd'
        );

        $eventManager->unRegisterEventHandler(
            'crm',
            'OnBeforeCrmDealUpdate',
            $this->MODULE_ID,
            DealDuplicateGuard::class,
            'onBeforeDealUpdate'
        );

        $eventManager->unRegisterEventHandler(
            'crm',
            'onEntityDetailsTabsInitialized',
            $this->MODULE_ID,
            ContactGarageTabHandler::class,
            'onEntityDetailsTabsInitialized'
        );

        $eventManager->unRegisterEventHandler(
            'rest',
            'OnRestServiceBuildDescription',
            $this->MODULE_ID,
            GarageRestService::class,
            'onRestServiceBuildDescription'
        );

        Cache::clearCache(true, '/rest/scope/');

        return true;
    }

    /**
     * Регистрирует ежедневного агента обновления остатков запчастей на хитах.
     *
     * @return bool
     */
    public function InstallAgents(): bool
    {
        $nextExec = ConvertTimeStamp(time() + 60, 'FULL');
        CAgent::AddAgent(
            '\\Otus\\Autoservice\\Agent\\StockSyncAgent::run();',
            $this->MODULE_ID,
            'N',
            86400,
            '',
            'Y',
            $nextExec
        );

        return true;
    }

    /**
     * Удаляет всех зарегистрированных агентов модуля при деинсталляции.
     *
     * @return bool
     */
    public function UnInstallAgents(): bool
    {
        CAgent::RemoveModuleAgents($this->MODULE_ID);

        return true;
    }


    /**
     * Копирует кастомные активити БП в /local/activities/ и активирует шаблон БП модуля (если он уже развернут).
     *
     * @return bool
     */
    public function InstallFiles(): bool
    {
        $docRoot = Application::getDocumentRoot();
        $sourceActivitiesDir = __DIR__ . '/activities';
        $targetActivitiesDir = $docRoot . '/local/activities';

        if (Directory::isDirectoryExists($sourceActivitiesDir)) {
            CopyDirFiles($sourceActivitiesDir, $targetActivitiesDir, true, true);
        }

        $sourceComponentsDir = __DIR__ . '/components';
        $targetComponentsDir = $docRoot . '/local/components';

        if (Directory::isDirectoryExists($sourceComponentsDir)) {
            CopyDirFiles($sourceComponentsDir, $targetComponentsDir, true, true);
        }

        $this->toggleModuleWorkflowTemplates(true);

        return true;
    }

    /**
     * Удаляет скопированные кастомные активити БП, компоненты модуля и безопасно деактивирует шаблон БП.
     *
     * @return bool
     */
    public function UnInstallFiles(): bool
    {
        $docRoot = Application::getDocumentRoot();
        $activities = array(
            'otusresolvepurchaseractivity',
            'otusapprovepurchaseactivity',
        );

        foreach ($activities as $activityFolder) {
            $targetPath = $docRoot . '/local/activities/' . $activityFolder;
            if (Directory::isDirectoryExists($targetPath)) {
                Directory::deleteDirectory($targetPath);
            }
        }

        $targetComponentPath = $docRoot . '/local/components/otus/autoservice.garage';
        if (Directory::isDirectoryExists($targetComponentPath)) {
            Directory::deleteDirectory($targetComponentPath);
        }

        $this->toggleModuleWorkflowTemplates(false);

        return true;
    }

    /**
     * Безопасно включает или отключает шаблон БП согласования закупок при установке/удалении модуля.
     *
     * @param bool $isActive Флаг активности шаблона.
     * @return void
     */
    private function toggleModuleWorkflowTemplates(bool $isActive): void
    {
        if (!\Bitrix\Main\Loader::includeModule('bizproc') || !class_exists('\CBPWorkflowTemplateLoader')) {
            return;
        }

        $res = \CBPWorkflowTemplateLoader::GetList(
            array('ID' => 'DESC'),
            array('NAME' => 'Согласование заявки на закупку запчастей (OTUS)'),
            false,
            false,
            array('ID')
        );

        while ($tpl = $res->Fetch()) {
            \CBPWorkflowTemplateLoader::Update((int)$tpl['ID'], array(
                'ACTIVE' => $isActive ? 'Y' : 'N',
            ));
        }
    }
}
