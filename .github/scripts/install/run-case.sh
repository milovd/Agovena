#!/usr/bin/env bash
# One case of the install-matrix workflow: install Agovena on one system with the installer or
# with the manual guide, then check the result with verify.sh.
#
#   run-case.sh container OS MODE WEBSERVER   in a systemd container of OS on this runner
#   run-case.sh host OS MODE WEBSERVER        directly on this machine (a GitHub VM runner)
#   run-case.sh vm OS MODE WEBSERVER          in the QEMU VM that boot-vm.sh started (SELinux on)
#
# OS: ubuntu-22.04 ubuntu-24.04 debian-12 debian-13 rocky-9 almalinux-9
# MODE: installer (scripts/install/install.sh, run twice to prove it is repeatable) or manual
#       (the code blocks of scripts/install/installation.md for OS and WEBSERVER)
# DIST: directory with the release archive, its SBOM and checksum.txt (default ./dist)

set -Eeuo pipefail

TARGET="${1:?container|host}"
OS="${2:?os}"
MODE="${3:?installer|manual}"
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
# Throwaway credentials for this test system only.
OWNER_PASSWORD="Ci-$(od -An -tx1 -N12 /dev/urandom | tr -d ' \n')!x"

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
fi

start_container() {
  local init="/sbin/init" packages
  if [[ "$FAMILY" == "rhel" ]]; then
    init="/usr/sbin/init"
    # pam_rootok: in these containers PAM cannot read the root account (pam_unix fails with
    # "could not obtain user info (root)"), so sudo refuses even root. On a real server root may
    # always use sudo; the SELinux VM cases prove that path with the unchanged PAM setup.
    packages="RUN dnf -y install systemd sudo procps-ng findutils util-linux hostname && dnf clean all && pwconv && sed -i '1a account sufficient pam_rootok.so' /etc/pam.d/sudo"
  else
    # tzdata: a real server has it; installed later it would stop apt with a timezone question.
    packages="RUN apt-get update && apt-get install -y --no-install-recommends systemd systemd-sysv dbus sudo procps tzdata && apt-get clean && rm -rf /var/lib/apt/lists/*"
  fi
  # A minimal system with systemd as PID 1. Everything else comes from the steps under test.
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

start_ps_sampler() {
  # Samples the process list during the installation; verify.sh checks no password shows up.
  if [[ "$TARGET" == "container" ]]; then
    docker exec -d "$CONTAINER" bash -c 'while :; do ps -eo args >> /var/tmp/ps-samples.log; sleep 0.2; done'
  elif [[ "$TARGET" == "vm" ]]; then
    ssh_vm 'nohup bash -c "while :; do ps -eo args >> /var/tmp/ps-samples.log; sleep 0.2; done" > /dev/null 2>&1 &'
  else
    sudo bash -c 'nohup bash -c "while :; do ps -eo args >> /var/tmp/ps-samples.log; sleep 0.2; done" > /dev/null 2>&1 &'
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
  in_target timeout "$STEP_LIMIT" bash "$CI_ROOT/scripts/install/install.sh" "${args[@]}" 2>&1 | tee "$OUT/install-output.log"

  echo "==> installer, second run on the installed store (must change nothing and pass)"
  set_target_env
  in_target timeout "$STEP_LIMIT" bash "$CI_ROOT/scripts/install/install.sh" "${args[@]}" 2>&1 | tee -a "$OUT/install-output.log"
  grep -q 'already installed' "$OUT/install-output.log" || { echo "second run did not detect the installed store" >&2; exit 1; }
  copy_to_target "$OUT/install-output.log" /var/tmp/install-output.log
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
  in_target timeout "$STEP_LIMIT" bash /var/tmp/manual.sh 2>&1 | tee "$OUT/manual-output.log"
}

verify() {
  echo "==> verify"
  set_target_env
  local db_password
  db_password="$(in_target sed -n 's/^DB_PASSWORD=//p' /var/www/agovena/.env | tr -d "'\"")"
  printf '%s\n%s\n' "$OWNER_PASSWORD" "$db_password" > "$OUT/secrets.txt"
  copy_to_target "$OUT/secrets.txt" /var/tmp/secrets.txt
  in_target bash "$CI_ROOT/.github/scripts/install/verify.sh" "$WEBSERVER" /var/tmp/secrets.txt 2>&1 | tee "$OUT/verify-output.log"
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
  python3 "$REPO/.github/scripts/install/annotate.py" "$OS $MODE $WEBSERVER" \
    "$OUT"/install-output.log "$OUT"/manual-output.log "$OUT"/verify-output.log "$OUT"/diagnostics.log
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
if [[ "$MODE" == "installer" ]]; then
  run_installer
else
  run_manual
fi
verify
echo "PASS: $OS $MODE $WEBSERVER ($TARGET)"
