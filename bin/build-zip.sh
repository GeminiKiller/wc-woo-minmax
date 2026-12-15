#!/usr/bin/env bash
# Builds dist/wc-minmax-qty-<version>.zip from the committed files (see .gitattributes).
# The zip holds a wc-minmax-qty/ folder, ready for Plugins → Add New → Upload.
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(sed -n 's/^ \* Version: *//p' wc-minmax-qty.php | tr -d '[:space:]')
if [ -n "${1:-}" ] && [ "${1#v}" != "$version" ]; then
	echo "Tag $1 does not match plugin version $version" >&2
	exit 1
fi
mkdir -p dist
out="dist/wc-minmax-qty-${version}.zip"
git archive --format=zip --prefix=wc-minmax-qty/ -o "$out" HEAD
echo "$out"
