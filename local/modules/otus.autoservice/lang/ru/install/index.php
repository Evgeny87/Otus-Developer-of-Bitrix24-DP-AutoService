<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

// Метаданные модуля (установщик)
$MESS['OTUS_AUTOSERVICE_MODULE_NAME'] = 'Автоматизация сервисного центра (OTUS)';
$MESS['OTUS_AUTOSERVICE_MODULE_DESC'] = 'Дипломный модуль: учет автомобилей клиентов (Гараж), контроль дублей заказ-нарядов, интеграция остатков запчастей и REST API.';
$MESS['OTUS_AUTOSERVICE_PARTNER_NAME'] = 'OTUS Студент';
$MESS['OTUS_AUTOSERVICE_PARTNER_URI'] = 'https://otus.ru';
$MESS['OTUS_AUTOSERVICE_INSTALL_ERROR_VERSION'] = 'Для работы модуля требуется ядро Bitrix Framework версии 22.0.0 или выше.';

// Заголовки шагов установки и удаления
$MESS['OTUS_AUTOSERVICE_INSTALL_TITLE'] = 'Установка модуля «Автоматизация сервисного центра»';
$MESS['OTUS_AUTOSERVICE_UNINSTALL_TITLE'] = 'Удаление модуля «Автоматизация сервисного центра»';

// Шаги установки (step1.php и step2.php)
$MESS['OTUS_AUTOSERVICE_STEP1_DESC'] = 'Модуль добавляет функционал автоматизации автосервиса: учет автомобилей клиентов (Гараж), ежедневную синхронизацию остатков запчастей, контроль незакрытых заказ-нарядов и REST API.';
$MESS['OTUS_AUTOSERVICE_INSTALL_BTN'] = 'Установить модуль';
$MESS['OTUS_AUTOSERVICE_INSTALL_SUCCESS'] = 'Модуль otus.autoservice успешно установлен в систему.';
$MESS['OTUS_AUTOSERVICE_RETURN_TO_LIST'] = 'Вернуться в список модулей';

// Шаги удаления (unstep1.php и unstep2.php)
$MESS['OTUS_AUTOSERVICE_UNINSTALL_WARNING'] = 'Внимание! Модуль будет удален из системы.';
$MESS['OTUS_AUTOSERVICE_UNINSTALL_SAVEDATA'] = 'Сохранить таблицы и настройки модуля в базе данных';
$MESS['OTUS_AUTOSERVICE_UNINSTALL_BTN'] = 'Удалить модуль';
$MESS['OTUS_AUTOSERVICE_UNINSTALL_SUCCESS'] = 'Модуль otus.autoservice успешно удален из системы.';
$MESS['OTUS_AUTOSERVICE_GO_TO_SETTINGS'] = 'Перейти к настройкам модуля';

// Сервис синхронизации остатков и автозакупок (StockSyncService)
$MESS['OTUS_AS_ERR_MODULES'] = 'Не удалось подключить обязательные модули: iblock, catalog, crm.';
$MESS['OTUS_AS_ERR_CATALOG_NOT_FOUND'] = 'Основной товарный каталог CRM не найден.';
$MESS['OTUS_AS_ERR_SECTION_NOT_FOUND'] = 'Корневой раздел автозапчастей (otus_auto_parts) не найден в каталоге.';
$MESS['OTUS_AS_ERR_HTTP_EMPTY'] = 'Внешний сервис остатков вернул некорректный ответ для запчасти ID=#ID#: "#RESPONSE#"';
$MESS['OTUS_AS_ERR_SP_NOT_FOUND'] = 'Смарт-процесс «Заявки на закупку» (PurchaseRequest) не найден в CRM.';
$MESS['OTUS_AS_ERR_SP_CREATE'] = 'Ошибка создания заявки на закупку в смарт-процессе: #ERROR#';
$MESS['OTUS_AS_PURCHASE_TITLE'] = 'Автозакупка: #NAME# (10 шт.)';
$MESS['OTUS_AS_NOTIFY_AUTO_PURCHASE'] = 'Запчасть «#NAME#» (ID: #PRODUCT_ID#) закончилась на складе (остаток 0). Автоматически создана и выполнена заявка на закупку №#REQUEST_ID# на 10 единиц.';

