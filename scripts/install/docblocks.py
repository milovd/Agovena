#!/usr/bin/env python3
"""Runs the manual installation guide as a test, so the guide and the test cannot drift apart.

scripts/install/installation.md is the source of the "Install Agovena" page on agovena.com. This
tool reads its fenced code blocks and the tabs around them and turns the blocks that apply to one
operating system and web server into a script that runs them in order, each block in a fresh
shell, exactly as written. The install-matrix workflow runs that script on every supported system.

  docblocks.py list   GUIDE                      every code block with its scope
  docblocks.py script GUIDE --os OS --webserver nginx|apache [--sub OLD NEW]...
  docblocks.py compare GUIDE OTHER...          the other files (site pages, translations) must
                                               contain the same code blocks in the same order

Fence attributes after the language (`bash ci=skip os=rhel`):
  ci=skip     shown to readers, never run by the test (needs a real domain, DNS or a person)
  ci=selinux  runs only when SELinux is enabled on the test system
  os=debian|rhel|<os key>   limits a block outside tabs to these systems
"""

from __future__ import annotations

import argparse
import re
import sys
from dataclasses import dataclass, field
from pathlib import Path

OS_KEYS = ("ubuntu-22.04", "ubuntu-24.04", "debian-12", "debian-13", "rocky-9", "almalinux-9")
FAMILY = {
    "ubuntu-22.04": "debian",
    "ubuntu-24.04": "debian",
    "debian-12": "debian",
    "debian-13": "debian",
    "rocky-9": "rhel",
    "almalinux-9": "rhel",
}
WEBSERVERS = ("nginx", "apache")
RUNNABLE = ("bash", "sh")

# Every tab label in the guide must be listed here, so a renamed tab cannot silently drop
# commands from the test. Each label maps to the systems and web servers it applies to.
LABELS: dict[str, tuple[tuple[str, ...], tuple[str, ...]]] = {
    "Ubuntu 24.04": (("ubuntu-24.04",), WEBSERVERS),
    "Ubuntu 22.04": (("ubuntu-22.04",), WEBSERVERS),
    "Debian 13": (("debian-13",), WEBSERVERS),
    "Debian 12": (("debian-12",), WEBSERVERS),
    "Rocky Linux 9 and AlmaLinux 9": (("rocky-9", "almalinux-9"), WEBSERVERS),
    "Debian and Ubuntu": (tuple(k for k, f in FAMILY.items() if f == "debian"), WEBSERVERS),
    "Rocky Linux and AlmaLinux": (tuple(k for k, f in FAMILY.items() if f == "rhel"), WEBSERVERS),
    "Nginx on Debian and Ubuntu": (tuple(k for k, f in FAMILY.items() if f == "debian"), ("nginx",)),
    "Apache on Debian and Ubuntu": (tuple(k for k, f in FAMILY.items() if f == "debian"), ("apache",)),
    "Nginx on Rocky Linux and AlmaLinux": (tuple(k for k, f in FAMILY.items() if f == "rhel"), ("nginx",)),
    "Apache on Rocky Linux and AlmaLinux": (tuple(k for k, f in FAMILY.items() if f == "rhel"), ("apache",)),
}

FENCE = re.compile(r"^(?P<indent>\s*)```(?P<info>[^`]*)$")
CUSTOM_OPEN = re.compile(r"^:::(tabs|callout|support|paths)(?:\s+.*)?$")
TAB_OPEN = re.compile(r"^:::tab\s+(?P<label>.+?)\s*$")
CUSTOM_CLOSE = re.compile(r"^:::\s*$")


class GuideError(Exception):
    pass


