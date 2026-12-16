#!/usr/bin/env bash
set -Eeuo pipefail

APP_PATH="${DAODES_PRODUCTION_PATH:-/home/sergeniyrus/www/daodes}"
EXPECTED_SHA="${GITHUB_SHA:-}"
BACKUP_DIR="${DAODES_BACKUP_DIR:-$HOME/backups/daodes}"
HEALTH_URL="${DAODES_HEALTH_URL:-https://daodes.space/health}"
REPO="sergeniyrus/daodes-space"

[[ -n "$EXPECTED_SHA" ]] || {
    echo "GITHUB_SHA не задан. Деплой вручную запрещён." >&2
    exit 1
}
[[ -d "$APP_PATH/.git" ]] || {
    echo "Не найден production Git checkout: $APP_PATH" >&2
    exit 1
}
DUMP_BIN="$(command -v mysqldump || command -v mariadb-dump || true)"
[[ -n "$DUMP_BIN" ]] || {
    echo "Не найден mysqldump/mariadb-dump. Деплой остановлен до изменения файлов." >&2
    exit 1
}
for bin in gzip flock curl php composer npm node stat; do
    command -v "$bin" >/dev/null 2>&1 || {
        echo "Не найдена команда $bin. Деплой остановлен до изменения файлов." >&2
        exit 1
    }
done

NODE_VERSION="$(node -p 'process.versions.node')"
if ! node -e 'const [major, minor] = process.versions.node.split(".").map(Number); process.exit(major > 24 || (major === 24 && minor >= 12) ? 0 : 1)'; then
    echo "Production Node.js $NODE_VERSION is too old; требуется Node.js >= 24.12.0." >&2
    exit 1
fi

exec 9>/tmp/daodes-production-deploy.lock
flock -n 9 || {
    echo "Другой production-деплой уже выполняется." >&2
    exit 1
}

cd "$APP_PATH"
APP_PATH="$(pwd -P)"
ORIGIN="$(git remote get-url origin)"
case "$ORIGIN" in
    *github.com:sergeniyrus/daodes-space.git|*github.com/sergeniyrus/daodes-space.git) ;;
    *)
        echo "Неверный Git origin: $ORIGIN" >&2
        exit 1
        ;;
esac

