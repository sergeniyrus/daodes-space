#!/usr/bin/env bash
set -Eeuo pipefail

SCRIPT_ROOT="$(git rev-parse --show-toplevel)"
SETUP_SCRIPT="$SCRIPT_ROOT/scripts/deploy/setup-local-automation.sh"

if [[ ! -f "$SETUP_SCRIPT" ]]; then
    echo "Новый установщик ещё не получен. Обнови main из GitHub и повтори запуск." >&2
    exit 1
fi

exec bash "$SETUP_SCRIPT" "$@"
