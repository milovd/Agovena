"""Tests of the helper functions in scripts/install/install.sh (sourced, so main does not run)."""

from __future__ import annotations

import os
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
INSTALLER = ROOT / "scripts/install/install.sh"


def bash(snippet: str, **env: str) -> subprocess.CompletedProcess[str]:
    script = f'source "{INSTALLER}"\ntrap - ERR EXIT\nset +e\n{snippet}\n'
    return subprocess.run(
        ["bash", "-c", script],
        text=True,
        capture_output=True,
        env={"PATH": os.environ.get("PATH", "/usr/bin:/bin"), **env},
    )


class InstallerHelpersTest(unittest.TestCase):
    def test_env_set_replaces_the_first_key_and_appends_missing_keys(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            env_file = Path(tmp) / ".env"
            env_file.write_text("APP_ENV=local\n# DB_PASSWORD=commented\nDB_PASSWORD=\nDB_PASSWORD=dup\nLAST=1", encoding="utf-8")
            result = bash(
                f'env_set APP_ENV production "{env_file}"; env_set DB_PASSWORD "$(env_quote "$PW")" "{env_file}"; '
                f'env_set NEW_KEY value "{env_file}"; env_get DB_PASSWORD "{env_file}"',
                PW="a b'c\"d$e\\f",
            )
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(result.stdout, "a b'c\"d$e\\f")
            self.assertEqual(
                env_file.read_text(encoding="utf-8"),
                "APP_ENV=production\n# DB_PASSWORD=commented\nDB_PASSWORD=\"a b'c\\\"d$e\\\\f\"\nLAST=1\nNEW_KEY=value\n",
            )

    def test_env_quote(self) -> None:
        cases = {"plain-1.2@x:y/z+": "plain-1.2@x:y/z+", "My Store": "'My Store'", "Bob's": '"Bob\'s"'}
        for value, expected in cases.items():
            with self.subTest(value=value):
                self.assertEqual(bash('env_quote "$V"', V=value).stdout, expected)

    def test_password_rules_match_core(self) -> None:
        cases = {
            "Short1!": "at least 10 characters",
            "lowercase-only1": "an uppercase letter",
            "UPPERCASE-ONLY1": "a lowercase letter",
            "No-Numbers-Here": "a number",
            "NoSymbols12345": "a symbol",
        }
        for password, problem in cases.items():
            with self.subTest(password=password):
                result = bash('password_problem "$P"', P=password)
                self.assertEqual(result.returncode, 0)
                self.assertEqual(result.stdout, problem)
        self.assertEqual(bash('password_problem "$P"', P="Good-Pass-123").returncode, 1)

    def test_versions_domains_and_lists(self) -> None:
        self.assertEqual(bash("version_ge 0.1.0 0.1.0 && version_ge 0.10.0 0.9.9 && ! version_ge 0.0.4 0.1.0").returncode, 0)
        self.assertEqual(bash("valid_domain store.example && valid_domain shop.example.co.uk").returncode, 0)
        for bad in ("localhost", "http://store.example", "store.example/path", "-bad.example", ""):
            with self.subTest(domain=bad):
                self.assertNotEqual(bash('valid_domain "$D"', D=bad).returncode, 0)
        self.assertEqual(bash('valid_presets "physical,downloadable" && valid_presets ""').returncode, 0)
        self.assertNotEqual(bash('valid_presets "physical,wholesale"').returncode, 0)
        self.assertNotEqual(bash('valid_list "mollie;rm -rf /"').returncode, 0)

    def test_password_variables_leave_the_environment_of_started_commands(self) -> None:
        result = bash(
            'printf "%s|%s|" "$ADMIN_PASSWORD" "$DB_PASSWORD"; env | grep -c "PASSWORD" || true',
            AGOVENA_ADMIN_PASSWORD="Owner-Pass-1!",
            AGOVENA_DB_PASSWORD="db-pass-2",
        )
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(result.stdout.strip(), "Owner-Pass-1!|db-pass-2|0")

    def test_password_options_are_refused(self) -> None:
        for option in ("--admin-password", "--db-password", "--password"):
            with self.subTest(option=option):
                result = subprocess.run(["bash", str(INSTALLER), option, "secret"], text=True, capture_output=True)
                self.assertEqual(result.returncode, 1)
                self.assertIn("not accepted as options", result.stderr)
                self.assertNotIn("secret", result.stderr)

    def test_store_setup_defaults_to_web_when_interactive_and_cli_without_questions(self) -> None:
        self.assertEqual(bash('INTERACTIVE=1; resolve_store_setup; printf %s "$STORE_SETUP"').stdout, "web")
        self.assertEqual(bash('INTERACTIVE=0; resolve_store_setup; printf %s "$STORE_SETUP"').stdout, "cli")
        self.assertEqual(
            bash('INTERACTIVE=0; resolve_store_setup; printf %s "$STORE_SETUP"', AGOVENA_STORE_SETUP="WEB").stdout, "web"
        )
        self.assertEqual(
            bash('INTERACTIVE=1; resolve_store_setup; printf %s "$STORE_SETUP"', AGOVENA_STORE_SETUP="cli").stdout, "cli"
        )
        result = bash("INTERACTIVE=1; resolve_store_setup", AGOVENA_STORE_SETUP="browser")
        self.assertEqual(result.returncode, 1)
        self.assertIn("--store-setup must be web or cli", result.stderr)

    def test_store_options_are_refused_with_the_setup_link(self) -> None:
        cases = {
            "AGOVENA_ADMIN_EMAIL": "--admin-email",
            "AGOVENA_ADMIN_PASSWORD": "AGOVENA_ADMIN_PASSWORD",
            "AGOVENA_STORE_NAME": "--store-name",
            "AGOVENA_PRESETS": "--presets",
            "AGOVENA_TIMEZONE": "--timezone",
        }
        for variable, option in cases.items():
            with self.subTest(variable=variable):
                result = bash("INTERACTIVE=0; resolve_store_setup", AGOVENA_STORE_SETUP="web", **{variable: "x-Secret-1!"})
                self.assertEqual(result.returncode, 1)
                self.assertIn(f"{option} is for --store-setup cli", result.stderr)
                self.assertNotIn("x-Secret-1!", result.stderr)
        # The same options are fine for the command line setup.
        result = bash("INTERACTIVE=0; resolve_store_setup", AGOVENA_STORE_SETUP="cli", AGOVENA_ADMIN_EMAIL="o@example.com")
        self.assertEqual(result.returncode, 0, result.stderr)

    def test_help_and_unknown_option(self) -> None:
        self.assertEqual(subprocess.run(["bash", str(INSTALLER), "--help"], capture_output=True).returncode, 0)
        result = subprocess.run(["bash", str(INSTALLER), "--colour"], text=True, capture_output=True)
        self.assertEqual(result.returncode, 1)
        self.assertIn("Unknown option", result.stderr)

    def test_supported_and_unsupported_systems(self) -> None:
        cases = {
            ('ubuntu', '24.04'): "ubuntu-24.04 8.3",
            ('ubuntu', '22.04'): "ubuntu-22.04 8.3",
            ('debian', '12'): "debian-12 8.3",
            ('debian', '13'): "debian-13 8.4",
            ('rocky', '9.6'): "rocky-9 8.3",
            ('almalinux', '9.7'): "almalinux-9 8.3",
        }
        with tempfile.TemporaryDirectory() as tmp:
            os_release = Path(tmp) / "os-release"
            for (os_id, version), expected in cases.items():
                with self.subTest(os=os_id, version=version):
                    os_release.write_text(f'ID={os_id}\nVERSION_ID="{version}"\n', encoding="utf-8")
                    result = bash('detect_os && printf "%s %s" "$OS_KEY" "$PHP_VERSION"', AGOVENA_OS_RELEASE_FILE=str(os_release))
                    self.assertEqual(result.stdout, expected, result.stderr)
            for os_id, version, name in (("ubuntu", "26.04", "Ubuntu 26.04 LTS"), ("fedora", "43", "Fedora Linux 43"), ("centos", "9", "CentOS Stream 9")):
                with self.subTest(os=os_id, version=version):
                    os_release.write_text(f'ID={os_id}\nVERSION_ID="{version}"\nPRETTY_NAME="{name}"\n', encoding="utf-8")
                    result = subprocess.run(
                        ["bash", "-c", f'source "{INSTALLER}"; detect_os'],
                        text=True,
                        capture_output=True,
                        env={"PATH": os.environ.get("PATH", "/usr/bin:/bin"), "AGOVENA_OS_RELEASE_FILE": str(os_release)},
                    )
                    self.assertEqual(result.returncode, 1)
                    self.assertIn(f"{name} is not supported", result.stderr)

if __name__ == "__main__":
    unittest.main()
