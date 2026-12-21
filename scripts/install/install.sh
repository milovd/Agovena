#!/usr/bin/env bash
# Agovena server installer.
#
# Installs the newest published Agovena release on a supported Linux server: PHP-FPM, MariaDB,
# Nginx or Apache, the application, a queue worker, the scheduler, optional HTTPS and firewall
# rules. It asks its questions first, shows a summary, and only then changes the server.
#
#   sudo bash install.sh                 interactive: server questions only, ends with a one-time
#                                        setup link that opens the web installer for the store
#   sudo bash install.sh --help          all options, including the non-interactive mode
#
# Safe to run again: existing data, .env values, the database password and APP_KEY are kept.
# Passwords are read from hidden prompts, environment variables or files, never from options,
# and are never written to the log (/var/log/agovena-install.log). Neither is the setup link.

set -Eeuo pipefail
umask 022

readonly INSTALLER_VERSION="1.1.0"
# From this Core version the installer can pass the owner password through standard input
# (agovena:install --password-file=-) and create the setup link (agovena:setup-link).
readonly MIN_CORE_VERSION="0.1.0"
readonly DEFAULT_RELEASE_BASE="https://github.com/milovd/Agovena/releases"
readonly LOG_FILE_DEFAULT="/var/log/agovena-install.log"

# ---------------------------------------------------------------------------------------------
# Settings (flags override environment variables, which override defaults)
# ---------------------------------------------------------------------------------------------

APP_DIR="${AGOVENA_APP_DIR:-/var/www/agovena}"
APP_USER="agovena"
DOMAIN="${AGOVENA_DOMAIN:-}"
WEBSERVER="${AGOVENA_WEBSERVER:-}"
DB_MODE="${AGOVENA_DATABASE:-}"
DB_HOST="${AGOVENA_DB_HOST:-}"
DB_PORT="${AGOVENA_DB_PORT:-}"
DB_NAME="${AGOVENA_DB_NAME:-}"
DB_USER="${AGOVENA_DB_USER:-}"
DB_PASSWORD="${AGOVENA_DB_PASSWORD:-}"
DB_PASSWORD_FILE="${AGOVENA_DB_PASSWORD_FILE:-}"
ADMIN_NAME="${AGOVENA_ADMIN_NAME:-}"
ADMIN_EMAIL="${AGOVENA_ADMIN_EMAIL:-}"
ADMIN_PASSWORD="${AGOVENA_ADMIN_PASSWORD:-}"
ADMIN_PASSWORD_FILE="${AGOVENA_ADMIN_PASSWORD_FILE:-}"
STORE_NAME="${AGOVENA_STORE_NAME:-}"
LOCALE="${AGOVENA_LOCALE:-}"
CURRENCY="${AGOVENA_CURRENCY:-}"
TIMEZONE="${AGOVENA_TIMEZONE:-}"
PRESETS="${AGOVENA_PRESETS-}"
PACKAGES="${AGOVENA_PACKAGES-}"
STORE_SETUP="${AGOVENA_STORE_SETUP:-}"
SSL="${AGOVENA_SSL:-}"
SSL_EMAIL="${AGOVENA_SSL_EMAIL:-}"
FIREWALL="${AGOVENA_FIREWALL:-}"
RELEASE="${AGOVENA_RELEASE:-latest}"
RELEASE_BASE="${AGOVENA_RELEASE_BASE:-$DEFAULT_RELEASE_BASE}"
ARCHIVE_FILE="${AGOVENA_ARCHIVE:-}"
CHECKSUM_FILE="${AGOVENA_CHECKSUMS:-}"
LOG_FILE="${AGOVENA_INSTALL_LOG:-$LOG_FILE_DEFAULT}"
# The passwords now live in shell variables only. Removed from the environment, they are not
# inherited by the commands the installer starts (package managers, PHP as the agovena user), so
# they never show up in /proc/PID/environ or ps e of those processes.
unset AGOVENA_DB_PASSWORD AGOVENA_ADMIN_PASSWORD
INTERACTIVE=1
ASSUME_YES=0
# The one-time setup link (web store setup). Shown on the terminal only, never logged.
SETUP_LINK=""
TEE_PID=""

# Detected later.
OS_KEY=""
OS_NAME=""
OS_FAMILY=""
PHP_VERSION=""
WEB_USER=""
FPM_SERVICE=""
FPM_POOL_FILE=""
FPM_SOCKET=""
WEB_SERVICE=""
ALREADY_INSTALLED=0
EXISTING_ENV=0
RELEASE_VERSION=""
WORK_DIR=""
CURRENT_STEP="start"
SCHEME="http"

# ---------------------------------------------------------------------------------------------
# Output, errors and logging
# ---------------------------------------------------------------------------------------------

if [[ -t 1 ]]; then
  C_BOLD=$'\033[1m'; C_RED=$'\033[31m'; C_GREEN=$'\033[32m'; C_YELLOW=$'\033[33m'; C_RESET=$'\033[0m'
else
  C_BOLD=""; C_RED=""; C_GREEN=""; C_YELLOW=""; C_RESET=""
fi

info() { printf '%s\n' "$*"; }
warn() { printf '%sWarning:%s %s\n' "$C_YELLOW" "$C_RESET" "$*" >&2; }
die() {
  printf '%sError:%s %s\n' "$C_RED" "$C_RESET" "$*" >&2
  exit 1
}
step() {
  CURRENT_STEP="$1"
  printf '\n%s==> %s%s\n' "$C_BOLD" "$1" "$C_RESET"
}

on_error() {
  local code=$? line=$1
  printf '\n%sThe installation stopped.%s Step "%s" failed (exit code %s, %s line %s).\n' \
    "$C_RED" "$C_RESET" "$CURRENT_STEP" "$code" "$(basename -- "${BASH_SOURCE[1]:-install.sh}")" "$line" >&2
  printf 'The full output is in %s. Fix the cause and run the installer again: finished steps are skipped or repeated safely.\n' "$LOG_FILE" >&2
  exit "$code"
}
trap 'on_error $LINENO' ERR

cleanup() {
  if [[ -n "$WORK_DIR" && -d "$WORK_DIR" ]]; then
    rm -rf -- "$WORK_DIR"
  fi
}
trap cleanup EXIT

# Runs a command quietly: its output goes to the log only, and is shown when it fails.
run() {
  local status=0 output
  output="$("$@" 2>&1)" || status=$?
  if [[ -n "$output" ]]; then
    printf '%s\n' "$output" >> "$LOG_FILE"
  fi
  if (( status != 0 )); then
    printf '%s\n' "$output" | tail -n 30 >&2
    printf 'Command failed: %s\n' "$*" >&2
    return "$status"
  fi
}

usage() {
  cat <<'USAGE'
Agovena installer

Usage: sudo bash install.sh [options]

Without options the installer asks the server questions in the terminal, installs everything and
ends with a one-time setup link. Open that link in your browser to set up the store in the web
installer: owner account, store name, what you sell, region, branding and Theme.

With --non-interactive it uses the options and environment variables below and the defaults for
everything else, and also sets up the store on the command line (--store-setup cli).

Store setup
  --store-setup web|cli     web: end with a setup link for the web installer (default when
                            interactive). cli: create the owner and the store here with the
                            options below (default with --non-interactive).

Store (only with --store-setup cli)
  --store-name NAME         Store name (default: the domain)
  --admin-name NAME         Name of the owner account (default: Store owner)
  --admin-email EMAIL       Email address of the owner account
  --admin-password-file F   Read the owner password from file F (or AGOVENA_ADMIN_PASSWORD)
  --locale en|nl            Default language (default: en)
  --currency CODE           Base currency (default: EUR)
  --timezone ZONE           Store timezone, for example Europe/Brussels (default: UTC)
  --presets LIST            Store presets, comma-separated: physical, digital, downloadable,
                            hosting, subscriptions, events, custom (default: physical)

Server
  --domain NAME             Domain name of the store, for example store.example.com
  --webserver nginx|apache  Web server (default: nginx)
  --database local|existing New local MariaDB database, or an existing one (default: local)
  --db-host HOST            Existing database host (default: 127.0.0.1)
  --db-port PORT            Existing database port (default: 3306)
  --db-name NAME            Database name (default: agovena)
  --db-user USER            Database user (default: agovena)
  --db-password-file F      Existing database password from file F (or AGOVENA_DB_PASSWORD)
  --ssl yes|no              Request a Let's Encrypt certificate with Certbot (default: no)
  --ssl-email EMAIL         Email address for Let's Encrypt (default with --store-setup cli:
                            the owner email)
  --firewall yes|no         Allow SSH, HTTP and HTTPS and turn on the firewall (default: no
                            with --non-interactive)
  --packages LIST           Extra Modules or Extensions to install, comma-separated package ids,
                            for example mollie,stripe (default: none)

Release
  --release vX.Y.Z          Install this release instead of the latest one
  --archive FILE            Install from a downloaded release archive (needs --checksums;
                            the SBOM must be next to the archive)
  --checksums FILE          checksum.txt of that release

Other
  --non-interactive, -n     Do not ask questions
  --yes, -y                 Do not ask for confirmation before changing the server
  --help, -h                Show this help

