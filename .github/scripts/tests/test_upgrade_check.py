"""Tests for .github/scripts/upgrade/upgrade_check.py (snapshot and compare on a real SQLite file).

Run: python3 -m unittest discover -s .github/scripts/tests
"""

from __future__ import annotations

import json
import os
import sqlite3
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "upgrade"))

import upgrade_check as check  # noqa: E402

SECRET_HASH = "$2y$12$abcdefghijklmnopqrstuvSECRETHASHVALUE0123456789"


class SnapshotCompareTest(unittest.TestCase):
    def setUp(self) -> None:
        self.tmp = tempfile.TemporaryDirectory()
        self.db = os.path.join(self.tmp.name, "store.sqlite")
        self.public = os.path.join(self.tmp.name, "public")
        os.makedirs(os.path.join(self.public, "products"))
        Path(self.public, "products", "tee.jpg").write_bytes(b"x" * 100)
        con = sqlite3.connect(self.db)
        con.executescript(f"""
            create table orders (id integer primary key, number text, total_amount integer);
            create table users (id integer primary key, email text, password text);
            create table settings ("group" text, "key" text, value text);
            create table cache (key text primary key, value text);
            create table migrations (id integer primary key, migration text);
            create table agovena_packages (kind text, agovena_id text, installed_version text, version_constraint text);
            create table agovena_modules (module_id text, version text, enabled integer, enabled_at text);
            create table agovena_extensions (extension_id text, version text, enabled integer);
            insert into orders values (1, 'A-1', 1000), (2, 'A-2', 2500);
            insert into users values (1, 'owner@example.test', '{SECRET_HASH}');
            insert into settings values ('general', 'site_name', '"Shop"');
            insert into cache values ('a', '1');
            insert into migrations values (1, '0001_create_orders'), (2, '0002_create_users');
            insert into agovena_packages values ('module', 'downloads', '1.1.2', 'v0.0.2');
            insert into agovena_modules values ('downloads', '1.1.2', 1, '2026-12-01'),
                                               ('events', '1.1.2', 0, null);
        """)
        con.commit()
        con.close()
        self.before = check.snapshot(self.db, self.public)

    def tearDown(self) -> None:
        self.tmp.cleanup()

    def sql(self, statements: str) -> None:
        con = sqlite3.connect(self.db)
        con.executescript(statements)
        con.commit()
        con.close()

    def diffs(self, allow: set[str] | None = None) -> list[str]:
        return check.compare(self.before, check.snapshot(self.db, self.public), allow or set())[0]

    def test_unchanged_store_has_no_differences(self) -> None:
        self.assertEqual(self.diffs(), [])

    def test_snapshot_holds_digests_not_values(self) -> None:
        dumped = json.dumps(self.before)
        self.assertNotIn(SECRET_HASH, dumped)
        self.assertNotIn("owner@example.test", dumped)

    def test_changed_value_names_table_and_column(self) -> None:
        self.sql("update orders set total_amount = 1 where id = 2")
        self.assertEqual(self.diffs(), ["checksum orders.total_amount changed"])

    def test_deleted_row_changes_count_and_checksums(self) -> None:
        self.sql("delete from orders where id = 1")
        diffs = self.diffs()
        self.assertIn("row count orders: 2 -> 1", diffs)
        self.assertIn("checksum orders.number changed", diffs)

    def test_new_column_and_new_table_are_not_differences(self) -> None:
        self.sql("alter table orders add column tax_amount integer default 0; create table subscriptions (id integer primary key);")
        diffs, notes = check.compare(self.before, check.snapshot(self.db, self.public), set())
        self.assertEqual(diffs, [])
        self.assertTrue(any("new columns in orders" in n for n in notes))
        self.assertTrue(any("tables added: ['subscriptions']" in n for n in notes))

    def test_dropped_column_or_table_is_a_difference(self) -> None:
        self.sql("alter table orders drop column total_amount; drop table cache;")
        diffs = self.diffs()
        self.assertIn("column orders.total_amount disappeared", diffs)
        self.assertIn("tables dropped: ['cache']", diffs)

    def test_allowed_tables_may_change_count(self) -> None:
        self.sql("insert into cache values ('b', '2'); insert into migrations values (3, '0003_add_indexes');")
        self.assertEqual(self.diffs({"cache", "migrations"}), [])
        self.assertIn("row count cache: 1 -> 2", self.diffs({"migrations"}))

    def test_package_update_may_change_its_own_row(self) -> None:
        # agovena:upgrade moves a package below the Core minimum: version and timestamps change.
        self.sql("update agovena_modules set version = '1.1.5' where module_id = 'downloads'; "
                 "update agovena_packages set installed_version = '1.1.5' where agovena_id = 'downloads';")
        diffs, notes = check.compare(self.before, check.snapshot(self.db, self.public), set())
        self.assertEqual(diffs, [])
        self.assertTrue(any("package row agovena_modules.version changed with the package update" in n for n in notes))

    def test_package_update_cannot_mask_a_different_package_timestamp_change(self) -> None:
        self.sql("update agovena_modules set version = '1.1.5', enabled_at = '2026-12-10' "
                 "where module_id = 'downloads'; "
                 "update agovena_modules set enabled_at = '2026-12-10' where module_id = 'events'")
        self.assertIn("checksum agovena_modules.enabled_at changed for unchanged package events", self.diffs())

    def test_package_row_change_without_a_version_move_is_a_difference(self) -> None:
        self.sql("update agovena_modules set enabled = 0 where module_id = 'downloads'")
        diffs = self.diffs()
        self.assertIn("checksum agovena_modules.enabled changed", diffs)
        self.assertIn("packages no longer enabled: ['downloads']", diffs)

    def test_disappearing_migration_is_a_difference(self) -> None:
        self.sql("delete from migrations where id = 2")
        self.assertIn("migrations disappeared: ['0002_create_users']", self.diffs({"migrations"}))

    def test_public_files_may_be_added_but_not_lost_or_changed(self) -> None:
        Path(self.public, "image-variants").mkdir()
        Path(self.public, "image-variants", "tee.jpg.320w.webp").write_bytes(b"w")
        self.assertEqual(self.diffs(), [])
        Path(self.public, "products", "tee.jpg").write_bytes(b"x" * 10)
        self.assertIn("public files changed size: ['products/tee.jpg']", self.diffs())
        os.unlink(os.path.join(self.public, "products", "tee.jpg"))
        self.assertIn("public files missing: ['products/tee.jpg']", self.diffs())

    def test_disabled_or_removed_package_is_a_difference(self) -> None:
        self.sql("update agovena_modules set enabled = 0")
        diffs = self.diffs()
        self.assertIn("packages no longer enabled: ['downloads']", diffs)
        self.sql("delete from agovena_packages")
        self.assertIn("packages disappeared: ['downloads']", self.diffs())

    def test_package_update_is_reported_not_a_difference(self) -> None:
        self.sql("update agovena_packages set installed_version = '1.1.4', version_constraint = 'main';"
                 "update agovena_modules set version = '1.1.4'")
        diffs, notes = check.compare(self.before, check.snapshot(self.db, self.public), set())
        self.assertEqual(diffs, [])
        self.assertIn("package downloads: 1.1.2 (v0.0.2) -> 1.1.4 (main)", notes)

    def test_cli_compare_exit_codes(self) -> None:
        before = os.path.join(self.tmp.name, "a.json")
        after = os.path.join(self.tmp.name, "b.json")
        with open(before, "w") as handle:
            json.dump(self.before, handle)
        self.sql("update settings set value = '\"Changed\"'")
        with open(after, "w") as handle:
            json.dump(check.snapshot(self.db, self.public), handle)
        with open(os.devnull, "w") as null:
            stdout, stderr = sys.stdout, sys.stderr
            sys.stdout = sys.stderr = null
            try:
                self.assertEqual(check.main(["compare", before, after]), 1)
                self.assertEqual(check.main(["compare", before, after, "--expect-different"]), 0)
                self.assertEqual(check.main(["compare", before, before, "--expect-different"]), 1)
                self.assertEqual(check.main(["compare", before, before]), 0)
            finally:
                sys.stdout, sys.stderr = stdout, stderr