@dataclass
class Block:
    index: int
    line: int
    lang: str
    attrs: dict[str, str]
    tabs: list[str]
    content: str
    info: str = field(default="")

    def applies_to(self, os_key: str, webserver: str) -> bool:
        for label in self.tabs:
            if label not in LABELS:
                raise GuideError(f"line {self.line}: unknown tab label {label!r}; add it to LABELS in docblocks.py")
            systems, servers = LABELS[label]
            if os_key not in systems or webserver not in servers:
                return False
        scope = self.attrs.get("os")
        if scope is not None:
            allowed = set()
            for part in scope.split(","):
                if part in ("debian", "rhel"):
                    allowed.update(k for k, f in FAMILY.items() if f == part)
                elif part in OS_KEYS:
                    allowed.add(part)
                else:
                    raise GuideError(f"line {self.line}: unknown os={part!r}")
            if os_key not in allowed:
                return False
        return True


def parse(path: Path) -> list[Block]:
    lines = path.read_text(encoding="utf-8").splitlines()
    blocks: list[Block] = []
    stack: list[tuple[str, str]] = []  # (kind, label)
    i = 0
    while i < len(lines):
        raw = lines[i]
        fence = FENCE.match(raw)
        if fence:
            indent = len(fence.group("indent"))
            info = fence.group("info").strip()
            start = i + 1
            body: list[str] = []
            i += 1
            while i < len(lines) and not re.match(r"^\s*```\s*$", lines[i]):
                line = lines[i]
                body.append(line[indent:] if line[:indent].strip() == "" else line)
                i += 1
            if i >= len(lines):
                raise GuideError(f"line {start}: unclosed code fence")
            parts = info.split()
            lang = parts[0] if parts else ""
            attrs: dict[str, str] = {}
            for part in parts[1:]:
                if "=" not in part:
                    raise GuideError(f"line {start}: fence attribute {part!r} must look like key=value")
                key, value = part.split("=", 1)
                if key not in ("ci", "os"):
                    raise GuideError(f"line {start}: unknown fence attribute {key!r}")
                if key == "ci" and value not in ("skip", "selinux"):
                    raise GuideError(f"line {start}: ci= must be skip or selinux, not {value!r}")
                attrs[key] = value
            tabs = [label for kind, label in stack if kind == "tab"]
            blocks.append(Block(len(blocks) + 1, start, lang, attrs, tabs, "\n".join(body) + "\n", info))
            i += 1
            continue

        stripped = raw.strip()
        tab = TAB_OPEN.match(stripped)
        if tab:
            stack.append(("tab", tab.group("label")))
        elif CUSTOM_OPEN.match(stripped):
            stack.append((stripped.split()[0][3:], ""))
        elif CUSTOM_CLOSE.match(stripped):
            if not stack:
                raise GuideError(f"line {i + 1}: ':::' closes nothing")
            stack.pop()
        i += 1
    if stack:
        raise GuideError(f"unclosed ::: block(s): {stack}")
    return blocks


def select(blocks: list[Block], os_key: str, webserver: str) -> tuple[list[Block], list[Block]]:
    run: list[Block] = []
    skipped: list[Block] = []
    for block in blocks:
        if block.lang not in RUNNABLE:
            continue
        if not block.applies_to(os_key, webserver):
            continue
        if block.attrs.get("ci") == "skip":
            skipped.append(block)
        else:
            run.append(block)
    return run, skipped


