#!/usr/bin/env python3
"""Checks for the upgrade and restore test (.github/scripts/upgrade/upgrade-test.sh).

  snapshot  Row counts of every table, per-column checksums of the key tables, migrations, package
            state and the storage/app/public file list of a SQLite store. Only digests are written,
            never row values, so password hashes and other secrets do not end up in CI artifacts.
  compare   Compares two snapshots. Counts may only change in the tables named with --allow-count,
            key-table columns present in both snapshots must have equal checksums, no migration and
            no public file may disappear. --expect-different inverts the verdict (mutation sanity).
  probe     Requests storefront and Admin pages over HTTP, logs in through the Livewire login form
            and fails on any unexpected status or error page.
  restore   Restores a backup through Admin > Database backups: Livewire restoreBackup followed by
            the recent-password confirmation, the only restore path Agovena offers.
  locks     Every installed package has a package lock whose tree hash matches its files, computed
            here without PHP; packages locked on a release tag name the expected commit.
  tokens    Calls the API with the two tokens upgrade_data.php created on the previous release and
            checks their expiry: the token without one gets the default term from the upgrade, the
            dated token keeps its date, both keep working.

Standard library only. Passwords and tokens are read from a file and never printed.
"""

from __future__ import annotations

import argparse
import hashlib
import html
import http.cookiejar
import json
import os
import re
import sqlite3
import sys
import urllib.error
import urllib.request
from datetime import datetime, timedelta, timezone

KEY_TABLES = [
    "orders", "order_items", "invoices", "invoice_items", "credit_notes", "payments", "customers",
    "customer_addresses", "users", "products", "product_images", "categories", "settings",
    "subscriptions", "agovena_modules", "agovena_extensions",
]

# Columns of a package row that a package update rewrites (see compare()).
PACKAGE_UPDATE_COLUMNS = {"version", "updated_at", "enabled_at"}

ERROR_MARKERS = re.compile(
    r"Internal Server Error|Whoops|ErrorException|ViewException|QueryException|Undefined variable|"
    r"Undefined array key|Call to undefined|Class \"[^\"]+\" not found|Server Error"
)

# Admin pages per enabled Module; only probed when the Module is enabled in the store.
MODULE_PAGES = {
    "provisioning": ["/admin/provisioning", "/admin/provisioning/servers", "/admin/plan-changes"],
    "domains": ["/admin/domains"],
    "downloads": ["/admin/digital/assets"],
    "digital-delivery": ["/admin/digital-delivery/secrets"],
    "events": ["/admin/events", "/admin/events/check-in"],
}

ADMIN_PAGES = [
    "/admin", "/admin/orders", "/admin/invoices", "/admin/products", "/admin/customers", "/admin/modules",
    "/admin/extensions", "/admin/updates", "/admin/backups", "/admin/settings", "/admin/subscriptions",
    "/admin/failed-jobs", "/admin/webhooks", "/account", "/account/orders",
]


def fail(message: str) -> None:
    print(f"::error title=Upgrade test::{message}", file=sys.stderr)


# --------------------------------------------------------------------------- snapshot


def _digest(values) -> str:
    return hashlib.sha256(json.dumps(values, default=str, separators=(",", ":")).encode()).hexdigest()


def snapshot(db_path: str, public_dir: str) -> dict:
    con = sqlite3.connect(f"file:{db_path}?mode=ro", uri=True)
    try:
        return _snapshot(con, public_dir)
    finally:
        con.close()


