/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
import { initializeSportIconPickers } from './sport-icon-picker.mjs';

export function createFeatureForms({ $, runalyze, browser }) {
    function initFormularElements() {
        const placeholder = {placeholder_text_multiple: runalyze.Options.text('selectOptions')};
        const config = {
            '.chosen-select-create': {...placeholder, width: "auto", create_option: true, skip_no_results: true, create_option_text: runalyze.Options.text('addTag')},
            '.chosen-select': {...placeholder, width: "auto", no_results_text: runalyze.Options.text('noResults')}
        };

        for (const selector in config) {
            $(selector).chosen(config[selector]);
        }

        $(".chosen-select-all").off('click').on('click', function() {
            const target = $(this).data('target');
            $("#"+target+" option:not(:disabled)").prop('selected', true);
            $("#"+target).change().trigger('chosen:updated');
        });
        $(".chosen-select-none").off('click').on('click', function() {
            const target = $(this).data('target');
            $("#"+target+" option").prop('selected', false);
            $("#"+target).change().trigger('chosen:updated');
        });

        initializeSportIconPickers(browser.document);
        $('form label, form .checkbox-collection > div').each(function () {
            if (this.offsetWidth < this.scrollWidth) {
                $(this).attr({rel: 'tooltip', title: $(this).text().trim()});
            }
        });
    }

    function initFormularSubmit() {
        // Warning: Does only work for formulars in #ajax
        $("#ajax").find("form.ajax").off('submit').on('submit', function (e) {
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
            let elem = $("#ajax");

            data.push({
                name:    'submit',
                value:    'submit'
            });

            if (formID === "search" && $("form.ajax input[name=send-to-multi-editor]:checked").length === 0) {
                $("#searchResult").loadDiv(url+'?pager=true', data, {success: function () {
                    $('#searchResult').find('.submenu .link').off('click').on('click', function () {
                        const element = $(this);
                        if (element.data('action') === 'delete') {
                            runalyze.Training.deleteActivity(element.data('activityid'), element.data('confirm'), {
                                success: function() {
                                    element.closest('tr').remove();
                                }
                            });
                        } else if (element.data('action') === 'privacy') {
                            runalyze.Training.changePrivacyOfActivity(element.data('activityid'), {
                                success: function() {
                                    $('#search').submit();
                                }
                            });
                        }
                    });
                }});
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
