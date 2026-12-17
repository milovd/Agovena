"""Tests of scripts/install/docblocks.py and of the manual installation guide it runs."""

from __future__ import annotations

import importlib.util
import subprocess
import sys
import tempfile
import textwrap
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
GUIDE = ROOT / "scripts/install/installation.md"
SPEC = importlib.util.spec_from_file_location("docblocks", ROOT / "scripts/install/docblocks.py")
docblocks = importlib.util.module_from_spec(SPEC)
sys.modules["docblocks"] = docblocks
SPEC.loader.exec_module(docblocks)

CI_SUBS = [
    ("https://github.com/milovd/Agovena/releases/latest/download", "file:///ci/dist"),
    ("read -rsp 'Owner password: ' OWNER_PASSWORD && echo", 'OWNER_PASSWORD="$CI_OWNER_PASSWORD"'),
]


def write(text: str) -> Path:
    handle = tempfile.NamedTemporaryFile("w", suffix=".md", delete=False, encoding="utf-8")
    handle.write(textwrap.dedent(text))
    handle.close()
    return Path(handle.name)


class GuideTest(unittest.TestCase):
    def test_every_system_and_web_server_gets_a_complete_script(self) -> None:
        for os_key in docblocks.OS_KEYS:
            family = docblocks.FAMILY[os_key]
            for webserver in docblocks.WEBSERVERS:
                with self.subTest(os=os_key, webserver=webserver):
                    run, skipped = docblocks.select(docblocks.parse(GUIDE), os_key, webserver)
                    text = "\n".join(block.content for block in run)
                    socket = "/run/php/agovena.sock" if family == "debian" else "/run/php-fpm/agovena.sock"
                    installer = "apt-get install" if family == "debian" else "dnf install"
                    self.assertIn(installer, text)
                    self.assertIn("sha256sum -c", text)
                    self.assertIn("agovena:install --no-interaction --password-file=-", text)
                    self.assertIn(socket, text)
                    self.assertIn("agovena-scheduler.timer", text)
                    self.assertIn("agovena:doctor", text)
                    if webserver == "nginx":
                        self.assertIn("nginx -t", text)
                        self.assertNotIn("apachectl", text)
                    else:
                        self.assertIn("apachectl configtest", text)
                        self.assertNotIn("nginx -t", text)
                    # Exactly one package block per system.
                    package_blocks = [b for b in run if "systemctl enable --now mariadb" in b.content]
                    self.assertEqual(len(package_blocks), 1, [b.line for b in package_blocks])
                    self.assertTrue(all(b.attrs.get("ci") == "skip" for b in skipped))
                    script = docblocks.build_script(GUIDE, os_key, webserver, CI_SUBS)
                    subprocess.run(["bash", "-n"], input=script, text=True, check=True)

    def test_selinux_steps_only_on_rhel(self) -> None:
        for os_key in docblocks.OS_KEYS:
            run, _ = docblocks.select(docblocks.parse(GUIDE), os_key, "nginx")
            has_selinux = any("semanage fcontext" in block.content for block in run)
            self.assertEqual(has_selinux, docblocks.FAMILY[os_key] == "rhel", os_key)

    def test_guide_has_no_em_dash_and_no_password_options(self) -> None:
        text = GUIDE.read_text(encoding="utf-8")
        self.assertNotIn("\u2014", text)
        for block in docblocks.parse(GUIDE):
            self.assertNotRegex(block.content, r"--password(?!-file)", f"line {block.line}")

    def test_ci_substitutions_are_present_in_the_guide(self) -> None:
        # build_script fails when a substitution is not found, so the CI harness and the guide
        # cannot drift apart silently.
        docblocks.build_script(GUIDE, "debian-12", "apache", CI_SUBS)
        with self.assertRaises(docblocks.GuideError):
            docblocks.build_script(GUIDE, "debian-12", "apache", [("not in the guide", "x")])


class ParserTest(unittest.TestCase):
    def test_tabs_attributes_and_unknown_labels(self) -> None:
        guide = write(
            """
            ```bash
            echo all
            ```
            :::tabs
            :::tab Debian 12
            ```bash
            echo debian12
            ```
            :::
            :::tab Rocky Linux and AlmaLinux
            ```bash ci=skip
            echo rhel-skipped
            ```
            :::
            :::
            ```bash os=rhel ci=selinux
            echo selinux
            ```
            ```env
            NOT=run
            ```
            """
        )
        run, skipped = docblocks.select(docblocks.parse(guide), "debian-12", "nginx")
        self.assertEqual([b.content.strip() for b in run], ["echo all", "echo debian12"])
        self.assertEqual(skipped, [])
        run, skipped = docblocks.select(docblocks.parse(guide), "rocky-9", "apache")
        self.assertEqual([b.content.strip() for b in run], ["echo all", "echo selinux"])
        self.assertEqual([b.content.strip() for b in skipped], ["echo rhel-skipped"])
        script = docblocks.build_script(guide, "rocky-9", "apache", [])
        self.assertIn('run_block 4 ', script)
        self.assertIn(' selinux\n', script)

        bad = write(
            """
            :::tabs
            :::tab Gentoo
            ```bash
            echo nope
            ```
            :::
            :::
            """
        )
        with self.assertRaises(docblocks.GuideError):
            docblocks.select(docblocks.parse(bad), "debian-12", "nginx")

    def test_indented_fences_and_bad_attributes(self) -> None:
        guide = write(
            """
            1. Step

               ```bash
               echo indented
                 echo nested
               ```
            """
        )
        (block,) = docblocks.parse(guide)
        self.assertEqual(block.content, "echo indented\n  echo nested\n")
        with self.assertRaises(docblocks.GuideError):
            docblocks.parse(write("```bash ci=maybe\necho\n```\n"))
        with self.assertRaises(docblocks.GuideError):
            docblocks.parse(write("```bash\necho\n"))

    def test_generated_script_runs_blocks_in_fresh_shells_and_stops_on_failure(self) -> None:
        guide = write(
            """
            ```bash
            cd /tmp
            MARK=set
            ```
            ```bash
            echo "pwd=$(pwd) mark=${MARK:-unset}"
            ```
            ```bash
            false
            echo not-reached
            ```
            ```bash
            echo after-failure
            ```
            """
        )
        script = docblocks.build_script(guide, "debian-12", "nginx", [])
        result = subprocess.run(["bash"], input=script, text=True, capture_output=True, env={"HOME": "/", "PATH": "/usr/bin:/bin"})
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("pwd=/ mark=unset", result.stdout)
        self.assertNotIn("not-reached", result.stdout)
        self.assertNotIn("after-failure", result.stdout)
        self.assertIn("FAILED: docs block 3", result.stderr)

    def test_compare_finds_a_changed_code_block(self) -> None:
        guide = write("Intro\n```bash\necho one\n```\n")
        same = write("Inleiding in het Nederlands\n```bash\necho one\n```\n")
        changed = write("Inleiding\n```bash\necho two\n```\n")
        self.assertEqual(docblocks.compare(guide, [same]), [])
        self.assertTrue(docblocks.compare(guide, [changed]))


if __name__ == "__main__":
    unittest.main()