def _snapshot(con: sqlite3.Connection, public_dir: str) -> dict:
    tables = [r[0] for r in con.execute(
        "select name from sqlite_master where type='table' and name not like 'sqlite_%' order by name")]
    counts = {t: con.execute(f'select count(*) from "{t}"').fetchone()[0] for t in tables}

    columns: dict[str, dict[str, str]] = {}
    package_row_columns: dict[str, dict[str, dict[str, str]]] = {}
    for table in KEY_TABLES:
        if table not in counts:
            continue
        names = [r[1] for r in con.execute(f'pragma table_info("{table}")')]
        order = '"id"' if "id" in names else ", ".join(f'"{n}"' for n in names)
        rows = con.execute(f'select * from "{table}" order by {order}').fetchall()
        key_index = names.index("id") if "id" in names else None
        columns[table] = {
            name: _digest([[row[key_index] if key_index is not None else i, row[col]] for i, row in enumerate(rows)])
            for col, name in enumerate(names)
        }
        package_key = {"agovena_modules": "module_id", "agovena_extensions": "extension_id"}.get(table)
        if package_key and package_key in names:
            package_row_columns[table] = {
                row[names.index(package_key)]: {
                    name: _digest(row[names.index(name)]) for name in PACKAGE_UPDATE_COLUMNS if name in names
                }
                for row in rows
            }

    migrations = [r[0] for r in con.execute("select migration from migrations order by id")] if "migrations" in counts else []
    packages = []
    if "agovena_packages" in counts:
        packages = [dict(zip(["kind", "id", "installed_version", "ref"], r)) for r in con.execute(
            "select kind, agovena_id, installed_version, version_constraint from agovena_packages order by agovena_id")]
    modules = con.execute("select module_id, version, enabled from agovena_modules order by module_id").fetchall() \
        if "agovena_modules" in counts else []
    extensions = con.execute("select extension_id, version, enabled from agovena_extensions order by extension_id").fetchall() \
        if "agovena_extensions" in counts else []

    files = {}
    for root, _, names in os.walk(public_dir):
        for name in names:
            path = os.path.join(root, name)
            files[os.path.relpath(path, public_dir)] = os.path.getsize(path)

    return {"counts": counts, "columns": columns, "package_row_columns": package_row_columns,
            "migrations": migrations, "packages": packages,
            "modules": modules, "extensions": extensions, "public_files": dict(sorted(files.items()))}


