#!/usr/bin/env bash
set -Eeuo pipefail

REPO="sergeniyrus/daodes-space"
DEFAULT_APP_PATH="/home/sergeniyrus/www/daodes"
SCRIPT_ROOT="$(git rev-parse --show-toplevel)"
REMOTE_URL="$(git -C "$SCRIPT_ROOT" remote get-url origin)"

case "$REMOTE_URL" in
    *github.com:sergeniyrus/daodes-space.git|*github.com/sergeniyrus/daodes-space.git) ;;
    *)
        echo "Текущий origin не соответствует $REPO: $REMOTE_URL" >&2
        exit 1
        ;;
esac

for bin in git gh ssh ssh-keygen base64 crontab flock grep; do
    command -v "$bin" >/dev/null 2>&1 || {
        echo "Не найдена команда: $bin" >&2
        exit 1
    }
done

gh auth status >/dev/null 2>&1 || {
    echo "Сначала один раз авторизуй GitHub CLI: gh auth login" >&2
    exit 1
}

if [[ "$(id -u)" -eq 0 ]]; then
    echo "Запускай этот установщик от обычного пользователя локального ПК, не от root." >&2
    exit 1
fi

git -C "$SCRIPT_ROOT" fetch https://github.com/sergeniyrus/daodes-space.git +refs/heads/main:refs/remotes/origin/main

git -C "$SCRIPT_ROOT" show origin/main:scripts/deploy/remote-deploy-entrypoint.sh >/dev/null
git -C "$SCRIPT_ROOT" show origin/main:scripts/deploy/deploy-production.sh >/dev/null
git -C "$SCRIPT_ROOT" show origin/main:scripts/deploy/sync-workstation.sh >/dev/null

SSH_TARGET="${DAODES_SSH_TARGET:-}"
if [[ -z "$SSH_TARGET" ]]; then
    read -r -p "SSH-подключение к production (user@host): " SSH_TARGET
fi
[[ "$SSH_TARGET" == *@* ]] || {
    echo "Нужен формат user@host." >&2
    exit 1
}

SSH_USER="${SSH_TARGET%@*}"
SSH_HOST="${SSH_TARGET#*@}"
[[ "$SSH_USER" =~ ^[a-zA-Z0-9._-]+$ && "$SSH_HOST" =~ ^[a-zA-Z0-9.:-]+$ ]] || {
    echo "SSH target содержит недопустимые символы. Укажи обычный user@hostname или IP." >&2
    exit 1
}
SSH_PORT="${DAODES_SSH_PORT:-22}"
APP_PATH="${DAODES_PRODUCTION_PATH:-$DEFAULT_APP_PATH}"

