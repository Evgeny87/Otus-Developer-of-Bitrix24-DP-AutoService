<?php

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php';

use Bitrix\Bizproc\Workflow\Template\Entity\WorkflowTemplateTable;
use Bitrix\Crm\Model\Dynamic\TypeTable;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\ModuleManager;
use Bitrix\Rest\Preset\IntegrationTable;

/** @var CMain $APPLICATION */
$APPLICATION->SetTitle('Дипломный проект — Автоматизация сервисного центра (OTUS)');

$moduleId = 'otus.autoservice';
$isModuleInstalled = ModuleManager::isModuleInstalled($moduleId) && Loader::includeModule($moduleId);

// Динамическое получение ID справочников и настроек модуля (для портативности после переноса)
$brandsIblockId = (int)Option::get($moduleId, 'brands_iblock_id', '0');
$modelsIblockId = (int)Option::get($moduleId, 'models_iblock_id', '0');
$colorsIblockId = (int)Option::get($moduleId, 'colors_iblock_id', '0');
$serviceCategoryId = (int)Option::get($moduleId, 'service_deal_category_id', '1');

// Динамический поиск смарт-процесса «Заявки на закупку» (PurchaseRequest)
$purchaseEntityTypeId = 0;
if (Loader::includeModule('crm')) {
    $spRow = TypeTable::getList(array(
        'select' => array('ENTITY_TYPE_ID'),
        'filter' => array('=CODE' => 'PurchaseRequest'),
        'limit' => 1,
    ))->fetch();
    if ($spRow) {
        $purchaseEntityTypeId = (int)$spRow['ENTITY_TYPE_ID'];
    }
}

// Динамический поиск шаблона БП согласования закупок
$bpTemplateId = 0;
if (Loader::includeModule('bizproc') && $purchaseEntityTypeId > 0) {
    $tplRow = WorkflowTemplateTable::getList(array(
        'select' => array('ID'),
        'filter' => array(
            '=MODULE_ID' => 'crm',
            '=DOCUMENT_TYPE' => 'DYNAMIC_' . $purchaseEntityTypeId,
        ),
        'order' => array('ID' => 'DESC'),
        'limit' => 1,
    ))->fetch();
    if ($tplRow) {
        $bpTemplateId = (int)$tplRow['ID'];
    }
}

// Динамическое получение списка 7 созданных входящих вебхуков в DevOps
$webhooksList = array();
if (Loader::includeModule('rest')) {
    $intRes = IntegrationTable::getList(array(
        'select' => array('ID', 'TITLE', 'PASSWORD_ID', 'QUERY'),
        'filter' => array('%=TITLE' => '[OTUS Автосервис]%'),
        'order' => array('ID' => 'ASC'),
    ));
    while ($intRow = $intRes->fetch()) {
        $methodName = (string)($intRow['QUERY']['params']['METHOD'] ?? '');
        $webhooksList[] = array(
            'id' => (int)$intRow['ID'],
            'title' => (string)$intRow['TITLE'],
            'method' => $methodName,
            'edit_url' => '/devops/edit/in-hook/' . (int)$intRow['ID'] . '/',
        );
    }
}

// Проверка папки и отбор по 1 последнему файлу каждого типа логов в /local/logs/
$docRoot = Application::getDocumentRoot();
$logsDirRelative = '/local/logs';
$logsDirAbsolute = $docRoot . $logsDirRelative;
$logFiles = array();
if (is_dir($logsDirAbsolute)) {
    $latestByPrefix = array();
    foreach (scandir($logsDirAbsolute) as $entry) {
        $fullPath = $logsDirAbsolute . '/' . $entry;
        if ($entry === '.' || $entry === '..' || !is_file($fullPath)) {
            continue;
        }
        // Группируем файлы вида name_01_08_2026.log или name_2026-11-22.log по базовому имени
        $prefix = (string)preg_replace('/[_-]\d{2,4}[_-]\d{2}[_-]\d{2,4}(?=\.[^.]+$)/', '', $entry);
        $mtime = (int)filemtime($fullPath);
        if (!isset($latestByPrefix[$prefix]) || $mtime >= $latestByPrefix[$prefix]['mtime']) {
            $latestByPrefix[$prefix] = array(
                'name' => $entry,
                'mtime' => $mtime,
            );
        }
    }
    ksort($latestByPrefix);
    foreach ($latestByPrefix as $item) {
        $logFiles[] = $item['name'];
    }
}

/**
 * Формирует ссылку для просмотра исходного кода файла в административном файловом менеджере.
 *
 * @param string $relativePath Относительный путь от корня сайта.
 * @return string
 */
