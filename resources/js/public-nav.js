// RSYNC public top bar (partials/public-nav): the account menu and the phone Menu.
// Buttons with data-pn-toggle open the element named in aria-controls. Esc, a click outside, or the same
// button closes it. The Menu sheet is a modal: focus moves to Close, stays inside, and returns afterwards.
const bar = document.querySelector('[data-public-nav]');

if (bar) {
    const toggles = [...bar.querySelectorAll('[data-pn-toggle]')];
    const panelOf = btn => document.getElementById(btn.getAttribute('aria-controls'));
    let openBtn = null;

    const close = (refocus) => {
        if (!openBtn) return;
        const btn = openBtn;
        openBtn = null;
        btn.setAttribute('aria-expanded', 'false');
        panelOf(btn).hidden = true;
        document.documentElement.style.overflow = '';
        if (refocus) btn.focus();
    };

    const open = (btn) => {
        const panel = panelOf(btn);
        btn.setAttribute('aria-expanded', 'true');
        panel.hidden = false;
        openBtn = btn;
        if (panel.getAttribute('aria-modal') === 'true') {
            document.documentElement.style.overflow = 'hidden';   // the page behind does not scroll
            panel.querySelector('[data-pn-close]')?.focus();
        }
    };

    toggles.forEach(btn => btn.addEventListener('click', e => {
        e.stopPropagation();
        const wasOpen = openBtn === btn;
        close(false);
        if (!wasOpen) open(btn);
    }));

    bar.querySelectorAll('[data-pn-close]').forEach(b => b.addEventListener('click', () => close(true)));

    document.addEventListener('keydown', e => {
        if (!openBtn) return;
        if (e.key === 'Escape') {
            close(true);
            return;
        }
        const panel = panelOf(openBtn);
        if (e.key === 'Tab' && panel.getAttribute('aria-modal') === 'true') {
            const items = [...panel.querySelectorAll('a[href],button')].filter(el => el.offsetParent !== null);
            const first = items[0];
            const last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    });

    document.addEventListener('click', e => {
        if (openBtn && !panelOf(openBtn).contains(e.target) && !openBtn.contains(e.target)) close(false);
    });

    // A link to a #section of the page we are on (e.g. "For landlords" on the home page) closes the Menu.
    bar.querySelectorAll('.pn-sheet a, .pn-pop a').forEach(a => a.addEventListener('click', () => close(false)));

    // Growing the window past the phone size while the Menu is open: put it away.
    matchMedia('(min-width: 901px)').addEventListener('change', e => { if (e.matches) close(false); });
}