[[ "$SSH_PORT" =~ ^[0-9]+$ ]] && (( SSH_PORT >= 1 && SSH_PORT <= 65535 )) || {
    echo "Некорректный SSH-порт: $SSH_PORT" >&2
    exit 1
}
[[ "$APP_PATH" == /* && "$APP_PATH" != *[[:space:]]* ]] || {
    echo "Путь production должен быть абсолютным и без пробелов." >&2
    exit 1
}

echo "Проверяю SSH-доступ и host key. При первом подключении SSH может попросить подтвердить fingerprint."
ssh -p "$SSH_PORT" -o ConnectTimeout=15 "$SSH_TARGET" true

REMOTE_HOME="$(ssh -p "$SSH_PORT" "$SSH_TARGET" 'printf "%s" "$HOME"')"
[[ -n "$REMOTE_HOME" && "$REMOTE_HOME" == /* && "$REMOTE_HOME" != *[[:space:]]* ]] || {
    echo "Не удалось безопасно определить HOME удалённого пользователя." >&2
    exit 1
}

ssh -p "$SSH_PORT" "$SSH_TARGET" "APP_PATH_B64='$(printf '%s' "$APP_PATH" | base64 -w0)' bash -s" <<'REMOTE_CHECK'
set -Eeuo pipefail
APP_PATH="$(printf '%s' "$APP_PATH_B64" | base64 -d)"
[[ -d "$APP_PATH/.git" ]] || {
    echo "На production не найден Git checkout: $APP_PATH" >&2
    exit 1
}
REMOTE_URL="$(git -C "$APP_PATH" remote get-url origin)"
case "$REMOTE_URL" in
    *github.com:sergeniyrus/daodes-space.git|*github.com/sergeniyrus/daodes-space.git) ;;
    *)
        echo "Production origin не соответствует sergeniyrus/daodes-space: $REMOTE_URL" >&2
        exit 1
        ;;
esac
command -v php >/dev/null 2>&1
command -v composer >/dev/null 2>&1
if [[ -s "$HOME/.nvm/nvm.sh" ]]; then
    # Обновляем Node только в пользовательском NVM, без изменения системного Node.
    source "$HOME/.nvm/nvm.sh"
    nvm install 24.12.0
    nvm alias default 24.12.0
    nvm use 24.12.0 >/dev/null
fi
command -v node >/dev/null 2>&1
command -v npm >/dev/null 2>&1
node -e 'const [major, minor] = process.versions.node.split(".").map(Number); process.exit(major > 24 || (major === 24 && minor >= 12) ? 0 : 1)' || {
    echo "На production требуется Node.js >= 24.12.0. NVM не найден или обновление не выполнено." >&2
    exit 1
}
command -v gzip >/dev/null 2>&1
command -v flock >/dev/null 2>&1
command -v curl >/dev/null 2>&1
command -v tar >/dev/null 2>&1
command -v stat >/dev/null 2>&1
command -v mysqldump >/dev/null 2>&1 || command -v mariadb-dump >/dev/null 2>&1
REMOTE_CHECK

KEY_DIR="$HOME/.ssh"
KEY_FILE="$KEY_DIR/daodes_github_actions_deploy"
mkdir -p "$KEY_DIR"
chmod 700 "$KEY_DIR"

if [[ ! -s "$KEY_FILE" ]]; then
    ssh-keygen -t ed25519 -C "github-actions-daodes-production" -f "$KEY_FILE" -N ""
fi
if [[ ! -s "$KEY_FILE.pub" ]]; then
    ssh-keygen -y -f "$KEY_FILE" > "$KEY_FILE.pub"
fi
chmod 600 "$KEY_FILE"
chmod 644 "$KEY_FILE.pub"

PUBKEY_B64="$(base64 -w0 "$KEY_FILE.pub")"
APP_PATH_B64="$(printf '%s' "$APP_PATH" | base64 -w0)"
ENTRYPOINT_B64="$(git -C "$SCRIPT_ROOT" show origin/main:scripts/deploy/remote-deploy-entrypoint.sh | base64 -w0)"

echo "Устанавливаю ограниченный deploy-only SSH key на production..."
ssh -p "$SSH_PORT" "$SSH_TARGET" \
    "PUBKEY_B64='$PUBKEY_B64' APP_PATH_B64='$APP_PATH_B64' ENTRYPOINT_B64='$ENTRYPOINT_B64' bash -s" <<'REMOTE_INSTALL'
set -Eeuo pipefail

PUBKEY="$(printf '%s' "$PUBKEY_B64" | base64 -d)"
APP_PATH="$(printf '%s' "$APP_PATH_B64" | base64 -d)"
ENTRYPOINT="$(printf '%s' "$ENTRYPOINT_B64" | base64 -d)"

[[ "$HOME" != *[[:space:]]* ]] || {
    echo "HOME удалённого пользователя содержит пробелы." >&2
    exit 1
}

mkdir -p "$HOME/.ssh" "$HOME/.local/bin" "$HOME/.config/daodes"
chmod 700 "$HOME/.ssh"

ENTRYPOINT_PATH="$HOME/.local/bin/daodes-deploy-entrypoint"
printf '%s\n' "$ENTRYPOINT" > "$ENTRYPOINT_PATH"
chmod 700 "$ENTRYPOINT_PATH"

printf 'export DAODES_PRODUCTION_PATH=%q\n' "$APP_PATH" > "$HOME/.config/daodes/deploy.env"
chmod 600 "$HOME/.config/daodes/deploy.env"

AUTHORIZED_KEYS="$HOME/.ssh/authorized_keys"
TMP_KEYS="$(mktemp)"
touch "$AUTHORIZED_KEYS"
chmod 600 "$AUTHORIZED_KEYS"

while IFS= read -r line || [[ -n "$line" ]]; do
    [[ "$line" == *"$PUBKEY"* ]] && continue
    printf '%s\n' "$line" >> "$TMP_KEYS"
done < "$AUTHORIZED_KEYS"

printf 'command="bash %s",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty %s\n' \
    "$ENTRYPOINT_PATH" "$PUBKEY" >> "$TMP_KEYS"

cat "$TMP_KEYS" > "$AUTHORIZED_KEYS"
rm -f "$TMP_KEYS"
chmod 600 "$AUTHORIZED_KEYS"

echo "Ограниченный deploy key установлен."
REMOTE_INSTALL

KNOWN_HOST_ENTRY="$SSH_HOST"
if [[ "$SSH_PORT" != "22" ]]; then
    KNOWN_HOST_ENTRY="[$SSH_HOST]:$SSH_PORT"
fi
KNOWN_HOSTS_FILE="$(mktemp)"
trap 'rm -f "$KNOWN_HOSTS_FILE"' EXIT
ssh-keygen -F "$KNOWN_HOST_ENTRY" -f "$HOME/.ssh/known_hosts" | grep -v '^#' > "$KNOWN_HOSTS_FILE" || true
[[ -s "$KNOWN_HOSTS_FILE" ]] || {
    echo "Не нашёл проверенный host key для $KNOWN_HOST_ENTRY в ~/.ssh/known_hosts." >&2
    exit 1
}

echo "Сохраняю production SSH credentials в GitHub Secrets..."
gh secret set PRODUCTION_SSH_KEY --repo "$REPO" < "$KEY_FILE"
gh secret set PRODUCTION_KNOWN_HOSTS --repo "$REPO" < "$KNOWN_HOSTS_FILE"
gh secret set PRODUCTION_HOST --repo "$REPO" --body "$SSH_HOST"
gh secret set PRODUCTION_USER --repo "$REPO" --body "$SSH_USER"
gh secret set PRODUCTION_PORT --repo "$REPO" --body "$SSH_PORT"

echo "Настраиваю защиту main: только PR, обязательные CI checks, без force-push..."
gh api --method PUT "repos/$REPO/branches/main/protection" --input - <<'JSON'
{
  "required_status_checks": {
    "strict": true,
    "contexts": ["php-quality", "messenger-quality", "mobile-api", "verify"]
  },
  "enforce_admins": true,
  "required_pull_request_reviews": {
    "required_approving_review_count": 0,
    "dismiss_stale_reviews": true
  },
  "restrictions": null,
  "allow_force_pushes": false,
  "allow_deletions": false
}
JSON
gh variable set PRODUCTION_DEPLOY_ENABLED --repo "$REPO" --body "true"

LOG_DIR="$HOME/.local/state/daodes"
SYNC_LIB="$HOME/.local/lib/daodes"
mkdir -p "$LOG_DIR" "$SYNC_LIB" "$HOME/.local/bin"
LOG_FILE="$LOG_DIR/workstation-sync.log"
SYNC_SCRIPT="$SYNC_LIB/sync-workstation.sh"
SYNC_WRAPPER="$HOME/.local/bin/daodes-workstation-sync"

# Ставим sync-скрипт из origin/main отдельно от рабочей копии пользователя.
git -C "$SCRIPT_ROOT" show origin/main:scripts/deploy/sync-workstation.sh > "$SYNC_SCRIPT"
chmod 700 "$SYNC_SCRIPT"

printf '#!/usr/bin/env bash\nset -Eeuo pipefail\nexport DAODES_LOCAL_REPO=%q\nexec /bin/bash %q\n' \
    "$SCRIPT_ROOT" "$SYNC_SCRIPT" > "$SYNC_WRAPPER"
chmod 700 "$SYNC_WRAPPER"

SYNC_CMD="$(printf '%q' "$SYNC_WRAPPER")"
LOG_PATH="$(printf '%q' "$LOG_FILE")"
CRON_MARKER="DAODES_WORKSTATION_SYNC"
CRON_LINE="*/3 * * * * $SYNC_CMD >> $LOG_PATH 2>&1 # $CRON_MARKER"
REBOOT_LINE="@reboot sleep 35; $SYNC_CMD >> $LOG_PATH 2>&1 # ${CRON_MARKER}_BOOT"
TMP_CRON="$(mktemp)"
(crontab -l 2>/dev/null || true) | grep -v "$CRON_MARKER" > "$TMP_CRON" || true
printf '%s\n%s\n' "$CRON_LINE" "$REBOOT_LINE" >> "$TMP_CRON"
crontab "$TMP_CRON"
rm -f "$TMP_CRON"

if command -v service >/dev/null 2>&1 && ! service cron status >/dev/null 2>&1; then
    echo "Служба cron не запущена. Запускаю через service..."
    sudo service cron start
fi

echo "Запускаю первую синхронизацию локального checkout..."
bash "$SYNC_WRAPPER" || true

echo "Запускаю первичный проверенный workflow и production deployment..."
gh workflow run daodes-deploy.yml --repo "$REPO" --ref main

echo
echo "АВТОМАТИЗАЦИЯ НАСТРОЕНА"
echo "Production SSH: $SSH_TARGET:$SSH_PORT (ключ ограничен только deploy-командой)"
echo "Local sync:     каждые 3 минуты и при старте ПК"
echo "Local log:      $LOG_FILE"
echo "GitHub secrets: PRODUCTION_SSH_KEY, PRODUCTION_KNOWN_HOSTS, PRODUCTION_HOST, PRODUCTION_USER, PRODUCTION_PORT"
echo "Workflow:       gh run list --repo $REPO --workflow daodes-deploy.yml --limit 3"
