/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
import { refreshMultiSelect } from './multi-select-refresh.mjs';
import { initializeSportIconPickers } from './sport-icon-picker.mjs';

let initializeMultiSelects;
let loadingSelects;

export function createFeatureForms({ $, runalyze, browser }) {

    function initFormularElements() {
        if (initializeMultiSelects) {
            initializeMultiSelects(browser.document, runalyze.Options.text);
        } else if (!loadingSelects && browser.document.querySelector('select[data-runalyze-multi-select]')) {
            loadingSelects = import('./multi-select.mjs').then(module => {
                initializeMultiSelects = module.initializeMultiSelects;
                initializeMultiSelects(browser.document, runalyze.Options.text);
            }).catch(error => browser.console.error(error));
        }

        $('[data-runalyze-select-all], [data-runalyze-select-none]').off('click.runalyzeMultiSelect').on('click.runalyzeMultiSelect', function () {
            const { runalyzeSelectAll, runalyzeSelectNone } = this.dataset;
            const select = browser.document.getElementById(runalyzeSelectAll ?? runalyzeSelectNone);
            for (const option of select.options) {
                option.selected = runalyzeSelectAll !== undefined && !option.disabled;
            }
            refreshMultiSelect(select);
            $(select).trigger('change');
        });

        initializeSportIconPickers(browser.document);
        $('form label').each(function () {
            if (this.offsetWidth < this.scrollWidth) {
                this.setAttribute('data-runalyze-tooltip', '');
                this.title = this.textContent.trim();
            }
        });
    }

    function initializeSearchActions() {
        const form = $('#search');
        $('#searchResult .submenu [data-action]').off('click.runalyzeSearchAction').on('click.runalyzeSearchAction', function () {
            const element = $(this);
            const refresh = () => {
                if (form.hasClass('ajax')) {
                    form.trigger('submit');
                } else {
                    form[0]?.requestSubmit();
                }
            };
            if (element.data('action') === 'delete') {
                runalyze.Training.deleteActivity(element.data('activityid'), element.data('confirm'), {
                    success: function () {
                        if (form.hasClass('ajax')) {
                            element.closest('[data-activity-result]').remove();
                        } else {
                            refresh();
                        }
                    }
                });
            } else if (element.data('action') === 'privacy') {
                runalyze.Training.changePrivacyOfActivity(element.data('activityid'), {success: refresh});
            }
        });
    }

    function initFormularSubmit() {
        initializeSearchActions();
        $('form[data-confirm]:not(.ajax)').off('submit.confirm').on('submit.confirm', function (event) {
            if (!browser.confirm(this.dataset.confirm)) {
                event.preventDefault();
            }
        });

        // Fragment forms are confined to the legacy overlay or the native multi-editor.
        $("#ajax, #multi-editor-form").find("form.ajax").off('submit').on('submit', function (e) {
            e.preventDefault();

            if ($(this).children(":submit").hasClass('debug')) {
                browser.alert($(this).serialize());
                return false;
            }

            if ($(this).data('confirm')) {
                if (!browser.confirm($(this).data('confirm'))) {
                    return false;
                }
            }

            const formID = $(this).attr("id");
            const noreload = $(this).hasClass('no-automatic-reload');
            const data = $(this).serializeArray();
            const url = $(this).attr('action');
            let elem = $(this).closest("#ajax, #multi-editor-form");

            data.push({
                name:    'submit',
                value:    'submit'
            });

            if (formID === "search" && $("form.ajax input[name=send-to-multi-editor]:checked").length === 0) {
                $("#searchResult").loadDiv(url+'?pager=true', data, {success: initializeSearchActions});
                return false;
            }

            if ($("#pluginTool").length) {
                elem = $("#pluginTool");
            }

            elem.loadDiv( url, data, {
                success: function() {
                    $("#submit-info").fadeIn().delay(4000).fadeOut();

                    if (formID !== "search" && formID !== "tcxUpload" && !noreload) {
                        runalyze.reloadContent();
                    }
                }
            } );

            return false;
        });
    }

    return { initFormularElements, initFormularSubmit };
}
