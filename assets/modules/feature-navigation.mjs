/* Derived from Runalyze Feature (c) 2014 Hannes Christiansen. */
export function createFeatureNavigation({ fragmentLoader, browser }) {
    const document = browser.document;
    let initialized = false;

    function selectSectionTab(link) {
        const section = link.closest('[data-runalyze-section-tabs]');
        if (!section) {
            return false;
        }

        const groupId = link.dataset.runalyzeSectionTab;
        const group = [...section.querySelectorAll('[data-runalyze-section-tab-container]')]
            .find(container => container.id === groupId);
        if (!group) {
            return false;
        }

        const panels = [...group.querySelectorAll(':scope > [data-runalyze-section-tab-panel]')];
        const href = link.getAttribute('href');
        const selected = panels.find(panel => href === '#' + panel.id);
        const all = href === '#' + groupId;
        if (!selected && !all) {
            return false;
        }

        for (const tab of section.querySelectorAll('a[data-runalyze-section-tab]')) {
            if (tab.dataset.runalyzeSectionTab === groupId) {
                if (tab === link) {
                    tab.setAttribute('aria-current', 'true');
                } else {
                    tab.removeAttribute('aria-current');
                }
            }
        }

        for (const panel of panels) {
            panel.hidden = !all && panel !== selected;
        }

        return true;
    }

    function handleClick(event) {
        if (event.defaultPrevented) {
            return;
        }

        const button = event.target.closest('button[data-runalyze-post-url]');
        if (button) {
            event.preventDefault();
            const { runalyzePostUrl, target, csrfToken } = button.dataset;
            const container = document.getElementById(target);
            if (!button.disabled && container && runalyzePostUrl && csrfToken) {
                void fragmentLoader.load([container], runalyzePostUrl, { _token: csrfToken });
            }
            return;
        }

        const link = event.target.closest('a.ajax, a[data-runalyze-section-tab]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey
            || event.altKey || link.hasAttribute('download')) {
            return;
        }

        if (link.hasAttribute('data-runalyze-section-tab')) {
            if (selectSectionTab(link)) {
                event.preventDefault();
            }
            return;
        }

        const href = link.getAttribute('href');
        if (href === '#') {
            event.preventDefault();
            return;
        }

        // Older fragment links use target for the container, not a browsing context.
        const target = document.getElementById(link.dataset.target ?? link.getAttribute('target'));
        if (!target || !href) {
            return;
        }

        event.preventDefault();
        if (link.dataset.confirm && !browser.confirm(link.dataset.confirm)) {
            return;
        }

        void fragmentLoader.load([target], href, link.getAttribute('data-size') ?? undefined);
    }

    return {
        init() {
            if (!initialized) {
                document.addEventListener('click', handleClick);
                initialized = true;
            }
        }
    };
}
