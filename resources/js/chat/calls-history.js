(() => {
    'use strict';
    const list = document.getElementById('callHistoryList');
    const status = document.getElementById('callHistoryStatus');
    if (!list || !status) return;

    const statusLabels = {
        ringing: 'Вызываем', accepted: 'Состоялся', rejected: 'Отклонён',
        ended: 'Завершён', missed: 'Пропущен', cancelled: 'Отменён',
    };
    const formatDuration = seconds => {
        const value = Math.max(0, Number(seconds) || 0);
        const minutes = Math.floor(value / 60);
        const remainder = value % 60;
        return minutes ? minutes + ' мин ' + remainder + ' сек' : remainder + ' сек';
    };
    const makeText = (tag, value, styles = {}) => {
        const node = document.createElement(tag);
        node.textContent = value;
        Object.assign(node.style, styles);
        return node;
    };
    const render = calls => {
        list.replaceChildren();
        if (!calls.length) {
            status.textContent = 'История звонков пока пуста.';
            return;
        }
        status.textContent = 'Последние ' + calls.length + ' звонков';
        for (const call of calls) {
            const row = document.createElement('article');
            Object.assign(row.style, {
                display: 'flex', alignItems: 'center', justifyContent: 'space-between',
                gap: '14px', flexWrap: 'wrap', padding: '14px',
                border: '1px solid rgba(148,163,184,.18)', borderRadius: '14px',
                background: 'rgba(255,255,255,.025)',
            });
            const details = document.createElement('div');
            details.append(makeText('strong',
                (call.call_type === 'video' ? 'Видеозвонок' : 'Аудиозвонок') + ' · ' + (call.peer_name || 'Пользователь'),
                { display: 'block', color: '#edf4ff' }));
            details.append(makeText('div',
                (call.direction === 'outgoing' ? 'Исходящий' : 'Входящий') + ' · ' + (statusLabels[call.status] || 'Звонок'),
                { marginTop: '5px', color: call.status === 'missed' ? '#ff9caa' : '#9eacc2', fontSize: '.9rem' }));
            details.append(makeText('div',
                new Date(call.created_at).toLocaleString('ru-RU') + (Number(call.duration_seconds) > 0 ? ' · ' + formatDuration(call.duration_seconds) : ''),
                { marginTop: '4px', color: '#8493aa', fontSize: '.82rem' }));
            const link = document.createElement('a');
            link.href = '/chats/' + encodeURIComponent(call.chat_id);
            link.textContent = 'Открыть чат';
            Object.assign(link.style, { color: '#00d9ee', textDecoration: 'none', whiteSpace: 'nowrap' });
            row.append(details, link);
            list.appendChild(row);
        }
    };

    fetch('/calls/history', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(response => {
            if (!response.ok) throw new Error('Не удалось загрузить историю звонков.');
            return response.json();
        })
        .then(payload => render(Array.isArray(payload.calls) ? payload.calls : []))
        .catch(error => {
            status.textContent = error instanceof Error ? error.message : 'Ошибка загрузки истории звонков.';
        });
})();
