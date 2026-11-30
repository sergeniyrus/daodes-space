#!/usr/bin/env bash
set -Eeuo pipefail

CONFIG_FILE="$HOME/.config/daodes/deploy.env"
[[ -r "$CONFIG_FILE" ]] || {
    echo "DAODES deploy config not found." >&2
    exit 1
}
# shellcheck disable=SC1090
source "$CONFIG_FILE"

APP_PATH="${DAODES_PRODUCTION_PATH:-/home/sergeniyrus/www/daodes}"

if [[ -s "$HOME/.nvm/nvm.sh" ]]; then
    # GitHub SSH session не зависит от интерактивного .bashrc.
    source "$HOME/.nvm/nvm.sh"
    nvm use 24.12.0 >/dev/null
fi

ORIGINAL_COMMAND="${SSH_ORIGINAL_COMMAND:-}"

if [[ "$ORIGINAL_COMMAND" =~ ^deploy[[:space:]]([0-9a-f]{40})$ ]]; then
    EXPECTED_SHA="${BASH_REMATCH[1]}"
else
    echo "This SSH key is restricted to: deploy <main-commit-sha>" >&2
    exit 64
fi

cd "$APP_PATH"
git fetch --prune https://github.com/sergeniyrus/daodes-space.git +refs/heads/main:refs/remotes/origin/main
REMOTE_SHA="$(git rev-parse origin/main)"

if [[ "$REMOTE_SHA" != "$EXPECTED_SHA" ]]; then
    echo "Rejected stale or non-main deploy request: requested=$EXPECTED_SHA origin/main=$REMOTE_SHA" >&2
    exit 1
fi

TMP_SCRIPT="$(mktemp)"
cleanup() {
    rm -f "$TMP_SCRIPT"
}
trap cleanup EXIT

git show "$EXPECTED_SHA:scripts/deploy/deploy-production.sh" > "$TMP_SCRIPT"
[[ -s "$TMP_SCRIPT" ]] || {
    echo "Deployment script missing from requested main commit." >&2
    exit 1
}

chmod 700 "$TMP_SCRIPT"
GITHUB_SHA="$EXPECTED_SHA" DAODES_PRODUCTION_PATH="$APP_PATH" bash "$TMP_SCRIPT"
