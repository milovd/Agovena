# Installation

- `install.sh` is the server installer. The Release workflow publishes it as a release asset with
  its checksum in `checksum.txt`; operators download it from the latest release (see
  `installation.md`). Run `bash install.sh --help` for the options. Interactively it asks only
  server questions and ends with a one-time setup link (`php artisan agovena:setup-link`) that
  opens the web installer; `--non-interactive` also sets up the store (`--store-setup cli`).
- `installation.md` is the source of the "Install Agovena" page on agovena.com
  (`agovena-site/content/en/docs/installation.md` is a copy of it). Its code blocks are the manual
  installation, and the install matrix runs them as written.
- `docblocks.py` turns the code blocks of `installation.md` for one system and web server into a
  script (`docblocks.py script`), and checks that the site pages carry the same blocks
  (`docblocks.py compare installation.md <site>/content/en/docs/installation.md <site>/content/nl/docs/installation.md`).

The workflow `.github/workflows/install-matrix.yml` installs Agovena with `install.sh` and with the
manual steps on every supported system, with Nginx and with Apache, and checks the result with
`.github/scripts/install/verify.sh`. Its interactive cases run `install.sh` in a terminal through
`.github/scripts/install/interactive.exp` and complete the web installer through the setup link
with `.github/scripts/install/wizard-walk.php`. Change the guide here first, then copy it to the site and
translate the prose of the Dutch page without touching its code blocks.

Supported systems are the ones that pass that workflow: Ubuntu 22.04 and 24.04, Debian 12 and 13,
Rocky Linux 9 and AlmaLinux 9. Add a system to `docblocks.py` (`OS_KEYS`, `LABELS`), `install.sh`
(`detect_os`), `run-case.sh` and the workflow matrix together, and call it supported only when
its cases are green.