Every option also has an environment variable: AGOVENA_STORE_SETUP, AGOVENA_DOMAIN, AGOVENA_WEBSERVER, AGOVENA_DATABASE,
AGOVENA_DB_HOST, AGOVENA_DB_PORT, AGOVENA_DB_NAME, AGOVENA_DB_USER, AGOVENA_DB_PASSWORD,
AGOVENA_ADMIN_NAME, AGOVENA_ADMIN_EMAIL, AGOVENA_ADMIN_PASSWORD, AGOVENA_STORE_NAME, AGOVENA_LOCALE,
AGOVENA_CURRENCY, AGOVENA_TIMEZONE, AGOVENA_PRESETS, AGOVENA_PACKAGES, AGOVENA_SSL, AGOVENA_SSL_EMAIL,
AGOVENA_FIREWALL, AGOVENA_RELEASE, AGOVENA_ARCHIVE, AGOVENA_CHECKSUMS.

A lost or expired setup link can be replaced on the server:
  sudo -u agovena php /var/www/agovena/artisan agovena:setup-link

Supported systems: Ubuntu 22.04 and 24.04, Debian 12 and 13, Rocky Linux 9 and AlmaLinux 9.
Log file: /var/log/agovena-install.log (no passwords, no setup link).
USAGE
}

need_value() {
  [[ $# -ge 2 && -n "$2" ]] || die "Option $1 needs a value. Run with --help for the options."
}

parse_args() {
  while [[ $# -gt 0 ]]; do
    case "$1" in
      --domain) need_value "$@"; DOMAIN="$2"; shift 2 ;;
      --store-name) need_value "$@"; STORE_NAME="$2"; shift 2 ;;
      --admin-name) need_value "$@"; ADMIN_NAME="$2"; shift 2 ;;
      --admin-email) need_value "$@"; ADMIN_EMAIL="$2"; shift 2 ;;
      --admin-password-file) need_value "$@"; ADMIN_PASSWORD_FILE="$2"; shift 2 ;;
      --locale) need_value "$@"; LOCALE="$2"; shift 2 ;;
      --currency) need_value "$@"; CURRENCY="$2"; shift 2 ;;
      --timezone) need_value "$@"; TIMEZONE="$2"; shift 2 ;;
      --presets) [[ $# -ge 2 ]] || die "Option $1 needs a value."; PRESETS="$2"; shift 2 ;;
      --packages) [[ $# -ge 2 ]] || die "Option $1 needs a value."; PACKAGES="$2"; shift 2 ;;
      --store-setup) need_value "$@"; STORE_SETUP="$2"; shift 2 ;;
      --webserver) need_value "$@"; WEBSERVER="$2"; shift 2 ;;
      --database) need_value "$@"; DB_MODE="$2"; shift 2 ;;
      --db-host) need_value "$@"; DB_HOST="$2"; shift 2 ;;
      --db-port) need_value "$@"; DB_PORT="$2"; shift 2 ;;
      --db-name) need_value "$@"; DB_NAME="$2"; shift 2 ;;
      --db-user) need_value "$@"; DB_USER="$2"; shift 2 ;;
      --db-password-file) need_value "$@"; DB_PASSWORD_FILE="$2"; shift 2 ;;
      --ssl) need_value "$@"; SSL="$2"; shift 2 ;;
      --ssl-email) need_value "$@"; SSL_EMAIL="$2"; shift 2 ;;
      --firewall) need_value "$@"; FIREWALL="$2"; shift 2 ;;
      --release) need_value "$@"; RELEASE="$2"; shift 2 ;;
      --archive) need_value "$@"; ARCHIVE_FILE="$2"; shift 2 ;;
      --checksums) need_value "$@"; CHECKSUM_FILE="$2"; shift 2 ;;
      --non-interactive|-n) INTERACTIVE=0; shift ;;
      --yes|-y) ASSUME_YES=1; shift ;;
      --help|-h) usage; exit 0 ;;
      --admin-password|--db-password|--password)
        die "Passwords are not accepted as options because other users can read them in the process list. Use $1-file, the matching AGOVENA_ environment variable or the prompt." ;;
      *) die "Unknown option: $1. Run with --help for the options." ;;
    esac
  done
}

# ---------------------------------------------------------------------------------------------
# Small helpers
# ---------------------------------------------------------------------------------------------

lower() { printf '%s' "$1" | tr '[:upper:]' '[:lower:]'; }

# version_ge A B: true when version A >= B (numeric MAJOR.MINOR.PATCH).
version_ge() {
  local IFS=.
  local -a a b
  read -r -a a <<< "$1"
  read -r -a b <<< "$2"
  local i
  for i in 0 1 2; do
    local x="${a[i]:-0}" y="${b[i]:-0}"
    if (( 10#$x > 10#$y )); then return 0; fi
    if (( 10#$x < 10#$y )); then return 1; fi
  done
  return 0
}

valid_domain() {
  [[ "$1" =~ ^([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,63}$ ]]
}

valid_email() {
  [[ "$1" =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]]
}

# The rules of Core's PasswordPolicy: at least 10 characters with upper and lower case letters,
# a number and a symbol.
password_problem() {
  local pw="$1"
  if (( ${#pw} < 10 )); then printf 'at least 10 characters'; return 0; fi
  if [[ ! "$pw" =~ [A-Z] ]]; then printf 'an uppercase letter'; return 0; fi
  if [[ ! "$pw" =~ [a-z] ]]; then printf 'a lowercase letter'; return 0; fi
  if [[ ! "$pw" =~ [0-9] ]]; then printf 'a number'; return 0; fi
  if [[ ! "$pw" =~ [^A-Za-z0-9] ]]; then printf 'a symbol'; return 0; fi
  return 1
}

valid_timezone() {
  local tz="$1"
  [[ "$tz" =~ ^[A-Za-z][A-Za-z0-9_+-]*(/[A-Za-z0-9_+-]+)*$ ]] || return 1
  if [[ -d /usr/share/zoneinfo && "$tz" != "UTC" ]]; then
    [[ -f "/usr/share/zoneinfo/$tz" ]] || return 1
  fi
  return 0
}

valid_list() {
  [[ -z "$1" || "$1" =~ ^[a-z][a-z0-9-]*(,[a-z][a-z0-9-]*)*$ ]]
}

valid_presets() {
  local list="$1" p
  [[ -z "$list" ]] && return 0
  valid_list "$list" || return 1
  local IFS=,
  for p in $list; do
    case "$p" in
      physical|digital|downloadable|hosting|subscriptions|events|custom) ;;
      *) return 1 ;;
    esac
  done
  return 0
}

yes_no() {
  case "$(lower "$1")" in
    y|yes|j|ja|true|1) printf 'yes' ;;
    n|no|nee|false|0) printf 'no' ;;
    *) printf '' ;;
  esac
}

# read_secret_file FILE VAR: reads the first line of FILE into the variable named VAR.
read_secret_file() {
  local file="$1" value=""
  [[ -r "$file" ]] || die "Cannot read the password file $file."
  IFS= read -r value < "$file" || true
  printf -v "$2" '%s' "$value"
}

# Prompts. Answers are read from the terminal and never echoed into the log by the installer.
ask() {
  local prompt="$1" default="${2:-}" answer
  if [[ -n "$default" ]]; then
    read -r -p "$prompt [$default]: " answer
  else
    read -r -p "$prompt: " answer
  fi
  printf '%s' "${answer:-$default}"
}

ask_secret() {
  local prompt="$1" answer
  read -r -s -p "$prompt: " answer
  printf '\n' >&2
  printf '%s' "$answer"
}

ask_choice() {
  local prompt="$1" default="$2" answer
  shift 2
  while true; do
    answer="$(lower "$(ask "$prompt ($*)" "$default")")"
    local option
    for option in "$@"; do
      if [[ "$answer" == "$option" ]]; then
        printf '%s' "$answer"
        return 0
      fi
    done
    printf 'Choose one of: %s\n' "$*" >&2
  done
}

ask_yes_no() {
  local prompt="$1" default="$2" answer
  while true; do
    answer="$(yes_no "$(ask "$prompt (yes/no)" "$default")")"
    if [[ -n "$answer" ]]; then
      printf '%s' "$answer"
      return 0
    fi
    printf 'Answer yes or no.\n' >&2
  done
}

# .env editing without external commands, so values (including passwords) never appear in the
# process list. env_get prints the value of KEY without surrounding quotes.
env_get() {
  local key="$1" file="$2" line value
  [[ -f "$file" ]] || return 0
  while IFS= read -r line || [[ -n "$line" ]]; do
    if [[ "$line" == "$key="* ]]; then
      value="${line#"$key="}"
      if [[ "$value" == \"*\" && ${#value} -ge 2 ]]; then
        value="${value:1:${#value}-2}"
        value="${value//\\\"/\"}"
        value="${value//\\\\/\\}"
      elif [[ "$value" == \'*\' && ${#value} -ge 2 ]]; then
        value="${value:1:${#value}-2}"
      fi
      printf '%s' "$value"
      return 0
    fi
  done < "$file"
  return 0
}

# env_set KEY VALUE FILE: VALUE is written as is (quote it yourself when needed).
env_set() {
  local key="$1" value="$2" file="$3" line found=0 content=""
  while IFS= read -r line || [[ -n "$line" ]]; do
    if [[ "$line" == "$key="* ]]; then
      if (( found == 0 )); then
        content+="$key=$value"$'\n'
        found=1
      fi
    else
      content+="$line"$'\n'
    fi
  done < "$file"
  if (( found == 0 )); then
    content+="$key=$value"$'\n'
  fi
  printf '%s' "$content" > "$file"
}

# Quote a value for .env: single quotes when possible (no interpolation), otherwise double quotes.
env_quote() {
  local value="$1"
  if [[ "$value" =~ ^[A-Za-z0-9._@:/+-]*$ ]]; then
    printf '%s' "$value"
  elif [[ "$value" != *"'"* ]]; then
    printf "'%s'" "$value"
  else
    value="${value//\\/\\\\}"
    value="${value//\"/\\\"}"
    printf '"%s"' "$value"
  fi
}

random_hex() {
  od -An -tx1 -N"$1" /dev/urandom | tr -d ' \n'
}

as_app() {
  (cd "$APP_DIR" && runuser -u "$APP_USER" -- env HOME="$APP_DIR/storage" "$@")
}

artisan() {
  as_app php artisan "$@" --no-interaction
}

pkg_install() {
  if [[ "$OS_FAMILY" == "debian" ]]; then
    run env DEBIAN_FRONTEND=noninteractive apt-get install -y -q "$@"
  else
    run dnf -y -q install "$@"
  fi
}

# ---------------------------------------------------------------------------------------------
# Preflight
# ---------------------------------------------------------------------------------------------

detect_os() {
  # AGOVENA_OS_RELEASE_FILE exists for the installer's own tests.
  local os_release="${AGOVENA_OS_RELEASE_FILE:-/etc/os-release}"
  [[ -r "$os_release" ]] || die "Cannot read $os_release, so the operating system is unknown."
  local id version pretty
  # shellcheck disable=SC1090
  id="$(. "$os_release" && printf '%s' "${ID:-}")"
  # shellcheck disable=SC1090
  version="$(. "$os_release" && printf '%s' "${VERSION_ID:-}")"
  # shellcheck disable=SC1090
  pretty="$(. "$os_release" && printf '%s' "${PRETTY_NAME:-$id $version}")"
  OS_NAME="$pretty"

  case "$id:$version" in
    ubuntu:22.04) OS_KEY="ubuntu-22.04"; OS_FAMILY="debian"; PHP_VERSION="8.3" ;;
    ubuntu:24.04) OS_KEY="ubuntu-24.04"; OS_FAMILY="debian"; PHP_VERSION="8.3" ;;
    debian:12) OS_KEY="debian-12"; OS_FAMILY="debian"; PHP_VERSION="8.3" ;;
    debian:13) OS_KEY="debian-13"; OS_FAMILY="debian"; PHP_VERSION="8.4" ;;
    rocky:9|rocky:9.*) OS_KEY="rocky-9"; OS_FAMILY="rhel"; PHP_VERSION="8.3" ;;
    almalinux:9|almalinux:9.*) OS_KEY="almalinux-9"; OS_FAMILY="rhel"; PHP_VERSION="8.3" ;;
    *)
      die "$pretty is not supported by this installer. Supported: Ubuntu 22.04 and 24.04, Debian 12 and 13, Rocky Linux 9 and AlmaLinux 9. See https://agovena.com/docs/requirements"
      ;;
  esac

  case "$(uname -m)" in
    x86_64|aarch64) ;;
    *) die "The processor architecture $(uname -m) is not supported. Use x86_64 or aarch64." ;;
  esac
}

