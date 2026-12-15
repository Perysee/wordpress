#!/usr/bin/env bash
# Builds perysee.zip as WordPress expects it: a perysee/ folder with the plugin, without the development files.
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir "$work/perysee"
cp -R "$root/perysee.php" "$root/readme.txt" "$root/LICENSE" "$root/includes" "$root/templates" "$root/assets" "$root/languages" "$root/uninstall.php" "$work/perysee/"
rm -f "$root/perysee.zip"
if command -v zip >/dev/null; then (cd "$work" && zip -qr "$root/perysee.zip" perysee); else (cd "$work" && python3 -m zipfile -c "$root/perysee.zip" perysee); fi
echo "perysee.zip"
