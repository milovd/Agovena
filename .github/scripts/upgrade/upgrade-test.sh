#!/usr/bin/env bash
# Upgrade and restore test: install the previous release with its optional packages and demo data,
# upgrade it to a new release archive the way docs/updates describes, and prove that no data changed,
# packages still load and the store works. Then back up, change data, restore through Admin and prove
# the data returned. SQLite, no network for packages (local bare clone plus git url rewrite).
#
# Usage: NEW_ARCHIVE=dist/agovena-x.y.z.tar.gz [FROM_TAG=v0.0.2] .github/scripts/upgrade/upgrade-test.sh
#
# Environment:
#   NEW_ARCHIVE    release archive to upgrade to (required), built by scripts/build-release.sh
#   FROM_TAG       previous release; default: the latest published GitHub release of REPO
#   WORK           scratch directory (default: $RUNNER_TEMP/upgrade-test or $TMPDIR/upgrade-test); emptied first
#   REPORT_DIR     where snapshots and logs go (default: $WORK/report)
#   PORT           private HTTP port (default 8311)
#   REPO           GitHub repository for the previous release archive (default milovd/Agovena)
#   PACKAGES_REPO  optional-packages clone source (default https://github.com/milovd/optional-packages)
#   PACKAGES_REF   optional-packages ref after the upgrade; default: none (the pin is removed, Core default)
#   INSTALL_REF    optional-packages ref the previous release installs its packages from (default FROM_TAG);
#                  main installs like a store that follows the Core default ref
#   PACKAGES_MAIN_UPDATE  optional-packages commit that main moves to after the install, like a packages
#                  release published before the Core update (local runs; needs a PACKAGES_REPO that has it)
#   RSYNC          rsync binary (default rsync)
#   GITHUB_TOKEN   optional, raises the GitHub API rate limit

set -Eeuo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CHECK="python3 ${HERE}/upgrade_check.py"
: "${NEW_ARCHIVE:?NEW_ARCHIVE must point to the new release archive}"
NEW_ARCHIVE="$(cd "$(dirname "$NEW_ARCHIVE")" && pwd)/$(basename "$NEW_ARCHIVE")"
REPO="${REPO:-milovd/Agovena}"
PACKAGES_REPO="${PACKAGES_REPO:-https://github.com/milovd/optional-packages}"
PACKAGES_URL="https://github.com/milovd/optional-packages"
WORK="${WORK:-${RUNNER_TEMP:-${TMPDIR:-/tmp}}/upgrade-test}"
REPORT_DIR="${REPORT_DIR:-$WORK/report}"
PORT="${PORT:-8311}"
RSYNC="${RSYNC:-rsync}"
BASE="http://127.0.0.1:${PORT}"
SHOP="$WORK/shop"
DB="$SHOP/database/database.sqlite"
OWNER_EMAIL="admin@agovena.com"
PW_FILE="$WORK/secrets/demo-password"
TOKENS_FILE="$WORK/secrets/api-tokens.json"
TOTP_FILE="$WORK/secrets/totp.json"
WEBHOOKS_FILE="$WORK/secrets/webhooks.json"
SERVER_PID=""
# Tables whose row count may change: the migration log, the database cache store and the queue.
# A package update records itself in the audit log; only package actions may appear (checked below).
ALLOW_UPGRADE="migrations,cache,cache_locks,jobs,audit_logs"
# A restore records itself in the restored audit log (backup.restored), so that table gains one row.
ALLOW_RESTORE="cache,cache_locks,jobs,audit_logs"

group() { if [[ -n "${GITHUB_ACTIONS:-}" ]]; then echo "::group::$*"; else echo "==> $*"; fi; }
endgroup() { if [[ -n "${GITHUB_ACTIONS:-}" ]]; then echo "::endgroup::"; fi; }
die() { echo "::error title=Upgrade test::$*" >&2; exit 1; }
artisan() { (cd "$SHOP" && php artisan "$@"); }
log_artisan() {
  local name="$1" status=0
  shift
  (cd "$SHOP" && php artisan "$@") 2>&1 | tee "$REPORT_DIR/$name.log" || status=$?
  ((status == 0)) || echo "php artisan $* exited with ${status}" >&2
  return "$status"
}

api() {
  local auth=()
  [[ -n "${GITHUB_TOKEN:-}" ]] && auth=(-H "Authorization: Bearer ${GITHUB_TOKEN}")
  curl -fsSL --retry 3 "${auth[@]}" -H 'Accept: application/vnd.github+json' "https://api.github.com/repos/${REPO}/$1"
}