def compare(a: dict, b: dict, allow_count: set[str]) -> tuple[list[str], list[str]]:
    """Return (differences, notes). Differences are data changes the upgrade or restore must not make."""
    diffs: list[str] = []
    notes: list[str] = []

    dropped = sorted(set(a["counts"]) - set(b["counts"]))
    if dropped:
        diffs.append(f"tables dropped: {dropped}")
    added = sorted(set(b["counts"]) - set(a["counts"]))
    if added:
        notes.append(f"tables added: {added}")
    for table, count in sorted(a["counts"].items()):
        if table in b["counts"] and b["counts"][table] != count:
            line = f"row count {table}: {count} -> {b['counts'][table]}"
            (notes if table in allow_count else diffs).append(line + (" (allowed)" if table in allow_count else ""))
    same = sum(1 for t, c in a["counts"].items() if b["counts"].get(t) == c)
    notes.append(f"identical row counts: {same} of {len(a['counts'])} tables")

    # agovena:upgrade moves packages that this Core can no longer run to a newer version and
    # enables them again, which rewrites version and timestamps of exactly those package rows.
    moved = {
        "agovena_modules": {m[0] for m in b["modules"]} & {m[0] for m in a["modules"] if (m[0], m[1]) not in {(x[0], x[1]) for x in b["modules"]}},
        "agovena_extensions": {e[0] for e in b["extensions"]} & {e[0] for e in a["extensions"] if (e[0], e[1]) not in {(x[0], x[1]) for x in b["extensions"]}},
    }

    checked = 0
    for table, cols in sorted(a["columns"].items()):
        other = b["columns"].get(table)
        if other is None:
            diffs.append(f"key table {table} missing")
            continue
        for col, digest in cols.items():
            if col not in other:
                diffs.append(f"column {table}.{col} disappeared")
            elif other[col] != digest:
                if moved.get(table) and col in PACKAGE_UPDATE_COLUMNS:
                    for package_id, old_cols in a["package_row_columns"][table].items():
                        if package_id in moved[table]:
                            continue
                        new_digest = b["package_row_columns"].get(table, {}).get(package_id, {}).get(col)
                        if new_digest != old_cols.get(col):
                            diffs.append(f"checksum {table}.{col} changed for unchanged package {package_id}")
                    notes.append(f"package row {table}.{col} changed with the package update of {sorted(moved[table])}")
                else:
                    diffs.append(f"checksum {table}.{col} changed")
            else:
                checked += 1
        new_cols = sorted(set(other) - set(cols))
        if new_cols:
            notes.append(f"new columns in {table} (not compared): {new_cols}")
    notes.append(f"equal column checksums: {checked} in {len(a['columns'])} key tables")

    missing_migrations = [m for m in a["migrations"] if m not in b["migrations"]]
    if missing_migrations:
        diffs.append(f"migrations disappeared: {missing_migrations}")
    new_migrations = [m for m in b["migrations"] if m not in a["migrations"]]
    notes.append(f"migrations added: {new_migrations}")

    fa, fb = a["public_files"], b["public_files"]
    lost = [f for f in fa if f not in fb]
    resized = [f for f in fa if f in fb and fa[f] != fb[f]]
    if lost:
        diffs.append(f"public files missing: {lost}")
    if resized:
        diffs.append(f"public files changed size: {resized}")
    new_files = [f for f in fb if f not in fa]
    notes.append(f"public files {len(fa)} -> {len(fb)} (new: {len(new_files)}, top dirs {sorted({f.split('/')[0] for f in new_files})})")

    pa = {p["id"]: p for p in a["packages"]}
    for p in b["packages"]:
        o = pa.get(p["id"], {})
        notes.append(f"package {p['id']}: {o.get('installed_version')} ({o.get('ref')}) -> {p['installed_version']} ({p['ref']})")
    lost_packages = sorted(set(pa) - {p["id"] for p in b["packages"]})
    if lost_packages:
        diffs.append(f"packages disappeared: {lost_packages}")
    enabled_before = {m[0] for m in a["modules"] if m[2]} | {e[0] for e in a["extensions"] if e[2]}
    enabled_after = {m[0] for m in b["modules"] if m[2]} | {e[0] for e in b["extensions"] if e[2]}
    if enabled_before - enabled_after:
        diffs.append(f"packages no longer enabled: {sorted(enabled_before - enabled_after)}")
    return diffs, notes


# --------------------------------------------------------------------------- HTTP


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):  # noqa: D401 - keep redirects visible
        return None


class Browser:
    def __init__(self, base: str) -> None:
        self.base = base.rstrip("/")
        self.opener = urllib.request.build_opener(
            NoRedirect, urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), urllib.request.ProxyHandler({}))

    def get(self, path: str) -> tuple[int, str, str | None]:
        try:
            response = self.opener.open(self.base + path, timeout=120)
            return response.status, response.read().decode("utf-8", "replace"), response.headers.get("Location")
        except urllib.error.HTTPError as exc:
            return exc.code, exc.read().decode("utf-8", "replace"), exc.headers.get("Location")

    @staticmethod
    def livewire_parts(body: str) -> tuple[str, str, list[str]]:
        token = re.search(r'name="csrf-token" content="([^"]+)"', body) or re.search(r'data-csrf="([^"]+)"', body)
        uri = re.search(r'data-update-uri="([^"]+)"', body)
        if not token or not uri:
            raise RuntimeError("Livewire page without CSRF token or update URI")
        snapshots = [html.unescape(s) for s in re.findall(r'wire:snapshot="([^"]+)"', body)]
        return token.group(1), uri.group(1), snapshots

    def call(self, token: str, uri: str, snap: str, updates: dict, method: str, params: list) -> dict:
        if uri.startswith("/"):
            uri = self.base + uri
        payload = {"_token": token, "components": [{"snapshot": snap, "updates": updates,
                                                     "calls": [{"path": "", "method": method, "params": params}]}]}
        request = urllib.request.Request(uri, data=json.dumps(payload).encode(), headers={
            "Content-Type": "application/json", "X-Livewire": "1", "X-CSRF-TOKEN": token, "Accept": "application/json"})
        try:
            response = self.opener.open(request, timeout=300)
            return json.loads(response.read().decode())
        except urllib.error.HTTPError as exc:
            raise RuntimeError(f"Livewire {method} failed with HTTP {exc.code}") from None

    def login(self, email: str, password: str) -> None:
        status, body, _ = self.get("/login")
        if status != 200:
            raise RuntimeError(f"GET /login returned {status}")
        token, uri, snaps = self.livewire_parts(body)
        snap = next((s for s in snaps if '"email"' in s and '"password"' in s), None)
        if snap is None:
            raise RuntimeError("login component not found on /login")
        self.call(token, uri, snap, {"email": email, "password": password}, "login", [])
        status, _, location = self.get("/admin")
        if status != 200:
            raise RuntimeError(f"login did not give Admin access: GET /admin -> {status} {location or ''}")


