import { readFileSync } from 'node:fs';
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    createInitialDesChatAiState,
    transitionDesChatAiState,
} from '../resources/js/chat/ai/state.js';

test('DES AI starts closed with no implicit chat context', () => {
    const state = createInitialDesChatAiState();

    assert.equal(state.isOpen, false);
    assert.equal(state.context, '');
    assert.equal(state.prompt, '');
    assert.equal(state.status, 'idle');
});

test('DES AI context is only present after explicit user input', () => {
    const initial = createInitialDesChatAiState();
    const next = transitionDesChatAiState(initial, {
        type: 'SET_CONTEXT',
        value: 'user-selected synthetic text',
    });

    assert.equal(initial.context, '');
    assert.equal(next.context, 'user-selected synthetic text');
});

test('DES AI does not submit an empty prompt', () => {
    const state = createInitialDesChatAiState();
    assert.equal(transitionDesChatAiState(state, { type: 'SUBMIT' }), state);
});

test('DES AI accepts completion only after a submitted request', () => {
    const state = createInitialDesChatAiState();
    const ignored = transitionDesChatAiState(state, { type: 'COMPLETE', value: 'unexpected' });
    assert.equal(ignored.status, 'idle');

    const ready = transitionDesChatAiState(state, { type: 'SET_PROMPT', value: 'synthetic test prompt' });
    const submitting = transitionDesChatAiState(ready, { type: 'SUBMIT' });
    const completed = transitionDesChatAiState(submitting, { type: 'COMPLETE', value: 'local demo' });
    assert.equal(completed.status, 'completed');
    assert.equal(completed.response, 'local demo');
});

test('closing DES AI clears the in-memory transcript and context', () => {
    const state = {
        ...createInitialDesChatAiState(),
        isOpen: true,
        prompt: 'temporary prompt',
        context: 'temporary context',
        response: 'temporary response',
        status: 'completed',
    };
    const closed = transitionDesChatAiState(state, { type: 'CLOSE' });

    assert.equal(closed.isOpen, false);
    assert.equal(closed.prompt, '');
    assert.equal(closed.context, '');
    assert.equal(closed.response, '');
    assert.equal(closed.status, 'idle');
});

test('DES AI clear removes user content without closing workspace', () => {
    const state = {
        ...createInitialDesChatAiState(),
        isOpen: true,
        prompt: 'temporary prompt',
        context: 'temporary context',
        response: 'temporary response',
        status: 'completed',
    };
    const cleared = transitionDesChatAiState(state, { type: 'CLEAR' });

    assert.equal(cleared.isOpen, true);
    assert.equal(cleared.prompt, '');
    assert.equal(cleared.context, '');
    assert.equal(cleared.response, '');
});

test('DES AI workspace is local-only and renders untrusted content as text', () => {
    const source = readFileSync(new URL('../resources/js/chat/ai/index.js', import.meta.url), 'utf8');

    assert.match(source, /textContent/);
    assert.doesNotMatch(source, /\.innerHTML\s*=/);
    assert.doesNotMatch(source, /\blocalStorage\b/);
    assert.doesNotMatch(source, /\bindexedDB\b/);
    assert.doesNotMatch(source, /\bfetch\s*\(/);
});

test('DES AI rejects stale completion after cancellation', () => {
    const ready = transitionDesChatAiState(createInitialDesChatAiState(), {
        type: 'SET_PROMPT',
        value: 'synthetic test prompt',
    });
    const submitting = transitionDesChatAiState(ready, { type: 'SUBMIT' });
    const cancelled = transitionDesChatAiState(submitting, { type: 'CANCEL' });
    const staleCompletion = transitionDesChatAiState(cancelled, {
        type: 'COMPLETE',
        value: 'must not appear',
    });

    assert.equal(cancelled.status, 'cancelled');
    assert.equal(staleCompletion.status, 'cancelled');
    assert.equal(staleCompletion.response, '');
});

test('DES AI dialog exposes a description and locks editable fields during submission', () => {
    const source = readFileSync(new URL('../resources/js/chat/ai/index.js', import.meta.url), 'utf8');

    assert.match(source, /aria-describedby/);
    assert.match(source, /close\.focus\(\{ preventScroll: true \}\)/);
    assert.doesNotMatch(source, /prompt\.focus\(/);
    assert.match(source, /prompt\.disabled = isSubmitting/);
    assert.match(source, /context\.disabled = isSubmitting/);
    assert.match(source, /if \(event\.key !== 'Tab'\) return/);
});
