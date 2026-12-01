#!/usr/bin/env bash
set -Eeuo pipefail

PROD="${1:-$HOME/www/daodes}"
BRANCH="diagnostics/production-git-state-2026-12-01"
REPORT="diagnostics/reports/menu-catalog-review-v2-2026-12-02.json"
REPO_ROOT="$(git -C "$PROD" rev-parse --show-toplevel)"
TMP="$(mktemp -d "$HOME/daodes-menu-review-v2.XXXXXX")"
WORKTREE="$TMP/worktree"
cleanup() {
  git -C "$REPO_ROOT" worktree remove --force "$WORKTREE" >/dev/null 2>&1 || true
  rm -rf "$TMP"
}
trap cleanup EXIT

python3 - "$REPO_ROOT" "$TMP/report.json" <<'PY'
import json, sys, os, collections
root, out = sys.argv[1:3]
files = [
 "database/diagnostics/menu_catalog_full_20261130_132820.json",
 "database/diagnostics/menu_catalog_full_20261130_132848.json",
 "database/diagnostics/menu_catalog_full_20261130_133023.json",
]
item_fields = ["id","menu_section_id","name","weight","unit","price","description","sort_order","is_active","delivery_enabled","pickup_enabled","dine_in_enabled","is_available","unavailable_reason","created_at","updated_at"]
section_fields = ["id","name","sort_order","is_active","organization_id"]
def compact_records(value, fields):
    if isinstance(value, list):
        return [{k:x.get(k) for k in fields if k in x} for x in value if isinstance(x,dict)]
    if isinstance(value, dict):
        return [{k:x.get(k) for k in fields if k in x} for x in value.values() if isinstance(x,dict)]
    return []
def find_array(value, key):
    if isinstance(value,dict):
        if key in value: return value[key]
        for v in value.values():
            found=find_array(v,key)
            if found is not None: return found
    elif isinstance(value,list):
        for v in value:
            found=find_array(v,key)
            if found is not None: return found
    return None
def aggregate_refs(raw):
    counts=collections.Counter()
    if isinstance(raw,list):
        for row in raw:
            if not isinstance(row,dict): continue
            mid=row.get("menu_item_id")
            if mid is not None: counts[str(mid)] += int(row.get("count",1) or 1)
    elif isinstance(raw,dict):
        for k,v in raw.items():
            if isinstance(v,(int,float)): counts[str(k)] += int(v)
            elif isinstance(v,dict):
                mid=v.get("menu_item_id",k)
                counts[str(mid)] += int(v.get("count",1) or 1)
            elif isinstance(v,list):
                for row in v:
                    if isinstance(row,dict) and row.get("menu_item_id") is not None:
                        counts[str(row["menu_item_id"])] += 1
    return [{"menu_item_id":k,"references_count":v} for k,v in sorted(counts.items(),key=lambda z:int(z[0]) if z[0].isdigit() else z[0])]
def safe_activity(raw):
    rows=[]
    if not isinstance(raw,list): return rows
    for x in raw:
        if not isinstance(x,dict): continue
        row={}
        for k in ("action","event","description","subject_type","subject_id","created_at"):
            if k in x: row[k]=x[k]
        if row: rows.append(row)
    return rows
result={"generated_at_note":"Generated locally from three production diagnostic snapshots. Order references are aggregated by menu_item_id; user identifiers and raw metadata are excluded.","snapshots":[]}
for rel in files:
    full=os.path.join(root,rel)
    if not os.path.isfile(full):
        result["snapshots"].append({"file":rel,"error":"file missing"})
        continue
    with open(full,encoding="utf-8") as f: data=json.load(f)
    items=compact_records(data.get("items"),item_fields)
    sections=compact_records(data.get("sections"),section_fields)
    refs=aggregate_refs(data.get("order_references"))
    logs=safe_activity(data.get("menu_activity_logs"))
    result["snapshots"].append({
      "file":rel,
      "created_at":data.get("created_at"),
      "menu_items_columns":data.get("menu_items_columns"),
      "menu_sections_columns":data.get("menu_sections_columns"),
      "sections_count":len(sections),"sections":sections,
      "items_count":len(items),"items":items,
      "order_references_by_item":refs,
      "order_reference_total":sum(x["references_count"] for x in refs),
      "null_order_item_links":data.get("null_order_item_links"),
      "activity_logs_available":data.get("activity_logs_available"),
      "activity_log_count":len(logs),"activity_logs_safe":logs
    })
with open(out,"w",encoding="utf-8") as f: json.dump(result,f,ensure_ascii=False,indent=2)
print("Сформирован отчёт v2: товары, схема таблиц, ссылки заказов и безопасные поля событий.")
PY

git -C "$REPO_ROOT" fetch origin "+refs/heads/$BRANCH:refs/remotes/origin/$BRANCH"
LOCAL_BRANCH="daodes-menu-review-v2-${BASHPID}"
git -C "$REPO_ROOT" worktree add -b "$LOCAL_BRANCH" "$WORKTREE" "origin/$BRANCH"
mkdir -p "$WORKTREE/diagnostics/reports"
cp "$TMP/report.json" "$WORKTREE/$REPORT"
git -C "$WORKTREE" add "$REPORT"
git -C "$WORKTREE" -c user.name="DAODES Diagnostics" -c user.email="diagnostics@users.noreply.github.com" commit -m "Add menu catalog review with order references"
git -C "$WORKTREE" push origin "HEAD:refs/heads/$BRANCH"
echo "ОТЧЁТ V2 ОТПРАВЛЕН: https://github.com/sergeniyrus/daodes-space/blob/$BRANCH/$REPORT"