// Страница настроек модуля (options.php)
$MESS['OTUS_AS_OPT_BATCH_LIMIT'] = 'Размер пакета товаров за один запуск агента (от 1 до 50):';
$MESS['OTUS_AS_OPT_SERVICE_URL'] = 'URL внешнего сервиса остатков (random.org):';
$MESS['OTUS_AS_OPT_CURSOR_POS'] = 'Текущая позиция курсора очереди (последний проверенный ID запчасти):';
$MESS['OTUS_AS_OPT_RESET_CURSOR'] = 'Сбросить курсор в начало';
$MESS['OTUS_AS_OPT_SAVE'] = 'Сохранить настройки';
$MESS['OTUS_AS_OPT_SAVED'] = 'Настройки модуля успешно сохранены.';
$MESS['OTUS_AS_OPT_CURSOR_RESET_DONE'] = 'Курсор очереди синхронизации сброшен в начало (ID = 0).';
$MESS['OTUS_AS_ERR_BATCH_RANGE'] = 'Размер пакета товаров должен быть целым числом в диапазоне от 1 до 50.';
$MESS['OTUS_AS_OPT_ERR_BATCH_RANGE'] = 'Ошибка сохранения: укажите целое число от 1 до 50 для размера пакета.';
$MESS['OTUS_AS_OPT_SCOPE_MODE'] = 'Область синхронизации товаров:';
$MESS['OTUS_AS_OPT_SCOPE_ALL'] = 'Весь торговый каталог (все разделы и товары)';
$MESS['OTUS_AS_OPT_SCOPE_SECTION'] = 'Выбранный раздел (включая все вложенные уровни)';
$MESS['OTUS_AS_OPT_TARGET_SECTION'] = 'Целевой раздел каталога:';
$MESS['OTUS_AS_OPT_NO_SECTIONS'] = 'Разделы в каталоге не найдены';
$MESS['OTUS_AS_WARN_NO_PRODUCTS'] = 'В выбранной области каталога активные товары не найдены. Синхронизация не выполнена.';
$MESS['OTUS_AS_OPT_AGENT_STATUS'] = 'Расписание агента на хитах:';
$MESS['OTUS_AS_OPT_AGENT_NEXT_TOMORROW'] = 'Время запуска агента на следующий день:';
$MESS['OTUS_AS_OPT_AGENT_SHIFT_BTN'] = 'Перенести запуск на завтра';
$MESS['OTUS_AS_OPT_AGENT_SHIFT_DONE'] = 'Следующий запуск агента перенесен на завтра (#DATETIME#).';
$MESS['OTUS_AS_OPT_AGENT_NOT_FOUND'] = 'Агент синхронизации не найден в системе (переустановите модуль).';
$MESS['OTUS_AS_OPT_TAB_NAME'] = 'Настройки';
$MESS['OTUS_AS_OPT_TAB_TITLE'] = 'Настройка параметров модуля автосервиса';
$MESS['OTUS_AS_OPT_HEADING_SYNC'] = 'Параметры синхронизации остатков и расписания агента';
$MESS['OTUS_AS_OPT_RESTORE_DEFAULTS'] = 'По умолчанию';
$MESS['OTUS_AS_OPT_RESTORE_DONE'] = 'Настройки модуля восстановлены по умолчанию.';
$MESS['OTUS_AS_OPT_PACKET_DELAY'] = 'Пауза между пакетами товаров (в секундах, 0 — без паузы):';
$MESS['OTUS_AS_OPT_ERR_PACKET_DELAY'] = 'Ошибка сохранения: пауза между пакетами должна быть целым неотрицательным числом (в секундах, например 0, 6, 120 или 180).';
$MESS['OTUS_AS_ERR_PACKET_DELAY'] = 'Пауза между пакетами должна быть целым числом секунд >= 0.';
$MESS['OTUS_AS_ERR_HTTP_COUNT_MISMATCH'] = 'Внешний сервис вернул #ACTUAL# значений вместо запрошенных #EXPECTED# для пакета.';

// Инфоблоки-справочники гаража (install/index.php)
$MESS['OTUS_AS_IBLOCK_TYPE_LISTS_NAME'] = 'Списки';
$MESS['OTUS_AS_IBLOCK_BRANDS_NAME'] = 'Автосервис: Марки автомобилей';
$MESS['OTUS_AS_IBLOCK_MODELS_NAME'] = 'Автосервис: Модели автомобилей';
$MESS['OTUS_AS_IBLOCK_COLORS_NAME'] = 'Автосервис: Цвета автомобилей';
$MESS['OTUS_AS_IBLOCK_PROP_BRAND_NAME'] = 'Марка автомобиля';
$MESS['OTUS_AS_IBLOCK_PROP_HEX_NAME'] = 'HEX-код цвета';

