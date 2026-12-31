import { createInitialDesChatAiState, transitionDesChatAiState } from './state.js';

const STYLE_ID = 'deschat-ai-workspace-styles';

function createElement(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== undefined) element.textContent = text;
    return element;
}

function addStyles() {
    if (document.getElementById(STYLE_ID)) return;

    const style = createElement('style');
    style.id = STYLE_ID;
    style.textContent = `
        .deschat-ai-trigger {
            display: inline-flex; align-items: center; gap: 8px; margin: 0 0 12px;
            padding: 9px 14px; border: 1px solid rgba(0,229,255,.45); border-radius: 12px;
            color: #00e5ff; background: rgba(0,229,255,.07); font: inherit; cursor: pointer;
        }
        .deschat-ai-trigger:hover { background: rgba(0,229,255,.14); }
        .deschat-ai-backdrop {
            position: fixed; inset: 0; z-index: 12000; display: flex; justify-content: flex-end;
            background: rgba(0,0,0,.58); backdrop-filter: blur(3px);
        }
        .deschat-ai-backdrop[hidden] { display: none; }
        .deschat-ai-panel {
            display: flex; flex-direction: column; width: min(460px, 100%); height: 100%;
            padding: 20px; box-sizing: border-box; overflow: auto; color: #f3f4f6;
            background: linear-gradient(155deg,#111827,#090d18); border-left: 1px solid rgba(0,229,255,.35);
            box-shadow: -12px 0 40px rgba(0,0,0,.35);
        }
        .deschat-ai-head { display:flex; align-items:center; justify-content:space-between; gap:12px; }
        .deschat-ai-head h2 { margin:0; color:#ffd700; font-size:1.2rem; }
        .deschat-ai-close,.deschat-ai-action {
            min-height:40px; padding:8px 13px; border:1px solid rgba(0,229,255,.35);
            border-radius:9px; color:#e5e7eb; background:#172033; cursor:pointer;
        }
        .deschat-ai-note {
            margin:14px 0; padding:11px 12px; border:1px solid rgba(255,215,0,.28);
            border-radius:10px; color:#d1d5db; background:rgba(255,215,0,.055); font-size:.86rem; line-height:1.45;
        }
        .deschat-ai-label { display:block; margin:14px 0 6px; color:#9fefff; font-size:.9rem; }
        .deschat-ai-field {
            width:100%; min-height:94px; padding:11px; box-sizing:border-box; resize:vertical;
            border:1px solid rgba(0,229,255,.28); border-radius:10px; outline:none;
            color:#f9fafb; background:#080d18; font:inherit; line-height:1.45;
        }
        .deschat-ai-field:focus { border-color:#00e5ff; box-shadow:0 0 0 2px rgba(0,229,255,.12); }
        .deschat-ai-context { min-height:70px; }
        .deschat-ai-actions { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; }
        .deschat-ai-primary { color:#08111a; background:linear-gradient(135deg,#ffd700,#ffb300); border-color:#ffd700; font-weight:700; }
        .deschat-ai-primary:disabled { opacity:.45; cursor:not-allowed; }
        .deschat-ai-output {
            min-height:72px; margin-top:16px; padding:13px; white-space:pre-wrap; overflow-wrap:anywhere;
            border:1px solid rgba(0,229,255,.2); border-radius:10px; background:rgba(0,229,255,.045);
        }
        .deschat-ai-status { min-height:1.3em; margin-top:8px; color:#9ca3af; font-size:.82rem; }
        @media(max-width:600px) {
            .deschat-ai-panel { padding:16px; border-left:0; }
            .deschat-ai-trigger { width:100%; justify-content:center; }
        }
    `;
    document.head.append(style);
}

