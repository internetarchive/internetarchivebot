#!/usr/bin/env python3
"""Run each standalone PHP regression test with a bounded wall-clock time."""

import argparse
import os
from pathlib import Path
import re
import shutil
import signal
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]

# Show everything PHP has to say, so that what a later PHP version drops or turns into an error comes to light.
PHP_OPTIONS = ["-d", "error_reporting=-1", "-d", "display_errors=1"]
OUTDATED = re.compile(rb"^(?:PHP |\[[^]\n]*\] PHP )?(?:Deprecated: |Warning: +(Undefined) (?:variable|property)\b)",
                      re.MULTILINE)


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


def run_test(php, path, timeout, options=()):
    with tempfile.TemporaryFile() as output, tempfile.NamedTemporaryFile() as log:
        if options:
            # Tests can collect what they print, but messages still get into PHP's log.
            options = (*options, "-d", "log_errors=1", "-d", f"error_log={log.name}")
        error = run_process([php, *options, str(path)], timeout, output)
        output.seek(0)
        printed = output.read()
        logged = log.read()
    if OUTDATED.search(logged) and not OUTDATED.search(printed):
        printed += logged
    sys.stdout.buffer.write(printed)
    sys.stdout.flush()
    found = OUTDATED.search(printed)
    if error is None and found:
        return "FAILED (reads something undefined)" if found[1] else "FAILED (uses something outdated)"
    return error


def run_process(command, timeout, output):
    with subprocess.Popen(
        command,
        cwd=ROOT,
        stdin=subprocess.DEVNULL,
        stdout=output,
        stderr=subprocess.STDOUT,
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
    parser.add_argument("--no-php-options", dest="options", action="store_const",
                        const=[], default=PHP_OPTIONS,
                        help="do not turn on the display of all PHP errors")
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
            error = run_test(php, path, args.timeout, args.options)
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
