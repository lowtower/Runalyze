import Dropdown from 'bootstrap/js/dist/dropdown.js';
import Offcanvas from 'bootstrap/js/dist/offcanvas.js';

// The overlay stops the click event of its links, so Bootstrap does not close the menu that contains the link.
document.addEventListener('click', ({ target }) => {
    const link = target.closest('a.window, a.internal');

    Dropdown.getInstance(link?.closest('.dropdown-menu')?.previousElementSibling)?.hide();
    Offcanvas.getInstance(link?.closest('#navigation'))?.hide();
}, true);
