(() => {
    'use strict';
    if (!document.body.classList.contains('deschat-standalone')) return;
    let active = true;
    let inFlight = false;
    let timer = null;
    let lastCallId = null;

    const currentChatId = () => {
        const match = window.location.pathname.match(/^\/chats\/(\d+)\/?$/);
        return match ? Number(match[1]) : null;
    };

    const poll = async () => {
        if (!active) return;
        if (document.visibilityState === 'hidden' || inFlight) {
            timer = window.setTimeout(poll, 4000);
            return;
        }
        inFlight = true;
        try {
            const response = await fetch('/calls/active', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (response.ok) {
                const payload = await response.json();
                const call = payload.call;
                if (!call) {
                    lastCallId = null;
                } else if (Number(call.id) !== lastCallId && Number(call.chat_id) !== currentChatId()) {
                    lastCallId = Number(call.id);
                    window.location.assign('/chats/' + encodeURIComponent(call.chat_id) + '?incoming_call=' + encodeURIComponent(call.id));
                    return;
                }
            }
        } catch {
            // Retry after transient network failures without interrupting the current page.
        } finally {
            inFlight = false;
            if (active) timer = window.setTimeout(poll, 3500);
        }
    };

    const onVisibility = () => {
        if (document.visibilityState === 'visible' && active) {
            if (timer) window.clearTimeout(timer);
            void poll();
        }
    };

    document.addEventListener('visibilitychange', onVisibility);
    window.addEventListener('pagehide', () => {
        active = false;
        if (timer) window.clearTimeout(timer);
        document.removeEventListener('visibilitychange', onVisibility);
    }, { once: true });
    void poll();
})();
