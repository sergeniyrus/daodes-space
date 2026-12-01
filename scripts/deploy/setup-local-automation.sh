#!/usr/bin/env bash
set -Eeuo pipefail

REPO="sergeniyrus/daodes-space"
REPO_URL="https://github.com/sergeniyrus/daodes-space.git"
WORKSPACE="$(git rev-parse --show-toplevel)"
PRODUCTION_PATH="${DAODES_PRODUCTION_PATH:-/home/sergeniyrus/www/daodes}"

for bin in git gh crontab flock; do
    command -v "$bin" >/dev/null 2>&1 || { echo "Не найдена команда: $bin" >&2; exit 1; }
done

[[ "$(id -u)" -ne 0 ]] || { echo "Запусти установщик от обычного пользователя, не root." >&2; exit 1; }
gh auth status >/dev/null 2>&1 || { echo "Сначала выполни gh auth login." >&2; exit 1; }

WORKSPACE="$(cd "$WORKSPACE" && pwd -P)"
PRODUCTION_PATH="$(cd "$PRODUCTION_PATH" 2>/dev/null && pwd -P)" || {
    echo "Production path не существует: $PRODUCTION_PATH" >&2
    exit 1
}
[[ -d "$PRODUCTION_PATH/.git" ]] || { echo "В production path не найден Git checkout: $PRODUCTION_PATH" >&2; exit 1; }
[[ "$WORKSPACE" != "$PRODUCTION_PATH" ]] || {
    echo "Локальная рабочая копия и production указывают на один каталог: $WORKSPACE" >&2
    echo "Для безопасной независимой синхронизации нужен отдельный dev-клон и production checkout." >&2
    echo "Создай отдельный клон, перейди в него и запусти установщик оттуда." >&2
    exit 1
}

for path in "$WORKSPACE" "$PRODUCTION_PATH"; do
    origin="$(git -C "$path" remote get-url origin)"
    case "$origin" in
        *github.com:sergeniyrus/daodes-space.git|*github.com/sergeniyrus/daodes-space.git) ;;
        *) echo "Неверный origin в $path: $origin" >&2; exit 1 ;;
    esac
done

git -C "$WORKSPACE" fetch "$REPO_URL" +refs/heads/main:refs/remotes/origin/main
git -C "$WORKSPACE" show origin/main:scripts/deploy/watch-and-deploy.sh >/dev/null
git -C "$WORKSPACE" show origin/main:scripts/deploy/sync-workstation.sh >/dev/null

LIB="$HOME/.local/lib/daodes"
BIN="$HOME/.local/bin"
STATE="$HOME/.local/state/daodes"
mkdir -p "$LIB" "$BIN" "$STATE"
chmod 700 "$STATE"

git -C "$WORKSPACE" show origin/main:scripts/deploy/sync-workstation.sh > "$LIB/sync-workstation.sh"
git -C "$WORKSPACE" show origin/main:scripts/deploy/watch-and-deploy.sh > "$LIB/watch-and-deploy.sh"
chmod 700 "$LIB/sync-workstation.sh" "$LIB/watch-and-deploy.sh"

{
    printf '#!/usr/bin/env bash\nset -Eeuo pipefail\n'
    printf 'export PATH="$HOME/.local/bin:$HOME/.composer/vendor/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"\n'
    printf 'if [[ -s "$HOME/.nvm/nvm.sh" ]]; then\n'
    printf '    source "$HOME/.nvm/nvm.sh"\n'
    printf '    nvm use default >/dev/null 2>&1 || true\n'
    printf 'fi\n'
    printf 'export DAODES_LOCAL_REPO=%q\nexec /bin/bash %q\n' \
        "$WORKSPACE" "$LIB/sync-workstation.sh"
} > "$BIN/daodes-workstation-sync"
{
    printf '#!/usr/bin/env bash\nset -Eeuo pipefail\n'
    printf 'export PATH="$HOME/.local/bin:$HOME/.composer/vendor/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"\n'
    printf 'if [[ -s "$HOME/.nvm/nvm.sh" ]]; then\n'
    printf '    source "$HOME/.nvm/nvm.sh"\n'
    printf '    nvm use default >/dev/null 2>&1 || true\n'
    printf 'fi\n'
    printf 'export DAODES_PRODUCTION_PATH=%q\nexec /bin/bash %q\n' \
        "$PRODUCTION_PATH" "$LIB/watch-and-deploy.sh"
} > "$BIN/daodes-production-watch"
chmod 700 "$BIN/daodes-workstation-sync" "$BIN/daodes-production-watch"

SYNC_CMD="$(printf '%q' "$BIN/daodes-workstation-sync")"
DEPLOY_CMD="$(printf '%q' "$BIN/daodes-production-watch")"
LOG_DIR="$STATE"
MARKER="DAODES_LOCAL_AUTOMATION"
TMP_CRON="$(mktemp)"
trap 'rm -f "$TMP_CRON"' EXIT
(crontab -l 2>/dev/null || true) | grep -v "$MARKER" > "$TMP_CRON" || true
{
    printf '*/3 * * * * %s >> %s/workstation-sync.log 2>&1 # %s_SYNC\n' "$SYNC_CMD" "$LOG_DIR" "$MARKER"
    printf '*/3 * * * * %s >> %s/production-watch.log 2>&1 # %s_DEPLOY\n' "$DEPLOY_CMD" "$LOG_DIR" "$MARKER"
    printf '@reboot sleep 45; %s >> %s/workstation-sync.log 2>&1 # %s_BOOT_SYNC\n' "$SYNC_CMD" "$LOG_DIR" "$MARKER"
    printf '@reboot sleep 60; %s >> %s/production-watch.log 2>&1 # %s_BOOT_DEPLOY\n' "$DEPLOY_CMD" "$LOG_DIR" "$MARKER"
} >> "$TMP_CRON"
crontab "$TMP_CRON"

if command -v service >/dev/null 2>&1 && ! service cron status >/dev/null 2>&1; then
    echo "Запускаю cron через service..."
    sudo service cron start
fi

echo "Проверяю доступ к GitHub Actions API..."
gh api "repos/$REPO/actions/workflows/daodes-deploy.yml/runs?branch=main&event=push&status=success&per_page=1" --jq '.workflow_runs[0].head_sha // "no-successful-run-yet"' >/dev/null

echo
echo "ЛОКАЛЬНАЯ АВТОМАТИЗАЦИЯ УСТАНОВЛЕНА"
echo "Dev workspace: $WORKSPACE"
echo "Production:    $PRODUCTION_PATH"
echo "Sync log:      $STATE/workstation-sync.log"
echo "Deploy log:    $STATE/production-watch.log"
echo "Проверка:      $BIN/daodes-production-watch"
echo "Никакие SSH-ключи, входящие порты или GitHub self-hosted runners не используются."
