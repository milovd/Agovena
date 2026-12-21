#!/usr/bin/env python3
"""Turns the end of failed install-matrix logs into GitHub error annotations.

Job logs of a public repository need a signed-in user, annotations do not, so the tail of each
log is published as annotations (at most 10 per step, each a few thousand characters).

  annotate.py [--mask SECRET_FILE]... TITLE FILE...

Every value listed in a SECRET_FILE (one per line; a missing file is skipped) is replaced by ***
before a line is published, so a failed case never publishes the throwaway passwords or setup link
tokens of its test system.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

MAX_LINES = 60
MAX_CHARS = 3500
MAX_ANNOTATIONS = 9


def escape(text: str) -> str:
    return text.replace("%", "%25").replace("\r", "%0D").replace("\n", "%0A")


def escape_property(text: str) -> str:
    return escape(text).replace(":", "%3A").replace(",", "%2C")


def read_secrets(names: list[str]) -> list[str]:
    secrets: list[str] = []
    for name in names:
        path = Path(name)
        if path.is_file():
            secrets += [line for line in path.read_text(encoding="utf-8", errors="replace").splitlines() if line]
    # Longest first, so a value that contains another one is masked as a whole.
    return sorted(set(secrets), key=len, reverse=True)


def mask(text: str, secrets: list[str]) -> str:
    for secret in secrets:
        text = text.replace(secret, "***")
    return text


def main(argv: list[str]) -> int:
    args = argv[1:]
    mask_files: list[str] = []
    while len(args) >= 2 and args[0] == "--mask":
        mask_files.append(args[1])
        args = args[2:]
    if not args:
        print(__doc__, file=sys.stderr)
        return 2
    secrets = read_secrets(mask_files)
    title = args[0]
    emitted = 0
    for name in args[1:]:
        path = Path(name)
        if not path.is_file() or path.stat().st_size == 0:
            continue
        lines = path.read_text(encoding="utf-8", errors="replace").splitlines()[-MAX_LINES:]
        # Setup links of the throwaway test systems still do not belong in public annotations.
        text = re.sub(r"token=[0-9a-f]{16,}", "token=<hidden>", mask("\n".join(lines), secrets))[-MAX_CHARS:]
        print(f"::error title={escape_property(title + ' / ' + path.name)}::{escape(text)}")
        emitted += 1
        if emitted >= MAX_ANNOTATIONS:
            break
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