def _ids(db_path: str) -> dict[str, int | None]:
    con = sqlite3.connect(f"file:{db_path}?mode=ro", uri=True)

    def one(sql: str) -> int | None:
        row = con.execute(sql).fetchone()
        return int(row[0]) if row and row[0] is not None else None

    try:
        return _lookup(one, con)
    finally:
        con.close()


def _lookup(one, con: sqlite3.Connection) -> dict:
    return {
        "order": one("select id from orders where number = 'UPG-0001'") or one("select max(id) from orders"),
        "invoice": one("select id from invoices where number = 'UPG-INV-0001'") or one("select max(id) from invoices"),
        "product": one("select id from products where slug = 'upgrade-probe-product'") or one("select max(id) from products"),
        "customer": one("select id from customers where email = 'upgrade-customer@example.test'") or one("select max(id) from customers"),
        "modules": [r[0] for r in con.execute("select module_id from agovena_modules where enabled = 1 order by module_id")],
        "capability_products": _capability_products(con),
        "category_pages": _category_pages(con),
        "imports": one("select count(*) from sqlite_master where type = 'table' and name = 'source_imports'") == 1,
    }


# Products whose capability config is stored (hosting plans, domains, digital goods). The storefront hides a
# product when that config cannot be read any more (for example after an APP_KEY change), so their pages
# answering 200 proves the upgrade and the restore kept the config readable.
CAPABILITY_PRODUCTS_SQL = """
    select distinct p.slug from products p
    join product_capabilities c on c.product_id = p.id
    where p.status = 'active' and p.slug is not null
      and (c.config is not null or coalesce(c.config_encrypted, '') != '')
    order by p.id
    limit ?
"""


def _capability_products(con: sqlite3.Connection, limit: int = 12) -> list[str]:
    try:
        return [r[0] for r in con.execute(CAPABILITY_PRODUCTS_SQL, (limit,))]
    except sqlite3.OperationalError:
        return []


def _category_pages(con: sqlite3.Connection, limit: int = 12) -> list[tuple[str, int, str | None]]:
    """Category pages to probe as (path, status, expected redirect target).

    Up to v0.1.0 every category lived at /categories/{slug}. From v0.1.1 a category stores its full
    path (categories.path): the page lives at /categories/{path}, and the flat URL of a subcategory
    answers with a 301 to it, so links from before the upgrade keep working.
    """
    try:
        names = [r[1] for r in con.execute('pragma table_info("categories")')]
        if not names:
            return []
        has_path = "path" in names
        rows = con.execute(
            f"select slug, parent_id, {'path' if has_path else 'null'} from categories"
            " where is_active = 1 and slug is not null order by parent_id is null desc, id limit ?", (limit,)).fetchall()
    except sqlite3.OperationalError:
        return []
    pages: list[tuple[str, int, str | None]] = []
    for slug, parent_id, path in rows:
        if not has_path:
            pages.append((f"/categories/{slug}", 200, None))
            continue
        pages.append((f"/categories/{path or slug}", 200, None))
        if parent_id is not None and path:
            pages.append((f"/categories/{slug}", 301, f"/categories/{path}"))
    return pages