// Единый валидатор автомобилей гаража (CarValidator)
$MESS['OTUS_AS_VAL_CAR_NOT_FOUND'] = 'Редактируемый автомобиль не найден в базе данных.';
$MESS['OTUS_AS_VAL_REQ_CONTACT'] = 'Не указан владелец автомобиля (Контакт CRM).';
$MESS['OTUS_AS_VAL_REQ_BRAND'] = 'Не указана марка автомобиля.';
$MESS['OTUS_AS_VAL_REQ_MODEL'] = 'Не указана модель автомобиля.';
$MESS['OTUS_AS_VAL_REQ_COLOR'] = 'Не указан цвет автомобиля.';
$MESS['OTUS_AS_VAL_REQ_YEAR'] = 'Не указан год выпуска автомобиля.';
$MESS['OTUS_AS_VAL_REQ_PLATE'] = 'Не указан государственный регистрационный номер.';
$MESS['OTUS_AS_VAL_REQ_MILEAGE'] = 'Не указан пробег автомобиля.';
$MESS['OTUS_AS_VAL_CONTACT_NOT_EXISTS'] = 'Клиент (Контакт CRM с ID=#ID#) не найден в системе.';
$MESS['OTUS_AS_VAL_INVALID_BRAND'] = 'Указанная марка автомобиля отсутствует в справочнике.';
$MESS['OTUS_AS_VAL_INVALID_COLOR'] = 'Указанный цвет автомобиля отсутствует в справочнике.';
$MESS['OTUS_AS_VAL_INVALID_MODEL'] = 'Указанная модель автомобиля отсутствует в справочнике.';
$MESS['OTUS_AS_VAL_MODEL_BRAND_MISMATCH'] = 'Выбранная модель автомобиля не относится к указанной марке.';
$MESS['OTUS_AS_VAL_YEAR_RANGE'] = 'Год выпуска автомобиля должен быть целым числом в диапазоне от #MIN# до #MAX#.';
$MESS['OTUS_AS_VAL_MILEAGE_RANGE'] = 'Пробег автомобиля должен быть целым числом от #MIN# до #MAX# км.';
$MESS['OTUS_AS_VAL_MILEAGE_DECREASE'] = 'Новый пробег (#NEW# км) не может быть меньше ранее зафиксированного (#OLD# км).';
$MESS['OTUS_AS_VAL_PLATE_FORMAT'] = 'Некорректный формат гос. номера «#PLATE#». Ожидается стандартный формат (например, А123ВС777).';
$MESS['OTUS_AS_VAL_PLATE_DUPLICATE'] = 'Автомобиль с гос. номером «#PLATE#» уже зарегистрирован в гараже.';
$MESS['OTUS_AS_VAL_VIN_REQUIRED'] = 'Указание VIN-номера является обязательным.';
$MESS['OTUS_AS_VAL_VIN_FORMAT'] = 'Некорректный VIN-номер «#VIN#». Требуется ровно 17 латинских символов или цифр (кроме букв I, O, Q).';
$MESS['OTUS_AS_VAL_VIN_DUPLICATE'] = 'Автомобиль с VIN-номером «#VIN#» уже зарегистрирован в гараже.';

// Настройка обязательности авто в админке (options.php)
$MESS['OTUS_AS_OPT_HEADING_CRM'] = 'Настройки CRM и заказ-нарядов';
$MESS['OTUS_AS_OPT_REQUIRE_CAR'] = 'Обязательно указывать автомобиль в сделках воронки «Сервисное обслуживание»:';

// Пользовательское поле автомобиля в сделке (install/index.php и CarUserFieldType)
$MESS['OTUS_AS_UF_DEAL_CAR_LABEL'] = 'Автомобиль (Гараж)';
$MESS['OTUS_AS_UF_CAR_DESCRIPTION'] = 'Автомобиль клиента из гаража (OTUS Автосервис)';
$MESS['OTUS_AS_UF_CAR_NOT_SELECTED'] = 'Автомобиль не выбран';
$MESS['OTUS_AS_UF_CAR_CHOOSE'] = '— Выберите автомобиль из гаража —';
$MESS['OTUS_AS_UF_CAR_DELETED'] = 'Автомобиль ID=#ID# (удален из гаража)';

