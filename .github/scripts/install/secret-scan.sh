#!/usr/bin/env bash
# Fails when a value of SECRET_FILE (one per line) appears in one of the FILEs (install-matrix
# workflow, called by verify.sh):
#   secret-scan.sh SECRET_FILE FILE...
# Prints each matching line with every value replaced by ***, so a failure names the process or
# log line without publishing the value. Missing FILEs are skipped.
#
# The values reach grep through a pipe (-f /dev/fd/N), never as arguments: the process list
# sampler of run-case.sh may still run, and a value on grep's command line would end up in the
# samples this script reads.

set -Eeuo pipefail

SECRETS="${1:?secret file}"
shift

secrets=()
while IFS= read -r secret || [[ -n "$secret" ]]; do
  [[ -n "$secret" ]] && secrets+=("$secret")
done < "$SECRETS"

mask() {
  local line="$1" secret
  for secret in "${secrets[@]}"; do
    line="${line//"$secret"/***}"
  done
  printf '%s\n' "${line:0:400}"
}

(( ${#secrets[@]} > 0 )) || exit 0

found=0
for file in "$@"; do
  [[ -f "$file" ]] || continue
  # printf is a shell builtin, so the values are on no command line.
  status=0
  matches="$(grep -nF -m 10 -f <(printf '%s\n' "${secrets[@]}") -- "$file")" || status=$?
  if (( status > 1 )); then
    printf 'cannot scan %s (grep exit %s)\n' "$file" "$status"
    exit 2
  fi
  [[ -n "$matches" ]] || continue
  found=1
  printf '%s:\n' "$file"
  while IFS= read -r line; do
    mask "  $line"
  done <<< "$matches"
done
exit "$found"