def probe(base: str, email: str, password: str, db_path: str, expect_srcset: bool,
          expect_dashboard_kpis: bool = False) -> tuple[list[str], list[str]]:
    problems: list[str] = []
    lines: list[str] = []
    ids = _ids(db_path)
    anon = Browser(base)
    anon_pages = {"/": 200, "/products/upgrade-probe-product": 200, "/cart": 200, "/login": 200, "/categories": 200, "/admin": 302}
    srcset_pages = ("/", "/products/upgrade-probe-product")
    for path, expected in anon_pages.items():
        status, body, location = anon.get(path)
        srcset = len(re.findall(r'srcset="[^"]*image-variants/', body))
        lines.append(f"anonymous {path} {status} {location or ''} srcset-variants={srcset}")
        if status != expected:
            problems.append(f"anonymous {path}: HTTP {status}, expected {expected}")
        if ERROR_MARKERS.search(body):
            problems.append(f"anonymous {path}: error page markers")
        if expect_srcset and path in srcset_pages and srcset == 0:
            problems.append(f"anonymous {path}: no srcset with image-variants")

    extra_pages = [f"/products/{slug}" for slug in ids["capability_products"]]
    if "domains" in ids["modules"]:
        extra_pages.append("/domains")
    for path in extra_pages:
        status, body, location = anon.get(path)
        lines.append(f"anonymous {path} {status} {location or ''}")
        if status != 200:
            problems.append(f"anonymous {path}: HTTP {status}, expected 200")
        elif ERROR_MARKERS.search(body):
            problems.append(f"anonymous {path}: error page markers")
    lines.append(f"capability products checked: {len(ids['capability_products'])}")

    for path, expected, target in ids["category_pages"]:
        status, body, location = anon.get(path)
        lines.append(f"anonymous {path} {status} {location or ''}")
        if status != expected:
            problems.append(f"anonymous {path}: HTTP {status}, expected {expected}")
        elif target is not None and not (location or "").endswith(target):
            problems.append(f"anonymous {path}: redirects to {location}, expected {target}")
        elif expected == 200 and ERROR_MARKERS.search(body):
            problems.append(f"anonymous {path}: error page markers")
    lines.append(f"category pages checked: {len(ids['category_pages'])}")

    staff = Browser(base)
    try:
        staff.login(email, password)
        lines.append("login ok, GET /admin 200")
    except RuntimeError as exc:
        problems.append(f"login: {exc}")
        return problems, lines

    pages = list(ADMIN_PAGES)
    pages += [f"/admin/orders/{ids['order']}", f"/admin/invoices/{ids['invoice']}",
              f"/admin/products/{ids['product']}/edit", f"/admin/customers/{ids['customer']}"]
    for module in ids["modules"]:
        pages += MODULE_PAGES.get(module, [])
    if ids.get("imports"):  # Admin > Imports, from v0.1.0
        pages.append("/admin/imports")
    for path in pages:
        status, body, location = staff.get(path)
        lines.append(f"staff {path} {status} {location or ''}")
        if status != 200:
            problems.append(f"staff {path}: HTTP {status} {location or ''}")
        elif ERROR_MARKERS.search(body):
            problems.append(f"staff {path}: error page markers")
        if path in ("/admin/modules", "/admin/extensions") and re.search(r">\s*Incompatible\s*<", body):
            problems.append(f"staff {path}: a package is shown as Incompatible")
        if path == "/admin" and expect_dashboard_kpis:
            kpis = body.count("data-kpi-summary")
            lines.append(f"dashboard KPI summaries: {kpis}")
            if kpis < 4:
                problems.append(f"staff /admin: {kpis} dashboard KPI summaries, expected 4")
    return problems, lines