// Контроль дублей заказ-нарядов и владельца (DealDuplicateGuard)
$MESS['OTUS_AS_GUARD_ERR_CAR_REQUIRED'] = 'Для создания или сохранения заказ-наряда в воронке «Сервисное обслуживание» необходимо выбрать автомобиль.';
$MESS['OTUS_AS_GUARD_ERR_CAR_NOT_FOUND'] = 'Выбранный автомобиль (ID=#ID#) не найден в базе данных «Гараж».';
$MESS['OTUS_AS_GUARD_ERR_OWNER_MISMATCH'] = 'Выбранный автомобиль принадлежит другому клиенту. Укажите машину выбранного контакта или смените клиента в сделке.';
$MESS['OTUS_AS_GUARD_ERR_DUPLICATE_DEAL'] = 'По автомобилю #CAR# уже открыт активный заказ-наряд ##DEAL_ID# («#DEAL_TITLE#»). Создание новой сделки запрещено до закрытия предыдущей.';
$MESS['OTUS_AS_GUARD_NOTIFY_DUPLICATE'] = 'Заблокирована попытка создать дублирующий заказ-наряд по автомобилю #CAR#. В работе уже находится сделка #DEAL_LINK#.';

// Настройка владельца входящих REST-вебхуков (options.php)
$MESS['OTUS_AS_OPT_WEBHOOK_OWNER_MODE'] = 'Владелец создаваемых REST-вебхуков:';
$MESS['OTUS_AS_OPT_OWNER_TEACHER'] = '2 — Преподаватель (проверяющий администратор)';
$MESS['OTUS_AS_OPT_OWNER_DEVELOPER'] = '1 — Разработчик (USER_ID = 1)';

// Название скоупа и сообщения об ошибках REST API (GarageRestService)
$MESS['REST_SCOPE_OTUS.AUTOSERVICE'] = 'Автосервис (OTUS): управление гаражом и заказ-нарядами';
$MESS['OTUS_AS_REST_ERR_UNAUTHORIZED'] = 'Доступ запрещен: требуется авторизация по действующему вебхуку или токену.';
$MESS['OTUS_AS_REST_ERR_TABLE_MISSING'] = 'Системная ошибка: таблица автомобилей (b_otus_autoservice_car) не найдена. Переустановите модуль.';
$MESS['OTUS_AS_REST_ERR_EMPTY_FIELDS'] = 'Ошибка параметров: обязательный массив FIELDS не передан или пуст.';
$MESS['OTUS_AS_REST_ERR_EMPTY_ID'] = 'Ошибка параметров: не указан обязательный идентификатор записи ID.';
$MESS['OTUS_AS_REST_ERR_SEARCH_CRITERIA'] = 'Ошибка параметров: укажите ID, LICENSE_PLATE (гос. номер) или VIN для поиска автомобиля.';
$MESS['OTUS_AS_REST_ERR_CAR_NOT_FOUND'] = 'Автомобиль по заданным параметрам не найден в базе данных «Гараж».';
$MESS['OTUS_AS_REST_ERR_DELETE_HAS_ACTIVE_DEALS'] = 'Невозможно удалить автомобиль ID=#ID#: по нему открыт активный заказ-наряд ##DEAL_ID#.';
$MESS['OTUS_AS_REST_ERR_DELETE_FAILED'] = 'Не удалось удалить автомобиль ID=#ID#: #ERROR#';

// Вкладка «Гараж» в карточке контакта, компонент main.ui.grid и AJAX-контроллер
$MESS['OTUS_AS_TAB_GARAGE_NAME'] = 'Гараж';
$MESS['OTUS_AS_TAB_GARAGE_LOADING'] = 'Загрузка списка автомобилей...';
$MESS['OTUS_AS_AJAX_ERR_ACCESS_DENIED'] = 'Доступ запрещен: у вашей роли нет прав на работу с «Гаражом» клиентов.';
$MESS['OTUS_AS_AJAX_ERR_INVALID_CONTACT'] = 'Некорректный идентификатор клиента (Контакт CRM).';

