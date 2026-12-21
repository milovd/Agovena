#!/usr/bin/env bash
# Checks a finished Agovena installation from inside the test system (install-matrix workflow).
# Run as root after the installer or the manual guide:
#   verify.sh WEBSERVER [SECRET_FILE [LOG_SECRET_FILE]]
# SECRET_FILE lists values (one per line) that must never appear in the installer log, its
# terminal output, the process list samples or the exec trace. LOG_SECRET_FILE lists values the
# installer shows on the terminal by design (setup link tokens) and that must never reach the
# installer log, the process list samples or the exec trace.

set -Eeuo pipefail

WEBSERVER="${1:?webserver}"
SECRETS="${2:-}"
LOG_SECRETS="${3:-}"
DOMAIN="${DOMAIN:-store.example}"
APP_DIR="${AGOVENA_APP_DIR:-/var/www/agovena}"
# The probe runs as the agovena user, which cannot read the checkout (for example /home/runner).
SCRIPT_DIR="$(dirname -- "$(readlink -f -- "$0")")"
PROBE=/var/tmp/agovena-app-probe.php
install -m 0644 "$SCRIPT_DIR/app-probe.php" "$PROBE"

fail() {
  printf 'VERIFY FAILED: %s\n' "$*" >&2
  exit 1
}
ok() { printf 'ok: %s\n' "$*"; }

. /etc/os-release
case "$ID" in
  ubuntu|debian)
    fpm_service="$(systemctl list-unit-files 'php*-fpm.service' --no-legend | awk 'NR == 1 {print $1}')"
    if [[ "$WEBSERVER" == "nginx" ]]; then web_service="nginx"; else web_service="apache2"; fi
    ;;
  *)
    fpm_service="php-fpm.service"
    if [[ "$WEBSERVER" == "nginx" ]]; then web_service="nginx"; else web_service="httpd"; fi
    ;;
esac

for service in mariadb "$fpm_service" "$web_service" agovena-queue.service; do
  systemctl is-active --quiet "$service" || fail "$service is not active"
  systemctl is-enabled --quiet "$service" || fail "$service is not enabled at boot"
done
ok "services active and enabled: mariadb $fpm_service $web_service agovena-queue.service"

systemctl is-enabled --quiet agovena-scheduler.timer || fail "agovena-scheduler.timer is not enabled"
systemctl is-active --quiet agovena-scheduler.timer || fail "agovena-scheduler.timer is not active"
systemctl list-timers --all --no-legend | grep -F 'agovena-scheduler.timer' > /dev/null || fail "agovena-scheduler.timer is not listed"
ok "scheduler entry: agovena-scheduler.timer enabled and active"

code="$(curl -s -o /tmp/verify-home.html -w '%{http_code}' "http://$DOMAIN/")"
[[ "$code" == "200" ]] || { head -c 2000 /tmp/verify-home.html >&2; fail "storefront http://$DOMAIN/ returned $code"; }
grep -qi '<html' /tmp/verify-home.html || fail "storefront did not return HTML"
ok "storefront http://$DOMAIN/ returns 200"

result="$(curl -sL -o /dev/null -w '%{http_code} %{url_effective}' "http://$DOMAIN/admin/login")"
[[ "$result" == "200 "* ]] || fail "/admin/login ended with $result"
ok "/admin/login returns 200 (final URL ${result#* })"

for path in /.env /composer.json /artisan /index.php.bak; do
  code="$(curl -s -o /dev/null -w '%{http_code}' "http://$DOMAIN$path")"
  [[ "$code" != "200" ]] || fail "$path is served (HTTP 200)"
done
ok "/.env, /composer.json and /artisan are not served"

# Ownership: code read-only for the application, runtime directories writable, .env private.
[[ "$(stat -c '%U' "$APP_DIR/artisan")" == "root" ]] || fail "artisan is not owned by root"
[[ "$(stat -c '%U:%G %a' "$APP_DIR/.env")" == "root:agovena 640" ]] || fail ".env is $(stat -c '%U:%G %a' "$APP_DIR/.env"), expected root:agovena 640"
[[ "$(stat -c '%U' "$APP_DIR/storage")" == "agovena" ]] || fail "storage is not owned by agovena"
[[ "$(stat -c '%U' "$APP_DIR/bootstrap/cache")" == "agovena" ]] || fail "bootstrap/cache is not owned by agovena"
if [[ -n "$(find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -user root)" ]]; then
  find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -user root | sed -n 1,5p >&2
  fail "root-owned files in storage or bootstrap/cache"
