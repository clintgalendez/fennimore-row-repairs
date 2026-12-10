#!/usr/bin/env bash
# Smoke test: boots WordPress (wp-env must be running) with the plugin and theme
# active, creates a ticket, then checks the Track page and the public lookup.
set -euo pipefail

WP="npx wp-env run cli wp"
BASE="${SMOKE_BASE_URL:-http://localhost:8888}"
fail() { echo "SMOKE FAIL: $*" >&2; exit 1; }

$WP theme activate fennimore >/dev/null
$WP plugin activate fennimore-repairs >/dev/null
$WP transient delete --all >/dev/null # fresh rate-limit counters for repeat runs
$WP rewrite structure '/%postname%/' --hard >/dev/null

# Track page holding the lookup block (idempotent).
if ! $WP post list --post_type=page --name=track-my-repair --field=ID 2>/dev/null | grep -q '[0-9]'; then
	$WP post create --post_type=page --post_status=publish --post_title='Track my repair' \
		--post_name=track-my-repair --post_content='<!-- wp:fennimore/repair-lookup /-->' >/dev/null
fi

# A published ticket with known digits. wp eval runs as no user, so set admin first.
CODE=$($WP eval '
wp_set_current_user( 1 );
$id = wp_insert_post( array( "post_type" => \FennimoreRepairs\Ticket::POST_TYPE, "post_status" => "publish", "post_title" => "Smoke test: Pixel 7 screen" ) );
\FennimoreRepairs\Ticket::apply( $id, array( "last4" => "1234", "status" => "received" ) );
\FennimoreRepairs\Ticket::apply( $id, array( "status" => "diagnosing", "note" => "Smoke note" ) );
echo \FennimoreRepairs\Ticket::code( $id );
' | tr -d '\r' | tail -1)
[[ "$CODE" =~ ^FR-[A-Z0-9]{4}-[A-Z0-9]{4}$ ]] || fail "ticket code not created (got '$CODE')"

HTML=$(curl -fsS "$BASE/track-my-repair/") || fail "Track page did not load"
grep -q 'frr-lookup' <<<"$HTML" || fail "lookup block not rendered"
grep -q 'fennimore' <<<"$HTML" || fail "theme stylesheet missing"
TOKEN=$(grep -o 'data-token="[^"]*"' <<<"$HTML" | head -1 | cut -d'"' -f2)
[[ -n "$TOKEN" ]] || fail "no form token on Track page"

lookup() { # code last4 token -> HTTP status; body in /tmp/frr-body
	curl -sS -o /tmp/frr-body -w '%{http_code}' -X POST "$BASE/wp-json/fennimore/v1/lookup" \
		-H 'Content-Type: application/json' \
		--data "{\"code\":\"$1\",\"last4\":\"$2\",\"token\":\"$3\"}"
}

[[ $(lookup "$CODE" 1234 "$TOKEN") == 200 ]] || fail "valid lookup did not return 200: $(cat /tmp/frr-body)"
grep -q '"status":"diagnosing"' /tmp/frr-body || fail "wrong status: $(cat /tmp/frr-body)"
grep -q 'Smoke note' /tmp/frr-body || fail "history note missing"
! grep -q '1234' /tmp/frr-body || fail "phone digits leaked in response"

[[ $(lookup "$CODE" 9999 "$TOKEN") == 404 ]] || fail "wrong digits not 404"
WRONG=$(cat /tmp/frr-body)
[[ $(lookup "FR-ZZZZ-ZZZZ" 1234 "$TOKEN") == 404 ]] || fail "unknown code not 404"
[[ "$(cat /tmp/frr-body)" == "$WRONG" ]] || fail "unknown-code body differs from wrong-digits body"
[[ $(lookup "$CODE" 1234 "bad") == 404 ]] || fail "bad token not 404"
[[ "$(cat /tmp/frr-body)" == "$WRONG" ]] || fail "bad-token body differs"

curl -fsS -o /dev/null "$BASE/" || fail "home page did not load"
[[ $(curl -s -o /dev/null -w '%{http_code}' "$BASE/no-such-page-xyz/") == 404 ]] || fail "404 page status wrong"

# PHP notices/warnings/fatals from our code fail the build.
if npx wp-env run cli bash -c 'test -f wp-content/debug.log && grep -E "PHP (Fatal|Warning|Notice|Deprecated)" wp-content/debug.log | grep -i fennimore'; then
	fail "PHP errors from our code in debug.log"
fi

echo "SMOKE OK ($CODE)"
