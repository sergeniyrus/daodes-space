import assert from 'node:assert/strict';
import test from 'node:test';
import { acquireCallMedia } from '../resources/js/chat/call-media.js';

test('video call falls back to microphone when no camera is available', async () => {
    const audioStream = { id: 'audio-only', getVideoTracks: () => [] };
    const calls = [];
    const mediaDevices = {
        async getUserMedia(constraints) {
            calls.push(constraints);
            if (constraints.video) throw Object.assign(new Error('No camera'), { name: 'NotFoundError' });
            return audioStream;
        },
    };

    const result = await acquireCallMedia(mediaDevices, true);

    assert.equal(result.stream, audioStream);
    assert.equal(result.videoUnavailable, true);
    assert.equal(calls.length, 2);
    assert.equal(calls[0].audio, true);
    assert.notEqual(calls[0].video, false);
    assert.equal(calls[1].audio, true);
    assert.equal(calls[1].video, false);
});

test('audio call requests microphone only and does not retry', async () => {
    const audioStream = { id: 'audio-only' };
    const calls = [];
    const mediaDevices = {
        async getUserMedia(constraints) {
            calls.push(constraints);
            return audioStream;
        },
    };

    const result = await acquireCallMedia(mediaDevices, false);

    assert.equal(result.stream, audioStream);
    assert.equal(result.videoUnavailable, false);
    assert.deepEqual(calls, [{ audio: true, video: false }]);
});

test('video call still fails when microphone-only capture also fails', async () => {
    const calls = [];
    const mediaDevices = {
        async getUserMedia(constraints) {
            calls.push(constraints);
            throw new Error(constraints.video ? 'No camera' : 'Microphone denied');
        },
    };

    await assert.rejects(() => acquireCallMedia(mediaDevices, true), /Microphone denied/);
    assert.equal(calls.length, 2);
});

test('video call keeps video enabled when camera capture succeeds', async () => {
    const videoStream = { id: 'audio-video', getVideoTracks: () => [{ id: 'camera' }] };
    const calls = [];
    const mediaDevices = {
        async getUserMedia(constraints) {
            calls.push(constraints);
            return videoStream;
        },
    };

    const result = await acquireCallMedia(mediaDevices, true);

    assert.equal(result.stream, videoStream);
    assert.equal(result.videoUnavailable, false);
    assert.equal(calls.length, 1);
    assert.notEqual(calls[0].video, false);
});
