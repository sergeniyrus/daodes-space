#!/usr/bin/env bash
set -Eeuo pipefail

REPO="sergeniyrus/daodes-space"
WORKFLOW="daodes-deploy.yml"
APP_PATH="${DAODES_PRODUCTION_PATH:-/home/sergeniyrus/www/daodes}"
STATE_DIR="${DAODES_DEPLOY_STATE_DIR:-$HOME/.local/state/daodes}"
STATE_FILE="$STATE_DIR/last-deployed-sha"
LOG_PREFIX="[daodes-deploy-watch]"

for bin in git gh flock mktemp; do
    command -v "$bin" >/dev/null 2>&1 || {
        echo "$LOG_PREFIX missing dependency: $bin" >&2
        exit 1
    }
done

[[ -d "$APP_PATH/.git" ]] || {
    echo "$LOG_PREFIX production Git checkout not found: $APP_PATH" >&2
    exit 1
}

gh auth status >/dev/null 2>&1 || {
    echo "$LOG_PREFIX GitHub CLI is not authenticated for this user." >&2
    exit 1
}

mkdir -p "$STATE_DIR"
chmod 700 "$STATE_DIR"

exec 9>"$STATE_DIR/deploy-watch.lock"
flock -n 9 || exit 0

# Only a successful push-triggered CI run for main is eligible.
SUCCESS_SHA="$(gh api "repos/$REPO/actions/workflows/$WORKFLOW/runs?branch=main&event=push&status=success&per_page=1" --jq '.workflow_runs[0].head_sha // empty')"
[[ "$SUCCESS_SHA" =~ ^[0-9a-f]{40}$ ]] || {
    echo "$LOG_PREFIX no successful main CI run found yet."
    exit 0
}

cd "$APP_PATH"
ORIGIN="$(git remote get-url origin)"
case "$ORIGIN" in
    *github.com:sergeniyrus/daodes-space.git|*github.com/sergeniyrus/daodes-space.git) ;;
    *)
        echo "$LOG_PREFIX production origin mismatch: $ORIGIN" >&2
        exit 1
        ;;
esac

git fetch https://github.com/sergeniyrus/daodes-space.git +refs/heads/main:refs/remotes/origin/main
MAIN_SHA="$(git rev-parse refs/remotes/origin/main)"

# Never deploy an older green run if main has advanced or its latest CI is red.
if [[ "$SUCCESS_SHA" != "$MAIN_SHA" ]]; then
    echo "$LOG_PREFIX latest successful CI is $SUCCESS_SHA, current main is $MAIN_SHA; waiting for current CI."
    exit 0
fi

if [[ -f "$STATE_FILE" ]] && [[ "$(cat "$STATE_FILE")" == "$SUCCESS_SHA" ]]; then
    echo "$LOG_PREFIX already deployed $SUCCESS_SHA"
    exit 0
fi

# Deployment script itself performs clean-tree, ancestry, DB backup, migration,
# fast-forward and health checks. Do not bypass those safeguards.
TMP_SCRIPT="$(mktemp)"
cleanup() { rm -f "$TMP_SCRIPT"; }
trap cleanup EXIT

git show "$SUCCESS_SHA:scripts/deploy/deploy-production.sh" > "$TMP_SCRIPT"
[[ -s "$TMP_SCRIPT" ]] || {
    echo "$LOG_PREFIX deployment script missing from $SUCCESS_SHA" >&2
    exit 1
}
chmod 700 "$TMP_SCRIPT"

echo "$LOG_PREFIX deploying verified main SHA $SUCCESS_SHA"
GITHUB_SHA="$SUCCESS_SHA" DAODES_PRODUCTION_PATH="$APP_PATH" bash "$TMP_SCRIPT"

# Record only after the deployment script and health check succeed.
printf '%s\n' "$SUCCESS_SHA" > "$STATE_FILE.tmp"
chmod 600 "$STATE_FILE.tmp"
mv "$STATE_FILE.tmp" "$STATE_FILE"
echo "$LOG_PREFIX DEPLOY SUCCESS $SUCCESS_SHA"