def restore(base: str, email: str, password: str, artifact: str) -> list[str]:
    browser = Browser(base)
    browser.login(email, password)
    status, body, _ = browser.get("/admin/backups")
    if status != 200:
        return [f"GET /admin/backups returned {status}"]
    if artifact.split("/")[-1] not in body:
        return [f"backup {artifact} is not listed in Admin > Database backups"]
    token, uri, snaps = browser.livewire_parts(body)
    comp = next((s for s in snaps if "showingPasswordConfirmation" in s), None)
    if comp is None:
        return ["backups component not found"]
    response = browser.call(token, uri, comp, {}, "restoreBackup", [artifact])
    component = response["components"][0]
    data = json.loads(component["snapshot"])["data"]
    print(f"restoreBackup: password confirmation requested = {data.get('showingPasswordConfirmation')}")
    if not data.get("showingPasswordConfirmation"):
        return ["restoreBackup did not ask for the recent password"]
    response = browser.call(token, uri, component["snapshot"], {"recentPassword": password}, "confirmRecentPassword", [])
    data = json.loads(response["components"][0]["snapshot"])["data"]
    print(f"confirmRecentPassword: lastResult = {data.get('lastResult')!r}")
    if data.get("lastResult") != "success":
        return [f"restore did not succeed: lastResult = {data.get('lastResult')!r}"]
    return []


# --------------------------------------------------------------------------- CLI


def token_expiry_problems(rows: dict[int, str | None], tokens: dict, phase: str, now: datetime,
                          default_days: int) -> list[str]:
    """Expiry of the two seeded API tokens (upgrade_data.php tokens) in the store database.

    Before the upgrade the first token has no expiry. From v0.1.0 the upgrade gives such tokens the
    default term counted from the upgrade instead of revoking them; a token that had a date keeps it.
    A previous release that already ran that migration (v0.1.0 and later) only keeps an open token
    when the store allows it (AGOVENA_API_TOKEN_MAX_DAYS=0), so the upgrade must leave it open.
    """
    problems: list[str] = []
    open_id, dated_id = int(tokens["open"]["id"]), int(tokens["dated"]["id"])
    for token_id in (open_id, dated_id):
        if token_id not in rows:
            problems.append(f"API token {token_id} disappeared")
    if problems:
        return problems

    if rows[dated_id] != tokens["dated"]["expires_at"]:
        problems.append(f"API token with expiry changed its date: {tokens['dated']['expires_at']} -> {rows[dated_id]}")

    open_expiry = rows[open_id]
    if phase == "before":
        if open_expiry is not None:
            problems.append(f"API token without expiry has one before the upgrade: {open_expiry}")
        return problems

    if tokens.get("expiry_migration_ran"):
        if open_expiry is not None:
            problems.append(f"API token without expiry got one from an upgrade that should not touch it: {open_expiry}")
        return problems
    if open_expiry is None:
        problems.append("API token without expiry still has none after the upgrade")
        return problems
    expires = datetime.fromisoformat(open_expiry.replace(" ", "T")).replace(tzinfo=timezone.utc)
    earliest, latest = now + timedelta(days=default_days - 1), now + timedelta(days=default_days + 1)
    if not earliest <= expires <= latest:
        problems.append(f"API token without expiry got {open_expiry}, expected about {default_days} days after the upgrade")
    return problems


