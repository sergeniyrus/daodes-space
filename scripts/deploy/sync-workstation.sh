#!/usr/bin/env bash
set -Eeuo pipefail

REPO_PATH="${DAODES_LOCAL_REPO:-}"
[[ -n "$REPO_PATH" && -d "$REPO_PATH/.git" ]] || {
    echo "DAODES_LOCAL_REPO не указывает на Git checkout." >&2
    exit 1
}

exec 9>/tmp/daodes-workstation-sync.lock
flock -n 9 || {
    echo "Синхронизация локального репозитория уже выполняется." >&2
    exit 1
}

cd "$REPO_PATH"
REPO_PATH="$(pwd -P)"
ORIGIN="$(git remote get-url origin)"
case "$ORIGIN" in
    *github.com:sergeniyrus/daodes-space.git|*github.com/sergeniyrus/daodes-space.git) ;;
    *)
        echo "Неверный Git origin: $ORIGIN" >&2
        exit 1
        ;;
esac

while IFS= read -r entry; do
    [[ -z "$entry" ]] && continue
    path="${entry:3}"

    if [[ "$entry" == "?? "* ]]; then
        case "$path" in
            public/.well-known/*|public/.well-known/|app/Console/Commands/*.bak-*) continue ;;
        esac
    fi

    echo "Локальные изменения сохранены, синхронизация пропущена: $entry"
    echo "Репозиторий: $REPO_PATH"
    exit 0
done < <(git status --porcelain=v1 --untracked-files=all)

TARGET_BRANCH="${GITHUB_REF_NAME:-main}"
if ! git check-ref-format --branch "$TARGET_BRANCH" >/dev/null 2>&1; then
    echo "Недопустимое имя целевой ветки: $TARGET_BRANCH" >&2
    exit 1
fi

BRANCH="$(git branch --show-current)"
if [[ "$BRANCH" != "$TARGET_BRANCH" ]]; then
    echo "Локальная ветка '$BRANCH', push пришёл в '$TARGET_BRANCH'."
    echo "Рабочую ветку не переключаю; обновляю только origin/$TARGET_BRANCH."
    git fetch --prune origin "$TARGET_BRANCH"
    exit 0
fi

BEFORE="$(git rev-parse HEAD)"
git fetch --prune origin "$TARGET_BRANCH"
REMOTE_SHA="$(git rev-parse "origin/$TARGET_BRANCH")"

if [[ -n "${GITHUB_SHA:-}" && "$REMOTE_SHA" != "$GITHUB_SHA" ]]; then
    echo "Пропускаю устаревшую синхронизацию: workflow=$GITHUB_SHA, origin/$TARGET_BRANCH=$REMOTE_SHA"
    exit 0
fi

if [[ "$BEFORE" == "$REMOTE_SHA" ]]; then
    echo "Локальный main уже актуален: $BEFORE"
    exit 0
fi

if ! git merge-base --is-ancestor "$BEFORE" "$REMOTE_SHA"; then
    echo "Локальный main разошёлся с origin/main. Ничего не перезаписываю." >&2
    exit 1
fi

git merge --ff-only "$REMOTE_SHA"

CHANGED="$(git diff --name-only "$BEFORE" "$REMOTE_SHA")"
if grep -qxE 'composer\.json|composer\.lock' <<< "$CHANGED"; then
    composer install --no-interaction --prefer-dist
fi
if grep -qxE 'package\.json|package-lock\.json' <<< "$CHANGED"; then
    npm ci
    npm run build
fi

echo "LOCAL SYNC SUCCESS ($TARGET_BRANCH): $BEFORE -> $REMOTE_SHA"