start_server() {
  (cd "$SHOP/public" && PHP_CLI_SERVER_WORKERS=4 exec php -S "127.0.0.1:${PORT}" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php \
    > "$REPORT_DIR/server-$1.log" 2>&1) &
  SERVER_PID=$!
  for _ in $(seq 1 60); do
    curl -fsS -o /dev/null --noproxy '*' "$BASE/up" 2>/dev/null && return 0
    curl -s -o /dev/null --noproxy '*' "$BASE/" 2>/dev/null && return 0
    sleep 0.5
  done
  die "PHP server on port ${PORT} did not start"
}

stop_server() {
  if [[ -n "$SERVER_PID" ]] && kill -0 "$SERVER_PID" 2>/dev/null; then
    pkill -P "$SERVER_PID" 2>/dev/null || true
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  SERVER_PID=""
}
trap stop_server EXIT
trap 'echo "::error title=Upgrade test::failed at line ${LINENO}: ${BASH_COMMAND}" >&2' ERR

rm -rf "$WORK"
mkdir -p "$WORK/secrets" "$REPORT_DIR"
chmod 700 "$WORK/secrets"

# --------------------------------------------------------------------------- previous release
group "Previous release archive"
if [[ -z "${FROM_TAG:-}" ]]; then
  FROM_TAG="$(api 'releases/latest' | python3 -c 'import json,sys; print(json.load(sys.stdin)["tag_name"])')"
fi
FROM_VERSION="${FROM_TAG#v}"
echo "Upgrading from ${FROM_TAG} to $(basename "$NEW_ARCHIVE")"
release_json="$(api "releases/tags/${FROM_TAG}")"
asset_url() { python3 -c 'import json,sys; d=json.loads(sys.argv[1]); print(next(a["browser_download_url"] for a in d["assets"] if a["name"]==sys.argv[2]))' "$release_json" "$1"; }
mkdir -p "$WORK/download"
curl -fsSL --retry 3 -o "$WORK/download/agovena-${FROM_VERSION}.tar.gz" "$(asset_url "agovena-${FROM_VERSION}.tar.gz")"
curl -fsSL --retry 3 -o "$WORK/download/checksum.txt" "$(asset_url checksum.txt)"
(cd "$WORK/download" && grep " agovena-${FROM_VERSION}.tar.gz\$" checksum.txt | sha256sum -c -)
mkdir -p "$WORK/old"
tar -xzf "$WORK/download/agovena-${FROM_VERSION}.tar.gz" -C "$WORK/old"
mv "$WORK/old/agovena-${FROM_VERSION}" "$SHOP"
endgroup

# --------------------------------------------------------------------------- package source
group "Local optional-packages source"
git clone --quiet --bare "$PACKAGES_REPO" "$WORK/op.git"
git -C "$WORK/op.git" rev-parse --verify --quiet "refs/tags/${FROM_TAG}^{commit}" > /dev/null \
  || die "optional-packages has no tag ${FROM_TAG}"
# Core only accepts https repository URLs on allowed hosts and stores that URL; git fetches from the
# local bare clone instead. A dead proxy makes sure nothing else leaves the host.
export GIT_CONFIG_COUNT=3
export GIT_CONFIG_KEY_0="url.file://${WORK}/op.git.insteadOf" GIT_CONFIG_VALUE_0="$PACKAGES_URL"
export GIT_CONFIG_KEY_1="protocol.file.allow" GIT_CONFIG_VALUE_1="always"
export GIT_CONFIG_KEY_2="http.proxy" GIT_CONFIG_VALUE_2="http://127.0.0.1:9"
export HTTP_PROXY="http://127.0.0.1:9" HTTPS_PROXY="http://127.0.0.1:9" http_proxy="http://127.0.0.1:9" https_proxy="http://127.0.0.1:9"
export NO_PROXY="127.0.0.1,localhost" no_proxy="127.0.0.1,localhost"
echo "optional-packages ${FROM_TAG} = $(git -C "$WORK/op.git" rev-parse --short "${FROM_TAG}^{commit}"), main = $(git -C "$WORK/op.git" rev-parse --short main)"
endgroup

