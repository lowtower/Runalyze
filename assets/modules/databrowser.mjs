/*
 * DataBrowser
 *
 * (c) 2014 Hannes Christiansen, http://www.runalyze.de/
 */
export function createDataBrowser({ document, runalyze }) {
    const self = {};
    let initialized = false;
    const reloadLink = () => document.getElementById('refreshDataBrowser');

    function handleClick(event) {
        const action = event.target.closest('#data-browser .submenu [data-action]');
        if (!action) {
            return;
        }

        event.preventDefault();
        const { activityid: id, action: type } = action.dataset;

        if (type === 'delete') {
            runalyze.Training.deleteActivity(id, action.dataset.confirm, { useOverlay: true });
        } else if (type === 'privacy') {
            runalyze.Training.changePrivacyOfActivity(id, {
                beforeSend() {
                    document.getElementById('data-browser-inner')?.classList.add('loading');
                },
                success: self.reload,
                error() {
                    document.getElementById('data-browser-inner')?.classList.remove('loading');
                }
            });
        }
    }

    self.init = function () {
        if (!initialized) {
            document.addEventListener('click', handleClick);
            initialized = true;
        }
    };

    self.reload = function () {
        reloadLink()?.click();
    };

    self.currentTimes = function () {
        const href = reloadLink()?.getAttribute('href');
        const params = href ? new URL(href, document.baseURI).searchParams : new URLSearchParams();

        return {
            start: params.get('start') ?? undefined,
            end: params.get('end') ?? undefined,
            page: params.get('page') ?? undefined
        };
    };

    return self;
}