# Не трогаем локальные изменения и пользовательские файлы.
while IFS= read -r entry; do
    [[ -z "$entry" ]] && continue
    path="${entry:3}"

    if [[ "$entry" == "?? "* ]]; then
        case "$path" in
            public/.well-known/*|public/.well-known/|app/Console/Commands/*.bak-*) continue ;;
            public/images/not-img.jpeg)
                # Пользовательский локальный fallback сохраняется и не входит в Git.
                # Если целевой commit начнёт отслеживать этот путь, деплой запрещён,
                # чтобы Git не перезаписал или не удалил локальный файл.
                if git cat-file -e "$EXPECTED_SHA:$path" 2>/dev/null; then
                    echo "Целевой commit отслеживает защищённый локальный файл $path. Деплой остановлен." >&2
                    exit 1
                fi
                echo "Сохраняю пользовательский локальный файл без изменений: $path"
                continue
                ;;
        esac
    fi

    echo "Найдено локальное изменение, деплой остановлен: $entry" >&2
    exit 1
done < <(git status --porcelain=v1 --untracked-files=all)

git fetch https://github.com/sergeniyrus/daodes-space.git +refs/heads/main:refs/remotes/origin/main
REMOTE_SHA="$(git rev-parse origin/main)"
if [[ "$REMOTE_SHA" != "$EXPECTED_SHA" ]]; then
    echo "Пропускаю устаревший запуск: workflow=$EXPECTED_SHA, origin/main=$REMOTE_SHA"
    exit 0
fi

CURRENT_BRANCH="$(git branch --show-current)"
PREVIOUS_SHA="$(git rev-parse HEAD)"

if ! git merge-base --is-ancestor "$PREVIOUS_SHA" "$EXPECTED_SHA"; then
    echo "Production HEAD $PREVIOUS_SHA содержит коммиты вне целевого main $EXPECTED_SHA." >&2
    echo "Автоматическое переключение могло бы убрать production-код. Деплой остановлен." >&2
    exit 1
fi

# Резервная копия БД создаётся до переключения кода и до миграций.
mkdir -p "$BACKUP_DIR"
ORIGINAL_UMASK="$(umask)"
umask 077
STAMP="$(date +%Y%m%d-%H%M%S)"
SHORT_SHA="${EXPECTED_SHA:0:12}"
BACKUP_FILE="$BACKUP_DIR/daodes_predeploy_$STAMP-$SHORT_SHA.sql.gz"
DB_DEFAULTS_FILE="$(mktemp)"

BACKUP_VALID=0
cleanup() {
    rm -f "$DB_DEFAULTS_FILE"
    if [[ "$BACKUP_VALID" -ne 1 && -n "${BACKUP_FILE:-}" && -f "$BACKUP_FILE" ]]; then
        rm -f "$BACKUP_FILE"
    fi
}
trap cleanup EXIT

DB_NAME="$(DAODES_DB_DEFAULTS_FILE="$DB_DEFAULTS_FILE" php <<'PHP'
<?php
$basePath = getcwd();
require $basePath . '/vendor/autoload.php';
$app = require $basePath . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$connectionName = config('database.default');
$config = config("database.connections.$connectionName");

if (!in_array($connectionName, ['mysql', 'mariadb'], true) || !is_array($config)) {
    fwrite(STDERR, "Текущий драйвер БД не MySQL/MariaDB; автоматический backup невозможен.\n");
    exit(2);
}

$database = $config['database'] ?? null;
if (!$database) {
    fwrite(STDERR, "Не задано имя базы данных.\n");
    exit(2);
}

$values = [
    'host' => $config['host'] ?? null,
    'port' => $config['port'] ?? null,
    'user' => $config['username'] ?? null,
    'password' => $config['password'] ?? null,
    'socket' => $config['unix_socket'] ?? null,
    'default-character-set' => 'utf8mb4',
];

$escape = static function ($value): string {
    return str_replace(["\\", '"', "\n", "\r"], ["\\\\", '\\"', '', ''], (string) $value);
};

$content = "[client]\n";
foreach ($values as $key => $value) {
    if ($value !== null && $value !== '') {
        $content .= $key . '="' . $escape($value) . "\"\n";
    }
}

$file = getenv('DAODES_DB_DEFAULTS_FILE');
if (!$file || file_put_contents($file, $content, LOCK_EX) === false) {
    fwrite(STDERR, "Не удалось создать временный MySQL defaults-файл.\n");
    exit(2);
}
chmod($file, 0600);
echo $database;
PHP
)"

[[ -n "$DB_NAME" ]] || {
    echo "Не удалось определить имя production-БД." >&2
    exit 1
}

echo "Создаю резервную копию БД: $BACKUP_FILE"
"$DUMP_BIN" --defaults-extra-file="$DB_DEFAULTS_FILE" \
    --single-transaction --routines --triggers --hex-blob \
    --default-character-set=utf8mb4 "$DB_NAME" | gzip -c > "$BACKUP_FILE"

gzip -t "$BACKUP_FILE"
BACKUP_SIZE="$(stat -c '%s' "$BACKUP_FILE")"
if [[ "$BACKUP_SIZE" -lt 1024 ]]; then
    echo "Backup подозрительно мал ($BACKUP_SIZE bytes). Деплой отменён." >&2
    exit 1
fi
chmod 600 "$BACKUP_FILE"
BACKUP_VALID=1
umask "$ORIGINAL_UMASK"
echo "Backup проверен: $BACKUP_SIZE bytes"

# Переключение на main разрешено только после проверки чистоты checkout и backup.
if [[ "$CURRENT_BRANCH" != "main" ]]; then
    if git show-ref --verify --quiet refs/heads/main; then
        git switch main
    else
        git switch --create main --track origin/main
    fi
fi

git merge --ff-only "$EXPECTED_SHA"

echo "Устанавливаю PHP-зависимости..."
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader

echo "Собираю frontend..."
npm ci
npm run build

echo "Применяю миграции после проверенного backup..."
php artisan migrate --force

echo "Обновляю кеши Laravel..."
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
php artisan queue:restart

echo "Проверяю production health endpoint..."
curl --fail --silent --show-error --location \
    --connect-timeout 10 --max-time 30 --retry 5 --retry-delay 3 "$HEALTH_URL"

printf '%s\t%s\t%s\t%s\n' \
    "$(date -Is)" "$PREVIOUS_SHA" "$EXPECTED_SHA" "$BACKUP_FILE" \
    >> "$BACKUP_DIR/deploy-history.tsv"

echo
echo "DEPLOY SUCCESS"
echo "Previous: $PREVIOUS_SHA"
echo "Current:  $EXPECTED_SHA"
echo "Backup:   $BACKUP_FILE"
