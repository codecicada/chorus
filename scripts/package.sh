#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Builds the installable app package from a tag or other git ref:
#   build/chorus-<version>.tar.gz, with appinfo/, lib/, templates/, js/, css/, img/, LICENSE,
#   README.md and CHANGELOG.md
#   under the prefix chorus/. <version> is read from appinfo/info.xml at that ref.
# Refuses a dirty working tree. Example: ./scripts/package.sh v0.1.0
set -eu
cd "$(dirname "$0")/.."

fail() { echo "package: $*" >&2; exit 1; }

[ $# -eq 1 ] || { echo "usage: $0 <tag-or-ref>" >&2; exit 2; }
ref="$1"

[ -z "$(git status --porcelain)" ] || fail "the working tree is dirty; commit or remove the changes first"

commit=$(git rev-parse --verify --quiet "$ref^{commit}") || fail "unknown git ref: $ref"

version=$(git show "$commit:appinfo/info.xml" | sed -n 's:.*<version>\(.*\)</version>.*:\1:p' | head -n 1)
[ -n "$version" ] || fail "no <version> in appinfo/info.xml at $ref"

# A release tag must name the version it ships.
if git show-ref --verify --quiet "refs/tags/$ref" && [ "$ref" != "v$version" ]; then
	fail "tag $ref does not match version $version in appinfo/info.xml (expected v$version)"
fi

mkdir -p build
out="build/chorus-$version.tar.gz"
git archive --format=tar.gz --prefix=chorus/ --output="$out" "$commit" \
	appinfo lib templates js css img LICENSE README.md CHANGELOG.md

echo "Built $out from $ref ($(git rev-parse --short "$commit"))"
if command -v sha256sum >/dev/null 2>&1; then
	sha256sum "$out"
fi
