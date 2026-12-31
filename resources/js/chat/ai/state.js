export function createInitialDesChatAiState() {
    return {
        isOpen: false,
        prompt: '',
        context: '',
        status: 'idle',
        response: '',
    };
}

export function transitionDesChatAiState(state, action) {
    switch (action?.type) {
        case 'OPEN':
            return { ...state, isOpen: true };

        case 'CLOSE':
            return createInitialDesChatAiState();

        case 'SET_PROMPT':
            return { ...state, prompt: String(action.value ?? ''), response: '', status: 'idle' };

        case 'SET_CONTEXT':
            return { ...state, context: String(action.value ?? ''), response: '', status: 'idle' };

        case 'SUBMIT':
            if (!state.prompt.trim() || state.status === 'submitting') return state;
            return { ...state, status: 'submitting', response: '' };

        case 'COMPLETE':
            if (state.status !== 'submitting') return state;
            return { ...state, status: 'completed', response: String(action.value ?? '') };

        case 'CANCEL':
            return { ...state, status: 'cancelled', response: '' };

        case 'CLEAR':
            return { ...state, prompt: '', context: '', response: '', status: 'idle' };

        case 'ERROR':
            return { ...state, status: 'error', response: String(action.value ?? 'Не удалось выполнить запрос.') };

        default:
            return state;
    }
}
