#!/usr/bin/env bash
# Production release: create dist/meyvora-speed.zip (clean, installable), print ZIP contents summary.
#
# ZIP MUST NOT contain: __MACOSX, .DS_Store, ._*, nested .zip, dot-folders (.release etc.), node_modules anywhere.
# Uses build-zip.sh to stage in .release/meyvora-speed then zip to dist/.
set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

echo "=== Meyvora Speed Release ==="
echo "Plugin root: $PLUGIN_ROOT"
echo ""

"$PLUGIN_ROOT/build-zip.sh"

echo ""
VERSION="$(grep "Version:" "$PLUGIN_ROOT/meyvora-speed.php" 2>/dev/null | head -1 | sed 's/.*Version: *//' | tr -d '\r')"
echo "=== Release complete: $PLUGIN_ROOT/dist/meyvora-speed-${VERSION}.zip ==="
