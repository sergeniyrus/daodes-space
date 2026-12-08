@extends('template')

@section('title_page', __('auth.setup_keys_title'))

@section('main')
<style>
.seed-setup-box {
    background: #0b0c18;
    border: 1px solid gold;
    border-radius: 15px;
    padding: 25px;
    max-width: 680px;
    margin: 30px auto;
    text-align: center;
    color: #fff;
}
.seed-setup-box h2 { color: gold; margin-bottom: 20px; }
.seed-instruction { margin: 15px 0; line-height: 1.5; color: #a0ff08; }
.seed-setup-field {
    box-sizing: border-box;
    width: 100%; min-height: 105px; background: #1a1a1a; color: #fff;
    border: 1px solid gold; border-radius: 8px; padding: 12px; margin: 12px 0;
    font-size: 1rem; resize: vertical;
}
.seed-setup-input {
    box-sizing: border-box;
    width: 100%; background: #1a1a1a; color: #fff;
    border: 1px solid gold; border-radius: 8px; padding: 12px; margin: 12px 0;
}
.seed-setup-phrase {
    padding: 16px; margin: 12px 0; line-height: 2; overflow-wrap: anywhere;
    border: 1px solid gold; border-radius: 10px; background: #151728; color: #fff;
}
.seed-setup-check { display: flex; gap: 10px; align-items: flex-start; margin: 18px 0; text-align: left; }
.des-btn {
    display: inline-block; color: #fff; background: #0b0c18; padding: 10px 20px;
    font-size: 1rem; border: 1px solid gold; border-radius: 10px;
    text-decoration: none; margin: 8px; cursor: pointer;
}
.des-btn:disabled { opacity: .6; cursor: not-allowed; }
#seedSetupError { color: #ff6666; min-height: 1.5em; margin: 12px 0; }
#seedPassphraseNotice {
    display: none; padding: 12px; margin: 12px 0; border-radius: 8px;
    border: 1px solid #65d68a; background: #10251a; color: #a7f3bd;
    text-align: left; line-height: 1.5;
}
#seedPassphraseNotice[data-kind="error"] {
    border-color: #ff7777; background: #2a1515; color: #ffb3b3;
}
</style>

<div id="setup-keys-page" style="display:none;"></div>

<div class="seed-setup-box">
    <h2>🔑 {{ __('auth.setup_keys_title') }}</h2>

    @if(request('new_device'))
        <div style="background:#222;border:1px solid gold;border-radius:8px;padding:12px;margin-bottom:20px;color:#a0ff08;">
            {{ __('auth.seed_new_device_notice') }}
        </div>
    @endif

    @if($needsSeedMigration)
        <div style="background:#222;border:1px solid #ffb347;border-radius:8px;padding:12px;margin-bottom:20px;color:#ffcf80;">
            {{ __('auth.seed_migration_notice') }}
        </div>
        <p class="seed-instruction">
            {{ __('auth.seed_migration_intro') }}
        </p>

        <h3>{{ __('auth.seed_phrase_heading') }}</h3>
        <div id="seedPhraseDisplay" class="seed-setup-phrase" aria-live="polite">{{ __('auth.seed_generating') }}</div>
        <button type="button" class="des-btn" id="copySeedPhraseButton">{{ __('auth.seed_copy_words') }}</button>

        <label for="seedPassphraseInput" style="display:block;text-align:left;color:#a0ff08;">{{ __('auth.seed_passphrase_label') }}</label>
        <input id="seedPassphraseInput" class="seed-setup-input" type="text" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="{{ __('auth.seed_passphrase_placeholder') }}">
        <button type="button" class="des-btn" id="generateSeedPassphraseButton">{{ __('auth.seed_generate_passphrase') }}</button>
        <button type="button" class="des-btn" id="copySeedPassphraseButton">{{ __('auth.seed_copy_passphrase') }}</button>
        <p class="seed-instruction" style="color:#ffcf80;">
            {{ __('auth.seed_passphrase_save_warning') }}
        </p>

        <label for="seedPassphraseConfirm" style="display:block;text-align:left;color:#a0ff08;">{{ __('auth.seed_confirm_passphrase_label') }}</label>
        <input id="seedPassphraseConfirm" class="seed-setup-input" type="text" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="{{ __('auth.seed_confirm_passphrase_placeholder') }}">

        <label class="seed-setup-check">
            <input type="checkbox" id="seedBackupConfirmed">
            <span>{{ __('auth.seed_backup_confirm') }}</span>
        </label>
    @else
        <p class="seed-instruction">
            {{ __('auth.seed_recovery_intro') }}
        </p>

        <label for="seedPhraseInput" style="display:block;text-align:left;color:#a0ff08;">{{ __('auth.seed_words_label') }}</label>
        <textarea id="seedPhraseInput" class="seed-setup-field" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="{{ __('auth.seed_words_placeholder') }}"></textarea>
        <label for="seedPassphraseInput" style="display:block;text-align:left;color:#a0ff08;">{{ __('auth.seed_passphrase_label') }}</label>
        <input id="seedPassphraseInput" class="seed-setup-input" type="text" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="{{ __('auth.seed_passphrase_placeholder') }}">
    @endif

    @if($needsSeedMigration)
        <label for="seedCurrentPassword" style="display:block;text-align:left;color:#a0ff08;">{{ __('auth.seed_current_password_label') }}</label>
        <input id="seedCurrentPassword" class="seed-setup-input" type="password" autocomplete="current-password">
    @endif

    <div id="seedPassphraseNotice" role="status" aria-live="polite"></div>
    <div id="seedSetupError" role="alert"></div>
    <button type="button" id="confirmSeedV2Button" class="des-btn" @if($needsSeedMigration) disabled @endif>
        {{ __('auth.confirm_seed') }}
    </button>
