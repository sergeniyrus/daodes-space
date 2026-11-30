#!/usr/bin/env bash
set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
REPO_PATH="${DAODES_LOCAL_REPO:-$(cd "$SCRIPT_DIR/../.." && pwd -P)}"

[[ -d "$REPO_PATH/.git" ]] || {
    echo "Local DAODES Git checkout not found: $REPO_PATH" >&2
    exit 1
}

exec 9>/tmp/daodes-workstation-sync-"$(id -u)".lock
flock -n 9 || exit 0

cd "$REPO_PATH"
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

    echo "Локальные изменения сохранены, автоматическая синхронизация пропущена: $entry"
    exit 0
done < <(git status --porcelain=v1 --untracked-files=all)

TARGET_BRANCH="$(git branch --show-current)"
if [[ -z "$TARGET_BRANCH" ]] || ! git check-ref-format --branch "$TARGET_BRANCH" >/dev/null 2>&1; then
    echo "Не удалось определить активную локальную ветку; синхронизация пропущена."
    exit 0
fi

BEFORE="$(git rev-parse HEAD)"
PUBLIC_REPO_URL="https://github.com/sergeniyrus/daodes-space.git"
if ! git ls-remote --exit-code "$PUBLIC_REPO_URL" "refs/heads/$TARGET_BRANCH" >/dev/null 2>&1; then
    echo "Удалённая ветка origin/$TARGET_BRANCH пока отсутствует; локальную ветку не меняю."
    exit 0
fi
git fetch --prune "$PUBLIC_REPO_URL" "+refs/heads/$TARGET_BRANCH:refs/remotes/origin/$TARGET_BRANCH"

REMOTE_REF="refs/remotes/origin/$TARGET_BRANCH"
if ! git show-ref --verify --quiet "$REMOTE_REF"; then
    echo "Ветка origin/$TARGET_BRANCH отсутствует; локальную ветку не меняю."
    exit 0
fi

REMOTE_SHA="$(git rev-parse "$REMOTE_REF")"
if [[ "$BEFORE" == "$REMOTE_SHA" ]]; then
    echo "Локальная ветка $TARGET_BRANCH уже актуальна: $BEFORE"
    exit 0
fi

if ! git merge-base --is-ancestor "$BEFORE" "$REMOTE_SHA"; then
    echo "Локальная ветка $TARGET_BRANCH разошлась с origin/$TARGET_BRANCH. Ничего не перезаписываю." >&2
    exit 1
fi

git merge --ff-only "$REMOTE_SHA"

CHANGED="$(git diff --name-only "$BEFORE" "$REMOTE_SHA")"
if grep -qxE 'composer\.json|composer\.lock' <<< "$CHANGED"; then
    echo "Изменились Composer dependencies. Код синхронизирован; composer install не запускаю автоматически."
fi
if grep -qxE 'package\.json|package-lock\.json' <<< "$CHANGED"; then
    echo "Изменились NPM dependencies. Код синхронизирован; npm install/build не запускаю автоматически."
fi

echo "LOCAL SYNC SUCCESS: $TARGET_BRANCH $BEFORE -> $REMOTE_SHA"
