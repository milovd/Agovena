"""Tests for .github/scripts/release_gate.py. Run: python3 -m unittest discover -s .github/scripts/tests

Fixtures are trimmed GitHub API responses: runs-green/jobs-green are CI run 48378589918 on commit
ab621920 (7 jobs, all green); runs-v0.0.2 is the answer for the v0.0.2 commit 7dbbfba8, which was
released without any CI run on that exact commit.
"""

from __future__ import annotations

import contextlib
import copy
import io
import json
import os
import sys
import tempfile
import unittest
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))

import release_gate as gate  # noqa: E402

GREEN_SHA = "ab621920d3b8cb5f0aa2977d8781139228addf2f"
V002_SHA = "7dbbfba8357f5e39a1c773a2e4bf2acec6ead21b"


def fixture(name: str) -> dict:
    return json.loads((HERE / "fixtures" / name).read_text(encoding="utf-8"))


def mariadb_shards(jobs: list[dict], conclusions: tuple[str, ...] = ("success",) * 4) -> list[dict]:
    """The sharded CI: replace the single mariadb job by `mariadb (1)` to `mariadb (4)`."""
    base = next(j for j in jobs if j["name"] == "mariadb")
    rest = [j for j in jobs if j["name"] != "mariadb"]
    shards = []
    for index, conclusion in enumerate(conclusions, start=1):
        shard = copy.deepcopy(base)
        shard["id"] = base["id"] + index
        shard["name"] = f"mariadb ({index})"
        shard["conclusion"] = conclusion
        shards.append(shard)
    return rest + shards


class FakeClient(gate.GitHubClient):
    """Serves fixture pages; a list of responses per path simulates CI progressing between polls."""

    def __init__(self, responses: dict[str, list[dict]]) -> None:
        super().__init__("milovd/Agovena", token=None)
        self.responses = responses
        self.calls: list[tuple[str, dict]] = []

    def get(self, path: str, params: dict) -> dict:
        self.calls.append((path, dict(params)))
        queue = self.responses[path]
        return queue.pop(0) if len(queue) > 1 else queue[0]


RUNS_PATH = "/repos/milovd/Agovena/actions/workflows/ci.yml/runs"


def jobs_path(run_id: int) -> str:
    return f"/repos/milovd/Agovena/actions/runs/{run_id}/jobs"


def green_runs() -> dict:
    return fixture("runs-green.json")


def green_jobs() -> dict:
    return fixture("jobs-green.json")


def run(run_id: int, status: str = "completed", conclusion: str | None = "success", **extra) -> dict:
    return {"id": run_id, "head_sha": GREEN_SHA, "status": status, "conclusion": conclusion,
            "event": "push", "head_branch": extra.pop("branch", "main"), "run_attempt": 1, **extra}


def job(name: str, conclusion: str | None = "success", status: str = "completed") -> dict:
    return {"name": name, "status": status, "conclusion": conclusion}


class VersionCheckTest(unittest.TestCase):
    CONFIG = "<?php\n\nreturn [\n    'name' => 'Agovena',\n    'version' => '0.0.3',\n    'packages' => ['version' => '9.9.9'],\n];\n"

    def test_matching_tag_passes(self) -> None:
        self.assertEqual(gate.check_version("v0.0.3", self.CONFIG), [])

    def test_mismatching_tag_is_refused_with_both_versions(self) -> None:
        errors = gate.check_version("v0.0.4", self.CONFIG)
        self.assertEqual(len(errors), 1)
        self.assertIn("v0.0.4", errors[0])
        self.assertIn("0.0.3", errors[0])

    def test_tag_without_v_or_not_semver_is_refused(self) -> None:
        for tag in ("0.0.3", "v0.3", "release-0.0.3", "v0.0.3.1"):
            with self.subTest(tag=tag):
                self.assertTrue(gate.check_version(tag, self.CONFIG))

    def test_first_version_entry_is_the_platform_version(self) -> None:
        self.assertEqual(gate.read_config_version(self.CONFIG), "0.0.3")

    def test_missing_version_is_refused(self) -> None:
        self.assertIn("no 'version'", gate.check_version("v0.0.3", "<?php return [];")[0])

    def test_real_config_is_readable(self) -> None:
        config = HERE.parents[2] / "config" / "agovena.php"
        self.assertRegex(gate.read_config_version(config.read_text(encoding="utf-8")) or "", r"^\d+\.\d+\.\d+$")

    def test_cli_exit_codes(self) -> None:
        with tempfile.NamedTemporaryFile("w", suffix=".php", delete=False) as handle:
            handle.write(self.CONFIG)
        try:
            with contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(gate.main(["version", "--tag", "v0.0.3", "--config", handle.name]), 0)
            stderr = io.StringIO()
            with contextlib.redirect_stderr(stderr):
                self.assertEqual(gate.main(["version", "--tag", "v0.0.2", "--config", handle.name]), 1)
            self.assertIn("::error title=Release gate::", stderr.getvalue())
        finally:
            os.unlink(handle.name)