preflight() {
  [[ "${BASH_VERSINFO[0]}" -ge 4 ]] || die "Run this installer with Bash 4 or newer."
  [[ "$(id -u)" -eq 0 ]] || die "Run the installer as root, for example: sudo bash install.sh"
  command -v systemctl > /dev/null 2>&1 || die "systemd is required: systemctl was not found."
  if (( INTERACTIVE == 1 )) && [[ ! -t 0 ]]; then
    die "No terminal for the questions. Run the installer from a terminal, or use --non-interactive with the options from --help."
  fi
  detect_os

  if [[ -f "$APP_DIR/.env" ]]; then
    EXISTING_ENV=1
  fi
  if [[ -f "$APP_DIR/storage/app/agovena/installed.json" ]]; then
    ALREADY_INSTALLED=1
  fi
}

# ---------------------------------------------------------------------------------------------
# Questions
# ---------------------------------------------------------------------------------------------

load_existing_defaults() {
  (( EXISTING_ENV == 1 )) || return 0
  local env_file="$APP_DIR/.env" url
  url="$(env_get APP_URL "$env_file")"
  if [[ -z "$DOMAIN" && "$url" =~ ^https?://([^/:]+) ]]; then
    DOMAIN="${BASH_REMATCH[1]}"
  fi
  [[ -n "$DB_HOST" ]] || DB_HOST="$(env_get DB_HOST "$env_file")"
  [[ -n "$DB_PORT" ]] || DB_PORT="$(env_get DB_PORT "$env_file")"
  [[ -n "$DB_NAME" ]] || DB_NAME="$(env_get DB_DATABASE "$env_file")"
  [[ -n "$DB_USER" ]] || DB_USER="$(env_get DB_USERNAME "$env_file")"
  if [[ -z "$DB_PASSWORD" && -z "$DB_PASSWORD_FILE" ]]; then
    DB_PASSWORD="$(env_get DB_PASSWORD "$env_file")"
  fi
  if [[ -z "$SSL" && "$url" == https://* ]]; then
    SSL="yes"
  fi
  if [[ -z "$DB_MODE" ]]; then
    case "$DB_HOST" in
      127.0.0.1|localhost|"") DB_MODE="local" ;;
      *) DB_MODE="existing" ;;
    esac
  fi
}

# --store-setup: web (setup link, default when interactive) or cli (default with --non-interactive).
# The store options belong to cli; with web they are chosen in the web installer, so refuse them
# instead of silently ignoring them.
resolve_store_setup() {
  if [[ -z "$STORE_SETUP" ]]; then
    if (( INTERACTIVE == 1 )); then STORE_SETUP="web"; else STORE_SETUP="cli"; fi
  fi
  STORE_SETUP="$(lower "$STORE_SETUP")"
  [[ "$STORE_SETUP" == "web" || "$STORE_SETUP" == "cli" ]] || die "--store-setup must be web or cli."
  [[ "$STORE_SETUP" == "web" ]] || return 0

  local pair name option
  for pair in STORE_NAME:--store-name ADMIN_NAME:--admin-name ADMIN_EMAIL:--admin-email \
    ADMIN_PASSWORD:AGOVENA_ADMIN_PASSWORD ADMIN_PASSWORD_FILE:--admin-password-file LOCALE:--locale \
    CURRENCY:--currency TIMEZONE:--timezone PRESETS:--presets; do
    name="${pair%%:*}"
    option="${pair#*:}"
    if [[ -n "${!name}" ]]; then
      die "$option is for --store-setup cli. With the setup link (--store-setup web) you choose the owner account and the store in the web installer."
    fi
  done
}

# Interactive default for the release: the version that is already installed, so a second run
# repeats the server setup instead of stopping at a version difference.
default_release() {
  local current
  if [[ "$RELEASE" == "latest" && $ALREADY_INSTALLED -eq 1 && -f "$APP_DIR/artisan" ]]; then
    current="$(installed_version)"
    if [[ -n "$current" ]]; then
      printf 'v%s' "$current"
      return 0
    fi
  fi
  printf '%s' "$RELEASE"
}

collect_answers() {
  load_existing_defaults
  resolve_store_setup

  if [[ -n "$ADMIN_PASSWORD_FILE" ]]; then
    read_secret_file "$ADMIN_PASSWORD_FILE" ADMIN_PASSWORD
  fi
  if [[ -n "$DB_PASSWORD_FILE" ]]; then
    read_secret_file "$DB_PASSWORD_FILE" DB_PASSWORD
  fi

  if (( INTERACTIVE == 1 )); then
    printf '%sAgovena installer %s%s on %s\n' "$C_BOLD" "$INSTALLER_VERSION" "$C_RESET" "$OS_NAME"
    if (( ALREADY_INSTALLED == 1 )); then
      printf 'An installed store was found in %s. The installer keeps its data and only repeats the server setup.\n' "$APP_DIR"
    elif [[ "$STORE_SETUP" == "web" ]]; then
      printf 'These questions are about the server. You set up the store itself afterwards in your browser, with the setup link the installer shows at the end.\n'
    fi
    printf 'Press Enter to accept the value in brackets.\n\n'

    while true; do
      DOMAIN="$(ask 'Domain name of the store, for example store.example.com' "$DOMAIN")"
      valid_domain "$DOMAIN" && break
      printf 'Enter a domain name such as store.example.com, without http:// or a path.\n' >&2
    done
    WEBSERVER="$(ask_choice 'Web server' "${WEBSERVER:-nginx}" nginx apache)"

    if (( EXISTING_ENV == 0 )); then
      DB_MODE="$(ask_choice 'Database: a new local MariaDB database, or an existing database' "${DB_MODE:-local}" local existing)"
      if [[ "$DB_MODE" == "existing" ]]; then
        DB_HOST="$(ask 'Database host' "${DB_HOST:-127.0.0.1}")"
        DB_PORT="$(ask 'Database port' "${DB_PORT:-3306}")"
        DB_NAME="$(ask 'Database name' "${DB_NAME:-agovena}")"
        DB_USER="$(ask 'Database user' "${DB_USER:-agovena}")"
        if [[ -z "$DB_PASSWORD" ]]; then
          DB_PASSWORD="$(ask_secret 'Database password (hidden)')"
        fi
      fi
    fi

    if [[ "$STORE_SETUP" == "cli" ]] && (( ALREADY_INSTALLED == 0 )); then
      STORE_NAME="$(ask 'Store name' "${STORE_NAME:-$DOMAIN}")"
      ADMIN_NAME="$(ask 'Owner name' "${ADMIN_NAME:-Store owner}")"
      while true; do
        ADMIN_EMAIL="$(ask 'Owner email address (to sign in to Admin)' "$ADMIN_EMAIL")"
        valid_email "$ADMIN_EMAIL" && break
        printf 'Enter a valid email address.\n' >&2
      done
      if [[ -z "$ADMIN_PASSWORD" ]]; then
        local problem confirm
        while true; do
          ADMIN_PASSWORD="$(ask_secret 'Owner password, 10+ characters with upper and lower case, a number and a symbol (hidden)')"
          if problem="$(password_problem "$ADMIN_PASSWORD")"; then
            printf 'The password needs %s.\n' "$problem" >&2
            continue
          fi
          confirm="$(ask_secret 'Repeat the owner password (hidden)')"
          [[ "$confirm" == "$ADMIN_PASSWORD" ]] && break
          printf 'The passwords do not match.\n' >&2
        done
        unset confirm
      fi
      LOCALE="$(ask_choice 'Default language' "${LOCALE:-en}" en nl)"
      while true; do
        CURRENCY="$(ask 'Base currency (ISO code)' "${CURRENCY:-EUR}")"
        CURRENCY="$(printf '%s' "$CURRENCY" | tr '[:lower:]' '[:upper:]')"
        [[ "$CURRENCY" =~ ^[A-Z]{3}$ ]] && break
        printf 'Enter a three-letter currency code such as EUR or USD.\n' >&2
      done
      while true; do
        TIMEZONE="$(ask 'Timezone' "${TIMEZONE:-UTC}")"
        valid_timezone "$TIMEZONE" && break
        printf 'Enter a timezone such as Europe/Brussels or UTC.\n' >&2
      done
      printf '\nStore presets enable the Modules for what you sell: physical, digital, downloadable, hosting, subscriptions, events, custom.\n'
      while true; do
        PRESETS="$(ask 'Store presets, comma-separated' "${PRESETS:-physical}")"
        PRESETS="${PRESETS// /}"
        valid_presets "$PRESETS" && break
        printf 'Use only: physical, digital, downloadable, hosting, subscriptions, events, custom.\n' >&2
      done
    fi

    if [[ "$STORE_SETUP" == "cli" ]]; then
      printf '\nOptional packages are extra Modules and Extensions, for example mollie, stripe or paypal (see https://agovena.com/docs/packages).\n'
      while true; do
        PACKAGES="$(ask 'Extra packages to install, comma-separated (empty for none)' "$PACKAGES")"
        PACKAGES="${PACKAGES// /}"
        valid_list "$PACKAGES" && break
        printf 'Use package ids such as mollie,stripe.\n' >&2
      done
    fi

    SSL="$(ask_yes_no "Request a free Let's Encrypt HTTPS certificate now? The domain must already point to this server" "${SSL:-yes}")"
    if [[ "$SSL" == "yes" ]]; then
      while true; do
        SSL_EMAIL="$(ask "Email address for Let's Encrypt notices" "${SSL_EMAIL:-$ADMIN_EMAIL}")"
        valid_email "$SSL_EMAIL" && break
        printf 'Enter a valid email address.\n' >&2
      done
    fi
    FIREWALL="$(ask_yes_no "Turn on the firewall and allow only SSH ($(ssh_ports_label)), HTTP and HTTPS" "${FIREWALL:-yes}")"
    if [[ -z "$ARCHIVE_FILE" ]]; then
      while true; do
        RELEASE="$(ask 'Agovena release to install: latest, or a version such as v0.1.0' "$(default_release)")"
        RELEASE="$(lower "$RELEASE")"
        [[ "$RELEASE" == "latest" || "$RELEASE" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] && break
        printf 'Enter latest or a version such as v0.1.0.\n' >&2
      done
    fi
  fi

  # Defaults for everything that was not answered.
  WEBSERVER="$(lower "${WEBSERVER:-nginx}")"
  DB_MODE="$(lower "${DB_MODE:-local}")"
  DB_HOST="${DB_HOST:-127.0.0.1}"
  DB_PORT="${DB_PORT:-3306}"
  DB_NAME="${DB_NAME:-agovena}"
  DB_USER="${DB_USER:-agovena}"
  STORE_NAME="${STORE_NAME:-$DOMAIN}"
  ADMIN_NAME="${ADMIN_NAME:-Store owner}"
  LOCALE="$(lower "${LOCALE:-en}")"
  CURRENCY="$(printf '%s' "${CURRENCY:-EUR}" | tr '[:lower:]' '[:upper:]')"
  TIMEZONE="${TIMEZONE:-UTC}"
  PRESETS="${PRESETS-physical}"
  PRESETS="${PRESETS// /}"
  PACKAGES="${PACKAGES// /}"
  SSL="$(yes_no "${SSL:-no}")"
  FIREWALL="$(yes_no "${FIREWALL:-no}")"
  SSL_EMAIL="${SSL_EMAIL:-$ADMIN_EMAIL}"

  validate_answers
}

validate_answers() {
  valid_domain "$DOMAIN" || die "Invalid or missing domain: '$DOMAIN'. Use --domain store.example.com."
  [[ "$WEBSERVER" == "nginx" || "$WEBSERVER" == "apache" ]] || die "--webserver must be nginx or apache."
  [[ "$DB_MODE" == "local" || "$DB_MODE" == "existing" ]] || die "--database must be local or existing."
  [[ "$DB_PORT" =~ ^[0-9]+$ ]] || die "The database port must be a number."
  [[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ ]] || die "The database name may only contain letters, numbers and underscores."
  [[ "$DB_USER" =~ ^[A-Za-z0-9_]+$ ]] || die "The database user may only contain letters, numbers and underscores."
  if [[ "$DB_MODE" == "existing" && -z "$DB_PASSWORD" ]]; then
    die "An existing database needs its password: set AGOVENA_DB_PASSWORD or --db-password-file."
  fi
  if [[ "$DB_PASSWORD" == *$'\n'* ]]; then
    die "The database password cannot contain a line break."
  fi
  [[ -n "$SSL" ]] || die "--ssl must be yes or no."
  [[ -n "$FIREWALL" ]] || die "--firewall must be yes or no."
  valid_list "$PACKAGES" || die "--packages must be comma-separated package ids, for example mollie,stripe."

  if [[ "$STORE_SETUP" == "cli" ]] && (( ALREADY_INSTALLED == 0 )); then
    valid_email "$ADMIN_EMAIL" || die "Invalid or missing owner email address. Use --admin-email."
    [[ -n "$ADMIN_PASSWORD" ]] || die "The owner password is missing: set AGOVENA_ADMIN_PASSWORD or --admin-password-file."
    local problem
    if problem="$(password_problem "$ADMIN_PASSWORD")"; then
      die "The owner password needs $problem."
    fi
    [[ "$LOCALE" == "en" || "$LOCALE" == "nl" ]] || die "--locale must be en or nl."
    [[ "$CURRENCY" =~ ^[A-Z]{3}$ ]] || die "--currency must be a three-letter code such as EUR."
    valid_timezone "$TIMEZONE" || die "Unknown timezone: $TIMEZONE."
    valid_presets "$PRESETS" || die "--presets may only contain physical, digital, downloadable, hosting, subscriptions, events and custom."
  fi
  if [[ "$SSL" == "yes" ]]; then
    valid_email "$SSL_EMAIL" || die "Let's Encrypt needs an email address: use --ssl-email."
  fi
  if [[ -n "$ARCHIVE_FILE" || -n "$CHECKSUM_FILE" ]]; then
    [[ -f "$ARCHIVE_FILE" && -f "$CHECKSUM_FILE" ]] || die "--archive and --checksums must both name existing files."
  fi
  if [[ "$RELEASE" != "latest" && ! "$RELEASE" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    die "--release must look like v0.1.0."
  fi
}

ssh_ports() {
  local ports=""
  if command -v sshd > /dev/null 2>&1; then
    ports="$(sshd -T 2> /dev/null | awk '$1 == "port" {print $2}' | sort -un | tr '\n' ' ')" || true
  fi
  printf '%s' "${ports:-22}"
}

ssh_ports_label() {
  local ports
  ports="$(ssh_ports)"
  printf 'port %s' "${ports% }"
}

confirm_summary() {
  printf '\n%sSummary%s\n' "$C_BOLD" "$C_RESET"
  printf '  System:          %s\n' "$OS_NAME"
  printf '  Application:     %s (owner %s, runs as user %s)\n' "$APP_DIR" "root" "$APP_USER"
  printf '  Store URL:       %s://%s\n' "$([[ "$SSL" == "yes" ]] && printf https || printf http)" "$DOMAIN"
  printf '  Web server:      %s with PHP %s-FPM\n' "$WEBSERVER" "$PHP_VERSION"
  if [[ "$DB_MODE" == "local" ]]; then
    printf '  Database:        new local MariaDB database %s, user %s (generated password, stored in .env)\n' "$DB_NAME" "$DB_USER"
  else
    printf '  Database:        existing %s@%s:%s/%s\n' "$DB_USER" "$DB_HOST" "$DB_PORT" "$DB_NAME"
  fi
  if (( ALREADY_INSTALLED == 1 )); then
    printf '  Store:           already installed, data and owner are kept\n'
  elif [[ "$STORE_SETUP" == "web" ]]; then
    printf '  Store:           set up in your browser afterwards, with a one-time setup link\n'
  else
    printf '  Store:           %s, %s, %s, %s\n' "$STORE_NAME" "$LOCALE" "$CURRENCY" "$TIMEZONE"
    printf '  Owner:           %s <%s>, password hidden\n' "$ADMIN_NAME" "$ADMIN_EMAIL"
    printf '  Store presets:   %s\n' "${PRESETS:-none}"
  fi
  if [[ "$STORE_SETUP" == "cli" || -n "$PACKAGES" ]]; then
    printf '  Extra packages:  %s\n' "${PACKAGES:-none}"
  fi
  printf '  HTTPS:           %s\n' "$([[ "$SSL" == "yes" ]] && printf "Let's Encrypt for %s (%s)" "$DOMAIN" "$SSL_EMAIL" || printf 'no')"
  printf '  Firewall:        %s\n' "$([[ "$FIREWALL" == "yes" ]] && printf 'on, allow SSH (%s), HTTP and HTTPS' "$(ssh_ports_label)" || printf 'unchanged')"
  printf '  Release:         %s\n' "$([[ -n "$ARCHIVE_FILE" ]] && printf 'local archive %s' "$ARCHIVE_FILE" || printf '%s' "$RELEASE")"
  printf '  Log:             %s\n\n' "$LOG_FILE"

  if (( ASSUME_YES == 1 )); then
    return 0
  fi
  if (( INTERACTIVE == 0 )); then
    return 0
  fi
  local answer
  answer="$(ask_yes_no 'Install now' 'yes')"
  [[ "$answer" == "yes" ]] || die "Nothing was changed."
}

# ---------------------------------------------------------------------------------------------
# System packages
# ---------------------------------------------------------------------------------------------

set_platform_paths() {
  if [[ "$OS_FAMILY" == "debian" ]]; then
    WEB_USER="www-data"
    FPM_SERVICE="php${PHP_VERSION}-fpm"
    FPM_POOL_FILE="/etc/php/${PHP_VERSION}/fpm/pool.d/agovena.conf"
    FPM_SOCKET="/run/php/agovena.sock"
    if [[ "$WEBSERVER" == "nginx" ]]; then WEB_SERVICE="nginx"; else WEB_SERVICE="apache2"; fi
  else
    FPM_SERVICE="php-fpm"
    FPM_POOL_FILE="/etc/php-fpm.d/agovena.conf"
    FPM_SOCKET="/run/php-fpm/agovena.sock"
    if [[ "$WEBSERVER" == "nginx" ]]; then
      WEB_USER="nginx"; WEB_SERVICE="nginx"
    else
      WEB_USER="apache"; WEB_SERVICE="httpd"
    fi
  fi
}

install_packages_debian() {
  run apt-get update -q
  pkg_install ca-certificates curl gnupg tar unzip git

  if [[ "$OS_KEY" == "ubuntu-22.04" ]]; then
    # PHP 8.3 from the PHP packaging PPA and MariaDB 11.4 from the MariaDB repository:
    # Ubuntu 22.04 itself has PHP 8.1 and MariaDB 10.6.
    if ! compgen -G '/etc/apt/sources.list.d/ondrej-*php*' > /dev/null; then
      pkg_install software-properties-common
      # The PPA description is not ASCII; add-apt-repository needs a UTF-8 locale to read it.
      run env LC_ALL=C.UTF-8 add-apt-repository -y ppa:ondrej/php
    fi
    if [[ ! -f /etc/apt/sources.list.d/mariadb.sources ]]; then
      install -d -m 0755 /etc/apt/keyrings
      run curl -fsSL --retry 3 -o /etc/apt/keyrings/mariadb.asc https://mariadb.org/mariadb_release_signing_key.pgp
      cat > /etc/apt/sources.list.d/mariadb.sources <<'EOF'
Types: deb
URIs: https://deb.mariadb.org/11.4/ubuntu
Suites: jammy
Components: main
Signed-By: /etc/apt/keyrings/mariadb.asc
EOF
    fi
    run apt-get update -q
  elif [[ "$OS_KEY" == "debian-12" ]]; then
    # PHP 8.3 from packages.sury.org: Debian 12 itself has PHP 8.2.
    if [[ ! -f /etc/apt/sources.list.d/php-sury.list ]]; then
      local keyring_deb
      keyring_deb="$(mktemp /var/tmp/debsuryorg-keyring.XXXXXX.deb)"
      run curl -fsSL --retry 3 -o "$keyring_deb" https://packages.sury.org/debsuryorg-archive-keyring.deb
      run dpkg -i "$keyring_deb"
      rm -f "$keyring_deb"
      printf 'deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ bookworm main\n' \
        > /etc/apt/sources.list.d/php-sury.list
    fi
    run apt-get update -q
  fi

  local v="$PHP_VERSION"
  pkg_install "php${v}-cli" "php${v}-fpm" "php${v}-mysql" "php${v}-mbstring" "php${v}-xml" "php${v}-curl" \
    "php${v}-zip" "php${v}-intl" "php${v}-bcmath" "php${v}-gd"
  if [[ "$DB_MODE" == "local" ]]; then
    pkg_install mariadb-server mariadb-client
  else
    pkg_install mariadb-client
  fi
  if [[ "$WEBSERVER" == "nginx" ]]; then
    pkg_install nginx
  else
    pkg_install apache2
    run a2enmod proxy_fcgi setenvif rewrite headers
  fi
}

dnf_module_stream() {
  local module="$1" stream="$2"
  if ! dnf -q module list --enabled "$module" 2> /dev/null | grep -E "^${module}[[:space:]]+${stream}[[:space:]]" > /dev/null; then
    run dnf -y -q module reset "$module"
    run dnf -y -q module enable "${module}:${stream}"
  fi
}

install_packages_rhel() {
  pkg_install ca-certificates tar unzip git findutils util-linux policycoreutils-python-utils
  command -v curl > /dev/null 2>&1 || pkg_install curl
  # PHP 8.3 and MariaDB 10.11 from the AppStream module streams.
  dnf_module_stream php 8.3
  pkg_install php-cli php-fpm php-mysqlnd php-mbstring php-xml php-intl php-bcmath php-gd php-pecl-zip php-process php-opcache
  dnf_module_stream mariadb 10.11
  if [[ "$DB_MODE" == "local" ]]; then
    pkg_install mariadb-server mariadb
  else
    pkg_install mariadb
  fi
  if [[ "$WEBSERVER" == "nginx" ]]; then
    pkg_install nginx
  else
    pkg_install httpd
  fi
}

install_system_packages() {
  step "Install PHP ${PHP_VERSION}, MariaDB and ${WEBSERVER} (this takes a few minutes)"
  if [[ "$OS_FAMILY" == "debian" ]]; then
    install_packages_debian
  else
    install_packages_rhel
  fi
  local installed
  installed="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
  [[ "$installed" == "$PHP_VERSION" ]] || die "The php command runs PHP $installed, expected PHP $PHP_VERSION. Make php point to PHP $PHP_VERSION and run the installer again."
  local ext modules
  modules="$(php -m)"
  for ext in bcmath ctype curl dom fileinfo intl mbstring openssl pdo_mysql tokenizer xml xmlwriter zip; do
    grep -ix "$ext" <<< "$modules" > /dev/null || die "The PHP extension $ext is missing after the package installation."
  done
  info "PHP $(php -r 'echo PHP_VERSION;'), all required extensions present."
}

# ---------------------------------------------------------------------------------------------
# Database
# ---------------------------------------------------------------------------------------------

db_connection_works() {
  # shellcheck disable=SC2016 # PHP code, expanded by PHP
  AGV_DB_HOST="$DB_HOST" AGV_DB_PORT="$DB_PORT" AGV_DB_NAME="$DB_NAME" AGV_DB_USER="$DB_USER" AGV_DB_PASSWORD="$DB_PASSWORD" \
    php -r '
      try {
          new PDO("mysql:host=".getenv("AGV_DB_HOST").";port=".getenv("AGV_DB_PORT").";dbname=".getenv("AGV_DB_NAME"),
              getenv("AGV_DB_USER"), getenv("AGV_DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 10]);
      } catch (Throwable $e) {
          fwrite(STDERR, $e->getMessage().PHP_EOL);
          exit(1);
      }
    '
}

setup_database() {
  if [[ "$DB_MODE" == "local" ]]; then
    step "Create the MariaDB database"
    run systemctl enable --now mariadb
    if [[ -z "$DB_PASSWORD" ]]; then
      DB_PASSWORD="$(random_hex 24)"
    fi
    [[ "$DB_PASSWORD" != *"'"* && "$DB_PASSWORD" != *"\\"* ]] || die "The database password in .env contains a quote or backslash; set a simpler password for a local database."
    # The SQL goes through standard input, so the password is not in the process list.
    mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL
    info "Database ${DB_NAME} and user ${DB_USER} are ready."
  else
    step "Check the existing database"
  fi

  # Connect the way Agovena will; the password reaches PHP through the environment, not argv.
  if ! db_connection_works; then
    die "Cannot connect to database ${DB_NAME} on ${DB_HOST}:${DB_PORT} as ${DB_USER}. Check the database settings."
  fi
  info "Connected to ${DB_NAME} on ${DB_HOST}:${DB_PORT}."
}

# ---------------------------------------------------------------------------------------------
# Release
# ---------------------------------------------------------------------------------------------

fetch() {
  run curl -fsSL --retry 3 --retry-delay 2 -o "$2" "$1"
}

download_release() {
  step "Download and verify the Agovena release"
  WORK_DIR="$(mktemp -d /var/tmp/agovena-install.XXXXXX)"
  local checksums archive_name sbom_name base

  if [[ -n "$ARCHIVE_FILE" ]]; then
    cp -- "$CHECKSUM_FILE" "$WORK_DIR/checksum.txt"
    archive_name="$(basename -- "$ARCHIVE_FILE")"
    cp -- "$ARCHIVE_FILE" "$WORK_DIR/$archive_name"
    sbom_name="${archive_name%.tar.gz}.sbom.cdx.json"
    [[ -f "$(dirname -- "$ARCHIVE_FILE")/$sbom_name" ]] || die "The SBOM $sbom_name must be next to the archive."
    cp -- "$(dirname -- "$ARCHIVE_FILE")/$sbom_name" "$WORK_DIR/$sbom_name"
  else
    if [[ "$RELEASE" == "latest" ]]; then
      base="$RELEASE_BASE/latest/download"
    else
      base="$RELEASE_BASE/download/$RELEASE"
    fi
    fetch "$base/checksum.txt" "$WORK_DIR/checksum.txt"
    archive_name="$(awk '$2 ~ /^agovena-[0-9]+\.[0-9]+\.[0-9]+\.tar\.gz$/ {print $2; exit}' "$WORK_DIR/checksum.txt")"
    [[ -n "$archive_name" ]] || die "checksum.txt of the release names no Agovena archive."
    sbom_name="${archive_name%.tar.gz}.sbom.cdx.json"
    info "Downloading $archive_name"
    fetch "$base/$archive_name" "$WORK_DIR/$archive_name"
    fetch "$base/$sbom_name" "$WORK_DIR/$sbom_name"
  fi
  checksums="$WORK_DIR/checksum.txt"

  [[ "$archive_name" =~ ^agovena-([0-9]+\.[0-9]+\.[0-9]+)\.tar\.gz$ ]] || die "Unexpected archive name: $archive_name"
  RELEASE_VERSION="${BASH_REMATCH[1]}"

  grep -Eq "^[0-9a-f]{64}  ${archive_name//./\\.}\$" "$checksums" || die "checksum.txt has no checksum for $archive_name."
  grep -Eq "^[0-9a-f]{64}  ${sbom_name//./\\.}\$" "$checksums" || die "checksum.txt has no checksum for $sbom_name."
  (cd "$WORK_DIR" && grep -E "  (${archive_name//./\\.}|${sbom_name//./\\.})\$" checksum.txt | sha256sum -c --quiet -) \
    || die "The checksum of the downloaded release does not match checksum.txt. The download is damaged or was changed; nothing was installed."

  # The SBOM must describe this application version.
  # shellcheck disable=SC2016 # PHP code, expanded by PHP
  AGV_SBOM="$WORK_DIR/$sbom_name" AGV_VERSION="$RELEASE_VERSION" php -r '
    $bom = json_decode((string) file_get_contents(getenv("AGV_SBOM")), true);
    $component = is_array($bom) ? ($bom["metadata"]["component"] ?? []) : [];
    if (! is_array($bom) || ($bom["bomFormat"] ?? "") !== "CycloneDX"
        || ($component["name"] ?? "") !== "agovena/agovena"
        || ($component["version"] ?? "") !== getenv("AGV_VERSION")
        || ! is_array($bom["components"] ?? null) || count($bom["components"]) === 0) {
        fwrite(STDERR, "The SBOM does not describe agovena/agovena ".getenv("AGV_VERSION").PHP_EOL);
        exit(1);
    }
  ' || die "SBOM check failed for $sbom_name."
  info "Agovena $RELEASE_VERSION: archive and SBOM match checksum.txt."

  run tar --no-same-owner -xzf "$WORK_DIR/$archive_name" -C "$WORK_DIR"
  [[ -f "$WORK_DIR/agovena-$RELEASE_VERSION/artisan" ]] || die "The archive does not contain agovena-$RELEASE_VERSION/artisan."
  # The owner password goes to agovena:install through standard input (--password-file=-).
  grep -q -- "--password-file" "$WORK_DIR/agovena-$RELEASE_VERSION/app/Console/Commands/Agovena/InstallCommand.php" 2> /dev/null \
    || die "Agovena $RELEASE_VERSION cannot take the owner password safely from this installer; it needs Agovena $MIN_CORE_VERSION or newer. Follow the manual installation guide for older releases."
  if [[ "$STORE_SETUP" == "web" ]] && (( ALREADY_INSTALLED == 0 )); then
    [[ -f "$WORK_DIR/agovena-$RELEASE_VERSION/app/Console/Commands/Agovena/SetupLinkCommand.php" ]] \
      || die "Agovena $RELEASE_VERSION has no setup link for the web installer. Run the installer with --store-setup cli, or install a newer release."
  fi
}

installed_version() {
  sed -n "s/^[[:space:]]*'version'[[:space:]]*=>[[:space:]]*'\([^']*\)'.*/\1/p;T;q" "$APP_DIR/config/agovena.php" 2> /dev/null
}

install_application_files() {
  step "Install the application files in $APP_DIR"
  local source="$WORK_DIR/agovena-$RELEASE_VERSION" current

  if ! id -u "$APP_USER" > /dev/null 2>&1; then
    run useradd --system --user-group --home-dir "$APP_DIR" --no-create-home --shell /usr/sbin/nologin "$APP_USER"
    info "Created system user $APP_USER."
  fi

  if [[ -f "$APP_DIR/artisan" ]]; then
    current="$(installed_version)"
    if [[ "$current" == "$RELEASE_VERSION" ]]; then
      info "Agovena $current is already in place; the files are kept."
      return 0
    fi
    if (( ALREADY_INSTALLED == 1 )); then
      die "$APP_DIR runs Agovena $current, not $RELEASE_VERSION. Update an installed store with the update guide (https://agovena.com/docs/updates), or run the installer with --release v$current."
    fi
    info "Replacing the files of an unfinished installation of Agovena $current; .env and storage are kept."
    find "$APP_DIR" -mindepth 1 -maxdepth 1 ! -name .env ! -name storage -exec rm -rf {} +
  elif [[ -d "$APP_DIR" && -n "$(ls -A "$APP_DIR")" ]]; then
    die "$APP_DIR exists, is not empty and holds no Agovena installation. Move it away or choose another directory with AGOVENA_APP_DIR."
  fi

  install -d -m 0755 "$APP_DIR"
  if [[ -d "$APP_DIR/storage" ]]; then
    # Keep the existing storage; add any directory the release expects.
    (cd "$source" && find storage -type d -print0) | (cd "$APP_DIR" && xargs -0 -r mkdir -p)
    rm -rf "$source/storage"
  fi
  cp -a "$source/." "$APP_DIR/"
  info "Agovena $RELEASE_VERSION copied to $APP_DIR."
}

configure_environment() {
  step "Configure .env"
  local env_file="$APP_DIR/.env"
  if [[ ! -f "$env_file" ]]; then
    install -m 0640 -o root -g "$APP_USER" "$APP_DIR/.env.example" "$env_file"
  fi
  SCHEME="http"
  if [[ "$SSL" == "yes" ]]; then
    SCHEME="https"
  fi

  env_set APP_URL "$SCHEME://$DOMAIN" "$env_file"
  if [[ "$SSL" == "yes" ]]; then
    env_set SESSION_SECURE_COOKIE true "$env_file"
  fi
  if (( ALREADY_INSTALLED == 1 )); then
    # An installed store keeps its own settings; only the address follows the answers above.
    info "Kept the existing .env of the installed store (APP_URL is $SCHEME://$DOMAIN)."
    return 0
  fi

  env_set APP_NAME "$(env_quote "$STORE_NAME")" "$env_file"
  env_set APP_ENV production "$env_file"
  env_set APP_DEBUG false "$env_file"
  env_set LOG_LEVEL info "$env_file"
  env_set DB_CONNECTION mysql "$env_file"
  env_set DB_HOST "$DB_HOST" "$env_file"
  env_set DB_PORT "$DB_PORT" "$env_file"
  env_set DB_DATABASE "$DB_NAME" "$env_file"
  env_set DB_USERNAME "$DB_USER" "$env_file"
  env_set DB_PASSWORD "$(env_quote "$DB_PASSWORD")" "$env_file"
  env_set QUEUE_CONNECTION database "$env_file"
  env_set CACHE_STORE database "$env_file"
  env_set QUEUE_OUTBOX_FALLBACK_SHARED true "$env_file"
  env_set QUEUE_OUTBOX_FALLBACK_DISK local "$env_file"
  if [[ -z "$(env_get APP_KEY "$env_file")" ]]; then
    env_set APP_KEY "base64:$(head -c 32 /dev/urandom | base64 -w0)" "$env_file"
    info "Generated APP_KEY. Keep a copy of .env with your backups: encrypted data cannot be read without it."
  fi
  chown root:"$APP_USER" "$env_file"
  chmod 0640 "$env_file"
}

set_permissions() {
  step "Set file ownership and permissions"
  # The code belongs to root and is read-only for the application; only storage/ and
  # bootstrap/cache/ are writable by the application user.
  find "$APP_DIR" -mindepth 1 \( -path "$APP_DIR/storage" -o -path "$APP_DIR/bootstrap/cache" \) -prune \
    -o -exec chown -h root:root {} +
  chown root:root "$APP_DIR"
  chown root:"$APP_USER" "$APP_DIR/.env"
  chmod 0640 "$APP_DIR/.env"
  chown -R "$APP_USER":"$APP_USER" "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
  chmod -R u+rwX,g+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
  # The setup link's hash stays readable by the application user only (the group may include the
  # web server).
  if [[ -f "$APP_DIR/storage/app/agovena/setup-token.json" ]]; then
    chmod 0600 "$APP_DIR/storage/app/agovena/setup-token.json"
  fi
  ln -sfn "$APP_DIR/storage/app/public" "$APP_DIR/public/storage"

  if selinux_enabled; then
    info "SELinux is enabled: labelling storage/ and bootstrap/cache/ as writable for the web server."
    local path
    for path in "$APP_DIR/storage(/.*)?" "$APP_DIR/bootstrap/cache(/.*)?"; do
      if ! semanage fcontext -l | grep -F "$path" > /dev/null; then
        run semanage fcontext -a -t httpd_sys_rw_content_t "$path"
      fi
    done
    run restorecon -R "$APP_DIR"
    run setsebool -P httpd_can_network_connect=1 httpd_can_network_connect_db=1
  fi
}

selinux_enabled() {
  command -v getenforce > /dev/null 2>&1 && [[ "$(getenforce 2> /dev/null)" != "Disabled" ]]
}

install_store() {
  if [[ "$STORE_SETUP" == "web" ]] && (( ALREADY_INSTALLED == 0 )); then
    step "Prepare the database for the web installer"
  else
    step "Prepare the database and install the store"
  fi
  artisan migrate --force

  if [[ -n "$PRESETS" || -n "$PACKAGES" ]]; then
    local -a ids=()
    if [[ -n "$PACKAGES" ]]; then
      IFS=, read -r -a ids <<< "$PACKAGES"
    fi
    info "Installing packages from the Agovena package repository: ${PACKAGES:-none} (and the Modules for presets: ${PRESETS:-none})"
    if (( ALREADY_INSTALLED == 1 )); then
      artisan agovena:package-install "${ids[@]}"
    else
      artisan agovena:package-install --presets="$PRESETS" "${ids[@]}"
    fi
  fi

  if (( ALREADY_INSTALLED == 1 )); then
    info "The store is already installed; the owner account and settings are unchanged."
  elif [[ "$STORE_SETUP" == "web" ]]; then
    create_setup_link
  else
    # The password goes through standard input; printf is a shell builtin, so it never shows up
    # in the process list.
    printf '%s' "$ADMIN_PASSWORD" | as_app php artisan agovena:install --no-interaction --password-file=- \
      --name="$ADMIN_NAME" --email="$ADMIN_EMAIL" --site-name="$STORE_NAME" \
      --locale="$LOCALE" --timezone="$TIMEZONE" --currency="$CURRENCY" --theme=default \
      --presets="$PRESETS"
    [[ -f "$APP_DIR/storage/app/agovena/installed.json" ]] \
      || die "agovena:install did not finish. Its output is above and in $LOG_FILE."
    ALREADY_INSTALLED=1
  fi
  unset ADMIN_PASSWORD
}

# Creates the one-time setup link before the web server answers on the domain, so /install is never
# open to whoever finds the server first. A new link replaces the one of an earlier run. The link
# only lives in this variable and on the terminal at the end, never in the log.
create_setup_link() {
  local link
  link="$(as_app php artisan agovena:setup-link --url-only --no-interaction)" \
    || die "Could not create the setup link (php artisan agovena:setup-link). Its output is above and in $LOG_FILE."
  [[ "$link" =~ ^https?://[^[:space:]]+/install\?token=[0-9a-f]+$ ]] || die "agovena:setup-link did not print a setup link."
  SETUP_LINK="$link"
  info "Setup link created (shown at the end, valid for 24 hours). /install now only opens with it."
}

# ---------------------------------------------------------------------------------------------
# PHP-FPM, web server, worker and scheduler
# ---------------------------------------------------------------------------------------------

configure_php_fpm() {
  step "Configure the PHP-FPM pool for Agovena"
  local listen_access
  if [[ "$OS_FAMILY" == "debian" ]]; then
    listen_access="listen.owner = ${WEB_USER}"$'\n'"listen.group = ${WEB_USER}"
  else
    # Both web server users exist on these systems (php-fpm requires their filesystem packages).
    listen_access="listen.acl_users = apache,nginx"
  fi
  cat > "$FPM_POOL_FILE" <<EOF
; Agovena PHP-FPM pool, written by the Agovena installer.
[agovena]
user = ${APP_USER}
group = ${APP_USER}
listen = ${FPM_SOCKET}
${listen_access}
listen.mode = 0660
pm = dynamic
pm.max_children = 20
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
chdir = ${APP_DIR}
php_admin_value[upload_max_filesize] = 20M
php_admin_value[post_max_size] = 20M
php_admin_value[memory_limit] = 256M
EOF
  run systemctl enable "$FPM_SERVICE"
  run systemctl restart "$FPM_SERVICE"
  local _
  for _ in $(seq 1 20); do
    [[ -S "$FPM_SOCKET" ]] && break
    sleep 0.5
  done
  [[ -S "$FPM_SOCKET" ]] || die "PHP-FPM did not create $FPM_SOCKET. Check: journalctl -u $FPM_SERVICE"
}

write_nginx_site() {
  local file="$1"
  cat > "$file" <<EOF
# Agovena, written by the Agovena installer. The document root must stay ${APP_DIR}/public.
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN};
    root ${APP_DIR}/public;

    index index.php;
    charset utf-8;
    client_max_body_size 20M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    # Never run PHP from public storage, and never serve hidden or project files.
    location ~ ^/storage/.*\.php$ { deny all; }
    location ~ /\.(?!well-known).* { deny all; }
    location ~* /(?:composer\.(?:json|lock)|package(?:-lock)?\.json|artisan)$ { deny all; }

    location ~ \.php$ {
        try_files \$uri =404;
        include fastcgi_params;
        fastcgi_pass unix:${FPM_SOCKET};
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_hide_header X-Powered-By;
    }
}
EOF
}

write_apache_site() {
  local file="$1"
  cat > "$file" <<EOF
# Agovena, written by the Agovena installer. The document root must stay ${APP_DIR}/public.
<VirtualHost *:80>
    ServerName ${DOMAIN}
    DocumentRoot ${APP_DIR}/public
    DirectoryIndex index.php
    LimitRequestBody 20971520

    <Directory ${APP_DIR}>
        Require all denied
    </Directory>

    <Directory ${APP_DIR}/public>
        AllowOverride All
        Require all granted
        Options -Indexes +FollowSymLinks
    </Directory>

    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>

    <FilesMatch "\.php$">
        SetHandler "proxy:unix:${FPM_SOCKET}|fcgi://localhost/"
    </FilesMatch>
</VirtualHost>
EOF
}

configure_webserver() {
  step "Configure ${WEBSERVER}"
  if [[ "$OS_FAMILY" == "debian" ]]; then
    if [[ "$WEBSERVER" == "nginx" ]]; then
      write_nginx_site /etc/nginx/sites-available/agovena
      ln -sfn /etc/nginx/sites-available/agovena /etc/nginx/sites-enabled/agovena
      rm -f /etc/nginx/sites-enabled/default
    else
      write_apache_site /etc/apache2/sites-available/agovena.conf
      run a2ensite agovena.conf
      run a2dissite 000-default.conf
    fi
  else
    if [[ "$WEBSERVER" == "nginx" ]]; then
      write_nginx_site /etc/nginx/conf.d/agovena.conf
    else
      write_apache_site /etc/httpd/conf.d/agovena.conf
    fi
  fi

  if [[ "$WEBSERVER" == "nginx" ]]; then
    run nginx -t
  else
    run apachectl configtest
  fi
  run systemctl enable "$WEB_SERVICE"
  run systemctl restart "$WEB_SERVICE"

  local code
  if (( ALREADY_INSTALLED == 1 )); then
    code="$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $DOMAIN" http://127.0.0.1/ || true)"
    [[ "$code" == "200" ]] || die "The store did not answer with HTTP 200 through ${WEBSERVER} (got $code). Check: journalctl -u $WEB_SERVICE and $APP_DIR/storage/logs."
    info "The store answers on http://$DOMAIN/ (tested on this server)."
    return 0
  fi
  # Not set up yet: the application answers, and the web installer stays closed without the link.
  code="$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $DOMAIN" http://127.0.0.1/up || true)"
  [[ "$code" == "200" ]] || die "Agovena did not answer with HTTP 200 on /up through ${WEBSERVER} (got $code). Check: journalctl -u $WEB_SERVICE and $APP_DIR/storage/logs."
  code="$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $DOMAIN" http://127.0.0.1/install || true)"
  [[ "$code" == "403" ]] || die "/install answered HTTP $code without the setup link through ${WEBSERVER}; expected 403. The web installer must stay closed until the setup link is opened."
  info "Agovena answers on http://$DOMAIN/; /install stays closed without the setup link (tested on this server)."
}

configure_services() {
  step "Install the queue worker and scheduler"
  cat > /etc/systemd/system/agovena-queue.service <<EOF
[Unit]
Description=Agovena queue worker
After=network.target mariadb.service

[Service]
Type=simple
User=${APP_USER}
Group=${APP_USER}
WorkingDirectory=${APP_DIR}
ExecStart=/usr/bin/php ${APP_DIR}/artisan queue:work --sleep=1 --tries=3 --timeout=60 --backoff=5 --max-time=3600
Restart=always
RestartSec=5
TimeoutStopSec=70
KillSignal=SIGTERM

[Install]
WantedBy=multi-user.target
EOF
  cat > /etc/systemd/system/agovena-scheduler.service <<EOF
[Unit]
Description=Agovena scheduler (runs due tasks)
After=network.target mariadb.service

[Service]
Type=oneshot
User=${APP_USER}
Group=${APP_USER}
WorkingDirectory=${APP_DIR}
ExecStart=/usr/bin/php ${APP_DIR}/artisan schedule:run --no-interaction
EOF
  cat > /etc/systemd/system/agovena-scheduler.timer <<'EOF'
[Unit]
Description=Run the Agovena scheduler every minute

[Timer]
OnCalendar=*-*-* *:*:00
AccuracySec=1s

[Install]
WantedBy=timers.target
EOF
  run systemctl daemon-reload
  run systemctl enable agovena-queue.service agovena-scheduler.timer
  run systemctl restart agovena-queue.service
  run systemctl restart agovena-scheduler.timer
  # Run the scheduler once now, so the doctor sees its heartbeat. A due task that fails is
  # reported by the doctor below; it does not stop the installation.
  if ! run systemctl start agovena-scheduler.service; then
    warn "The first scheduler run reported an error. Check: journalctl -u agovena-scheduler"
  fi
  systemctl is-active --quiet agovena-queue.service || die "The queue worker does not run. Check: journalctl -u agovena-queue"
  info "Queue worker running; scheduler timer active."
}

configure_firewall() {
  [[ "$FIREWALL" == "yes" ]] || return 0
  step "Configure the firewall"
  local port
  if [[ "$OS_FAMILY" == "debian" ]]; then
    pkg_install ufw
    for port in $(ssh_ports); do
      run ufw allow "$port/tcp"
    done
    run ufw allow 80/tcp
    run ufw allow 443/tcp
    run ufw --force enable
  else
    pkg_install firewalld
    run systemctl enable --now firewalld
    for port in $(ssh_ports); do
      if [[ "$port" == "22" ]]; then
        run firewall-cmd --permanent --add-service=ssh
      else
        run firewall-cmd --permanent --add-port="$port/tcp"
      fi
    done
    run firewall-cmd --permanent --add-service=http --add-service=https
    run firewall-cmd --reload
  fi
  info "Firewall on: SSH ($(ssh_ports_label)), HTTP and HTTPS allowed."
}

configure_ssl() {
  [[ "$SSL" == "yes" ]] || return 0
  step "Request the Let's Encrypt certificate"
  local plugin="--nginx"
  if [[ "$OS_FAMILY" == "debian" ]]; then
    if [[ "$WEBSERVER" == "nginx" ]]; then pkg_install certbot python3-certbot-nginx; else plugin="--apache"; pkg_install certbot python3-certbot-apache; fi
  else
    pkg_install epel-release
    if [[ "$WEBSERVER" == "nginx" ]]; then pkg_install certbot python3-certbot-nginx; else plugin="--apache"; pkg_install certbot python3-certbot-apache mod_ssl; fi
  fi
  run certbot "$plugin" -d "$DOMAIN" --non-interactive --agree-tos -m "$SSL_EMAIL" --redirect --keep-until-expiring
  local timer
  for timer in certbot.timer certbot-renew.timer snap.certbot.renew.timer; do
    if systemctl list-unit-files "$timer" > /dev/null 2>&1 && systemctl list-unit-files "$timer" | grep -F "$timer" > /dev/null; then
      run systemctl enable --now "$timer"
      break
    fi
  done
  info "Certificate installed for $DOMAIN; renewal runs automatically."
}

run_doctor() {
  step "Check the installation (agovena:doctor)"
  local output status=0
  output="$(artisan agovena:doctor 2>&1)" || status=$?
  printf '%s\n' "$output" | tee -a "$LOG_FILE"
  (( status == 0 )) || die "agovena:doctor reports failed checks (above). Fix them and run the installer again."
}

# Stops copying the output to the log: what follows (the setup link) goes to the terminal only.
stop_logging() {
  printf '\n===== Agovena installer finished %s; the closing summary is shown on the terminal only =====\n' \
    "$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  exec 1>&3 2>&4
  # Let tee write its last lines before the summary, but never wait for long.
  local _
  for _ in $(seq 1 50); do
    if [[ -z "$TEE_PID" ]] || ! kill -0 "$TEE_PID" 2> /dev/null; then break; fi
    sleep 0.1
  done
}

finish_web_setup() {
  printf '\n%sAgovena %s is installed on the server.%s Now set up your store in the browser.\n\n' "$C_GREEN" "$RELEASE_VERSION" "$C_RESET"
  printf 'Open this one-time setup link:\n\n'
  printf '  %s%s%s\n\n' "$C_BOLD" "$SETUP_LINK" "$C_RESET"
  printf 'It works for 24 hours, in one browser, until the store is set up. It is not saved in the log.\n'
  printf 'The web installer asks for the owner account, store name, what you sell, region, branding and Theme.\n'
  printf 'Lost the link or it expired? Make a new one:\n'
  printf '  sudo -u %s php %s/artisan agovena:setup-link\n\n' "$APP_USER" "$APP_DIR"
  if [[ "$SSL" != "yes" ]]; then
    printf '%sWarning:%s the link uses http://, so it travels unencrypted. On a public server, turn on HTTPS first:\n' "$C_YELLOW" "$C_RESET"
    printf '  run the installer again with --ssl yes once the domain points here; it prints a new link.\n\n'
  fi
  printf '  Files:      %s (settings in %s/.env)\n' "$APP_DIR" "$APP_DIR"
  printf '  Services:   %s, %s, agovena-queue.service, agovena-scheduler.timer\n' "$WEB_SERVICE" "$FPM_SERVICE"
  printf '  Log:        %s\n\n' "$LOG_FILE"
  printf 'After the setup:\n'
  printf '  1. Set up email delivery (MAIL_* in .env, then: sudo -u %s php %s/artisan config:clear).\n' "$APP_USER" "$APP_DIR"
  printf '  2. Sign in to Admin, turn on two-factor authentication and configure payments.\n'
  printf '  3. Set up backups: https://agovena.com/docs/backups-restore\n'
  printf '  4. Read the update guide before you install a newer release: https://agovena.com/docs/updates\n'
}

finish() {
  if [[ -n "$SETUP_LINK" ]]; then
    finish_web_setup
    return 0
  fi
  local url="$SCHEME://$DOMAIN"
  printf '\n%sAgovena %s is installed.%s\n\n' "$C_GREEN" "$RELEASE_VERSION" "$C_RESET"
  printf '  Store:      %s/\n' "$url"
  printf '  Admin:      %s/admin (sign in with %s)\n' "$url" "${ADMIN_EMAIL:-the owner account}"
  printf '  Files:      %s (settings in %s/.env)\n' "$APP_DIR" "$APP_DIR"
  printf '  Services:   %s, %s, agovena-queue.service, agovena-scheduler.timer\n' "$WEB_SERVICE" "$FPM_SERVICE"
  printf '  Log:        %s\n\n' "$LOG_FILE"
  printf 'Next steps:\n'
  if [[ "$SSL" != "yes" ]]; then
    printf '  1. Turn on HTTPS before you take orders: run the installer again with --ssl yes once the domain points here.\n'
  else
    printf '  1. HTTPS is on. Test the renewal once: certbot renew --dry-run\n'
  fi
  printf '  2. Set up email delivery (MAIL_* in .env, then: sudo -u %s php %s/artisan config:clear).\n' "$APP_USER" "$APP_DIR"
  printf '  3. Sign in to Admin, turn on two-factor authentication and configure payments.\n'
  printf '  4. Set up backups: https://agovena.com/docs/backups-restore\n'
  printf '  5. Read the update guide before you install a newer release: https://agovena.com/docs/updates\n'
  if [[ -n "$PACKAGES" ]]; then
    printf '  6. Enable and configure the extra packages in Admin > Modules and Admin > Extensions.\n'
  fi
}

main() {
  parse_args "$@"
  preflight
  collect_answers
  set_platform_paths
  confirm_summary

  (umask 077 && : >> "$LOG_FILE")
  chmod 0600 "$LOG_FILE"
  {
    printf '\n===== Agovena installer %s started %s on %s =====\n' "$INSTALLER_VERSION" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$OS_NAME"
    printf 'domain=%s webserver=%s database=%s ssl=%s firewall=%s store_setup=%s presets=%s packages=%s release=%s\n' \
      "$DOMAIN" "$WEBSERVER" "$DB_MODE" "$SSL" "$FIREWALL" "$STORE_SETUP" "$PRESETS" "$PACKAGES" "$RELEASE"
  } >> "$LOG_FILE"
  # From here on everything printed also goes to the log, until stop_logging. Secrets are never
  # printed; the terminal stays reachable on 3 and 4 for the setup link at the end.
  exec 3>&1 4>&2
  exec > >(tee -a "$LOG_FILE") 2>&1
  TEE_PID=$!

  install_system_packages
  setup_database
  download_release
  install_application_files
  configure_environment
  set_permissions
  configure_php_fpm
  install_store
  set_permissions
  configure_services
  configure_webserver
  configure_firewall
  configure_ssl
  run_doctor
  stop_logging
  finish
}

# Sourcing the file (for the helper tests in scripts/install/tests) defines the functions only.
if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
  main "$@"
fi