export function mountDesChatAiWorkspace({ root = document.querySelector('[data-messenger-root]') } = {}) {
    const form = root?.querySelector('#messageForm');
    if (!root || !form || root.querySelector('[data-deschat-ai-root]')) return () => {};

    addStyles();

    let state = createInitialDesChatAiState();
    let pendingTimer = null;

    const trigger = createElement('button', 'deschat-ai-trigger', '✦ DES AI');
    trigger.type = 'button';
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-controls', 'deschatAiBackdrop');
    trigger.setAttribute('aria-label', 'Открыть DES AI — демонстрационный режим');

    const backdrop = createElement('div', 'deschat-ai-backdrop');
    backdrop.id = 'deschatAiBackdrop';
    backdrop.hidden = true;
    backdrop.dataset.deschatAiRoot = 'true';

    const panel = createElement('section', 'deschat-ai-panel');
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'true');
    panel.setAttribute('aria-labelledby', 'deschatAiTitle');

    const header = createElement('div', 'deschat-ai-head');
    const title = createElement('h2', '', '✦ DES AI');
    title.id = 'deschatAiTitle';
    const close = createElement('button', 'deschat-ai-close', 'Закрыть');
    close.type = 'button';
    header.append(title, close);

    const note = createElement('p', 'deschat-ai-note',
        'Демонстрационный интерфейс. Модель и серверное подключение отключены. Ничего из этого окна не отправляется в сеть. Контекст по умолчанию пуст.');
    note.id = 'deschatAiDescription';
    panel.setAttribute('aria-describedby', note.id);
    const promptLabel = createElement('label', 'deschat-ai-label', 'Ваш запрос');
    promptLabel.htmlFor = 'deschatAiPrompt';
    const prompt = createElement('textarea', 'deschat-ai-field');
    prompt.id = 'deschatAiPrompt';
    prompt.placeholder = 'Напишите, с чем помочь…';
    prompt.maxLength = 8000;

    const contextLabel = createElement('label', 'deschat-ai-label', 'Контекст (необязательно, только вручную)');
    contextLabel.htmlFor = 'deschatAiContext';
    const context = createElement('textarea', 'deschat-ai-field deschat-ai-context');
    context.id = 'deschatAiContext';
    context.placeholder = 'Вставьте сюда только тот текст, которым готовы поделиться. Автоматического чтения переписки нет.';
    context.maxLength = 12000;
    const contextPreviewLabel = createElement('div', 'deschat-ai-label', 'Предпросмотр контекста');
    const contextPreview = createElement('div', 'deschat-ai-output', 'Контекст пуст — переписка не прикреплена.');
    contextPreview.id = 'deschatAiContextPreview';
    contextPreview.setAttribute('aria-label', 'Точный текст контекста, который будет включён в запрос');

    const actions = createElement('div', 'deschat-ai-actions');
    const send = createElement('button', 'deschat-ai-action deschat-ai-primary', 'Проверить демо');
    send.type = 'button';
    const cancel = createElement('button', 'deschat-ai-action', 'Отменить');
    cancel.type = 'button';
    const clear = createElement('button', 'deschat-ai-action', 'Очистить');
    clear.type = 'button';
    actions.append(send, cancel, clear);

    const status = createElement('div', 'deschat-ai-status');
    status.setAttribute('role', 'status');
    status.setAttribute('aria-live', 'polite');
    const output = createElement('div', 'deschat-ai-output', 'Ответ демонстрационного режима появится здесь.');
    output.setAttribute('aria-label', 'Ответ DES AI');

    panel.append(header, note, promptLabel, prompt, contextLabel, context, contextPreviewLabel, contextPreview, actions, status, output);
    backdrop.append(panel);

    const render = () => {
        backdrop.hidden = !state.isOpen;
        trigger.setAttribute('aria-expanded', state.isOpen ? 'true' : 'false');
        if (prompt.value !== state.prompt) prompt.value = state.prompt;
        if (context.value !== state.context) context.value = state.context;
        contextPreview.textContent = state.context.trim()
            ? state.context
            : 'Контекст пуст — переписка не прикреплена.';
        const isSubmitting = state.status === 'submitting';
        prompt.disabled = isSubmitting;
        context.disabled = isSubmitting;
        send.disabled = !state.prompt.trim() || isSubmitting;
        cancel.disabled = !isSubmitting;
        status.textContent = ({
            idle: 'Готово к локальной демонстрации.',
            submitting: 'Выполняется локальная демонстрация…',
            completed: 'Готово. Запрос не покидал браузер.',
            cancelled: 'Демонстрация отменена.',
            error: 'Ошибка локальной демонстрации.',
        })[state.status] || '';
        if (state.response) output.textContent = state.response;
        else if (state.status === 'idle') output.textContent = 'Ответ демонстрационного режима появится здесь.';
        else if (state.status === 'cancelled') output.textContent = 'Операция отменена.';
    };

    const dispatch = action => {
        state = transitionDesChatAiState(state, action);
        render();
    };

    const open = () => {
        dispatch({ type: 'OPEN' });
        // Focus a non-editable dialog control so opening DES AI never summons
        // the mobile keyboard or steals focus into the prompt.
        close.focus({ preventScroll: true });
    };
    const closePanel = () => {
        if (pendingTimer !== null) {
            window.clearTimeout(pendingTimer);
            pendingTimer = null;
        }
        dispatch({ type: 'CLOSE' });
        trigger.focus({ preventScroll: true });
    };

    trigger.addEventListener('click', open);
    close.addEventListener('click', closePanel);
    backdrop.addEventListener('click', event => {
        if (event.target === backdrop) closePanel();
    });
    prompt.addEventListener('input', () => dispatch({ type: 'SET_PROMPT', value: prompt.value }));
    context.addEventListener('input', () => dispatch({ type: 'SET_CONTEXT', value: context.value }));
    send.addEventListener('click', () => {
        if (!state.prompt.trim() || state.status === 'submitting') return;
        dispatch({ type: 'SUBMIT' });
        pendingTimer = window.setTimeout(() => {
            pendingTimer = null;
            const hasContext = Boolean(state.context.trim());
            dispatch({
                type: 'COMPLETE',
                value: hasContext
                    ? 'Это локальный макет DES AI. Введённый контекст отображён только в интерфейсе; модель не запускалась и данные не отправлялись. Следующий этап — подключение согласованного серверного адаптера.'
                    : 'Это локальный макет DES AI. Запрос обработан демонстрационным сценарием; модель не запускалась и данные не отправлялись. Следующий этап — подключение согласованного серверного адаптера.',
            });
        }, 180);
    });
    cancel.addEventListener('click', () => {
        if (pendingTimer !== null) {
            window.clearTimeout(pendingTimer);
            pendingTimer = null;
        }
        dispatch({ type: 'CANCEL' });
    });
    clear.addEventListener('click', () => dispatch({ type: 'CLEAR' }));

    const onKeyDown = event => {
        if (backdrop.hidden) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            closePanel();
            return;
        }

        if (event.key !== 'Tab') return;

        const focusable = [...panel.querySelectorAll(
            'button:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        )].filter(element => !element.hidden);
        if (focusable.length === 0) {
            event.preventDefault();
            panel.focus();
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || !panel.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !panel.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    };
    document.addEventListener('keydown', onKeyDown);

    form.parentElement?.insertBefore(trigger, form);
    root.append(backdrop);
    render();

    return () => {
        if (pendingTimer !== null) window.clearTimeout(pendingTimer);
        pendingTimer = null;
        document.removeEventListener('keydown', onKeyDown);
        trigger.remove();
        backdrop.remove();
    };
}
