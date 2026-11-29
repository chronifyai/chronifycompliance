#!/usr/bin/env bash
# Build the release ZIP of Chronify.Compliance from the committed tree.
#
# Usage: dev/build-zip.sh [output-directory]
#
# The ZIP holds one folder, chronifycompliance/, ready for Site administration > Plugins > Install plugins.
# Development files are left out through export-ignore in .gitattributes: dev/, .github/, CLAUDE.md and the
# local configuration files. Only committed files are packed, so commit before building.

set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="${1:-$root/build}"
cd "$root"

if ! git diff --quiet || ! git diff --cached --quiet; then
    echo "There are uncommitted changes. Commit them first: the ZIP is built from the last commit." >&2
    exit 1
fi

release="$(sed -n "s/^\$plugin->release *= *'\([^']*\)'.*/\1/p" version.php)"
version="$(sed -n 's/^\$plugin->version *= *\([0-9]*\).*/\1/p' version.php)"
if [ -z "$release" ] || [ -z "$version" ]; then
    echo "Could not read the release and version from version.php." >&2
    exit 1
fi

python3 dev/check-lang-order.py

if grep -nP '[\x{2013}\x{2014}]' lang/en/local_chronifycompliance.php; then
    echo "The language file has an em or en dash." >&2
    exit 1
fi

mkdir -p "$out"
zip="$out/local_chronifycompliance-$release.zip"
rm -f "$zip"
git archive --format=zip --prefix=chronifycompliance/ -o "$zip" HEAD

for path in dev/ .github/ CLAUDE.md; do
    if unzip -l "$zip" | grep -q "chronifycompliance/$path"; then
        echo "The ZIP still holds $path." >&2
        exit 1
    fi
done

echo "Built $zip"
echo "Release $release, version $version, $(unzip -l "$zip" | tail -1 | awk '{print $2}') files, $(du -h "$zip" | cut -f1)."