fi
ok "ownership: code root, storage and bootstrap/cache agovena, .env root:agovena 640"

doctor="$(cd "$APP_DIR" && runuser -u agovena -- php artisan agovena:doctor --no-interaction 2>&1)" || {
  printf '%s\n' "$doctor" >&2
  fail "agovena:doctor exited non-zero"
}
printf '%s\n' "$doctor"
if grep -q 'FAIL' <<< "$doctor"; then
  fail "agovena:doctor reports FAIL"
fi
ok "agovena:doctor: all required checks pass"

(cd /tmp && runuser -u agovena -- php "$PROBE" queue) || fail "queue worker proof"
ok "queue: the running worker processed a job"
(cd /tmp && runuser -u agovena -- php "$PROBE" scheduler) || fail "scheduler proof"
ok "scheduler: the timer ran schedule:run"

if command -v getenforce > /dev/null 2>&1; then
  ok "SELinux: $(getenforce)"
  if [[ "$(getenforce)" == "Enforcing" ]]; then
    denials="$(ausearch -m avc -ts boot 2> /dev/null | grep -E 'comm="(php-fpm|nginx|httpd|php)"' || true)"
    if [[ -n "$denials" ]]; then
      printf '%s\n' "$denials" | tail -n 20 >&2
      fail "SELinux denied PHP-FPM or the web server something since boot"
    fi
    ok "SELinux: no denials for PHP-FPM, Nginx or Apache since boot"
  fi
fi

# count_lines PATTERN FILE: the number of lines of FILE that match PATTERN (basic regex), 0 when
# FILE is missing.
count_lines() {
  local count
  count="$(grep -c -- "$1" "$2" 2> /dev/null)" || true
  printf '%s' "${count:-0}"
}

# scan_secrets WHAT SECRET_FILE FILE...: fails when a value of SECRET_FILE appears in a FILE, and
# shows each matching line with the value replaced by *** (secret-scan.sh).
scan_secrets() {
  local what="$1" secrets="$2" report status=0 line files=""
  shift 2
  report="$(bash "$SCRIPT_DIR/secret-scan.sh" "$secrets" "$@")" || status=$?
  (( status == 0 )) && return 0
  printf '%s\n' "$report" >&2
  (( status == 1 )) || fail "could not scan for ${what}s (secret-scan.sh exit $status)"
  while IFS= read -r line; do
    [[ "$line" == /*: ]] && files+="${files:+, }${line%:}"
  done <<< "$report"
  fail "a $what appears in $files (matching lines above, the $what replaced by ***)"
}

# The exec trace (run-case.sh, containers) has the arguments of every command the installer or the
# guide started; the samples also cover services and processes started outside it.
if [[ -n "$SECRETS" && -f "$SECRETS" ]]; then
  scan_secrets password "$SECRETS" /var/log/agovena-install.log /var/tmp/ps-samples.log /var/tmp/exec-trace.log /var/tmp/install-output.log
  ok "no password in the installer log, its output, $(count_lines . /var/tmp/ps-samples.log) sampled process list lines or $(count_lines 'execve(' /var/tmp/exec-trace.log) traced commands ($(count_lines . "$SECRETS") secrets checked)"
fi

if [[ -n "$LOG_SECRETS" && -f "$LOG_SECRETS" ]]; then
  scan_secrets "setup link token" "$LOG_SECRETS" /var/log/agovena-install.log /var/tmp/ps-samples.log /var/tmp/exec-trace.log
  ok "no setup link token in the installer log, the process list samples or the exec trace ($(count_lines . "$LOG_SECRETS") tokens checked)"
fi

if [[ -f /var/log/agovena-install.log ]]; then
  [[ "$(stat -c '%a' /var/log/agovena-install.log)" == "600" ]] || fail "/var/log/agovena-install.log is not mode 600"
  ok "installer log is mode 600"
fi

printf 'All installation checks passed.\n'
