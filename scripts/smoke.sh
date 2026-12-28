#!/bin/sh
# SPDX-FileCopyrightText: 2026 Chorus contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# End-to-end check of the MCP endpoint against a running Nextcloud (docker compose up -d).
# Needs curl and jq. Settings: NC_URL (default http://localhost:8080), NC_USER, NC_PASSWORD,
# SMOKE_OCC (the command that runs occ in that Nextcloud).
set -eu

NC_URL="${NC_URL:-http://localhost:8080}"
NC_USER="${NC_USER:-admin}"
NC_PASSWORD="${NC_PASSWORD:-admin}"
SMOKE_OCC="${SMOKE_OCC:-docker compose exec -T -u www-data nextcloud php /var/www/html/occ}"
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

# --- Endpoint error responses -------------------------------------------------------------
# Chorus answers unauthenticated requests as Nextcloud's own sign-in would, before the Origin
# check. Verified on Nextcloud 34 and 35.

# ep_probe <curl args...>: POSTs to the endpoint; sets ep_status, ep_body and ep_location.
ep_probe() {
	ep_out=$(curl -sS -w '\n%{http_code} %{redirect_url}' -H 'Content-Type: application/json' "$@" "$ENDPOINT")
	ep_body=$(printf '%s\n' "$ep_out" | sed '$d')
	ep_status=$(printf '%s\n' "$ep_out" | tail -n 1 | cut -d ' ' -f 1)
	ep_location=$(printf '%s\n' "$ep_out" | tail -n 1 | cut -s -d ' ' -f 2-)
}
EP_PING='{"jsonrpc":"2.0","id":0,"method":"ping"}'

ep_probe -H 'Accept: application/json' --data "$EP_PING"
[ "$ep_status" = "401" ] || fail "unauthenticated JSON request returned $ep_status, expected 401"
printf '%s' "$ep_body" | jq -e '(.message | type == "string") and (has("jsonrpc") | not)' >/dev/null \
	|| fail "unauthenticated JSON request: expected Nextcloud's {\"message\": ...} body, got $ep_body"
echo "ok   unauthenticated JSON request gets Nextcloud's 401 {\"message\": ...}, not JSON-RPC"

ep_probe -H 'Accept: text/html' --data "$EP_PING"
[ "$ep_status" = "303" ] || fail "unauthenticated HTML request returned $ep_status, expected 303"
case "$ep_location" in
	*/login\?redirect_url=/index.php/apps/chorus/mcp) ;;
	*) fail "unauthenticated HTML request redirected to '$ep_location', expected the login page" ;;
esac
echo "ok   unauthenticated HTML request is redirected to the login page (303)"

ep_probe -H 'Origin: https://evil.example' -H 'Accept: application/json' --data "$EP_PING"
[ "$ep_status" = "401" ] || fail "unauthenticated request with an untrusted Origin returned $ep_status, expected 401"
echo "ok   unauthenticated request with an untrusted Origin gets 401 (sign-in runs first)"

ep_probe -u "$NC_USER:$NC_PASSWORD" -H 'Origin: https://evil.example' -H 'Accept: application/json' --data "$EP_PING"
[ "$ep_status" = "403" ] || fail "signed-in request with an untrusted Origin returned $ep_status, expected 403"
printf '%s' "$ep_body" | jq -e '.id == null and .error.code == -32600 and .error.message == "Origin not allowed"' >/dev/null \
	|| fail "signed-in request with an untrusted Origin: unexpected body $ep_body"
echo "ok   signed-in request with an untrusted Origin gets 403"

ep_probe -u "$NC_USER:$NC_PASSWORD" -H 'Accept: application/json' -H 'MCP-Protocol-Version: 2024-11-05' \
	--data '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2024-11-05","capabilities":{},"clientInfo":{"name":"smoke","version":"1"}}}'
[ "$ep_status" = "200" ] || fail "initialize with an unsupported MCP-Protocol-Version returned $ep_status, expected 200"
printf '%s' "$ep_body" | jq -e '.result.protocolVersion == "2025-11-25"' >/dev/null \
	|| fail "initialize with an unsupported MCP-Protocol-Version did not negotiate 2025-11-25: $ep_body"
echo "ok   initialize ignores an unsupported MCP-Protocol-Version header and negotiates"

ep_probe -u "$NC_USER:$NC_PASSWORD" -H 'Accept: application/json' -H 'MCP-Protocol-Version: 2024-11-05' --data "$EP_PING"
[ "$ep_status" = "400" ] || fail "ping with an unsupported MCP-Protocol-Version returned $ep_status, expected 400"
printf '%s' "$ep_body" | jq -e '.error.code == -32600 and .error.message == "Unsupported MCP-Protocol-Version: 2024-11-05"' >/dev/null \
	|| fail "ping with an unsupported MCP-Protocol-Version: unexpected body $ep_body"
echo "ok   other methods refuse an unsupported MCP-Protocol-Version header (400)"

# Spec: mcp-endpoint "Request size". A body of 8 MiB + 1 byte that is valid JSON, sent from a
# file because it is larger than one command-line argument may be.
big_body=$(mktemp)
{ head -c 8388563 /dev/zero | tr '\0' ' '; printf '%s' '{"jsonrpc":"2.0","id":0,"method":"tools/list"}'; } >"$big_body"
[ "$(wc -c <"$big_body")" -eq 8388609 ] || fail "the request size probe body is not 8388609 bytes"
ep_probe -u "$NC_USER:$NC_PASSWORD" -H 'Accept: application/json' --data-binary "@$big_body" \
	|| { rm -f "$big_body"; fail "signed-in body over 8 MiB: the request failed (a front proxy may limit the body size)"; }
rm -f "$big_body"
[ "$ep_status" = "413" ] || fail "signed-in body over 8 MiB returned $ep_status, expected 413 from Chorus"
printf '%s' "$ep_body" | jq -e '.id == null and .error.code == -32600 and .error.message == "Request too large"' >/dev/null \
	|| fail "signed-in body over 8 MiB: unexpected body $ep_body"
echo "ok   signed-in body over 8 MiB gets 413 Request too large"
# --- End of endpoint error responses ------------------------------------------------------

rpc 1 initialize '{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"smoke","version":"1"}}' \
	| jq -e '.result.serverInfo.name == "chorus" and .result.protocolVersion == "2025-11-25"' >/dev/null \
	|| fail "initialize"
echo "ok   initialize"
rpc 1 initialize '{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"smoke","version":"1"}}' \
	| jq -e '.result.instructions | contains("untrusted")' >/dev/null || fail "initialize instructions must mention untrusted text"
echo "ok   initialize instructions mention untrusted text"

# Spec: mcp-endpoint, the stateless revision is not served; provider-contract, tools only.
rpc 2 initialize '{"protocolVersion":"2026-07-28","capabilities":{},"clientInfo":{"name":"smoke","version":"1"}}' \
	| jq -e '.result.protocolVersion == "2025-11-25" and .result.capabilities == {"tools": {"listChanged": false}}' >/dev/null \
	|| fail "initialize with 2026-07-28 did not negotiate 2025-11-25 with tools only"
echo "ok   initialize with 2026-07-28 negotiates 2025-11-25, tools only"
for method in resources/list prompts/list; do
	rpc 3 "$method" '{}' | jq -e --arg m "$method" '.error.code == -32601 and .error.message == "Method not found: \($m)" and .id == 3' >/dev/null \
		|| fail "$method was not refused with -32601"
done
echo "ok   resources/list and prompts/list are not served (-32601)"

# --- Grants (spec: grants) -----------------------------------------------------------------
# occ <args...>: runs occ in the Nextcloud under test.
occ() { $SMOKE_OCC "$@"; }
# A user grant overrides any group grant or default left on a dev instance.
occ chorus:grant:set files read --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set"
trap 'occ chorus:grant:remove files --user="$NC_USER" >/dev/null 2>&1 || true' EXIT
# The admin API checks below replace this trap with one that also removes what they create.

rpc 15 tools/list '{}' \
	| jq -e '[.result.tools[].name] | (index("files_read") != null) and (index("files_write") == null) and (index("files_create_folder") == null) and (index("files_delete") == null)' >/dev/null \
	|| fail "with grant read, tools/list must hold files_read and no write or delete tool"
echo "ok   grant read hides the write and delete tools"

rpc 16 tools/call "{\"name\":\"files_delete\",\"arguments\":{\"path\":\"$FILE\"}}" \
	| jq -e '.error.code == -32602 and .error.message == "Unknown tool: files_delete"' >/dev/null \
	|| fail "with grant read, files_delete must be refused as an unknown tool"
echo "ok   grant read refuses files_delete as an unknown tool"

occ chorus:grant:list files --output=json \
	| jq -e --arg u "$NC_USER" 'index({"app": "files", "target": "user", "id": $u, "level": "read"}) != null' >/dev/null \
	|| fail "occ chorus:grant:list must show the user grant"
echo "ok   occ chorus:grant:list"