function buildFileViewUrl(string $relativePath): string
{
    $dir = dirname($relativePath);
    $file = basename($relativePath);
    return '/bitrix/admin/fileman_file_view.php?path=' . rawurlencode($dir) . '%2F' . rawurlencode($file) . '&lang=ru';
}
?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h1 class="h2 mb-1">Дипломный проект: «Автоматизация сервисного центра (OTUS)»</h1>
            <p class="text-muted mb-0">Модульная архитектура на Bitrix Framework D7: CRM, Бизнес-процессы, Custom REST API, Агенты и UI-компоненты</p>
        </div>
        <div class="d-flex gap-2">
            <a href="https://github.com/Evgeny87/Otus-Developer-of-Bitrix24-DP-AutoService.git" target="_blank" class="btn btn-outline-dark btn-sm">
                GitHub репозиторий
            </a>
            <a href="/local/tools/diplom_init/" target="_blank" class="btn btn-primary btn-sm">
                Пульт развёртывания
            </a>
        </div>
    </div>
    <div class="card shadow-sm border-primary mb-4">
        <div class="card-header bg-primary text-white py-3 d-flex justify-content-between align-items-center">
            <h2 class="h5 mb-0">Документация и презентация проекта (HTML + PDF)</h2>
            <span class="badge bg-light text-primary">6 материалов</span>
        </div>
        <div class="card-body bg-light">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body">
                            <h3 class="h6 fw-bold text-dark mb-2">1. Техническая документация</h3>
                            <p class="small text-muted mb-3">Архитектура D7, ORM, события, REST API, склад и логи</p>
                            <div class="d-flex gap-2">
                                <a href="doc/docs_tech.html" target="_blank" class="btn btn-primary btn-sm">Открыть HTML</a>
                                <a href="doc/docs_tech.pdf" target="_blank" class="btn btn-outline-danger btn-sm">Скачать PDF</a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body">
                            <h3 class="h6 fw-bold text-dark mb-2">2. Руководство пользователя</h3>
                            <p class="small text-muted mb-3">Пошаговые инструкции по 5 ролям со скриншотами</p>
                            <div class="d-flex gap-2">
                                <a href="doc/user_guide.html" target="_blank" class="btn btn-success btn-sm">Открыть HTML</a>
                                <a href="doc/user_guide.pdf" target="_blank" class="btn btn-outline-danger btn-sm">Скачать PDF</a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body">
                            <h3 class="h6 fw-bold text-dark mb-2">3. Презентация для защиты</h3>
                            <p class="small text-muted mb-3">Обзор решения, ролевая модель и демонстрация узлов</p>
                            <div class="d-flex gap-2">
                                <a href="doc/presentation.html" target="_blank" class="btn btn-dark btn-sm">Открыть HTML</a>
                                <a href="doc/presentation.pdf" target="_blank" class="btn btn-outline-danger btn-sm">Скачать PDF</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-4">
            <img src="doc/img/00_all_speaker.jpg" alt="Санников Евгений Владимирович"
                 class="rounded-circle border border-3 border-primary shadow-sm"
                 style="width: 110px; height: 110px; object-fit: cover;">
            <div class="flex-grow-1">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <h2 class="h5 mb-1">Автор проекта: Санников Евгений Владимирович</h2>
                        <div class="text-primary fw-semibold small mb-2">Интегратор 1С-Битрикс → Разработчик 1С-Битрикс D7</div>
                    </div>
                    <a href="https://dev.1c-bitrix.ru/learning/resume.php?ID=56873543-296717" target="_blank" class="badge bg-success text-decoration-none p-2">
                        Сертификация 1С-Битрикс: 2 экзамена (ID 56873543-296717)
                    </a>
                </div>
                <p class="small text-muted mb-2">
                    Проект разработан в рамках выпускной работы OTUS с целью перехода от ручной настройки портала в админке
                    к созданию переносимого коробчатого решения (модуль <code>otus.autoservice</code> + оркестраторы развёртывания).
                </p>
                <div class="small text-dark">
                    <strong>Контакты:</strong>
                    Telegram: <a href="https://t.me/Evgeny1987" target="_blank">@Evgeny1987</a> ·
                    E-mail: <a href="mailto:sun_nik_off@mail.ru">sun_nik_off@mail.ru</a> ·
                    MAX: <a href="https://max.ru/u/f9LHodD0cOI9l_kQCqliS9XNKmveNumVVud8QNrlKjOBFOaG_UDCBd-9KVs">+7-917-917-52-05</a> ·
                    ВК: <a href="https://vk.ru/id55373430" target="_blank">id55373430</a>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-3">
            <h2 class="h5 mb-0">1. Пояснительная записка по архитектуре и реализации проекта</h2>
        </div>
        <div class="card-body">
            <h3 class="h6 fw-bold text-primary">1.1. Бизнес-цель и модульная архитектура (D7)</h3>
            <p>
                Дипломный проект представляет собой комплексную систему автоматизации сервисного центра на платформе
                <strong>«1С-Битрикс24» (Коробочная версия)</strong>, спроектированную на современном ядре <strong>Bitrix D7</strong>.
                Вся бизнес-логика, таблицы БД, пользовательские поля, события, кастомные активити бизнес-процессов, REST-сервисы и
                визуальные компоненты инкапсулированы в самостоятельный устанавливаемый модуль <code>otus.autoservice</code>.
                Модуль поддерживает штатную установку и двухшаговое удаление с выбором сохранения пользовательских данных в БД.
            </p>

            <h3 class="h6 fw-bold text-primary mt-4">1.2. Организационная структура и ролевая модель доступа</h3>
            <p>
                В системе программно развёрнута иерархическая структура подразделений автосервиса (6 отделов с назначением руководителей)
                и настроена ролевая матрица прав доступа CRM и Торгового каталога:
            </p>
            <ul>
                <li><strong>Директор (<code>director_otus</code>):</strong> полный управленческий доступ ко всем сущностям CRM и согласование заявок на закупку в БП.</li>
                <li><strong>Менеджеры (<code>manager1_otus</code>, <code>manager2_otus</code>):</strong> ведение клиентской базы, управление автомобилями во вкладке «Гараж» карточки контакта, оформление и ведение заказ-нарядов в воронке «Сервисное обслуживание».</li>
                <li><strong>Механики (<code>mechanic1_otus</code> — <code>mechanic5_otus</code>):</strong> работа со стадиями ремонта внутри заказ-нарядов; доступ к клиентской базе и вкладке «Гараж» закрыт политикой безопасности.</li>
                <li><strong>Отдел закупок (<code>purchaser_head_otus</code>, <code>purchaser1_otus</code>):</strong> работа со смарт-процессом «Заявки на закупку» и пополнение складских остатков.</li>
                <li><strong>Бухгалтерия (<code>accountant_otus</code>):</strong> контроль финансовых показателей сделок и закрывающих документов.</li>
                <li><strong>Проверяющий администратор (<code>bitrix24@otus.ru</code>):</strong> выделенная учётная запись для аудита работы портала, БП и входящих REST-вебхуков.</li>
            </ul>

            <h3 class="h6 fw-bold text-primary mt-4">1.3. Подсистема «Гараж клиента» (ORM, справочники и строгая валидация)</h3>
            <ul>
                <li><strong>Физическая таблица БД <code>b_otus_autoservice_car</code>:</strong> описана через ORM-сущность <code>\Otus\Autoservice\Model\CarTable</code>. Хранит привязку к клиенту (<code>CONTACT_ID</code>), марке (<code>BRAND_ID</code>), модели (<code>MODEL_ID</code>), цвету (<code>COLOR_ID</code>), году выпуска (<code>YEAR</code>), государственному номеру (<code>LICENSE_PLATE</code>), пробегу (<code>MILEAGE</code>) и VIN-коду (<code>VIN</code>).</li>
                <li><strong>Связанные справочники (Инфоблоки):</strong> три инфоблока в типе <code>otus_autoservice_dicts</code> — «Марки автомобилей», «Модели автомобилей» (со свойством привязки к элементу <code>BRAND</code>) и «Цвета кузова» (со свойством <code>HEX_CODE</code> для визуальной индикации).</li>
                <li><strong>Серверная валидация (<code>CarValidator</code>):</strong> подключена на уровне ORM-событий <code>OnBeforeAdd</code> и <code>OnBeforeUpdate</code>. Выполняет нормализацию гос. номера и VIN, проверяет принадлежность модели выбранной марке, контролирует формат российского гос. номера и 17-значного VIN (с исключением символов <code>I, O, Q</code>), проверяет уникальность номера и VIN в БД, а также запрещает уменьшение пробега при редактировании.</li>
            </ul>

            <h3 class="h6 fw-bold text-primary mt-4">1.4. Заказ-наряды CRM, кастомное пользовательское поле и защита от дублей</h3>
            <ul>
                <li><strong>Пользовательское поле <code>UF_CRM_OTUS_CAR_ID</code>:</strong> реализовано на базе собственного типа <code>otus_garage_car</code> (<code>CarUserFieldType</code>), связывающего сделку CRM с конкретным автомобилем клиента.</li>
                <li><strong>Защита от дублей (<code>DealDuplicateGuard</code>):</strong> перехватчики событий <code>OnBeforeCrmDealAdd</code> и <code>OnBeforeCrmDealUpdate</code> в воронке «Сервисное обслуживание» контролируют обязательность заполнения автомобиля (настраивается в <code>options.php</code>) и блокируют открытие второго активного заказ-наряда (<code>STAGE_SEMANTIC_ID = 'P'</code>) по автомобилю, который уже находится в ремонте, отправляя уведомление ответственному менеджеру через модуль <code>im</code>.</li>
            </ul>

            <h3 class="h6 fw-bold text-primary mt-4">1.5. Складской учёт и бизнес-процесс согласования закупок</h3>
            <ul>
                <li><strong>Агент синхронизации остатков (<code>StockSyncAgent</code>):</strong> периодический агент (запуск 1 раз в сутки + ручной сервисный запуск) запрашивает внешнее API (<code>random.org</code>), обновляет остатки запчастей в Торговом каталоге и при падении остатка позиции до <code>0</code> автоматически создаёт элемент в смарт-процессе <strong>«Заявки на закупку» (<code>PurchaseRequest</code>)</strong> с привязкой дефицитных товаров.</li>
                <li><strong>Бизнес-процесс на кастомных активити:</strong> при создании заявки на закупку запускается шаблон БП, использующий два собственных активити модуля: <code>OtusResolvePurchaserActivity</code> (определяет ответственного закупщика по оргструктуре) и <code>OtusApprovePurchaseActivity</code> (ставит задание согласования руководителю, фиксирует причину отказа в поле <code>UF_CRM_5_OTUS_REJECT_REASON</code> или при одобрении автоматически пополняет остатки товаров на складе).</li>
            </ul>

            <h3 class="h6 fw-bold text-primary mt-4">1.6. Кастомный REST API (<code>otus.autoservice</code>) и интерфейс вкладки «Гараж»</h3>
            <ul>
                <li><strong>REST API (<code>GarageRestService</code>):</strong> зарегистрирован скоуп <code>otus.autoservice</code> и 7 методов (<code>car.add</code>, <code>car.get</code>, <code>car.list</code>, <code>car.update</code>, <code>car.delete</code>, <code>car.deals</code>, <code>dictionaries.get</code>) со сквозным JSON-логированием запросов и ответов. В DevOps созданы 7 входящих вебхуков с минимально необходимыми правами (только <code>otus.autoservice</code>, без доступа к CRM).</li>
                <li><strong>Вкладка «Гараж» в карточке Контакта CRM:</strong> встроена через событие <code>onEntityDetailsTabsInitialized</code> (<code>ContactGarageTabHandler</code>) с ленивой загрузкой D7-компонента <code>otus:autoservice.garage</code> на базе штатного грида <code>bitrix:main.ui.grid</code>, D7 AJAX-контроллера <code>GarageController</code> и всплывающих окон <code>BX.PopupWindow</code> (форма добавления/редактирования авто с каскадным фильтром «Марка → Модель» и модальное окно истории заказ-нарядов).</li>
            </ul>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-3">
            <h2 class="h5 mb-0">2. Разделы портала, администрирование, вебхуки, доступы и журналы (логи)</h2>
        </div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-md-6">
                    <h3 class="h6 fw-bold mb-3">2.1. Сущности CRM, БП и административные разделы</h3>
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-primary me-2">CRM</span>
                                <a href="/crm/deal/category/<?= $serviceCategoryId ?>/" target="_blank">Воронка «Сервисное обслуживание» (Заказ-наряды)</a>
                            </div>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-primary me-2">CRM</span>
                                <a href="/crm/contact/details/1/" target="_blank">Карточка Контакта CRM (проверка вкладки «Гараж» и грида)</a>
                            </div>
                        </li>
                        <?php if ($purchaseEntityTypeId > 0): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge bg-info text-dark me-2">Смарт-процесс</span>
                                    <a href="/crm/type/<?= $purchaseEntityTypeId ?>/list/category/0/" target="_blank">Смарт-процесс «Заявки на закупку» (ID=<?= $purchaseEntityTypeId ?>)</a>
                                </div>
                            </li>
                        <?php endif; ?>
                        <?php if ($bpTemplateId > 0 && $purchaseEntityTypeId > 0): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge bg-warning text-dark me-2">БП</span>
                                    <a href="/crm/configs/bp/CRM_DYNAMIC_<?= $purchaseEntityTypeId ?>/edit/<?= $bpTemplateId ?>/" target="_blank">Дизайнер шаблона БП согласования закупок (ID=<?= $bpTemplateId ?>)</a>
                                </div>
                            </li>
                        <?php endif; ?>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-secondary me-2">Модуль</span>
                                <a href="/bitrix/admin/partner_modules.php?lang=ru" target="_blank">Управление модулями (установка/удаление <code>otus.autoservice</code>)</a>
                            </div>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-secondary me-2">Настройки</span>
                                <a href="/bitrix/admin/settings.php?lang=ru&mid=otus.autoservice" target="_blank">Настройки модуля <code>otus.autoservice</code> (обязательность авто, владелец вебхуков)</a>
                            </div>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-secondary me-2">Агенты</span>
                                <a href="/bitrix/admin/agent_list.php?lang=ru&set_filter=Y&find=StockSyncAgent&find_type=NAME" target="_blank">Список агентов системы (<code>StockSyncAgent::run</code>)</a>
                            </div>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-secondary me-2">БД / ORM</span>
                                <a href="/bitrix/admin/perfmon_table.php?lang=ru&table_name=b_otus_autoservice_car" target="_blank">Таблица БД автомобилей <code>b_otus_autoservice_car</code></a>
                            </div>
                        </li>
                        <?php if ($brandsIblockId > 0 && $modelsIblockId > 0 && $colorsIblockId > 0): ?>
                            <li class="list-group-item px-0">
                                <span class="badge bg-success me-2">Справочники</span>
                                Инфоблоки словарей:
                                <a href="/bitrix/admin/iblock_list_admin.php?IBLOCK_ID=<?= $brandsIblockId ?>&type=lists&lang=ru&find_section_section=0&SECTION_ID=0&apply_filter=Y" target="_blank">Марки (ID=<?= $brandsIblockId ?>)</a>,
                                <a href="/bitrix/admin/iblock_list_admin.php?IBLOCK_ID=<?= $modelsIblockId ?>&type=lists&lang=ru&find_section_section=0&SECTION_ID=0&apply_filter=Y" target="_blank">Модели (ID=<?= $modelsIblockId ?>)</a>,
                                <a href="/bitrix/admin/iblock_list_admin.php?IBLOCK_ID=<?= $colorsIblockId ?>&type=lists&lang=ru&find_section_section=0&SECTION_ID=0&apply_filter=Y" target="_blank">Цвета (ID=<?= $colorsIblockId ?>)</a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>

                <div class="col-md-6">
                    <h3 class="h6 fw-bold mb-3">2.2. Учётные данные проверки и папка журналов (логов)</h3>
                    <ul class="list-group list-group-flush mb-4">
                        <li class="list-group-item px-0">
                            <span class="badge bg-danger me-2">Доступы</span>
                            <a href="<?= htmlspecialcharsbx(buildFileViewUrl('/local/tools/credentials.txt')) ?>" target="_blank">
                                Просмотр файла учётных данных и паролей ролей (<code>/local/tools/credentials.txt</code>)
                            </a>
                            <div class="small text-muted mt-1">Содержит логины и пароли проверяющего администратора, директора, менеджеров, механиков, закупщиков и бухгалтера.</div>
                        </li>
                        <li class="list-group-item px-0">
                            <span class="badge bg-dark me-2">Папка логов</span>
                            <a href="/bitrix/admin/fileman_admin.php?lang=ru&site=s1&path=%2Flocal%2Flogs" target="_blank">
                                Открыть папку логов в файловом менеджере: <code>/local/logs/</code>
                            </a>
                            <?php if (!empty($logFiles)): ?>
                                <div class="mt-2">
                                    <?php foreach ($logFiles as $logFileName): ?>
                                        <div class="small">
                                            • <a href="<?= htmlspecialcharsbx(buildFileViewUrl('/local/logs/' . $logFileName)) ?>" target="_blank">
                                                <code>/local/logs/<?= htmlspecialcharsbx($logFileName) ?></code>
                                            </a>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </li>
                    </ul>

                    <h3 class="h6 fw-bold mb-3">2.3. Входящие REST-вебхуки в DevOps (скоуп <code>otus.autoservice</code>)</h3>
                    <?php if (!empty($webhooksList)): ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($webhooksList as $wh): ?>
                                <li class="list-group-item px-0 py-2">
                                    <span class="badge bg-success me-2">REST</span>
                                    <a href="<?= htmlspecialcharsbx($wh['edit_url']) ?>" target="_blank">
                                        <?= htmlspecialcharsbx($wh['title']) ?>
                                    </a>
                                    <?php if ($wh['method'] !== ''): ?>
                                        <span class="text-muted small ms-1">(<code><?= htmlspecialcharsbx($wh['method']) ?></code>)</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-muted small">Вебхуки ещё не сгенерированы. Запустите <code>/local/tools/diplom_init/finish.php</code>.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php
    $projectFilesGroups = array(
        '3.1. Ядро модуля otus.autoservice, инсталлятор, конфигурация и локализация' => array(
            array(
                'badge' => 'Установщик',
                'badge_class' => 'bg-primary',
                'path' => '/local/modules/otus.autoservice/install/index.php',
                'desc' => 'Главный инсталлятор/деинсталлятор модуля D7: создание таблицы БД b_otus_autoservice_car, трёх инфоблоков-справочников, пользовательского поля сделки, регистрация событий CRM и REST API, установка агента склада, копирование кастомных активити и компонента вкладки «Гараж», безопасное двухшаговое удаление.',
            ),
            array(
                'badge' => 'Версия',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/version.php',
                'desc' => 'Паспорт версии и даты релиза модуля otus.autoservice для менеджера модулей Bitrix.',
            ),
            array(
                'badge' => 'Шаг установки 1',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/step1.php',
                'desc' => 'Шаблон первого шага мастера установки модуля в административной панели.',
            ),
            array(
                'badge' => 'Шаг установки 2',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/step2.php',
                'desc' => 'Шаблон финального экрана успешной установки модуля с переходом в настройки.',
            ),
            array(
                'badge' => 'Шаг удаления 1',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/unstep1.php',
                'desc' => 'Шаблон первого шага удаления модуля с выбором сохранения или очистки таблиц БД и справочников.',
            ),
            array(
                'badge' => 'Шаг удаления 2',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/unstep2.php',
                'desc' => 'Шаблон финального экрана завершения деинсталляции модуля.',
            ),
            array(
                'badge' => 'Автозагрузка',
                'badge_class' => 'bg-info text-dark',
                'path' => '/local/modules/otus.autoservice/include.php',
                'desc' => 'Точка входа инициализации модуля и регистрации автозагрузки PSR-4 классов пространства имён Otus\\Autoservice.',
            ),
            array(
                'badge' => 'Конфиг D7',
                'badge_class' => 'bg-info text-dark',
                'path' => '/local/modules/otus.autoservice/.settings.php',
                'desc' => 'Конфигурация пространства имён D7 AJAX-контроллеров модуля (\\Otus\\Autoservice\\Controller) для маршрутизации вызовов BX.ajax.runAction.',
            ),
            array(
                'badge' => 'Настройки',
                'badge_class' => 'bg-warning text-dark',
                'path' => '/local/modules/otus.autoservice/options.php',
                'desc' => 'Административная страница настроек модуля (settings.php?mid=otus.autoservice): переключатель обязательности привязки авто в заказ-нарядах и выбор владельца генерируемых REST-вебхуков.',
            ),
            array(
                'badge' => 'Языковой файл',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/lang/ru/install/index.php',
                'desc' => 'Единый реестр русских языковых констант (Loc::getMessage) для инсталлятора, настроек, валидатора, обработчиков CRM, REST API, компонента и интерфейса вкладки «Гараж».',
            ),
        ),
        '3.2. Слой данных (ORM), строгая валидация и пользовательское поле сделки' => array(
            array(
                'badge' => 'ORM Таблица',
                'badge_class' => 'bg-success',
                'path' => '/local/modules/otus.autoservice/lib/Model/CarTable.php',
                'desc' => 'ORM-сущность таблицы b_otus_autoservice_car с описанием полей, связей Reference с контактами и инфоблоками справочников, а также обработчиками событий OnBeforeAdd и OnBeforeUpdate для вызова валидатора.',
            ),
            array(
                'badge' => 'Валидатор',
                'badge_class' => 'bg-danger',
                'path' => '/local/modules/otus.autoservice/lib/Validation/CarValidator.php',
                'desc' => 'Строгий серверный валидатор данных автомобиля: нормализация гос. номера и VIN, проверка принадлежности модели выбранной марке, валидация формата РФ-номера и 17-значного VIN (без I, O, Q), контроль уникальности в БД и запрет уменьшения пробега.',
            ),
            array(
                'badge' => 'UserField',
                'badge_class' => 'bg-primary',
                'path' => '/local/modules/otus.autoservice/lib/UserField/CarUserFieldType.php',
                'desc' => 'Реализация собственного типа пользовательского поля otus_garage_car для привязки автомобиля к сделке CRM (UF_CRM_OTUS_CAR_ID) с кастомным рендерингом списка и отображения.',
            ),
        ),
        '3.3. Обработчики событий CRM (Защита от дублей и вкладка «Гараж»)' => array(
            array(
                'badge' => 'Событие CRM',
                'badge_class' => 'bg-warning text-dark',
                'path' => '/local/modules/otus.autoservice/lib/Event/DealDuplicateGuard.php',
                'desc' => 'Перехватчик событий OnBeforeCrmDealAdd и OnBeforeCrmDealUpdate: проверка обязательности автомобиля в заказ-наряде, блокировка создания второго активного ремонта по одному авто и отправка уведомления ответственному через модуль im.',
            ),
            array(
                'badge' => 'Событие CRM',
                'badge_class' => 'bg-warning text-dark',
                'path' => '/local/modules/otus.autoservice/lib/Event/ContactGarageTabHandler.php',
                'desc' => 'Обработчик события onEntityDetailsTabsInitialized: проверка прав роли (Админ, Директор, Менеджер) и регистрация ленивой вкладки «Гараж» в карточке Контакта CRM с подгрузкой компонента otus:autoservice.garage.',
            ),
        ),
        '3.4. Кастомный REST API, AJAX-контроллер, сервис склада, агент и логирование' => array(
            array(
                'badge' => 'REST API',
                'badge_class' => 'bg-success',
                'path' => '/local/modules/otus.autoservice/lib/Rest/GarageRestService.php',
                'desc' => 'Регистрация скоупа otus.autoservice и 7 REST-методов (car.add, car.get, car.list, car.update, car.delete, car.deals, dictionaries.get) с валидацией, защитой от удаления авто в ремонте и JSON-логированием.',
            ),
            array(
                'badge' => 'AJAX D7',
                'badge_class' => 'bg-info text-dark',
                'path' => '/local/modules/otus.autoservice/lib/Controller/GarageController.php',
                'desc' => 'D7 AJAX-контроллер вкладки «Гараж» (getContactGarage, saveCar, deleteCar, getCarDeals) для асинхронного CRUD-управления автомобилями и получения истории заказ-нарядов.',
            ),
            array(
                'badge' => 'Сервис склада',
                'badge_class' => 'bg-primary',
                'path' => '/local/modules/otus.autoservice/lib/Integration/StockSyncService.php',
                'desc' => 'Основной сервис интеграции с внешним API (random.org): запрос остатков, обновление количественного учёта в Торговом каталоге, формирование дефицитной ведомости и создание элемента смарт-процесса «Заявки на закупку».',
            ),
            array(
                'badge' => 'Агент склада',
                'badge_class' => 'bg-primary',
                'path' => '/local/modules/otus.autoservice/lib/Agent/StockSyncAgent.php',
                'desc' => 'Обёртка периодического агента Bitrix (StockSyncAgent::run), запускающая сервис синхронизации склада раз в сутки.',
            ),
            array(
                'badge' => 'Логгер',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/lib/Debug/ModuleLogger.php',
                'desc' => 'Единый JSON-логгер операций модуля, записывающий структурированные события в /local/logs/otus_autoservice_operations.log и исключения в otus_autoservice_exceptions.log.',
            ),
            array(
                'badge' => 'Журнал событий',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/lib/Debug/EventJournal.php',
                'desc' => 'Вспомогательный журнал трассировки срабатывания обработчиков событий и бизнес-правил модуля.',
            ),
        ),
        '3.5. Кастомные активити бизнес-процесса согласования закупок (исходники и установленные в /local/activities/)' => array(
            array(
                'badge' => 'Активити 1 (Код)',
                'badge_class' => 'bg-warning text-dark',
                'path' => '/local/modules/otus.autoservice/install/activities/otusresolvepurchaseractivity/otusresolvepurchaseractivity.php',
                'desc' => 'Класс кастомного активити OtusResolvePurchaserActivity: программный поиск руководителя или сотрудника отдела закупок по структуре компании для маршрутизации задания БП.',
            ),
            array(
                'badge' => 'Активити 1 (Описание)',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/activities/otusresolvepurchaseractivity/.description.php',
                'desc' => 'Метаданные и описание входных/выходных параметров (PurchaserUserId) активити определения закупщика для дизайнера БП.',
            ),
            array(
                'badge' => 'Активити 1 (Язык)',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/activities/otusresolvepurchaseractivity/lang/ru/otusresolvepurchaseractivity.php',
                'desc' => 'Русская локализация сообщений и параметров активити OtusResolvePurchaserActivity.',
            ),
            array(
                'badge' => 'Активити 2 (Код)',
                'badge_class' => 'bg-warning text-dark',
                'path' => '/local/modules/otus.autoservice/install/activities/otusapprovepurchaseactivity/otusapprovepurchaseactivity.php',
                'desc' => 'Класс интерактивного активити OtusApprovePurchaseActivity: постановка задания согласования закупки руководителю, запись причины отказа или автоматическое пополнение остатков на складе при одобрении.',
            ),
            array(
                'badge' => 'Активити 2 (Описание)',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/activities/otusapprovepurchaseactivity/.description.php',
                'desc' => 'Метаданные и описание параметров интерактивного активити согласования закупки для дизайнера БП.',
            ),
            array(
                'badge' => 'Активити 2 (Язык)',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/activities/otusapprovepurchaseactivity/lang/ru/otusapprovepurchaseactivity.php',
                'desc' => 'Русская локализация названия, кнопок и полей задания активити OtusApprovePurchaseActivity.',
            ),
            array(
                'badge' => 'Установлено (БП 1)',
                'badge_class' => 'bg-success',
                'path' => '/local/activities/otusresolvepurchaseractivity/otusresolvepurchaseractivity.php',
                'desc' => 'Рабочая копия активити определения закупщика, развёрнутая инсталлятором модуля в системную директорию /local/activities/.',
            ),
            array(
                'badge' => 'Установлено (БП 2)',
                'badge_class' => 'bg-success',
                'path' => '/local/activities/otusapprovepurchaseactivity/otusapprovepurchaseactivity.php',
                'desc' => 'Рабочая копия активити согласования закупки, развёрнутая инсталлятором модуля в системную директорию /local/activities/.',
            ),
        ),
        '3.6. Компонент вкладки «Гараж» otus:autoservice.garage (исходники и установленный в /local/components/)' => array(
            array(
                'badge' => 'Компонент D7 (Модуль)',
                'badge_class' => 'bg-primary',
                'path' => '/local/modules/otus.autoservice/install/components/otus/autoservice.garage/class.php',
                'desc' => 'Исходный класс компонента OtusAutoserviceGarageComponent в пакете установки модуля: подготовка колонок, строк с цветными индикаторами и статусами ремонта для штатного грида bitrix:main.ui.grid.',
            ),
            array(
                'badge' => 'LazyLoad (Модуль)',
                'badge_class' => 'bg-info text-dark',
                'path' => '/local/modules/otus.autoservice/install/components/otus/autoservice.garage/lazyload.ajax.php',
                'desc' => 'AJAX-точка входа для ленивой загрузки компонента вкладки «Гараж» внутри карточки Контакта CRM.',
            ),
            array(
                'badge' => 'Шаблон (Модуль)',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/components/otus/autoservice.garage/templates/.default/template.php',
                'desc' => 'Шаблон компонента в пакете модуля: кнопка добавления автомобиля, подключение штатного грида bitrix:main.ui.grid и передача словарей в JS.',
            ),
            array(
                'badge' => 'JS (Модуль)',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/components/otus/autoservice.garage/templates/.default/script.js',
                'desc' => 'Клиентский контроллер BX.Otus.Autoservice.Garage на базе BX.PopupWindow и BX.ajax.runAction.',
            ),
            array(
                'badge' => 'CSS (Модуль)',
                'badge_class' => 'bg-secondary',
                'path' => '/local/modules/otus.autoservice/install/components/otus/autoservice.garage/templates/.default/style.css',
                'desc' => 'Стили оформления бейджей гос. номера, индикаторов цвета кузова, статусов ремонта и модальных окон.',
            ),
            array(
                'badge' => 'Установлен (Класс)',
                'badge_class' => 'bg-success',
                'path' => '/local/components/otus/autoservice.garage/class.php',
                'desc' => 'Рабочая копия класса компонента, развёрнутая инсталлятором модуля в /local/components/otus/autoservice.garage/.',
            ),
            array(
                'badge' => 'Установлен (AJAX)',
                'badge_class' => 'bg-success',
                'path' => '/local/components/otus/autoservice.garage/lazyload.ajax.php',
                'desc' => 'Рабочий AJAX-обработчик ленивой загрузки вкладки в /local/components/otus/autoservice.garage/.',
            ),
            array(
                'badge' => 'Установлен (Шаблон)',
                'badge_class' => 'bg-success',
                'path' => '/local/components/otus/autoservice.garage/templates/.default/template.php',
                'desc' => 'Рабочий шаблон грида в /local/components/otus/autoservice.garage/.',
            ),
            array(
                'badge' => 'Установлен (JS)',
                'badge_class' => 'bg-success',
                'path' => '/local/components/otus/autoservice.garage/templates/.default/script.js',
                'desc' => 'Рабочий скрипт модальных окон BX.PopupWindow в /local/components/otus/autoservice.garage/.',
            ),
            array(
                'badge' => 'Установлен (CSS)',
                'badge_class' => 'bg-success',
                'path' => '/local/components/otus/autoservice.garage/templates/.default/style.css',
                'desc' => 'Рабочие стили компонента в /local/components/otus/autoservice.garage/.',
            ),
        ),
        '3.7. Инструменты развёртывания, пульт управления и презентационная страница' => array(
            array(
                'badge' => 'Пульт UI',
                'badge_class' => 'bg-primary',
                'path' => '/local/tools/diplom_init/index.php',
                'desc' => 'Портативный пульт управления развёртыванием проекта с живыми индикаторами статуса установки модуля, БД и вебхуков.',
            ),
            array(
                'badge' => 'Оркестратор 1',
                'badge_class' => 'bg-success',
                'path' => '/local/tools/diplom_init/start.php',
                'desc' => 'Единая точка запуска первичного развёртывания инфраструктуры портала (до установки модуля): вызывает init_crm.php, init_crm_permissions.php и init_catalog.php.',
            ),
            array(
                'badge' => 'Оркестратор 2',
                'badge_class' => 'bg-success',
                'path' => '/local/tools/diplom_init/finish.php',
                'desc' => 'Единая точка финальной сборки проекта (после установки модуля): запускает init_bp.php, init_garage_data.php и init_rest_webhooks.php с выводом сводного отчёта.',
            ),
            array(
                'badge' => 'Скрипт CRM',
                'badge_class' => 'bg-secondary',
                'path' => '/local/tools/diplom_init/init_crm.php',
                'desc' => 'Автоматическое создание 6-уровневой оргструктуры, воронки «Сервисное обслуживание», смарт-процесса «Заявки на закупку», поля причины отказа и штата сотрудников.',
            ),
            array(
                'badge' => 'Скрипт прав',
                'badge_class' => 'bg-secondary',
                'path' => '/local/tools/diplom_init/init_crm_permissions.php',
                'desc' => 'Настройка ролевой модели и матрицы прав доступа CRM и Торгового каталога для всех ролей автосервиса.',
            ),
            array(
                'badge' => 'Скрипт каталога',
                'badge_class' => 'bg-secondary',
                'path' => '/local/tools/diplom_init/init_catalog.php',
                'desc' => 'Наполнение Торгового каталога номенклатурой автозапчастей с закупочными/розничными ценами и начальными складскими остатками.',
            ),
            array(
                'badge' => 'Скрипт БП',
                'badge_class' => 'bg-secondary',
                'path' => '/local/tools/diplom_init/init_bp.php',
                'desc' => 'Программная сборка и публикация шаблона бизнес-процесса согласования закупок на базе кастомных активити модуля.',
            ),
            array(
                'badge' => 'Скрипт Гаража',
                'badge_class' => 'bg-secondary',
                'path' => '/local/tools/diplom_init/init_garage_data.php',
                'desc' => 'Заполнение справочников марок, моделей и цветов кузова, а также генерация 13 тестовых автомобилей по клиентам CRM.',
            ),
            array(
                'badge' => 'Скрипт REST',
                'badge_class' => 'bg-secondary',
                'path' => '/local/tools/diplom_init/init_rest_webhooks.php',
                'desc' => 'Автоматическая генерация 7 входящих REST-вебхуков в DevOps с ограничением прав строго скоупом otus.autoservice и предзаполнением параметров генератора запросов.',
            ),
            array(
                'badge' => 'Тест склада',
                'badge_class' => 'bg-warning text-dark',
                'path' => '/local/tools/diplom_init/sync_stock_manual.php',
                'desc' => 'Сервисный скрипт принудительного запуска синхронизации остатков склада с random.org для демонстрации автозакупок без ожидания суточного агента.',
            ),
            array(
                'badge' => 'Записка / Отчёт',
                'badge_class' => 'bg-info text-dark',
                'path' => '/otus/diplom/index.php',
                'desc' => 'Текущая презентационная страница дипломного проекта с пояснительной запиской и полным интерактивным реестром файлов и ссылок.',
            ),
        ),
    );
    ?>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-3">
            <h2 class="h5 mb-0">3. Полный реестр файлов разработки с описанием назначения</h2>
        </div>
        <div class="card-body">
            <?php foreach ($projectFilesGroups as $groupTitle => $files): ?>
                <div class="card shadow-sm mb-4">
                    <div class="card-header bg-success text-white fw-semibold">
                        <?= htmlspecialcharsbx($groupTitle) ?>
                    </div>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($files as $fileItem): ?>
                            <?php $fileExists = is_file($docRoot . $fileItem['path']); ?>
                            <li class="list-group-item list-group-item-action">
                                <?php if ($fileExists): ?>
                                    <a href="<?= htmlspecialcharsbx(buildFileViewUrl($fileItem['path'])) ?>"
                                       target="_blank"
                                       class="d-flex justify-content-between align-items-center gap-3 text-decoration-none text-dark">
                                        <div>
                                            <div><code><?= htmlspecialcharsbx($fileItem['path']) ?></code></div>
                                            <div class="small text-muted mt-1"><?= htmlspecialcharsbx($fileItem['desc']) ?></div>
                                        </div>
                                        <span class="badge <?= htmlspecialcharsbx($fileItem['badge_class']) ?> text-nowrap">
                                            <?= htmlspecialcharsbx($fileItem['badge']) ?> · Открыть в админке
                                        </span>
                                    </a>
                                <?php else: ?>
                                    <div class="d-flex justify-content-between align-items-center gap-3">
                                        <div>
                                            <div><code class="text-muted"><?= htmlspecialcharsbx($fileItem['path']) ?></code></div>
                                            <div class="small text-muted mt-1"><?= htmlspecialcharsbx($fileItem['desc']) ?></div>
                                        </div>
                                        <span class="badge bg-danger text-nowrap">Файл не найден</span>
                                    </div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php'; ?>
