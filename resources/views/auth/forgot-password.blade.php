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
    .seed-recovery-back-wrap { display: flex; justify-content: center; margin: 24px 0 4px; }
    .seed-recovery-back {
        display: inline-flex; align-items: center; justify-content: center; gap: 10px;
        min-width: 220px; min-height: 48px; box-sizing: border-box; padding: 12px 22px;
        color: #a0ff08; background: linear-gradient(135deg, rgba(160,255,8,.12), rgba(215,252,9,.04));
        border: 1px solid #a0ff08; border-radius: 12px; text-decoration: none;
        font-size: 15px; font-weight: 700; letter-spacing: .2px;
        box-shadow: 0 0 0 rgba(160,255,8,0); transition: color .2s ease, background .2s ease, box-shadow .2s ease, transform .2s ease;
        -webkit-tap-highlight-color: transparent;
    }
    .seed-recovery-back:hover, .seed-recovery-back:focus-visible {
        color: #0b0c18; background: #a0ff08; box-shadow: 0 0 16px rgba(160,255,8,.45), 0 0 32px rgba(160,255,8,.18);
        transform: translateY(-2px); outline: none;
    }
    .seed-recovery-back:active { transform: translateY(0) scale(.98); }
    .seed-recovery-back-arrow { font-size: 20px; line-height: 1; }
    @media (max-width: 480px) {
        .seed-recovery-box { margin: 14px 10px; padding: 18px 14px; }
        .seed-recovery-back { width: 100%; max-width: 320px; min-height: 50px; }
    }
    @media (prefers-reduced-motion: reduce) { .seed-recovery-back { transition: none; } }
</style>
<div class="header">
    <img src="/img/main/img_avatar.jpg" alt="Avatar" class="avatar">
    <div class="seed-recovery-box">
        @if (session('status')) <p class="seed-recovery-status">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p style="color:#ff7777">{{ $errors->first() }}</p> @endif
        <h1>{{ __('forgot.title') }}</h1>
        <p class="seed-recovery-warning">
            {{ __('forgot.recovery_warning') }}
        </p>
        <form id="seedPasswordRecoveryForm" method="POST" action="{{ route('partner.password.submit') }}">
            @csrf
            <label for="recoveryUsername">{{ __('forgot.username') }}</label>
            <input id="recoveryUsername" name="username" type="text" autocomplete="username" required maxlength="50" value="{{ old('username') }}" placeholder="{{ __('forgot.username_placeholder') }}">
            <label for="recoveryMnemonic">{{ __('forgot.mnemonic_label') }}</label>
            <textarea id="recoveryMnemonic" autocomplete="off" autocapitalize="off" spellcheck="false" required placeholder="{{ __('forgot.mnemonic_placeholder') }}"></textarea>
            <label for="recoveryPassphrase">{{ __('forgot.passphrase_label') }}</label>
            <input id="recoveryPassphrase" type="password" autocomplete="off" autocapitalize="off" spellcheck="false" required placeholder="{{ __('forgot.passphrase_placeholder') }}">
            <div id="seedRecoveryError" role="alert"></div>
            <button type="submit" id="seedRecoverySubmit">{{ __('forgot.verify_seed_button') }}</button>
        </form>
        <div class="seed-recovery-back-wrap">
            <a class="seed-recovery-back" href="{{ route('login') }}">
                <span class="seed-recovery-back-arrow" aria-hidden="true">←</span>
                <span>{{ __('forgot.back_to_login') }}</span>
            </a>
        </div>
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