def build_script(guide: Path, os_key: str, webserver: str, subs: list[tuple[str, str]]) -> str:
    blocks = parse(guide)
    run, skipped = select(blocks, os_key, webserver)
    if not run:
        raise GuideError(f"no runnable blocks for {os_key} with {webserver}")

    used = {old: 0 for old, _ in subs}
    out = [
        "#!/usr/bin/env bash",
        f"# Generated by scripts/install/docblocks.py from {guide.name} for {os_key} with {webserver}.",
        "# Every block runs in a fresh shell from the home directory, as a reader would paste it.",
        "set -uo pipefail",
        'workdir="$(mktemp -d)"',
        "run_block() {",
        '  local number="$1" line="$2" file="$3" mode="$4" status=0',
        '  if [[ "$mode" == "selinux" ]] && ! { command -v getenforce > /dev/null 2>&1 && [[ "$(getenforce)" != "Disabled" ]]; }; then',
        '    printf "==> docs block %s (line %s): skipped, SELinux is not enabled on this system\\n" "$number" "$line"',
        "    return 0",
        "  fi",
        '  printf "==> docs block %s (line %s)\\n" "$number" "$line"',
        '  (cd ~ && bash -Eeuo pipefail "$file") || status=$?',
        '  if (( status != 0 )); then',
        f'    printf "FAILED: docs block %s at line %s of {guide.name} exited with %s\\n" "$number" "$line" "$status" >&2',
        '    exit "$status"',
        "  fi",
        "}",
    ]
    for block in skipped:
        out.append(f'printf "==> docs block {block.index} (line {block.line}): not run in CI (ci=skip)\\n"')
    for block in run:
        content = block.content
        for old, new in subs:
            if old in content:
                used[old] += content.count(old)
                content = content.replace(old, new)
        delimiter = f"AGOVENA_DOC_BLOCK_{block.index}"
        if any(line == delimiter for line in content.splitlines()):
            raise GuideError(f"line {block.line}: block contains the delimiter {delimiter}")
        out.append(f'cat > "$workdir/block-{block.index}.sh" <<\'{delimiter}\'')
        out.append(content.rstrip("\n"))
        out.append(delimiter)
        mode = block.attrs.get("ci", "run")
        out.append(f'run_block {block.index} {block.line} "$workdir/block-{block.index}.sh" {mode}')
    unused = [old for old, count in used.items() if count == 0]
    if unused:
        raise GuideError(f"substitution(s) not found in the selected blocks: {unused}")
    out.append(f'printf "All {len(run)} docs blocks for {os_key} with {webserver} passed ({len(skipped)} not run in CI).\\n"')
    return "\n".join(out) + "\n"


def compare(guide: Path, others: list[Path]) -> list[str]:
    reference = [(b.info, b.content) for b in parse(guide)]
    problems: list[str] = []
    for other in others:
        blocks = [(b.info, b.content) for b in parse(other)]
        if len(blocks) != len(reference):
            problems.append(f"{other}: {len(blocks)} code blocks, {guide.name} has {len(reference)}")
        for n, (mine, theirs) in enumerate(zip(reference, blocks), start=1):
            if mine != theirs:
                problems.append(f"{other}: code block {n} differs from {guide.name} (info {theirs[0]!r} vs {mine[0]!r})")
                break
    return problems


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = parser.add_subparsers(dest="command", required=True)
    p_list = sub.add_parser("list")
    p_list.add_argument("guide", type=Path)
    p_script = sub.add_parser("script")
    p_script.add_argument("guide", type=Path)
    p_script.add_argument("--os", required=True, choices=OS_KEYS)
    p_script.add_argument("--webserver", required=True, choices=WEBSERVERS)
    p_script.add_argument("--sub", nargs=2, action="append", default=[], metavar=("OLD", "NEW"))
    p_compare = sub.add_parser("compare")
    p_compare.add_argument("guide", type=Path)
    p_compare.add_argument("others", type=Path, nargs="+")
    args = parser.parse_args(argv)

    try:
        if args.command == "list":
            for block in parse(args.guide):
                scope = " / ".join(block.tabs) or "all"
                print(f"{block.index:3} line {block.line:4} {block.info or '-':24} {scope}")
            return 0
        if args.command == "script":
            sys.stdout.write(build_script(args.guide, args.os, args.webserver, [tuple(s) for s in args.sub]))
            return 0
        problems = compare(args.guide, args.others)
        for problem in problems:
            print(problem, file=sys.stderr)
        if not problems:
            print(f"Code blocks match {args.guide} in: " + ", ".join(str(o) for o in args.others))
        return 1 if problems else 0
    except GuideError as error:
        print(f"docblocks: {error}", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
