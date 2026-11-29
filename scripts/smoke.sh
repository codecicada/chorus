#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# End-to-end check of the MCP endpoint against a running Nextcloud (docker compose up -d).
# Needs curl and jq. Settings: NC_URL (default http://localhost:8080), NC_USER, NC_PASSWORD.
set -eu

NC_URL="${NC_URL:-http://localhost:8080}"
NC_USER="${NC_USER:-admin}"
NC_PASSWORD="${NC_PASSWORD:-admin}"
ENDPOINT="$NC_URL/index.php/apps/chorus/mcp"
FILE="chorus-smoke-$$.txt"

fail() { echo "FAIL: $*" >&2; exit 1; }

# rpc <id> <method> <params-json>: prints the JSON-RPC response body.
rpc() {
	curl -sS -u "$NC_USER:$NC_PASSWORD" \
		-H 'Content-Type: application/json' \
		-H 'Accept: application/json, text/event-stream' \
		-H 'MCP-Protocol-Version: 2025-11-25' \
		--data "{\"jsonrpc\":\"2.0\",\"id\":$1,\"method\":\"$2\",\"params\":$3}" \
		"$ENDPOINT"
}

echo "Waiting for Nextcloud with Chorus enabled at $NC_URL ..."
i=0
until curl -fsS -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' \
	"$NC_URL/ocs/v2.php/cloud/capabilities?format=json" 2>/dev/null | jq -e '.ocs.data.capabilities.chorus' >/dev/null; do
	i=$((i + 1))
	[ "$i" -lt 120 ] || fail "Chorus capabilities did not appear"
	sleep 2
done

status=$(curl -s -o /dev/null -w '%{http_code}' -H 'Accept: application/json' -H 'Content-Type: application/json' \
	--data '{"jsonrpc":"2.0","id":0,"method":"ping"}' "$ENDPOINT")
[ "$status" = "401" ] || fail "unauthenticated request returned $status, expected 401"
echo "ok   unauthenticated request is refused (401)"

rpc 1 initialize '{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"smoke","version":"1"}}' \
	| jq -e '.result.serverInfo.name == "chorus" and .result.protocolVersion == "2025-11-25"' >/dev/null \
	|| fail "initialize"
echo "ok   initialize"

rpc 2 tools/list '{}' | jq -e '[.result.tools[].name] | index("files_write") != null' >/dev/null || fail "tools/list has no files_write"
echo "ok   tools/list"

rpc 3 tools/call "{\"name\":\"files_write\",\"arguments\":{\"path\":\"$FILE\",\"content\":\"hello chorus\"}}" \
	| jq -e '.result.structuredContent.created == true' >/dev/null || fail "files_write"
echo "ok   files_write (create)"

rpc 4 tools/call "{\"name\":\"files_read\",\"arguments\":{\"path\":\"$FILE\"}}" \
	| jq -e '.result.content[0].text == "hello chorus"' >/dev/null || fail "files_read"
echo "ok   files_read"

rpc 5 tools/call "{\"name\":\"files_delete\",\"arguments\":{\"path\":\"$FILE\"}}" \
	| jq -e '.result.isError != true' >/dev/null || fail "files_delete"
echo "ok   files_delete"

rpc 6 tools/call "{\"name\":\"files_read\",\"arguments\":{\"path\":\"$FILE\"}}" \
	| jq -e '.result.isError == true' >/dev/null || fail "files_read after delete should be a tool error"
echo "ok   deleted file is gone"

# --- Files: writes into a missing parent folder (spec: "Writes need an existing parent folder") ---
MISSING="chorus-smoke-missing-$$"
# missing_fail <message>: removes $MISSING in case a regression created it, then fails.
missing_fail() {
	rpc 14 tools/call "{\"name\":\"files_delete\",\"arguments\":{\"path\":\"$MISSING\"}}" >/dev/null || true
	fail "$1"
}

rpc 11 tools/call "{\"name\":\"files_write\",\"arguments\":{\"path\":\"$MISSING/a.md\",\"content\":\"x\"}}" \
	| jq -e --arg t "Parent folder not found: /$MISSING" '.result.isError == true and .result.content[0].text == $t' >/dev/null \
	|| missing_fail "files_write into a missing folder must give 'Parent folder not found: /$MISSING'"
echo "ok   files_write into a missing folder is refused"

rpc 12 tools/call "{\"name\":\"files_create_folder\",\"arguments\":{\"path\":\"$MISSING/b\"}}" \
	| jq -e --arg t "Parent folder not found: /$MISSING" '.result.isError == true and .result.content[0].text == $t' >/dev/null \
	|| missing_fail "files_create_folder in a missing folder must give 'Parent folder not found: /$MISSING'"
echo "ok   files_create_folder in a missing folder is refused"

rpc 13 tools/call "{\"name\":\"files_list\",\"arguments\":{\"path\":\"$MISSING\"}}" \
	| jq -e --arg t "Not found: /$MISSING" '.result.isError == true and .result.content[0].text == $t' >/dev/null \
	|| missing_fail "the missing parent folder must not be created"
echo "ok   the missing parent folder was not created"
# --- end of missing parent folder checks ---

rpc 7 tools/call '{"name":"files_read","arguments":{"path":"../admin2/x"}}' \
	| jq -e '.result.isError == true' >/dev/null || fail "path with .. must be refused"
echo "ok   path with .. is refused"

echo "All smoke checks passed."
