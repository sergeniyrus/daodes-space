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
    width: 100%; min-height: 105px; background: #1a1a1a; color: #fff;
    border: 1px solid gold; border-radius: 8px; padding: 12px; margin: 12px 0;
    font-size: 1rem; resize: vertical;
}
.seed-setup-input {
    width: 100%; background: #1a1a1a; color: #fff;
    border: 1px solid gold; border-radius: 8px; padding: 12px; margin: 12px 0;
}
.des-btn {
    display: inline-block; color: #fff; background: #0b0c18; padding: 10px 20px;
    font-size: 1.1rem; border: 1px solid gold; border-radius: 10px;
    text-decoration: none; margin: 10px; cursor: pointer;
}
.des-btn:disabled { opacity: .6; cursor: not-allowed; }
#seedSetupError { color: #ff6666; min-height: 1.5em; margin: 12px 0; }
</style>

<div id="setup-keys-page" style="display:none;"></div>

<div class="seed-setup-box">
    <h2>🔑 {{ __('auth.setup_keys_title') }}</h2>

    @if(request('new_device'))
        <div style="background:#222;border:1px solid gold;border-radius:8px;padding:12px;margin-bottom:20px;color:#a0ff08;">
            🔑 Новое устройство. Введите оба секрета восстановления, чтобы зарегистрировать его.
        </div>
    @endif

    @if($needsSeedMigration)
        <div style="background:#222;border:1px solid #ffb347;border-radius:8px;padding:12px;margin-bottom:20px;color:#ffcf80;">
            Для этого аккаунта ещё не установлен Seed v2. После подтверждения старый ключ будет заменён.
            Старые зашифрованные чаты будут недоступны на новом ключе и будут удалены в отдельном этапе миграции.
        </div>
    @endif

    <p class="seed-instruction">
        Введите стандартную 24-словную фразу BIP-39 и отдельную секретную passphrase из не менее чем шести случайных слов.
        Оба секрета обрабатываются в браузере и не отправляются на сервер.
    </p>

    <textarea id="seedPhraseInput" class="seed-setup-field" autocomplete="off" autocapitalize="off" spellcheck="false"
        placeholder="24 слова BIP-39 через пробел"></textarea>
    <textarea id="seedPassphraseInput" class="seed-setup-field" autocomplete="off" autocapitalize="off" spellcheck="false"
        placeholder="Ваша отдельная passphrase — минимум 6 случайных слов"></textarea>

    @if($needsSeedMigration)
        <label for="seedCurrentPassword" style="display:block;text-align:left;color:#a0ff08;">Текущий пароль аккаунта для подтверждения перехода</label>
        <input id="seedCurrentPassword" class="seed-setup-input" type="password" autocomplete="current-password">
    @endif

    <div id="seedSetupError" role="alert"></div>
    <button type="button" id="confirmSeedV2Button" class="des-btn">
        {{ __('auth.confirm_seed') }}
    </button>
</div>

<script>
window.DAODESSeedSetupConfig = {
    userId: @json(auth()->id()),
    intendedUrl: @json(session()->get('url.intended', '/chats')),
    needsSeedMigration: @json($needsSeedMigration),
};
</script>
@endsection

@push('scripts')
    @vite('resources/js/seed-setup.js')
@endpush
