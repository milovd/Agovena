#!/usr/bin/env bash
# One case of the install-matrix workflow: install Agovena on one system with the installer or
# with the manual guide, then check the result with verify.sh.
#
#   run-case.sh container OS MODE WEBSERVER   in a systemd container of OS on this runner
#   run-case.sh host OS MODE WEBSERVER        directly on this machine (a GitHub VM runner)
#   run-case.sh vm OS MODE WEBSERVER          in the QEMU VM that boot-vm.sh started (SELinux on)
#
# OS: ubuntu-22.04 ubuntu-24.04 debian-12 debian-13 rocky-9 almalinux-9
# MODE: installer (scripts/install/install.sh --non-interactive, store set up on the command line,
#       run twice to prove it is repeatable), interactive (install.sh in a terminal driven by
#       interactive.exp: server questions only, ends with a setup link; then /install without the
#       link is refused, the link opens step 1, wizard-walk.php completes the web installer and
#       signs in to /admin; run three times: new install, unfinished install, installed store) or
#       manual (the code blocks of scripts/install/installation.md for OS and WEBSERVER)
# DIST: directory with the release archive, its SBOM and checksum.txt (default ./dist)
# PS_SAMPLE_INTERVAL: seconds between two process list samples (default 0.05)

set -Eeuo pipefail

TARGET="${1:?container|host}"
OS="${2:?os}"
MODE="${3:?installer|interactive|manual}"
WEBSERVER="${4:?nginx|apache}"
REPO="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../../.." && pwd)"
DIST="$(cd -- "${DIST:-$REPO/dist}" && pwd)"
OUT="${OUT:-$REPO/install-case}"
CONTAINER="agovena-install-$OS"
mkdir -p "$OUT"

# Files copied into the system go to /var/tmp: Debian 13 mounts a tmpfs on /tmp at boot, which
# hides files that docker cp writes there.
# A step that waits for input (a package asking a question) is stopped after STEP_LIMIT, so the job
# still collects diagnostics instead of running into the job timeout. timeout exits with 124.
STEP_LIMIT="${STEP_LIMIT:-25m}"
# Throwaway credentials for this test system only. They are listed in secrets.txt from the start,
# so annotate.py masks them in published log lines even when the case fails before verify.
OWNER_PASSWORD="Ci-$(od -An -tx1 -N12 /dev/urandom | tr -d ' \n')!x"
(umask 077 && printf '%s\n' "$OWNER_PASSWORD" > "$OUT/secrets.txt")
PS_SAMPLE_INTERVAL="${PS_SAMPLE_INTERVAL:-0.05}"
[[ "$PS_SAMPLE_INTERVAL" =~ ^[0-9]+(\.[0-9]+)?$ ]] || { echo "PS_SAMPLE_INTERVAL must be a number of seconds" >&2; exit 2; }

case "$OS" in
  ubuntu-22.04) IMAGE="ubuntu:22.04"; FAMILY="debian" ;;
  ubuntu-24.04) IMAGE="ubuntu:24.04"; FAMILY="debian" ;;
  debian-12) IMAGE="debian:12"; FAMILY="debian" ;;
  debian-13) IMAGE="debian:13"; FAMILY="debian" ;;
  rocky-9) IMAGE="rockylinux/rockylinux:9"; FAMILY="rhel" ;;
  almalinux-9) IMAGE="almalinux:9"; FAMILY="rhel" ;;
  *) echo "unknown OS $OS" >&2; exit 2 ;;
esac

# in_target CMD...: runs a command as root on the system under test. Variables named by
# set_target_env are passed through the environment, never as arguments (verify.sh samples the
# process list and fails when a password shows up there).
TARGET_ENV_NAMES=()
set_target_env() {
  local name
  for name in "${TARGET_ENV_NAMES[@]}"; do
    unset "$name"
  done
  TARGET_ENV_NAMES=()
  local pair
  for pair in "$@"; do
    export "${pair?}"
    TARGET_ENV_NAMES+=("${pair%%=*}")
  done
}
if [[ "$TARGET" == "container" ]]; then
  CI_ROOT="/ci"
  in_target() {
    local -a env_args=()
    local name
    for name in "${TARGET_ENV_NAMES[@]}"; do
      env_args+=(-e "$name")
    done
    docker exec "${env_args[@]}" "$CONTAINER" "$@"
  }
  copy_to_target() { docker cp "$1" "$CONTAINER:$2"; }
  # tty_command CMD...: the command that runs CMD on the system under test in a terminal (expect).
  tty_command() { TTY_COMMAND=(docker exec -it -e TERM=dumb "$CONTAINER" "$@"); }
