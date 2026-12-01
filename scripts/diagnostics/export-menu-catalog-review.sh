#!/usr/bin/env bash
set -Eeuo pipefail

PROD="${1:-$HOME/www/daodes}"
BRANCH="diagnostics/production-git-state-2026-12-01"
REPORT="diagnostics/reports/menu-catalog-review-2026-12-01.json"
REPO_ROOT="$(git -C "$PROD" rev-parse --show-toplevel)"
TMP="$(mktemp -d "$HOME/daodes-menu-review.XXXXXX")"
WORKTREE="$TMP/worktree"
cleanup() {
  git -C "$REPO_ROOT" worktree remove --force "$WORKTREE" >/dev/null 2>&1 || true
  rm -rf "$TMP"
}
trap cleanup EXIT

python3 - "$REPO_ROOT" "$TMP/report.json" <<'PY'
import json, sys, os, re
root, out = sys.argv[1:3]
files = [
 "database/diagnostics/menu_catalog_full_20261130_132820.json",
 "database/diagnostics/menu_catalog_full_20261130_132848.json",
 "database/diagnostics/menu_catalog_full_20261130_133023.json",
]
item_fields = [
 "id","menu_section_id","name","weight","unit","price","description",
 "sort_order","is_active","delivery_enabled","pickup_enabled","dine_in_enabled",
 "is_available","unavailable_reason","created_at","updated_at"
]
section_fields = ["id","name","sort_order","is_active","organization_id"]

def walk(value, path="$"):
    if isinstance(value, dict):
        yield path, value
        for k,v in value.items():
            yield from walk(v, path+"."+str(k))
    elif isinstance(value, list):
        yield path, value
        for i,v in enumerate(value):
            yield from walk(v, f"{path}[{i}]")

def find_records(data, kind):
    found=[]
    for p,obj in walk(data):
        if not isinstance(obj, list) or not obj or not isinstance(obj[0],dict):
            continue
        keys=set(obj[0])
        if kind=="items" and {"name","price"}.issubset(keys) and ("menu_section_id" in keys or "section_id" in keys):
            found.append((p,obj))
        if kind=="sections" and "name" in keys and "id" in keys and ("section" in p.lower() or "menu" in p.lower()):
            found.append((p,obj))
    if not found:
        for p,obj in walk(data):
            if isinstance(obj,dict) and "name" in obj and "price" in obj and ("menu_section_id" in obj or "section_id" in obj):
                found.append((p,[obj]))
    return max(found,key=lambda x:len(x[1])) if found else ("",[])

def find_logs(data):
    matches=[]
    for p,obj in walk(data):
        if isinstance(obj,list) and obj and isinstance(obj[0],dict) and ("activity" in p.lower() or "logs" in p.lower()):
            matches.append((p,obj))
    return max(matches,key=lambda x:len(x[1])) if matches else ("",[])

result={"generated_note":"Redacted menu catalog review. No customer data, user IDs, IP addresses, tokens, or raw activity metadata included.","snapshots":[]}
for rel in files:
    full=os.path.join(root,rel)
    if not os.path.isfile(full):
        result["snapshots"].append({"file":rel,"error":"file missing"})
        continue
    with open(full,encoding="utf-8") as f: data=json.load(f)
    ip,items=find_records(data,"items")
    sp,sections=find_records(data,"sections")
    lp,logs=find_logs(data)
    clean_items=[{k:x.get(k) for k in item_fields if k in x} for x in items if isinstance(x,dict)]
    clean_sections=[{k:x.get(k) for k in section_fields if k in x} for x in sections if isinstance(x,dict)]
    log_counts={}
    for x in logs:
        if not isinstance(x,dict): continue
        typ=next((x.get(k) for k in ("action","event","event_type","type","activity") if isinstance(x.get(k),(str,int))),"unknown")
        typ=str(typ)
        log_counts[typ]=log_counts.get(typ,0)+1
    result["snapshots"].append({
        "file":rel,"top_level_keys":list(data.keys()) if isinstance(data,dict) else [],
        "sections_path":sp,"sections_count":len(clean_sections),"sections":clean_sections,
        "items_path":ip,"items_count":len(clean_items),"items":clean_items,
        "activity_log_path":lp,"activity_log_count":len(logs),"activity_type_counts":log_counts
    })
with open(out,"w",encoding="utf-8") as f: json.dump(result,f,ensure_ascii=False,indent=2)
print("Подготовлен обезличенный обзор каталогов и агрегатов журналов активности.")
PY

git -C "$REPO_ROOT" fetch origin "+refs/heads/$BRANCH:refs/remotes/origin/$BRANCH"
LOCAL_BRANCH="daodes-menu-review-${BASHPID}"
git -C "$REPO_ROOT" worktree add -b "$LOCAL_BRANCH" "$WORKTREE" "origin/$BRANCH"
mkdir -p "$WORKTREE/diagnostics/reports"
cp "$TMP/report.json" "$WORKTREE/$REPORT"
git -C "$WORKTREE" add "$REPORT"
git -C "$WORKTREE" -c user.name="DAODES Diagnostics" -c user.email="diagnostics@users.noreply.github.com" commit -m "Add redacted menu catalog review"
git -C "$WORKTREE" push origin "HEAD:refs/heads/$BRANCH"
echo "ОБЕЗЛИЧЕННЫЙ ОТЧЁТ ОТПРАВЛЕН: https://github.com/sergeniyrus/daodes-space/blob/$BRANCH/$REPORT"
