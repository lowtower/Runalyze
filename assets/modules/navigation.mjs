import Dropdown from 'bootstrap/js/dist/dropdown.js';

// The overlay stops the click event of its links, so Bootstrap does not close the menu that contains the link.
document.addEventListener('click', ({ target }) => {
    const link = target.closest('a.window, a.internal');

    Dropdown.getInstance(link?.closest('.dropdown-menu')?.previousElementSibling)?.hide();
}, true);

const panelsToggle = document.querySelector('[data-runalyze-panels-toggle]');

panelsToggle?.addEventListener('click', () => {
    const collapsed = document.querySelector('.page-columns').toggleAttribute('data-panels-collapsed');

    panelsToggle.setAttribute('aria-expanded', String(!collapsed));
    // The server reads the cookie, so the next page starts with the same layout.
    document.cookie = `panels=${collapsed ? 'collapsed' : ''}; path=/; max-age=${collapsed ? 31536000 : 0}; samesite=lax`;
});

const navigation = document.getElementById('navigation');
const dialog = document.getElementById('navigation-dialog');
const opener = document.querySelector('[data-runalyze-navigation-open]');
const closer = navigation?.querySelector('[data-runalyze-navigation-close]');

if (navigation && dialog instanceof HTMLDialogElement && opener && closer) {
    const desktop = window.matchMedia('(min-width: 80rem)');

    navigation.dataset.navigationEnhanced = '';
    opener.hidden = false;
    closer.hidden = false;

    opener.addEventListener('click', () => {
        if (desktop.matches || dialog.open) {
            return;
        }

        dialog.append(navigation);
        navigation.dataset.navigationOpen = '';
        dialog.showModal();
        opener.setAttribute('aria-expanded', 'true');
        closer.focus();
    });

    dialog.addEventListener('click', ({ target }) => {
        if (target === dialog || target.closest('a[href], [data-runalyze-navigation-close]')) {
            dialog.close();
        }
    }, true);

    dialog.addEventListener('close', () => {
        if (dialog.open) {
            return;
        }

        delete navigation.dataset.navigationOpen;
        dialog.before(navigation);
        opener.setAttribute('aria-expanded', 'false');
        (desktop.matches ? navigation : opener).focus();
    });

    desktop.addEventListener('change', () => {
        if (desktop.matches && dialog.open) {
            dialog.close();
        }
    });
}
