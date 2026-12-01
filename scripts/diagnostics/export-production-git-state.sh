#!/usr/bin/env bash
set -Eeuo pipefail

PROD="${1:-$HOME/www/daodes}"
BRANCH="diagnostics/production-git-state-2026-12-01"
REPORT="diagnostics/reports/production-git-state-2026-12-01.txt"
REPO_ROOT="$(git -C "$PROD" rev-parse --show-toplevel)"
TMP="$(mktemp -d "$HOME/daodes-git-report.XXXXXX")"
WORKTREE="$TMP/worktree"

cleanup() {
  git -C "$REPO_ROOT" worktree remove --force "$WORKTREE" >/dev/null 2>&1 || true
  rm -rf "$TMP"
}
trap cleanup EXIT

echo "Обновляю ссылки origin..."
git -C "$REPO_ROOT" fetch origin "+refs/heads/main:refs/remotes/origin/main" "+refs/heads/$BRANCH:refs/remotes/origin/$BRANCH"

{
  echo "DAODES PRODUCTION GIT DIAGNOSTIC"
  echo "Generated: $(date -Is)"
  echo "Production path: $REPO_ROOT"
  echo
  echo "===== STATUS ====="
  git -C "$REPO_ROOT" status --short --branch
  echo
  echo "===== GRAPH (last 50) ====="
  git -C "$REPO_ROOT" log --graph --decorate --oneline --all -50
  echo
  echo "===== LOCAL COMMITS NOT IN origin/main ====="
  git -C "$REPO_ROOT" log --reverse --format='COMMIT: %H%nPARENTS: %P%nDATE: %aI%nSUBJECT: %s' origin/main..HEAD
  echo
  echo "===== origin/main COMMITS NOT IN PRODUCTION HEAD ====="
  git -C "$REPO_ROOT" log --reverse --format='%H %s' HEAD..origin/main
  echo
  echo "===== MERGE BASE ====="
  git -C "$REPO_ROOT" merge-base HEAD origin/main || true
  echo
  echo "===== LOCAL-ONLY CHANGE SUMMARY ====="
  git -C "$REPO_ROOT" diff --stat origin/main...HEAD
  echo
  echo "===== LOCAL-ONLY CHANGED PATHS ====="
  git -C "$REPO_ROOT" diff --name-status origin/main...HEAD
  echo
  echo "===== LOCAL COMMIT SUMMARIES ====="
  while read -r commit; do
    [ -n "$commit" ] || continue
    git -C "$REPO_ROOT" show --stat --summary --format=fuller "$commit"
    echo
  done < <(git -C "$REPO_ROOT" rev-list --reverse origin/main..HEAD)
  echo "===== END ====="
} > "$TMP/report.txt"

echo "Создаю отдельную временную рабочую копию от origin/main..."
LOCAL_BRANCH="daodes-diagnostic-report-${BASHPID}"
git -C "$REPO_ROOT" worktree add -b "$LOCAL_BRANCH" "$WORKTREE" "origin/$BRANCH"

mkdir -p "$WORKTREE/diagnostics/reports"
cp "$TMP/report.txt" "$WORKTREE/$REPORT"
git -C "$WORKTREE" add "$REPORT"
git -C "$WORKTREE" -c user.name="DAODES Diagnostics" -c user.email="diagnostics@users.noreply.github.com" commit -m "Add production Git state diagnostic report"
git -C "$WORKTREE" push origin "HEAD:refs/heads/$BRANCH"

echo
echo "ОТЧЁТ ОТПРАВЛЕН:"
echo "https://github.com/sergeniyrus/daodes-space/blob/$BRANCH/$REPORT"