class CapabilityProductsTest(unittest.TestCase):
    """The probe opens the page of every active product with stored capability config."""

    def setUp(self) -> None:
        self.con = sqlite3.connect(":memory:")

    def tearDown(self) -> None:
        self.con.close()

    def test_active_products_with_plain_or_encrypted_config_are_listed_once(self) -> None:
        self.con.executescript("""
            create table products (id integer primary key, slug text, status text);
            create table product_capabilities (id integer primary key, product_id integer, config text, config_encrypted text);
            insert into products values (1, 'vps-small', 'active'), (2, 'domain-com', 'active'), (3, 'tee', 'active'),
                                        (4, 'old-plan', 'draft'), (5, 'license', 'active');
            insert into product_capabilities values (1, 1, '{"plan":"s"}', 'eyJpdiI6'), (2, 1, null, 'eyJpdiI6'),
                                                    (3, 2, null, 'eyJpdiI6'), (4, 4, '{}', 'eyJpdiI6'),
                                                    (5, 5, null, ''), (6, 3, null, null);
        """)
        self.assertEqual(check._capability_products(self.con), ["vps-small", "domain-com"])
        self.assertEqual(check._capability_products(self.con, limit=1), ["vps-small"])

    def test_a_store_without_capability_tables_has_none(self) -> None:
        self.con.executescript("create table products (id integer primary key, slug text, status text);")
        self.assertEqual(check._capability_products(self.con), [])


