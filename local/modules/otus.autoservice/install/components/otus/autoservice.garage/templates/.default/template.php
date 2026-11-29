<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Localization\Loc;

/** @var array<string, mixed> $arResult */
/** @var CMain $APPLICATION */

\CJSCore::Init(array('popup', 'ajax', 'ui.buttons', 'ui.alerts', 'sidepanel'));

$jsMessages = array(
    'OTUS_AS_JS_BTN_ADD_CAR' => (string)Loc::getMessage('OTUS_AS_JS_BTN_ADD_CAR'),
    'OTUS_AS_JS_MODAL_ADD_TITLE' => (string)Loc::getMessage('OTUS_AS_JS_MODAL_ADD_TITLE'),
    'OTUS_AS_JS_MODAL_EDIT_TITLE' => (string)Loc::getMessage('OTUS_AS_JS_MODAL_EDIT_TITLE'),
    'OTUS_AS_JS_FIELD_BRAND' => (string)Loc::getMessage('OTUS_AS_JS_FIELD_BRAND'),
    'OTUS_AS_JS_FIELD_MODEL' => (string)Loc::getMessage('OTUS_AS_JS_FIELD_MODEL'),
    'OTUS_AS_JS_FIELD_COLOR' => (string)Loc::getMessage('OTUS_AS_JS_FIELD_COLOR'),
    'OTUS_AS_JS_FIELD_YEAR' => (string)Loc::getMessage('OTUS_AS_JS_FIELD_YEAR'),
    'OTUS_AS_JS_FIELD_PLATE' => (string)Loc::getMessage('OTUS_AS_JS_FIELD_PLATE'),
    'OTUS_AS_JS_FIELD_MILEAGE' => (string)Loc::getMessage('OTUS_AS_JS_FIELD_MILEAGE'),
    'OTUS_AS_JS_FIELD_VIN' => (string)Loc::getMessage('OTUS_AS_JS_FIELD_VIN'),
    'OTUS_AS_JS_BTN_SAVE' => (string)Loc::getMessage('OTUS_AS_JS_BTN_SAVE'),
    'OTUS_AS_JS_BTN_CANCEL' => (string)Loc::getMessage('OTUS_AS_JS_BTN_CANCEL'),
    'OTUS_AS_JS_CONFIRM_DELETE' => (string)Loc::getMessage('OTUS_AS_JS_CONFIRM_DELETE'),
    'OTUS_AS_JS_CONFIRM_DELETE_TITLE' => (string)Loc::getMessage('OTUS_AS_JS_CONFIRM_DELETE_TITLE'),
    'OTUS_AS_JS_BTN_EDIT' => (string)Loc::getMessage('OTUS_AS_JS_BTN_EDIT'),
    'OTUS_AS_JS_COL_PLATE' => (string)Loc::getMessage('OTUS_AS_JS_COL_PLATE'),
    'OTUS_AS_JS_COL_COLOR' => (string)Loc::getMessage('OTUS_AS_JS_COL_COLOR'),
    'OTUS_AS_JS_COL_YEAR' => (string)Loc::getMessage('OTUS_AS_JS_COL_YEAR'),
    'OTUS_AS_JS_COL_MILEAGE' => (string)Loc::getMessage('OTUS_AS_JS_COL_MILEAGE'),
    'OTUS_AS_JS_COL_VIN' => (string)Loc::getMessage('OTUS_AS_JS_COL_VIN'),
    'OTUS_AS_JS_COL_STATUS' => (string)Loc::getMessage('OTUS_AS_JS_COL_STATUS'),
    'OTUS_AS_JS_STATUS_IN_REPAIR' => (string)Loc::getMessage('OTUS_AS_JS_STATUS_IN_REPAIR'),
    'OTUS_AS_JS_STATUS_FREE' => (string)Loc::getMessage('OTUS_AS_JS_STATUS_FREE'),
    'OTUS_AS_JS_HISTORY_TITLE' => (string)Loc::getMessage('OTUS_AS_JS_HISTORY_TITLE'),
    'OTUS_AS_JS_CAR_INFO_SECTION' => (string)Loc::getMessage('OTUS_AS_JS_CAR_INFO_SECTION'),
    'OTUS_AS_JS_CAR_DEALS_SECTION' => (string)Loc::getMessage('OTUS_AS_JS_CAR_DEALS_SECTION'),
    'OTUS_AS_JS_HISTORY_EMPTY' => (string)Loc::getMessage('OTUS_AS_JS_HISTORY_EMPTY'),
    'OTUS_AS_JS_HIST_COL_DEAL' => (string)Loc::getMessage('OTUS_AS_JS_HIST_COL_DEAL'),
    'OTUS_AS_JS_HIST_COL_DATE' => (string)Loc::getMessage('OTUS_AS_JS_HIST_COL_DATE'),
    'OTUS_AS_JS_HIST_COL_STAGE' => (string)Loc::getMessage('OTUS_AS_JS_HIST_COL_STAGE'),
    'OTUS_AS_JS_HIST_COL_SUM' => (string)Loc::getMessage('OTUS_AS_JS_HIST_COL_SUM'),
    'OTUS_AS_JS_HIST_COL_ASSIGNED' => (string)Loc::getMessage('OTUS_AS_JS_HIST_COL_ASSIGNED'),
    'OTUS_AS_JS_HIST_COL_PRODUCTS' => (string)Loc::getMessage('OTUS_AS_JS_HIST_COL_PRODUCTS'),
    'OTUS_AS_JS_HIST_PRODUCTS_EMPTY' => (string)Loc::getMessage('OTUS_AS_JS_HIST_PRODUCTS_EMPTY'),
    'OTUS_AS_JS_BTN_NEW_DEAL' => (string)Loc::getMessage('OTUS_AS_JS_BTN_NEW_DEAL'),
    'OTUS_AS_JS_BTN_CLOSE' => (string)Loc::getMessage('OTUS_AS_JS_BTN_CLOSE'),
    'OTUS_AS_JS_CHOOSE_OPTION' => (string)Loc::getMessage('OTUS_AS_JS_CHOOSE_OPTION'),
    'OTUS_AS_JS_LOADING' => (string)Loc::getMessage('OTUS_AS_TAB_GARAGE_LOADING'),
);
?>
<div class="otus-garage-container">
    <div class="otus-garage-topbar">
        <div class="otus-garage-topbar-btn">
            <button type="button"
                    class="ui-btn ui-btn-success ui-btn-icon-add"
                    onclick="BX.Otus.Autoservice.Garage.openCarFormPopup(0);">
                <?= htmlspecialcharsbx((string)Loc::getMessage('OTUS_AS_JS_BTN_ADD_CAR')) ?>
            </button>
        </div>
        <div class="otus-garage-topbar-filter">
            <?php
            $APPLICATION->IncludeComponent(
                'bitrix:main.ui.filter',
                '',
                array(
                    'FILTER_ID' => $arResult['FILTER_ID'],
                    'FILTER' => $arResult['FILTER_FIELDS'],
                    'ENABLE_LIVE_SEARCH' => true,
                    'ENABLE_LABEL' => true,
                ),
                $component,
                array('HIDE_ICONS' => 'Y')
            );
            ?>
        </div>
    </div>

    <?php
    $APPLICATION->IncludeComponent(
        'bitrix:main.ui.grid',
        '',
        array(
            'GRID_ID' => $arResult['GRID_ID'],
            'COLUMNS' => $arResult['COLUMNS'],
            'ROWS' => $arResult['ROWS'],
            'TOTAL_ROWS_COUNT' => $arResult['TOTAL_COUNT'],
            'AJAX_MODE' => 'N',
            'AJAX_OPTION_JUMP' => 'N',
            'AJAX_OPTION_HISTORY' => 'N',
            'SHOW_ROW_CHECKBOXES' => false,
            'SHOW_CHECK_ALL_CHECKBOXES' => false,
            'SHOW_ROW_ACTIONS_MENU' => true,
            'SHOW_GRID_SETTINGS_MENU' => true,
            'SHOW_NAVIGATION_PANEL' => false,
            'SHOW_PAGINATION' => false,
            'SHOW_SELECTED_COUNTER' => false,
            'SHOW_TOTAL_COUNTER' => true,
            'SHOW_PAGESIZE' => false,
            'SHOW_ACTION_PANEL' => false,
            'ALLOW_COLUMNS_SORT' => true,
            'ALLOW_COLUMNS_RESIZE' => true,
            'ALLOW_HORIZONTAL_SCROLL' => true,
            'ALLOW_SORT' => true,
            'ALLOW_PIN_HEADER' => true,
        )
    );
    ?>
</div>

<script>
    BX.message(<?= \CUtil::PhpToJSObject($jsMessages) ?>);
    BX.ready(function () {
        if (window.BX && BX.Otus && BX.Otus.Autoservice && BX.Otus.Autoservice.Garage) {
            BX.Otus.Autoservice.Garage.init({
                gridId: '<?= \CUtil::JSEscape((string)$arResult['GRID_ID']) ?>',
                contactId: <?= (int)$arResult['CONTACT_ID'] ?>,
                serviceCategoryId: <?= (int)$arResult['SERVICE_CATEGORY_ID'] ?>,
                carsMap: <?= \CUtil::PhpToJSObject($arResult['CARS_MAP']) ?>,
                dictionaries: <?= \CUtil::PhpToJSObject($arResult['DICTIONARIES']) ?>
            });
        }
    });
</script>
