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

BRANCH="$(git branch --show-current)"
if [[ "$BRANCH" != "main" ]]; then
    echo "Текущая ветка '$BRANCH'. Не переключаю рабочую ветку автоматически."
    echo "Обновлю только remote-tracking ref origin/main."
    git fetch --prune origin main
    exit 0
fi

BEFORE="$(git rev-parse HEAD)"
git fetch --prune origin main
REMOTE_SHA="$(git rev-parse origin/main)"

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

echo "LOCAL SYNC SUCCESS: $BEFORE -> $REMOTE_SHA"