class ImportsPageTest(unittest.TestCase):
    """The probe opens Admin > Imports only on a store that has the v0.1.0 import tables."""

    def lookup(self, con: sqlite3.Connection) -> dict:
        def one(sql: str):
            row = con.execute(sql).fetchone()
            return int(row[0]) if row and row[0] is not None else None
        return check._lookup(one, con)

    def test_imports_follow_the_source_imports_table(self) -> None:
        con = sqlite3.connect(":memory:")
        con.executescript("""
            create table orders (id integer primary key, number text);
            create table invoices (id integer primary key, number text);
            create table products (id integer primary key, slug text, status text);
            create table customers (id integer primary key, email text);
            create table agovena_modules (module_id text, enabled integer);
        """)
        self.assertFalse(self.lookup(con)["imports"])
        con.execute("create table source_imports (id integer primary key)")
        self.assertTrue(self.lookup(con)["imports"])
        con.close()


class TokenExpiryTest(unittest.TestCase):
    NOW = check.datetime(2026, 12, 17, 10, 0, tzinfo=check.timezone.utc)
    TOKENS = {"open": {"id": 7, "token": "7|x"}, "dated": {"id": 8, "token": "8|y", "expires_at": "2027-01-16 10:00:00"}}

    def problems(self, rows: dict, phase: str) -> list[str]:
        return check.token_expiry_problems(rows, self.TOKENS, phase, self.NOW, 90)

    def test_before_the_upgrade_the_open_token_has_no_expiry(self) -> None:
        self.assertEqual(self.problems({7: None, 8: "2027-01-16 10:00:00"}, "before"), [])
        self.assertEqual(len(self.problems({7: "2027-03-17 23:59:59", 8: "2027-01-16 10:00:00"}, "before")), 1)

    def test_after_the_upgrade_the_open_token_gets_the_default_term_and_the_dated_one_keeps_its_date(self) -> None:
        self.assertEqual(self.problems({7: "2027-03-17 23:59:59", 8: "2027-01-16 10:00:00"}, "after"), [])

    def test_an_open_token_left_without_expiry_or_a_wrong_term_fails(self) -> None:
        self.assertIn("still has none", self.problems({7: None, 8: "2027-01-16 10:00:00"}, "after")[0])
        self.assertIn("expected about 90 days", self.problems({7: "2027-12-31 23:59:59", 8: "2027-01-16 10:00:00"}, "after")[0])

    def test_a_revoked_or_redated_token_fails(self) -> None:
        self.assertIn("disappeared", self.problems({8: "2027-01-16 10:00:00"}, "after")[0])
        self.assertIn("changed its date", self.problems({7: "2027-03-17 23:59:59", 8: "2027-03-17 23:59:59"}, "after")[0])

    def test_from_a_release_that_already_dated_open_tokens_the_open_token_stays_open(self) -> None:
        tokens = {**self.TOKENS, "expiry_migration_ran": True}
        self.assertEqual(check.token_expiry_problems({7: None, 8: "2027-01-16 10:00:00"}, tokens, "after", self.NOW, 90), [])
        self.assertIn("should not touch it", check.token_expiry_problems(
            {7: "2027-03-17 23:59:59", 8: "2027-01-16 10:00:00"}, tokens, "after", self.NOW, 90)[0])