# --------------------------------------------------------------------------- install previous release
group "Install ${FROM_TAG} with demo data"
python3 -c 'import secrets; print(secrets.token_urlsafe(24))' > "$PW_FILE"
chmod 600 "$PW_FILE"
[[ -n "${GITHUB_ACTIONS:-}" ]] && echo "::add-mask::$(cat "$PW_FILE")"
cp "$SHOP/.env.example" "$SHOP/.env"
set_env() {
  local key="$1" value="$2"
  if grep -qE "^#? ?${key}=" "$SHOP/.env"; then
    sed -i -E "s|^#? ?${key}=.*|${key}=${value}|" "$SHOP/.env"
  else
    printf '%s=%s\n' "$key" "$value" >> "$SHOP/.env"
  fi
}
set_env DB_CONNECTION sqlite
set_env DB_DATABASE "$DB"
set_env APP_URL "$BASE"
set_env QUEUE_CONNECTION database
INSTALL_REF="${INSTALL_REF:-$FROM_TAG}"
set_env AGOVENA_PACKAGES_MONOREPO_REF "$INSTALL_REF"
# Staff TOTP would block Admin over plain HTTP in this scratch store.
set_env AGOVENA_PRIVILEGED_2FA false
touch "$DB"
artisan key:generate --force > /dev/null
log_artisan 01-migrate migrate --force > /dev/null
INSTALL_PW="$(python3 -c 'import secrets; print(secrets.token_urlsafe(24) + "-Aa1")')"
[[ -n "${GITHUB_ACTIONS:-}" ]] && echo "::add-mask::${INSTALL_PW}"
log_artisan 02-install agovena:install --no-interaction --name="Upgrade Owner" --email=upgrade-owner@example.test \
  --password="$INSTALL_PW" --site-name="Upgrade Test Shop" --locale=en --timezone=UTC --currency=EUR \
  --theme=default --presets=physical,digital,hosting,subscriptions,events
unset INSTALL_PW
# The previous release has no package install command: seed-demo installs and enables the demo
# Modules and Extensions from the pinned ref, and replaces the users with the demo accounts.
(cd "$SHOP" && AGOVENA_DEMO_PASSWORD="$(cat "$PW_FILE")" php artisan agovena:seed-demo --force) > "$REPORT_DIR/03-seed-demo.log" 2>&1 \
  || { tail -50 "$REPORT_DIR/03-seed-demo.log"; die "agovena:seed-demo failed"; }
grep -vi password "$REPORT_DIR/03-seed-demo.log" | tail -20
(cd "$SHOP" && php "$HERE/upgrade_data.php" seed) | tee "$REPORT_DIR/04-seed-records.log"
# API tokens of the previous release, one without expiry: v0.1.0 gives it the default term, not a revocation.
(cd "$SHOP" && php "$HERE/upgrade_data.php" tokens "$TOKENS_FILE") | tee "$REPORT_DIR/04-seed-tokens.log"
# An account with TOTP set up by the previous release's own code: its secret and recovery codes must
# keep working after the upgrade, also when the TOTP library changed major version.
(cd "$SHOP" && php "$HERE/upgrade_data.php" totp "$TOTP_FILE") | tee "$REPORT_DIR/04-seed-totp.log"
# Webhooks of the previous release: v0.1.0 adds personal data as an opt-in per webhook (off for existing ones).
(cd "$SHOP" && php "$HERE/upgrade_data.php" webhooks "$WEBHOOKS_FILE") | tee "$REPORT_DIR/04-seed-webhooks.log"
[[ -e "$SHOP/public/storage" ]] || artisan storage:link
artisan queue:work --stop-when-empty --tries=1 > "$REPORT_DIR/05-queue-before.log" 2>&1 || true
endgroup

group "Check ${FROM_TAG} over HTTP"
start_server old
$CHECK probe --base "$BASE" --email "$OWNER_EMAIL" --password-file "$PW_FILE" --db "$DB" --out "$REPORT_DIR/probe-1-before.json"
$CHECK tokens --base "$BASE" --db "$DB" --tokens-file "$TOKENS_FILE" --phase before | tee "$REPORT_DIR/tokens-1-before.txt"
stop_server
$CHECK snapshot --db "$DB" --public "$SHOP/storage/app/public" --out "$REPORT_DIR/snapshot-1-before.json"
endgroup

if [[ -n "${PACKAGES_MAIN_UPDATE:-}" ]]; then
  git -C "$WORK/op.git" update-ref refs/heads/main "$(git -C "$WORK/op.git" rev-parse --verify "${PACKAGES_MAIN_UPDATE}^{commit}")"
  echo "optional-packages main moved to $(git -C "$WORK/op.git" rev-parse --short main) before the Core update"
