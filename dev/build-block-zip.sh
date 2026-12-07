#!/usr/bin/env bash
# Build the ZIP of the companion block, block_chronifycompliance, from the committed tree.
#
# Usage: dev/build-block-zip.sh [output-directory]
#
# The ZIP holds one folder, chronifycompliance/, to install into blocks/ (Site administration > Plugins > Install
# plugins). The block needs local_chronifycompliance. Only committed files are packed, so commit before building.

set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="${1:-$root/build}"
cd "$root"

if ! git diff --quiet -- companion || ! git diff --cached --quiet -- companion; then
    echo "There are uncommitted changes in companion/. Commit them first." >&2
    exit 1
fi

src="companion/block_chronifycompliance"
release="$(sed -n "s/^\$plugin->release *= *'\([^']*\)'.*/\1/p" "$src/version.php")"
mkdir -p "$out"
zip="$out/block_chronifycompliance-$release.zip"
rm -f "$zip"
git archive --format=zip --prefix=chronifycompliance/ -o "$zip" "HEAD:$src"
echo "$zip"
