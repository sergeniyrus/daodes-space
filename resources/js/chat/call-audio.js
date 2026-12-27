export const CALL_SOUND_PATTERNS = Object.freeze({
    incoming: Object.freeze([
        Object.freeze({ volume: 0.14, duration: 900 }),
        Object.freeze({ volume: 0, duration: 300 }),
        Object.freeze({ volume: 0.14, duration: 900 }),
        Object.freeze({ volume: 0, duration: 2600 }),
    ]),
    outgoing: Object.freeze([
        Object.freeze({ volume: 0.07, duration: 2000 }),
        Object.freeze({ volume: 0, duration: 4000 }),
    ]),
});

export function createCallAudioController({
    AudioContextClass,
    schedule = setTimeout,
    cancel = clearTimeout,
} = {}) {
    let context = null;
    let gain = null;
    let oscillators = [];
    let timer = null;
    let activeKind = null;

    const unlock = async () => {
        if (!AudioContextClass) return false;
        try {
            context ||= new AudioContextClass();
            if (context.state !== 'running') await context.resume();
            return context.state === 'running';
        } catch {
            return false;
        }
    };

    const stop = () => {
        if (timer !== null) cancel(timer);
        timer = null;
        activeKind = null;
        if (gain && context) {
            try {
                gain.gain.cancelScheduledValues(context.currentTime);
                gain.gain.setValueAtTime(0, context.currentTime);
            } catch { /* AudioContext may already be closed. */ }
        }
        oscillators.forEach(oscillator => {
            try { oscillator.stop(); } catch { /* Already stopped. */ }
            try { oscillator.disconnect(); } catch { /* Already disconnected. */ }
        });
        oscillators = [];
        if (gain) {
            try { gain.disconnect(); } catch { /* Already disconnected. */ }
            gain = null;
        }
    };

    const start = async kind => {
        stop();
        if (kind !== 'incoming' && kind !== 'outgoing') return false;
        if (!await unlock()) return false;

        try {
            activeKind = kind;
            gain = context.createGain();
            gain.gain.value = 0;
            gain.connect(context.destination);

            [440, 480].forEach(frequency => {
                const oscillator = context.createOscillator();
                oscillator.type = 'sine';
                oscillator.frequency.value = frequency;
                oscillator.connect(gain);
                oscillator.start();
                oscillators.push(oscillator);
            });

            const pattern = CALL_SOUND_PATTERNS[kind];
            const cycleDuration = pattern.reduce((total, phase) => total + phase.duration, 0);
            const playCycle = () => {
                if (activeKind !== kind || !gain || context.state !== 'running') return;
                let at = context.currentTime;
                pattern.forEach(phase => {
                    gain.gain.setValueAtTime(phase.volume, at);
                    at += phase.duration / 1000;
                });
                timer = schedule(playCycle, cycleDuration);
            };
            playCycle();
            return true;
        } catch {
            stop();
            return false;
        }
    };

    return { unlock, start, stop };
}