class EvaluateTest(unittest.TestCase):
    def evaluate(self, runs: list[dict], jobs: dict[int, list[dict]]) -> gate.Verdict:
        return gate.evaluate(runs, lambda run_id: jobs.get(run_id, []), GREEN_SHA, "ci.yml")

    def test_real_green_run_passes(self) -> None:
        runs = green_runs()["workflow_runs"]
        verdict = self.evaluate(runs, {runs[0]["id"]: green_jobs()["jobs"]})
        self.assertEqual(verdict.status, gate.PASS, verdict.messages)
        self.assertIn("7 jobs", verdict.messages[0])

    def test_v002_commit_without_ci_run_would_have_been_refused(self) -> None:
        verdict = gate.evaluate(fixture("runs-v0.0.2.json")["workflow_runs"], lambda _: [], V002_SHA, "ci.yml")
        self.assertEqual(verdict.status, gate.MISSING)
        self.assertIn(V002_SHA, verdict.messages[0])

    def test_all_four_mariadb_shards_are_checked_without_knowing_job_names(self) -> None:
        runs = green_runs()["workflow_runs"]
        run_id = runs[0]["id"]
        jobs = mariadb_shards(green_jobs()["jobs"])
        self.assertEqual(self.evaluate(runs, {run_id: jobs}).status, gate.PASS)

        red = mariadb_shards(green_jobs()["jobs"], ("success", "success", "failure", "success"))
        verdict = self.evaluate(runs, {run_id: red})
        self.assertEqual(verdict.status, gate.FAIL)
        self.assertTrue(any("'mariadb (3)' is 'failure'" in m for m in verdict.messages), verdict.messages)

    def test_run_marked_success_with_a_skipped_job_is_refused(self) -> None:
        runs = green_runs()["workflow_runs"]
        jobs = green_jobs()["jobs"]
        jobs[-1]["conclusion"] = "skipped"
        verdict = self.evaluate(runs, {runs[0]["id"]: jobs})
        self.assertEqual(verdict.status, gate.FAIL)
        self.assertTrue(any("native-linux" in m and "skipped" in m for m in verdict.messages))

    def test_failed_run_is_refused_with_run_url(self) -> None:
        runs = green_runs()["workflow_runs"]
        runs[0]["conclusion"] = "failure"
        jobs = green_jobs()["jobs"]
        jobs[1]["conclusion"] = "failure"
        verdict = self.evaluate(runs, {runs[0]["id"]: jobs})
        self.assertEqual(verdict.status, gate.FAIL)
        self.assertIn("https://github.com/milovd/Agovena/actions/runs/48378589918", verdict.messages[0])
        self.assertTrue(any("'mariadb' is 'failure'" in m for m in verdict.messages))

    def test_in_progress_run_is_pending(self) -> None:
        verdict = self.evaluate([run(1, status="in_progress", conclusion=None)], {})
        self.assertEqual(verdict.status, gate.PENDING)

    def test_one_red_run_blocks_even_when_another_run_is_green(self) -> None:
        runs = [run(1, branch="dev"), run(2, branch="release/v0.0.3", conclusion="failure")]
        jobs = {1: [job("tests (8.3)")], 2: [job("tests (8.3)", "failure")]}
        verdict = self.evaluate(runs, jobs)
        self.assertEqual(verdict.status, gate.FAIL)
        self.assertTrue(any("release/v0.0.3" in m for m in verdict.messages))

    def test_rerun_to_green_counts_as_green(self) -> None:
        # The runs API reports the latest attempt; jobs are requested with filter=latest.
        verdict = self.evaluate([run(1, run_attempt=2)], {1: [job("mariadb (2)"), job("browser")]})
        self.assertEqual(verdict.status, gate.PASS)

    def test_cancelled_runs_are_ignored_next_to_a_green_run(self) -> None:
        runs = [run(1, conclusion="cancelled"), run(2)]
        verdict = self.evaluate(runs, {1: [job("tests (8.3)", "cancelled")], 2: [job("tests (8.3)")]})
        self.assertEqual(verdict.status, gate.PASS)

    def test_only_cancelled_runs_are_refused(self) -> None:
        verdict = self.evaluate([run(1, conclusion="cancelled")], {})
        self.assertEqual(verdict.status, gate.FAIL)

    def test_run_without_jobs_is_refused(self) -> None:
        self.assertEqual(self.evaluate([run(1)], {1: []}).status, gate.FAIL)

    def test_runs_for_other_commits_are_ignored(self) -> None:
        other = run(1)
        other["head_sha"] = V002_SHA
        self.assertEqual(self.evaluate([other], {1: [job("tests (8.3)")]}).status, gate.MISSING)


