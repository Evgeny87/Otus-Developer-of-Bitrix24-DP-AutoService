<?php

namespace Otus\Autoservice\UserField;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\UserField\Types\BaseType;
use Otus\Autoservice\Model\CarTable;

Loc::loadMessages(__FILE__);

/**
 * Кастомный тип пользовательского поля для привязки автомобиля из «Гаража» к сделке CRM.
 */
class CarUserFieldType extends BaseType
{
    public const USER_TYPE_ID = 'otus_garage_car';

    /**
     * Возвращает описание пользовательского типа для регистрации в событии OnUserTypeBuildList.
     *
     * @return array<string, mixed>
     */
    public static function getUserTypeDescription(): array
    {
        return array(
            'USER_TYPE_ID' => self::USER_TYPE_ID,
            'CLASS_NAME' => __CLASS__,
            'DESCRIPTION' => Loc::getMessage('OTUS_AS_UF_CAR_DESCRIPTION'),
            'BASE_TYPE' => \CUserTypeManager::BASE_TYPE_INT,
            'EDIT_CALLBACK' => array(__CLASS__, 'getPublicEdit'),
            'VIEW_CALLBACK' => array(__CLASS__, 'getPublicView'),
        );
    }

    /**
     * Возвращает описание колонки в базе данных для хранения ID автомобиля.
     *
     * @return string
     */
    public static function getDbColumnType(): string
    {
        return 'int(18)';
    }

    /**
     * Подготавливает значение поля перед сохранением в базу данных.
     *
     * @param array<string, mixed> $userField Настройки пользовательского поля.
     * @param mixed $value Входное значение.
     * @return int|null
     */
    public static function onBeforeSave(array $userField, $value): ?int
    {
        $carId = (int)$value;
        return ($carId > 0) ? $carId : null;
    }

    /**
     * Штатная валидация пользовательского поля перед сохранением сущности CRM (создание, редактирование, копирование).
     *
     * @param array<string, mixed> $userField Настройки пользовательского поля.
     * @param mixed $value Введённое значение ID автомобиля.
     * @return array<int, array<string, string>>
     */
    public static function checkFields(array $userField, $value): array
    {
        $errors = array();
        if (!\Bitrix\Main\Loader::includeModule('otus.autoservice')) {
            return $errors;
        }

        $dealId = (int)($userField['ENTITY_VALUE_ID'] ?? $userField['VALUE_ID'] ?? 0);
        $carId = (int)$value;

        $errorMessage = \Otus\Autoservice\Event\DealDuplicateGuard::checkCarForUserField($carId, $dealId);
        if ($errorMessage !== null && $errorMessage !== '') {
            $errors[] = array(
                'id' => (string)($userField['FIELD_NAME'] ?? 'UF_CRM_OTUS_CAR_ID'),
                'text' => $errorMessage,
            );
        }

        return $errors;
    }

    /**
     * Возвращает относительный путь к шаблону компонента гаража.
     *
     * @return string
     */
    private static function getGarageTemplateRelDir(): string
    {
        $docRoot = \Bitrix\Main\Application::getDocumentRoot();
        $relDir = '/local/components/otus/autoservice.garage/templates/.default';
        if (!is_dir($docRoot . $relDir)) {
            $relDir = '/local/modules/otus.autoservice/install/components/otus/autoservice.garage/templates/.default';
        }
        return $relDir;
    }

    /**
     * Собирает все языковые фразы для JS-попапа автомобиля из главного языкового файла модуля.
     *
     * @return array<string, string>
     */
    private static function collectGarageMessages(): array
    {
        $docRoot = \Bitrix\Main\Application::getDocumentRoot();
        $moduleLangTarget = $docRoot . '/local/modules/otus.autoservice/install/index.php';
        $allMessages = file_exists($moduleLangTarget) ? Loc::loadLanguageFile($moduleLangTarget) : array();
        if (!is_array($allMessages)) {
            return array();
        }

        $jsMessages = array();
        foreach ($allMessages as $key => $val) {
            if (strpos((string)$key, 'OTUS_AS_JS_') === 0) {
                $jsMessages[(string)$key] = (string)$val;
            }
        }
        if (isset($allMessages['OTUS_AS_TAB_GARAGE_LOADING'])) {
            $jsMessages['OTUS_AS_JS_LOADING'] = (string)$allMessages['OTUS_AS_TAB_GARAGE_LOADING'];
        }

        return $jsMessages;
    }