$MESS['OTUS_AS_JS_BTN_ADD_CAR'] = 'Добавить автомобиль';
$MESS['OTUS_AS_JS_CHOOSE_OPTION'] = '— Выберите значение —';
$MESS['OTUS_AS_JS_COL_CAR'] = 'Марка и модель';
$MESS['OTUS_AS_JS_COL_PLATE'] = 'Гос. номер';
$MESS['OTUS_AS_JS_COL_COLOR'] = 'Цвет';
$MESS['OTUS_AS_JS_COL_YEAR'] = 'Год выпуска';
$MESS['OTUS_AS_JS_COL_MILEAGE'] = 'Пробег';
$MESS['OTUS_AS_JS_COL_VIN'] = 'VIN-номер';
$MESS['OTUS_AS_JS_COL_STATUS'] = 'Статус в сервисе';
$MESS['OTUS_AS_JS_STATUS_IN_REPAIR'] = 'В ремонте';
$MESS['OTUS_AS_JS_STATUS_FREE'] = 'Свободен';

$MESS['OTUS_AS_JS_BTN_VIEW'] = 'Просмотр';
$MESS['OTUS_AS_JS_BTN_HISTORY'] = 'История заказ-нарядов';
$MESS['OTUS_AS_JS_BTN_NEW_DEAL'] = 'Создать заказ-наряд';
$MESS['OTUS_AS_JS_BTN_EDIT'] = 'Редактировать';
$MESS['OTUS_AS_JS_BTN_DELETE'] = 'Удалить';

$MESS['OTUS_AS_JS_MODAL_ADD_TITLE'] = 'Добавление автомобиля в гараж';
$MESS['OTUS_AS_JS_MODAL_EDIT_TITLE'] = 'Редактирование автомобиля';
$MESS['OTUS_AS_JS_FIELD_BRAND'] = 'Марка автомобиля';
$MESS['OTUS_AS_JS_FIELD_MODEL'] = 'Модель автомобиля';
$MESS['OTUS_AS_JS_FIELD_COLOR'] = 'Цвет кузова';
$MESS['OTUS_AS_JS_FIELD_YEAR'] = 'Год выпуска';
$MESS['OTUS_AS_JS_FIELD_PLATE'] = 'Государственный номер';
$MESS['OTUS_AS_JS_FIELD_MILEAGE'] = 'Текущий пробег (км)';
$MESS['OTUS_AS_JS_FIELD_VIN'] = 'VIN-код (17 символов, необязательно)';
$MESS['OTUS_AS_JS_BTN_SAVE'] = 'Сохранить';
$MESS['OTUS_AS_JS_BTN_CANCEL'] = 'Отмена';

$MESS['OTUS_AS_JS_CONFIRM_DELETE_TITLE'] = 'Удаление автомобиля';
$MESS['OTUS_AS_JS_CONFIRM_DELETE'] = 'Вы действительно хотите удалить этот автомобиль из гаража клиента?';

$MESS['OTUS_AS_JS_HISTORY_TITLE'] = 'Информация об автомобиле и история заказ-нарядов по автомобилю';
$MESS['OTUS_AS_JS_CAR_INFO_SECTION'] = 'Характеристики автомобиля';
$MESS['OTUS_AS_JS_CAR_DEALS_SECTION'] = 'История обращений (заказ-наряды)';
$MESS['OTUS_AS_JS_HISTORY_EMPTY'] = 'По данному автомобилю пока не зарегистрировано ни одного заказ-наряда.';
$MESS['OTUS_AS_JS_HIST_COL_DEAL'] = 'Заказ-наряд (Сделка)';
$MESS['OTUS_AS_JS_HIST_COL_DATE'] = 'Дата обращения';
$MESS['OTUS_AS_JS_HIST_COL_STAGE'] = 'Стадия';
$MESS['OTUS_AS_JS_HIST_COL_SUM'] = 'Сумма';
$MESS['OTUS_AS_JS_HIST_COL_ASSIGNED'] = 'Ответственный';
$MESS['OTUS_AS_JS_HIST_COL_PRODUCTS'] = 'Список запчастей';
$MESS['OTUS_AS_JS_HIST_PRODUCTS_EMPTY'] = 'Запчасти не указаны';
$MESS['OTUS_AS_JS_BTN_CLOSE'] = 'Закрыть';