class CategoryPagesTest(unittest.TestCase):
    """The probe opens category pages: flat URLs before v0.1.1, full paths plus a 301 from the flat URL after."""

    def setUp(self) -> None:
        self.con = sqlite3.connect(":memory:")

    def tearDown(self) -> None:
        self.con.close()

    def test_a_store_before_nested_urls_probes_flat_urls(self) -> None:
        self.con.executescript("""
            create table categories (id integer primary key, parent_id integer, slug text, is_active integer);
            insert into categories values (1, null, 'hosting', 1), (2, 1, 'games', 1), (3, null, 'hidden', 0);
        """)
        self.assertEqual(check._category_pages(self.con), [
            ("/categories/hosting", 200, None),
            ("/categories/games", 200, None),
        ])

    def test_a_store_with_nested_urls_probes_paths_and_the_301(self) -> None:
        self.con.executescript("""
            create table categories (id integer primary key, parent_id integer, slug text, path text, is_active integer);
            insert into categories values (1, null, 'hosting', 'hosting', 1), (2, 1, 'games', 'hosting/games', 1);
        """)
        self.assertEqual(check._category_pages(self.con), [
            ("/categories/hosting", 200, None),
            ("/categories/hosting/games", 200, None),
            ("/categories/games", 301, "/categories/hosting/games"),
        ])

    def test_a_store_without_categories_has_none(self) -> None:
        self.assertEqual(check._category_pages(self.con), [])


if __name__ == "__main__":
    unittest.main()


class PackageLockTest(unittest.TestCase):
    def setUp(self) -> None:
        self.tmp = tempfile.TemporaryDirectory()
        self.package = os.path.join(self.tmp.name, "modules", "downloads")
        os.makedirs(os.path.join(self.package, "src", "Sub"))
        os.makedirs(os.path.join(self.package, "empty"))
        Path(self.package, "module.json").write_text('{"id":"downloads"}')
        Path(self.package, "src", "B.php").write_text("<?php // b")
        Path(self.package, "src", "a.php").write_text("<?php // a")
        Path(self.package, "src", "Sub", "c.php").write_text("<?php // c")
        self.db = os.path.join(self.tmp.name, "store.sqlite")
        con = sqlite3.connect(self.db)
        con.executescript("""
            create table agovena_packages (kind text, agovena_id text, installed_version text, version_constraint text,
              install_path text, is_bundled integer, source_type text, lock_basis text, source_commit text, tree_sha256 text);
        """)
        con.execute("insert into agovena_packages values ('module', 'downloads', '1.1.4', 'v0.0.4', ?, 0, 'monorepo', 'tag', ?, ?)",
                    (self.package, "a" * 40, check.tree_sha256(self.package)))
        con.commit()
        con.close()

    def tearDown(self) -> None:
        self.tmp.cleanup()

    def test_tree_hash_matches_the_documented_shell_pipeline(self) -> None:
        import subprocess
        shell = subprocess.run(
            "find . -type f | sed 's|^\\./||' | LC_ALL=C sort | while IFS= read -r f; do sha256sum \"$f\"; done | sha256sum",
            shell=True, cwd=self.package, capture_output=True, text=True, check=True).stdout.split()[0]
        self.assertEqual(shell, check.tree_sha256(self.package))

    def test_tree_hash_ignores_modification_times_but_not_content(self) -> None:
        before = check.tree_sha256(self.package)
        os.utime(os.path.join(self.package, "src", "a.php"), (1, 1))
        self.assertEqual(before, check.tree_sha256(self.package))
        Path(self.package, "src", "a.php").write_text("<?php // changed")
        self.assertNotEqual(before, check.tree_sha256(self.package))

    def test_matching_lock_passes_and_names_the_commit(self) -> None:
        problems, lines = check.locks_check(self.db, expect_commit="a" * 40)
        self.assertEqual([], problems)
        self.assertIn("module downloads 1.1.4 (v0.0.4): lock tag aaaaaaaaaaaa", lines[0])

    def test_changed_file_missing_lock_or_other_commit_fails(self) -> None:
        problems, _ = check.locks_check(self.db, expect_commit="b" * 40)
        self.assertIn("expected bbbbbbbbbbbb", problems[0])
        Path(self.package, "src", "added.php").write_text("<?php")
        problems, _ = check.locks_check(self.db)
        self.assertIn("does not match the lock", problems[0])
        con = sqlite3.connect(self.db)
        con.execute("update agovena_packages set lock_basis = null, tree_sha256 = null")
        con.commit()
        con.close()
        problems, _ = check.locks_check(self.db)
        self.assertEqual(["module downloads 1.1.4 (v0.0.4) has no package lock"], problems)
