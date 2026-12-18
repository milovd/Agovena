#!/usr/bin/env python3
"""Turns the end of failed install-matrix logs into GitHub error annotations.

Job logs of a public repository need a signed-in user, annotations do not, so the tail of each
log is published as annotations (at most 10 per step, each a few thousand characters).

  annotate.py TITLE FILE...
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


def main(argv: list[str]) -> int:
    if len(argv) < 2:
        print(__doc__, file=sys.stderr)
        return 2
    title = argv[1]
    emitted = 0
    for name in argv[2:]:
        path = Path(name)
        if not path.is_file() or path.stat().st_size == 0:
            continue
        lines = path.read_text(encoding="utf-8", errors="replace").splitlines()[-MAX_LINES:]
        # Setup links of the throwaway test systems still do not belong in public annotations.
        text = re.sub(r"token=[0-9a-f]{16,}", "token=<hidden>", "\n".join(lines))[-MAX_CHARS:]
        print(f"::error title={escape_property(title + ' / ' + path.name)}::{escape(text)}")
        emitted += 1
        if emitted >= MAX_ANNOTATIONS:
            break
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
