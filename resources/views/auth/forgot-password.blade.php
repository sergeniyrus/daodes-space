@extends('template')

@section('title_page', __('forgot.title'))

@section('main')
<style>
    .seed-recovery-box { max-width: 680px; margin: 24px auto; padding: 24px; color: #fff; background: #0b0c18; border: 1px solid gold; border-radius: 16px; text-align: center; }
    .seed-recovery-box h1 { color: #a0ff08; font-size: 1.4rem; margin-bottom: 16px; }
    .seed-recovery-box label { display: block; margin: 16px 0 6px; color: #a0ff08; text-align: left; }
    .seed-recovery-box input, .seed-recovery-box textarea { box-sizing: border-box; width: 100%; padding: 12px; color: #fff; background: #171717; border: 1px solid #a0ff08; border-radius: 8px; }
    .seed-recovery-box textarea { min-height: 110px; resize: vertical; }
    .seed-recovery-box button { margin: 14px 0; padding: 11px 20px; color: #fff; background: #0b0c18; border: 1px solid gold; border-radius: 9px; cursor: pointer; }
    .seed-recovery-warning { color: #ffcf80; line-height: 1.5; text-align: left; }
    #seedRecoveryError { min-height: 1.5em; color: #ff7777; }
    .seed-recovery-status { color: #a0ff08; }
</style>
<div class="header">
    <img src="/img/main/img_avatar.jpg" alt="Avatar" class="avatar">
    <div class="seed-recovery-box">
        @if (session('status')) <p class="seed-recovery-status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p style="color:#ff7777">{{ $errors->first() }}</p> @endif
        <h1>{{ __('forgot.title') }}</h1>
        <p class="seed-recovery-warning">
            Для восстановления нужны ваши 24 слова BIP-39 и отдельная секретная passphrase.
            Оба секрета проверяются только в браузере и не отправляются на сервер.
            Для аккаунтов, которые ещё не перешли на Seed V2, этот способ пока недоступен.
        </p>
        <form id="seedPasswordRecoveryForm" method="POST" action="{{ route('partner.password.submit') }}">
            @csrf
            <label for="recoveryUsername">{{ __('forgot.username') }}</label>
            <input id="recoveryUsername" name="username" type="text" autocomplete="username" required maxlength="50" value="{{ old('username') }}" placeholder="{{ __('forgot.username_placeholder') }}">
            <label for="recoveryMnemonic">24 слова BIP-39</label>
            <textarea id="recoveryMnemonic" autocomplete="off" autocapitalize="off" spellcheck="false" required placeholder="Введите все 24 слова через пробел"></textarea>
            <label for="recoveryPassphrase">Отдельная секретная passphrase</label>
            <input id="recoveryPassphrase" type="password" autocomplete="off" autocapitalize="off" spellcheck="false" required placeholder="Введите вашу passphrase">
            <div id="seedRecoveryError" role="alert"></div>
            <button type="submit" id="seedRecoverySubmit">Проверить Seed V2</button>
        </form>
        <p><a href="{{ route('login') }}">Вернуться ко входу</a></p>
    </div>
</div>
<script>
window.DAODESPasswordRecoveryConfig = {
    challengeUrl: @json(route('partner.password.submit')),
    verifyUrl: @json(route('partner.password.verify')),
    resetUrl: @json(route('partner.password.reset')),
    csrfToken: @json(csrf_token()),
};
</script>
@endsection

@push('scripts')
    @vite('resources/js/password-recovery.js')
@endpush
