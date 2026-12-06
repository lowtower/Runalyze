/*
 * Additional features for tablesorter
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
import { stringToSeconds } from './common.mjs';

function distance(value, english) {
    const text = value.replace(/&nbsp;|\s/g, '');
    const number = parseFloat(english ? text.replace(/,/g, '') : text.replace(/\./g, '').replace(',', '.'));
    if (text.endsWith('km')) {
        return number;
    }
    if (text.endsWith('mi')) {
        return number * 1.609344;
    }
    if (text.endsWith('m')) {
        return number / 1000;
    }
    return parseFloat(value);
}

export const parsers = {
    germandate(value) {
        const parts = value.split('.');
        if (parts.length < 2) {
            return 0;
        }
        parts[1] = parts[1].replace(/^0+/g, '');
        return new Date(parts.reverse().join('/')).getTime();
    },
    distance: value => distance(value, false),
    'distance-en': value => distance(value, true),
    temperature(value) {
        const number = parseFloat(value.replace(',', '.'));
        return Number.isNaN(number) ? -99 : number;
    },
    resulttime: value => stringToSeconds(value.trim().replace(/s$/, '')),
    x: value => value.replace(/x/g, ''),
    order: value => value.replace(/\(/g, '99999').replace(/[.)]/g, '')
};

export function installTablesorter({ $, document, addLoadHook }) {
    const ids = new Map();
    const pagers = new WeakMap();

    const self = {
        update() {
            for (const [id, element] of ids) {
                if (document.getElementById(id) !== element) {
                    ids.delete(id);
                }
            }
            return self;
        },
        has(id) {
            return ids.has(id) && ids.get(id) === document.getElementById(id);
        },
        add(id) {
            const element = document.getElementById(id);
            if (element) {
                ids.set(id, element);
            }
        }
    };

    const textExtraction = node => $(node).text().trim().replace(/\/km|\/mi|\/[51]00[my]|&nbsp;|km\/h|mph|m\/s/g, '');

    function initialize(collection, withPager, pager) {
        return collection.each(function () {
            const table = $(this);
            const wasInitialized = this.hasInitialized === true;
            if (wasInitialized) {
                table.trigger('update');
            } else {
                table.addClass('sortable').tablesorter({ textExtraction });
            }

            if (this.hasInitialized && this.id) {
                self.add(this.id);
            }

            if (withPager && this.hasInitialized) {
                const container = pager ? $(pager) : $('#pager');
                if (container.length && (pagers.get(this) !== container[0] || !wasInitialized)) {
                    if (pagers.has(this) && wasInitialized) {
                        table.trigger('destroyPager');
                    }
                    table.tablesorterPager({
                        container,
                        output: '{page} / {totalPages}',
                        positionFixed: false,
                        size: 20
                    });
                    pagers.set(this, container[0]);
                }
            }
        });
    }

    $.fn.extend({
        tablesorterAutosort() {
            return initialize(this, false);
        },
        tablesorterWithPager(reinit, pager) {
            return initialize(this, true, pager);
        }
    });

    for (const [id, format] of Object.entries(parsers)) {
        $.tablesorter.addParser({ id, is: () => false, format, type: 'numeric' });
    }
    addLoadHook('update-tablesorter', self.update);
    return self;
}