fi

# --------------------------------------------------------------------------- upgrade (docs/updates)
group "Upgrade to $(basename "$NEW_ARCHIVE") following docs/updates"
mkdir -p "$WORK/release"
tar -xzf "$NEW_ARCHIVE" -C "$WORK/release"
RELEASE_DIR="$(echo "$WORK"/release/agovena-*/)"
[[ -f "$RELEASE_DIR/artisan" ]] || die "release archive has no agovena-*/artisan"
# 2. Back up the store.
tar -czf "$WORK/backup-before-upgrade.tgz" -C "$SHOP" .env database storage/app
# 3. Maintenance mode.
artisan down
# 4. Replace the application files.
EXCLUDES=(--exclude='/.env' --exclude='/storage/' --exclude='/database/*.sqlite' --exclude='/public/storage' --exclude='/bootstrap/cache/*.php')
"$RSYNC" -a --delete --dry-run --itemize-changes "${EXCLUDES[@]}" "$RELEASE_DIR" "$SHOP/" > "$REPORT_DIR/10-rsync-dry-run.log"
echo "rsync dry run: $(grep -c '^\*deleting' "$REPORT_DIR/10-rsync-dry-run.log" || true) deletions, $(wc -l < "$REPORT_DIR/10-rsync-dry-run.log") changes"
"$RSYNC" -a --delete "${EXCLUDES[@]}" "$RELEASE_DIR" "$SHOP/"
rm -f "$SHOP/bootstrap/cache/packages.php" "$SHOP/bootstrap/cache/services.php"
log_artisan 11-package-discover package:discover
# Pinned stores set the ref to the new release or remove the pin together with the Core update.
sed -i '/^AGOVENA_PACKAGES_MONOREPO_REF=/d' "$SHOP/.env"
[[ -n "${PACKAGES_REF:-}" ]] && set_env AGOVENA_PACKAGES_MONOREPO_REF "$PACKAGES_REF"
# 5. Apply migrations.
artisan config:clear
# Releases before v0.1.0 kept no package lock: the upgrade must build it from the installed files.
HAD_LOCKS="$(python3 -c 'import sqlite3,sys; print("yes" if any(r[1] == "tree_sha256" for r in sqlite3.connect(sys.argv[1]).execute("pragma table_info(agovena_packages)")) else "no")' "$DB")"
log_artisan 12-agovena-upgrade agovena:upgrade || die "agovena:upgrade failed (see output above)"
log_artisan 13-doctor agovena:doctor || true
if [[ "$HAD_LOCKS" == "no" ]]; then
  grep -q 'Recorded the package lock of' "$REPORT_DIR/12-agovena-upgrade.log" \
    || die "agovena:upgrade did not record a package lock for the packages installed with ${FROM_TAG}"
fi
grep -q '^PASS Package files match their package lock' "$REPORT_DIR/13-doctor.log" \
  || die "agovena:doctor does not confirm the installed packages match their package lock"
INSTALL_COMMIT="$(git -C "$WORK/op.git" rev-parse --verify --quiet "${INSTALL_REF:-$FROM_TAG}^{commit}" || true)"
LOCK_ARGS=()
[[ -n "$INSTALL_COMMIT" ]] && LOCK_ARGS=(--expect-tag "${INSTALL_REF:-$FROM_TAG}" --expect-commit "$INSTALL_COMMIT")
$CHECK locks --db "$DB" "${LOCK_ARGS[@]}" | tee "$REPORT_DIR/locks-after-upgrade.txt" || die "a package lock does not match its files after the upgrade"
log_artisan 13b-packages-verify agovena:packages:verify || die "agovena:packages:verify reports a package that does not match its lock"
# A scratch store has no cron, so only the scheduler heartbeat may fail.
if grep -E '^FAIL ' "$REPORT_DIR/13-doctor.log" | grep -vq '^FAIL Scheduler heartbeat'; then
  die "agovena:doctor reports a failing check besides the scheduler heartbeat"
fi
# The storefront hides products whose capability config can no longer be read; an upgrade must not cause that.
if grep -q '^WARN Products with unreadable capability config' "$REPORT_DIR/13-doctor.log"; then
  die "agovena:doctor reports products with unreadable capability config after the upgrade"
