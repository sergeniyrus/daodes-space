import assert from 'node:assert/strict';
import test from 'node:test';
import { CALL_SOUND_PATTERNS, createCallAudioController } from '../resources/js/chat/call-audio.js';

test('incoming and outgoing call sounds use different cadences', () => {
    assert.deepEqual(CALL_SOUND_PATTERNS.incoming.map(item => item.duration), [900, 300, 900, 2600]);
    assert.deepEqual(CALL_SOUND_PATTERNS.outgoing.map(item => item.duration), [2000, 4000]);
    assert.notDeepEqual(CALL_SOUND_PATTERNS.incoming, CALL_SOUND_PATTERNS.outgoing);
});

test('call audio resumes the context, starts two tones and stops cleanly', async () => {
    const scheduled = [];
    const cancelled = [];
    const oscillators = [];
    const gainValues = [];
    class FakeAudioContext {
        state = 'suspended';
        currentTime = 1;
        destination = {};
        async resume() { this.state = 'running'; }
        createGain() {
            return {
                gain: {
                    value: 0,
                    cancelScheduledValues() {},
                    setValueAtTime(value) { gainValues.push(value); },
                },
                connect() {},
                disconnect() {},
            };
        }
        createOscillator() {
            const oscillator = {
                type: '',
                frequency: { value: 0 },
                stopped: false,
                connect() {},
                start() {},
                stop() { this.stopped = true; },
                disconnect() {},
            };
            oscillators.push(oscillator);
            return oscillator;
        }
    }

    const audio = createCallAudioController({
        AudioContextClass: FakeAudioContext,
        schedule(callback, delay) {
            scheduled.push({ callback, delay });
            return scheduled.length;
        },
        cancel(id) { cancelled.push(id); },
    });

    assert.equal(await audio.start('incoming'), true);
    assert.equal(oscillators.length, 2);
    assert.deepEqual(oscillators.map(item => item.frequency.value), [440, 480]);
    assert.deepEqual(scheduled.map(item => item.delay), [4700]);
    assert.deepEqual(gainValues, [0.14, 0, 0.14, 0]);

    audio.stop();
    assert.deepEqual(cancelled, [1]);
    assert.ok(oscillators.every(item => item.stopped));
});
