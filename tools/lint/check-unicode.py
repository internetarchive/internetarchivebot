#!/usr/bin/env python3
"""Check tracked text files for valid UTF-8 and NFC normalization."""

import os
from pathlib import Path
import subprocess
import sys
import unicodedata

ROOT = Path(__file__).resolve().parents[2]
# Known binary assets; do not use a decoding failure to classify a file as binary.
BINARY_EXTENSIONS = {
    ".eot", ".gif", ".ico", ".jpg", ".png", ".ttf", ".woff", ".woff2",
}


def main():
    tracked = subprocess.check_output(["git", "ls-files", "-z"], cwd=ROOT)
    failed = False
    checked = 0
    for name in dict.fromkeys(tracked.split(b"\0")):
        if not name:
            continue
        path = ROOT / os.fsdecode(name)
        if path.suffix.lower() in BINARY_EXTENSIONS or path.is_symlink():
            continue
        try:
            raw = path.read_bytes()
        except OSError as exc:
            print(f"{os.fsdecode(name)}: {exc}", file=sys.stderr)
            failed = True
            continue
        try:
            text = raw.decode("utf-8")
        except UnicodeDecodeError as exc:
            print(f"{os.fsdecode(name)}: invalid UTF-8 at byte {exc.start}", file=sys.stderr)
            failed = True
            continue
        checked += 1
        if not unicodedata.is_normalized("NFC", text):
            for number, line in enumerate(text.split("\n"), 1):
                if not unicodedata.is_normalized("NFC", line):
                    print(f"{os.fsdecode(name)}:{number}: text is not NFC", file=sys.stderr)
            failed = True
    if failed:
        return 1
    print(f"Checked {checked} tracked text files: all valid UTF-8 and NFC.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