# --- Grants admin API (spec: grants, "Admin API manages grants") ------------------------------
API="$NC_URL/ocs/v2.php/apps/chorus/api/v1/grants"
SMOKE_USER="chorus-smoke-$$"
SMOKE_USER_PASSWORD="Smoke-$$-$(date +%s)-pw-Xq7v"
JAR=$(mktemp)
TASKS_URL="$NC_URL/remote.php/dav/calendars/$NC_USER/chorus-smoke-$$/"
# restore_confirmation: takes the smoke test's ranges out of allowed_no_password_confirmation_ranges.
restore_confirmation() {
	[ -n "${CONFIRM_RANGES:-}" ] || return 0
	occ config:system:delete allowed_no_password_confirmation_ranges 990 >/dev/null 2>&1 || true
	occ config:system:delete allowed_no_password_confirmation_ranges 991 >/dev/null 2>&1 || true
	[ -z "${CONFIRM_UNSET:-}" ] || occ config:system:delete allowed_no_password_confirmation_ranges >/dev/null 2>&1 || true
	occ config:app:delete chorus smoke_confirmation >/dev/null 2>&1 || true
	CONFIRM_RANGES=
}
cleanup() {
	restore_confirmation
	rm -f "${PJAR:-}"
	occ chorus:grant:remove files --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove files --group=admin >/dev/null 2>&1 || true
	occ chorus:grant:remove files --default >/dev/null 2>&1 || true
	occ chorus:grant:remove files_trashbin --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove files_versions --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove files_versions --user="$SMOKE_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove calendar --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove contacts --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove notes --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove deck --user="$NC_USER" >/dev/null 2>&1 || true
	occ user:setting --delete "$NC_USER" core timezone >/dev/null 2>&1 || true
	[ -z "${BOARD_ID:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -X DELETE \
		"$NC_URL/index.php/apps/deck/api/v1.0/boards/$BOARD_ID" 2>/dev/null || true
	occ chorus:grant:remove spreed --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove news --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove whiteboard --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove collectives --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove tables --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove tables --user="$SMOKE_USER" >/dev/null 2>&1 || true
	# Deleting the table removes its views and their shares.
	[ -z "${TABLE_ID:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -X DELETE \
		"$NC_URL/index.php/apps/tables/api/1/tables/$TABLE_ID" 2>/dev/null || true
	occ chorus:grant:remove files_sharing --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove files_sharing --user="$SMOKE_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove systemtags --user="$NC_USER" >/dev/null 2>&1 || true
	occ chorus:grant:remove chorus --user="$NC_USER" >/dev/null 2>&1 || true
	[ -z "${DECK_LIMITED:-}" ] || occ app:enable deck >/dev/null 2>&1 || true
	[ -z "${FIND_NOTE:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/index.php/apps/notes/api/v1/notes/$FIND_NOTE" 2>/dev/null || true
	[ -z "${FIND_ROOM:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -X DELETE \
		"$NC_URL/ocs/v2.php/apps/spreed/api/v4/room/$FIND_ROOM" 2>/dev/null || true
	# Put the fallback grant and the app's enablement back as the fallback checks found them.
	[ -z "${FALLBACK_WAS:-}" ] || occ chorus:grant:fallback "$FALLBACK_WAS" >/dev/null 2>&1 || true
	[ -z "${ENABLED_WAS:-}" ] || occ app:enable chorus >/dev/null 2>&1 || true
	if [ -n "${OAUTH_WAS:-}" ]; then
		occ chorus:oauth:revoke "$NC_USER" >/dev/null 2>&1 || true
		occ config:app:delete chorus oauth_enabled >/dev/null 2>&1 || true
		occ config:app:delete chorus oauth_registration_enabled >/dev/null 2>&1 || true
		rm -f "${OJAR:-}" "${SJAR:-}"
	fi
	[ -z "${MOVE_DIR:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/remote.php/dav/files/$NC_USER/$MOVE_DIR" 2>/dev/null || true
	# Put shareapi_allow_view_without_download back as the move and copy checks found it.
	case "${VIEW_WAS:-}" in
		'') ;;
		unset) occ config:app:delete core shareapi_allow_view_without_download >/dev/null 2>&1 || true ;;
		*) occ config:app:set core shareapi_allow_view_without_download --value "$VIEW_WAS" >/dev/null 2>&1 || true ;;
	esac
	[ -z "${SEARCH_DIR:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/remote.php/dav/files/$NC_USER/$SEARCH_DIR" 2>/dev/null || true
	[ -z "${TAG_ID:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/remote.php/dav/systemtags/$TAG_ID" 2>/dev/null || true
	for path in "${TRASH_DIR:-}" "${TRASH_TOP:-}"; do
		[ -z "$path" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
			"$NC_URL/remote.php/dav/files/$NC_USER/$path" 2>/dev/null || true
	done
	[ -z "${VERSIONS_FILE:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/remote.php/dav/files/$NC_USER/$VERSIONS_FILE" 2>/dev/null || true
	# Deleting the folder removes its shares.
	[ -z "${SHARE_DIR:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/remote.php/dav/files/$NC_USER/$SHARE_DIR" 2>/dev/null || true
	[ -z "${SHARE_GROUP:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -X DELETE \
		"$NC_URL/ocs/v2.php/cloud/groups/$SHARE_GROUP" 2>/dev/null || true
	# Trash the smoke collective, then delete it with its team.
	if [ -n "${COLL_ID:-}" ]; then
		curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -X DELETE \
			"$NC_URL/ocs/v2.php/apps/collectives/api/v1.0/collectives/$COLL_ID" 2>/dev/null || true
		curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -X DELETE \
			"$NC_URL/ocs/v2.php/apps/collectives/api/v1.0/collectives/trash/$COLL_ID?circle=true" 2>/dev/null || true
	fi
	[ -z "${BOARD:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/remote.php/dav/files/$NC_USER/$BOARD" 2>/dev/null || true
	[ -z "${NEWS_FEED_ID:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/index.php/apps/news/api/v1-3/feeds/$NEWS_FEED_ID" 2>/dev/null || true
	[ -z "${NEWS_FOLDER:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/index.php/apps/news/api/v1-3/folders/$NEWS_FOLDER" 2>/dev/null || true
	[ -z "${NEWS_FILE:-}" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE \
		"$NC_URL/remote.php/dav/files/$NC_USER/$NEWS_FILE" 2>/dev/null || true
	# Put allow_local_remote_servers back as the News checks found it.
	case "${NEWS_LOCAL:-}" in
		'') ;;
		unset) occ config:system:delete allow_local_remote_servers >/dev/null 2>&1 || true ;;
		*) occ config:system:set allow_local_remote_servers --value "$NEWS_LOCAL" --type boolean >/dev/null 2>&1 || true ;;
	esac
	for token in "${TALK_TOKEN:-}" "${TALK_CREATED:-}" "${TALK_DM:-}"; do
		[ -z "$token" ] || curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -X DELETE \
			"$NC_URL/ocs/v2.php/apps/spreed/api/v4/room/$token" 2>/dev/null || true
	done
	occ config:app:delete spreed start_conversations >/dev/null 2>&1 || true
	curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE "$TASKS_URL" 2>/dev/null || true
	curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -X DELETE \
		"$NC_URL/ocs/v2.php/cloud/users/$SMOKE_USER" 2>/dev/null || true
	for app_secret in "${APP_PASSWORD:-}" "${APP_CLIENT:-}"; do
		[ -z "$app_secret" ] || curl -sS -o /dev/null -u "$NC_USER:$app_secret" -H 'OCS-APIRequest: true' -X DELETE \
			"$NC_URL/ocs/v2.php/core/apppassword" 2>/dev/null || true
	done
	rm -f "$JAR"
}
trap cleanup EXIT
# dash runs an EXIT trap on a signal only if the signal is trapped too.
trap 'exit 130' INT TERM HUP

# api <curl args...>: calls the grants API as an OCS client; sets api_status and api_body.
api() {
	api_out=$(curl -sS -w '\n%{http_code}' -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$@")
	api_body=$(printf '%s\n' "$api_out" | sed '$d')
	api_status=$(printf '%s\n' "$api_out" | tail -n 1)
}
# api_admin <curl args...>: api as the admin.
api_admin() { api -u "$NC_USER:$NC_PASSWORD" "$@"; }

api_admin --data app=files --data level=write --data group=admin "$API"
[ "$api_status" = "200" ] || fail "API set returned $api_status: $api_body"
printf '%s' "$api_body" | jq -e '.ocs.data == {"app": "files", "target": "group", "id": "admin", "level": "write"}' >/dev/null \
	|| fail "API set: unexpected body $api_body"
echo "ok   API sets a group grant"

api_admin "$API?app=files"
printf '%s' "$api_body" | jq -e '.ocs.data | index({"app": "files", "target": "group", "id": "admin", "level": "write"}) != null' >/dev/null \
	|| fail "API list must hold the group grant: $api_body"
occ chorus:grant:list files --output=json | jq -e 'index({"app": "files", "target": "group", "id": "admin", "level": "write"}) != null' >/dev/null \
	|| fail "occ must see the grant the API set"
echo "ok   API lists grants in occ's shape, and occ sees the API's change"

# api_refused <message> <curl args...>: the admin's request must give 400 with occ's message.
api_refused() {
	expected="$1"; shift
	api_admin "$@"
	[ "$api_status" = "400" ] || fail "expected 400 '$expected', got $api_status: $api_body"
	printf '%s' "$api_body" | jq -e --arg m "$expected" '.ocs.meta.message == $m' >/dev/null \
		|| fail "expected message '$expected', got $api_body"
}
api_refused 'Unknown user: nobody' --data app=files --data level=read --data user=nobody "$API"
api_refused 'Unknown level: admin' --data app=files --data level=admin --data group=admin "$API"
api_refused 'Invalid app id: My-App' --data app=My-App --data level=read --data default=true "$API"
api_refused 'Give exactly one of --user, --group or --default' --data app=files --data level=read --data group=admin --data default=true "$API"
occ chorus:grant:list files --output=json | jq -e 'map(select(.target == "default")) == []' >/dev/null \
	|| fail "a refused API call must change nothing"
echo "ok   API refuses bad input with occ's messages and changes nothing"

api_admin -X DELETE "$API?app=files&group=admin"
printf '%s' "$api_body" | jq -e '.ocs.data.removed == true' >/dev/null || fail "API remove: $api_status $api_body"
api_admin -X DELETE "$API?app=files&group=admin"
[ "$api_status" = "200" ] || fail "API remove of a missing grant returned $api_status"
printf '%s' "$api_body" | jq -e '.ocs.data.removed == false' >/dev/null || fail "API remove of a missing grant: $api_body"
echo "ok   API removes a grant; removing a missing one succeeds with removed false"

api_admin --data-urlencode "userid=$SMOKE_USER" --data-urlencode "password=$SMOKE_USER_PASSWORD" "$NC_URL/ocs/v2.php/cloud/users"
[ "$api_status" = "200" ] || fail "could not create the non-admin user: $api_status $api_body"
api -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" "$API"
[ "$api_status" = "403" ] || fail "non-admin API list returned $api_status, expected 403"
api -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" --data app=files --data level=delete --data default=true "$API"
[ "$api_status" = "403" ] || fail "non-admin API set returned $api_status, expected 403"
echo "ok   API refuses a non-admin (403)"

# A browser session: sign in through the login form, then call the API with only the cookie.
token=$(curl -sS -c "$JAR" -b "$JAR" "$NC_URL/login" | sed -n 's/.*data-requesttoken="\([^"]*\)".*/\1/p' | head -n 1)
[ -n "$token" ] || fail "no requesttoken on the login page"
status=$(curl -sS -o /dev/null -w '%{http_code}' -c "$JAR" -b "$JAR" -H "Origin: $NC_URL" \
	--data-urlencode "user=$NC_USER" --data-urlencode "password=$NC_PASSWORD" --data-urlencode "requesttoken=$token" "$NC_URL/login")
[ "$status" = "303" ] || fail "browser sign-in returned $status, expected 303"
token=$(curl -sS -c "$JAR" -b "$JAR" "$NC_URL/index.php/settings/admin/chorus" | sed -n 's/.*data-requesttoken="\([^"]*\)".*/\1/p' | head -n 1)
[ -n "$token" ] || fail "no requesttoken on the Chorus settings page"
status=$(curl -sS -o /dev/null -w '%{http_code}' -b "$JAR" -H 'Accept: application/json' \
	--data app=files --data level=delete --data default=true "$API")
[ "$status" = "412" ] || fail "browser-session API set without requesttoken or OCS-APIRequest returned $status, expected 412"
occ chorus:grant:list files --output=json | jq -e 'map(select(.target == "default")) == []' >/dev/null \
	|| fail "a CSRF-refused API call must change nothing"
status=$(curl -sS -o /dev/null -w '%{http_code}' -b "$JAR" -H 'Accept: application/json' -H "requesttoken: $token" \
	-X DELETE "$API?app=files&default=true")
[ "$status" = "200" ] || fail "browser-session API call with the requesttoken returned $status, expected 200"
echo "ok   API refuses a browser-session call without CSRF token or OCS-APIRequest (412), accepts one with the token"
# Spec: mcp-endpoint, "Signed-in users only": the session cookie alone does not sign in at the
# endpoint, even with a trusted Origin and the requesttoken.
ep_probe -b "$JAR" -H "Origin: $NC_URL" -H "requesttoken: $token" -H 'Accept: application/json' --data "$EP_PING"
[ "$ep_status" = "401" ] || fail "browser-session request to the endpoint returned $ep_status, expected 401"
printf '%s' "$ep_body" | jq -e '(.message | type == "string") and (has("jsonrpc") | not)' >/dev/null \
	|| fail "browser-session request to the endpoint: expected Nextcloud's {\"message\": ...} body, got $ep_body"
ep_probe -b "$JAR" -u "$NC_USER:$NC_PASSWORD" -H 'Accept: application/json' --data "$EP_PING"
[ "$ep_status" = "200" ] || fail "browser session plus HTTP Basic returned $ep_status, expected 200"
echo "ok   the endpoint refuses a browser session without an Authorization header (401)"

# Writes need a recent password confirmation (spec: grants, "Admin API writes need password
# confirmation"; oauth, "OAuth switch"). The admin calls above sign in with this throwaway
# instance's login password, which Nextcloud counts as a confirmation; an app password never does.
APP_PASSWORD=$(curl -sS -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
	"$NC_URL/ocs/v2.php/core/getapppassword" | jq -r '.ocs.data.apppassword')
[ -n "$APP_PASSWORD" ] && [ "$APP_PASSWORD" != null ] || fail "could not create an app password for $NC_USER"
# api_unconfirmed <curl args...>: the admin's request with the app password must give 403 and change nothing.
api_unconfirmed() {
	api -u "$NC_USER:$APP_PASSWORD" "$@"
	[ "$api_status" = "403" ] || fail "app-password write returned $api_status, expected 403: $api_body"
	printf '%s' "$api_body" | jq -e '(.message // .ocs.meta.message) == "Password confirmation is required"' >/dev/null \
		|| fail "app-password write: expected 'Password confirmation is required', got $api_body"
}
# Each write asks for the opposite of the current value, so a write that got through would show.
oauth_before=$(occ config:app:get chorus oauth_enabled 2>/dev/null || true)
fallback_before=$(occ chorus:grant:fallback) || fail "occ chorus:grant:fallback"
fallback_other=none; [ "$fallback_before" != none ] || fallback_other=read
oauth_other=true; [ "$oauth_before" != true ] || oauth_other=false
api_unconfirmed --data app=files --data level=delete --data default=true "$API"
api_unconfirmed -X DELETE "$API?app=files&user=$NC_USER"
api_unconfirmed --data "level=$fallback_other" "$NC_URL/ocs/v2.php/apps/chorus/api/v1/fallback"
api_unconfirmed --data "enabled=$oauth_other" "$NC_URL/ocs/v2.php/apps/chorus/api/v1/oauth"
occ chorus:grant:list files --output=json \
	| jq -e --arg u "$NC_USER" 'map(select(.target == "default")) == [] and index({"app": "files", "target": "user", "id": $u, "level": "read"}) != null' >/dev/null \
	|| fail "an unconfirmed API write must change no grant"
[ "$(occ chorus:grant:fallback)" = "$fallback_before" ] || fail "an unconfirmed fallback write must change nothing"
[ "$(occ config:app:get chorus oauth_enabled 2>/dev/null || true)" = "$oauth_before" ] || fail "an unconfirmed OAuth switch must change nothing"
api -u "$NC_USER:$APP_PASSWORD" "$API?app=files"
[ "$api_status" = "200" ] || fail "app-password API list returned $api_status, expected 200"
echo "ok   API writes with an app password need a password confirmation (403); reads do not"
# --- Fallback grant and opening Chorus (specs: grants, security-model) ---------------------------
FALLBACK_API="$NC_URL/ocs/v2.php/apps/chorus/api/v1/fallback"
FALLBACK_WAS=$(occ chorus:grant:fallback) || fail "occ chorus:grant:fallback"
occ chorus:grant:fallback delete >/dev/null 2>&1 && fail "occ chorus:grant:fallback delete must fail"
[ "$(occ chorus:grant:fallback)" = "$FALLBACK_WAS" ] || fail "a refused fallback must change nothing"
status=$(curl -sS -o /dev/null -w '%{http_code}' -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" -H 'OCS-APIRequest: true' --data level=none "$FALLBACK_API")
[ "$status" = "403" ] || fail "a non-admin setting the fallback got $status, expected 403"
curl -sS -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json' --data level=none "$FALLBACK_API" \
	| jq -e '.ocs.data == {"level": "none"}' >/dev/null || fail "admin API setting the fallback to none"
[ "$(occ chorus:grant:fallback)" = "none" ] || fail "occ chorus:grant:fallback must print none after the API set it"
echo "ok   fallback grant: occ and API; delete refused; a non-admin gets 403"
# as_smoke_user <id> <method> <params>: a JSON-RPC request as the second user, who has no grant here.
as_smoke_user() {
	curl -sS -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" -H 'Content-Type: application/json' -H 'Accept: application/json' \
		-H 'MCP-Protocol-Version: 2025-11-25' --data "{\"jsonrpc\":\"2.0\",\"id\":$1,\"method\":\"$2\",\"params\":$3}" "$ENDPOINT"
}
as_smoke_user 60 tools/list '{}' | jq -e '.result.tools == []' >/dev/null || fail "with fallback none, a user without grants must list no tool"
occ chorus:grant:set files read --group=admin >/dev/null || fail "grant read on files to admin"
as_smoke_user 61 tools/list '{}' | jq -e '.result.tools == []' >/dev/null || fail "a grant for another group must not reach the second user"
rpc 62 tools/list '{}' | jq -e '[.result.tools[].name] | index("files_read") != null' >/dev/null || fail "the granted group must list files_read"
occ chorus:grant:remove files --group=admin >/dev/null
echo "ok   fallback none: a user without a grant lists no tool; a group grant reaches only that group"
ENABLED_WAS=$(occ config:app:get chorus enabled)
[ "$ENABLED_WAS" = "yes" ] || fail "the smoke expects Chorus enabled for everyone, found $ENABLED_WAS"
occ app:enable chorus --groups admin >/dev/null || fail "occ app:enable chorus --groups admin"
sleep 4 # past the web server's 3 s app config cache
status=$(curl -sS -o /dev/null -w '%{http_code}' -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" -H 'Content-Type: application/json' -H 'Accept: application/json' \
	--data '{"jsonrpc":"2.0","id":0,"method":"ping"}' "$ENDPOINT")
[ "$status" = "412" ] || fail "a user outside the enabled groups got $status, expected 412"
rpc 63 ping '{}' | jq -e '.result == {}' >/dev/null || fail "a user in the enabled group must still reach Chorus"
occ app:enable chorus >/dev/null || fail "occ app:enable chorus"
occ chorus:grant:fallback "$FALLBACK_WAS" >/dev/null
sleep 4
echo "ok   Nextcloud's app enablement decides who reaches Chorus: 412 outside the enabled groups"
# --- end of grants admin API ---------------------------------------------------------------

occ chorus:grant:set files delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set delete"
echo "ok   granted delete on files to $NC_USER"
# --- end of grants -------------------------------------------------------------------------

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

# Spec: files-provider "files_write", content of 1048577 characters is refused and nothing is written.
long_call=$(mktemp)
{ printf '%s' "{\"jsonrpc\":\"2.0\",\"id\":7,\"method\":\"tools/call\",\"params\":{\"name\":\"files_write\",\"arguments\":{\"path\":\"$FILE\",\"content\":\""
	head -c 1048577 /dev/zero | tr '\0' a
	printf '%s' '"}}}'; } >"$long_call"
long_out=$(curl -sS -u "$NC_USER:$NC_PASSWORD" -H 'Content-Type: application/json' \
	-H 'Accept: application/json, text/event-stream' -H 'MCP-Protocol-Version: 2025-11-25' \
	--data-binary "@$long_call" "$ENDPOINT") || { rm -f "$long_call"; fail "files_write with 1048577 characters: the request failed"; }
rm -f "$long_call"
printf '%s' "$long_out" | jq -e '.result.isError == true and .result.content[0].text == "content must be at most 1048576 characters long"' >/dev/null \
	|| fail "files_write with 1048577 characters must be refused: $long_out"
rpc 8 tools/call "{\"name\":\"files_read\",\"arguments\":{\"path\":\"$FILE\"}}" \
	| jq -e '.result.isError == true' >/dev/null || fail "files_write with too long content wrote the file"
echo "ok   files_write refuses content over 1048576 characters"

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

# --- Files: move and copy (spec: files-provider, "Move and copy") ---
MOVE_DIR="chorus-smoke-move-$$"
MOVE_DAV="$NC_URL/remote.php/dav/files/$NC_USER/$MOVE_DIR"
# relocate <rpc|as_smoke_user> <move|copy> <from> <to>: prints the tool call's result.
relocate() {
	"$1" 15 tools/call "{\"name\":\"files_$2\",\"arguments\":{\"from\":\"$3\",\"to\":\"$4\"}}" | jq -c '.result'
}
# relocate_refused <message> <relocate args...>: the call must give this tool error.
relocate_refused() {
	expected="$1"; shift
	out=$(relocate "$@")
	printf '%s' "$out" | jq -e --arg t "$expected" '.isError == true and .content[0].text == $t' >/dev/null \
		|| fail "files_$2 $3 to $4 must give '$expected', got $out"
}
for dir in "" /sub /view /plain /readonly; do
	curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X MKCOL "$MOVE_DAV$dir" || fail "could not create the folder $MOVE_DIR$dir"
done
# Not UTF-8, so files_read and files_write could not carry it.
move_pdf=$(mktemp)
{ printf '%%PDF-1.4\n\377\376\000'; head -c 5000 /dev/urandom; } >"$move_pdf"
MOVE_SUM=$(sha256sum <"$move_pdf")
for file in a.pdf view/secret.pdf plain/open.pdf; do
	curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -T "$move_pdf" "$MOVE_DAV/$file" || fail "could not upload $file"
done
rm -f "$move_pdf"
# move_sum <path>: the checksum of a file in $MOVE_DIR.
move_sum() { curl -sS -f -u "$NC_USER:$NC_PASSWORD" "$MOVE_DAV/$1" | sha256sum; }

relocate rpc move "$MOVE_DIR/a.pdf" "$MOVE_DIR/sub/b.pdf" \
	| jq -e --arg f "/$MOVE_DIR/a.pdf" --arg t "/$MOVE_DIR/sub/b.pdf" '.structuredContent == {"from": $f, "to": $t}' >/dev/null || fail "files_move"
[ "$(move_sum sub/b.pdf)" = "$MOVE_SUM" ] || fail "files_move changed the PDF"
relocate_refused "Not found: /$MOVE_DIR/a.pdf" rpc copy "$MOVE_DIR/a.pdf" "$MOVE_DIR/c.pdf"
relocate rpc copy "$MOVE_DIR/sub" "$MOVE_DIR/sub2" | jq -e '.isError != true' >/dev/null || fail "files_copy of a folder"
[ "$(move_sum sub2/b.pdf)" = "$MOVE_SUM" ] && [ "$(move_sum sub/b.pdf)" = "$MOVE_SUM" ] || fail "files_copy must copy the PDF and keep the original"
echo "ok   files_move and files_copy keep a PDF intact"

for action in move copy; do
	relocate_refused "Already exists: /$MOVE_DIR/plain/open.pdf" rpc $action "$MOVE_DIR/sub/b.pdf" "$MOVE_DIR/plain/open.pdf"
	relocate_refused "Refusing to $action the top folder" rpc $action / "$MOVE_DIR/top"
	relocate_refused "Cannot $action a folder into itself: /$MOVE_DIR/sub" rpc $action "$MOVE_DIR/sub" "$MOVE_DIR/sub/sub"
	relocate_refused "Parent folder not found: /$MOVE_DIR/none" rpc $action "$MOVE_DIR/sub/b.pdf" "$MOVE_DIR/none/b.pdf"
done
echo "ok   files_move and files_copy refuse an existing target, the top folder, a folder into itself and a missing parent"

# The second user gets two folders and a file with download disabled, and one folder with it enabled.
VIEW_WAS=$(occ config:app:get core shareapi_allow_view_without_download || true)
VIEW_WAS=${VIEW_WAS:-unset}
occ config:app:set core shareapi_allow_view_without_download --value no >/dev/null || fail "occ config:app:set shareapi_allow_view_without_download"
occ chorus:grant:set files delete --user="$SMOKE_USER" >/dev/null || fail "occ chorus:grant:set files for the second user"
NO_DOWNLOAD='[{"scope":"permissions","key":"download","value":false}]'
# move_share <path> <attributes> <permissions>: shares it with the second user.
move_share() {
	api_admin --data-urlencode "path=/$MOVE_DIR/$1" --data shareType=0 --data-urlencode "shareWith=$SMOKE_USER" --data "permissions=$3" \
		--data-urlencode "attributes=$2" "$NC_URL/ocs/v2.php/apps/files_sharing/api/v1/shares"
	[ "$api_status" = "200" ] || fail "could not share $1: $api_status $api_body"
}
move_share view "$NO_DOWNLOAD" 31
move_share sub "$NO_DOWNLOAD" 31
move_share sub2/b.pdf "$NO_DOWNLOAD" 19
move_share plain '[]' 31
move_share readonly '[]' 1
MOVE_AS="$NC_URL/remote.php/dav/files/$SMOKE_USER"
curl -sS -f -o /dev/null -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" -X MKCOL "$MOVE_AS/own" || fail "could not create the second user's folder"
curl -sS -f -o /dev/null -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" -X MOVE -H "Destination: $MOVE_AS/own/nested" "$MOVE_AS/sub" \
	|| fail "could not put a share in the second user's folder"
for action in move copy; do
	relocate_refused "Not permitted: /b.pdf" as_smoke_user $action b.pdf mine.pdf
	relocate_refused "Not permitted: /view/secret.pdf" as_smoke_user $action view/secret.pdf mine.pdf
	relocate_refused "Not permitted: /view" as_smoke_user $action view mine
	relocate_refused "Not permitted: /own/nested" as_smoke_user $action own mine
done
as_smoke_user 16 tools/call '{"name":"files_list","arguments":{"path":"/"}}' \
	| jq -e '[.result.structuredContent.items[].name] | (index("mine") // index("mine.pdf")) == null and index("own") != null and index("view") != null' >/dev/null \
	|| fail "a refused move or copy must change nothing"
relocate as_smoke_user copy plain/open.pdf mine.pdf | jq -e '.isError != true' >/dev/null || fail "files_copy from a share with download enabled"
echo "ok   files_move and files_copy refuse a view-only file, a view-only folder and a folder that holds one"
# Node::move() alone would write into a read-only share.
for action in move copy; do
	relocate_refused "Not permitted: /mine.pdf to /readonly/mine.pdf" as_smoke_user $action mine.pdf readonly/mine.pdf
done
rpc 16 tools/call "{\"name\":\"files_list\",\"arguments\":{\"path\":\"$MOVE_DIR/readonly\"}}" \
	| jq -e '.result.structuredContent.items == []' >/dev/null || fail "a read-only share must stay empty"
echo "ok   files_move and files_copy refuse a read-only target folder"
delete_as() { as_smoke_user 16 tools/call "{\"name\":\"files_delete\",\"arguments\":{\"path\":\"$1\"}}"; }
delete_as view/secret.pdf | jq -e '.result.isError == true and .result.content[0].text == "Not permitted: /view/secret.pdf"' >/dev/null \
	|| fail "files_delete must refuse a file in a share without download"
delete_as view | jq -e '.result.structuredContent == {"deleted": "/view"}' >/dev/null || fail "files_delete must leave a share without download"
rpc 16 tools/call "{\"name\":\"files_list\",\"arguments\":{\"path\":\"$MOVE_DIR/view\"}}" \
	| jq -e '[.result.structuredContent.items[].name] == ["secret.pdf"]' >/dev/null || fail "the owner must keep the files of a share the user left"
echo "ok   files_delete refuses a file in a share without download, and leaves the share itself"
occ chorus:grant:remove files --user="$SMOKE_USER" >/dev/null
# --- end of move and copy checks ---

# --- Files: Office documents as text (spec: files-provider, "files_read_document reads Office documents as text") ---
# The documents are ZIP files made for this check. BOMB is a DOCX whose main part unpacks to more
# than 100 MiB; the ZIP file itself is gzipped twice here, because it repeats so much.
DOC="chorus-smoke-$$.docx"
DOC_GOOD="UEsDBBQAAAAIAAAAIQD1gMzmiAAAAM8AAAATAAAAW0NvbnRlbnRfVHlwZXNdLnhtbH2PQQ4CIQxFr0LYGuECzGzUrbrwAg0UQwItAWYcby9EM0u3fe///JrHO2OdzRk9LLGJy9aQamCa5JaiFCemfmjDmiTkHIOF1rEeVM/mtmIpwaG4Q2lXSN3SLy5OO7ZL6kn1v2YlpzgjdctzSdDqkb0PFvf8aMuFLdYa6Jmi2kmCQIffDv394wNQSwMEFAAAAAgAAAAhABags8h4AAAArQAAAAsAAABfcmVscy8ucmVsc12OMQ7DIBAEv2LxAJ+VIkUErtKkjfIBBIdBMhw6zkrye1O4cFLOajW7+omrlUSlxVTbrM84PLxR2aaihte3olFRpN4AmouYbRupYvnkNRBnKx15AQohObyT2zIWgcs0XYHPC3+Nbra8oBj1Jvbgj3jsWgWzht93O1BLAwQUAAAACAAAACEAzJqpzZcAAAAeAQAAEQAAAHdvcmQvZG9jdW1lbnQueG1sdVBbDoMwDLsK4gAL28c+qo6f3WA3gNIBEm2qJKjs9mthaNIeP7aS2LIVHVWHZnbWS7G4ybOKl3IQCQqAzWBdwwcM1qfbHck1kkbqISJ1gdBY5tH3boJTVZ3BNaMvax1Vi90jc8hAGaS+DkgzFwZZWEPeZKQVV52000qb3nz6b6niDx/s2m/HMZX674AtCl7BsLeG90fqJ1BLAQIUABQAAAAIAAAAIQD1gMzmiAAAAM8AAAATAAAAAAAAAAAAAAAAAAAAAABbQ29udGVudF9UeXBlc10ueG1sUEsBAhQAFAAAAAgAAAAhABags8h4AAAArQAAAAsAAAAAAAAAAAAAAAAAuQAAAF9yZWxzLy5yZWxzUEsBAhQAFAAAAAgAAAAhAMyaqc2XAAAAHgEAABEAAAAAAAAAAAAAAAAAWgEAAHdvcmQvZG9jdW1lbnQueG1sUEsFBgAAAAADAAMAuQAAACACAAAAAA=="
DOC_XXE="UEsDBBQAAAAIAAAAIQD1gMzmiAAAAM8AAAATAAAAW0NvbnRlbnRfVHlwZXNdLnhtbH2PQQ4CIQxFr0LYGuECzGzUrbrwAg0UQwItAWYcby9EM0u3fe///JrHO2OdzRk9LLGJy9aQamCa5JaiFCemfmjDmiTkHIOF1rEeVM/mtmIpwaG4Q2lXSN3SLy5OO7ZL6kn1v2YlpzgjdctzSdDqkb0PFvf8aMuFLdYa6Jmi2kmCQIffDv394wNQSwMEFAAAAAgAAAAhABags8h4AAAArQAAAAsAAABfcmVscy8ucmVsc12OMQ7DIBAEv2LxAJ+VIkUErtKkjfIBBIdBMhw6zkrye1O4cFLOajW7+omrlUSlxVTbrM84PLxR2aaihte3olFRpN4AmouYbRupYvnkNRBnKx15AQohObyT2zIWgcs0XYHPC3+Nbra8oBj1Jvbgj3jsWgWzht93O1BLAwQUAAAACAAAACEAoWeAw6EAAADLAAAAEQAAAHdvcmQvZG9jdW1lbnQueG1sRc47D8IgEAfwr0IZHD3j4FCRRTs4+EjK0hgHBPpIyiOAoX57Sx1cfneX++dypDjdjqy5V0iiBymqKzuzBk2obmpWXRBuh1GVAKCiAMdDSBLTJyWplFa8tTIRTXo0oUwH3Mfo5mgQvdI8rK1TZt611mse59F3kKyXzluhQhhMp0fYbjY70HwwOJ98WfnJ1WV8JtLVtCeQm6xfdIu/MPwfoV9QSwECFAAUAAAACAAAACEA9YDM5ogAAADPAAAAEwAAAAAAAAAAAAAAAAAAAAAAW0NvbnRlbnRfVHlwZXNdLnhtbFBLAQIUABQAAAAIAAAAIQAWoLPIeAAAAK0AAAALAAAAAAAAAAAAAAAAALkAAABfcmVscy8ucmVsc1BLAQIUABQAAAAIAAAAIQChZ4DDoQAAAMsAAAARAAAAAAAAAAAAAAAAAFoBAAB3b3JkL2RvY3VtZW50LnhtbFBLBQYAAAAAAwADALkAAAAqAgAAAAA="
DOC_BOMB="H4sIAAAAAAACA5Pv5mAAASbmt3f/+4eWyhz/WLz/RMyLp0InQlY43p9jvCPjpt5die9NRo3X9CojVRZLx69bWfjeVe+Iq1KAU0njDamwHDWjjVud3HmuNBkmXc2dYB5bqKmkIamWbHxzwdTpd8/t/Nvyl3W5rXz5+83fz918Pmfz9fz06vnVZyK1SpcocKw+2iUs9totvb9zbvgajo2fLs3pK5q9+E7WSq2tOz8J3/k2aZbYZDfJ7WnPj1752Ltfy9173/tfb/if3jphkronKb8nePvjzjXeptuZ/21bz+u6fP/dCX8qvn+cuHEye1zebMurgjtf/pH+3XZbbmbnynyJ13UXHs19q33HpuRb0a1/4mW+cddVbdJfnJ51OkLmzu8X7b/atd1iJO+f3WsrIPZ1ef19D+c/N47dv//+h+bjjo2FXpv31DinxhU+DnxrK7f9RmmnqNa0rWfCHl1S9bj9Rzja9PDGqK8JD2Uf+rx2tr4qvm5+dlzACmnf20nz9s3aGbD3d9HLz+H8Of//vH8sv/3diz+XjD52hv/3qf/W/9y675deaUr6/N+uGdWvbau/uLfWn825vm/T00ato7WFnn/f++R0W9l8SvmXmJ+Ru3nx+v21fx8le1/WfffTdnVVn1+oVNi9hKQ8hZd5m50sNCScDx21nXpuU1Lsxs0rDukd035q9f/shVvKnU0fo/wma33frjj1pelkw43W/978+vSK15hZOO75JcXzn5YJ/+Y1NedZ2852/s6W52czjYOjdm3fc/t+yem3b/+fStSw/nuUfV+TeKzmcjGj8v33fmSdS3n1x3t7Xd2qqpvGNYaRigxI4OeK2FlmbNL+C8zvTGJGEn+StydOtOazvdkDb3NhdiSJTeECywK9NzOU1mVv6bRAkpiwty1lr9mPiQ2tUbtnoUqUel8+9kCnQf2CdJ4iP5JMSv6euKUT0hiTmPeVGBciSShUsyZKbTXhDni+3W12B7K7bmZ7XMtulueMWLF1dSeKRPR2k1yec0wVTHsfin1CknD4dux1KFemmAIpXjnnWTvfaXUY16/f7I+Cri3Jm3frqongQ+81fxR/lDOClHz4/7ze7F7128sHreear4+5UVV9Z87SADeuiY8aryYd5ewuXbz5+JFz2mFH6sWeL7WUfWrmvvNqUGhW8VP1HW9Vv89TWLX3+GOx3XobncJ19inBE2e1uNoztknvzLRbmpsMVWqOHrJ9pBy9dPOaiPA3Oqs2dE///33XaqclzVof1ef+PCv28uA7+aVLG74FT2BkAAB3R4OoHQQAAA=="

# doc_put: uploads stdin as $DOC.
doc_put() {
	curl -fsS -u "$NC_USER:$NC_PASSWORD" -T - "$NC_URL/remote.php/dav/files/$NC_USER/$DOC" >/dev/null || fail "uploading $DOC failed"
}
# doc_check <what> <jq filter>: reads $DOC and checks the result. $p is its path.
doc_check() {
	doc_out=$(rpc 15 tools/call "{\"name\":\"files_read_document\",\"arguments\":{\"path\":\"$DOC\"}}")
	printf '%s' "$doc_out" | jq -e --arg p "/$DOC" "$2" >/dev/null || {
		rpc 16 tools/call "{\"name\":\"files_delete\",\"arguments\":{\"path\":\"$DOC\"}}" >/dev/null || true
		fail "files_read_document, $1: $(printf '%s' "$doc_out" | head -c 500)"
	}
	echo "ok   files_read_document: $1"
}

printf '%s' "$DOC_GOOD" | base64 -d | doc_put
doc_check "reads a DOCX and marks it untrusted" \
	'.result.structuredContent == {path: $p, type: "docx", part: 1, parts: 1, text: "Chorus costs\nRent\t1200"} and (.result.content[1].text | startswith("Untrusted: the result"))'
printf '%s' "$DOC_GOOD" | base64 -d | head -c 700 | doc_put
doc_check "refuses a damaged document" '.result.isError == true and .result.content[0].text == "The document is damaged: " + $p'
printf '%s' "$DOC_XXE" | base64 -d | doc_put
doc_check "refuses an external entity" '.result.isError == true and .result.content[0].text == "The document has a DOCTYPE, which this tool refuses: " + $p'
printf '%s' "$DOC_BOMB" | base64 -d | gzip -d | gzip -d | doc_put
doc_check "refuses a ZIP bomb" '.result.isError == true and .result.content[0].text == "The document has more than 104857600 unpacked bytes, the most this tool reads: " + $p'
rpc 16 tools/call "{\"name\":\"files_delete\",\"arguments\":{\"path\":\"$DOC\"}}" | jq -e '.result.isError != true' >/dev/null || fail "deleting $DOC failed"
# --- end of Office document checks ---

# --- Files: view an image (spec: files-provider, "files_view_image") ---
IMAGE="chorus-smoke-$$.bmp"
image_file=$(mktemp)
# A black 2000 x 1000 BMP with one bit per pixel: its headers and palette, then zeros. Nextcloud
# has to scale it down, and to turn it into a type clients can show.
{ printf 'BM\236\330\003\000\000\000\000\000\076\000\000\000\050\000\000\000\320\007\000\000\350\003\000\000\001\000\001\000'
	head -c 24 /dev/zero
	printf '\000\000\000\000\377\377\377\000'
	head -c 252000 /dev/zero; } >"$image_file"
status=$(curl -sS -o /dev/null -w '%{http_code}' -u "$NC_USER:$NC_PASSWORD" -T "$image_file" "$NC_URL/remote.php/dav/files/$NC_USER/$IMAGE") || status=0
rm -f "$image_file"
[ "$status" = "201" ] || fail "uploading the test image gave $status, expected 201"
image_out=$(rpc 64 tools/call "{\"name\":\"files_view_image\",\"arguments\":{\"path\":\"$IMAGE\"}}")
rpc 65 tools/call "{\"name\":\"files_delete\",\"arguments\":{\"path\":\"$IMAGE\"}}" >/dev/null
printf '%s' "$image_out" | jq -e '.result.isError != true and (.result.content | map(.type)) == ["image", "text"]
		and .result.content[0].mimeType == "image/png" and (.result.content[1].text | startswith("Untrusted: "))' >/dev/null \
	|| fail "files_view_image must give a PNG image, then the untrusted notice: $(printf '%s' "$image_out" | head -c 500)"
# Bytes 17 to 24 of a PNG hold its width and height: 0 0 4 0 is 1024, 0 0 2 0 is 512.
image_size=$(printf '%s' "$image_out" | jq -r '.result.content[0].data' | base64 -d | od -An -tu1 -j16 -N8 | tr -d ' \n')
[ "$image_size" = "00400020" ] \
	|| fail "files_view_image must scale a 2000 x 1000 image down to 1024 x 512"
echo "ok   files_view_image returns a scaled PNG, marked as untrusted"
# --- end of image checks ---

# Argument validation (spec: provider-contract, "Required-argument check"): Chorus refuses the
# wrong type before the provider runs.
rpc 17 tools/call '{"name":"files_list","arguments":{"path":3}}' \
	| jq -e '.result.isError == true and .result.content[0].text == "path must be a string"' >/dev/null \
	|| fail "files_list with path 3 must give 'path must be a string'"
echo "ok   a wrong argument type is refused"

rpc 7 tools/call '{"name":"files_read","arguments":{"path":"../admin2/x"}}' \
	| jq -e '.result.isError == true' >/dev/null || fail "path with .. must be refused"
echo "ok   path with .. is refused"

# --- Calendar provider (spec: calendar-provider) ----------------------------------------------
occ chorus:grant:set calendar delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set calendar"
# tool <id> <name> <arguments-json>: prints the tool call's result.
tool() { rpc "$1" tools/call "{\"name\":\"$2\",\"arguments\":$3}" | jq -c '.result'; }

tool 30 calendar_list_calendars '{}' | jq -e '.structuredContent.items | map(.id) | index("personal") != null' >/dev/null \
	|| fail "calendar_list_calendars must list the calendar personal"
echo "ok   calendar_list_calendars"

EVENT=$(tool 31 calendar_create_event '{"calendar":"personal","summary":"Chorus smoke","start":"2030-01-07T14:00:00Z","location":"Main St"}')
EVENT_ID=$(printf '%s' "$EVENT" | jq -r '.structuredContent.id // empty')
[ -n "$EVENT_ID" ] || fail "calendar_create_event: $EVENT"
printf '%s' "$EVENT" | jq -e '.structuredContent.allDay == false and (.structuredContent.end | startswith("2030-01-07T"))' >/dev/null \
	|| fail "calendar_create_event must make a one-hour event: $EVENT"
echo "ok   calendar_create_event"

tool 32 calendar_list_events '{"from":"2030-01-07","to":"2030-01-08"}' \
	| jq -e --arg id "$EVENT_ID" '.structuredContent.items | map(.id) | index($id) != null' >/dev/null \
	|| fail "calendar_list_events must find the new event"
echo "ok   calendar_list_events finds it"

tool 33 calendar_update_event "{\"calendar\":\"personal\",\"id\":\"$EVENT_ID\",\"summary\":\"Chorus smoke (moved)\"}" \
	| jq -e '.structuredContent.summary == "Chorus smoke (moved)" and .structuredContent.location == "Main St"' >/dev/null \
	|| fail "calendar_update_event must change the summary and keep the location"
echo "ok   calendar_update_event changes only the given field"

tool 34 calendar_delete_event "{\"calendar\":\"personal\",\"id\":\"$EVENT_ID\"}" \
	| jq -e --arg id "$EVENT_ID" '.structuredContent.deleted == $id' >/dev/null || fail "calendar_delete_event"
tool 35 calendar_delete_event "{\"calendar\":\"personal\",\"id\":\"$EVENT_ID\"}" \
	| jq -e --arg t "Not found: event $EVENT_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "a deleted event must be gone"
echo "ok   calendar_delete_event, and the event is gone"

# A recurring event, written by a CalDAV client: each occurrence is listed with the series id.
WEEKLY="chorus-smoke-$$-weekly.ics"
curl -sS -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X PUT -H 'Content-Type: text/calendar' \
	--data-binary "$(printf 'BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//chorus smoke//EN\r\nBEGIN:VEVENT\r\nUID:chorus-smoke-%s-weekly\r\nDTSTAMP:20291201T000000Z\r\nDTSTART:20300107T140000Z\r\nDTEND:20300107T141500Z\r\nRRULE:FREQ=WEEKLY;COUNT=3\r\nSUMMARY:Chorus smoke weekly\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n' $$)" \
	"$NC_URL/remote.php/dav/calendars/$NC_USER/personal/$WEEKLY" || fail "could not write the recurring event over CalDAV"
tool 36 calendar_list_events '{"from":"2030-01-07","to":"2030-01-21","query":"Chorus smoke weekly"}' \
	| jq -e --arg id "$WEEKLY" '.structuredContent.items | map(select(.id == $id and .recurring)) | length == 2' >/dev/null \
	|| fail "calendar_list_events must give each occurrence of a recurring event"
tool 37 calendar_delete_event "{\"calendar\":\"personal\",\"id\":\"$WEEKLY\"}" >/dev/null
echo "ok   recurring events are listed per occurrence"

tool 38 calendar_list_events '{"from":"next week","to":"2030-01-08"}' \
	| jq -e '.isError == true and .content[0].text == "from must be an ISO 8601 date or date-time"' >/dev/null \
	|| fail "a bad from must give the ISO 8601 error"
echo "ok   a time that is not ISO 8601 is refused"

# Tasks need a calendar that takes VTODO; create one over CalDAV (removed by the cleanup trap).
curl -sS -o /dev/null -w '%{http_code}' -u "$NC_USER:$NC_PASSWORD" -X MKCALENDAR -H 'Content-Type: application/xml' \
	--data '<?xml version="1.0"?><c:mkcalendar xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:set><d:prop><d:displayname>Chorus smoke tasks</d:displayname><c:supported-calendar-component-set><c:comp name="VTODO"/></c:supported-calendar-component-set></d:prop></d:set></c:mkcalendar>' \
	"$TASKS_URL" | grep -q '^201$' || fail "could not create a task calendar over CalDAV"
TASKS="chorus-smoke-$$"

TASK=$(tool 39 calendar_create_task "{\"calendar\":\"$TASKS\",\"summary\":\"Buy milk\",\"due\":\"2030-01-08\",\"priority\":3}")
TASK_ID=$(printf '%s' "$TASK" | jq -r '.structuredContent.id // empty')
[ -n "$TASK_ID" ] || fail "calendar_create_task: $TASK"
tool 40 calendar_update_task "{\"calendar\":\"$TASKS\",\"id\":\"$TASK_ID\",\"completed\":true}" \
	| jq -e '.structuredContent.completed == true' >/dev/null || fail "calendar_update_task must complete the task"
tool 41 calendar_list_tasks "{\"calendar\":\"$TASKS\"}" | jq -e '.structuredContent.items == []' >/dev/null \
	|| fail "calendar_list_tasks must hide a completed task"
tool 42 calendar_list_tasks "{\"calendar\":\"$TASKS\",\"includeCompleted\":true}" \
	| jq -e --arg id "$TASK_ID" '.structuredContent.items | map(.id) == [$id]' >/dev/null \
	|| fail "calendar_list_tasks with includeCompleted must list it"
tool 43 calendar_delete_event "{\"calendar\":\"$TASKS\",\"id\":\"$TASK_ID\"}" \
	| jq -e --arg t "Not found: event $TASK_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "an event tool must not delete a task"
tool 44 calendar_delete_task "{\"calendar\":\"$TASKS\",\"id\":\"$TASK_ID\"}" \
	| jq -e --arg id "$TASK_ID" '.structuredContent.deleted == $id' >/dev/null || fail "calendar_delete_task"
echo "ok   tasks: create, complete, hidden when completed, delete"

# --- Contacts provider (spec: contacts-provider) ----------------------------------------------
occ chorus:grant:set contacts delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set contacts"

tool 50 contacts_list_address_books '{}' | jq -e '.structuredContent.items | map(.id) | index("contacts") != null' >/dev/null \
	|| fail "contacts_list_address_books must list the address book contacts"
echo "ok   contacts_list_address_books"

PERSON="Chorus Smoke $$"
CONTACT=$(tool 51 contacts_create_contact "{\"addressBook\":\"contacts\",\"name\":\"$PERSON\",\"emails\":[\"smoke-$$@example.com\"],\"organization\":\"Chorus\"}")
CONTACT_ID=$(printf '%s' "$CONTACT" | jq -r '.structuredContent.id // empty')
[ -n "$CONTACT_ID" ] || fail "contacts_create_contact: $CONTACT"
echo "ok   contacts_create_contact"

tool 52 contacts_search "{\"query\":\"smoke-$$@\"}" \
	| jq -e --arg id "$CONTACT_ID" '.structuredContent.items | map(.id) == [$id]' >/dev/null \
	|| fail "contacts_search must find the new contact by email"
echo "ok   contacts_search finds it by email"

tool 53 contacts_update_contact "{\"addressBook\":\"contacts\",\"id\":\"$CONTACT_ID\",\"phones\":[\"+1 555 0100\"]}" \
	| jq -e --arg e "smoke-$$@example.com" '.structuredContent.phones == ["+1 555 0100"] and .structuredContent.emails == [$e] and .structuredContent.organization == "Chorus"' >/dev/null \
	|| fail "contacts_update_contact must set the phones and keep the other fields"
echo "ok   contacts_update_contact changes only the given field"

tool 54 contacts_create_contact '{"addressBook":"contacts","name":"x","birthday":"next May"}' \
	| jq -e '.isError == true and .content[0].text == "birthday must be an ISO 8601 date"' >/dev/null \
	|| fail "a bad birthday must be refused"
echo "ok   a birthday that is not an ISO 8601 date is refused"

tool 55 contacts_delete_contact "{\"addressBook\":\"contacts\",\"id\":\"$CONTACT_ID\"}" \
	| jq -e --arg id "$CONTACT_ID" '.structuredContent.deleted == $id' >/dev/null || fail "contacts_delete_contact"
tool 56 contacts_delete_contact "{\"addressBook\":\"contacts\",\"id\":\"$CONTACT_ID\"}" \
	| jq -e --arg t "Not found: contact $CONTACT_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "a deleted contact must be gone"
echo "ok   contacts_delete_contact, and the contact is gone"

# --- Notes provider (spec: notes-provider) ----------------------------------------------------
occ chorus:grant:set notes delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set notes"

NOTE=$(tool 60 notes_create "{\"title\":\"Chorus smoke $$\",\"content\":\"milk-$$ and eggs\",\"category\":\"Chorus smoke\"}")
NOTE_ID=$(printf '%s' "$NOTE" | jq -r '.structuredContent.id // empty')
[ -n "$NOTE_ID" ] || fail "notes_create: $NOTE"
printf '%s' "$NOTE" | jq -e --arg t "Chorus smoke $$" '.structuredContent.title == $t and .structuredContent.category == "Chorus smoke"' >/dev/null \
	|| fail "notes_create must keep the title and category: $NOTE"
echo "ok   notes_create"

tool 61 notes_list "{\"query\":\"milk-$$\"}" \
	| jq -e --argjson id "$NOTE_ID" '.structuredContent.items | (map(.id) == [$id]) and (.[0] | has("content") | not)' >/dev/null \
	|| fail "notes_list must find the note by its content, without content"
echo "ok   notes_list finds it"

tool 62 notes_update "{\"id\":$NOTE_ID,\"content\":\"milk-$$, bread\"}" \
	| jq -e --arg t "Chorus smoke $$" --arg c "milk-$$, bread" '.structuredContent.content == $c and .structuredContent.title == $t and .structuredContent.category == "Chorus smoke"' >/dev/null \
	|| fail "notes_update must change the content and keep the title and category"
tool 63 notes_read "{\"id\":$NOTE_ID}" | jq -e --arg c "milk-$$, bread" '.structuredContent.content == $c' >/dev/null \
	|| fail "notes_read must return the new content"
echo "ok   notes_update changes only the content; notes_read sees it"

FROM=$(tool 64 notes_create "{\"content\":\"# Plan $$ for Monday\\nsecond line\"}")
FROM_ID=$(printf '%s' "$FROM" | jq -r '.structuredContent.id // empty')
printf '%s' "$FROM" | jq -e --arg t "Plan $$ for Monday" '.structuredContent.title == $t' >/dev/null \
	|| fail "notes_create without a title must take it from the content: $FROM"
echo "ok   notes_create takes the title from the content"

for id in "$NOTE_ID" "$FROM_ID"; do
	tool 65 notes_delete "{\"id\":$id}" | jq -e --argjson id "$id" '.structuredContent.deleted == $id' >/dev/null || fail "notes_delete $id"
	tool 66 notes_read "{\"id\":$id}" | jq -e --arg t "Not found: note $id" '.isError == true and .content[0].text == $t' >/dev/null \
		|| fail "a deleted note must be gone"
done
echo "ok   notes_delete, and the notes are gone"

# --- Deck provider (spec: deck-provider) ------------------------------------------------------
occ chorus:grant:set deck delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set deck"
# Due dates without an offset are read in the user's time zone (removed by the cleanup trap).
occ user:setting "$NC_USER" core timezone America/New_York >/dev/null || fail "occ user:setting timezone"
# deck_api <method> <path> [json]: Deck's REST API, to set up the board the tools do not create.
deck_api() {
	curl -sS -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Content-Type: application/json' \
		-X "$1" ${3:+--data "$3"} "$NC_URL/index.php/apps/deck/api/v1.0$2"
}
BOARD_ID=$(deck_api POST /boards "{\"title\":\"Chorus smoke $$\",\"color\":\"0082c9\"}" | jq -r '.id // empty')
[ -n "$BOARD_ID" ] || fail "could not create a Deck board over Deck's API"
TODO_ID=$(deck_api POST "/boards/$BOARD_ID/stacks" '{"title":"To do","order":0}' | jq -r '.id // empty')
DONE_ID=$(deck_api POST "/boards/$BOARD_ID/stacks" '{"title":"Done","order":1}' | jq -r '.id // empty')
[ -n "$TODO_ID" ] && [ -n "$DONE_ID" ] || fail "could not create Deck stacks over Deck's API"

tool 70 deck_list_boards '{}' | jq -e --argjson id "$BOARD_ID" '.structuredContent.items | map(.id) | index($id) != null' >/dev/null \
	|| fail "deck_list_boards must list the board"
echo "ok   deck_list_boards"

CARD=$(tool 71 deck_create_card "{\"stackId\":$TODO_ID,\"title\":\"Write spec\",\"description\":\"draft\",\"duedate\":\"2030-01-10\"}")
CARD_ID=$(printf '%s' "$CARD" | jq -r '.structuredContent.id // empty')
[ -n "$CARD_ID" ] || fail "deck_create_card: $CARD"
tool 72 deck_list_cards "{\"boardId\":$BOARD_ID}" \
	| jq -e --argjson c "$CARD_ID" '.structuredContent.items | (map(.title) == ["To do", "Done"]) and (.[0].cards | map(.id) == [$c])' >/dev/null \
	|| fail "deck_list_cards must list the card in To do"
echo "ok   deck_create_card, and deck_list_cards lists it"
printf '%s' "$CARD" | jq -e '.structuredContent.duedate == "2030-01-10T00:00:00-05:00"' >/dev/null \
	|| fail "a date-only duedate must be midnight in the user's time zone: $CARD"
echo "ok   a date-only duedate is midnight in the user's time zone"
printf '%s' "$CARD" | jq -e '.structuredContent | (.created | test("^[0-9]{4}-[0-9]{2}-[0-9]{2}T")) and (.lastModified | test("^[0-9]{4}-[0-9]{2}-[0-9]{2}T")) and .doneAt == null' >/dev/null \
	|| fail "deck_create_card must return created and lastModified as ISO 8601 and doneAt null: $CARD"
echo "ok   a new card has created and lastModified, and no doneAt"

tool 73 deck_update_card "{\"id\":$CARD_ID,\"title\":\"Write the spec\"}" \
	| jq -e '.structuredContent.title == "Write the spec" and .structuredContent.description == "draft" and (.structuredContent.duedate | startswith("2030-01-10"))' >/dev/null \
	|| fail "deck_update_card must change the title and keep the description and due date"
tool 74 deck_update_card "{\"id\":$CARD_ID,\"done\":true}" | jq -e '.structuredContent.done == true and .structuredContent.title == "Write the spec" and (.structuredContent.doneAt | test("^[0-9]{4}-[0-9]{2}-[0-9]{2}T"))' >/dev/null \
	|| fail "deck_update_card must mark the card done"
echo "ok   deck_update_card changes only the given fields"

tool 75 deck_move_card "{\"id\":$CARD_ID,\"stackId\":$DONE_ID}" | jq -e --argjson s "$DONE_ID" '.structuredContent.stackId == $s' >/dev/null \
	|| fail "deck_move_card must move the card"
tool 76 deck_list_cards "{\"boardId\":$BOARD_ID}" | jq -e --argjson c "$CARD_ID" '.structuredContent.items[1].cards | map(.id) == [$c]' >/dev/null \
	|| fail "the moved card must be listed under Done"
echo "ok   deck_move_card"

STACK=$(tool 780 deck_create_stack "{\"boardId\":$BOARD_ID,\"title\":\"Paused\"}")
STACK_ID=$(printf '%s' "$STACK" | jq -r '.structuredContent.id // empty')
[ -n "$STACK_ID" ] || fail "deck_create_stack: $STACK"
tool 781 deck_list_cards "{\"boardId\":$BOARD_ID}" | jq -e '.structuredContent.items | map(.title) == ["To do", "Done", "Paused"]' >/dev/null \
	|| fail "deck_create_stack must add the stack after the last one"
echo "ok   deck_create_stack"
tool 782 deck_update_stack "{\"id\":$STACK_ID,\"title\":\"On hold\"}" | jq -e '.structuredContent.title == "On hold"' >/dev/null \
	|| fail "deck_update_stack must rename the stack"
MOVED=$(tool 783 deck_move_stack "{\"id\":$STACK_ID,\"order\":0}")
printf '%s' "$MOVED" | jq -e '.structuredContent.order == 0' >/dev/null \
	|| fail "deck_move_stack must move the stack: $MOVED"
STACKS=$(tool 784 deck_list_cards "{\"boardId\":$BOARD_ID}" | jq -c '.structuredContent.items | map(.title)')
[ "$STACKS" = '["On hold","To do","Done"]' ] || fail "the renamed stack must be listed first: $STACKS (moved: $MOVED)"
echo "ok   deck_update_stack and deck_move_stack"
tool 785 deck_delete_stack "{\"id\":$STACK_ID}" | jq -e --argjson s "$STACK_ID" '.structuredContent.deleted == $s' >/dev/null \
	|| fail "deck_delete_stack must delete the stack"
tool 786 deck_list_cards "{\"boardId\":$BOARD_ID}" | jq -e '.structuredContent.items | map(.title) == ["To do", "Done"]' >/dev/null \
	|| fail "the deleted stack must not be listed"
echo "ok   deck_delete_stack"

tool 700 deck_list_cards "{\"boardId\":$BOARD_ID,\"stackId\":$DONE_ID}" \
	| jq -e --argjson c "$CARD_ID" '.structuredContent | (.items | map(.title) == ["Done"]) and (.items[0].cards | map(.id) == [$c]) and .truncated == false' >/dev/null \
	|| fail "deck_list_cards with stackId must list only that stack"
tool 701 deck_list_cards "{\"boardId\":$BOARD_ID,\"stackId\":999999}" | jq -e '.isError == true and .content[0].text == "Not found: stack 999999"' >/dev/null \
	|| fail "deck_list_cards must refuse a stack not on the board"
LONG_DESCRIPTION=$(printf 'x%.0s' $(seq 1 10050))
LONG_ID=$(tool 702 deck_create_card "{\"stackId\":$TODO_ID,\"title\":\"Long\",\"description\":\"$LONG_DESCRIPTION\"}" | jq -r '.structuredContent.id // empty')
[ -n "$LONG_ID" ] || fail "deck_create_card with a long description"
tool 703 deck_list_cards "{\"boardId\":$BOARD_ID,\"stackId\":$TODO_ID}" \
	| jq -e --argjson c "$LONG_ID" '.structuredContent | ([.items[0].cards[] | select(.id == $c)][0].description | length) == 10000 and .truncated == true' >/dev/null \
	|| fail "deck_list_cards must cut a description to 10,000 characters and say so"
tool 704 deck_delete_card "{\"id\":$LONG_ID}" | jq -e --argjson c "$LONG_ID" '.structuredContent.deleted == $c' >/dev/null || fail "deck_delete_card of the long card"
echo "ok   deck_list_cards with stackId; a stack not on the board is refused; a long description is cut"

COMMENT=$(tool 80 deck_add_comment "{\"cardId\":$CARD_ID,\"message\":\"Waiting on review\"}")
COMMENT_ID=$(printf '%s' "$COMMENT" | jq -r '.structuredContent.id // empty')
[ -n "$COMMENT_ID" ] || fail "deck_add_comment: $COMMENT"
printf '%s' "$COMMENT" | jq -e --arg u "$NC_USER" '.structuredContent.author == $u and .structuredContent.replyTo == null' >/dev/null \
	|| fail "deck_add_comment must return the comment by the user: $COMMENT"
REPLY_ID=$(tool 81 deck_add_comment "{\"cardId\":$CARD_ID,\"message\":\"Done\",\"replyTo\":$COMMENT_ID}" \
	| jq -r --argjson p "$COMMENT_ID" 'select(.structuredContent.replyTo == $p) | .structuredContent.id // empty')
[ -n "$REPLY_ID" ] || fail "deck_add_comment with replyTo must answer the first comment"
tool 82 deck_list_comments "{\"cardId\":$CARD_ID}" \
	| jq -e --argjson a "$COMMENT_ID" --argjson b "$REPLY_ID" '.structuredContent.items | map(.id) == [$b, $a]' >/dev/null \
	|| fail "deck_list_comments must list both comments, newest first"
tool 83 deck_update_comment "{\"cardId\":$CARD_ID,\"commentId\":$COMMENT_ID,\"message\":\"Reviewed\"}" \
	| jq -e '.structuredContent.message == "Reviewed"' >/dev/null || fail "deck_update_comment"
tool 84 deck_delete_comment "{\"cardId\":$CARD_ID,\"commentId\":$REPLY_ID}" \
	| jq -e --argjson c "$REPLY_ID" '.structuredContent.deleted == $c' >/dev/null || fail "deck_delete_comment"
tool 85 deck_list_comments "{\"cardId\":$CARD_ID}" | jq -e --argjson a "$COMMENT_ID" '.structuredContent.items | map(.id) == [$a]' >/dev/null \
	|| fail "a deleted comment must not be listed"
echo "ok   deck comments: add, reply, list, update, delete"
tool 86 deck_assign_user "{\"cardId\":$CARD_ID,\"userId\":\"$NC_USER\"}" | jq -e --arg u "$NC_USER" '.structuredContent.assignedUsers == [$u]' >/dev/null \
	|| fail "deck_assign_user must assign the user"
tool 87 deck_assign_user "{\"cardId\":$CARD_ID,\"userId\":\"$NC_USER\"}" | jq -e --arg u "$NC_USER" '(.isError | not) and .structuredContent.assignedUsers == [$u]' >/dev/null \
	|| fail "deck_assign_user again must return the card unchanged"
tool 88 deck_list_cards "{\"boardId\":$BOARD_ID}" | jq -e --argjson c "$CARD_ID" --arg u "$NC_USER" '[.structuredContent.items[].cards[] | select(.id == $c)][0].assignedUsers == [$u]' >/dev/null \
	|| fail "deck_list_cards must show the assigned user"
tool 89 deck_assign_user "{\"cardId\":$CARD_ID,\"userId\":\"$SMOKE_USER\"}" | jq -e '.isError == true and .content[0].text == "The user is not part of the board"' >/dev/null \
	|| fail "deck_assign_user must refuse a user who cannot reach the board"
tool 78 deck_unassign_user "{\"cardId\":$CARD_ID,\"userId\":\"$NC_USER\"}" | jq -e '.structuredContent.assignedUsers == []' >/dev/null \
	|| fail "deck_unassign_user must remove the user"
tool 79 deck_unassign_user "{\"cardId\":$CARD_ID,\"userId\":\"$NC_USER\"}" | jq -e '(.isError | not) and .structuredContent.assignedUsers == []' >/dev/null \
	|| fail "deck_unassign_user again must return the card unchanged"
echo "ok   deck_assign_user and deck_unassign_user, idempotent; a user off the board is refused"

tool 77 deck_delete_card "{\"id\":$CARD_ID}" | jq -e --argjson c "$CARD_ID" '.structuredContent.deleted == $c' >/dev/null || fail "deck_delete_card"
tool 78 deck_list_cards "{\"boardId\":$BOARD_ID}" | jq -e '[.structuredContent.items[].cards[]] == []' >/dev/null \
	|| fail "a deleted card must not be listed"
echo "ok   deck_delete_card, and the card is gone"

# --- Talk provider (spec: talk-provider) ------------------------------------------------------
occ chorus:grant:set spreed delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set spreed"
rpc 3 tools/list '{}' | jq -e '[.result.tools[] | select(.name == "spreed_send_message" or .name == "spreed_list_conversations") | {(.name): .annotations.openWorldHint}] | add
	| . == {"spreed_send_message": true, "spreed_list_conversations": false}' >/dev/null \
	|| fail "spreed_send_message must be open-world, spreed_list_conversations not"
echo "ok   spreed_send_message is open-world"
# talk_api <method> <path> [curl args...]: Talk's OCS API, to set up what the tools do not do.
talk_api() {
	m=$1 p=$2
	shift 2
	curl -sS -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
		-X "$m" "$@" "$NC_URL/ocs/v2.php/apps/spreed/api$p"
}
TALK_TOKEN=$(talk_api POST /v4/room --data roomType=2 --data-urlencode "roomName=Chorus smoke $$" | jq -r '.ocs.data.token // empty')
[ -n "$TALK_TOKEN" ] || fail "could not create a Talk conversation over Talk's API"

tool 90 spreed_list_conversations '{}' \
	| jq -e --arg t "$TALK_TOKEN" --arg n "Chorus smoke $$" '.structuredContent.items | map(select(.token == $t and .name == $n and .type == "group" and .readOnly == false)) | length == 1' >/dev/null \
	|| fail "spreed_list_conversations must list the conversation"
echo "ok   spreed_list_conversations"

MSG=$(tool 91 spreed_send_message "{\"token\":\"$TALK_TOKEN\",\"message\":\"Hello @$NC_USER from Chorus $$\"}")
MSG_ID=$(printf '%s' "$MSG" | jq -r --arg u "$NC_USER" 'select(.structuredContent.author == $u and .structuredContent.replyTo == null) | .structuredContent.id // empty')
[ -n "$MSG_ID" ] || fail "spreed_send_message: $MSG"
# Talk stores the mention as a placeholder; the tool writes it back as @ and the display name.
NAME=$(occ user:info "$NC_USER" --output=json | jq -r '.display_name')
printf '%s' "$MSG" | jq -e --arg m "Hello @$NAME from Chorus $$" '.structuredContent.message == $m' >/dev/null \
	|| fail "spreed_send_message must write the mention as @ and the display name: $MSG"
REPLY_ID=$(tool 92 spreed_send_message "{\"token\":\"$TALK_TOKEN\",\"message\":\"Done\",\"replyTo\":$MSG_ID}" \
	| jq -r --argjson p "$MSG_ID" 'select(.structuredContent.replyTo == $p) | .structuredContent.id // empty')
[ -n "$REPLY_ID" ] || fail "spreed_send_message with replyTo must answer the first message"
echo "ok   spreed_send_message, and a reply"

# The conversation also holds Talk's system messages ("You created the conversation"), which the
# tool leaves out.
tool 93 spreed_list_messages "{\"token\":\"$TALK_TOKEN\"}" \
	| jq -e --argjson a "$MSG_ID" --argjson b "$REPLY_ID" '.structuredContent.items | map(.id) == [$a, $b]' >/dev/null \
	|| fail "spreed_list_messages must list the two chat messages, oldest first, without system messages"
tool 94 spreed_list_messages "{\"token\":\"$TALK_TOKEN\",\"before\":$REPLY_ID}" \
	| jq -e --argjson a "$MSG_ID" '.structuredContent.items | map(.id) == [$a]' >/dev/null \
	|| fail "spreed_list_messages with before must page back"
echo "ok   spreed_list_messages: chat messages only, oldest first, pages back"

tool 95 spreed_edit_message "{\"token\":\"$TALK_TOKEN\",\"messageId\":$MSG_ID,\"message\":\"Hello again $$\"}" \
	| jq -e --arg m "Hello again $$" '.structuredContent.message == $m' >/dev/null || fail "spreed_edit_message"
SYSTEM_ID=$(talk_api GET "/v1/chat/$TALK_TOKEN?lookIntoFuture=0&limit=200" \
	| jq -r '[.ocs.data[] | select(.systemMessage == "conversation_created")][0].id // empty')
[ -n "$SYSTEM_ID" ] || fail "could not find the conversation_created system message over Talk's API"
tool 96 spreed_edit_message "{\"token\":\"$TALK_TOKEN\",\"messageId\":$SYSTEM_ID,\"message\":\"x\"}" \
	| jq -e --arg t "Not a chat message: $SYSTEM_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "spreed_edit_message must refuse a system message"
echo "ok   spreed_edit_message, and not on a system message"

tool 97 spreed_mark_as_read "{\"token\":\"$TALK_TOKEN\"}" | jq -e '.structuredContent.unread == 0' >/dev/null \
	|| fail "spreed_mark_as_read must leave no unread message"
echo "ok   spreed_mark_as_read"

# Reactions (spec: talk-provider, "Add a reaction", "Remove a reaction" and "Reactions follow Talk's rules").
REACT="{\"token\":\"$TALK_TOKEN\",\"messageId\":$MSG_ID,\"reaction\":\"👍\"}"
tool 710 spreed_add_reaction "$REACT" \
	| jq -e --argjson m "$MSG_ID" '.structuredContent.id == $m and .structuredContent.reactions == {"👍": 1} and .structuredContent.myReactions == ["👍"]' >/dev/null \
	|| fail "spreed_add_reaction must return the message with the reaction"
tool 711 spreed_add_reaction "$REACT" | jq -e '.structuredContent.reactions == {"👍": 1}' >/dev/null \
	|| fail "reacting twice with the same emoji must change nothing"
tool 712 spreed_list_messages "{\"token\":\"$TALK_TOKEN\"}" \
	| jq -e --argjson a "$MSG_ID" --argjson b "$REPLY_ID" '.structuredContent.items
		| (map(select(.id == $a))[0] | .reactions == {"👍": 1} and .myReactions == ["👍"])
		and (map(select(.id == $b))[0] | .reactions == {} and .myReactions == [])' >/dev/null \
	|| fail "spreed_list_messages must show reactions, and {} and [] without any"
tool 713 spreed_remove_reaction "$REACT" | jq -e '.structuredContent.reactions == {} and .structuredContent.myReactions == []' >/dev/null \
	|| fail "spreed_remove_reaction must take the reaction back"
tool 714 spreed_remove_reaction "$REACT" \
	| jq -e --arg t "Not found: reaction 👍 on message $MSG_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "removing a reaction not given must give Not found"
tool 715 spreed_add_reaction "{\"token\":\"$TALK_TOKEN\",\"messageId\":$MSG_ID,\"reaction\":\"ok\"}" \
	| jq -e '.isError == true and .content[0].text == "Not a single emoji: ok"' >/dev/null \
	|| fail "spreed_add_reaction must refuse a reaction that is not one emoji"
tool 716 spreed_add_reaction "{\"token\":\"$TALK_TOKEN\",\"messageId\":$SYSTEM_ID,\"reaction\":\"👍\"}" \
	| jq -e --arg t "Not a chat message: $SYSTEM_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "spreed_add_reaction must refuse a system message"
echo "ok   spreed_add_reaction and spreed_remove_reaction, as Talk"

tool 98 spreed_delete_message "{\"token\":\"$TALK_TOKEN\",\"messageId\":$REPLY_ID}" \
	| jq -e --argjson m "$REPLY_ID" '.structuredContent.deleted == $m' >/dev/null || fail "spreed_delete_message"
tool 99 spreed_list_messages "{\"token\":\"$TALK_TOKEN\"}" | jq -e --argjson a "$MSG_ID" '.structuredContent.items | map(.id) == [$a]' >/dev/null \
	|| fail "a deleted message must not be listed"
echo "ok   spreed_delete_message, and the message is gone"

tool 100 spreed_list_messages "{\"token\":\"nosuchroom$$\"}" \
	| jq -e --arg t "Not found: conversation nosuchroom$$" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "an unknown token must give Not found"
talk_api PUT "/v4/room/$TALK_TOKEN/read-only" --data state=1 | jq -e '.ocs.meta.statuscode == 200' >/dev/null \
	|| fail "could not make the conversation read-only over Talk's API"
tool 101 spreed_send_message "{\"token\":\"$TALK_TOKEN\",\"message\":\"Hi\"}" \
	| jq -e --arg t "Read-only: conversation $TALK_TOKEN" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "a read-only conversation must refuse spreed_send_message"
echo "ok   spreed tools refuse an unknown token and a read-only conversation"

# Spec: talk-provider, "Create a group conversation", "Open a one-to-one conversation" and
# "Conversation creation follows Talk's rules".
CREATED=$(tool 717 spreed_create_conversation "{\"name\":\"Chorus created $$\",\"participants\":[\"$SMOKE_USER\"]}")
TALK_CREATED=$(printf '%s' "$CREATED" | jq -r --arg n "Chorus created $$" 'select(.structuredContent.name == $n and .structuredContent.type == "group") | .structuredContent.token // empty')
[ -n "$TALK_CREATED" ] || fail "spreed_create_conversation: $CREATED"
curl -sS -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$NC_URL/ocs/v2.php/apps/spreed/api/v4/room" \
	| jq -e --arg t "$TALK_CREATED" '[.ocs.data[] | select(.token == $t)] | length == 1' >/dev/null \
	|| fail "the participant does not see the created conversation"
tool 718 spreed_create_conversation "{\"name\":\"Chorus refused $$\",\"participants\":[\"$SMOKE_USER\",\"nosuchuser$$\"]}" \
	| jq -e --arg t "Not found: user nosuchuser$$" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "spreed_create_conversation must refuse an unknown participant"
talk_api GET /v4/room | jq -e --arg n "Chorus refused $$" '[.ocs.data[] | select(.displayName == $n)] == []' >/dev/null \
	|| fail "a refused spreed_create_conversation created a conversation"
echo "ok   spreed_create_conversation creates a group conversation the participant sees; an unknown participant creates nothing"

TALK_DM=$(tool 719 spreed_create_conversation "{\"type\":\"one-to-one\",\"participants\":[\"$SMOKE_USER\"]}" | jq -r 'select(.structuredContent.type == "one-to-one") | .structuredContent.token // empty')
[ -n "$TALK_DM" ] || fail "spreed_create_conversation must open a one-to-one conversation"
tool 720 spreed_create_conversation "{\"type\":\"one-to-one\",\"participants\":[\"$SMOKE_USER\"]}" | jq -e --arg t "$TALK_DM" '.structuredContent.token == $t' >/dev/null \
	|| fail "a second one-to-one with the same user must be the same conversation"
echo "ok   spreed_create_conversation opens one one-to-one conversation per pair of users"

occ config:app:set spreed start_conversations --value "[\"chorus-nosuchgroup-$$\"]" >/dev/null || fail "occ config:app:set spreed start_conversations"
sleep 4 # past the web server's 3 s app config cache
tool 721 spreed_create_conversation '{"name":"Chorus restricted"}' \
	| jq -e '.isError == true and .content[0].text == "Not permitted: creating conversations"' >/dev/null \
	|| fail "spreed_create_conversation must follow Talk's start_conversations setting"
occ config:app:delete spreed start_conversations >/dev/null
echo "ok   spreed_create_conversation follows who may start conversations"

# --- News provider (spec: news-provider) ------------------------------------------------------
# delete, for news_delete_feed and news_delete_folder.
occ chorus:grant:set news delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set news"
rpc 3 tools/list '{}' | jq -e '[.result.tools[] | select(.name == "news_mark_read" or .name == "news_mark_all_read" or .name == "news_get_feed_filter" or .name == "news_set_feed_filter") | {(.name): [.annotations.readOnlyHint, .annotations.destructiveHint]}] | add
	| . == {"news_mark_read": [false, false], "news_mark_all_read": [false, true], "news_get_feed_filter": [true, false], "news_set_feed_filter": [false, true]}' >/dev/null \
	|| fail "news_mark_all_read and news_set_feed_filter must be destructive, news_mark_read not, news_get_feed_filter read-only"
echo "ok   news_mark_all_read and news_set_feed_filter are destructive, news_mark_read is not"
rpc 3 tools/list '{}' | jq -e '[.result.tools[] | select(.name == "news_add_feed" or .name == "news_read_item")] | map({(.name): {open: .annotations.openWorldHint, untrusted: ._meta["chorus/untrusted"]}}) | add
	| . == {"news_add_feed": {"open": true, "untrusted": ["title", "link", "lastUpdateError"]}, "news_read_item": {"open": false, "untrusted": ["title", "url", "author", "excerpt", "body"]}}' >/dev/null \
	|| fail "news_add_feed must be open-world, and news_read_item must name its untrusted fields"
echo "ok   news_add_feed is open-world; news_read_item names its untrusted fields"
# news_add_feed subscribes to a two-item feed that this Nextcloud serves itself, from a public
# share link. Nextcloud refuses to fetch local addresses
# unless allow_local_remote_servers is set; the cleanup trap puts it back.
NEWS_LOCAL=$(occ config:system:get allow_local_remote_servers 2>/dev/null) || NEWS_LOCAL=unset
occ config:system:set allow_local_remote_servers --value true --type boolean >/dev/null \
	|| fail "occ config:system:set allow_local_remote_servers"
NEWS_FILE="chorus-smoke-$$.xml"
printf '%s\n' '<?xml version="1.0" encoding="UTF-8"?>' \
	'<rss version="2.0"><channel><title>Chorus smoke feed</title><link>http://localhost/</link><description>smoke</description>' \
	"<item><title>First item</title><link>http://localhost/1</link><guid>chorus-smoke-$$-1</guid><pubDate>Tue, 01 Dec 2026 10:00:00 +0000</pubDate><description>&lt;p&gt;Hello &lt;b&gt;world&lt;/b&gt;&lt;/p&gt;</description></item>" \
	"<item><title>Second item</title><link>http://localhost/2</link><guid>chorus-smoke-$$-2</guid><pubDate>Tue, 01 Dec 2026 11:00:00 +0000</pubDate><description>Second body</description></item>" \
	'</channel></rss>' \
	| curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -T - "$NC_URL/remote.php/dav/files/$NC_USER/$NEWS_FILE" \
	|| fail "could not upload the smoke feed"
NEWS_SHARE=$(curl -sS -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
	--data "path=/$NEWS_FILE" --data shareType=3 "$NC_URL/ocs/v2.php/apps/files_sharing/api/v1/shares" | jq -r '.ocs.data.token // empty')
[ -n "$NEWS_SHARE" ] || fail "could not share the smoke feed by link"
NEWS_URL="http://localhost/s/$NEWS_SHARE/download"
ADDED=$(tool 109 news_add_feed "{\"url\":\"$NEWS_URL\"}")
NEWS_FEED_ID=$(printf '%s' "$ADDED" | jq -r '.structuredContent.id // empty')
[ -n "$NEWS_FEED_ID" ] || fail "news_add_feed: $ADDED"
printf '%s' "$ADDED" | jq -e '.structuredContent | .title == "Chorus smoke feed" and .folderId == null and .unread == 2' >/dev/null \
	|| fail "news_add_feed must return the feed with its two unread items: $ADDED"
echo "ok   news_add_feed"

tool 110 news_list_feeds '{}' \
	| jq -e --argjson f "$NEWS_FEED_ID" '.structuredContent | (.feeds | map(select(.id == $f and .title == "Chorus smoke feed" and .unread == 2)) | length == 1) and (.newestItemId | type == "number")' >/dev/null \
	|| fail "news_list_feeds must list the feed with two unread items"
echo "ok   news_list_feeds"

ITEMS=$(tool 111 news_list_items "{\"feedId\":$NEWS_FEED_ID}")
NEWER=$(printf '%s' "$ITEMS" | jq -r '.structuredContent.items[0].id // empty')
OLDER=$(printf '%s' "$ITEMS" | jq -r '.structuredContent.items[1].id // empty')
[ -n "$NEWER" ] && [ -n "$OLDER" ] && [ "$NEWER" -gt "$OLDER" ] \
	|| fail "news_list_items must list the two unread items, newest first: $ITEMS"
FIRST=$(printf '%s' "$ITEMS" | jq -r '.structuredContent.items[] | select(.title == "First item") | .id')
tool 112 news_read_item "{\"id\":$FIRST}" | jq -e '.structuredContent.body == "Hello world" and .structuredContent.truncated == false and (.content | length) == 2 and (.content[1].text | startswith("Untrusted: title, url, author, excerpt, body may hold text written by other people."))' >/dev/null \
	|| fail "news_read_item must return the body as plain text, with the untrusted notice after it"
echo "ok   news_list_items, newest first; news_read_item as plain text"

tool 113 news_mark_read "{\"itemIds\":[$OLDER]}" | jq -e '.structuredContent.marked == 1' >/dev/null || fail "news_mark_read itemIds"
tool 114 news_list_items "{\"feedId\":$NEWS_FEED_ID}" | jq -e --argjson n "$NEWER" '.structuredContent.items | map(.id) == [$n]' >/dev/null \
	|| fail "a read item must leave the unread list"
tool 115 news_list_items "{\"feedId\":$NEWS_FEED_ID,\"unreadOnly\":false,\"before\":$NEWER}" \
	| jq -e --argjson o "$OLDER" '.structuredContent.items | map(.id) == [$o]' >/dev/null \
	|| fail "news_list_items with before must page back"
echo "ok   news_mark_read by item; news_list_items pages back"

tool 116 news_set_starred "{\"itemIds\":[$NEWER],\"starred\":true}" | jq -e '.structuredContent.marked == 1' >/dev/null || fail "news_set_starred"
tool 117 news_list_items '{"starred":true}' | jq -e --argjson n "$NEWER" '.structuredContent.items | map(.id) | index($n) != null' >/dev/null \
	|| fail "news_list_items with starred must list the starred item"
tool 118 news_set_starred "{\"itemIds\":[$NEWER],\"starred\":false}" >/dev/null
tool 119 news_mark_unread "{\"itemIds\":[$OLDER]}" | jq -e '.structuredContent.marked == 1' >/dev/null || fail "news_mark_unread"
echo "ok   news_set_starred, news_mark_unread"

# Both items are unread here. A filter on "First" marks First item read and leaves Second item.
tool 130 news_set_feed_filter "{\"feedId\":$NEWS_FEED_ID,\"titleKeywords\":[\"First\"]}" \
	| jq -e '.structuredContent | .titleKeywords == ["First"] and .bodyKeywords == [] and .urlKeywords == [] and .marked == 1' >/dev/null \
	|| fail "news_set_feed_filter must save the filter and mark the matching unread item read"
tool 131 news_list_items "{\"feedId\":$NEWS_FEED_ID}" | jq -e '.structuredContent.items | map(.title) == ["Second item"]' >/dev/null \
	|| fail "a filtered item must leave the unread list"
tool 132 news_get_feed_filter "{\"feedId\":$NEWS_FEED_ID}" \
	| jq -e --argjson f "$NEWS_FEED_ID" '.structuredContent == {"feedId": $f, "titleKeywords": ["First"], "bodyKeywords": [], "urlKeywords": []}' >/dev/null \
	|| fail "news_get_feed_filter must return the filter"
tool 133 news_set_feed_filter "{\"feedId\":$NEWS_FEED_ID,\"bodyKeywords\":[\"a, b\"]}" \
	| jq -e '.isError == true and .content[0].text == "bodyKeywords must be a list of keywords without commas"' >/dev/null \
	|| fail "news_set_feed_filter must refuse a keyword with a comma"
tool 134 news_set_feed_filter "{\"feedId\":$NEWS_FEED_ID}" | jq -e '.structuredContent.marked == 0' >/dev/null \
	|| fail "news_set_feed_filter with no keywords must remove the filter"
tool 134 news_get_feed_filter "{\"feedId\":$NEWS_FEED_ID}" \
	| jq -e '.structuredContent | .titleKeywords == [] and .bodyKeywords == [] and .urlKeywords == []' >/dev/null \
	|| fail "a removed filter must have no keywords"
# Removing the filter marks nothing unread: put First item back for the checks below.
tool 135 news_list_items "{\"feedId\":$NEWS_FEED_ID}" | jq -e '.structuredContent.items | map(.title) == ["Second item"]' >/dev/null \
	|| fail "removing a filter must not mark its items unread"
tool 135 news_mark_unread "{\"itemIds\":[$FIRST]}" >/dev/null || fail "news_mark_unread after the filter"
echo "ok   news_set_feed_filter marks matching items read, refuses commas and clears; news_get_feed_filter"

tool 120 news_mark_all_read "{\"feedId\":$NEWS_FEED_ID,\"newestItemId\":$OLDER}" >/dev/null || fail "news_mark_all_read feedId"
tool 121 news_list_items "{\"feedId\":$NEWS_FEED_ID}" | jq -e --argjson n "$NEWER" '.structuredContent.items | map(.id) == [$n]' >/dev/null \
	|| fail "news_mark_all_read with newestItemId must leave newer items unread"
tool 125 news_mark_read '{"all":true}' | jq -e '.isError == true and (.content[0].text | contains("Use news_mark_all_read"))' >/dev/null \
	|| fail "news_mark_read with all must point to news_mark_all_read"
tool 126 news_list_items "{\"feedId\":$NEWS_FEED_ID}" | jq -e --argjson n "$NEWER" '.structuredContent.items | map(.id) == [$n]' >/dev/null \
	|| fail "news_mark_read with all must change nothing"
tool 122 news_mark_all_read '{"all":true}' >/dev/null || fail "news_mark_all_read all"
tool 123 news_list_items '{}' | jq -e '.structuredContent.items == []' >/dev/null || fail "news_mark_all_read all must leave no unread item"
echo "ok   news_mark_all_read by feed with a ceiling, and all; news_mark_read refuses all"

tool 124 news_mark_read "{\"itemIds\":[$NEWER,999999]}" \
	| jq -e '.isError == true and .content[0].text == "Not found: item 999999"' >/dev/null \
	|| fail "an unknown item must give Not found"
echo "ok   news tools refuse an unknown item"

tool 125 news_add_feed "{\"url\":\"$NEWS_URL\"}" \
	| jq -e --arg u "$NEWS_URL" '.isError == true and .content[0].text == "Feed already exists: \($u)"' >/dev/null \
	|| fail "news_add_feed must refuse a feed the user has"
tool 125 news_add_feed '{"url":"http://localhost/status.php"}' \
	| jq -e '.isError == true and .content[0].text == "No feed found at http://localhost/status.php"' >/dev/null \
	|| fail "news_add_feed must refuse an address without a feed"
echo "ok   news_add_feed refuses a feed the user has and an address without a feed"

NEWS_FOLDER=$(tool 126 news_create_folder '{"name":"Chorus smoke"}' | jq -r '.structuredContent.id // empty')
[ -n "$NEWS_FOLDER" ] || fail "news_create_folder"
tool 126 news_rename_folder "{\"folderId\":$NEWS_FOLDER,\"name\":\"Chorus smoke folder\"}" \
	| jq -e '.structuredContent.name == "Chorus smoke folder"' >/dev/null || fail "news_rename_folder"
tool 127 news_move_feed "{\"feedId\":$NEWS_FEED_ID,\"folderId\":$NEWS_FOLDER}" \
	| jq -e --argjson f "$NEWS_FOLDER" '.structuredContent.folderId == $f' >/dev/null || fail "news_move_feed into the folder"
tool 127 news_list_feeds '{}' \
	| jq -e --argjson f "$NEWS_FOLDER" --argjson d "$NEWS_FEED_ID" '.structuredContent | (.folders | map(select(.id == $f and .name == "Chorus smoke folder")) | length == 1) and (.feeds | map(select(.id == $d)) | .[0].folderId == $f)' >/dev/null \
	|| fail "news_list_feeds must list the renamed folder and the moved feed"
tool 127 news_move_feed "{\"feedId\":$NEWS_FEED_ID,\"folderId\":null}" \
	| jq -e '.structuredContent.folderId == null' >/dev/null || fail "news_move_feed out of the folder"
tool 128 news_rename_feed "{\"feedId\":$NEWS_FEED_ID,\"title\":\"Chorus smoke renamed\"}" \
	| jq -e '.structuredContent.title == "Chorus smoke renamed"' >/dev/null || fail "news_rename_feed"
tool 128 news_move_feed "{\"feedId\":$NEWS_FEED_ID,\"folderId\":999999}" \
	| jq -e '.isError == true and .content[0].text == "Not found: folder 999999"' >/dev/null \
	|| fail "news_move_feed must refuse an unknown folder"
echo "ok   news_create_folder, news_rename_folder, news_move_feed, news_rename_feed"

# A second subscription to the same file, in the folder: deleting the folder takes the feed along.
NEWS_SECOND=$(tool 129 news_add_feed "{\"url\":\"$NEWS_URL?second\",\"folderId\":$NEWS_FOLDER}" | jq -r '.structuredContent.id // empty')
[ -n "$NEWS_SECOND" ] || fail "news_add_feed into a folder"
tool 129 news_delete_folder "{\"folderId\":$NEWS_FOLDER}" | jq -e --argjson f "$NEWS_FOLDER" '.structuredContent.deleted == $f' >/dev/null \
	|| fail "news_delete_folder"
tool 129 news_list_feeds '{}' \
	| jq -e --argjson f "$NEWS_FOLDER" --argjson s "$NEWS_SECOND" '.structuredContent | (.folders | map(.id) | index($f) == null) and (.feeds | map(.id) | index($s) == null)' >/dev/null \
	|| fail "news_delete_folder must delete the folder and its feed"
NEWS_FOLDER=
tool 129 news_delete_feed "{\"feedId\":$NEWS_FEED_ID}" | jq -e --argjson d "$NEWS_FEED_ID" '.structuredContent.deleted == $d' >/dev/null \
	|| fail "news_delete_feed"
tool 129 news_list_items '{"unreadOnly":false}' | jq -e --argjson d "$NEWS_FEED_ID" '.structuredContent.items | map(select(.feedId == $d)) == []' >/dev/null \
	|| fail "news_delete_feed must delete the feed's items"
NEWS_FEED_ID=
echo "ok   news_delete_folder takes its feeds along; news_delete_feed its items"

# --- Whiteboard provider (spec: whiteboard-provider) ------------------------------------------
occ chorus:grant:set whiteboard write --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set whiteboard"
BOARD="chorus-smoke-$$.whiteboard"

CREATED=$(tool 130 whiteboard_create "{\"path\":\"$BOARD\",\"elements\":[{\"type\":\"rectangle\",\"id\":\"idea\",\"x\":0,\"y\":0,\"text\":\"Idea\"},{\"type\":\"ellipse\",\"id\":\"goal\",\"x\":400,\"y\":0,\"width\":100,\"height\":100},{\"type\":\"arrow\",\"from\":\"idea\",\"to\":\"goal\"}]}")
printf '%s' "$CREATED" | jq -e --arg p "$BOARD" '.structuredContent.path == $p and (.structuredContent.added | length == 3)' >/dev/null \
	|| fail "whiteboard_create: $CREATED"
tool 131 whiteboard_create "{\"path\":\"$BOARD\"}" | jq -e --arg t "Already exists: /$BOARD" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "whiteboard_create must refuse an existing board"
echo "ok   whiteboard_create, and not over an existing board"

tool 132 whiteboard_list '{}' | jq -e --arg p "$BOARD" '.structuredContent.items | map(.path) | index($p) != null' >/dev/null \
	|| fail "whiteboard_list must list the board (found by the Whiteboard MIME type)"
READ=$(tool 133 whiteboard_read "{\"path\":\"$BOARD\"}")
printf '%s' "$READ" | jq -e '.structuredContent.elements as $e
	| ($e | length == 3)
	and ($e | map(select(.id == "idea" and .type == "rectangle" and .label == "Idea")) | length == 1)
	and ($e | map(select(.type == "arrow" and .from == "idea" and .to == "goal")) | length == 1)
	and ($e | map(select(.type == "text")) | length == 0)' >/dev/null \
	|| fail "whiteboard_read must fold the label and name the arrow ends: $READ"
ETAG=$(printf '%s' "$READ" | jq -r '.structuredContent.etag')
echo "ok   whiteboard_list, whiteboard_read folds labels and names arrow ends"

ADD="{\"path\":\"$BOARD\",\"etag\":\"$ETAG\",\"elements\":[{\"type\":\"text\",\"x\":0,\"y\":200,\"text\":\"Next step\"},{\"type\":\"arrow\",\"from\":\"goal\",\"to\":\"idea\"}]}"
tool 134 whiteboard_add_elements "$ADD" | jq -e '.isError == true and (.content[0].text | startswith("Board was saved recently"))' >/dev/null \
	|| fail "whiteboard_add_elements must refuse a board saved in the last five minutes"
ADDED=$(tool 135 whiteboard_add_elements "$(printf '%s' "$ADD" | jq -c '. + {force: true}')")
printf '%s' "$ADDED" | jq -e --arg e "$ETAG" '(.structuredContent.added | length == 2) and .structuredContent.etag != $e' >/dev/null \
	|| fail "whiteboard_add_elements with force: $ADDED"
tool 136 whiteboard_add_elements "$(printf '%s' "$ADD" | jq -c '. + {force: true}')" \
	| jq -e --arg t "Board changed since it was read: /$BOARD" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "whiteboard_add_elements must refuse a stale etag"
echo "ok   whiteboard_add_elements: refused when recent, added with force, refused with a stale etag"

curl -sS -f -u "$NC_USER:$NC_PASSWORD" "$NC_URL/remote.php/dav/files/$NC_USER/$BOARD" \
	| jq -e '(.elements | length == 6) and (.files == []) and (.scrollToContent == true)
		and ([.elements[] | select(.id == "idea")][0] | .version == 2 and (.boundElements | length == 3))' >/dev/null \
	|| fail "the board file must hold six elements, and the shape the new arrow binds must have a higher version"
echo "ok   the board file holds every element, and a newly bound shape has a higher version"

LONG_ID=$(printf 'a%.0s' $(seq 256))
tool 137 whiteboard_add_elements "{\"path\":\"$BOARD\",\"etag\":\"$ETAG\",\"force\":true,\"elements\":[{\"type\":\"rectangle\",\"id\":\"$LONG_ID\",\"x\":0,\"y\":400}]}" \
	| jq -e '.isError == true and .content[0].text == "elements[0].id must be at most 255 characters long"' >/dev/null \
	|| fail "whiteboard_add_elements must refuse an id of 256 characters"
curl -sS -f -u "$NC_USER:$NC_PASSWORD" "$NC_URL/remote.php/dav/files/$NC_USER/$BOARD" | jq -e '.elements | length == 6' >/dev/null \
	|| fail "a refused id must leave the board unchanged"
echo "ok   whiteboard element ids are at most 255 characters"

# --- Collectives provider (spec: collectives-provider) ----------------------------------------
occ chorus:grant:set collectives delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set collectives"
# The tools do not create collectives, so the check creates one over Collectives' OCS API.
COLL_ID=$(curl -sS -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
	--data-urlencode "name=Chorus smoke $$" "$NC_URL/ocs/v2.php/apps/collectives/api/v1.0/collectives" | jq -r '.ocs.data.collective.id // empty')
[ -n "$COLL_ID" ] || fail "could not create a collective over Collectives' API"

tool 140 collectives_list_collectives '{}' \
	| jq -e --argjson c "$COLL_ID" --arg n "Chorus smoke $$" '.structuredContent.items | map(select(.id == $c and .name == $n and .canEdit == true)) | length == 1' >/dev/null \
	|| fail "collectives_list_collectives must list the collective"
LANDING=$(tool 141 collectives_list_pages "{\"collectiveId\":$COLL_ID}" | jq -r '.structuredContent.items | map(select(.parentId == 0)) | if length == 1 then .[0].id else empty end')
[ -n "$LANDING" ] || fail "collectives_list_pages must list one landing page with parentId 0"
echo "ok   collectives_list_collectives, collectives_list_pages"

PAGE=$(tool 142 collectives_create_page "{\"collectiveId\":$COLL_ID,\"title\":\"Runbook $$\",\"content\":\"# Runbook\\n\\nStep one\"}")
PAGE_ID=$(printf '%s' "$PAGE" | jq -r '.structuredContent.id // empty')
[ -n "$PAGE_ID" ] || fail "collectives_create_page: $PAGE"
READ=$(tool 143 collectives_read_page "{\"collectiveId\":$COLL_ID,\"pageId\":$PAGE_ID}")
printf '%s' "$READ" | jq -e '.structuredContent.content == "# Runbook\n\nStep one"' >/dev/null \
	|| fail "collectives_read_page must return the content written at creation: $READ"
ETAG=$(printf '%s' "$READ" | jq -r '.structuredContent.etag')
tool 144 collectives_list_pages "{\"collectiveId\":$COLL_ID}" \
	| jq -e --argjson p "$PAGE_ID" --argjson l "$LANDING" '.structuredContent.items | map(select(.id == $p and .parentId == $l)) | length == 1' >/dev/null \
	|| fail "the new page must be listed under the landing page"
echo "ok   collectives_create_page with content, collectives_read_page"

# The new content has another length: Nextcloud's local ETag comes from the size and the
# modification second, so a same-length write in the same second as the create keeps the ETag.
UPDATED=$(tool 145 collectives_update_page "{\"collectiveId\":$COLL_ID,\"pageId\":$PAGE_ID,\"etag\":\"$ETAG\",\"content\":\"# Runbook\\n\\nStep two, then three\"}")
printf '%s' "$UPDATED" | jq -e --arg e "$ETAG" '.structuredContent.etag != $e and .structuredContent.lastUser != null' >/dev/null \
	|| fail "collectives_update_page must return a new etag and a last editor: $UPDATED"
tool 146 collectives_read_page "{\"collectiveId\":$COLL_ID,\"pageId\":$PAGE_ID}" | jq -e '.structuredContent.content == "# Runbook\n\nStep two, then three"' >/dev/null \
	|| fail "collectives_read_page must return the updated content"
tool 147 collectives_update_page "{\"collectiveId\":$COLL_ID,\"pageId\":$PAGE_ID,\"etag\":\"$ETAG\",\"content\":\"lost\"}" \
	| jq -e --arg t "Page changed since it was read: $PAGE_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "collectives_update_page must refuse a stale etag"
echo "ok   collectives_update_page, and not with a stale etag"

tool 148 collectives_list_pages "{\"collectiveId\":$COLL_ID,\"query\":\"runbook\"}" \
	| jq -e --argjson p "$PAGE_ID" '.structuredContent.items | map(.id) == [$p]' >/dev/null \
	|| fail "collectives_list_pages with query must keep only matching titles"
tool 149 collectives_list_pages '{"collectiveId":999999}' \
	| jq -e '.isError == true and .content[0].text == "Not found: collective 999999"' >/dev/null \
	|| fail "an unknown collective must give Not found"
echo "ok   collectives_list_pages by title; an unknown collective is refused"

# --- Tables provider (spec: tables-provider) --------------------------------------------------
occ chorus:grant:set tables delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set tables"
occ chorus:grant:set tables delete --user="$SMOKE_USER" >/dev/null || fail "occ chorus:grant:set tables for the second user"
rpc 240 tools/list '{}' | jq -e '[.result.tools[] | select(.name | startswith("tables_")) | {(.name): [.annotations.readOnlyHint, .annotations.destructiveHint]}] | add
	| . == {"tables_list_tables": [true, false], "tables_list_columns": [true, false], "tables_list_rows": [true, false],
		"tables_create_row": [false, false], "tables_update_row": [false, true], "tables_delete_row": [false, true]}' >/dev/null \
	|| fail "the six Tables tools and their hints"
# tables_shared <id> <tool> <args>: tool, as the second user, who gets only a view.
tables_shared() (
	NC_USER=$SMOKE_USER
	NC_PASSWORD=$SMOKE_USER_PASSWORD
	tool "$@"
)
# Tables would create a tutorial table for a user without tables; listing must not.
for i in 1 2; do
	tables_shared 241 tables_list_tables '{}' | jq -e '.structuredContent.items == []' >/dev/null || fail "tables_list_tables must not create a table (call $i)"
done
echo "ok   tables_list_tables creates no tutorial table"

# The tools do not create tables, columns, views or shares, so the check uses Tables' own API.
# tables_api <method> <path> <json>: prints the response body.
tables_api() {
	curl -sS -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json' -H 'Content-Type: application/json' \
		-X "$1" --data "$3" "$NC_URL/index.php/apps/tables/api/1/$2"
}
# tables_column <json>: creates a column in the smoke table and prints its id.
tables_column() {
	tables_api POST "tables/$TABLE_ID/columns" "$(printf '%s' "$1" | jq -c '{mandatory: false, description: "", subtype: ""} + .')" | jq -r '.id // empty'
}
TABLE_ID=$(tables_api POST tables "{\"title\":\"Chorus smoke $$\",\"emoji\":\"\",\"template\":\"custom\"}" | jq -r '.id // empty')
[ -n "$TABLE_ID" ] || fail "could not create a table over Tables' API"
T_OPTIONS='[{\"id\":0,\"label\":\"Open\"},{\"id\":1,\"label\":\"Done\"}]'
T_NAME=$(tables_column '{"title":"Name","type":"text","subtype":"line","textMaxLength":40}')
T_SCOPE=$(tables_column '{"title":"Scope","type":"text","subtype":"line"}')
T_STATE=$(tables_column "{\"title\":\"State\",\"type\":\"selection\",\"selectionOptions\":\"$T_OPTIONS\"}")
T_NOTE=$(tables_column '{"title":"Note","type":"text","subtype":"long"}')
T_NOTE2=$(tables_column '{"title":"Note","type":"text","subtype":"rich"}')
for column in '{"title":"Link","type":"text","subtype":"link"}' '{"title":"Cost","type":"number","numberDecimals":2}' \
	'{"title":"Progress","type":"number","subtype":"progress"}' '{"title":"Stars","type":"number","subtype":"stars"}' \
	'{"title":"When","type":"datetime"}' '{"title":"Day","type":"datetime","subtype":"date"}' '{"title":"Time","type":"datetime","subtype":"time"}' \
	"{\"title\":\"Tags\",\"type\":\"selection\",\"subtype\":\"multi\",\"selectionOptions\":\"$T_OPTIONS\"}" \
	'{"title":"Paid","type":"selection","subtype":"check"}' \
	'{"title":"Who","type":"usergroup","usergroupMultipleItems":true,"usergroupSelectUsers":true,"usergroupSelectGroups":true}'; do
	[ -n "$(tables_column "$column")" ] || fail "could not create the column $column over Tables' API"
done
[ -n "$T_NAME" ] && [ -n "$T_SCOPE" ] && [ -n "$T_STATE" ] && [ -n "$T_NOTE" ] && [ -n "$T_NOTE2" ] || fail "could not create the columns over Tables' API"
# Tables makes the title of a new column unique ("Note (1)"), but not that of a renamed one.
tables_api PUT "columns/$T_NOTE2" '{"title":"Note"}' | jq -e '.title == "Note"' >/dev/null || fail "could not rename a column over Tables' API"

tool 242 tables_list_tables '{}' | jq -e --argjson t "$TABLE_ID" --arg n "Chorus smoke $$" \
	'.structuredContent.items | map(select(.type == "table" and .id == $t and .title == $n and .canRead and .canCreate and .canUpdate and .canDelete)) | length == 1' >/dev/null \
	|| fail "tables_list_tables must list the table"
T_COLUMNS=$(tool 243 tables_list_columns "{\"tableId\":$TABLE_ID}")
printf '%s' "$T_COLUMNS" | jq -e --arg a "#$T_NOTE" --arg b "#$T_NOTE2" \
	'.structuredContent.items | length == 15 and (map(.key) | index("Name") != null and index($a) != null and index($b) != null and index("Note") == null)
		and (map(select(.key == "State"))[0].options == [{"id": 0, "label": "Open"}, {"id": 1, "label": "Done"}])' >/dev/null \
	|| fail "tables_list_columns: $T_COLUMNS"
echo "ok   tables_list_tables, tables_list_columns; a repeated title is keyed by column id"

T_VALUES="{\"Name\":\"Site\",\"Scope\":\"team\",\"State\":\"Open\",\"#$T_NOTE\":\"one\",\"#$T_NOTE2\":\"**two**\",\"Link\":\"http://localhost/a\",\"Cost\":12.5,
	\"Progress\":40,\"Stars\":3,\"When\":\"2030-01-07 14:00\",\"Day\":\"2030-01-07\",\"Time\":\"07:05\",\"Tags\":[\"Done\",0],\"Paid\":true,
	\"Who\":[{\"type\":\"user\",\"id\":\"$SMOKE_USER\"},{\"type\":\"group\",\"id\":\"admin\"}]}"
T_ROW=$(tool 244 tables_create_row "{\"tableId\":$TABLE_ID,\"values\":$T_VALUES}" | jq -r '.structuredContent.id // empty')
[ -n "$T_ROW" ] || fail "tables_create_row with a value of every type: $(tool 244 tables_create_row "{\"tableId\":$TABLE_ID,\"values\":$T_VALUES}")"
# t_row <row id>: prints the row's values, read back from the table.
t_row() { tool 245 tables_list_rows "{\"tableId\":$TABLE_ID}" | jq -c --argjson r "$1" '.structuredContent.items[] | select(.id == $r) | .values'; }
t_row "$T_ROW" | jq -e --arg a "#$T_NOTE" --arg b "#$T_NOTE2" --arg u "$SMOKE_USER" '.Name == "Site" and .Scope == "team" and .State == {"id": 0, "label": "Open"}
	and .[$a] == "one" and .[$b] == "**two**" and .Link == {"title": "http://localhost/a", "url": "http://localhost/a"} and .Cost == 12.5 and .Progress == 40 and .Stars == 3
	and .When == "2030-01-07 14:00" and .Day == "2030-01-07" and .Time == "07:05" and (.Tags | map(.id)) == [0, 1] and .Paid == true
	and (.Who | map([.type, .id]) | sort) == [["group", "admin"], ["user", $u]]' >/dev/null \
	|| fail "tables_list_rows must return every value as written: $(t_row "$T_ROW")"
echo "ok   tables_create_row and tables_list_rows with a value of every type"

# Tables takes an option with id 0 as equal to none, so it keeps "Open" until another option was set.
T_NULLS=$(printf '%s' "$T_VALUES" | jq -c 'map_values(null)')
tool 246 tables_update_row "{\"tableId\":$TABLE_ID,\"rowId\":$T_ROW,\"values\":$T_NULLS}" \
	| jq -e --arg t "Row $T_ROW keeps the old value of Column \"State\" (#$T_STATE): " '.isError == true and (.content[0].text | startswith($t))' >/dev/null \
	|| fail "tables_update_row must report the one value Tables keeps"
for value in '"Done"' null; do
	tool 246 tables_update_row "{\"tableId\":$TABLE_ID,\"rowId\":$T_ROW,\"values\":{\"State\":$value}}" | jq -e '.isError != true' >/dev/null || fail "tables_update_row must set State to $value"
done
t_row "$T_ROW" | jq -e '.Name == null and .State == null and .Link == null and .Cost == null and .When == null and .Day == null and .Time == null and .Tags == [] and .Paid == false and .Who == []' >/dev/null \
	|| fail "tables_update_row with null must empty the values: $(t_row "$T_ROW")"
tool 247 tables_update_row "{\"tableId\":$TABLE_ID,\"rowId\":$T_ROW,\"values\":$T_VALUES}" | jq -e '.structuredContent.values.Name == "Site"' >/dev/null || fail "tables_update_row"
t_row "$T_ROW" | jq -e '.Name == "Site" and .Day == "2030-01-07" and (.Who | length) == 2' >/dev/null || fail "tables_update_row must fill the values again: $(t_row "$T_ROW")"
echo "ok   tables_update_row empties and fills every type, and reports a value Tables keeps"

# tables_refused <text> <tool> <args>: the call gives this tool error.
tables_refused() {
	refused=$(tool 248 "$2" "$3")
	printf '%s' "$refused" | jq -e --arg t "$1" '.isError == true and .content[0].text == $t' >/dev/null || fail "$2 must be refused with '$1', got $refused"
}
tables_refused "Column title \"Note\" is ambiguous: use one of #$T_NOTE, #$T_NOTE2" tables_create_row "{\"tableId\":$TABLE_ID,\"values\":{\"Note\":\"x\"}}"
tables_refused "Column \"State\" (#$T_STATE) has no such option; its options are in tables_list_columns" tables_create_row "{\"tableId\":$TABLE_ID,\"values\":{\"State\":\"Closed\"}}"
tables_refused "Not found: row 999999 in table $TABLE_ID" tables_delete_row "{\"tableId\":$TABLE_ID,\"rowId\":999999}"
tables_refused "Not found: table 999999" tables_list_rows '{"tableId":999999}'
echo "ok   an ambiguous title, a wrong value, an unknown row and an unknown table are refused"

# A view with two of the columns, whose filter is on a column it does not show.
T_ROW2=$(tool 249 tables_create_row "{\"tableId\":$TABLE_ID,\"values\":{\"Name\":\"Private\",\"Scope\":\"secret\"}}" | jq -r '.structuredContent.id // empty')
tool 250 tables_list_rows "{\"tableId\":$TABLE_ID,\"limit\":1}" | jq -e '.structuredContent | (.items | length) == 1 and .nextOffset == 1' >/dev/null || fail "tables_list_rows must page"
tool 251 tables_list_rows "{\"tableId\":$TABLE_ID,\"limit\":1,\"offset\":1}" | jq -e --argjson r "$T_ROW2" '.structuredContent | (.items | map(.id)) == [$r] and .nextOffset == null' >/dev/null \
	|| fail "tables_list_rows must return the second page"
echo "ok   tables_list_rows pages"
VIEW_ID=$(tables_api POST "tables/$TABLE_ID/views" "{\"title\":\"Chorus smoke view $$\",\"emoji\":\"\"}" | jq -r '.id // empty')
[ -n "$VIEW_ID" ] || fail "could not create a view over Tables' API"
tables_api PUT "views/$VIEW_ID" "{\"data\":{\"columnSettings\":[{\"columnId\":$T_STATE,\"order\":0,\"readonly\":true},{\"columnId\":$T_NAME,\"order\":1}],
	\"filter\":[[{\"columnId\":$T_SCOPE,\"operator\":\"is-equal\",\"value\":\"team\"}]]}}" | jq -e '.id' >/dev/null || fail "could not set up the view over Tables' API"
T_SHARE=$(tables_api POST shares "{\"nodeId\":$VIEW_ID,\"nodeType\":\"view\",\"receiver\":\"$SMOKE_USER\",\"receiverType\":\"user\",\"permissionRead\":true}" | jq -r '.id // empty')
[ -n "$T_SHARE" ] || fail "could not share the view over Tables' API"

tables_shared 252 tables_list_tables '{}' | jq -e --argjson v "$VIEW_ID" '.structuredContent.items | length == 1 and (.[0] | .type == "view" and .id == $v and .tableId == null and .canRead and (.canCreate or .canUpdate or .canDelete | not))' >/dev/null \
	|| fail "the second user must see only the view: $(tables_shared 252 tables_list_tables '{}')"
tables_shared 253 tables_list_columns "{\"viewId\":$VIEW_ID}" | jq -e '.structuredContent.items | map([.title, .writable]) == [["State", false], ["Name", true]]' >/dev/null \
	|| fail "a view must list only its columns, in its order"
T_SHARED=$(tables_shared 254 tables_list_rows "{\"viewId\":$VIEW_ID}")
printf '%s' "$T_SHARED" | jq -e --argjson r "$T_ROW" '.structuredContent.items | length == 1 and (.[0] | .id == $r and (.values | keys) == ["Name", "State"] and (has("createdBy") | not))' >/dev/null \
	|| fail "a view must give only its rows and columns: $T_SHARED"
# tables_shared_refused <text> <tool> <args>: tables_refused, as the second user.
tables_shared_refused() (
	NC_USER=$SMOKE_USER
	NC_PASSWORD=$SMOKE_USER_PASSWORD
	tables_refused "$@"
)
tables_shared_refused "Not found: table $TABLE_ID" tables_list_rows "{\"tableId\":$TABLE_ID}"
tables_shared_refused "Not found: table $TABLE_ID" tables_list_columns "{\"tableId\":$TABLE_ID}"
tables_shared_refused "Not permitted: create rows in view $VIEW_ID" tables_create_row "{\"viewId\":$VIEW_ID,\"values\":{\"Name\":\"x\"}}"
tables_shared_refused "Not permitted: update rows in view $VIEW_ID" tables_update_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW,\"values\":{\"Name\":\"x\"}}"
tables_shared_refused "Not permitted: delete rows in view $VIEW_ID" tables_delete_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW}"
echo "ok   a user with only a read-only view reads its rows and columns and nothing else"

for permission in create update delete; do
	tables_api PUT "shares/$T_SHARE" "{\"permissionType\":\"$permission\",\"permissionValue\":true}" | jq -e '.id' >/dev/null || fail "could not allow $permission on the share"
done
T_ROW3=$(tables_shared 255 tables_create_row "{\"viewId\":$VIEW_ID,\"values\":{\"Name\":\"Theirs\"}}" | jq -r '.structuredContent.id // empty')
[ -n "$T_ROW3" ] || fail "tables_create_row through the view"
t_row "$T_ROW3" | jq -e '.Name == "Theirs" and .Scope == "team"' >/dev/null || fail "a row added to a view must match its filter: $(t_row "$T_ROW3")"
tables_shared 256 tables_update_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW3,\"values\":{\"Name\":\"Theirs too\"}}" | jq -e '.structuredContent.values == {"State": null, "Name": "Theirs too"}' >/dev/null \
	|| fail "tables_update_row through the view"
tables_shared_refused "Not found: column #$T_SCOPE" tables_update_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW3,\"values\":{\"#$T_SCOPE\":\"secret\"}}"
tables_shared_refused "Column \"State\" (#$T_STATE) is read-only in this view" tables_update_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW3,\"values\":{\"State\":\"Done\"}}"
tables_shared_refused "Not found: row $T_ROW2 in view $VIEW_ID" tables_update_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW2,\"values\":{\"Name\":\"x\"}}"
tables_shared_refused "Not found: row $T_ROW2 in view $VIEW_ID" tables_delete_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW2}"
tables_shared 257 tables_delete_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW3}" | jq -e --argjson r "$T_ROW3" '.structuredContent.deleted == $r' >/dev/null || fail "tables_delete_row through the view"
t_row "$T_ROW2" | jq -e '.Name == "Private"' >/dev/null || fail "the row outside the view must be unchanged"
[ -z "$(t_row "$T_ROW3")" ] || fail "the deleted row is still in the table"
echo "ok   with write rights the user changes rows of the view, and no hidden row or column"

# --- Shares provider (spec: shares-provider) --------------------------------------------------
occ chorus:grant:set files_sharing delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set files_sharing"
occ chorus:grant:set files_sharing delete --user="$SMOKE_USER" >/dev/null || fail "occ chorus:grant:set files_sharing for the second user"
rpc 3 tools/list '{}' | jq -e '[.result.tools[] | select(.name == "files_sharing_share" or .name == "files_sharing_update_share") | {(.name): .annotations.destructiveHint}] | add
	| . == {"files_sharing_share": true, "files_sharing_update_share": true}' >/dev/null \
	|| fail "files_sharing_share and files_sharing_update_share must be destructive"
echo "ok   files_sharing_share and files_sharing_update_share are destructive"
# tool_as <id> <tool> <args>: tool, as the second user from the grants checks.
tool_as() (
	NC_USER=$SMOKE_USER
	NC_PASSWORD=$SMOKE_USER_PASSWORD
	tool "$@"
)
SHARE_DIR="chorus-smoke-shares-$$"
curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X MKCOL "$NC_URL/remote.php/dav/files/$NC_USER/$SHARE_DIR" || fail "could not create the shares folder"
printf 'shared note\n' | curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -T - "$NC_URL/remote.php/dav/files/$NC_USER/$SHARE_DIR/note.txt" \
	|| fail "could not upload the shared file"
SHARE_GROUP="chorus-smoke-grp-$$"
api_admin --data-urlencode "groupid=$SHARE_GROUP" "$NC_URL/ocs/v2.php/cloud/groups"
[ "$api_status" = "200" ] || fail "could not create a group over the provisioning API: $api_body"

S1=$(tool 150 files_sharing_share "{\"path\":\"$SHARE_DIR\",\"shareType\":\"user\",\"shareWith\":\"$SMOKE_USER\",\"permissions\":[\"read\",\"update\"]}")
S1_ID=$(printf '%s' "$S1" | jq -r --arg p "$SHARE_DIR" --arg w "$SMOKE_USER" \
	'select(.structuredContent.type == "user" and .structuredContent.path == $p and .structuredContent.itemType == "folder" and .structuredContent.sharedWith == $w and .structuredContent.permissions == ["read", "update"]) | .structuredContent.id // empty')
[ -n "$S1_ID" ] || fail "files_sharing_share with a user: $S1"
tool 151 files_sharing_list_shares "{\"path\":\"$SHARE_DIR\"}" | jq -e --arg id "$S1_ID" '.structuredContent.items | map(.id) == [$id]' >/dev/null \
	|| fail "files_sharing_list_shares by me must list the share of the folder"
tool_as 152 files_sharing_list_shares '{"direction":"with_me"}' \
	| jq -e --arg id "$S1_ID" --arg o "$NC_USER" '.structuredContent.items | map(select(.id == $id and .owner == $o)) | length == 1' >/dev/null \
	|| fail "files_sharing_list_shares with me must show the share to its recipient"
echo "ok   files_sharing_share with a user; listed by me and with me"

EXPIRES=$(date -u -d '+30 days' +%F)
tool 153 files_sharing_update_share "{\"id\":\"$S1_ID\",\"permissions\":[\"read\"],\"expiration\":\"$EXPIRES\"}" \
	| jq -e --arg e "$EXPIRES" '.structuredContent.permissions == ["read"] and .structuredContent.expiration == $e' >/dev/null \
	|| fail "files_sharing_update_share must narrow the share and set its expiration"
tool 154 files_sharing_update_share "{\"id\":\"$S1_ID\",\"expiration\":\"\"}" | jq -e '.structuredContent.expiration == null and .structuredContent.permissions == ["read"]' >/dev/null \
	|| fail "files_sharing_update_share with an empty expiration must remove it and keep the permissions"
echo "ok   files_sharing_update_share narrows, sets and clears an expiration"

S2=$(tool 155 files_sharing_share "{\"path\":\"$SHARE_DIR/note.txt\",\"shareType\":\"group\",\"shareWith\":\"$SHARE_GROUP\",\"permissions\":[\"read\",\"update\",\"create\",\"delete\",\"share\"]}")
S2_ID=$(printf '%s' "$S2" | jq -r 'select(.structuredContent.type == "group" and .structuredContent.itemType == "file" and .structuredContent.permissions == ["read", "update", "share"]) | .structuredContent.id // empty')
[ -n "$S2_ID" ] || fail "files_sharing_share of a file with a group must drop create and delete: $S2"
echo "ok   files_sharing_share of a file with a group drops create and delete"

tool 156 files_sharing_share "{\"path\":\"$SHARE_DIR\",\"shareType\":\"user\",\"shareWith\":\"nosuchuser$$\"}" \
	| jq -e '.isError == true and .content[0].text == "Share recipient is not a valid user"' >/dev/null \
	|| fail "files_sharing_share must pass on Nextcloud's refusal of an unknown recipient"
tool 157 files_sharing_share "{\"path\":\"$SHARE_DIR\",\"shareType\":\"link\",\"shareWith\":\"x\"}" | jq -e '.isError == true' >/dev/null \
	|| fail "files_sharing_share must refuse a public link"
tool_as 158 files_sharing_unshare "{\"id\":\"$S1_ID\"}" \
	| jq -e --arg t "Not found: share $S1_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "the recipient must not be able to remove the owner's share"
echo "ok   refused: an unknown recipient, a public link, and the recipient's unshare"

for id in "$S1_ID" "$S2_ID"; do
	tool 159 files_sharing_unshare "{\"id\":\"$id\"}" | jq -e --arg id "$id" '.structuredContent.unshared == $id' >/dev/null || fail "files_sharing_unshare $id"
done
tool 160 files_sharing_list_shares "{\"path\":\"$SHARE_DIR\"}" | jq -e '.structuredContent.items == []' >/dev/null \
	|| fail "unshared shares must no longer be listed"
echo "ok   files_sharing_unshare, and the shares are gone"

# --- File search and tags (specs: files-provider, systemtags-provider) --------------------------
occ chorus:grant:set systemtags write --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set systemtags"
SEARCH_DIR="chorus-smoke-search-$$"
P="smoke$$"
curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X MKCOL "$NC_URL/remote.php/dav/files/$NC_USER/$SEARCH_DIR" || fail "could not create the search folder"
# put <name> <mtime>: a small file with a fixed modification time.
put() {
	printf 'smoke\n' | curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -H "X-OC-MTime: $2" -T - \
		"$NC_URL/remote.php/dav/files/$NC_USER/$SEARCH_DIR/$1" || fail "could not upload $1"
}
put "$P-report.pdf" 1700000000
put "$P-report.odt" 1700001000
put "$P-notes.md" 1700002000
put "${P}_a.txt" 1699990000
put "${P}xa.txt" 1699980000

tool 170 files_search "{\"name\":\"$P-REPORT\"}" | jq -e '.structuredContent.items | length == 2' >/dev/null \
	|| fail "files_search by name must find both reports, ignoring case"
tool 171 files_search "{\"name\":\"$P-report\",\"mimetype\":\"application/pdf\"}" \
	| jq -e --arg n "$P-report.pdf" --arg d "$SEARCH_DIR/$P-report.pdf" '.structuredContent.items | (map(.name) == [$n]) and (.[0].path == $d) and (.[0].type == "file")' >/dev/null \
	|| fail "files_search by name and type must find only the PDF, with its path"
tool 172 files_search "{\"name\":\"${P}_a\"}" | jq -e --arg n "${P}_a.txt" '.structuredContent.items | map(.name) == [$n]' >/dev/null \
	|| fail "files_search must match _ in a name literally"
echo "ok   files_search by name (any case), by name and type, _ taken literally"

tool 173 files_search "{\"name\":\"$P\",\"limit\":2}" | jq -e --arg a "$P-notes.md" --arg b "$P-report.odt" '.structuredContent.items | map(.name) == [$a, $b]' >/dev/null \
	|| fail "files_search must return the newest first, up to the limit"
tool 174 files_search "{\"name\":\"$P\",\"modifiedAfter\":\"2023-11-14T22:30:00Z\"}" | jq -e '.structuredContent.items | length == 2' >/dev/null \
	|| fail "files_search with modifiedAfter must keep the two newest"
tool 175 files_search "{\"name\":\"$P\",\"modifiedBefore\":\"2023-11-14T22:13:20Z\",\"path\":\"$SEARCH_DIR\"}" | jq -e '.structuredContent.items | length == 2' >/dev/null \
	|| fail "files_search with modifiedBefore and a path must keep the two oldest"
tool 176 files_search "{\"path\":\"$SEARCH_DIR\"}" \
	| jq -e '.isError == true and .content[0].text == "Give at least one of name, mimetype, modifiedAfter, modifiedBefore or tag"' >/dev/null \
	|| fail "files_search without a criterion must be refused"
echo "ok   files_search newest first with a limit, by date, in a folder; refused without a criterion"

TAG="ChorusSmoke$$"
tool 177 systemtags_tag "{\"path\":\"$SEARCH_DIR/$P-report.pdf\",\"tag\":\"$TAG\",\"create\":true}" | jq -e --arg t "$TAG" '.structuredContent.tags == [$t]' >/dev/null \
	|| fail "systemtags_tag with create must create the tag and tag the file"
TAG_ID=$(tool 178 systemtags_list_tags '{}' | jq -r --arg t "$TAG" '.structuredContent.items[] | select(.name == $t and .assignable == true) | .id')
[ -n "$TAG_ID" ] || fail "systemtags_list_tags must list the new tag as assignable"
tool 179 systemtags_list_tags "{\"path\":\"$SEARCH_DIR/$P-report.pdf\"}" | jq -e --arg t "$TAG" '.structuredContent.items | map(.name) == [$t]' >/dev/null \
	|| fail "systemtags_list_tags with a path must list the file's tag"
tool 180 files_search "{\"tag\":\"$TAG\"}" | jq -e --arg n "$P-report.pdf" '.structuredContent.items | map(.name) == [$n]' >/dev/null \
	|| fail "files_search by tag must find the tagged file"
echo "ok   systemtags_tag creates and assigns a tag; listed; files_search finds the file by tag"

tool 181 systemtags_untag "{\"path\":\"$SEARCH_DIR/$P-report.pdf\",\"tag\":\"$TAG\"}" | jq -e '.structuredContent.tags == []' >/dev/null \
	|| fail "systemtags_untag must remove the tag"
tool 182 files_search "{\"tag\":\"$TAG\"}" | jq -e '.structuredContent.items == []' >/dev/null || fail "an untagged file must not be found by the tag"
tool 183 systemtags_tag "{\"path\":\"$SEARCH_DIR/$P-report.pdf\",\"tag\":\"NoSuchTag$$\"}" \
	| jq -e --arg t "Not found: tag NoSuchTag$$" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "systemtags_tag without create must refuse a missing tag"
echo "ok   systemtags_untag; a missing tag is refused"

# --- Deleted files (spec: trash-provider) ---------------------------------------------------------
occ chorus:grant:set files_trashbin write --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set files_trashbin"
TRASH_DIR="chorus-smoke-trash-$$"
TRASH_FILE="smoke$$-deleted.txt"
curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X MKCOL "$NC_URL/remote.php/dav/files/$NC_USER/$TRASH_DIR" || fail "could not create the trash smoke folder"
# trash_file <content>: writes the file and deletes it; sets TRASH_ID to its id in the trash.
trash_file() {
	tool 190 files_write "{\"path\":\"$TRASH_DIR/$TRASH_FILE\",\"content\":\"$1\"}" | jq -e '.isError | not' >/dev/null || fail "could not write $TRASH_FILE"
	tool 191 files_delete "{\"path\":\"$TRASH_DIR/$TRASH_FILE\"}" | jq -e '.isError | not' >/dev/null || fail "could not delete $TRASH_FILE"
	TRASH_ID=$(tool 192 files_trashbin_list "{\"name\":\"$TRASH_FILE\",\"limit\":1}" \
		| jq -r --arg n "$TRASH_FILE" --arg p "/$TRASH_DIR/$TRASH_FILE" '.structuredContent.items[] | select(.name == $n and .originalPath == $p and .type == "file") | .id')
	[ -n "$TRASH_ID" ] || fail "files_trashbin_list must list the deleted file with its original path"
}
# trash_restored <content> <path>: the restored file must hold the content at the path.
trash_restored() {
	tool 193 files_read "$(jq -cn --arg p "$2" '{path: $p}')" | jq -e --arg c "$1" '.content[0].text == $c' >/dev/null || fail "$2 must hold '$1'"
}

trash_file first
tool 194 files_trashbin_restore "{\"id\":$TRASH_ID}" | jq -e --arg p "/$TRASH_DIR/$TRASH_FILE" '.structuredContent.path == $p' >/dev/null \
	|| fail "files_trashbin_restore must put the file back where it was"
trash_restored first "/$TRASH_DIR/$TRASH_FILE"
tool 195 files_trashbin_restore "{\"id\":$TRASH_ID}" \
	| jq -e --arg t "Not found in the trash: $TRASH_ID" '.isError == true and .content[0].text == $t' >/dev/null \
	|| fail "an item that left the trash must not be restored again"
echo "ok   files_trashbin_list and files_trashbin_restore bring a deleted file back"

trash_file second
tool 196 files_write "{\"path\":\"$TRASH_DIR/$TRASH_FILE\",\"content\":\"third\"}" | jq -e '.structuredContent.created == true' >/dev/null || fail "could not take the deleted file's name"
RESTORED=$(tool 197 files_trashbin_restore "{\"id\":$TRASH_ID}" | jq -r '.structuredContent.path // empty')
case "$RESTORED" in
	"/$TRASH_DIR/$TRASH_FILE" | '') fail "a restore to a taken name must get a free one, got '$RESTORED'" ;;
	"/$TRASH_DIR/"*) ;;
	*) fail "a restore to a taken name must stay in its folder, got '$RESTORED'" ;;
esac
trash_restored second "$RESTORED"
trash_restored third "/$TRASH_DIR/$TRASH_FILE"
echo "ok   files_trashbin_restore does not overwrite; it returns the new name"

trash_file fourth
curl -sS -f -o /dev/null -u "$NC_USER:$NC_PASSWORD" -X DELETE "$NC_URL/remote.php/dav/files/$NC_USER/$TRASH_DIR" || fail "could not delete the trash smoke folder"
TRASH_TOP=$TRASH_FILE
tool 198 files_trashbin_restore "{\"id\":$TRASH_ID}" \
	| jq -e --arg p "/$TRASH_FILE" --arg o "/$TRASH_DIR/$TRASH_FILE" '.structuredContent.path == $p and .structuredContent.originalPath == $o' >/dev/null \
	|| fail "a restore without its original folder must land in the top folder and say so"
trash_restored fourth "/$TRASH_FILE"
echo "ok   files_trashbin_restore lands in the top folder when the original folder is gone"

# --- Versions provider (spec: versions-provider) -----------------------------------------------
occ chorus:grant:set files_versions delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set files_versions"
occ chorus:grant:set files_versions delete --user="$SMOKE_USER" >/dev/null || fail "occ chorus:grant:set files_versions for the second user"
VERSIONS_FILE="chorus-smoke-versions-$$.txt"
# versions_text <id>: the content of the file now.
versions_text() { tool "$1" files_read "{\"path\":\"$VERSIONS_FILE\"}" | jq -r '.content[0].text'; }
tool 190 files_write "{\"path\":\"$VERSIONS_FILE\",\"content\":\"first text\"}" | jq -e '.structuredContent.created == true' >/dev/null || fail "files_write for the versions checks"
# Nextcloud names a version by its modification time in seconds, so the two writes need two times.
sleep 2
tool 191 files_write "{\"path\":\"$VERSIONS_FILE\",\"content\":\"second, longer text\"}" | jq -e '.structuredContent.created == false' >/dev/null || fail "files_write must replace the file"
V_LIST=$(tool 192 files_versions_list "{\"path\":\"$VERSIONS_FILE\"}")
printf '%s' "$V_LIST" | jq -e --arg u "$NC_USER" '.structuredContent.items | (map(.current) == [true, false]) and (map(.size) == [19, 10]) and (.[1].author == $u)' >/dev/null \
	|| fail "files_versions_list must list the current version, then the replaced one: $V_LIST"
printf '%s' "$V_LIST" | jq -e 'tostring | contains("first text") | not' >/dev/null || fail "files_versions_list must not return content"
V_OLD=$(printf '%s' "$V_LIST" | jq -r '.structuredContent.items[1].revision')
V_NEW=$(printf '%s' "$V_LIST" | jq -r '.structuredContent.items[0].revision')
echo "ok   files_versions_list lists a replaced file's versions, newest first, without content"

tool 193 files_versions_restore "{\"path\":\"$VERSIONS_FILE\",\"revision\":\"1000000000\"}" \
	| jq -e --arg t "Not found: revision 1000000000 of /$VERSIONS_FILE" '.isError == true and .content[0].text == $t' >/dev/null || fail "files_versions_restore must refuse an unknown revision"
tool 194 files_versions_restore "{\"path\":\"$VERSIONS_FILE\",\"revision\":\"$V_NEW\"}" \
	| jq -e '.isError == true and (.content[0].text | startswith("Already the current version"))' >/dev/null || fail "files_versions_restore must refuse the current version"
[ "$(versions_text 195)" = "second, longer text" ] || fail "a refused restore must change nothing"
tool 196 files_versions_restore "{\"path\":\"$VERSIONS_FILE\",\"revision\":\"$V_OLD\"}" \
	| jq -e --arg o "$V_OLD" --arg n "$V_NEW" '.structuredContent | .revision == $o and .replacedRevision == $n' >/dev/null || fail "files_versions_restore must restore and name the replaced version"
[ "$(versions_text 197)" = "first text" ] || fail "the restored file must have its old content"
tool 198 files_versions_restore "{\"path\":\"$VERSIONS_FILE\",\"revision\":\"$V_NEW\"}" | jq -e '.isError | not' >/dev/null || fail "files_versions_restore must undo a restore"
[ "$(versions_text 199)" = "second, longer text" ] || fail "undoing the restore must bring the replaced content back"
echo "ok   files_versions_restore brings old content back and can be undone; unknown and current revisions are refused"

tool 200 files_sharing_share "{\"path\":\"$VERSIONS_FILE\",\"shareType\":\"user\",\"shareWith\":\"$SMOKE_USER\",\"permissions\":[\"read\"]}" | jq -e '.isError | not' >/dev/null || fail "could not share the versions file"
tool_as 201 files_versions_list "{\"path\":\"$VERSIONS_FILE\"}" | jq -e --arg o "$V_OLD" '.structuredContent.items | map(.revision) | index($o) != null' >/dev/null \
	|| fail "files_versions_list must list the versions of a file shared with the user"
tool_as 202 files_versions_restore "{\"path\":\"$VERSIONS_FILE\",\"revision\":\"$V_OLD\"}" \
	| jq -e '.isError == true and (.content[0].text | startswith("Not permitted: "))' >/dev/null || fail "files_versions_restore must refuse a user with a read-only share"
[ "$(versions_text 203)" = "second, longer text" ] || fail "a restore without permission must change nothing"
echo "ok   a read-only share lists versions but cannot restore one"

# --- Unified search (spec: search-provider) ---------------------------------------------------
# One word in a file name, a note's content and a Talk message.
FIND="zebra$$"
put "$FIND.md" 1700000000
FIND_NOTE=$(tool 190 notes_create "{\"title\":\"Smoke animals $$\",\"content\":\"A $FIND at the zoo\"}" | jq -r '.structuredContent.id // empty')
[ -n "$FIND_NOTE" ] || fail "could not create the note to search for"
FIND_ROOM=$(tool 191 spreed_create_conversation "{\"name\":\"Smoke secret $$\"}" | jq -r '.structuredContent.token // empty')
[ -n "$FIND_ROOM" ] || fail "could not create the conversation to search in"
tool 192 spreed_send_message "{\"token\":\"$FIND_ROOM\",\"message\":\"$FIND in Talk\"}" | jq -e '.structuredContent.id' >/dev/null || fail "could not send the message to search for"

FOUND=$(tool 193 chorus_search "{\"query\":\"$FIND\"}")
printf '%s' "$FOUND" | jq -e --arg p "$SEARCH_DIR/$FIND.md" --argjson n "$FIND_NOTE" --arg r "$FIND_ROOM" \
	'.structuredContent | (.warnings == []) and ([.apps[] | {(.app): [.items[].ids]}] | add
		| (.files == [{"path": $p}]) and (.notes == [{"noteId": $n}]) and (.spreed | length == 1 and .[0].token == $r and .[0].messageId > 0))' >/dev/null \
	|| fail "chorus_search must find the file, the note and the message, each with its ids: $FOUND"
tool 194 chorus_search "{\"query\":\"$FIND\",\"apps\":[\"notes\"]}" | jq -e '.structuredContent | .searched == ["notes"] and (.apps | map(.app)) == ["notes"]' >/dev/null \
	|| fail "chorus_search with apps must search only those"
echo "ok   chorus_search finds a file, a note and a Talk message, with ids; apps narrows it"

occ chorus:grant:set spreed none --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set spreed none"
tool 195 chorus_search "{\"query\":\"$FIND\"}" | jq -e --arg r "$FIND_ROOM" \
	'(.structuredContent.apps | map(.app) | index("files") != null) and (tostring | (contains("spreed") or contains($r) or contains("Smoke secret") or contains("in Talk")) | not)' >/dev/null \
	|| fail "with grant none on Talk, chorus_search must show nothing of Talk"
# refused_app <id> <app>: the refusal of an app, without the app's own name.
refused_app() { tool "$1" chorus_search "{\"query\":\"$FIND\",\"apps\":[\"$2\"]}" | jq -r --arg a "$2" 'select(.isError == true) | .content[0].text | sub($a; "APP")'; }
[ -n "$(refused_app 196 spreed)" ] && [ "$(refused_app 196 spreed)" = "$(refused_app 197 nosuchapp)" ] \
	|| fail "an app the user may not search must be refused like an unknown one"
occ chorus:grant:set spreed delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set spreed"
echo "ok   with grant none on Talk, chorus_search shows nothing of it and refuses it like an unknown app"

tool_as 198 chorus_search "{\"query\":\"$FIND\"}" | jq -e '.structuredContent | .apps == [] and (.searched | index("files") != null)' >/dev/null \
	|| fail "chorus_search must not show one user's data to another"
occ chorus:grant:set chorus none --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set chorus none"
rpc 199 tools/list '{}' | jq -e '[.result.tools[].name] | index("chorus_search") == null' >/dev/null || fail "grant none on chorus must hide chorus_search"
occ chorus:grant:remove chorus --user="$NC_USER" >/dev/null || fail "occ chorus:grant:remove chorus"
echo "ok   another user finds none of it; grant none on chorus hides the tool"

# --- OAuth sign-in (specs: oauth, mcp-endpoint) ----------------------------------------------
OAUTH_WAS=checked
ISSUER="$NC_URL/index.php/apps/chorus"
PRM="$ISSUER/.well-known/oauth-protected-resource"
CALLBACK="http://127.0.0.1:9/chorus-smoke-callback"
OJAR=$(mktemp)
# o_probe <url> <curl args...>: sets o_status, o_body, o_location and o_challenge (WWW-Authenticate).
o_probe() {
	o_url=$1
	shift
	o_headers=$(mktemp)
	o_out=$(curl -sS -D "$o_headers" -w '\n%{http_code} %{redirect_url}' "$@" "$o_url")
	o_body=$(printf '%s\n' "$o_out" | sed '$d')
	o_status=$(printf '%s\n' "$o_out" | tail -n 1 | cut -d ' ' -f 1)
	o_location=$(printf '%s\n' "$o_out" | tail -n 1 | cut -s -d ' ' -f 2-)
	o_challenge=$(sed -n 's/^[Ww][Ww][Ww]-[Aa]uthenticate: *//p' "$o_headers" | tr -d '\r')
	rm -f "$o_headers"
}
uri() { jq -rn --arg v "$1" '$v | @uri'; }
# mcp_bearer <token> <method>: POSTs a JSON-RPC request with a Bearer token; sets o_status and o_body.
mcp_bearer() {
	o_probe "$ENDPOINT" -H 'Content-Type: application/json' -H 'Accept: application/json' -H "Authorization: Bearer $1" \
		--data "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"$2\",\"params\":{}}"
}
# token_request <form args...>: POSTs to the token endpoint.
token_request() { o_probe "$ISSUER/oauth/token" "$@"; }
# oauth_switch <user> <password> <true|false>: the admin page's switch; sets o_status and o_body.
# Switched through the web API rather than occ: Nextcloud caches app config for 3 s per web server.
OAUTH_API="$NC_URL/ocs/v2.php/apps/chorus/api/v1/oauth"
oauth_switch() { o_probe "$OAUTH_API" -u "$1:$2" -H 'OCS-APIRequest: true' -H 'Accept: application/json' --data "enabled=$3"; }

occ config:app:delete chorus oauth_enabled >/dev/null 2>&1 || true
sleep 4 # past the web server's 3 s app config cache
o_probe "$PRM"
[ "$o_status" = "404" ] || fail "protected resource metadata with OAuth off returned $o_status, expected 404"
o_probe "$ENDPOINT" -H 'Content-Type: application/json' -H 'Accept: application/json' --data "$EP_PING"
[ "$o_status" = "401" ] && [ -z "$o_challenge" ] || fail "with OAuth off, 401 without WWW-Authenticate expected, got $o_status '$o_challenge'"
echo "ok   OAuth is off by default: metadata 404, no Bearer challenge"

oauth_switch "$SMOKE_USER" "$SMOKE_USER_PASSWORD" true
[ "$o_status" = "403" ] || fail "a non-admin switching OAuth on got $o_status, expected 403"
oauth_switch "$NC_USER" "$NC_PASSWORD" true
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.ocs.data.enabled == true' >/dev/null || fail "admin switching OAuth on: $o_status $o_body"
o_probe "$ENDPOINT" -H 'Content-Type: application/json' -H 'Accept: application/json' --data "$EP_PING"
[ "$o_status" = "401" ] || fail "with OAuth on, unauthenticated request returned $o_status, expected 401"
[ "$o_challenge" = "Bearer resource_metadata=\"$PRM\"" ] || fail "WWW-Authenticate was '$o_challenge'"
o_probe "$PRM"
printf '%s' "$o_body" | jq -e --arg r "$ENDPOINT" --arg i "$ISSUER" '.resource == $r and .authorization_servers == [$i] and .scopes_supported == ["mcp"]' >/dev/null \
	|| fail "protected resource metadata: $o_body"
o_probe "$ISSUER/.well-known/openid-configuration"
printf '%s' "$o_body" | jq -e --arg i "$ISSUER" '.issuer == $i and .code_challenge_methods_supported == ["S256"] and .registration_endpoint == ($i + "/oauth/register") and .token_endpoint == ($i + "/oauth/token") and .authorization_endpoint == ($i + "/oauth/authorize")' >/dev/null \
	|| fail "authorization server metadata: $o_body"
echo "ok   admin switches OAuth on (a non-admin gets 403); 401 names the resource metadata; both metadata documents"

o_probe "$ISSUER/oauth/register" -H 'Content-Type: application/json' --data '{"redirect_uris":["http://example.com/cb"]}'
[ "$o_status" = "400" ] && printf '%s' "$o_body" | jq -e '.error == "invalid_redirect_uri"' >/dev/null || fail "plain http redirect URI: $o_status $o_body"
o_probe "$ISSUER/oauth/register" -H 'Content-Type: application/json' --data "{\"client_name\":\"Chorus smoke $$\",\"redirect_uris\":[\"$CALLBACK\"]}"
[ "$o_status" = "201" ] || fail "client registration returned $o_status: $o_body"
CLIENT_ID=$(printf '%s' "$o_body" | jq -r '.client_id')
[ -n "$CLIENT_ID" ] && [ "$CLIENT_ID" != null ] || fail "no client_id: $o_body"
echo "ok   dynamic registration of a loopback client; plain http refused"

VERIFIER=$(head -c 64 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 64)
CHALLENGE=$(printf '%s' "$VERIFIER" | openssl dgst -sha256 -binary | base64 | tr '+/' '-_' | tr -d '=')
AUTHORIZE="$ISSUER/oauth/authorize?response_type=code&client_id=$CLIENT_ID&redirect_uri=$(uri "$CALLBACK")&code_challenge=$CHALLENGE&code_challenge_method=S256&state=smoke$$&resource=$(uri "$ENDPOINT")"
o_probe "$AUTHORIZE" -H 'Accept: text/html'
[ "$o_status" = "303" ] || fail "authorization without a session returned $o_status, expected 303 to the login"
case "$o_location" in */login\?redirect_url=*) ;; *) fail "authorization without a session went to '$o_location'" ;; esac
token=$(curl -sS -c "$OJAR" -b "$OJAR" "$NC_URL/login" | sed -n 's/.*data-requesttoken="\([^"]*\)".*/\1/p' | head -n 1)
status=$(curl -sS -o /dev/null -w '%{http_code}' -c "$OJAR" -b "$OJAR" -H "Origin: $NC_URL" \
	--data-urlencode "user=$NC_USER" --data-urlencode "password=$NC_PASSWORD" --data-urlencode "requesttoken=$token" "$NC_URL/login")
[ "$status" = "303" ] || fail "browser sign-in for OAuth returned $status, expected 303"
# authorize_code: opens the authorization request in the browser session and approves it at $LEVEL,
# the most the client may do; sets CODE.
LEVEL=delete
authorize_code() {
	page=$(curl -sS -c "$OJAR" -b "$OJAR" "$AUTHORIZE")
	printf '%s' "$page" | grep -q "Chorus smoke $$" || fail "the consent page does not name the client"
	nonce=$(printf '%s' "$page" | sed -n 's/.*name="nonce" value="\([^"]*\)".*/\1/p' | head -n 1)
	token=$(printf '%s' "$page" | sed -n 's/.*name="requesttoken" value="\([^"]*\)".*/\1/p' | head -n 1)
	[ -n "$nonce" ] && [ -n "$token" ] || fail "no nonce or requesttoken on the consent page"
	[ "$(printf '%s' "$page" | sed -n 's/.*name="level" value="\([a-z]*\)" checked.*/\1/p')" = "read" ] || fail "the consent page does not preselect read"
	o_probe "$ISSUER/oauth/authorize" -c "$OJAR" -b "$OJAR" --data-urlencode "nonce=$nonce" --data-urlencode "requesttoken=$token" --data decision=allow --data "level=$LEVEL"
	[ "$o_status" = "303" ] || fail "approval returned $o_status, expected 303"
	case "$o_location" in "$CALLBACK?code="*"&state=smoke$$&iss="*) ;; *) fail "approval redirected to '$o_location'" ;; esac
	CODE=$(printf '%s' "$o_location" | sed -n 's/.*[?&]code=\([^&]*\).*/\1/p')
}
page=$(curl -sS -c "$OJAR" -b "$OJAR" "$AUTHORIZE")
nonce=$(printf '%s' "$page" | sed -n 's/.*name="nonce" value="\([^"]*\)".*/\1/p' | head -n 1)
o_probe "$ISSUER/oauth/authorize" -c "$OJAR" -b "$OJAR" --data-urlencode "nonce=$nonce" --data decision=allow
[ "$o_status" = "412" ] || fail "approval without the requesttoken returned $o_status, expected Nextcloud's CSRF refusal (412)"
authorize_code
echo "ok   consent after the Nextcloud login; refused without the CSRF token; approval returns code, state and iss"
for level in '' none admin; do
	page=$(curl -sS -c "$OJAR" -b "$OJAR" "$AUTHORIZE")
	nonce=$(printf '%s' "$page" | sed -n 's/.*name="nonce" value="\([^"]*\)".*/\1/p' | head -n 1)
	token=$(printf '%s' "$page" | sed -n 's/.*name="requesttoken" value="\([^"]*\)".*/\1/p' | head -n 1)
	o_probe "$ISSUER/oauth/authorize" -c "$OJAR" -b "$OJAR" --data-urlencode "nonce=$nonce" --data-urlencode "requesttoken=$token" --data decision=allow --data "level=$level"
	[ "$o_status" = "400" ] && [ -z "$o_location" ] || fail "approval with the level '$level' returned $o_status '$o_location', expected 400 and no redirect"
done
echo "ok   the consent page preselects read; an approval without a valid level is refused"

token_request --data grant_type=authorization_code --data-urlencode "code=$CODE" --data-urlencode "client_id=$CLIENT_ID" \
	--data-urlencode "redirect_uri=$CALLBACK" --data-urlencode "code_verifier=wrong-$VERIFIER"
[ "$o_status" = "400" ] && printf '%s' "$o_body" | jq -e '.error == "invalid_grant"' >/dev/null || fail "wrong verifier: $o_status $o_body"
authorize_code
exchange() {
	token_request --data grant_type=authorization_code --data-urlencode "code=$CODE" --data-urlencode "client_id=$CLIENT_ID" \
		--data-urlencode "redirect_uri=$CALLBACK" --data-urlencode "code_verifier=$VERIFIER"
}
exchange
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.token_type == "Bearer" and .expires_in == 3600 and .scope == "mcp"' >/dev/null \
	|| fail "code exchange: $o_status $o_body"
ACCESS=$(printf '%s' "$o_body" | jq -r '.access_token')
REFRESH=$(printf '%s' "$o_body" | jq -r '.refresh_token')
exchange
[ "$o_status" = "400" ] && printf '%s' "$o_body" | jq -e '.error == "invalid_grant"' >/dev/null || fail "a reused code: $o_status $o_body"
echo "ok   code exchange with PKCE; a wrong verifier and a reused code are refused"

mcp_bearer "$ACCESS" tools/list
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '[.result.tools[].name] | index("files_read") != null' >/dev/null \
	|| fail "tools/list with the access token: $o_status $o_body"
status=$(curl -sS -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $ACCESS" -X PROPFIND "$NC_URL/remote.php/dav/files/$NC_USER/")
[ "$status" = "401" ] || fail "the access token at WebDAV returned $status, expected 401"
mcp_bearer "nope-$$" ping
[ "$o_status" = "401" ] && [ "$o_challenge" = "Bearer resource_metadata=\"$PRM\", error=\"invalid_token\"" ] || fail "unknown token: $o_status '$o_challenge'"
echo "ok   the access token signs in at the endpoint only; an unknown token gets 401 invalid_token"
# Every provider works for a user signed in with a token, not only with an app password: some
# apps' services take the user from the session, which a token sign-in does not set.
# bearer_tool <token> <id> <tool> <args>: sets o_status and o_body.
bearer_tool() {
	o_probe "$ENDPOINT" -H 'Content-Type: application/json' -H 'Accept: application/json' -H "Authorization: Bearer $1" \
		--data "{\"jsonrpc\":\"2.0\",\"id\":$2,\"method\":\"tools/call\",\"params\":{\"name\":\"$3\",\"arguments\":$4}}"
}
for call in 'files_list {"path":"/"}' 'files_search {"name":"chorus"}' 'files_trashbin_list {}' \
	"files_versions_list {\"path\":\"$VERSIONS_FILE\"}" 'calendar_list_calendars {}' \
	'contacts_list_address_books {}' 'notes_list {}' 'deck_list_boards {}' 'spreed_list_conversations {}' \
	'news_list_feeds {}' 'whiteboard_list {}' 'collectives_list_collectives {}' 'tables_list_tables {}' 'files_sharing_list_shares {}' \
	'systemtags_list_tags {}' 'chorus_search {"query":"chorus"}'; do
	name=${call%% *}
	bearer_tool "$ACCESS" 70 "$name" "${call#* }"
	[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.result and (.result.isError | not)' >/dev/null \
		|| fail "$name with an OAuth token: $o_status $o_body"
done
echo "ok   one tool of every provider works with an OAuth token"

# --- Tool call log (spec: tool-call-log) -----------------------------------------------------------
CALLS_API="$NC_URL/ocs/v2.php/apps/chorus/api/v1/tool-calls"
# calls_api <user> <password> [<query>]: sets o_status and o_body.
calls_api() { o_probe "$CALLS_API${3:+?$3}" -u "$1:$2" -H 'OCS-APIRequest: true' -H 'Accept: application/json'; }
calls_api "$NC_USER" "$NC_PASSWORD" limit=16
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e --arg n "Chorus smoke $$" --arg f "$VERSIONS_FILE" \
	'.ocs.data.items | length == 16 and all(.[]; .clientKind == "oauth" and .clientName == $n and .outcome == "ok" and .time > 0)
		and ([.[].tool] | unique | length == 16)
		and (map(select(.tool == "files_versions_list")) | .[0].target == {"path": $f})
		and (map(select(.tool == "chorus_search")) | length == 1 and .[0].target == null)' >/dev/null \
	|| fail "the 16 calls just made are not logged once each with their client: $o_status $o_body"
echo "ok   every call is logged once, with its client and target; a search has no target"

# A marker in everything a user could write or look for, and in a tool name the client made up.
MARK="logmark$$"
CALLS_LAST=$(printf '%s' "$o_body" | jq -r '.ocs.data.items[0].id')
LOG_NOTE=$(tool 80 notes_create "{\"title\":\"$MARK title\",\"content\":\"$MARK content\",\"category\":\"$MARK\"}" | jq -r '.structuredContent.id // empty')
[ -n "$LOG_NOTE" ] || fail "could not create a note for the log"
tool 81 chorus_search "{\"query\":\"$MARK\"}" >/dev/null
tool 82 files_search "{\"name\":\"$MARK\"}" >/dev/null
tool 83 spreed_send_message "{\"token\":\"$FIND_ROOM\",\"message\":\"$MARK\"}" >/dev/null
tool 84 notes_read "{\"id\":\"$MARK\"}" >/dev/null
rpc 85 tools/call "{\"name\":\"$MARK\",\"arguments\":{\"path\":\"$MARK\"}}" | jq -e --arg m "$MARK" '.error.message == "Unknown tool: " + $m' >/dev/null || fail "the refusal of an unknown tool"
tool 86 notes_delete "{\"id\":$LOG_NOTE}" >/dev/null
calls_api "$NC_USER" "$NC_PASSWORD" limit=7
printf '%s' "$o_body" | jq -e --argjson n "$LOG_NOTE" --argjson last "$CALLS_LAST" '.ocs.data.items | all(.[]; .clientKind == "password" and .id > $last)
	and (map([.tool, .target, .outcome]) | reverse) == [["notes_create", null, "ok"], ["chorus_search", null, "ok"], ["files_search", null, "ok"],
		["spreed_send_message", null, "ok"], ["notes_read", null, "invalid"], ["(unknown)", null, "unknown"], ["notes_delete", {"id": $n}, "ok"]]' >/dev/null \
	|| fail "the log of calls with content: $o_body"
# Page through all of the user's entries.
CALLS_PAGES=0
CALLS_SEEN=0
CALLS_NEXT=0
while [ "$CALLS_NEXT" != null ] && [ "$CALLS_PAGES" -lt 100 ]; do
	calls_api "$NC_USER" "$NC_PASSWORD" "limit=100&before=$CALLS_NEXT"
	[ "$o_status" = "200" ] || fail "a page of the log returned $o_status: $o_body"
	case "$o_body" in *"$MARK"*) fail "the log holds content: $o_body" ;; esac
	CALLS_SEEN=$((CALLS_SEEN + $(printf '%s' "$o_body" | jq '.ocs.data.items | length')))
	CALLS_NEXT=$(printf '%s' "$o_body" | jq -r '.ocs.data.next')
	CALLS_PAGES=$((CALLS_PAGES + 1))
done
[ "$CALLS_PAGES" -gt 1 ] && [ "$CALLS_SEEN" -gt 100 ] || fail "the log has $CALLS_SEEN entries on $CALLS_PAGES pages, expected more"
echo "ok   titles, content, messages, search terms, invalid arguments and unknown names are nowhere in $CALLS_SEEN entries"

# An app password, named after the client that asks for it.
o_probe "$NC_URL/ocs/v2.php/core/getapppassword" -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" -A "Smoke laptop $$" -H 'OCS-APIRequest: true' -H 'Accept: application/json'
LOG_APP_PASSWORD=$(printf '%s' "$o_body" | jq -r '.ocs.data.apppassword // empty')
[ -n "$LOG_APP_PASSWORD" ] || fail "no app password for $SMOKE_USER: $o_status $o_body"
o_probe "$ENDPOINT" -u "$SMOKE_USER:$LOG_APP_PASSWORD" -H 'Content-Type: application/json' -H 'Accept: application/json' \
	--data "{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"tools/call\",\"params\":{\"name\":\"files_write\",\"arguments\":{\"path\":\"/$MARK.md\",\"content\":\"$MARK\"}}}"
printf '%s' "$o_body" | jq -e '.error.message == "Unknown tool: files_write"' >/dev/null || fail "files_write above the grant must look unknown: $o_status $o_body"
calls_api "$SMOKE_USER" "$SMOKE_USER_PASSWORD" limit=100
printf '%s' "$o_body" | jq -e --arg n "Smoke laptop $$" '.ocs.data.items[0] | [.clientKind, .clientName, .tool, .target, .outcome] == ["app_password", $n, "files_write", null, "refused"]' >/dev/null \
	|| fail "a refused call with an app password is not logged as one: $o_body"
printf '%s' "$o_body" | jq -e --arg n "Chorus smoke $$" --argjson last "$CALLS_LAST" 'all(.ocs.data.items[]; .clientName != $n and .id != $last)' >/dev/null || fail "another user sees the admin's calls: $o_body"
echo "ok   a refused call is logged with the app password's name; another user sees none of the admin's calls"

calls_api "$SMOKE_USER" "$LOG_APP_PASSWORD"
[ "$o_status" = "403" ] && printf '%s' "$o_body" | jq -e '.ocs.data | length == 0' >/dev/null || fail "an app password reads the log: $o_status $o_body"
o_probe "$CALLS_API" -H "Authorization: Bearer $LOG_APP_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json'
[ "$o_status" = "403" ] || fail "an app password sent as Bearer reads the log: $o_status $o_body"
o_probe "$CALLS_API" -H "Authorization: Bearer $ACCESS" -H 'OCS-APIRequest: true' -H 'Accept: application/json'
[ "$o_status" = "401" ] || fail "a Chorus token at the log returned $o_status, expected 401"
o_probe "$CALLS_API" -u "$NC_USER:$NC_PASSWORD" -X DELETE -H 'OCS-APIRequest: true' -H 'Accept: application/json'
[ "$o_status" = "405" ] || [ "$o_status" = "404" ] || fail "DELETE on the log returned $o_status, expected no such route"
echo "ok   neither an app password nor a Chorus token reads the log, and there is no way to delete entries"

# The daily job runs its queries, and leaves entries of today alone.
LOG_JOB=$(occ background-job:list --class='OCA\Chorus\BackgroundJob\ToolCallCleanup' --output=json | jq -r '.[0].id // empty')
[ -n "$LOG_JOB" ] || fail "the daily cleanup of the log is not registered"
occ background-job:execute "$LOG_JOB" --force-execute >/dev/null || fail "the daily cleanup of the log failed"
calls_api "$NC_USER" "$NC_PASSWORD" limit=1
printf '%s' "$o_body" | jq -e --argjson last "$CALLS_LAST" '.ocs.data.items[0].id > $last' >/dev/null || fail "the daily cleanup deleted entries of today: $o_body"
LIMITS_JOB=$(occ background-job:list --class='OCA\Chorus\BackgroundJob\ToolCallLimits' --output=json | jq -r '.[0].id // empty')
[ -n "$LIMITS_JOB" ] || fail "the hourly limits of the log are not registered"
occ background-job:execute "$LIMITS_JOB" --force-execute >/dev/null || fail "the hourly limits of the log failed"
CALLS_NEWEST=$(printf '%s' "$o_body" | jq '.ocs.data.items[0].id')
calls_api "$NC_USER" "$NC_PASSWORD" limit=1
printf '%s' "$o_body" | jq -e --argjson newest "$CALLS_NEWEST" '.ocs.data.items[0].id == $newest' >/dev/null || fail "the hourly limits deleted a client's newest entry: $o_body"
echo "ok   the daily cleanup and the hourly limits run"
# --- end of tool call log ----------------------------------------------------------------------------
# Tables checks a delete through a view for the user its services were built with, not the one named.
bearer_tool "$ACCESS" 71 tables_delete_row "{\"viewId\":$VIEW_ID,\"rowId\":$T_ROW}"
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e --argjson r "$T_ROW" '.result.structuredContent.deleted == $r' >/dev/null \
	|| fail "tables_delete_row through a view with an OAuth token: $o_status $o_body"
echo "ok   tables_delete_row through a view works with an OAuth token"
# Nextcloud loads an app limited to a group before the token's user is known, search providers too.
if [ "$(occ config:app:get deck enabled)" = "yes" ]; then
	DECK_LIMITED=1
	occ app:enable deck --groups "$SHARE_GROUP" >/dev/null || fail "occ app:enable deck --groups"
	# OC\AppConfig::loadConfig() keeps app config, with each app's "enabled" value, for 3 s in the web
	# server's APCu (LOCAL_CACHE_TTL), which occ cannot clear. Until then every tool still sees Deck, on
	# Nextcloud 34 and 35 alike; without the wait, the check passes or fails by timing.
	sleep 4
	bearer_tool "$ACCESS" 71 chorus_search "{\"query\":\"$FIND\"}"
	printf '%s' "$o_body" | jq -e '.result.structuredContent.searched | (index("files") != null) and (index("deck") == null)' >/dev/null \
		|| fail "chorus_search with an OAuth token must not search an app the user does not have: $o_body"
	occ app:enable deck >/dev/null || fail "occ app:enable deck"
	sleep 4
	DECK_LIMITED=
	echo "ok   chorus_search with an OAuth token leaves out an app limited to another group"
fi

token_request --data grant_type=refresh_token --data-urlencode "refresh_token=$REFRESH" --data-urlencode "client_id=$CLIENT_ID"
[ "$o_status" = "200" ] || fail "refresh: $o_status $o_body"
ACCESS2=$(printf '%s' "$o_body" | jq -r '.access_token')
mcp_bearer "$ACCESS2" ping
[ "$o_status" = "200" ] || fail "ping with the refreshed token returned $o_status"
token_request --data grant_type=refresh_token --data-urlencode "refresh_token=$REFRESH" --data-urlencode "client_id=$CLIENT_ID"
[ "$o_status" = "400" ] && printf '%s' "$o_body" | jq -e '.error == "invalid_grant"' >/dev/null || fail "a reused refresh token: $o_status $o_body"
mcp_bearer "$ACCESS2" ping
[ "$o_status" = "401" ] || fail "after refresh token reuse, the grant's access token still works ($o_status)"
echo "ok   refresh rotates; a reused refresh token ends the grant"

# Spec: oauth, "Token lifecycle" and "Tokens only for enabled users": a password reset and a
# disable end the user's tokens, and re-enabling the user does not bring them back.
SJAR=$(mktemp)
# smoke_user_tokens: signs the second user in with the browser, approves the client and exchanges
# the code; sets S_ACCESS and S_REFRESH.
smoke_user_tokens() {
	: >"$SJAR"
	token=$(curl -sS -c "$SJAR" -b "$SJAR" "$NC_URL/login" | sed -n 's/.*data-requesttoken="\([^"]*\)".*/\1/p' | head -n 1)
	status=$(curl -sS -o /dev/null -w '%{http_code}' -c "$SJAR" -b "$SJAR" -H "Origin: $NC_URL" \
		--data-urlencode "user=$SMOKE_USER" --data-urlencode "password=$SMOKE_USER_PASSWORD" --data-urlencode "requesttoken=$token" "$NC_URL/login")
	[ "$status" = "303" ] || fail "browser sign-in of $SMOKE_USER returned $status, expected 303"
	admin_jar=$OJAR
	OJAR=$SJAR
	authorize_code
	OJAR=$admin_jar
	exchange
	[ "$o_status" = "200" ] || fail "code exchange for $SMOKE_USER: $o_status $o_body"
	S_ACCESS=$(printf '%s' "$o_body" | jq -r '.access_token')
	S_REFRESH=$(printf '%s' "$o_body" | jq -r '.refresh_token')
	mcp_bearer "$S_ACCESS" ping
	[ "$o_status" = "200" ] || fail "ping with a token of $SMOKE_USER returned $o_status"
}
# smoke_user_tokens_ended <why>: the access token gets 401 and the refresh token invalid_grant.
smoke_user_tokens_ended() {
	mcp_bearer "$S_ACCESS" ping
	[ "$o_status" = "401" ] || fail "after $1, the access token got $o_status, expected 401"
	token_request --data grant_type=refresh_token --data-urlencode "refresh_token=$S_REFRESH" --data-urlencode "client_id=$CLIENT_ID"
	[ "$o_status" = "400" ] && printf '%s' "$o_body" | jq -e '.error == "invalid_grant"' >/dev/null \
		|| fail "after $1, the refresh token got $o_status $o_body, expected 400 invalid_grant"
}
smoke_user_tokens
SMOKE_USER_PASSWORD="Smoke-$$-$(date +%s)-reset-Kp3z"
api_admin -X PUT --data key=password --data-urlencode "value=$SMOKE_USER_PASSWORD" "$NC_URL/ocs/v2.php/cloud/users/$SMOKE_USER"
[ "$api_status" = "200" ] || fail "admin password reset of $SMOKE_USER returned $api_status: $api_body"
smoke_user_tokens_ended "a password reset"
smoke_user_tokens
occ user:disable "$SMOKE_USER" >/dev/null || fail "occ user:disable"
smoke_user_tokens_ended "a disable"
occ user:enable "$SMOKE_USER" >/dev/null || fail "occ user:enable"
smoke_user_tokens_ended "a disable and enable"
smoke_user_tokens
echo "ok   a password reset and a disable end the user's tokens; re-enabling does not bring them back"
# The user's own clients, as the personal settings page lists and revokes them (spec: oauth).
CLIENTS_API="$NC_URL/ocs/v2.php/apps/chorus/api/v1/oauth/clients"
# clients_api <user> <password> <method> [<grant id>]: sets o_status and o_body.
clients_api() { o_probe "$CLIENTS_API${4:+/$4}" -u "$1:$2" -X "$3" -H 'OCS-APIRequest: true' -H 'Accept: application/json'; }
authorize_code
exchange
ACCESS4=$(printf '%s' "$o_body" | jq -r '.access_token')
REFRESH4=$(printf '%s' "$o_body" | jq -r '.refresh_token')
clients_api "$NC_USER" "$NC_PASSWORD" GET
[ "$o_status" = "200" ] || fail "listing own MCP clients returned $o_status: $o_body"
GRANT=$(printf '%s' "$o_body" | jq -r --arg n "Chorus smoke $$" '[.ocs.data[] | select(.clientName == $n)] | if length == 1 then .[0].grantId else empty end')
[ -n "$GRANT" ] || fail "the new client is not listed once: $o_body"
printf '%s' "$o_body" | jq -e --arg g "$GRANT" --argjson now "$(date +%s)" \
	'.ocs.data[] | select(.grantId == $g) | .expires > $now + 29 * 86400 and .expires <= $now + 30 * 86400 + 60' >/dev/null \
	|| fail "the client's expiry is not 30 days out: $o_body"
clients_api "$SMOKE_USER" "$SMOKE_USER_PASSWORD" GET
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e --arg g "$GRANT" '[.ocs.data[] | select(.grantId == $g)] == []' >/dev/null \
	|| fail "another user sees the admin's client: $o_status $o_body"
clients_api "$SMOKE_USER" "$SMOKE_USER_PASSWORD" DELETE "$GRANT"
foreign="$o_status $(printf '%s' "$o_body" | jq -c '.ocs.meta.message')"
clients_api "$SMOKE_USER" "$SMOKE_USER_PASSWORD" DELETE "nope$$"
unknown="$o_status $(printf '%s' "$o_body" | jq -c '.ocs.meta.message')"
[ "$foreign" = '404 "No such MCP client"' ] && [ "$unknown" = "$foreign" ] \
	|| fail "revoking another user's client gave '$foreign', an unknown one '$unknown'; expected the same 404"
mcp_bearer "$ACCESS4" ping
[ "$o_status" = "200" ] || fail "another user's revoke attempt ended the token ($o_status)"
clients_api "$NC_USER" "$NC_PASSWORD" DELETE "$GRANT"
[ "$o_status" = "200" ] || fail "revoking own MCP client returned $o_status: $o_body"
mcp_bearer "$ACCESS4" ping
[ "$o_status" = "401" ] || fail "a revoked client's access token still works ($o_status)"
token_request --data grant_type=refresh_token --data-urlencode "refresh_token=$REFRESH4" --data-urlencode "client_id=$CLIENT_ID"
[ "$o_status" = "400" ] && printf '%s' "$o_body" | jq -e '.error == "invalid_grant"' >/dev/null || fail "a revoked client's refresh token: $o_status $o_body"
clients_api "$NC_USER" "$NC_PASSWORD" GET
printf '%s' "$o_body" | jq -e --arg g "$GRANT" '[.ocs.data[] | select(.grantId == $g)] == []' >/dev/null || fail "a revoked client is still listed: $o_body"
echo "ok   users list and revoke their own MCP clients; another user's grant id gets the same 404 as an unknown one"

# Spec: oauth, "Cap on a client" and "Change own client's level"; grants, "Client caps narrow grants".
# set_level <user> <password> <grant id> <level>: sets o_status and o_body.
set_level() { o_probe "$CLIENTS_API/$3" -u "$1:$2" -X PUT -H 'OCS-APIRequest: true' -H 'Accept: application/json' --data-urlencode "level=$4"; }
CAP_WRITE="{\"path\":\"/$FILE\",\"content\":\"capped\"}"
# expect_capped <token> <why>: only read-only tools are listed, and calling files_write is refused.
expect_capped() {
	mcp_bearer "$1" tools/list
	printf '%s' "$o_body" | jq -e '([.result.tools[].name] | index("files_read") != null) and all(.result.tools[]; .annotations.readOnlyHint == true)' >/dev/null \
		|| fail "$2: tools/list is not capped at read: $o_status $o_body"
	bearer_tool "$1" 71 files_write "$CAP_WRITE"
	printf '%s' "$o_body" | jq -e '.error.message == "Unknown tool: files_write"' >/dev/null || fail "$2: files_write was not refused: $o_status $o_body"
}
# expect_writes <token> <why>: files_write is listed and runs.
expect_writes() {
	mcp_bearer "$1" tools/list
	printf '%s' "$o_body" | jq -e '[.result.tools[].name] | index("files_write") != null' >/dev/null || fail "$2: files_write is not listed: $o_status $o_body"
	bearer_tool "$1" 72 files_write "$CAP_WRITE"
	[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.result and (.result.isError | not)' >/dev/null || fail "$2: files_write failed: $o_status $o_body"
}
# cap_tokens: reads CAP_ACCESS and CAP_REFRESH from a token response.
cap_tokens() {
	[ "$o_status" = "200" ] || fail "token request of a capped client: $o_status $o_body"
	CAP_ACCESS=$(printf '%s' "$o_body" | jq -r '.access_token')
	CAP_REFRESH=$(printf '%s' "$o_body" | jq -r '.refresh_token')
}
cap_refresh() {
	token_request --data grant_type=refresh_token --data-urlencode "refresh_token=$CAP_REFRESH" --data-urlencode "client_id=$CLIENT_ID"
	cap_tokens
}
occ chorus:grant:set files delete --user="$NC_USER" >/dev/null || fail "granting delete on files to $NC_USER"
LEVEL=read
authorize_code
LEVEL=delete
exchange
cap_tokens
expect_capped "$CAP_ACCESS" "a client capped at read"
cap_refresh
expect_capped "$CAP_ACCESS" "a client capped at read, after a refresh"
# The admin's browser session next to the token does not lift the cap, nor stand in for a dead token.
o_probe "$ENDPOINT" -b "$OJAR" -H 'Content-Type: application/json' -H 'Accept: application/json' -H "Authorization: Bearer $CAP_ACCESS" \
	--data '{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{}}'
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e 'all(.result.tools[]; .annotations.readOnlyHint == true)' >/dev/null \
	|| fail "a browser session lifts the client's cap: $o_status $o_body"
o_probe "$ENDPOINT" -b "$OJAR" -H 'Content-Type: application/json' -H 'Accept: application/json' -H "Authorization: Bearer $ACCESS4" --data "$EP_PING"
[ "$o_status" = "401" ] || fail "a browser session stands in for a revoked token ($o_status)"
rpc 73 tools/list '{}' | jq -e '[.result.tools[].name] | index("files_write") != null' >/dev/null || fail "an app-password sign-in lost files_write"
echo "ok   a client capped at read neither lists nor runs files_write for a user with delete, also after a refresh"

clients_api "$NC_USER" "$NC_PASSWORD" GET
CAP_GRANT=$(printf '%s' "$o_body" | jq -r --arg n "Chorus smoke $$" '[.ocs.data[] | select(.clientName == $n and .maxLevel == "read")] | if length == 1 then .[0].grantId else empty end')
[ -n "$CAP_GRANT" ] || fail "the capped client is not listed once with maxLevel read: $o_body"
# The client cannot lift its own cap: its token opens the MCP endpoint only.
for probe in "GET $CLIENTS_API" "PUT $CLIENTS_API/$CAP_GRANT" "DELETE $CLIENTS_API/$CAP_GRANT"; do
	o_probe "${probe#* }" -X "${probe%% *}" -H "Authorization: Bearer $CAP_ACCESS" -H 'OCS-APIRequest: true' -H 'Accept: application/json' --data level=delete
	[ "$o_status" = "401" ] || fail "the settings API answered a Chorus token's ${probe%% *} with $o_status: $o_body"
done
set_level "$SMOKE_USER" "$SMOKE_USER_PASSWORD" "$CAP_GRANT" delete
[ "$o_status" = "404" ] && printf '%s' "$o_body" | jq -e '.ocs.meta.message == "No such MCP client"' >/dev/null || fail "another user's level change: $o_status $o_body"
for level in none admin; do
	set_level "$NC_USER" "$NC_PASSWORD" "$CAP_GRANT" "$level"
	[ "$o_status" = "400" ] || fail "setting the level '$level' returned $o_status: $o_body"
done
expect_capped "$CAP_ACCESS" "after refused level changes"
echo "ok   the settings API refuses the client's own token, another user and a level that is not a choice"

set_level "$NC_USER" "$NC_PASSWORD" "$CAP_GRANT" delete
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.ocs.data.maxLevel == "delete"' >/dev/null || fail "raising the level: $o_status $o_body"
expect_writes "$CAP_ACCESS" "after raising the level"
cap_refresh
expect_writes "$CAP_ACCESS" "after raising the level and a refresh"
bearer_tool "$CAP_ACCESS" 75 files_delete "{\"path\":\"/$FILE\"}"
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.result and (.result.isError | not)' >/dev/null || fail "files_delete at level delete: $o_status $o_body"
set_level "$NC_USER" "$NC_PASSWORD" "$CAP_GRANT" read
[ "$o_status" = "200" ] || fail "lowering the level: $o_status $o_body"
expect_capped "$CAP_ACCESS" "after lowering the level"
cap_refresh
expect_capped "$CAP_ACCESS" "after lowering the level and a refresh"
clients_api "$NC_USER" "$NC_PASSWORD" DELETE "$CAP_GRANT"
[ "$o_status" = "200" ] || fail "revoking the capped client returned $o_status: $o_body"
echo "ok   raising and lowering a client's level takes effect at once and survives a refresh"

# Spec: oauth, "Only the user approves a client" and "Only the user changes OAuth clients and settings";
# grants, "Only the user changes grants". An app password is what a program holds, not what a person
# proves, so it approves no client and changes nothing, not even where Nextcloud skips its password
# confirmation. The same goes for a one-time login token.
LEVEL=read
authorize_code
exchange
cap_tokens
clients_api "$NC_USER" "$NC_PASSWORD" GET
CAP_GRANT=$(printf '%s' "$o_body" | jq -r --arg n "Chorus smoke $$" '[.ocs.data[] | select(.clientName == $n and .maxLevel == "read")] | if length == 1 then .[0].grantId else empty end')
[ -n "$CAP_GRANT" ] || fail "the client for the app password checks is not listed once: $o_body"
PJAR=$(mktemp)
# expect_page_refusal <what>: the last answer is the error page that names the app password.
expect_page_refusal() {
	[ "$o_status" = "400" ] && [ -z "$o_location" ] && printf '%s' "$o_body" | grep -q 'uses an app password' \
		|| fail "$1 returned $o_status '$o_location', expected the error page about app passwords (400)"
}
# program_approval <who> <curl auth args...>: a program with a cookie jar of its own opens the
# authorization request and approves it at delete, with whatever the page gave it.
program_approval() {
	who=$1
	shift
	: >"$PJAR"
	o_probe "$AUTHORIZE" -c "$PJAR" -b "$PJAR" "$@"
	first="$o_status $o_location"
	page=$o_body
	nonce=$(printf '%s' "$page" | sed -n 's/.*name="nonce" value="\([^"]*\)".*/\1/p' | head -n 1)
	token=$(printf '%s' "$page" | sed -n 's/.*data-requesttoken="\([^"]*\)".*/\1/p' | head -n 1)
	o_probe "$ISSUER/oauth/authorize" -c "$PJAR" -b "$PJAR" "$@" --data-urlencode "nonce=$nonce" --data-urlencode "requesttoken=$token" --data decision=allow --data level=delete
	case "$o_location" in *[?\&]code=*) fail "$who approved an OAuth client for itself at delete ($first, then $o_status)" ;; esac
}
for scheme in Basic Bearer; do
	if [ "$scheme" = Basic ]; then set -- -u "$NC_USER:$APP_PASSWORD"; else set -- -H "Authorization: Bearer $APP_PASSWORD"; fi
	program_approval "a program with an app password ($scheme)" "$@"
	expect_page_refusal "an approval with an app password ($scheme)"
	[ -n "$token" ] && [ -z "$nonce" ] || fail "the refusal page must hold no nonce, got '$nonce' (requesttoken '$token')"
	o_probe "$AUTHORIZE" -c "$PJAR" -b "$PJAR" "$@"
	expect_page_refusal "an authorization request with an app password ($scheme)"
	# The cookie of that sign-in alone is still the program's session.
	o_probe "$AUTHORIZE" -c "$PJAR" -b "$PJAR"
	expect_page_refusal "an authorization request with only the cookie of an app password sign-in ($scheme)"
done
# one_time_token: sets ONE_TIME to a login token of Nextcloud's QR code, which signs in for one request.
one_time_token() {
	o_probe "$NC_URL/index.php/csrftoken" -c "$OJAR" -b "$OJAR"
	token=$(printf '%s' "$o_body" | jq -r '.token')
	o_probe "$NC_URL/index.php/settings/personal/authtokens" -c "$OJAR" -b "$OJAR" -u "$NC_USER:$NC_PASSWORD" -H "requesttoken: $token" --data qrcodeLogin=true --data "name=Chorus smoke $$"
	ONE_TIME=$(printf '%s' "$o_body" | jq -r '.token // empty')
	[ -n "$ONE_TIME" ] || fail "creating a one-time login token: $o_status $o_body"
}
one_time_token
o_probe "$AUTHORIZE" -H "Authorization: Bearer $ONE_TIME"
expect_page_refusal "an authorization request with a one-time login token"
# A sign-in app's own Bearer token opens a session like a browser's, so the header alone must refuse.
cp "$OJAR" "$PJAR"
o_probe "$AUTHORIZE" -b "$PJAR" -H "Authorization: Bearer nope-$$"
expect_page_refusal "an authorization request with a login session and a Bearer token"
program_approval "a client with a Chorus token" -H "Authorization: Bearer $CAP_ACCESS"
case "$first" in "303 $NC_URL"*/login\?*) ;; *) fail "an authorization request with a Chorus token returned '$first', expected the login page" ;; esac
rm -f "$PJAR"
authorize_code
LEVEL=delete
echo "ok   an app password (Basic, Bearer or its cookie), a one-time login token and a Chorus token approve no OAuth client; a browser session does"

# app_password_writes: every write API of Chorus, each asking for a change that would show.
app_password_writes() {
	for scheme in Basic Bearer; do
		if [ "$scheme" = Basic ]; then set -- -u "$NC_USER:$APP_PASSWORD"; else set -- -H "Authorization: Bearer $APP_PASSWORD"; fi
		app_password_write "$@" -X PUT --data level=delete "$CLIENTS_API/$CAP_GRANT"
		app_password_write "$@" -X DELETE "$CLIENTS_API/$CAP_GRANT"
		app_password_write "$@" --data app=systemtags --data level=delete --data default=true "$API"
		app_password_write "$@" -X DELETE "$API?app=files&user=$NC_USER"
		app_password_write "$@" --data "level=$fallback_other" "$FALLBACK_API"
		app_password_write "$@" --data enabled=false --data registration=false "$OAUTH_API"
	done
}
app_password_write() {
	api "$@"
	[ "$api_status" = "403" ] && printf '%s' "$api_body" | jq -e '(.message // .ocs.meta.message) == "Password confirmation is required"' >/dev/null \
		|| fail "a write with an app password ($scheme, $confirmation) returned $api_status, expected 403: $api_body [$(printf '%s ' "$@" | sed "s/$APP_PASSWORD/***/g; s/$ONE_TIME/***/g")]"
}
# chorus_state: everything those writes could change.
chorus_state() {
	occ chorus:grant:list --output=json
	occ chorus:grant:fallback
	api_admin "$OAUTH_API" && printf '%s\n' "$api_body" | jq -c '.ocs.data'
	api_admin "$CLIENTS_API" && printf '%s\n' "$api_body" | jq -c '.ocs.data'
}
fallback_other=none; [ "$(occ chorus:grant:fallback)" != none ] || fallback_other=read
state_before=$(chorus_state)
confirmation="password confirmation on"
app_password_writes
# Nextcloud skips the confirmation for addresses in this list, and for some sign-in backends.
[ -n "$(occ config:system:get allowed_no_password_confirmation_ranges 2>/dev/null || true)" ] || CONFIRM_UNSET=1
CONFIRM_RANGES=1
occ config:system:set allowed_no_password_confirmation_ranges 990 --value=0.0.0.0/0 >/dev/null || fail "setting the ranges without password confirmation"
occ config:system:set allowed_no_password_confirmation_ranges 991 --value=::/0 >/dev/null || fail "setting the ranges without password confirmation"
# One of Nextcloud's own writes shows when the web server reads the new config (up to 60 s, opcache).
tries=0
until api -u "$NC_USER:$APP_PASSWORD" --data value=1 "$NC_URL/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/chorus/smoke_confirmation" && [ "$api_status" = "200" ]; do
	tries=$((tries + 1))
	[ "$tries" -le 45 ] || fail "Nextcloud still asks for a password confirmation ($api_status)"
	sleep 2
done
occ config:app:delete chorus smoke_confirmation >/dev/null
confirmation="password confirmation skipped"
app_password_writes
scheme="Bearer, one-time login token"
one_time_token
app_password_write -H "Authorization: Bearer $ONE_TIME" --data "level=$fallback_other" "$FALLBACK_API"
scheme="Bearer, next to a login session"
app_password_write -b "$OJAR" -H "Authorization: Bearer nope-$$" --data "level=$fallback_other" "$FALLBACK_API"
[ "$(chorus_state)" = "$state_before" ] || fail "a refused write changed something"
for url in "$CLIENTS_API" "$NC_URL/ocs/v2.php/apps/chorus/api/v1/app-clients"; do
	api -u "$NC_USER:$APP_PASSWORD" "$url"
	[ "$api_status" = "403" ] && printf '%s' "$api_body" | jq -e --arg g "$CAP_GRANT" '[.. | strings | select(. == $g)] == []' >/dev/null \
		|| fail "listing own clients with an app password at $url: $api_status $api_body"
done
for url in "$API" "$FALLBACK_API" "$OAUTH_API"; do
	api -u "$NC_USER:$APP_PASSWORD" "$url"
	[ "$api_status" = "200" ] || fail "reading $url with an app password returned $api_status, expected 200"
done
clients_api "$NC_USER" "$NC_PASSWORD" DELETE "$CAP_GRANT"
[ "$o_status" = "200" ] || fail "revoking a client with the login password returned $o_status: $o_body"
restore_confirmation
echo "ok   every write API refuses an app password and a one-time login token (403), also where Nextcloud skips the password confirmation; so do the lists of clients, other reads work"

# --- App password limits (spec: app-clients) -------------------------------------------------
APP_CLIENTS_API="$NC_URL/ocs/v2.php/apps/chorus/api/v1/app-clients"
AC_NAME="Chorus smoke app $$"
AC_JAR=$(mktemp)
# core_api <method> <path> <curl args...>: Nextcloud's own API; sets o_status and o_body.
core_api() {
	core_method=$1
	core_path=$2
	shift 2
	o_probe "$NC_URL/ocs/v2.php/core/$core_path" -X "$core_method" -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$@"
}
# app_client: prints the entry of this run's app password in the admin's list, nothing if it is not there once.
app_client() {
	o_probe "$APP_CLIENTS_API" -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json'
	[ "$o_status" = "200" ] || fail "listing own app-password clients returned $o_status: $o_body"
	printf '%s' "$o_body" | jq -c --arg n "$AC_NAME" '[.ocs.data[] | select(.name == $n)] | if length == 1 then .[0] else empty end'
}
# set_app_level <level> <curl args...>: sets o_status and o_body.
set_app_level() {
	app_level=$1
	shift
	o_probe "$APP_CLIENTS_API/$AC_ID" -X PUT -H 'OCS-APIRequest: true' -H 'Accept: application/json' --data-urlencode "level=$app_level" "$@"
}
# app_tool <tool> <arguments> <curl args...>: calls a tool; app_list <curl args...>: lists the tools.
app_tool() {
	app_call="{\"jsonrpc\":\"2.0\",\"id\":81,\"method\":\"tools/call\",\"params\":{\"name\":\"$1\",\"arguments\":$2}}"
	shift 2
	o_probe "$ENDPOINT" -H 'Content-Type: application/json' -H 'Accept: application/json' --data "$app_call" "$@"
}
app_list() {
	o_probe "$ENDPOINT" -H 'Content-Type: application/json' -H 'Accept: application/json' \
		--data '{"jsonrpc":"2.0","id":80,"method":"tools/list","params":{}}' "$@"
}
# expect_limited <why> <curl args...>: only read-only tools are listed, and calling files_write is refused.
expect_limited() {
	why=$1
	shift
	app_list "$@"
	printf '%s' "$o_body" | jq -e '([.result.tools[].name] | index("files_read") != null) and all(.result.tools[]; .annotations.readOnlyHint == true)' >/dev/null \
		|| fail "$why: tools/list is not limited to reading: $o_status $o_body"
	app_tool files_write "$CAP_WRITE" "$@"
	printf '%s' "$o_body" | jq -e '.error.message == "Unknown tool: files_write"' >/dev/null || fail "$why: files_write was not refused: $o_status $o_body"
}
# expect_unlimited <why> <curl args...>: files_write is listed and runs.
expect_unlimited() {
	why=$1
	shift
	app_list "$@"
	printf '%s' "$o_body" | jq -e '[.result.tools[].name] | index("files_write") != null' >/dev/null || fail "$why: files_write is not listed: $o_status $o_body"
	app_tool files_write "$CAP_WRITE" "$@"
	[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.result and (.result.isError | not)' >/dev/null || fail "$why: files_write failed: $o_status $o_body"
}

# Nextcloud names the app password after the User-Agent that asks for it.
core_api GET getapppassword -u "$NC_USER:$NC_PASSWORD" -A "$AC_NAME"
APP_CLIENT=$(printf '%s' "$o_body" | jq -r '.ocs.data.apppassword')
[ -n "$APP_CLIENT" ] && [ "$APP_CLIENT" != null ] || fail "could not create an app password: $o_status $o_body"
[ -z "$(app_client)" ] || fail "an app password that never signed in to Chorus is listed"
expect_unlimited "a new app password" -u "$NC_USER:$APP_CLIENT"
AC_ID=$(app_client | jq -r --argjson now "$(date +%s)" 'select(.maxLevel == null and .lastUsed > $now - 300 and .lastUsed <= $now + 5) | .tokenId')
[ -n "$AC_ID" ] || fail "the app password is not listed once, without a limit and just used: $o_body"
o_probe "$APP_CLIENTS_API" -u "$SMOKE_USER:$SMOKE_USER_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json'
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e --argjson t "$AC_ID" '[.ocs.data[] | select(.tokenId == $t)] == []' >/dev/null \
	|| fail "another user sees the admin's app password: $o_status $o_body"
# The settings page reads both lists in the user's browser session.
o_probe "$APP_CLIENTS_API" -b "$OJAR" -H 'OCS-APIRequest: true' -H 'Accept: application/json'
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e --argjson t "$AC_ID" 'any(.ocs.data[]; .tokenId == $t)' >/dev/null \
	|| fail "listing own app passwords in a browser session: $o_status $o_body"
o_probe "$CLIENTS_API" -b "$OJAR" -H 'OCS-APIRequest: true' -H 'Accept: application/json'
[ "$o_status" = "200" ] || fail "listing own MCP clients in a browser session: $o_status $o_body"
echo "ok   an app password is listed for its own user once it signed in, without a limit"

set_app_level read -u "$NC_USER:$NC_PASSWORD"
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.ocs.data.maxLevel == "read"' >/dev/null || fail "limiting an app password: $o_status $o_body"
expect_limited "a limited app password, Basic" -u "$NC_USER:$APP_CLIENT"
expect_limited "a limited app password, Bearer" -H "Authorization: Bearer $APP_CLIENT"
expect_limited "a limited app password next to a browser session, Basic" -u "$NC_USER:$APP_CLIENT" -b "$OJAR"
expect_limited "a limited app password next to a browser session, Bearer" -H "Authorization: Bearer $APP_CLIENT" -b "$OJAR"
expect_limited "a limited app password next to a browser session, lower-case bearer" -H "Authorization: bearer $APP_CLIENT" -b "$OJAR"
# A session the app password started keeps its limit, also next to a Chorus token without one of its own.
app_list -u "$NC_USER:$APP_CLIENT" -c "$AC_JAR" -b "$AC_JAR"
authorize_code
exchange
cap_tokens
expect_writes "$CAP_ACCESS" "a client approved at delete"
expect_limited "the session of a limited app password with a Chorus token" -H "Authorization: Bearer $CAP_ACCESS" -b "$AC_JAR"
app_tool chorus_search "{\"query\":\"$FIND\"}" -u "$NC_USER:$APP_CLIENT"
printf '%s' "$o_body" | jq -e '.result.structuredContent.searched | index("files") != null' >/dev/null || fail "chorus_search with a limited app password: $o_status $o_body"
expect_unlimited "the login password" -u "$NC_USER:$NC_PASSWORD"
echo "ok   an app password limited to reading neither lists nor runs files_write, over Basic and Bearer, also next to a browser session or a Chorus token"

set_app_level delete -u "$NC_USER:$APP_CLIENT"
[ "$o_status" = "403" ] || fail "an app password raising its own limit got $o_status, expected 403: $o_body"
set_app_level delete -H "Authorization: Bearer $APP_CLIENT"
[ "$o_status" = "403" ] || fail "an app password raising its own limit as Bearer got $o_status, expected 403: $o_body"
# With the password confirmed, only Chorus's own check is left.
core_api PUT apppassword/confirm -b "$AC_JAR" -c "$AC_JAR" --data-urlencode "password=$NC_PASSWORD"
[ "$o_status" = "200" ] || fail "confirming the password in an app-password session returned $o_status: $o_body"
set_app_level delete -b "$AC_JAR"
[ "$o_status" = "403" ] && printf '%s' "$o_body" | jq -e '.ocs.meta.message == "Password confirmation is required"' >/dev/null \
	|| fail "an app-password session with a confirmed password raising its limit: $o_status $o_body"
set_app_level delete -u "$SMOKE_USER:$SMOKE_USER_PASSWORD"
[ "$o_status" = "404" ] && printf '%s' "$o_body" | jq -e '.ocs.meta.message == "No such app password"' >/dev/null || fail "another user's limit change: $o_status $o_body"
for level in none admin; do
	set_app_level "$level" -u "$NC_USER:$NC_PASSWORD"
	[ "$o_status" = "400" ] || fail "limiting an app password to '$level' returned $o_status: $o_body"
done
core_api POST apppassword/rotate -u "$NC_USER:$APP_CLIENT"
rotated=$(printf '%s' "$o_body" | jq -r '.ocs.data.apppassword')
[ "$o_status" = "200" ] && [ -n "$rotated" ] && [ "$rotated" != null ] || fail "rotating the app password: $o_status $o_body"
old_secret=$APP_CLIENT
APP_CLIENT=$rotated
expect_limited "a rotated app password" -u "$NC_USER:$APP_CLIENT"
# Nextcloud keeps the old secret in the web server's cache for 10 s (PublicKeyTokenProvider's
# TOKEN_CACHE_TTL). While it still signs in, it is limited too.
i=0
while app_list -u "$NC_USER:$old_secret"; [ "$o_status" != "401" ]; do
	printf '%s' "$o_body" | jq -e 'all(.result.tools[]; .annotations.readOnlyHint == true)' >/dev/null \
		|| fail "the old secret of a rotated app password is not limited: $o_status $o_body"
	i=$((i + 1))
	[ "$i" -lt 15 ] || fail "the app password still works long after its rotation ($o_status)"
	sleep 2
done
[ "$(app_client | jq -r '"\(.tokenId) \(.maxLevel)"')" = "$AC_ID read" ] || fail "the limit changed: $o_body"
echo "ok   an app password cannot raise its limit and keeps it when it is rotated; another user and other levels are refused"

set_app_level delete -u "$NC_USER:$NC_PASSWORD"
expect_unlimited "an app password limited to delete" -u "$NC_USER:$APP_CLIENT"
occ chorus:grant:set files none --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set files none"
app_tool chorus_search "{\"query\":\"$FIND\"}" -u "$NC_USER:$APP_CLIENT"
printf '%s' "$o_body" | jq -e '.result.structuredContent.searched | index("files") == null' >/dev/null || fail "a limit above the grant raises it in chorus_search: $o_status $o_body"
occ chorus:grant:set files delete --user="$NC_USER" >/dev/null || fail "occ chorus:grant:set files delete"
core_api DELETE apppassword -u "$NC_USER:$APP_CLIENT"
[ "$o_status" = "200" ] || fail "revoking the app password returned $o_status: $o_body"
app_list -u "$NC_USER:$APP_CLIENT"
[ "$o_status" = "401" ] || fail "a revoked app password still signs in ($o_status)"
APP_CLIENT=
[ -z "$(app_client)" ] || fail "a revoked app password is still listed: $o_body"
set_app_level delete -u "$NC_USER:$NC_PASSWORD"
[ "$o_status" = "404" ] || fail "changing the limit of a revoked app password returned $o_status, expected 404"
app_tool files_delete "{\"path\":\"/$FILE\"}" -u "$NC_USER:$NC_PASSWORD"
rm -f "$AC_JAR"
echo "ok   a limit never raises a grant; a revoked app password leaves the list"
# --- End of app password limits ---------------------------------------------------------------

# Spec: oauth, "Registration switch", "Document URL", "Document fetch", "Document clients at the
# token endpoint" and "Consent page names the client".
oauth_registration() {
	o_probe "$OAUTH_API" -u "$NC_USER:$NC_PASSWORD" -H 'OCS-APIRequest: true' -H 'Accept: application/json' --data enabled=true --data "registration=$1"
}
oauth_registration false
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.ocs.data.enabled == true and .ocs.data.registration == false' >/dev/null \
	|| fail "admin switching registration off: $o_status $o_body"
o_probe "$ISSUER/oauth/register" -H 'Content-Type: application/json' --data "{\"redirect_uris\":[\"$CALLBACK\"]}"
[ "$o_status" = "404" ] || fail "registration while it is off returned $o_status, expected 404"
o_probe "$ISSUER/.well-known/openid-configuration"
printf '%s' "$o_body" | jq -e 'has("registration_endpoint") | not' >/dev/null || fail "metadata names a registration endpoint while registration is off: $o_body"
printf '%s' "$o_body" | jq -e '.client_id_metadata_document_supported == true' >/dev/null || fail "metadata does not advertise metadata documents: $o_body"
echo "ok   with registration off, /oauth/register is 404 and the metadata has no registration_endpoint"

doc_authorize() {
	printf '%s' "$ISSUER/oauth/authorize?response_type=code&client_id=$(uri "$1")&redirect_uri=$(uri "$CALLBACK")&code_challenge=$CHALLENGE&code_challenge_method=S256&state=smoke$$"
}
o_probe "$(doc_authorize https://app.example/)" -b "$OJAR" -H 'Accept: text/html'
[ "$o_status" = "400" ] && printf '%s' "$o_body" | grep -q "metadata document URL is not allowed" || fail "a document URL with the root path: $o_status"
[ -z "$o_location" ] || fail "a refused document URL redirected to '$o_location'"
echo "ok   a document URL with the root path gets an error page, no redirect"

# The document is served from the main branch: until this check's own change is merged, it is not there yet.
DOC_URL=https://raw.githubusercontent.com/codecicada/chorus/main/tests/fixtures/oauth-client-metadata.json
if curl -fsS --max-time 10 "$DOC_URL" 2>/dev/null | jq -e --arg u "$DOC_URL" '.client_id == $u' >/dev/null 2>&1; then
	page=$(curl -sS -c "$OJAR" -b "$OJAR" "$(doc_authorize "$DOC_URL")")
	for text in 'Chorus smoke test' 'raw.githubusercontent.com' 'your own computer'; do
		printf '%s' "$page" | grep -q "$text" || fail "the consent page for a document client does not say '$text'"
	done
	nonce=$(printf '%s' "$page" | sed -n 's/.*name="nonce" value="\([^"]*\)".*/\1/p' | head -n 1)
	token=$(printf '%s' "$page" | sed -n 's/.*name="requesttoken" value="\([^"]*\)".*/\1/p' | head -n 1)
	o_probe "$ISSUER/oauth/authorize" -c "$OJAR" -b "$OJAR" --data-urlencode "nonce=$nonce" --data-urlencode "requesttoken=$token" --data decision=allow --data "level=$LEVEL"
	DOC_CODE=$(printf '%s' "$o_location" | sed -n 's/.*[?&]code=\([^&]*\).*/\1/p')
	[ "$o_status" = "303" ] && [ -n "$DOC_CODE" ] || fail "approving a document client: $o_status '$o_location'"
	token_request --data grant_type=authorization_code --data-urlencode "code=$DOC_CODE" --data-urlencode "client_id=$DOC_URL" \
		--data-urlencode "redirect_uri=$CALLBACK" --data-urlencode "code_verifier=$VERIFIER"
	[ "$o_status" = "200" ] || fail "code exchange for a document client: $o_status $o_body"
	DOC_REFRESH=$(printf '%s' "$o_body" | jq -r '.refresh_token')
	mcp_bearer "$(printf '%s' "$o_body" | jq -r '.access_token')" ping
	[ "$o_status" = "200" ] || fail "ping with a document client's token returned $o_status"
	token_request --data grant_type=refresh_token --data-urlencode "refresh_token=$DOC_REFRESH" --data-urlencode "client_id=$DOC_URL"
	[ "$o_status" = "200" ] || fail "refresh for a document client: $o_status $o_body"
	echo "ok   a client signs in and refreshes by its metadata document URL; the consent page names its host"
else
	echo "skip the metadata document is not on the main branch yet: $DOC_URL"
fi
token_request --data grant_type=authorization_code --data code=nope --data-urlencode "client_id=https://never.example/client.json" \
	--data-urlencode "redirect_uri=$CALLBACK" --data-urlencode "code_verifier=$VERIFIER"
[ "$o_status" = "400" ] && printf '%s' "$o_body" | jq -e '.error == "invalid_client"' >/dev/null || fail "an unknown document client at the token endpoint: $o_status $o_body"
echo "ok   an unknown document client gets invalid_client at the token endpoint"

# A client registered before registration was turned off still signs in.
authorize_code
exchange
ACCESS3=$(printf '%s' "$o_body" | jq -r '.access_token')
mcp_bearer "$ACCESS3" ping
[ "$o_status" = "200" ] || fail "ping with a new token returned $o_status"
occ chorus:oauth:revoke "$NC_USER" | grep -q "^Revoked " || fail "occ chorus:oauth:revoke"
mcp_bearer "$ACCESS3" ping
[ "$o_status" = "401" ] || fail "a revoked token still works ($o_status)"
oauth_registration true
[ "$o_status" = "200" ] && printf '%s' "$o_body" | jq -e '.ocs.data.registration == true' >/dev/null || fail "admin switching registration on: $o_status $o_body"
oauth_switch "$NC_USER" "$NC_PASSWORD" false
[ "$o_status" = "200" ] || fail "admin switching OAuth off returned $o_status"
o_probe "$PRM"
[ "$o_status" = "404" ] || fail "metadata after turning OAuth off returned $o_status"
echo "ok   occ chorus:oauth:revoke ends the user's tokens; turning OAuth off hides the routes again"
# --- end of OAuth sign-in --------------------------------------------------------------------
echo "All smoke checks passed."