    /**
     * Подключает единый JS, CSS и языковые фразы просмотра карточки автомобиля из шаблона компонента гаража.
     *
     * @return void
     */
    private static function ensureGarageViewerAssets(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;

        \CJSCore::Init(array('popup', 'ajax'));
        \Bitrix\Main\UI\Extension::load(array('ui.buttons', 'ui.alerts'));

        $docRoot = \Bitrix\Main\Application::getDocumentRoot();
        $relDir = self::getGarageTemplateRelDir();
        $asset = \Bitrix\Main\Page\Asset::getInstance();

        if (file_exists($docRoot . $relDir . '/style.css')) {
            $asset->addCss($relDir . '/style.css');
        }
        if (file_exists($docRoot . $relDir . '/script.js')) {
            $asset->addJs($relDir . '/script.js');
        }

        $messages = self::collectGarageMessages();
        if (!empty($messages)) {
            $asset->addString(
                '<script>BX.message(' . \Bitrix\Main\Web\Json::encode($messages) . ');</script>',
                true
            );
        }
    }

    /**
     * Рендерит единую кликабельную ссылку автомобиля с автоинициализацией JS/CSS при AJAX-перерисовке грида или канбана.
     *
     * @param int $carId ID автомобиля.
     * @return string
     */
    private static function renderCarLinkHtml(int $carId): string
    {
        self::ensureGarageViewerAssets();

        $label = self::formatCarLabel($carId);
        $relDir = self::getGarageTemplateRelDir();
        $messagesJson = \Bitrix\Main\Web\Json::encode(self::collectGarageMessages());

        $bootScript = '';
        if (!defined('OTUS_GARAGE_VIEWER_BOOT_EMITTED')) {
            define('OTUS_GARAGE_VIEWER_BOOT_EMITTED', true);
            $bootScript = '<script>(function(){'
                . 'if(window.BX&&BX.message){BX.message(' . $messagesJson . ');}'
                . 'if(!document.querySelector("link[href*=\'autoservice.garage/templates/.default/style.css\']")){'
                . 'var l=document.createElement("link");l.rel="stylesheet";l.href="' . $relDir . '/style.css";document.head.appendChild(l);'
                . '}'
                . 'if(!(window.BX&&BX.Otus&&BX.Otus.Autoservice&&BX.Otus.Autoservice.Garage)&&!document.querySelector("script[src*=\'autoservice.garage/templates/.default/script.js\']")){'
                . 'var s=document.createElement("script");s.src="' . $relDir . '/script.js";document.head.appendChild(s);'
                . '}'
                . '})();</script>';
        }

        return $bootScript . '<a href="javascript:void(0);" '
            . 'data-otus-car-view="' . $carId . '" '
            . 'title="Открыть карточку автомобиля и историю ремонтов" '
            . 'style="color:#2066b0;text-decoration:none;border-bottom:1px dashed #2066b0;cursor:pointer;">'
            . htmlspecialcharsbx($label)
            . '</a>';
    }

    /**
     * Формирует HTML для просмотра значения в публичной части, списке, канбане и карточке CRM.
     *
     * @param array<string, mixed> $userField Настройки поля.
     * @param array<string, mixed> $additionalParameters Дополнительные параметры.
     * @return string
     */
    public static function getPublicView(array $userField, ?array $additionalParameters = array()): string
    {
        $additionalParameters = $additionalParameters ?? array();
        $carId = (int)($additionalParameters['VALUE'] ?? $userField['VALUE'] ?? 0);
        if ($carId <= 0) {
            return '<span style="color:#888;">' . htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_UF_CAR_NOT_SELECTED')) . '</span>';
        }

        return self::renderCarLinkHtml($carId);
    }