</div>

@php
$seedSetupMessages = collect(["seed_new_device_notice","seed_migration_notice","seed_migration_intro","seed_phrase_heading","seed_generating","seed_copy_words","seed_passphrase_label","seed_passphrase_placeholder","seed_generate_passphrase","seed_show_passphrase","seed_hide_passphrase","seed_copy_passphrase","seed_passphrase_save_warning","seed_confirm_passphrase_label","seed_confirm_passphrase_placeholder","seed_backup_confirm","seed_recovery_intro","seed_words_label","seed_words_placeholder","seed_current_password_label","seed_notice_visible","seed_notice_hidden","seed_notice_copied","seed_notice_empty","seed_notice_copy_failed","seed_notice_field_missing","seed_words_copied","seed_words_copy_failed","seed_passphrase_generated","seed_phrase_generation_failed","seed_generation_error","seed_backup_required","seed_passphrase_mismatch","seed_current_password_required","seed_invalid_account_secret","seed_key_verify_failed","seed_device_key_encrypt_failed","seed_device_register_failed","seed_setup_checking","seed_setup_confirm","seed_setup_success_closing","seed_setup_failed","seed_setup_request_error","seed_setup_encrypted_locally"])->mapWithKeys(fn ($key) => [$key => __('auth.' . $key)]);
@endphp

<script>
window.DAODESSeedSetupConfig = {
    userId: @json(auth()->id()),
    intendedUrl: @json(session()->get('url.intended', '/chats')),
    needsSeedMigration: @json($needsSeedMigration),
    messages: @json($seedSetupMessages),
};

// Обработчики копирования намеренно независимы от Vite-модуля Seed V2.
// Даже если модуль не загрузился из-за ошибки импорта, кнопки остаются рабочими.
(() => {
    const successMessage = 'Скопировано в буфер обмена!';
    const failureMessage = 'Не удалось скопировать в буфер обмена. Выделите текст и скопируйте вручную.';

    const fallbackCopy = value => {
        const helper = document.createElement('textarea');
        helper.value = value;
        helper.setAttribute('readonly', '');
        helper.style.position = 'fixed';
        helper.style.top = '0';
        helper.style.left = '0';
        helper.style.width = '1px';
        helper.style.height = '1px';
        helper.style.padding = '0';
        helper.style.border = '0';
        helper.style.opacity = '0.01';
        document.body.appendChild(helper);

        let copied = false;
        try {
            helper.focus();
            helper.select();
            helper.setSelectionRange(0, helper.value.length);
            copied = document.execCommand('copy');
        } catch (error) {
            copied = false;
        } finally {
            helper.remove();
        }
        return copied;
    };

    const copyText = value => {
        if (navigator.clipboard && window.isSecureContext && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(value).then(
                () => true,
                () => fallbackCopy(value)
            );
        }
        return Promise.resolve(fallbackCopy(value));
    };

    document.getElementById('copySeedPassphraseButton')?.addEventListener('click', async () => {
        const input = document.getElementById('seedPassphraseInput');
        const value = input?.value ?? '';
        if (!value.trim()) {
            window.alert('Сначала введите или сгенерируйте секретную passphrase.');
            input?.focus();
            return;
        }

        const copied = await copyText(value);
        window.alert(copied ? successMessage : failureMessage);
    });

    document.getElementById('copySeedPhraseButton')?.addEventListener('click', async () => {
        const phrase = document.getElementById('seedPhraseDisplay')?.textContent?.trim() ?? '';
        const generatingText = window.DAODESSeedSetupConfig?.messages?.seed_generating ?? '';
        if (!phrase || phrase === generatingText.trim()) {
            window.alert('24 слова ещё генерируются. Повторите попытку через секунду.');
            return;
        }

        const copied = await copyText(phrase);
        window.alert(copied ? successMessage : failureMessage);
    });
})();
</script>
@endsection

@push('scripts')
    @vite('resources/js/seed-setup.js')
@endpush
