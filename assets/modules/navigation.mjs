import './menus.mjs';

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
