#!/usr/bin/env bash
# Deploys our code into the app's persistent wp-content volume over Wasmer's
# volume S3 endpoint. Wasmer builds and runs WordPress itself; only wp-content
# persists, so this is the one place our plugin and theme must land.
#
# Needs: WASMER_TOKEN in the environment, the wasmer CLI and rclone.
# Usage: bin/deploy-volume.sh [--dry-run | --list]
set -euo pipefail

APP="${WASMER_APP:-clintgalendez/fennimore-row-repairs}"
VOLUME=wp-content
cd "$(dirname "$0")/.."

: "${WASMER_TOKEN:?WASMER_TOKEN is not set}"

# Credentials are fetched per run and only ever held in env vars for rclone.
creds=$(wasmer app volume credentials "$APP" --format=json)
read -r endpoint access secret < <(python3 -c '
import json, sys
d = json.load(sys.stdin)
d = d if isinstance(d, list) else [d]
r = next(r for r in d if r["volume"] in (sys.argv[1], "/app/" + sys.argv[1]))
print(r["endpoint"], r["access_key"], r["secret_key"])
' "$VOLUME" <<<"$creds")
unset creds
if [[ -n "${GITHUB_ACTIONS:-}" ]]; then
	echo "::add-mask::$access"
	echo "::add-mask::$secret"
fi

export RCLONE_CONFIG_WPC_TYPE=s3
export RCLONE_CONFIG_WPC_ACL=private
export RCLONE_CONFIG_WPC_PROVIDER=Other
export RCLONE_CONFIG_WPC_ENDPOINT="$endpoint"
export RCLONE_CONFIG_WPC_ACCESS_KEY_ID="$access"
export RCLONE_CONFIG_WPC_SECRET_ACCESS_KEY="$secret"
unset access secret
export RCLONE_CONTIMEOUT=15s RCLONE_TIMEOUT=60s RCLONE_RETRIES=3

# The volume is exposed as a single bucket named by its internal ID.
bucket=$(rclone lsd wpc: | awk 'NR==1 {print $NF}')
[[ -n "$bucket" ]] || { echo "No bucket found for $APP:$VOLUME" >&2; exit 1; }
DEST="wpc:$bucket"

if [[ "${1:-}" == "--list" ]]; then
	rclone lsf "$DEST/plugins/fennimore-repairs" -R --max-depth 2 || true
	rclone lsf "$DEST/themes/fennimore" -R --max-depth 2 || true
	exit 0
fi

flags=(--checksum --stats-one-line -v)
[[ "${1:-}" == "--dry-run" ]] && flags+=(--dry-run)

# sync replaces exactly these two directories; nothing else in wp-content is touched.
rclone sync plugins/fennimore-repairs "$DEST/plugins/fennimore-repairs" --exclude 'tests/**' "${flags[@]}"
rclone sync themes/fennimore "$DEST/themes/fennimore" "${flags[@]}"
if [[ "${1:-}" != "--dry-run" ]]; then
	# Running instances keep each file's old size from their InstaBoot snapshot, so
	# a changed file is served cut off at its old length (a PHP file can lose its
	# end). Purging the snapshots makes new instances read the volume fresh.
	wasmer app purge-cache "$APP"
fi
echo "Deployed plugins/fennimore-repairs and themes/fennimore to $APP:$VOLUME"
