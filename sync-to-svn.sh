#!/usr/bin/env bash
# Sync plugin files to the WordPress.org SVN working copy.
# Usage: ./sync-to-svn.sh
set -e

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SVN="/Volumes/Work/Meyvora-Parent/01SVN/meyvora-speed"

echo "=== Meyvora Speed — Sync to SVN ==="
echo "Source : $SRC"
echo "SVN    : $SVN"
echo ""

# 1) Ensure SVN directory structure exists
mkdir -p "$SVN/trunk" "$SVN/assets"

# 2) Sync plugin code → trunk (exclude dev/build-only files)
echo "--- Syncing plugin files to trunk ---"
#
# To avoid accidentally committing dev/root files (like `.gitignore`) to SVN trunk,
# we explicitly INCLUDE only the plugin runtime paths that belong in trunk,
# then exclude everything else.
rsync -av --delete \
  --exclude=".DS_Store" \
  --exclude="assets/banner-1544x500.png" \
  --exclude="assets/banner-772x250.png" \
  --exclude="assets/icon-128x128.png" \
  --exclude="assets/icon-256x256.png" \
  --include="meyvora-speed.php" \
  --include="advanced-cache.php" \
  --include="readme.txt" \
  --include="uninstall.php" \
  --include="index.php" \
  --include="admin/***" \
  --include="includes/***" \
  --include="assets/***" \
  --include="cli/***" \
  --include="languages/***" \
  --include="modules/***" \
  --exclude="*" \
  "$SRC/" "$SVN/trunk/"
echo ""

# 3) Copy WordPress.org directory assets → assets/
echo "--- Syncing WordPress.org directory assets ---"
for f in banner-1544x500.png banner-772x250.png icon-128x128.png icon-256x256.png; do
  if [ -f "$SRC/assets/$f" ]; then
    cp "$SRC/assets/$f" "$SVN/assets/$f"
    echo "  Copied: $f"
  else
    echo "  Skipped (not found): $f"
  fi
done
echo ""

# 4) Stage new and deleted files in SVN
echo "--- Staging SVN adds/deletes ---"
cd "$SVN"
svn status | awk '/^\?/ {print $2}' | while IFS= read -r f; do
  svn add "$f"
done
svn status | awk '/^\!/ {print $2}' | while IFS= read -r f; do
  svn delete "$f"
done
echo ""

# 5) Print current SVN status
echo "--- SVN status (ready to commit) ---"
svn status
echo ""
echo "=== Done. Review the status above, then run: ==="
echo "    cd \"$SVN\" && svn commit -m \"Release vX.Y.Z\""
