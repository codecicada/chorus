#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Code-signs a package built by scripts/package.sh, in place: adds appinfo/signature.json with
# `occ integrity:sign-app`, run from a Nextcloud server release. Needs PHP with Nextcloud's modules.
# Example: ./scripts/sign-package.sh build/chorus-0.1.0.tar.gz chorus.key chorus.crt
set -eu

# The server release occ comes from. Any version that signs apps will do. To change it, check the
# archive's GPG signature (https://nextcloud.com/install, "Verify") and put its SHA-256 here.
NC_RELEASE=35.0.4
NC_SHA256=512ba61a58aa033d42c1fe672637c26c3826b78684e18260f1447a55d3d1d5ec

fail() { echo "sign-package: $*" >&2; exit 1; }

[ $# -eq 3 ] || { echo "usage: $0 <package> <private key> <certificate>" >&2; exit 2; }
for file in "$@"; do
	[ -s "$file" ] || fail "no such file, or empty: $file"
done
package=$(realpath "$1")
key=$(realpath "$2")
certificate=$(realpath "$3")

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
trap 'exit 1' HUP INT TERM

curl -fsSL --retry 3 -o "$work/nextcloud.tar.bz2" \
	"https://download.nextcloud.com/server/releases/nextcloud-$NC_RELEASE.tar.bz2"
echo "$NC_SHA256  $work/nextcloud.tar.bz2" | sha256sum -c --quiet - \
	|| fail "Nextcloud $NC_RELEASE does not have the expected SHA-256"
tar -xjf "$work/nextcloud.tar.bz2" -C "$work"

# The same file modes for every user, root included.
umask 022
mkdir "$work/stage"
tar --no-same-permissions -xzf "$package" -C "$work/stage"
php -d memory_limit=512M "$work/nextcloud/occ" integrity:sign-app \
	--privateKey="$key" --certificate="$certificate" --path="$work/stage/chorus"
[ -s "$work/stage/chorus/appinfo/signature.json" ] || fail "occ wrote no signature"

tar -czf "$work/signed.tar.gz" -C "$work/stage" chorus
cat "$work/signed.tar.gz" > "$package"
echo "Signed $1"
