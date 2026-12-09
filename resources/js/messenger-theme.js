/**
 * DESChat appearance preferences.
 * Preferences are local to this browser/device; message and account data are untouched.
 */
(() => {
    'use strict';

    const root = document.getElementById('messengerAppRoot');
    if (!root || root.dataset.themeReady === '1') return;

    const storageKey = 'daodes.deschat.theme';
    const themes = [
        ['midnight', 'Midnight'],
        ['amoled', 'AMOLED'],
        ['pearl', 'Pearl'],
        ['nebula', 'Nebula'],
        ['system', 'Как в системе'],
    ];

    const getSavedTheme = () => {
        try {
            const saved = localStorage.getItem(storageKey);
            return themes.some(([value]) => value === saved) ? saved : 'midnight';
        } catch (_) {
            return 'midnight';
        }
    };

    const applyTheme = value => {
        const selected = themes.some(([theme]) => theme === value) ? value : 'midnight';
        const resolved = selected === 'system'
            ? (window.matchMedia?.('(prefers-color-scheme: light)').matches ? 'pearl' : 'midnight')
            : selected;

        root.dataset.theme = resolved;
        root.dataset.themePreference = selected;

        try {
            localStorage.setItem(storageKey, selected);
        } catch (_) {
            // Private browsing or storage restrictions: keep the current session usable.
        }

        const selector = root.querySelector('[data-deschat-theme-select]');
        if (selector && selector.value !== selected) selector.value = selected;
    };

    applyTheme(getSavedTheme());

    const menu = root.querySelector('#messengerMenu');
    if (menu) {
        const control = document.createElement('label');
        control.className = 'deschat-theme-control';
        control.innerHTML = '<span>Оформление</span><select data-deschat-theme-select aria-label="Тема оформления"></select>';

        const select = control.querySelector('select');
        themes.forEach(([value, label]) => {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = label;
            select.appendChild(option);
        });

        select.value = root.dataset.themePreference || 'midnight';
        select.addEventListener('change', () => applyTheme(select.value));
        menu.appendChild(control);
    }

    const media = window.matchMedia?.('(prefers-color-scheme: light)');
    media?.addEventListener?.('change', () => {
        if (root.dataset.themePreference === 'system') applyTheme('system');
    });

    root.dataset.themeReady = '1';
})();