def tokens_check(base: str, db_path: str, tokens_file: str, phase: str, default_days: int) -> tuple[list[str], list[str]]:
    with open(tokens_file, encoding="utf-8") as handle:
        tokens = json.load(handle)
    con = sqlite3.connect(f"file:{db_path}?mode=ro", uri=True)
    try:
        ids = [int(tokens["open"]["id"]), int(tokens["dated"]["id"])]
        rows = {r[0]: r[1] for r in con.execute(
            "select id, expires_at from personal_access_tokens where id in (?, ?)", ids)}
    finally:
        con.close()

    problems = token_expiry_problems(rows, tokens, phase, datetime.now(timezone.utc), default_days)
    lines = [f"token {key} expires_at: {rows.get(int(tokens[key]['id']))}" for key in ("open", "dated")]
    for key in ("open", "dated"):
        request = urllib.request.Request(base + "/api/v1/me", headers={
            "Authorization": "Bearer " + tokens[key]["token"], "Accept": "application/json"})
        try:
            with urllib.request.urlopen(request, timeout=30) as response:
                status = response.status
        except urllib.error.HTTPError as error:
            status = error.code
        lines.append(f"GET /api/v1/me with the {key} token: {status}")
        if status != 200:
            problems.append(f"the {key} API token from before the upgrade is refused ({status})")
    return problems, lines


def tree_sha256(directory: str) -> str:
    """The package tree hash Core records in the package lock (PackageTreeHash): sha256sum lines of
    every regular file, sorted by path in byte order, hashed again. Computed here independently of
    PHP so the upgrade test proves the lock is reproducible."""
    root = os.path.realpath(directory)
    files = []
    for current, dirs, names in os.walk(root):
        for name in dirs + names:
            if os.path.islink(os.path.join(current, name)):
                raise ValueError(f"symbolic link in package tree: {os.path.join(current, name)}")
        for name in names:
            path = os.path.join(current, name)
            files.append((os.path.relpath(path, root).replace(os.sep, "/").encode(), path))
    lines = b""
    for relative, path in sorted(files):
        with open(path, "rb") as handle:
            lines += hashlib.sha256(handle.read()).hexdigest().encode() + b"  " + relative + b"\n"
    return hashlib.sha256(lines).hexdigest()


