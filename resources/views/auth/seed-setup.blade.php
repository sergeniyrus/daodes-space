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
            🔑 Новое устройство. Введите оба секрета восстановления, чтобы зарегистрировать его.
        </div>
    @endif

    @if($needsSeedMigration)
        <div style="background:#222;border:1px solid #ffb347;border-radius:8px;padding:12px;margin-bottom:20px;color:#ffcf80;">
            Для этого аккаунта будет создан новый Seed v2. Старые чаты и каналы не будут перенесены и будут удалены отдельным этапом после резервного копирования.
        </div>
        <p class="seed-instruction">
            Приложение создаст новую стандартную 24-словную фразу BIP-39. Отдельно задайте passphrase минимум из шести разных слов списка BIP-39.
            Оба секрета останутся в браузере; сервер получит только публичный ключ.
        </p>

        <h3>Новая сид-фраза — 24 слова BIP-39</h3>
        <div id="seedPhraseDisplay" class="seed-setup-phrase" aria-live="polite">Генерация криптографически стойкой фразы…</div>
        <button type="button" class="des-btn" id="copySeedPhraseButton">Скопировать 24 слова</button>

        <label for="seedPassphraseInput" style="display:block;text-align:left;color:#a0ff08;">Новая секретная passphrase</label>
        <input id="seedPassphraseInput" class="seed-setup-input" type="password" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="Минимум 6 разных слов списка BIP-39">
        <button type="button" class="des-btn" id="generateSeedPassphraseButton">Сгенерировать 6 случайных слов</button>
        <button type="button" class="des-btn" id="toggleSeedPassphraseVisibility" aria-pressed="false">Показать passphrase</button>
        <button type="button" class="des-btn" id="copySeedPassphraseButton">Скопировать passphrase</button>
        <p class="seed-instruction" style="color:#ffcf80;">
            После генерации passphrase будет показана открыто. Обязательно запишите или скопируйте её до продолжения.
            Не сохраняйте оба секрета в одном месте.
        </p>

        <label for="seedPassphraseConfirm" style="display:block;text-align:left;color:#a0ff08;">Повторите passphrase</label>
        <input id="seedPassphraseConfirm" class="seed-setup-input" type="password" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="Повторите те же слова">

        <label class="seed-setup-check">
            <input type="checkbox" id="seedBackupConfirmed">
            <span>Я сохранил(а) все 24 слова и passphrase отдельно. Потеря любого секрета означает невозможность восстановить аккаунт.</span>
        </label>
    @else
        <p class="seed-instruction">
            Для восстановления или регистрации нового устройства введите стандартную 24-словную фразу BIP-39 и отдельную passphrase из шести разных слов списка BIP-39.
            Оба секрета обрабатываются локально и не отправляются на сервер.
        </p>

        <label for="seedPhraseInput" style="display:block;text-align:left;color:#a0ff08;">24 слова BIP-39</label>
        <textarea id="seedPhraseInput" class="seed-setup-field" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="24 слова BIP-39 через пробел"></textarea>
        <label for="seedPassphraseInput" style="display:block;text-align:left;color:#a0ff08;">Секретная passphrase</label>
        <input id="seedPassphraseInput" class="seed-setup-input" type="password" autocomplete="off" autocapitalize="off" spellcheck="false"
            placeholder="Минимум 6 разных слов списка BIP-39">
    @endif

    @if($needsSeedMigration)
        <label for="seedCurrentPassword" style="display:block;text-align:left;color:#a0ff08;">Текущий пароль аккаунта для подтверждения перехода</label>
        <input id="seedCurrentPassword" class="seed-setup-input" type="password" autocomplete="current-password">
    @endif

    <div id="seedPassphraseNotice" role="status" aria-live="polite"></div>
    <div id="seedSetupError" role="alert"></div>
    <button type="button" id="confirmSeedV2Button" class="des-btn" @if($needsSeedMigration) disabled @endif>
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
    <script>
        (() => {
            const passphrase = document.getElementById('seedPassphraseInput');
            const confirmation = document.getElementById('seedPassphraseConfirm');
            const visibilityButton = document.getElementById('toggleSeedPassphraseVisibility');
            const copyButton = document.getElementById('copySeedPassphraseButton');
            const notice = document.getElementById('seedPassphraseNotice');

            const notify = (message, kind = 'success') => {
                if (!notice) return;
                notice.textContent = message;
                notice.dataset.kind = kind;
                notice.style.display = 'block';
            };

            visibilityButton?.addEventListener('click', () => {
                if (!passphrase || !confirmation) {
                    notify('Поле passphrase не найдено. Обновите страницу.', 'error');
                    return;
                }
                const show = passphrase.type === 'password';
                passphrase.type = show ? 'text' : 'password';
                confirmation.type = show ? 'text' : 'password';
                visibilityButton.textContent = show ? 'Скрыть passphrase' : 'Показать passphrase';
                visibilityButton.setAttribute('aria-pressed', String(show));
                notify(show ? 'Passphrase теперь видна на экране.' : 'Passphrase снова скрыта.');
            });

            const fallbackCopy = value => {
                const helper = document.createElement('textarea');
                helper.value = value;
                helper.setAttribute('readonly', '');
                helper.style.position = 'fixed';
                helper.style.opacity = '0';
                helper.style.pointerEvents = 'none';
                document.body.appendChild(helper);
                helper.select();
                helper.setSelectionRange(0, helper.value.length);
                let copied = false;
                try { copied = document.execCommand('copy'); } catch (_) {}
                helper.remove();
                return copied;
            };

            copyButton?.addEventListener('click', async () => {
                const value = passphrase?.value || '';
                if (!value.trim()) {
                    notify('Сначала сгенерируйте или введите passphrase.', 'error');
                    passphrase?.focus();
                    return;
                }

                let copied = false;
                try {
                    if (navigator.clipboard?.writeText && window.isSecureContext) {
                        await navigator.clipboard.writeText(value);
                        copied = true;
                    } else {
                        copied = fallbackCopy(value);
                    }
                } catch (_) {
                    copied = fallbackCopy(value);
                }

                if (copied) {
                    notify('Скопировано: passphrase помещена в буфер обмена. Теперь вставьте её в надёжное место и сохраните отдельно от 24 слов.');
                } else {
                    notify('Браузер не разрешил копирование. Нажмите «Показать passphrase» и перепишите её вручную.', 'error');
                }
            });
        })();
    </script>
@endpush