    /**
     * Формирует HTML для редактирования значения в карточке сделки CRM.
     *
     * @param array<string, mixed> $userField Настройки поля.
     * @param array<string, mixed> $additionalParameters Дополнительные параметры.
     * @return string
     */
    public static function getPublicEdit(array $userField, ?array $additionalParameters = array()): string
    {
        \Bitrix\Main\UI\Extension::load(array('ajax'));

        $additionalParameters = $additionalParameters ?? array();
        $fieldName = (string)($additionalParameters['NAME'] ?? $userField['FIELD_NAME'] ?? 'UF_CRM_OTUS_CAR_ID');
        $currentValue = (int)($additionalParameters['VALUE'] ?? $userField['VALUE'] ?? 0);

        $refParams = array();
        if (!empty($_SERVER['HTTP_REFERER'])) {
            $refQuery = (string)parse_url((string)$_SERVER['HTTP_REFERER'], PHP_URL_QUERY);
            if ($refQuery !== '') {
                parse_str($refQuery, $refParams);
            }
        }

        if ($currentValue <= 0) {
            if (!empty($_REQUEST['UF_CRM_OTUS_CAR_ID'])) {
                $currentValue = (int)$_REQUEST['UF_CRM_OTUS_CAR_ID'];
            } elseif (!empty($refParams['UF_CRM_OTUS_CAR_ID'])) {
                $currentValue = (int)$refParams['UF_CRM_OTUS_CAR_ID'];
            }
        }

        $initialContactIds = array();
        if (!empty($_REQUEST['contact_id'])) {
            $initialContactIds[] = (int)$_REQUEST['contact_id'];
        } elseif (!empty($_REQUEST['CONTACT_ID'])) {
            if (is_array($_REQUEST['CONTACT_ID'])) {
                $initialContactIds = array_map('intval', $_REQUEST['CONTACT_ID']);
            } else {
                $initialContactIds[] = (int)$_REQUEST['CONTACT_ID'];
            }
        } elseif (!empty($refParams['contact_id'])) {
            $initialContactIds[] = (int)$refParams['contact_id'];
        }

        $carsData = self::getCarsStructuredList($initialContactIds);
        $selectedLabel = '';
        foreach ($carsData as $carItem) {
            if ((int)$carItem['ID'] === $currentValue) {
                $selectedLabel = (string)$carItem['LABEL'];
                break;
            }
        }

        $uid = 'otus_car_uf_' . substr(md5($fieldName . mt_rand()), 0, 8);
        $carsJson = \Bitrix\Main\Web\Json::encode($carsData);

        $html = '<div id="' . $uid . '" style="position:relative;width:100%;max-width:520px;font-family:inherit;">';
        $html .= '<input type="hidden" name="' . htmlspecialcharsbx($fieldName) . '" id="' . $uid . '_val" value="' . ($currentValue > 0 ? $currentValue : '') . '">';
        $html .= '<div style="display:flex;align-items:center;gap:6px;">';
        $html .= '<input type="text" id="' . $uid . '_input" autocomplete="off" '
            . 'value="' . htmlspecialcharsbx($selectedLabel) . '" '
            . 'placeholder="Поиск по гос. номеру, VIN, марке или клиенту..." '
            . 'style="width:100%;height:36px;padding:0 12px;border:1px solid #c6cdd3;border-radius:4px;font-size:13px;background:#fff;">';
        $html .= '<button type="button" id="' . $uid . '_clear" title="Очистить" '
            . 'style="height:36px;padding:0 10px;border:1px solid #c6cdd3;border-radius:4px;background:#f8f9fa;cursor:pointer;color:#525c69;">×</button>';
        $html .= '</div>';

        $html .= '<div id="' . $uid . '_dropdown" style="display:none;position:absolute;left:0;right:0;top:40px;max-height:260px;overflow-y:auto;background:#fff;border:1px solid #c6cdd3;border-radius:4px;box-shadow:0 6px 18px rgba(0,0,0,.12);z-index:9999;"></div>';

        $html .= '<script>
            (function() {
                var root = document.getElementById("' . $uid . '");
                var hiddenVal = document.getElementById("' . $uid . '_val");
                var searchInput = document.getElementById("' . $uid . '_input");
                var clearBtn = document.getElementById("' . $uid . '_clear");
                var dropdown = document.getElementById("' . $uid . '_dropdown");
                if (!root || !hiddenVal || !searchInput || !dropdown) return;

                var cars = ' . $carsJson . ';
                var lastContactsKey = "";

                if (!hiddenVal.value && window.location && window.location.search) {
                    var urlParams = new URLSearchParams(window.location.search);
                    var urlCarId = parseInt(urlParams.get("UF_CRM_OTUS_CAR_ID") || "0", 10);
                    if (urlCarId > 0) {
                        for (var uIdx = 0; uIdx < cars.length; uIdx++) {
                            if (parseInt(cars[uIdx].ID, 10) === urlCarId) {
                                hiddenVal.value = cars[uIdx].ID;
                                searchInput.value = cars[uIdx].LABEL;
                                break;
                            }
                        }
                    }
                }

                function collectDealContactIds() {
                    var ids = [];
                    function pushId(raw) {
                        var v = parseInt(raw, 10);
                        if (v > 0 && ids.indexOf(v) === -1) {
                            ids.push(v);
                        }
                    }

                    // 1. Читаем актуальный список выбранных контактов из контрола CLIENT (_contactInfos._items)
                    if (window.BX && BX.Crm && BX.Crm.EntityEditor) {
                        var editor = BX.Crm.EntityEditor.getDefault ? BX.Crm.EntityEditor.getDefault() : null;
                        if (editor && editor.getControlById) {
                            var clientCtrl = editor.getControlById("CLIENT");
                            if (clientCtrl && clientCtrl._contactInfos && Array.isArray(clientCtrl._contactInfos._items)) {
                                clientCtrl._contactInfos._items.forEach(function(it) {
                                    if (it && it._settings && it._settings.id) {
                                        pushId(it._settings.id);
                                    }
                                });
                            }
                        }
                        if (ids.length === 0 && editor && editor.getModel) {
                            var model = editor.getModel();
                            if (model && model.getField) {
                                var cIds = model.getField("CONTACT_IDS");
                                if (Array.isArray(cIds)) cIds.forEach(pushId);
                                pushId(model.getField("CONTACT_ID"));
                            }
                        }
                    }

                    // 2. Резервный сбор из ссылок карточек контактов в DOM
                    if (ids.length === 0) {
                        var links = document.querySelectorAll("a[href*=\'/crm/contact/details/\']");
                        for (var k = 0; k < links.length; k++) {
                            var href = links[k].getAttribute("href") || "";
                            var parts = href.split("/crm/contact/details/");
                            if (parts.length > 1) {
                                pushId(parts);
                            }
                        }
                    }

                    return ids;
                }

                function renderDropdown(filterText) {
                    var q = (filterText || "").trim().toLowerCase();
                    dropdown.innerHTML = "";
                    var count = 0;
                    var hasClientHeader = false;
                    var hasOtherHeader = false;

                    for (var i = 0; i < cars.length; i++) {
                        var car = cars[i];
                        if (q !== "" && car.SEARCH_INDEX.indexOf(q) === -1) {
                            continue;
                        }
                        if (car.IS_CLIENT_CAR && !hasClientHeader) {
                            hasClientHeader = true;
                            var h1 = document.createElement("div");
                            h1.textContent = "★ Автомобили выбранного клиента";
                            h1.style.cssText = "padding:6px 12px;font-size:11px;font-weight:700;color:#1f7a3e;background:#eef9f1;border-bottom:1px solid #d7eedd;";
                            dropdown.appendChild(h1);
                        } else if (!car.IS_CLIENT_CAR && hasClientHeader && !hasOtherHeader) {
                            hasOtherHeader = true;
                            var h2 = document.createElement("div");
                            h2.textContent = "Остальные автомобили автосервиса";
                            h2.style.cssText = "padding:6px 12px;font-size:11px;font-weight:600;color:#6a737f;background:#f5f7f8;border-top:1px solid #e6e9ec;border-bottom:1px solid #e6e9ec;";
                            dropdown.appendChild(h2);
                        }

                        var row = document.createElement("div");
                        row.style.cssText = "padding:8px 12px;cursor:pointer;font-size:13px;border-bottom:1px solid #f0f2f4;"
                            + (car.IS_CLIENT_CAR ? "font-weight:700;color:#111827;" : "font-weight:400;color:#333;")
                            + (String(car.ID) === String(hiddenVal.value) ? "background:#e8f4fd;" : "");
                        row.textContent = car.LABEL + (car.VIN ? " [VIN: " + car.VIN + "]" : "");

                        (function(selectedCar) {
                            row.addEventListener("mousedown", function(e) {
                                e.preventDefault();
                                hiddenVal.value = selectedCar.ID;
                                searchInput.value = selectedCar.LABEL;
                                dropdown.style.display = "none";
                                hiddenVal.dispatchEvent(new Event("change", { bubbles: true }));
                            });
                        })(car);

                        dropdown.appendChild(row);
                        count++;
                    }

                    if (count === 0) {
                        var empty = document.createElement("div");
                        empty.textContent = "Автомобили не найдены";
                        empty.style.cssText = "padding:10px 12px;font-size:13px;color:#828b95;";
                        dropdown.appendChild(empty);
                    }
                    dropdown.style.display = "block";
                }

                function refreshCarsByContacts(force, redrawAlways) {
                    var ids = collectDealContactIds();
                    var key = ids.slice().sort().join(",");

                    if (!force && key === lastContactsKey) {
                        if (redrawAlways) {
                            renderDropdown(searchInput.value);
                        }
                        return;
                    }
                    lastContactsKey = key;

                    if (window.BX && BX.ajax && BX.ajax.runAction) {
                        BX.ajax.runAction("otus:autoservice.GarageController.getCarsForDealSelector", {
                            data: { contactIds: ids }
                        }).then(function(response) {
                            if (response && response.data && Array.isArray(response.data.CARS)) {
                                cars = response.data.CARS;
                                if (redrawAlways || dropdown.style.display === "block") {
                                    renderDropdown(searchInput.value);
                                }
                            }
                        });
                    }
                }

                searchInput.addEventListener("focus", function() {
                    renderDropdown("");
                    refreshCarsByContacts(true, true);
                });

                searchInput.addEventListener("click", function() {
                    refreshCarsByContacts(true, true);
                });

                searchInput.addEventListener("input", function() {
                    if (this.value.trim() === "") {
                        hiddenVal.value = "";
                    }
                    renderDropdown(this.value);
                });

                searchInput.addEventListener("blur", function() {
                    setTimeout(function() {
                        dropdown.style.display = "none";
                    }, 180);
                });

                if (clearBtn) {
                    clearBtn.addEventListener("click", function() {
                        hiddenVal.value = "";
                        searchInput.value = "";
                        hiddenVal.dispatchEvent(new Event("change", { bubbles: true }));
                        renderDropdown("");
                        searchInput.focus();
                    });
                }

                if (window.BX && BX.addCustomEvent) {
                    BX.addCustomEvent("BX.Crm.EntityEditor:onControlChange", function() {
                        setTimeout(function() {
                            refreshCarsByContacts(true, dropdown.style.display === "block");
                        }, 150);
                    });
                }

                document.addEventListener("click", function(e) {
                    if (root && root.contains(e.target)) {
                        return;
                    }
                    setTimeout(function() {
                        refreshCarsByContacts(false, false);
                    }, 300);
                });
                setTimeout(function() {
                    refreshCarsByContacts(true);
                }, 400);

                if (!window._otusDuplicateSliderWatcherBound && window.BX && BX.addCustomEvent) {
                    window._otusDuplicateSliderWatcherBound = true;
                    BX.addCustomEvent("onAjaxSuccess", function(data) {
                        var rawText = "";
                        if (typeof data === "string") {
                            rawText = data;
                        } else if (data && typeof data === "object") {
                            try { rawText = JSON.stringify(data); } catch (e) {}
                        }
                        if (rawText.indexOf("[OTUS_DUPLICATE_BLOCKED]") !== -1) {
                            var match = rawText.match(/\[OTUS_DUPLICATE_BLOCKED\]\s*([^"\\<]+)/);
                            var cleanMsg = match ? match[1].trim() : "Сохранение заказ-наряда заблокировано. Подробности в колокольчике.";

                            var topBx = (window.top && window.top.BX) ? window.top.BX : window.BX;
                            if (topBx && topBx.UI && topBx.UI.Notification && topBx.UI.Notification.Center) {
                                topBx.UI.Notification.Center.notify({
                                    content: cleanMsg,
                                    autoHideDelay: 6000
                                });
                            }

                            if (topBx && topBx.SidePanel && topBx.SidePanel.Instance) {
                                var slider = topBx.SidePanel.Instance.getTopSlider();
                                if (slider) {
                                    slider.close(false);
                                }
                            }

                            if (topBx && topBx.Main && topBx.Main.gridManager) {
                                var grids = topBx.Main.gridManager.data || [];
                                for (var g = 0; g < grids.length; g++) {
                                    if (grids[g] && grids[g].instance && typeof grids[g].instance.reload === "function") {
                                        grids[g].instance.reload();
                                    }
                                }
                            }
                            if (topBx && topBx.onCustomEvent) {
                                topBx.onCustomEvent("onCrmEntityUpdate", [{ entityTypeName: "DEAL" }]);
                            }
                        }
                    });
                }
            })();
        </script>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Формирует HTML для редактирования значения в административной части.
     *
     * @param array<string, mixed> $userField Настройки поля.
     * @param array<string, mixed> $htmlControl Параметры контрола.
     * @return string
     */
    public static function getEditFormHtml(array $userField, ?array $additionalParameters): string
    {
        $additionalParameters = $additionalParameters ?? array();
        return self::getPublicEdit($userField, array(
            'NAME' => $additionalParameters['NAME'] ?? '',
            'VALUE' => $additionalParameters['VALUE'] ?? 0,
        ));
    }

    /**
     * Формирует HTML для отображения значения в списке административной части.
     *
     * @param array<string, mixed> $userField Настройки поля.
     * @param array<string, mixed>|null $additionalParameters Параметры контрола.
     * @return string
     */
    public static function getAdminListViewHtml(array $userField, ?array $additionalParameters): string
    {
        $additionalParameters = $additionalParameters ?? array();
        $carId = (int)($additionalParameters['VALUE'] ?? 0);
        if ($carId <= 0) {
            return '&nbsp;';
        }

        return self::renderCarLinkHtml($carId);
    }

    /**
     * Возвращает отформатированную строку представления автомобиля по его ID.
     *
     * @param int $carId ID автомобиля в таблице гаража.
     * @return string
     */
    public static function formatCarLabel(int $carId): string
    {
        $row = CarTable::getList(array(
            'select' => array(
                'ID',
                'LICENSE_PLATE',
                'YEAR',
                'BRAND_NAME' => 'BRAND.NAME',
                'MODEL_NAME' => 'MODEL.NAME',
                'CONTACT_NAME' => 'CONTACT.NAME',
                'CONTACT_LAST_NAME' => 'CONTACT.LAST_NAME',
            ),
            'filter' => array('=ID' => $carId),
            'limit' => 1,
        ))->fetch();

        if (!$row) {
            return (string)Loc::getMessage('OTUS_AS_UF_CAR_DELETED', array('#ID#' => $carId));
        }

        $owner = trim((string)$row['CONTACT_LAST_NAME'] . ' ' . (string)$row['CONTACT_NAME']);
        $label = trim((string)$row['BRAND_NAME'] . ' ' . (string)$row['MODEL_NAME'])
            . ' — ' . (string)$row['LICENSE_PLATE']
            . ' (' . (int)$row['YEAR'] . ')';

        if ($owner !== '') {
            $label .= ' [' . $owner . ']';
        }

        return $label;
    }

    /**
     * Возвращает структурированный список автомобилей с приоритетом машин выбранных контактов.
     *
     * @param array<int, int> $priorityContactIds Массив ID контактов сделки.
     * @return array<int, array<string, mixed>>
     */
    private static function getCarsStructuredList(array $priorityContactIds = array()): array
    {
        $priorityMap = array();
        foreach ($priorityContactIds as $cid) {
            $cid = (int)$cid;
            if ($cid > 0) {
                $priorityMap[$cid] = true;
            }
        }

        $res = CarTable::getList(array(
            'select' => array(
                'ID',
                'CONTACT_ID',
                'LICENSE_PLATE',
                'YEAR',
                'VIN',
                'BRAND_NAME' => 'BRAND.NAME',
                'MODEL_NAME' => 'MODEL.NAME',
                'CONTACT_NAME' => 'CONTACT.NAME',
                'CONTACT_LAST_NAME' => 'CONTACT.LAST_NAME',
            ),
            'order' => array(
                'ID' => 'DESC',
            ),
        ));

        $clientCars = array();
        $otherCars = array();

        while ($row = $res->fetch()) {
            $id = (int)$row['ID'];
            $cid = (int)$row['CONTACT_ID'];
            $owner = trim((string)$row['CONTACT_LAST_NAME'] . ' ' . (string)$row['CONTACT_NAME']);
            if ($owner === '') {
                $owner = 'Контакт #' . $cid;
            }
            $brandModel = trim((string)$row['BRAND_NAME'] . ' ' . (string)$row['MODEL_NAME']);
            $plate = (string)$row['LICENSE_PLATE'];
            $year = (int)$row['YEAR'];
            $vin = (string)($row['VIN'] ?? '');

            $label = "{$brandModel} — {$plate} ({$year}) — {$owner}";
            $isClientCar = isset($priorityMap[$cid]);

            $item = array(
                'ID' => $id,
                'CONTACT_ID' => $cid,
                'LABEL' => $label,
                'VIN' => $vin,
                'SEARCH_INDEX' => mb_strtolower("{$brandModel} {$plate} {$year} {$vin} {$owner}"),
                'IS_CLIENT_CAR' => $isClientCar,
            );

            if ($isClientCar) {
                $clientCars[] = $item;
            } else {
                $otherCars[] = $item;
            }
        }

        return array_merge($clientCars, $otherCars);
    }
}