def locks_check(db_path: str, expect_commit: str | None = None, expect_tag: str | None = None) -> tuple[list[str], list[str]]:
    """Every installed package must have a package lock whose tree hash matches its files.
    With expect_commit, packages locked on a release tag (only expect_tag, when given) must name
    that commit."""
    con = sqlite3.connect(db_path)
    names = [r[1] for r in con.execute('pragma table_info("agovena_packages")')]
    if "tree_sha256" not in names:
        return ["agovena_packages has no package lock columns"], []
    rows = con.execute(
        "select kind, agovena_id, installed_version, version_constraint, install_path, lock_basis, source_commit, "
        "tree_sha256 from agovena_packages where is_bundled = 0 and source_type != 'bundled' order by agovena_id").fetchall()
    problems: list[str] = []
    lines: list[str] = []
    for kind, package, version, ref, path, basis, commit, recorded in rows:
        label = f"{kind} {package} {version} ({ref})"
        if not basis or not recorded:
            problems.append(f"{label} has no package lock")
            continue
        try:
            actual = tree_sha256(path)
        except (OSError, ValueError) as exc:
            problems.append(f"{label}: files unreadable: {exc}")
            continue
        if actual != recorded:
            problems.append(f"{label}: tree hash {actual[:12]} does not match the lock {recorded[:12]}")
            continue
        if expect_commit and basis == "tag" and (expect_tag is None or ref == expect_tag) and commit != expect_commit:
            problems.append(f"{label}: locked on tag {ref} at commit {(commit or '-')[:12]}, expected {expect_commit[:12]}")
            continue
        lines.append(f"{label}: lock {basis}{' ' + commit[:12] if commit else ''}, tree {recorded[:12]} matches")
    return problems, lines


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Upgrade and restore test checks")
    sub = parser.add_subparsers(dest="command", required=True)

    s = sub.add_parser("snapshot")
    s.add_argument("--db", required=True)
    s.add_argument("--public", required=True)
    s.add_argument("--out", required=True)

    c = sub.add_parser("compare")
    c.add_argument("before")
    c.add_argument("after")
    c.add_argument("--allow-count", default="", help="comma separated tables whose row count may change")
    c.add_argument("--expect-different", action="store_true")

    for name in ("probe", "restore"):
        p = sub.add_parser(name)
        p.add_argument("--base", required=True)
        p.add_argument("--email", required=True)
        p.add_argument("--password-file", required=True)
        if name == "probe":
            p.add_argument("--db", required=True)
            p.add_argument("--expect-srcset", action="store_true")
            p.add_argument("--expect-dashboard-kpis", action="store_true")
            p.add_argument("--out")
        else:
            p.add_argument("--artifact", required=True)

    lk = sub.add_parser("locks")
    lk.add_argument("--db", required=True)
    lk.add_argument("--expect-tag", help="release tag whose packages must name --expect-commit")
    lk.add_argument("--expect-commit", help="commit that packages locked on --expect-tag must name")

    t = sub.add_parser("tokens")
    t.add_argument("--base", required=True)
    t.add_argument("--db", required=True)
    t.add_argument("--tokens-file", required=True)
    t.add_argument("--phase", choices=("before", "after"), required=True)
    t.add_argument("--default-days", type=int, default=90)

    args = parser.parse_args(argv)

    if args.command == "locks":
        problems, lines = locks_check(args.db, args.expect_commit, args.expect_tag)
        for line in lines:
            print(f"  {line}")
        for problem in problems:
            fail(problem)
        print(f"package locks: {len(lines)} match, {len(problems)} problem(s)")
        return 1 if problems else 0

    if args.command == "tokens":
        problems, lines = tokens_check(args.base, args.db, args.tokens_file, args.phase, args.default_days)
        for line in lines:
            print(f"  {line}")
        for problem in problems:
            fail(problem)
        print(f"tokens ({args.phase}): {len(problems)} problem(s)")
        return 1 if problems else 0

    if args.command == "snapshot":
        snap = snapshot(args.db, args.public)
        with open(args.out, "w", encoding="utf-8") as handle:
            json.dump(snap, handle, indent=1)
        print(f"snapshot {args.out}: {len(snap['counts'])} tables, {len(snap['migrations'])} migrations, "
              f"{len(snap['public_files'])} public files, packages "
              + ", ".join(f"{p['id']} {p['installed_version']} ({p['ref']})" for p in snap["packages"]))
        return 0

    if args.command == "compare":
        with open(args.before, encoding="utf-8") as handle:
            before = json.load(handle)
        with open(args.after, encoding="utf-8") as handle:
            after = json.load(handle)
        allow = {t for t in args.allow_count.split(",") if t}
        diffs, notes = compare(before, after, allow)
        print(f"compare {os.path.basename(args.before)} -> {os.path.basename(args.after)}")
        for note in notes:
            print(f"  {note}")
        for diff in diffs:
            print(f"  DIFF {diff}")
        if args.expect_different:
            if not diffs:
                fail("the snapshots are identical, but a difference was expected")
                return 1
            print(f"  {len(diffs)} expected difference(s) found")
            return 0
        if diffs:
            for diff in diffs:
                fail(f"{os.path.basename(args.before)} -> {os.path.basename(args.after)}: {diff}")
            return 1
        print("  no data differences")
        return 0

    with open(args.password_file, encoding="utf-8") as handle:
        password = handle.read().strip()

    if args.command == "probe":
        problems, lines = probe(args.base, args.email, password, args.db, args.expect_srcset, args.expect_dashboard_kpis)
        for line in lines:
            print(f"  {line}")
        if args.out:
            with open(args.out, "w", encoding="utf-8") as handle:
                json.dump({"lines": lines, "problems": problems}, handle, indent=1)
        for problem in problems:
            fail(problem)
        print(f"probe: {len(lines)} requests, {len(problems)} problem(s)")
        return 1 if problems else 0

    problems = restore(args.base, args.email, password, args.artifact)
    for problem in problems:
        fail(problem)
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
