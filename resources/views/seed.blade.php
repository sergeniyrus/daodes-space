@extends('template')

@section('title_page', __('seed.title_page'))

@section('main')
<style>
    .seed-v2-wrap {
        max-width: 760px;
        margin: 24px auto;
        padding: 24px;
        color: #fff;
        background: #0b0c18;
        border: 1px solid gold;
        border-radius: 16px;
        text-align: center;
    }
    .seed-v2-wrap h2 { color: #a0ff08; font-size: 1.25rem; margin-bottom: 14px; }
    .seed-v2-warning { color: #ff7777; margin: 12px 0 20px; line-height: 1.55; }
    .seed-v2-phrase {
        padding: 16px;
        border: 1px solid gold;
        border-radius: 10px;
        background: #151728;
        color: #fff;
        line-height: 2;
        overflow-wrap: anywhere;
        user-select: text;
    }
    .seed-v2-field { display: block; width: 100%; min-height: 86px; margin: 10px 0; padding: 12px; color: #fff; background: #171717; border: 1px solid #a0ff08; border-radius: 8px; box-sizing: border-box; }
    .seed-v2-secret { min-height: 46px; height: 46px; resize: none; }
    .seed-v2-button {
        display: inline-block; margin: 8px; padding: 10px 18px; color: #fff;
        background: #0b0c18; border: 1px solid gold; border-radius: 10px; cursor: pointer;
    }
    .seed-v2-button:disabled { opacity: .55; cursor: not-allowed; }
    .seed-v2-label { display: block; margin-top: 20px; color: #a0ff08; text-align: left; }
    .seed-v2-check { display: flex; gap: 10px; align-items: flex-start; margin: 18px 0; text-align: left; }
    #seedRegistrationError { color: #ff7777; min-height: 1.4em; margin-top: 12px; }
</style>

<div class="seed-v2-wrap">
    <img src="/img/main/img_avatar.jpg" alt="Avatar" class="avatar">
    <h2>Ваша новая сид-фраза DAODES</h2>
    <p class="seed-v2-warning">
        Сохраните отдельно все 24 слова и секретную passphrase. Они не отправляются на сервер.
        Потеря любого из двух секретов означает невозможность восстановить ключи аккаунта.
        Не отправляйте их никому и не храните в облачных заметках.
    </p>

    <form id="seedRegistrationForm" method="POST" action="{{ route('seed.save') }}">
        @csrf
        <input type="hidden" name="public_key" id="seedV2PublicKey">
        <input type="hidden" name="challenge_response" id="seedV2ChallengeResponse">

        <h3>24 слова BIP-39</h3>
        <div id="seedV2Mnemonic" class="seed-v2-phrase" aria-live="polite">Генерация криптографически стойкой фразы…</div>
        <button type="button" class="seed-v2-button" id="copySeedV2Mnemonic">Скопировать 24 слова</button>

        <label class="seed-v2-label" for="seedV2Passphrase">
            Отдельная секретная passphrase — минимум 6 разных слов BIP-39
        </label>
        <textarea id="seedV2Passphrase" class="seed-v2-field" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="Введите минимум 6 разных слов из списка BIP-39 или используйте генератор. Надёжнее всего — сгенерированные слова."></textarea>
        <button type="button" class="seed-v2-button" id="generateSeedV2Passphrase">Сгенерировать 6 случайных слов</button>
        <button type="button" class="seed-v2-button" id="copySeedV2Passphrase">Скопировать passphrase</button>

        <label class="seed-v2-label" for="seedV2PassphraseConfirm">Повторите passphrase для проверки</label>
        <input id="seedV2PassphraseConfirm" class="seed-v2-field seed-v2-secret" type="password" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="Повторите те же слова">

        <label class="seed-v2-check">
            <input type="checkbox" id="seedV2BackupConfirmed">
            <span>Я сохранил(а) 24 слова и passphrase отдельно и понимаю, что DAODES не сможет восстановить их за меня.</span>
        </label>

        <div id="seedRegistrationError" role="alert"></div>
        <button type="submit" class="seed-v2-button" id="saveSeedV2Button" disabled>
            Подтвердить и создать аккаунт
        </button>
    </form>
</div>
@endsection

@push('scripts')
    @vite('resources/js/seed-registration.js')
@endpush