fi
# 6. Restart services: a worker does nothing while the store is in maintenance mode.
artisan up
log_artisan 14-queue-after queue:work --stop-when-empty --tries=1
endgroup

group "Compare data after the upgrade"
$CHECK snapshot --db "$DB" --public "$SHOP/storage/app/public" --out "$REPORT_DIR/snapshot-2-after-upgrade.json"
$CHECK compare "$REPORT_DIR/snapshot-1-before.json" "$REPORT_DIR/snapshot-2-after-upgrade.json" --allow-count "$ALLOW_UPGRADE" \
  | tee "$REPORT_DIR/compare-upgrade.txt"
artisan migrate:status --no-interaction > "$REPORT_DIR/15-migrate-status.log"
if grep -q 'Pending' "$REPORT_DIR/15-migrate-status.log"; then
  grep 'Pending' "$REPORT_DIR/15-migrate-status.log"
  die "migrations are still pending after agovena:upgrade"
fi
echo "migrations: $(grep -c 'Ran' "$REPORT_DIR/15-migrate-status.log") ran, 0 pending"
failed_jobs="$(python3 -c 'import sqlite3,sys; print(sqlite3.connect(sys.argv[1]).execute("select count(*) from failed_jobs").fetchone()[0])' "$DB")"
[[ "$failed_jobs" == "0" ]] || die "${failed_jobs} failed job(s) after the upgrade"
before_audit="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["counts"].get("audit_logs", 0))' "$REPORT_DIR/snapshot-1-before.json")"
other_audit="$(python3 -c 'import sqlite3,sys; print(sqlite3.connect(sys.argv[1]).execute("select count(*) from audit_logs where action not in (?, ?, ?)", ("package.updated", "package.enabled", "package.disabled")).fetchone()[0])' "$DB")"
(( other_audit <= before_audit )) || die "the upgrade wrote audit entries other than package updates (${before_audit} before, ${other_audit} now)"
echo "audit log: $(python3 -c 'import sqlite3,sys; print(", ".join(f"{a} x{n}" for a, n in sqlite3.connect(sys.argv[1]).execute("select action, count(*) from audit_logs group by action order by action")) or "empty")' "$DB")"
endgroup

group "Check the upgraded store over HTTP"
WEBP="$(php -r 'echo function_exists("imagewebp") ? "yes" : "no";')"
PROBE_AFTER=()
[[ "$WEBP" == "yes" ]] && PROBE_AFTER=(--expect-srcset)
# From v0.0.4 the Admin dashboard opens with a row of four KPI cards built from the store's orders and customers.
PROBE_AFTER+=(--expect-dashboard-kpis)
start_server new
$CHECK probe --base "$BASE" --email "$OWNER_EMAIL" --password-file "$PW_FILE" --db "$DB" "${PROBE_AFTER[@]}" --out "$REPORT_DIR/probe-2-after-upgrade.json"
$CHECK tokens --base "$BASE" --db "$DB" --tokens-file "$TOKENS_FILE" --phase after | tee "$REPORT_DIR/tokens-2-after-upgrade.txt"
(cd "$SHOP" && php "$HERE/upgrade_data.php" totp-check "$TOTP_FILE") | tee "$REPORT_DIR/totp-after-upgrade.txt" \
  || die "a TOTP secret or recovery code from ${FROM_TAG} no longer works after the upgrade"
(cd "$SHOP" && php "$HERE/upgrade_data.php" webhooks-check "$WEBHOOKS_FILE") | tee "$REPORT_DIR/webhooks-after-upgrade.txt" \
  || die "a webhook from ${FROM_TAG} changed in the upgrade, or the import and webhook tables are missing"
if [[ "$WEBP" == "yes" ]]; then
  log_artisan 16-image-variants agovena:image-variants
  grep -qE 'for 0 images' "$REPORT_DIR/16-image-variants.log" || die "agovena:image-variants is not idempotent after the upgrade"
else
  echo "PHP has no WebP support: image variants and srcset not checked"
fi
endgroup

