#!/usr/bin/env python3
"""Run each standalone PHP regression test with a bounded wall-clock time."""

import argparse
import os
from pathlib import Path
import shutil
import signal
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]


def positive_seconds(value):
    seconds = int(value)
    if seconds <= 0:
        raise argparse.ArgumentTypeError("timeout must be positive")
    return seconds


def kill_test_group(process):
    # Each test starts in its own session. Kill its entire process group
    # so a stuck worker cannot survive the test's wall-clock timeout.
    try:
        os.killpg(process.pid, signal.SIGKILL)
    except ProcessLookupError:
        pass
    process.wait()


def run_test(php, path, timeout):
    with subprocess.Popen(
        [php, str(path)],
        cwd=ROOT,
        stdin=subprocess.DEVNULL,
        start_new_session=True,
    ) as process:
        try:
            status = process.wait(timeout=timeout)
        except subprocess.TimeoutExpired:
            kill_test_group(process)
            return f"TIMEOUT after {timeout}s"
        except BaseException:
            kill_test_group(process)
            raise

    if status < 0:
        return f"FAILED (signal {-status})"
    if status:
        return f"FAILED (exit {status})"
    return None


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default="php", help="PHP executable")
    parser.add_argument("--test-dir", type=Path, default=ROOT / "tests")
    parser.add_argument("--timeout", type=positive_seconds, default=30,
                        help="wall-clock seconds per test (default: 30)")
    args = parser.parse_args()

    php = shutil.which(args.php)
    if php is None:
        print(f"PHP executable not found: {args.php}", file=sys.stderr)
        return 1
    # Resolve before changing the child process's working directory.
    php = str(Path(php).absolute())
    test_dir = args.test_dir.resolve()
    tests = sorted(path for path in test_dir.glob("*.php") if path.is_file())
    if not tests:
        print(f"No standalone PHP tests found in {test_dir}", file=sys.stderr)
        return 1

    failures = 0
    for path in tests:
        print(f"Running {path.name}", flush=True)
        try:
            error = run_test(php, path, args.timeout)
        except OSError as exc:
            error = f"FAILED (could not start test: {exc})"
        if error:
            failures += 1
            print(f"{path.name}: {error}", flush=True)
        else:
            print(f"{path.name}: PASS", flush=True)

    print(f"{len(tests) - failures} passed, {failures} failed, "
          f"{len(tests)} total", flush=True)
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