class GateLoopTest(unittest.TestCase):
    def loop(self, client: FakeClient, wait: float = 90, grace: float = 5) -> tuple[gate.Verdict, list[float]]:
        now = [0.0]
        sleeps: list[float] = []

        def sleep(seconds: float) -> None:
            sleeps.append(seconds)
            now[0] += seconds

        verdict = gate.gate_ci(client, GREEN_SHA, "ci.yml", wait, grace, 60, sleep=sleep,
                               clock=lambda: now[0], out=lambda _: None)
        return verdict, sleeps

    def test_waits_for_running_ci_then_passes(self) -> None:
        running = green_runs()
        running["workflow_runs"][0].update(status="in_progress", conclusion=None)
        client = FakeClient({RUNS_PATH: [running, running, green_runs()],
                             jobs_path(48378589918): [green_jobs()]})
        verdict, sleeps = self.loop(client)
        self.assertEqual(verdict.status, gate.PASS, verdict.messages)
        self.assertEqual(sleeps, [60, 60])
        self.assertIn(("head_sha", GREEN_SHA), client.calls[0][1].items())
        jobs_call = next(params for path, params in client.calls if path.endswith("/jobs"))
        self.assertEqual(jobs_call["filter"], "latest")

    def test_gives_up_when_ci_keeps_running(self) -> None:
        running = green_runs()
        running["workflow_runs"][0].update(status="queued", conclusion=None)
        verdict, sleeps = self.loop(FakeClient({RUNS_PATH: [running]}), wait=3)
        self.assertEqual(verdict.status, gate.FAIL)
        self.assertEqual(len(sleeps), 3)
        self.assertIn("CI did not finish", verdict.messages[-1])

    def test_missing_run_only_gets_the_grace_period(self) -> None:
        verdict, sleeps = self.loop(FakeClient({RUNS_PATH: [fixture("runs-v0.0.2.json")]}), wait=90, grace=2)
        self.assertEqual(verdict.status, gate.FAIL)
        self.assertEqual(len(sleeps), 2)
        self.assertIn("no CI run appeared", verdict.messages[-1])

    def test_failure_returns_immediately_without_waiting(self) -> None:
        runs = green_runs()
        runs["workflow_runs"][0]["conclusion"] = "failure"
        verdict, sleeps = self.loop(FakeClient({RUNS_PATH: [runs], jobs_path(48378589918): [green_jobs()]}))
        self.assertEqual(verdict.status, gate.FAIL)
        self.assertEqual(sleeps, [])

    def test_job_pages_are_followed(self) -> None:
        many = [job(f"shard ({i})") for i in range(1, 131)]
        client = FakeClient({RUNS_PATH: [{"total_count": 1, "workflow_runs": [run(5)]}],
                             jobs_path(5): [{"total_count": 130, "jobs": many[:100]},
                                            {"total_count": 130, "jobs": many[100:]}]})
        verdict, _ = self.loop(client)
        self.assertEqual(verdict.status, gate.PASS, verdict.messages)
        self.assertIn("130 jobs", verdict.messages[0])

    def test_cli_refuses_short_sha_and_reports_failures(self) -> None:
        stderr = io.StringIO()
        with contextlib.redirect_stderr(stderr):
            self.assertEqual(gate.main(["ci", "--repo", "milovd/Agovena", "--sha", "ab621920"]), 1)
        self.assertIn("40 character", stderr.getvalue())

        runs = green_runs()
        runs["workflow_runs"][0]["conclusion"] = "failure"
        client = FakeClient({RUNS_PATH: [runs], jobs_path(48378589918): [green_jobs()]})
        stderr = io.StringIO()
        with contextlib.redirect_stderr(stderr):
            code = gate.main(["ci", "--repo", "milovd/Agovena", "--sha", GREEN_SHA],
                             client_factory=lambda repo, token: client)
        self.assertEqual(code, 1)
        self.assertIn("concluded 'failure'", stderr.getvalue())

    def test_cli_passes_on_green_fixture(self) -> None:
        client = FakeClient({RUNS_PATH: [green_runs()], jobs_path(48378589918): [green_jobs()]})
        stdout = io.StringIO()
        with contextlib.redirect_stdout(stdout):
            code = gate.main(["ci", "--repo", "milovd/Agovena", "--sha", GREEN_SHA],
                             client_factory=lambda repo, token: client)
        self.assertEqual(code, 0)
        self.assertIn("are green", stdout.getvalue())


if __name__ == "__main__":
    unittest.main()
