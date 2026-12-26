import './chat/calls-history.js';
import './chat/incoming-call-monitor.js';

/**
 * DESChat command palette: fast, keyboard-first navigation across existing routes.
 * It only uses links already rendered by the Messenger shell; no API or data access.
 */
(() => {
    'use strict';

    const initialize = () => {
        if (!document.body.classList.contains('deschat-standalone')) return;
        if (document.querySelector('[data-deschat-command-dialog]')) return;

        const dialog = document.createElement('section');
        dialog.className = 'deschat-command-backdrop';
        dialog.dataset.deschatCommandDialog = '';
        dialog.hidden = true;
        dialog.innerHTML = `
            <div class="deschat-command-dialog" role="dialog" aria-modal="true" aria-labelledby="deschatCommandTitle">
                <header class="deschat-command-heading">
                    <strong id="deschatCommandTitle">Быстрая навигация</strong>
                    <kbd>ESC</kbd>
                </header>
                <label class="deschat-command-search-wrap">
                    <span aria-hidden="true">⌕</span>
                    <input type="search" autocomplete="off" spellcheck="false"
                        placeholder="Куда перейти? Начните вводить…" aria-label="Поиск команды"
                        data-deschat-command-search>
                </label>
                <div class="deschat-command-results" role="listbox" aria-label="Команды" data-deschat-command-results></div>
                <footer class="deschat-command-hints"><span>↑ ↓ выбор</span><span>↵ открыть</span><span>Ctrl K вызвать</span></footer>
            </div>`;
        document.body.appendChild(dialog);

        const input = dialog.querySelector('[data-deschat-command-search]');
        const results = dialog.querySelector('[data-deschat-command-results]');
        let commands = [];
        let activeIndex = 0;

        const refreshCommands = () => {
            const nav = document.querySelector('.deschat-appnav');
            commands = [...(nav?.querySelectorAll('a[href]') || [])].map(link => ({
                label: link.querySelector('span:last-child')?.textContent.trim() || link.textContent.trim(),
                href: link.href,
                icon: link.querySelector('.deschat-appnav-icon')?.textContent.trim() || '↗',
                keywords: link.textContent.trim().toLocaleLowerCase(),
                action: null,
            }));
            const create = document.querySelector('.deschat-appbar-new[href]');
            if (create) commands.unshift({
                label: 'Создать новый чат', href: create.href, icon: '＋',
                keywords: 'новый чат создать группа канал личный', action: null,
            });
            commands.unshift({
                label: 'Настройки интерфейса', href: null, icon: '⚙',
                keywords: 'настройки тема цвет оформление размер плотность доступность', action: 'settings',
            });
        };

        const close = () => {
            dialog.hidden = true;
            document.body.classList.remove('deschat-command-open');
        };

        const activate = command => {
            if (!command) return;
            close();
            if (command.action === 'settings') {
                document.querySelector('[data-deschat-open-settings]')?.click();
                return;
            }
            if (command.href) window.location.assign(command.href);
        };

        const render = () => {
            const query = input.value.trim().toLocaleLowerCase();
            const matches = commands.filter(command =>
                !query || (command.label + ' ' + command.keywords).toLocaleLowerCase().includes(query)
            );
            activeIndex = Math.min(activeIndex, Math.max(0, matches.length - 1));
            results.replaceChildren();

            if (!matches.length) {
                const empty = document.createElement('p');
                empty.className = 'deschat-command-empty';
                empty.textContent = 'Ничего не найдено';
                results.appendChild(empty);
                return;
            }

            matches.forEach((command, index) => {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'deschat-command-item' + (index === activeIndex ? ' is-active' : '');
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', index === activeIndex ? 'true' : 'false');
                item.innerHTML = `<span class="deschat-command-icon" aria-hidden="true"></span><span class="deschat-command-label"></span><span class="deschat-command-enter">↵</span>`;
                item.querySelector('.deschat-command-icon').textContent = command.icon;
                item.querySelector('.deschat-command-label').textContent = command.label;
                item.addEventListener('mouseenter', () => { activeIndex = index; render(); });
                item.addEventListener('click', () => activate(command));
                results.appendChild(item);
            });
            results.querySelector('.is-active')?.scrollIntoView({ block: 'nearest' });
        };

        const open = () => {
            refreshCommands();
            input.value = '';
            activeIndex = 0;
            render();
            dialog.hidden = false;
            document.body.classList.add('deschat-command-open');
            requestAnimationFrame(() => input.focus());
        };

        document.querySelectorAll('[data-deschat-command-open]').forEach(button => button.addEventListener('click', open));
        document.addEventListener('keydown', event => {
            const shortcut = (event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k';
            if (shortcut) {
                event.preventDefault();
                dialog.hidden ? open() : close();
                return;
            }
            if (dialog.hidden) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const count = results.querySelectorAll('[role="option"]').length;
                if (count) {
                    activeIndex = (activeIndex + (event.key === 'ArrowDown' ? 1 : -1) + count) % count;
                    render();
                }
            } else if (event.key === 'Enter') {
                event.preventDefault();
                const filtered = commands.filter(command => {
                    const q = input.value.trim().toLocaleLowerCase();
                    return !q || (command.label + ' ' + command.keywords).toLocaleLowerCase().includes(q);
                });
                activate(filtered[activeIndex]);
            }
        });
        input.addEventListener('input', () => { activeIndex = 0; render(); });
        dialog.addEventListener('click', event => { if (event.target === dialog) close(); });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
})();
