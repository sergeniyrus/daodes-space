const enabled = new URLSearchParams(window.location.search).get('debug_audio') === '1';
let panel = null;
const state = {};

function render() {
    if (!enabled || !document.body) return;
    if (!panel) {
        panel = document.createElement('pre');
        panel.id = 'daodes-audio-debug';
        panel.style.cssText = 'position:fixed;z-index:2147483647;right:10px;bottom:10px;max-width:min(520px,calc(100vw - 20px));max-height:45vh;overflow:auto;margin:0;padding:12px;border:1px solid #00e5ff;border-radius:10px;background:rgba(5,12,24,.96);color:#e8f7ff;font:12px/1.45 monospace;white-space:pre-wrap;pointer-events:none;box-shadow:0 4px 24px #0009';
        document.body.appendChild(panel);
    }
    panel.textContent = 'DAODES AUDIO DIAGNOSTICS (debug_audio=1)\\n'
        + Object.entries(state).map(([key, value]) => key + ': ' + (
            typeof value === 'object' ? JSON.stringify(value) : String(value)
        )).join('\\n');
}

export function updateChatAudioDebug(event, details = {}) {
    if (!enabled) return;
    Object.assign(state, details, { lastEvent: event, updatedAt: new Date().toLocaleTimeString() });
    render();
}

export function attachChatAudioDebug(audio) {
    if (!enabled || !audio || audio.dataset.daodesAudioDebugAttached === '1') return;
    audio.dataset.daodesAudioDebugAttached = '1';
    ['loadstart', 'loadedmetadata', 'loadeddata', 'canplay', 'play', 'playing', 'pause', 'ended', 'error', 'stalled'].forEach(type => {
        audio.addEventListener(type, () => updateChatAudioDebug('audio-' + type, {
            audioPaused: audio.paused,
            audioMuted: audio.muted,
            audioVolume: audio.volume,
            audioTime: Number(audio.currentTime.toFixed(2)),
            audioReadyState: audio.readyState,
            audioNetworkState: audio.networkState,
            audioError: audio.error ? audio.error.code : null,
        }));
    });
    updateChatAudioDebug('audio-attached', {
        audioSrc: audio.currentSrc || audio.querySelector('source')?.src || '',
        audioPaused: audio.paused,
        audioMuted: audio.muted,
        audioVolume: audio.volume,
        audioReadyState: audio.readyState,
        audioNetworkState: audio.networkState,
        audioError: audio.error ? audio.error.code : null,
    });
}
