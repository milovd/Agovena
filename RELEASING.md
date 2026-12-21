# Releasing Agovena

Maintainer checklist for a Core release and the matching optional-packages release. Agovena is in beta: `main` is the beta line, all work lands on `dev`, and only a maintainer moves `main`. Never move a published tag; ship a new patch release instead.

## Gates

A release is published only when all of these hold. Gates 1, 2 and 6 are enforced by `.github/workflows/release.yml`, the rest are on the maintainer.

1. **CI is green on exactly the tagged commit.** The `gate` job of the Release workflow reads every run of `ci.yml` for the tagged commit through the GitHub API and refuses to build when a run or any of its jobs is not `success`: every matrix job and every shard, whatever its name. It waits up to 90 minutes for runs that are still going, so tagging right after pushing the release branch is fine. A commit that never ran CI is refused. To release after a flaky failure, re-run the failed jobs until the run is green, then re-run the Release workflow.
2. **The tag equals the version.** The tag must be `v` plus `version` in `config/agovena.php`.
3. **The upgrade from the previous release works.** The CI job `upgrade` installs the latest published release from its archive with optional-packages at the same tag and the demo data, upgrades it to the release archive of the commit following the [update guide](https://agovena.com/docs/updates), and checks migrations, package loading, storefront and Admin pages and that no store data changed. It then runs `agovena:backup`, `agovena:backup-verify`, changes data and restores through Admin > Database backups, which must bring the data back. It is part of gate 1.
4. **optional-packages is released first** when Core needs new package versions (see Order).
5. **The security advisory is ready** when the release fixes a vulnerability (see Advisory).
6. **The installation works on every supported system.** `.github/workflows/install-matrix.yml` installs the release archive of the commit with `scripts/install/install.sh` (non-interactively twice, to prove it is repeatable, and once per system in a terminal: server questions only, a setup link, `/install` refused without it, the web installer completed through it up to a working `/admin`, then a run on the installed store) and with every command of the manual guide `scripts/install/installation.md`, on Ubuntu 22.04 and 24.04, Debian 12 and 13, Rocky Linux 9 and AlmaLinux 9, with Nginx and with Apache. Ubuntu 24.04 also runs on a runner VM, and Rocky Linux and AlmaLinux also in a QEMU VM with SELinux enforcing. Each case must serve the storefront and `/admin/login`, pass `agovena:doctor`, process a job with the running queue worker, run the scheduler timer and keep passwords out of the log, the process list and (in the containers, traced with strace) the arguments of every command the installer or the guide starts. The workflow runs on every push to a `release/**` branch, and the `gate` job of the Release workflow refuses a tag whose commit has no green install-matrix run, the same way as for CI.

The release check (the verifier before a release) runs the install matrix ahead of the release branch in one of these ways, and reads the result per job (`ubuntu-22.04 installer nginx`, ...):

- push a commit that changes installation files to `dev`: `install-matrix-dev.yml` runs the same matrix;
- **Actions > Install matrix > Run workflow** on `dev` (maintainer);
- the weekly scheduled run on `main`, which also catches changes in the package repositories of the systems.

A failing case publishes the end of its logs as annotations on the job, so the cause is readable without signing in. Only call a system supported when all its cases are green, and update `SUPPORT.md` and the requirements page together.

The gate logic and the upgrade checks have their own tests in `.github/scripts/tests/` (CI job `release-tooling`):

```bash
python3 -m unittest discover -s .github/scripts/tests
NEW_ARCHIVE=dist/agovena-X.Y.Z.tar.gz .github/scripts/upgrade/upgrade-test.sh   # local upgrade test, needs rsync
```

## Order

1. **optional-packages first.** Merge its `dev` into `main` once its CI is green, create `release/vX.Y.Z` and an annotated `vX.Y.Z` tag, and publish a GitHub Release without assets. Core CI job `tests` runs against optional-packages `main`, and the Release workflow checks out optional-packages at the Core tag, so both must exist before Core is tagged.
2. **Core release commit on `dev`.** Bump `version` in `config/agovena.php`. Raise `agovena.packages.minimum_versions` only for a real contract break or a security reason, and only to versions that optional-packages `main` already ships: a minimum that `main` does not satisfy turns CI job `tests` red. If the release guide tells stores to pin `AGOVENA_PACKAGES_MONOREPO_REF` to the new tag, add the previous tag to `MonorepoDefaultRef::PREVIOUS` with a test. Minimums that follow from the provider SDK versions Core ships are named by `tests/Feature/Packages/PaymentSdkPackageMinimumsTest.php`, which is skipped below Core 0.1.0 and fails the release commit until they are set (v0.1.0: Mollie 1.0.4, Stripe 1.0.3). Set the default of `AGOVENA_PACKAGES_MONOREPO_REF` in `config/agovena.php` (`default_ref`) to the optional-packages tag of this release (`vX.Y.Z`, tagged in step 1), and add the tag it replaces to `MonorepoDefaultRef::PREVIOUS`: official packages install from that tag, resolved to its commit and recorded in the package lock. `dev` keeps `main` with a warning; `tests/Feature/Packages/PackageRefMoveTest.php` is skipped below Core 0.1.0 and fails the release commit until the tag is set. Run the full suite, `composer analyse`, `composer lint` and `npm run build`, push and wait for CI to be green on that commit.
3. **`dev` to `main`.** Fast-forward `main` to the green `dev` commit (maintainer only) and wait for CI on `main` to be green. It is the same commit, so it is checked again.
4. **Release branch and tag.** Create `release/vX.Y.Z` from `main` and push it, then tag that commit and push the tag:

   ```bash
   git tag -a vX.Y.Z --cleanup=verbatim -F notes.md
   git push origin vX.Y.Z
   ```

   `--cleanup=verbatim` keeps markdown headings that start with `#`. The tag message is the release notes; the workflow refuses a lightweight tag or an empty message.
5. **Check the published release.** Download the assets (archive, SBOM, `install.sh`, `checksum.txt`), run `sha256sum -c checksum.txt` and check that the archive holds no `.env`, database or internal docs.
6. **Docs.** Push the site changes for this release (`agovena-site`, deployed from its `main`) and check the update guide and package pages live. The installation page is a copy of `scripts/install/installation.md`; check that the site's English and Dutch pages carry exactly its code blocks before pushing: `python3 scripts/install/docblocks.py compare scripts/install/installation.md ../agovena-site/content/en/docs/installation.md ../agovena-site/content/nl/docs/installation.md`.

A patch release that must leave features on `dev` behind branches from the previous tag and cherry-picks the fixes; the same gates apply.

## Advisory

For a release that fixes a vulnerability:

1. Draft a GitHub Security Advisory in `milovd/Agovena` while preparing the release: affected and fixed versions, CVSS vector, CWE, impact, workarounds. Describe the fix neutrally in the release notes, without exploit steps.
2. Publish the advisory only after the release and its archive are available, and link the release in it. Request a CVE through GitHub when the issue warrants one.
3. `composer audit` and `npm audit` run in CI; Dependabot (`.github/dependabot.yml`) opens weekly update pull requests against `dev`, and GitHub opens security updates as soon as an advisory for a dependency exists.
