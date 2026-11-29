(function () {
    'use strict';

    BX.namespace('Otus.Autoservice');

    BX.Otus.Autoservice.Garage = {
        gridId: 'otus_autoservice_garage_grid',
        contactId: 0,
        serviceCategoryId: 0,
        carsMap: {},
        dictionaries: {
            BRANDS: [],
            MODELS: [],
            COLORS: []
        },

        bindGlobalCarLinks: function () {
            var self = this;
            if (window._otusGlobalCarLinkBound) {
                return;
            }
            window._otusGlobalCarLinkBound = true;
            document.addEventListener('click', function (e) {
                var target = e.target;
                while (target && target !== document) {
                    if (target.getAttribute && target.getAttribute('data-otus-car-view')) {
                        var carId = parseInt(target.getAttribute('data-otus-car-view'), 10) || 0;
                        if (carId > 0) {
                            e.preventDefault();
                            e.stopPropagation();
                            self.openHistoryPopup(carId);
                        }
                        return;
                    }
                    target = target.parentNode;
                }
            }, true);
        },

        init: function (config) {
            var self = this;
            config = config || {};
            this.gridId = config.gridId || 'otus_autoservice_garage_grid';
            this.contactId = parseInt(config.contactId, 10) || 0;
            this.serviceCategoryId = parseInt(config.serviceCategoryId, 10) || 0;
            this.carsMap = config.carsMap || {};
            this.dictionaries = config.dictionaries || { BRANDS: [], MODELS: [], COLORS: [] };
            this.bindGlobalCarLinks();

            if (!this._filterEventBound && window.BX && BX.addCustomEvent) {
                this._filterEventBound = true;
                BX.addCustomEvent('BX.Main.Filter:apply', function (filterId) {
                    if (filterId === self.gridId) {
                        self.reloadTabContent();
                    }
                });

                var topBx = (window.top && window.top.BX) ? window.top.BX : window.BX;
                topBx.addCustomEvent('SidePanel.Slider:onCloseComplete', function (event) {
                    if (event && event.getSlider) {
                        var sliderUrl = String(event.getSlider().getUrl() || '');
                        if (sliderUrl.indexOf('/crm/deal/') !== -1) {
                            self.reloadTabContent();
                        }
                    }
                });
                topBx.addCustomEvent('onCrmEntityCreate', function (eventData) {
                    if (eventData && eventData.entityTypeName === 'DEAL') {
                        self.reloadTabContent();
                    }
                });
                topBx.addCustomEvent('onCrmEntityUpdate', function (eventData) {
                    if (eventData && eventData.entityTypeName === 'DEAL') {
                        self.reloadTabContent();
                    }
                });
            }
        },

        reloadTabContent: function () {
            var container = document.querySelector('.otus-garage-container');
            if (!container || !container.parentNode) {
                return;
            }
            var parentNode = container.parentNode;
            var url = '/local/components/otus/autoservice.garage/lazyload.ajax.php?contact_id='
                + encodeURIComponent(this.contactId)
                + '&sessid=' + encodeURIComponent(BX.bitrix_sessid());

            BX.ajax({
                url: url,
                method: 'POST',
                data: {
                    PARAMS: {
                        CONTACT_ID: this.contactId
                    }
                },
                onsuccess: function (html) {
                    if (html) {
                        BX.html(parentNode, html);
                    }
                }
            });
        },

        reloadGrid: function () {
            this.reloadTabContent();
        },

        openCarFormPopup: function (carId) {
            var self = this;
            carId = parseInt(carId, 10) || 0;
            var isEdit = (carId > 0 && this.carsMap[carId]);
            var car = isEdit ? this.carsMap[carId] : {};

            var existing = BX.PopupWindowManager.getPopupById('otus_garage_car_form_popup');
            if (existing) {
                existing.close();
                existing.destroy();
            }

            var errorBox = BX.create('div', {
                props: { className: 'ui-alert ui-alert-danger' },
                style: { display: 'none', marginBottom: '12px' }
            });

            var brandSelect = this.buildSelect('BRAND_ID', this.dictionaries.BRANDS, car.BRAND_ID || 0);
            var modelSelect = this.buildSelect('MODEL_ID', [], 0);
            var colorSelect = this.buildSelect('COLOR_ID', this.dictionaries.COLORS, car.COLOR_ID || 0);

            var updateModelsOptions = function (selectedBrandId, preselectModelId) {
                selectedBrandId = parseInt(selectedBrandId, 10) || 0;
                preselectModelId = parseInt(preselectModelId, 10) || 0;
                var filtered = [];
                for (var i = 0; i < self.dictionaries.MODELS.length; i++) {
                    if (parseInt(self.dictionaries.MODELS[i].BRAND_ID, 10) === selectedBrandId) {
                        filtered.push(self.dictionaries.MODELS[i]);
                    }
                }
                self.refillSelect(modelSelect, filtered, preselectModelId);
            };

            updateModelsOptions(car.BRAND_ID || 0, car.MODEL_ID || 0);
            BX.bind(brandSelect, 'change', function () {
                updateModelsOptions(brandSelect.value, 0);
            });

            var yearInput = BX.create('input', {
                attrs: { type: 'number', min: '1950', max: '2027', placeholder: '2022', value: car.YEAR || '' },
                props: { className: 'otus-garage-input' }
            });
            var plateInput = BX.create('input', {
                attrs: { type: 'text', maxlength: '15', placeholder: 'А123ВС116', value: car.LICENSE_PLATE || '' },
                props: { className: 'otus-garage-input' }
            });
            var mileageInput = BX.create('input', {
                attrs: { type: 'number', min: '0', max: '5000000', placeholder: '45000', value: (car.MILEAGE !== undefined ? car.MILEAGE : '') },
                props: { className: 'otus-garage-input' }
            });
            var vinInput = BX.create('input', {
                attrs: { type: 'text', maxlength: '17', placeholder: 'XW7BF4FK10S100001', value: car.VIN || '' },
                props: { className: 'otus-garage-input' }
            });

            var formContainer = BX.create('div', {
                props: { className: 'otus-garage-popup-body' },
                children: [
                    errorBox,
                    this.buildFormRow(BX.message('OTUS_AS_JS_FIELD_BRAND'), brandSelect, true),
                    this.buildFormRow(BX.message('OTUS_AS_JS_FIELD_MODEL'), modelSelect, true),
                    this.buildFormRow(BX.message('OTUS_AS_JS_FIELD_COLOR'), colorSelect, true),
                    this.buildFormRow(BX.message('OTUS_AS_JS_FIELD_YEAR'), yearInput, true),
                    this.buildFormRow(BX.message('OTUS_AS_JS_FIELD_PLATE'), plateInput, true),
                    this.buildFormRow(BX.message('OTUS_AS_JS_FIELD_MILEAGE'), mileageInput, true),
                    this.buildFormRow(BX.message('OTUS_AS_JS_FIELD_VIN'), vinInput, false)
                ]
            });

            var popup = new BX.PopupWindow('otus_garage_car_form_popup', null, {
                content: formContainer,
                titleBar: isEdit ? BX.message('OTUS_AS_JS_MODAL_EDIT_TITLE') : BX.message('OTUS_AS_JS_MODAL_ADD_TITLE'),
                closeIcon: true,
                autoHide: false,
                width: 480,
                overlay: { backgroundColor: '#000', opacity: '0.4' },
                buttons: [
                    new BX.PopupWindowButton({
                        text: BX.message('OTUS_AS_JS_BTN_SAVE'),
                        className: 'ui-btn ui-btn-md ui-btn-primary',
                        events: {
                            click: function () {
                                errorBox.style.display = 'none';
                                BX.ajax.runAction('otus:autoservice.GarageController.saveCar', {
                                    data: {
                                        carId: carId,
                                        fields: {
                                            CONTACT_ID: self.contactId,
                                            BRAND_ID: brandSelect.value,
                                            MODEL_ID: modelSelect.value,
                                            COLOR_ID: colorSelect.value,
                                            YEAR: yearInput.value,
                                            LICENSE_PLATE: plateInput.value,
                                            MILEAGE: mileageInput.value,
                                            VIN: vinInput.value
                                        }
                                    }
                                }).then(function () {
                                    popup.close();
                                    popup.destroy();
                                    self.reloadGrid();
                                }, function (response) {
                                    var errs = (response && response.errors) ? response.errors : [];
                                    var messages = [];
                                    for (var j = 0; j < errs.length; j++) {
                                        messages.push(BX.util.htmlspecialchars(errs[j].message));
                                    }
                                    errorBox.innerHTML = '<span class="ui-alert-message">' + (messages.join('<br>') || 'Ошибка сохранения') + '</span>';
                                    errorBox.style.display = 'block';
                                });
                            }
                        }
                    }),
                    new BX.PopupWindowButton({
                        text: BX.message('OTUS_AS_JS_BTN_CANCEL'),
                        className: 'ui-btn ui-btn-md ui-btn-link',
                        events: {
                            click: function () {
                                popup.close();
                                popup.destroy();
                            }
                        }
                    })
                ]
            });

            popup.show();
        },

        confirmDeleteCar: function (carId) {
            var self = this;
            carId = parseInt(carId, 10) || 0;
            if (carId <= 0) {
                return;
            }

            var existing = BX.PopupWindowManager.getPopupById('otus_garage_delete_confirm_popup');
            if (existing) {
                existing.close();
                existing.destroy();
            }

            var popup = new BX.PopupWindow('otus_garage_delete_confirm_popup', null, {
                content: BX.create('div', {
                    style: { padding: '20px', fontSize: '14px', color: '#333' },
                    text: BX.message('OTUS_AS_JS_CONFIRM_DELETE')
                }),
                titleBar: BX.message('OTUS_AS_JS_CONFIRM_DELETE_TITLE'),
                closeIcon: true,
                autoHide: false,
                overlay: { backgroundColor: '#000', opacity: '0.4' },
                buttons: [
                    new BX.PopupWindowButton({
                        text: BX.message('OTUS_AS_JS_BTN_DELETE'),
                        className: 'ui-btn ui-btn-md ui-btn-danger',
                        events: {
                            click: function () {
                                BX.ajax.runAction('otus:autoservice.GarageController.deleteCar', {
                                    data: { carId: carId }
                                }).then(function () {
                                    popup.close();
                                    popup.destroy();
                                    self.reloadGrid();
                                }, function (response) {
                                    var errs = (response && response.errors) ? response.errors : [];
                                    alert(errs.length > 0 ? errs[0].message : 'Ошибка удаления');
                                    popup.close();
                                    popup.destroy();
                                });
                            }
                        }
                    }),
                    new BX.PopupWindowButton({
                        text: BX.message('OTUS_AS_JS_BTN_CANCEL'),
                        className: 'ui-btn ui-btn-md ui-btn-link',
                        events: {
                            click: function () {
                                popup.close();
                                popup.destroy();
                            }
                        }
                    })
                ]
            });

            popup.show();
        },

        openHistoryPopup: function (carId) {
            var self = this;
            carId = parseInt(carId, 10) || 0;
            if (carId <= 0) {
                return;
            }
            var existing = BX.PopupWindowManager.getPopupById('otus_garage_history_popup');
            if (existing) {
                existing.close();
                existing.destroy();
            }
            var cachedCar = this.carsMap[carId] || {};
            var initialTitle = cachedCar.BRAND_NAME
                ? (cachedCar.BRAND_NAME + ' ' + (cachedCar.MODEL_NAME || '') + ' - ' + (cachedCar.LICENSE_PLATE || ''))
                : BX.message('OTUS_AS_JS_HISTORY_TITLE');

            var contentBox = BX.create('div', {
                props: { className: 'otus-garage-history-box' },
                text: BX.message('OTUS_AS_JS_LOADING')
            });
            var popup = new BX.PopupWindow('otus_garage_history_popup', null, {
                content: contentBox,
                titleBar: {
                    content: BX.create('span', {
                        props: { className: 'otus-garage-popup-title' },
                        text: initialTitle
                    })
                },
                closeIcon: true,
                autoHide: false,
                width: 920,
                overlay: { backgroundColor: '#000', opacity: '0.4' },
                buttons: [
                    new BX.PopupWindowButton({
                        text: BX.message('OTUS_AS_JS_BTN_EDIT'),
                        className: 'ui-btn ui-btn-md ui-btn-primary',
                        events: {
                            click: function () {
                                popup.close();
                                popup.destroy();
                                self.openCarFormPopup(carId);
                            }
                        }
                    }),
                    new BX.PopupWindowButton({
                        text: BX.message('OTUS_AS_JS_BTN_CLOSE'),
                        className: 'ui-btn ui-btn-md ui-btn-light-border',
                        events: {
                            click: function () {
                                popup.close();
                                popup.destroy();
                            }
                        }
                    })
                ]
            });
            popup.show();
            BX.ajax.runAction('otus:autoservice.GarageController.getCarDeals', {
                data: { carId: carId }
            }).then(function (response) {
                var data = response.data || {};
                var car = data.CAR || {};
                var deals = data.DEALS || [];
                if (car.ID) {
                    self.carsMap[car.ID] = car;
                }
                if (data.DICTIONARIES) {
                    self.dictionaries = data.DICTIONARIES;
                }

                // Заголовок строго по ТЗ: Название автомобиля - Номер (Имя клиента)
                var fullWindowTitle = (car.TITLE || '') + ' - ' + (car.LICENSE_PLATE || '') + ' (' + (car.CONTACT_NAME || '') + ')';
                if (popup.titleBar) {
                    var titleSpan = popup.titleBar.querySelector('.otus-garage-popup-title');
                    if (titleSpan) {
                        titleSpan.textContent = fullWindowTitle;
                    }
                }

                // Собираем только заполненные характеристики автомобиля
                var specs = [];
                if (car.BRAND_NAME) {
                    specs.push({ label: BX.message('OTUS_AS_JS_FIELD_BRAND'), val: BX.util.htmlspecialchars(car.BRAND_NAME) });
                }
                if (car.MODEL_NAME) {
                    specs.push({ label: BX.message('OTUS_AS_JS_FIELD_MODEL'), val: BX.util.htmlspecialchars(car.MODEL_NAME) });
                }
                if (car.LICENSE_PLATE) {
                    specs.push({
                        label: BX.message('OTUS_AS_JS_COL_PLATE'),
                        val: '<span class="otus-garage-plate">' + BX.util.htmlspecialchars(car.LICENSE_PLATE) + '</span>'
                    });
                }
                if (car.COLOR_NAME) {
                    var hex = car.COLOR_HEX || '#CCCCCC';
                    specs.push({
                        label: BX.message('OTUS_AS_JS_COL_COLOR'),
                        val: '<span class="otus-garage-color-dot" style="background:' + BX.util.htmlspecialchars(hex) + ';"></span> '
                            + BX.util.htmlspecialchars(car.COLOR_NAME)
                    });
                }
                if (parseInt(car.YEAR || 0, 10) > 0) {
                    specs.push({ label: BX.message('OTUS_AS_JS_COL_YEAR'), val: parseInt(car.YEAR, 10) + ' г.' });
                }
                if (car.MILEAGE !== undefined && car.MILEAGE !== null && car.MILEAGE !== '') {
                    specs.push({ label: BX.message('OTUS_AS_JS_COL_MILEAGE'), val: Number(car.MILEAGE).toLocaleString('ru-RU') + ' км' });
                }
                if (car.VIN) {
                    specs.push({ label: BX.message('OTUS_AS_JS_COL_VIN'), val: '<code>' + BX.util.htmlspecialchars(car.VIN) + '</code>' });
                }
                var statusBadge = car.HAS_ACTIVE_DEAL
                    ? '<span class="otus-garage-badge otus-garage-badge--repair">' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_STATUS_IN_REPAIR')) + '</span>'
                    : '<span class="otus-garage-badge otus-garage-badge--free">' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_STATUS_FREE')) + '</span>';
                specs.push({ label: BX.message('OTUS_AS_JS_COL_STATUS'), val: statusBadge });

                var html = '<div class="otus-garage-view-section-title">' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_CAR_INFO_SECTION')) + '</div>';
                html += '<div class="otus-garage-specs-grid">';
                for (var s = 0; s < specs.length; s++) {
                    html += '<div class="otus-garage-spec-item">';
                    html += '<span class="otus-garage-spec-label">' + BX.util.htmlspecialchars(specs[s].label) + ':</span> ';
                    html += '<span class="otus-garage-spec-value">' + specs[s].val + '</span>';
                    html += '</div>';
                }
                html += '</div>';

                html += '<div class="otus-garage-view-section-title" style="margin-top:16px;">'
                    + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_CAR_DEALS_SECTION')) + ' (' + deals.length + ')</div>';

                if (deals.length === 0) {
                    html += '<div class="otus-garage-history-empty">' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_HISTORY_EMPTY')) + '</div>';
                } else {
                    html += '<table class="otus-garage-history-table"><thead><tr>';
                    html += '<th>' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_HIST_COL_DEAL')) + '</th>';
                    html += '<th>' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_HIST_COL_DATE')) + '</th>';
                    html += '<th>' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_HIST_COL_STAGE')) + '</th>';
                    html += '<th>' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_HIST_COL_ASSIGNED')) + '</th>';
                    html += '<th>' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_HIST_COL_SUM')) + '</th>';
                    html += '<th>' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_HIST_COL_PRODUCTS')) + '</th>';
                    html += '</tr></thead><tbody>';
                    for (var i = 0; i < deals.length; i++) {
                        var d = deals[i];
                        var assignedHtml = d.ASSIGNED_URL
                            ? '<a href="' + BX.util.htmlspecialchars(d.ASSIGNED_URL) + '" target="_blank">' + BX.util.htmlspecialchars(d.ASSIGNED_NAME) + '</a>'
                            : BX.util.htmlspecialchars(d.ASSIGNED_NAME);

                        var productsHtml = '';
                        if (d.PRODUCTS && d.PRODUCTS.length > 0) {
                            productsHtml = '<ul class="otus-garage-products-list">';
                            for (var p = 0; p < d.PRODUCTS.length; p++) {
                                productsHtml += '<li>' + BX.util.htmlspecialchars(d.PRODUCTS[p]) + '</li>';
                            }
                            productsHtml += '</ul>';
                        } else {
                            productsHtml = '<span style="color:#8c959f;">' + BX.util.htmlspecialchars(BX.message('OTUS_AS_JS_HIST_PRODUCTS_EMPTY')) + '</span>';
                        }

                        html += '<tr>';
                        html += '<td><a href="' + BX.util.htmlspecialchars(d.URL) + '" target="_blank">#' + parseInt(d.ID, 10) + ' ' + BX.util.htmlspecialchars(d.TITLE) + '</a></td>';
                        html += '<td style="white-space:nowrap;">' + BX.util.htmlspecialchars(d.DATE_CREATE) + '</td>';
                        html += '<td>' + BX.util.htmlspecialchars(d.STAGE_NAME) + '</td>';
                        html += '<td>' + assignedHtml + '</td>';
                        html += '<td style="white-space:nowrap; font-weight:600;">' + BX.util.htmlspecialchars(d.OPPORTUNITY + ' ' + d.CURRENCY_ID) + '</td>';
                        html += '<td>' + productsHtml + '</td>';
                        html += '</tr>';
                    }
                    html += '</tbody></table>';
                }
                contentBox.innerHTML = html;
                popup.adjustPosition();
            }, function (response) {
                var errs = (response && response.errors) ? response.errors : [];
                contentBox.innerHTML = '<div class="ui-alert ui-alert-danger"><span class="ui-alert-message">' + BX.util.htmlspecialchars(errs.length > 0 ? errs[0].message : 'Ошибка загрузки истории') + '</span></div>';
            });
        },

        buildSelect: function (name, items, selectedId) {
            var select = BX.create('select', {
                attrs: { name: name },
                props: { className: 'otus-garage-input' }
            });
            this.refillSelect(select, items, selectedId);
            return select;
        },

        refillSelect: function (selectEl, items, selectedId) {
            selectedId = parseInt(selectedId, 10) || 0;
            selectEl.innerHTML = '';
            selectEl.appendChild(BX.create('option', {
                attrs: { value: '' },
                text: BX.message('OTUS_AS_JS_CHOOSE_OPTION')
            }));
            for (var i = 0; i < items.length; i++) {
                var itemId = parseInt(items[i].ID, 10);
                var optAttrs = { value: String(itemId) };
                if (itemId === selectedId) {
                    optAttrs.selected = 'selected';
                }
                selectEl.appendChild(BX.create('option', {
                    attrs: optAttrs,
                    text: items[i].NAME
                }));
            }
        },

        buildFormRow: function (labelText, controlNode, isRequired) {
            return BX.create('div', {
                props: { className: 'otus-garage-form-row' },
                children: [
                    BX.create('label', {
                        props: { className: 'otus-garage-label' },
                        html: BX.util.htmlspecialchars(labelText) + (isRequired ? ' <span style="color:#d32f2f;">*</span>' : '')
                    }),
                    controlNode
                ]
            });
        }
    };

    BX.Otus.Autoservice.Garage.bindGlobalCarLinks();
})();