elif [[ "$TARGET" == "vm" ]]; then
  CI_ROOT="/ci"
  VM_DIR="${VM_DIR:-$REPO/vm}"
  ssh_vm() {
    ssh -q -i "$VM_DIR/id_ed25519" -p "${VM_SSH_PORT:-2222}" -o StrictHostKeyChecking=no \
      -o UserKnownHostsFile=/dev/null -o BatchMode=yes root@127.0.0.1 "$@"
  }
  in_target() {
    # Variables travel in a root-only file, so they are not on the VM's command lines.
    local name command
    for name in "${TARGET_ENV_NAMES[@]}"; do
      printf 'export %s=%q\n' "$name" "${!name}"
    done | ssh_vm 'umask 077; cat > /var/tmp/ci-env'
    command="$(printf '%q ' "$@")"
    ssh_vm ". /var/tmp/ci-env; rm -f /var/tmp/ci-env; cd /root && $command"
  }
  copy_to_target() { ssh_vm "cat > $(printf '%q' "$2")" < "$1"; }
  tty_command() {
    TTY_COMMAND=(ssh -q -tt -i "$VM_DIR/id_ed25519" -p "${VM_SSH_PORT:-2222}" -o StrictHostKeyChecking=no
      -o UserKnownHostsFile=/dev/null -o BatchMode=yes root@127.0.0.1 "cd /root && TERM=dumb $(printf '%q ' "$@")")
  }
else
  CI_ROOT="$REPO"
  in_target() {
    local names
    names="$(IFS=,; printf '%s' "${TARGET_ENV_NAMES[*]}")"
    if [[ -n "$names" ]]; then
      sudo --preserve-env="$names" "$@"
    else
      sudo "$@"
    fi
  }
  copy_to_target() { sudo cp "$1" "$2"; }
  tty_command() { TTY_COMMAND=(sudo env TERM=dumb "$@"); }
fi

start_container() {
  local init="/sbin/init" packages
  if [[ "$FAMILY" == "rhel" ]]; then
    init="/usr/sbin/init"
    # pam_rootok: in these containers PAM cannot read the root account (pam_unix fails with
    # "could not obtain user info (root)"), so sudo refuses even root. On a real server root may
    # always use sudo; the SELinux VM cases prove that path with the unchanged PAM setup.
    packages="RUN dnf -y install systemd sudo procps-ng findutils util-linux hostname strace && dnf clean all && pwconv && sed -i '1a account sufficient pam_rootok.so' /etc/pam.d/sudo"
  else
    # tzdata: a real server has it; installed later it would stop apt with a timezone question.
    packages="RUN apt-get update && apt-get install -y --no-install-recommends systemd systemd-sysv dbus sudo procps tzdata strace && apt-get clean && rm -rf /var/lib/apt/lists/*"
  fi
  # A minimal system with systemd as PID 1 (plus strace for the exec trace). Everything else comes
  # from the steps under test.
  docker build -q -t "agovena-os-$OS" - > /dev/null <<EOF
FROM $IMAGE
ENV container=docker DEBIAN_FRONTEND=noninteractive
$packages
STOPSIGNAL SIGRTMIN+3
CMD ["$init"]
EOF
  docker rm -f "$CONTAINER" > /dev/null 2>&1 || true
  docker run -d --name "$CONTAINER" --privileged --cgroupns=host \
    -v /sys/fs/cgroup:/sys/fs/cgroup:rw --tmpfs /run --tmpfs /run/lock \
    --add-host store.example:127.0.0.1 \
    -v "$REPO:/ci:ro" -v "$DIST:/ci/dist:ro" \
    "agovena-os-$OS" > /dev/null
  local state=""
  for _ in $(seq 1 90); do
    state="$(docker exec "$CONTAINER" systemctl is-system-running 2> /dev/null || true)"
    case "$state" in running|degraded) break ;; esac
    sleep 1
  done
  echo "systemd in $OS container: ${state:-unknown}"
  case "$state" in running|degraded) ;; *) echo "systemd did not start" >&2; exit 1 ;; esac
}

