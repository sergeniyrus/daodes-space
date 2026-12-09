/**
 * DESChat appearance and local interface preferences.
 * Preferences are stored on this device only. No chat, account or crypto data is touched.
 */
(() => {
    'use strict';

    const storageKey = 'daodes.deschat.preferences.v1';
    const themes = [
        ['midnight', 'Midnight — графитовая'],
        ['amoled', 'AMOLED — чёрная'],
        ['pearl', 'Pearl — светлая'],
        ['nebula', 'Nebula — фиолетовая'],
        ['system', 'Как в системе'],
    ];
    const accents = [
        ['cyan', 'DAODES Cyan'],
        ['violet', 'Violet'],
        ['emerald', 'Emerald'],
        ['gold', 'Gold'],
        ['blue', 'Ocean Blue'],
    ];
    const defaults = {
        theme: 'midnight',
        accent: 'cyan',
        density: 'standard',
        textSize: 'standard',
        reduceMotion: false,
    };

    const readPreferences = () => {
        try {
            const saved = JSON.parse(localStorage.getItem(storageKey) || '{}');
            return { ...defaults, ...saved };
        } catch (_) {
            return { ...defaults };
        }
    };

    let preferences = readPreferences();

    const persist = () => {
        try {
            localStorage.setItem(storageKey, JSON.stringify(preferences));
        } catch (_) {
            // Keep the interface usable if browser storage is disabled.
        }
    };

    const resolveTheme = theme => {
        if (theme !== 'system') return theme;
        return window.matchMedia?.('(prefers-color-scheme: light)').matches ? 'pearl' : 'midnight';
    };

    const applyPreferences = root => {
        const theme = themes.some(([value]) => value === preferences.theme) ? preferences.theme : defaults.theme;
        const accent = accents.some(([value]) => value === preferences.accent) ? preferences.accent : defaults.accent;
        const density = ['compact', 'standard', 'comfortable'].includes(preferences.density) ? preferences.density : defaults.density;
        const textSize = ['standard', 'large', 'largest'].includes(preferences.textSize) ? preferences.textSize : defaults.textSize;

        root.dataset.theme = resolveTheme(theme);
        root.dataset.themePreference = theme;
        root.dataset.accent = accent;
        root.dataset.density = density;
        root.dataset.textSize = textSize;
        const systemPrefersReducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        root.dataset.reduceMotion = (preferences.reduceMotion || systemPrefersReducedMotion) ? 'true' : 'false';

        const accentColors = {
            cyan: ['#38c8df', '#17b6d2', 'rgba(56, 200, 223, .13)'],
            violet: ['#b69aff', '#9b79f5', 'rgba(182, 154, 255, .14)'],
            emerald: ['#50d6a0', '#2bb982', 'rgba(80, 214, 160, .13)'],
            gold: ['#d7b76b', '#bd9846', 'rgba(215, 183, 107, .14)'],
            blue: ['#6da9ff', '#4289ef', 'rgba(109, 169, 255, .14)'],
        };
        const colors = accentColors[accent];
        root.style.setProperty('--deschat-accent', colors[0]);
        root.style.setProperty('--deschat-accent-strong', colors[1]);
        root.style.setProperty('--deschat-accent-soft', colors[2]);

        const modal = root.querySelector('[data-deschat-settings]');
        if (modal) {
            modal.querySelector('[name="theme"]').value = theme;
            modal.querySelector('[name="accent"]').value = accent;
            modal.querySelector('[name="density"]').value = density;
            modal.querySelector('[name="textSize"]').value = textSize;
            modal.querySelector('[name="reduceMotion"]').checked = !!preferences.reduceMotion;
        }
    };

    const makeOptionList = (items) => items.map(([value, label]) => `<option value="${value}">${label}</option>`).join('');

    const createSettings = root => {
        const menu = root.querySelector('#messengerMenu');
        if (root.querySelector('[data-deschat-settings]')) return;

        let settingsButton = menu?.querySelector('[data-deschat-open-settings]') || null;
        if (menu && !settingsButton) {
            settingsButton = document.createElement('button');
            settingsButton.type = 'button';
            settingsButton.className = 'deschat-menu-settings';
            settingsButton.dataset.deschatOpenSettings = '';
            settingsButton.innerHTML = '<i class="fa fa-sliders" aria-hidden="true"></i><span>Настройки интерфейса</span>';
            menu.appendChild(settingsButton);
        }

        const modal = document.createElement('section');
        modal.className = 'deschat-settings-backdrop';
        modal.dataset.deschatSettings = '';
        modal.hidden = true;
        modal.innerHTML = `
            <div class="deschat-settings-dialog" role="dialog" aria-modal="true" aria-labelledby="deschatSettingsTitle" tabindex="-1">
                <header class="deschat-settings-header">
                    <div>
                        <span class="deschat-settings-eyebrow">DAODES MESSENGER</span>
                        <h2 id="deschatSettingsTitle">Настройки интерфейса</h2>
                        <p>Оформление и удобство работы DESChat на этом устройстве</p>
                    </div>
                    <button type="button" class="deschat-settings-close" data-deschat-close aria-label="Закрыть настройки">×</button>
                </header>
                <div class="deschat-settings-content">
                    <section class="deschat-settings-section">
                        <h3><i class="fa fa-palette" aria-hidden="true"></i> Внешний вид</h3>
                        <label class="deschat-setting-row"><span><strong>Тема</strong><small>Цветовая схема приложения</small></span><select name="theme">${makeOptionList(themes)}</select></label>
                        <label class="deschat-setting-row"><span><strong>Акцентный цвет</strong><small>Кнопки, выделение и активные элементы</small></span><select name="accent">${makeOptionList(accents)}</select></label>
                    </section>
                    <section class="deschat-settings-section">
                        <h3><i class="fa fa-sliders" aria-hidden="true"></i> Компоновка</h3>
                        <label class="deschat-setting-row"><span><strong>Плотность интерфейса</strong><small>Размеры строк и отступы</small></span><select name="density"><option value="compact">Компактная</option><option value="standard">Стандартная</option><option value="comfortable">Свободная</option></select></label>
                        <label class="deschat-setting-row"><span><strong>Размер текста</strong><small>Удобство чтения сообщений</small></span><select name="textSize"><option value="standard">Обычный</option><option value="large">Крупный</option><option value="largest">Очень крупный</option></select></label>
                    </section>
                    <section class="deschat-settings-section">
                        <h3><i class="fa fa-universal-access" aria-hidden="true"></i> Доступность</h3>
                        <label class="deschat-setting-row deschat-setting-toggle"><span><strong>Уменьшить анимацию</strong><small>Сократить переходы и декоративные эффекты</small></span><input type="checkbox" name="reduceMotion"></label>
                    </section>
                </div>
                <footer class="deschat-settings-footer">
                    <span>Настройки сохраняются только в этом браузере</span>
                    <button type="button" data-deschat-close>Готово</button>
                </footer>
            </div>`;
        const content = modal.querySelector('.deschat-settings-content');
        const shortcuts = document.createElement('section');
        shortcuts.className = 'deschat-settings-section deschat-settings-shortcuts';
        shortcuts.innerHTML = '<h3><i class="fa fa-th-large" aria-hidden="true"></i> Разделы мессенджера</h3>';
        const shortcutLabels = ['Контакты', 'Уведомления', 'Устройства', 'Чаты'];
        if (menu) {
            menu.querySelectorAll('a').forEach(link => {
                const label = link.textContent.trim();
                if (!shortcutLabels.includes(label)) return;
                const shortcut = link.cloneNode(true);
                shortcut.className = 'deschat-settings-link';
                shortcuts.appendChild(shortcut);
            });
        }
        if (shortcuts.querySelector('a')) content.appendChild(shortcuts);

        root.appendChild(modal);
        applyPreferences(root);

        const dialog = modal.querySelector('.deschat-settings-dialog');
        let previouslyFocused = null;
        const open = () => {
            previouslyFocused = document.activeElement;
            modal.hidden = false;
            document.body.classList.add('deschat-settings-open');
            dialog.focus();
        };
        const close = () => {
            modal.hidden = true;
            document.body.classList.remove('deschat-settings-open');
            if (previouslyFocused instanceof HTMLElement && previouslyFocused.isConnected) {
                previouslyFocused.focus();
            } else {
                settingsButton?.focus();
            }
        };

        root.querySelectorAll('[data-deschat-open-settings]').forEach(button => {
            button.addEventListener('click', open);
        });
        modal.querySelectorAll('[data-deschat-close]').forEach(button => button.addEventListener('click', close));
        modal.addEventListener('click', event => {
            if (event.target === modal) close();
        });
        dialog.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
                return;
            }

            if (event.key !== 'Tab') return;
            const focusable = [...dialog.querySelectorAll(
                'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
            )].filter(element => !element.closest('[hidden]'));
            if (!focusable.length) {
                event.preventDefault();
                dialog.focus();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        });
        modal.querySelectorAll('select').forEach(select => {
            select.addEventListener('change', () => {
                preferences[select.name] = select.value;
                persist();
                applyPreferences(root);
            });
        });
        modal.querySelector('[name="reduceMotion"]').addEventListener('change', event => {
            preferences.reduceMotion = event.target.checked;
            persist();
            applyPreferences(root);
        });
    };

    const initialize = () => {
        const root = document.getElementById('messengerAppRoot')
            || (document.body.classList.contains('deschat-standalone') ? document.body : null);
        if (!root) return;
        applyPreferences(root);
        createSettings(root);
    };

    document.addEventListener('messenger:page-mounted', initialize);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }

    window.matchMedia?.('(prefers-color-scheme: light)').addEventListener?.('change', () => {
        if (preferences.theme === 'system') initialize();
    });
})();
