"""Tests of .github/scripts/install/secret-scan.sh, the check of verify.sh that no password or setup
link token shows up in the installer log, its output, the process list samples or the exec trace.

The scan itself runs while the process list sampler of run-case.sh may still run, so it must never
put a value it looks for on a command line: otherwise the sampler records the scan's own grep and
the next file it reads (the samples) "contains" the password.
"""

from __future__ import annotations

import os
import shutil
import subprocess
import sys
import tempfile
import threading
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
SCAN = ROOT / ".github/scripts/install/secret-scan.sh"
ANNOTATE = ROOT / ".github/scripts/install/annotate.py"
BASH = shutil.which("bash") or "/bin/bash"

SECRET = "Ci-0f1e2d3c4b5a69788796a5b4!x"
DB_SECRET = "9c8b7a6f5e4d3c2b1a0f9e8d7c6b5a4f3e2d1c0b9a8f7e6d"

# Commands the scan may run; each one is replaced by a wrapper that records its arguments.
COMMANDS = ("grep", "sed", "awk", "cat", "head", "tail", "tr", "wc", "cut", "sort", "uniq", "mktemp", "rm", "chmod", "env", "od")


def write_secrets(directory: Path, *values: str) -> Path:
    path = directory / "secrets.txt"
    path.write_text("".join(f"{value}\n" for value in values), encoding="utf-8")
    return path


def scan(secrets: Path, *files: Path, path: str | None = None) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        [BASH, str(SCAN), str(secrets), *map(str, files)],
        text=True,
        capture_output=True,
        env={"PATH": path or os.environ.get("PATH", "/usr/bin:/bin")},
    )


class SecretScanReportTest(unittest.TestCase):
    def test_a_clean_file_passes_without_output(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            log = directory / "ps-samples.log"
            log.write_text("bash install.sh --non-interactive\nmariadb\nphp artisan migrate --force\n", encoding="utf-8")
            result = scan(write_secrets(directory, SECRET, "", DB_SECRET), log, directory / "missing.log")
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
            self.assertEqual(result.stdout, "")

    def test_a_match_prints_the_line_with_the_value_masked(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            clean = directory / "agovena-install.log"
            clean.write_text("Installing packages\n", encoding="utf-8")
            log = directory / "ps-samples.log"
            log.write_text(
                f"bash install.sh\nmariadb -u agovena --password={DB_SECRET} agovena\n"
                f"php artisan agovena:install --password={SECRET} --name=Owner\n",
                encoding="utf-8",
            )
            result = scan(write_secrets(directory, SECRET, DB_SECRET), clean, log)
            self.assertEqual(result.returncode, 1)
            output = result.stdout + result.stderr
            self.assertNotIn(SECRET, output)
            self.assertNotIn(DB_SECRET, output)
            self.assertNotIn(str(clean), output)
            self.assertIn(f"{log}:", output)
            self.assertIn("  2:mariadb -u agovena --password=*** agovena", output)
            self.assertIn("  3:php artisan agovena:install --password=*** --name=Owner", output)

    def test_an_empty_line_in_the_secret_file_matches_nothing(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            log = directory / "agovena-install.log"
            log.write_text("anything at all\n", encoding="utf-8")
            self.assertEqual(scan(write_secrets(directory, "", ""), log).returncode, 0)


class SecretScanCommandLineTest(unittest.TestCase):
    def test_no_command_of_the_scan_gets_a_secret_as_an_argument(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            shims = directory / "bin"
            shims.mkdir()
            calls = directory / "calls.log"
            for name in COMMANDS:
                real = shutil.which(name)
                if real is None:
                    continue
                shim = shims / name
                shim.write_text(
                    f'#!{BASH}\nprintf "%s\\n" "{name} $*" >> "{calls}"\nexec "{real}" "$@"\n', encoding="utf-8"
                )
                shim.chmod(0o755)
            log = directory / "ps-samples.log"
            log.write_text(f"bash install.sh\nphp artisan agovena:install --password={SECRET}\n", encoding="utf-8")
            result = scan(write_secrets(directory, SECRET, DB_SECRET), log, path=str(shims))
            self.assertEqual(result.returncode, 1, result.stderr)
            self.assertTrue(calls.exists(), "the scan ran no command through the wrappers")
            recorded = calls.read_text(encoding="utf-8")
            self.assertNotIn(SECRET, recorded)
            self.assertNotIn(DB_SECRET, recorded)

    def test_a_fast_process_list_sampler_never_sees_a_secret_during_the_scan(self) -> None:
        # The same check as run-case.sh, much faster: read every command line while the scan runs
        # over a process list log of realistic size.
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            log = directory / "ps-samples.log"
            line = "/usr/bin/php8.3 artisan queue:work --sleep=1 --tries=3 --timeout=60 --backoff=5\n"
            log.write_text(line * 400_000, encoding="utf-8")
            secrets = write_secrets(directory, SECRET, DB_SECRET)
            seen: list[str] = []
            stop = threading.Event()

            def sample() -> None:
                while not stop.is_set():
                    for pid in os.listdir("/proc"):
                        if not pid.isdigit():
                            continue
                        try:
                            cmdline = Path(f"/proc/{pid}/cmdline").read_bytes().replace(b"\0", b" ").decode(errors="replace")
                        except OSError:
                            continue
                        if SECRET in cmdline or DB_SECRET in cmdline:
                            seen.append(cmdline.replace(SECRET, "***").replace(DB_SECRET, "***"))

            sampler = threading.Thread(target=sample, daemon=True)
            sampler.start()
            try:
                for _ in range(5):
                    self.assertEqual(scan(secrets, log, log).returncode, 0)
            finally:
                stop.set()
                sampler.join()
            self.assertEqual(seen[:3], [], "a secret was on a command line while the scan ran")


class AnnotationMaskTest(unittest.TestCase):
    def test_published_lines_mask_the_listed_values(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            directory = Path(tmp)
            log = directory / "install-output.log"
            log.write_text(f"Owner password {SECRET}\nDB {DB_SECRET}\nhttp://store.example/install?token={'a' * 48}\n", encoding="utf-8")
            result = subprocess.run(
                [
                    sys.executable,
                    str(ANNOTATE),
                    "--mask",
                    str(write_secrets(directory, SECRET, "", DB_SECRET)),
                    "--mask",
                    str(directory / "terminal-secrets.txt"),
                    "ubuntu-22.04 installer nginx",
                    str(log),
                ],
                text=True,
                capture_output=True,
            )
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertNotIn(SECRET, result.stdout)
            self.assertNotIn(DB_SECRET, result.stdout)
            self.assertIn("::error title=ubuntu-22.04 installer nginx / install-output.log::Owner password ***%0ADB ***%0A", result.stdout)
            self.assertIn("token=<hidden>", result.stdout)


if __name__ == "__main__":
    unittest.main()