# --------------------------------------------------------------------------- backup and restore
group "Backup, change data, restore through Admin"
log_artisan 20-backup agovena:backup
ARTIFACT="$(sed -n 's/^Backup created: //p' "$REPORT_DIR/20-backup.log" | tail -n1)"
[[ -n "$ARTIFACT" ]] || die "agovena:backup did not report an artifact"
log_artisan 21-backup-verify agovena:backup-verify "$ARTIFACT"
$CHECK snapshot --db "$DB" --public "$SHOP/storage/app/public" --out "$REPORT_DIR/snapshot-3-at-backup.json"
(cd "$SHOP" && php "$HERE/upgrade_data.php" mutate) | tee "$REPORT_DIR/22-mutate.log"
$CHECK snapshot --db "$DB" --public "$SHOP/storage/app/public" --out "$REPORT_DIR/snapshot-4-changed.json"
$CHECK compare "$REPORT_DIR/snapshot-3-at-backup.json" "$REPORT_DIR/snapshot-4-changed.json" --allow-count "$ALLOW_RESTORE" --expect-different \
  | tee "$REPORT_DIR/compare-changed.txt"
$CHECK restore --base "$BASE" --email "$OWNER_EMAIL" --password-file "$PW_FILE" --artifact "$ARTIFACT" | tee "$REPORT_DIR/23-restore.log"
$CHECK snapshot --db "$DB" --public "$SHOP/storage/app/public" --out "$REPORT_DIR/snapshot-5-restored.json"
$CHECK compare "$REPORT_DIR/snapshot-3-at-backup.json" "$REPORT_DIR/snapshot-5-restored.json" --allow-count "$ALLOW_RESTORE" \
  | tee "$REPORT_DIR/compare-restore.txt"
restored_audit="$(python3 -c 'import sqlite3,sys; print(sqlite3.connect(sys.argv[1]).execute("select count(*) from audit_logs where action = ?", ("backup.restored",)).fetchone()[0])' "$DB")"
[[ "$restored_audit" == "1" ]] || die "expected one backup.restored audit entry after the restore, found ${restored_audit}"
echo "audit: backup.restored recorded"
$CHECK probe --base "$BASE" --email "$OWNER_EMAIL" --password-file "$PW_FILE" --db "$DB" "${PROBE_AFTER[@]}" --out "$REPORT_DIR/probe-3-after-restore.json"
$CHECK locks --db "$DB" | tee "$REPORT_DIR/locks-after-restore.txt" || die "a package lock does not match its files after the restore"
$CHECK tokens --base "$BASE" --db "$DB" --tokens-file "$TOKENS_FILE" --phase after | tee "$REPORT_DIR/tokens-3-after-restore.txt"
(cd "$SHOP" && php "$HERE/upgrade_data.php" webhooks-check "$WEBHOOKS_FILE") | tee "$REPORT_DIR/webhooks-after-restore.txt" \
  || die "a webhook from ${FROM_TAG} changed in the restore"
stop_server
endgroup

note() { sed -n "s/^  $1: //p" "$2" | head -n1; }
packages="$(python3 -c 'import json,sys; print(", ".join("%s %s (%s)" % (p["id"], p["installed_version"], p["ref"]) for p in json.load(open(sys.argv[1]))["packages"]))' "$REPORT_DIR/snapshot-2-after-upgrade.json")"
capability_pages="$(python3 -c 'import json,sys; print(next((l for l in json.load(open(sys.argv[1]))["lines"] if l.startswith("capability products checked")), "capability products checked: 0"))' "$REPORT_DIR/probe-2-after-upgrade.json")"
summary="${FROM_TAG} to $(basename "$NEW_ARCHIVE"): row counts $(note 'identical row counts' "$REPORT_DIR/compare-upgrade.txt"), column checksums $(note 'equal column checksums' "$REPORT_DIR/compare-upgrade.txt") equal, migrations added $(note 'migrations added' "$REPORT_DIR/compare-upgrade.txt"), packages ${packages}, package locks $(sed -n 's/^package locks: //p' "$REPORT_DIR/locks-after-upgrade.txt"), srcset and image variants checked: ${WEBP}, ${capability_pages}, dashboard KPI row checked, TOTP secret and recovery code from ${FROM_TAG} accepted, webhooks kept with personal data off. Restore: row counts $(note 'identical row counts' "$REPORT_DIR/compare-restore.txt"), checksums $(note 'equal column checksums' "$REPORT_DIR/compare-restore.txt") equal to the backup."
echo "::notice title=Upgrade and restore test::${summary}"
[[ -n "${GITHUB_STEP_SUMMARY:-}" ]] && printf '### Upgrade and restore test\n\n%s\n' "$summary" >> "$GITHUB_STEP_SUMMARY"
echo "Upgrade ${FROM_TAG} -> $(basename "$NEW_ARCHIVE"), backup and restore: OK"
