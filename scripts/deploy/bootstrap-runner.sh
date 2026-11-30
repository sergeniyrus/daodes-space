#!/usr/bin/env bash
set -Eeuo pipefail

REPO="sergeniyrus/daodes-space"
ROLE="${1:-}"

case "$ROLE" in
    production|workstation) ;;
    *)
        echo "Использование: bash scripts/deploy/bootstrap-runner.sh production|workstation" >&2
        exit 2
        ;;
esac

if [[ "$(id -u)" -eq 0 ]]; then
    echo "Запускай от обычного пользователя, не от root." >&2
    exit 1
fi

for bin in git gh curl tar jq crontab; do
    command -v "$bin" >/dev/null 2>&1 || {
        echo "Не найдена команда: $bin" >&2
        exit 1
    }
done

gh auth status >/dev/null 2>&1 || {
    echo "Сначала авторизуй GitHub CLI: gh auth login" >&2
    exit 1
}

SCRIPT_ROOT="$(git rev-parse --show-toplevel)"
REMOTE_URL="$(git -C "$SCRIPT_ROOT" remote get-url origin)"
case "$REMOTE_URL" in
    *github.com:sergeniyrus/daodes-space.git|*github.com/sergeniyrus/daodes-space.git) ;;
    *)
        echo "Текущий origin не соответствует $REPO: $REMOTE_URL" >&2
        exit 1
        ;;
esac

if [[ "$ROLE" == "production" ]]; then
    TARGET_PATH="${DAODES_PRODUCTION_PATH:-/home/sergeniyrus/www/daodes}"
    [[ -d "$TARGET_PATH/.git" ]] || {
        echo "Не найден Git-репозиторий production: $TARGET_PATH" >&2
        exit 1
    }
    TARGET_PATH="$(cd "$TARGET_PATH" && pwd -P)"
    TARGET_REMOTE="$(git -C "$TARGET_PATH" remote get-url origin)"
    case "$TARGET_REMOTE" in
        *github.com:sergeniyrus/daodes-space.git|*github.com/sergeniyrus/daodes-space.git) ;;
        *)
            echo "Production origin не соответствует $REPO: $TARGET_REMOTE" >&2
            exit 1
            ;;
    esac
    LABEL="daodes-production"
else
    TARGET_PATH="$SCRIPT_ROOT"
    LABEL="daodes-workstation"
fi

RUNNER_ROOT="$HOME/.local/opt/daodes-actions-runner-$ROLE"
CONFIG_DIR="$HOME/.config/daodes"
ENV_FILE="$CONFIG_DIR/runner-$ROLE.env"
WRAPPER="$HOME/.local/bin/daodes-runner-$ROLE"

mkdir -p "$HOME/.local/opt" "$HOME/.local/bin" "$CONFIG_DIR"
chmod 700 "$CONFIG_DIR"

RUNNER_CREATED=0
cleanup_partial_runner() {
    if [[ "$RUNNER_CREATED" -eq 1 && ! -f "$RUNNER_ROOT/.runner" ]]; then
        rm -rf -- "$RUNNER_ROOT"
    fi
}
trap cleanup_partial_runner EXIT

if [[ -e "$RUNNER_ROOT" && ! -f "$RUNNER_ROOT/.runner" ]]; then
    echo "Каталог runner уже существует, но не настроен: $RUNNER_ROOT" >&2
    echo "Ничего не удалял. Проверь каталог вручную." >&2
    exit 1
fi

if [[ ! -f "$RUNNER_ROOT/.runner" ]]; then
    mkdir -p "$RUNNER_ROOT"
    RUNNER_CREATED=1
    echo "Получаю одноразовый токен регистрации GitHub Actions runner..."
    REG_TOKEN="$(gh api --method POST "repos/$REPO/actions/runners/registration-token" --jq .token)"
    [[ -n "$REG_TOKEN" ]] || {
        echo "GitHub не выдал registration token." >&2
        exit 1
    }

    ASSET_URL="$(gh api repos/actions/runner/releases/latest --jq '.assets[] | select(.name | test("^actions-runner-linux-x64-.*\\.tar\\.gz$")) | .browser_download_url' | head -n 1)"
    [[ -n "$ASSET_URL" ]] || {
        echo "Не удалось получить ссылку на Linux x64 runner." >&2
        exit 1
    }

    ARCHIVE="$RUNNER_ROOT/runner.tar.gz"
    curl -fsSL "$ASSET_URL" -o "$ARCHIVE"
    tar -xzf "$ARCHIVE" -C "$RUNNER_ROOT"
    rm -f "$ARCHIVE"

    "$RUNNER_ROOT/config.sh" \
        --url "https://github.com/$REPO" \
        --token "$REG_TOKEN" \
        --name "$(hostname)-$ROLE" \
        --labels "$LABEL" \
        --work _work \
        --unattended

    unset REG_TOKEN
    RUNNER_CREATED=0
else
    echo "Runner уже зарегистрирован: $RUNNER_ROOT"
fi

{
    printf 'export DAODES_RUNNER_ROLE=%q\n' "$ROLE"
    if [[ "$ROLE" == "production" ]]; then
        printf 'export DAODES_PRODUCTION_PATH=%q\n' "$TARGET_PATH"
    else
        printf 'export DAODES_LOCAL_REPO=%q\n' "$TARGET_PATH"
    fi
} > "$ENV_FILE"
chmod 600 "$ENV_FILE"

# Защищаем main обязательными проверками и запретом прямого push.
if [[ "$ROLE" == "workstation" ]]; then
    echo "Настраиваю защиту main: только PR и обязательные CI checks..."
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
fi

cat > "$WRAPPER" <<EOF
#!/usr/bin/env bash
set -Eeuo pipefail
source "$ENV_FILE"
cd "$RUNNER_ROOT"
exec ./run.sh
EOF
chmod 700 "$WRAPPER"

CRON_MARKER="DAODES_GHA_RUNNER_$ROLE"
CRON_LINE="@reboot sleep 25; $WRAPPER >> $RUNNER_ROOT/runner.log 2>&1 # $CRON_MARKER"
TMP_CRON="$(mktemp)"
(crontab -l 2>/dev/null || true) | grep -v "$CRON_MARKER" > "$TMP_CRON" || true
printf '%s\n' "$CRON_LINE" >> "$TMP_CRON"
crontab "$TMP_CRON"
rm -f "$TMP_CRON"

if command -v service >/dev/null 2>&1 && ! service cron status >/dev/null 2>&1; then
    echo "Служба cron не запущена. Запускаю через service..."
    sudo service cron start
fi

if pgrep -f "$RUNNER_ROOT/bin/Runner.Listener" >/dev/null 2>&1; then
    echo "Runner уже запущен."
else
    nohup "$WRAPPER" >> "$RUNNER_ROOT/runner.log" 2>&1 </dev/null &
    sleep 3
fi

echo
echo "Runner настроен."
echo "Роль:       $ROLE"
echo "Метка:      $LABEL"
echo "Путь:       $TARGET_PATH"
echo "Каталог:    $RUNNER_ROOT"
echo "Лог:        $RUNNER_ROOT/runner.log"
echo
echo "Проверка статуса: gh api repos/$REPO/actions/runners --jq '.runners[] | {name,status,labels: [.labels[].name]}'"
echo "Автозапуск добавлен в crontab. Существующие задания crontab сохранены."