prepare_host() {
  # GitHub's Ubuntu runner image ships MySQL, PHP from a PPA, Nginx and Apache. Remove them, so
  # the steps under test install everything themselves, as on a new server.
  sudo systemctl stop mysql nginx apache2 'php*-fpm' > /dev/null 2>&1 || true
  sudo DEBIAN_FRONTEND=noninteractive apt-get purge -y -q 'mysql-*' 'php*' 'nginx*' 'apache2*' 'libapache2-mod-php*' > /dev/null
  sudo DEBIAN_FRONTEND=noninteractive apt-get autoremove -y -q > /dev/null
  sudo rm -rf /var/lib/mysql /etc/mysql /etc/php /etc/nginx /etc/apache2 /var/www/agovena
  sudo rm -f /etc/apt/sources.list.d/ondrej-* /etc/apt/sources.list.d/*php*
  grep -q 'store.example' /etc/hosts || echo '127.0.0.1 store.example' | sudo tee -a /etc/hosts > /dev/null
  sudo mkdir -p /ci
  sudo rm -rf /ci/dist
  sudo ln -sfn "$DIST" /ci/dist
}

# The process list sampler runs from the start of the installation until verify, on the whole
# system (services and processes started outside the installer too). Its loop writes its PID, so
# stop_ps_sampler can end it before verify.sh runs its own checks.
SAMPLER_LOOP="echo \$\$ > /var/tmp/ps-sampler.pid; while :; do ps -eo args >> /var/tmp/ps-samples.log; sleep $PS_SAMPLE_INTERVAL; done"
start_ps_sampler() {
  if [[ "$TARGET" == "container" ]]; then
    docker exec -d "$CONTAINER" bash -c "$SAMPLER_LOOP"
  elif [[ "$TARGET" == "vm" ]]; then
    ssh_vm "nohup bash -c '$SAMPLER_LOOP' > /dev/null 2>&1 &"
  else
    sudo bash -c "nohup bash -c '$SAMPLER_LOOP' > /dev/null 2>&1 &"
  fi
  echo "process list sampler: every ${PS_SAMPLE_INTERVAL}s"
}

stop_ps_sampler() {
  # shellcheck disable=SC2016 # expands on the test system
  in_target bash -c '
    pid="$(cat /var/tmp/ps-sampler.pid 2> /dev/null || true)"
    [[ -n "$pid" ]] || exit 0
    kill "$pid" 2> /dev/null || exit 0
    while kill -0 "$pid" 2> /dev/null; do sleep 0.05; done
    echo "process list sampler stopped after $(wc -l < /var/tmp/ps-samples.log) lines"
  '
}

# Exec trace: the installer and the guide run under strace, which records the arguments of every
# command they start (no sampling gaps; environment values are not recorded). verify.sh fails when
# a password or setup link token is among them. Containers have strace in their image and the
# runner VM gets it from apt; the SELinux VMs keep their cloud image as it is and use strace only
# when the image has it (otherwise the sampler alone checks them).
TRACE=()
TRACE_STATE="off"
enable_exec_trace() {
  if [[ "$TARGET" == "host" ]] && ! command -v strace > /dev/null 2>&1; then
    { sudo apt-get update -q && sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -q --no-install-recommends strace; } > /dev/null || true
  fi
  if in_target bash -c 'command -v strace' > /dev/null 2>&1; then
    in_target rm -f /var/tmp/exec-trace.log
    TRACE=(strace -f -qq -A --seccomp-bpf -e trace=execve -s 4096 -o /var/tmp/exec-trace.log)
    TRACE_STATE="on"
    echo "exec trace: on (/var/tmp/exec-trace.log)"
  else
    echo "exec trace: off (no strace on this system)"
  fi
}

run_installer() {
  local archive
  archive="$(basename -- "$(find "$DIST" -maxdepth 1 -name 'agovena-*.tar.gz' -print -quit)")"
  # shellcheck disable=SC2054 # the commas belong to the --presets value
  local -a args=(--non-interactive --domain store.example --webserver "$WEBSERVER"
    --admin-name "CI Owner" --admin-email owner@example.com --store-name "CI Store"
    --timezone Europe/Brussels --currency EUR --locale en --presets physical,downloadable
    --packages mollie --firewall yes --archive "/ci/dist/$archive" --checksums /ci/dist/checksum.txt)

  echo "==> installer, first run"
  set_target_env "AGOVENA_ADMIN_PASSWORD=$OWNER_PASSWORD"
  in_target timeout "$STEP_LIMIT" "${TRACE[@]}" bash "$CI_ROOT/scripts/install/install.sh" "${args[@]}" 2>&1 | tee "$OUT/install-output.log"

  echo "==> installer, second run on the installed store (must change nothing and pass)"
  set_target_env
  in_target timeout "$STEP_LIMIT" "${TRACE[@]}" bash "$CI_ROOT/scripts/install/install.sh" "${args[@]}" 2>&1 | tee -a "$OUT/install-output.log"
  grep -q 'already installed' "$OUT/install-output.log" || { echo "second run did not detect the installed store" >&2; exit 1; }
  copy_to_target "$OUT/install-output.log" /var/tmp/install-output.log
}

# The setup link printed by an interactive run (exactly one per run).
setup_link_from() {
  local links
  links="$(grep -aoE 'http://store\.example/install\?token=[0-9a-f]{48}' "$1" | sort -u)"
  if [[ -z "$links" || "$(wc -l <<< "$links")" -ne 1 ]]; then
    echo "expected exactly one setup link in $1, found: ${links:-none}" >&2
    return 1
  fi
  printf '%s' "$links"
}

# check_install_page EXPECTED_STATUS [LINK]: GET /install (or the link, without following the
# redirect) on the system under test. The link travels in a curl config file, never as an argument.
check_install_page() {
  local expected="$1" link="${2:-}"
  set_target_env "CHECK_LINK=$link" "CHECK_EXPECTED=$expected"
  # shellcheck disable=SC2016 # expands on the test system
  in_target bash -c '
    set -euo pipefail
    url="${CHECK_LINK:-http://store.example/install}"
    code="$(curl -s -o /var/tmp/install-page.html -w "%{http_code} %{redirect_url}" --config <(printf "url = \"%s\"\n" "$url"))"
    if [[ "$code" != "$CHECK_EXPECTED"* ]]; then
      head -c 1500 /var/tmp/install-page.html >&2 || true
      echo "GET /install${CHECK_LINK:+ with the setup link} answered \"$code\", expected $CHECK_EXPECTED" >&2
      exit 1
    fi
    printf "%s\n" "$code" | sed -E "s/token=[0-9a-f]+/token=<hidden>/"
  '
  set_target_env
}

# Failed checks of the interactive case land in a log that annotate.py publishes: job logs need a
# signed-in user, annotations do not.
CHECKS_LOG="$OUT/interactive-checks.log"
check_failed() {
  printf 'INTERACTIVE CHECK FAILED: %s\n' "$*" | tee -a "$CHECKS_LOG" >&2
  exit 1
}
check_ok() {
  printf 'ok: %s\n' "$*" | tee -a "$CHECKS_LOG"
}

run_interactive() {
  local archive
  archive="$(basename -- "$(find "$DIST" -maxdepth 1 -name 'agovena-*.tar.gz' -print -quit)")"
  if ! command -v expect > /dev/null 2>&1; then
    sudo apt-get update -q > /dev/null
    sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -q --no-install-recommends expect > /dev/null
  fi
  local -a args=(--archive "/ci/dist/$archive" --checksums /ci/dist/checksum.txt)
  tty_command "${TRACE[@]}" bash "$CI_ROOT/scripts/install/install.sh" "${args[@]}"
  export ANSWER_DOMAIN=store.example ANSWER_WEBSERVER="$WEBSERVER" ANSWER_FIREWALL=yes

  echo "==> installer in a terminal, first run (server questions only, ends with a setup link)"
  expect "$REPO/.github/scripts/install/interactive.exp" "${TTY_COMMAND[@]}" 2>&1 | tee "$OUT/install-run1.log"
  local link_a link_b
  link_a="$(setup_link_from "$OUT/install-run1.log" 2>> "$CHECKS_LOG")" || check_failed "the first run did not print exactly one setup link"
  echo "setup link printed: http://store.example/install?token=<hidden>"
  check_install_page 403 >> "$CHECKS_LOG" 2>&1 || check_failed "/install without the setup link did not answer 403"
  # shellcheck disable=SC2016 # expands on the test system
  in_target bash -c 'grep -q "Open your setup link" /var/tmp/install-page.html && grep -q "php artisan agovena:setup-link" /var/tmp/install-page.html' \
    || check_failed "/install without the link does not show the setup link page"
  check_ok "/install without the setup link answers 403 with the setup link page"
  # shellcheck disable=SC2016 # expands on the test system
  in_target bash -c 'f=/var/www/agovena/storage/app/agovena/setup-token.json; [[ "$(stat -c "%U %a" "$f")" == "agovena 600" ]] || { stat -c "%U %a" "$f" >&2; exit 1; }' \
    >> "$CHECKS_LOG" 2>&1 || check_failed "setup-token.json is not agovena 600 (owner and mode above)"
  check_ok "the token file belongs to agovena, mode 600"
  check_install_page "302 http://store.example/install" "$link_a" >> "$CHECKS_LOG" 2>&1 \
    || check_failed "the setup link did not answer 302 to /install"
  check_ok "the setup link opens the installer (302 to /install, token dropped from the URL)"

  echo "==> installer in a terminal, second run on the unfinished installation (prints a new link)"
  expect "$REPO/.github/scripts/install/interactive.exp" "${TTY_COMMAND[@]}" 2>&1 | tee "$OUT/install-run2.log"
  link_b="$(setup_link_from "$OUT/install-run2.log" 2>> "$CHECKS_LOG")" || check_failed "the second run did not print exactly one setup link"
  [[ "$link_b" != "$link_a" ]] || check_failed "the second run printed the same setup link"
  check_install_page 403 "$link_a" >> "$CHECKS_LOG" 2>&1 || check_failed "the first link still answers after the second run"
  check_ok "the first link no longer works after the second run"

  echo "==> web installer through the new setup link, then sign in to /admin"
  copy_to_target "$REPO/.github/scripts/install/wizard-walk.php" /var/tmp/wizard-walk.php
  set_target_env "WALK_LINK=$link_b" "WALK_EMAIL=owner@example.com" "WALK_PASSWORD=$OWNER_PASSWORD"
  in_target php /var/tmp/wizard-walk.php 2>&1 | tee "$OUT/wizard-walk.log"
  set_target_env
  local packages
  # shellcheck disable=SC2016 # expands on the test system
  packages="$(in_target bash -c 'cd /var/www/agovena && runuser -u agovena -- php artisan agovena:packages:verify --no-interaction')"
  printf '%s\n' "$packages"
  grep -F 'module downloads' > /dev/null <<< "$packages" \
    || check_failed "the downloadable preset of the web installer did not download the downloads Module"
  check_ok "the web installer downloaded the Module of the chosen preset (downloads)"

  echo "==> installer in a terminal, third run on the installed store (keeps it, prints no link)"
  expect "$REPO/.github/scripts/install/interactive.exp" "${TTY_COMMAND[@]}" 2>&1 | tee "$OUT/install-run3.log"
  grep -q 'already installed' "$OUT/install-run3.log" || check_failed "third run did not detect the installed store"
  if grep -aqE 'install\?token=' "$OUT/install-run3.log"; then
    check_failed "third run printed a setup link for an installed store"
  fi
  # shellcheck disable=SC2016 # expands on the test system
  in_target bash -c '[[ ! -e /var/www/agovena/storage/app/agovena/setup-token.json ]]' \
    || check_failed "a setup-token.json remains after the installation"
  check_ok "the installed store keeps its data, no new setup link, no token file"

  cat "$OUT/install-run1.log" "$OUT/install-run2.log" "$OUT/install-run3.log" > "$OUT/install-output.log"
  # The terminal output holds the links by design; verify.sh checks they never reach the log file.
  printf '%s\n%s\n' "${link_a##*=}" "${link_b##*=}" > "$OUT/terminal-secrets.txt"
}

run_manual() {
  echo "==> manual guide for $OS with $WEBSERVER"
  # shellcheck disable=SC2016 # $CI_OWNER_PASSWORD expands on the test system
  python3 "$REPO/scripts/install/docblocks.py" script "$REPO/scripts/install/installation.md" \
    --os "$OS" --webserver "$WEBSERVER" \
    --sub 'https://github.com/milovd/Agovena/releases/latest/download' 'file:///ci/dist' \
    --sub "read -rsp 'Owner password: ' OWNER_PASSWORD && echo" 'OWNER_PASSWORD="$CI_OWNER_PASSWORD"' \
    > "$OUT/manual.sh"
  copy_to_target "$OUT/manual.sh" /var/tmp/manual.sh
  set_target_env "CI_OWNER_PASSWORD=$OWNER_PASSWORD"
  in_target timeout "$STEP_LIMIT" "${TRACE[@]}" bash /var/tmp/manual.sh 2>&1 | tee "$OUT/manual-output.log"
}

verify() {
  echo "==> verify"
  set_target_env
  local db_password
  db_password="$(in_target sed -n 's/^DB_PASSWORD=//p' /var/www/agovena/.env | tr -d "'\"")"
  (umask 077 && printf '%s\n%s\n' "$OWNER_PASSWORD" "$db_password" > "$OUT/secrets.txt")
  copy_to_target "$OUT/secrets.txt" /var/tmp/secrets.txt
  local -a extra=()
  if [[ -f "$OUT/terminal-secrets.txt" ]]; then
    copy_to_target "$OUT/install-output.log" /var/tmp/install-output.log
    copy_to_target "$OUT/terminal-secrets.txt" /var/tmp/terminal-secrets.txt
    extra=(/var/tmp/terminal-secrets.txt)
  fi
  in_target bash "$CI_ROOT/.github/scripts/install/verify.sh" "$WEBSERVER" /var/tmp/secrets.txt "${extra[@]}" 2>&1 | tee "$OUT/verify-output.log"
}

diagnose() {
  set +e
  set_target_env
  {
    echo "### journal (errors)"
    in_target journalctl -p err -n 60 --no-pager
    echo "### failed units"
    in_target systemctl --failed --no-pager
    echo "### laravel.log"
    in_target bash -c 'tail -n 60 /var/www/agovena/storage/logs/laravel.log 2>/dev/null'
    echo "### web server error logs"
    in_target bash -c 'tail -n 30 /var/log/nginx/error.log /var/log/apache2/error.log /var/log/httpd/error_log /var/log/php*-fpm.log /var/log/php-fpm/error.log 2>/dev/null'
  } > "$OUT/diagnostics.log" 2>&1
  python3 "$REPO/.github/scripts/install/annotate.py" --mask "$OUT/secrets.txt" --mask "$OUT/terminal-secrets.txt" "$OS $MODE $WEBSERVER" \
    "$OUT"/interactive-checks.log "$OUT"/install-output.log "$OUT"/install-run*.log "$OUT"/wizard-walk.log \
    "$OUT"/manual-output.log "$OUT"/verify-output.log "$OUT"/diagnostics.log
}

on_exit() {
  local status=$?
  if (( status != 0 )); then
    diagnose
  fi
  exit "$status"
}
trap on_exit EXIT

case "$TARGET" in
  container) start_container ;;
  host) prepare_host ;;
  vm) ;;
  *) echo "unknown target $TARGET" >&2; exit 2 ;;
esac
start_ps_sampler
enable_exec_trace
case "$MODE" in
  installer) run_installer ;;
  interactive) run_interactive ;;
  manual) run_manual ;;
  *) echo "unknown mode $MODE" >&2; exit 2 ;;
esac
stop_ps_sampler
verify
echo "PASS: $OS $MODE $WEBSERVER ($TARGET)"
# One public line per passed case (annotations need no sign-in, job logs do): what the password
# check covered.
if [[ -n "${GITHUB_ACTIONS:-}" ]]; then
  covered="exec trace $TRACE_STATE"
  while IFS= read -r line; do
    [[ "$line" == "ok: no password"* || "$line" == "ok: no setup link token"* ]] && covered+="; ${line#ok: }"
  done < "$OUT/verify-output.log"
  echo "::notice title=$OS $MODE $WEBSERVER ($TARGET)::$covered"
fi
