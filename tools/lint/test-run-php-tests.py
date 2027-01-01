#!/usr/bin/env python3
"""Exercise the runner with isolated, synthetic test processes."""

from pathlib import Path
import subprocess
import sys
import tempfile
import time
import unittest

RUNNER = Path(__file__).with_name("run-php-tests.py").resolve()


class RunnerTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.tests = Path(self.temp.name)

    def add_test(self, name, source):
        (self.tests / name).write_text(source, encoding="utf-8")

    def run_tests(self, *args, php=sys.executable):
        # Use Python as the interpreter so the runner's own tests do not
        # depend on installing PHP or the bot's dependencies.
        return subprocess.run(
            [sys.executable, str(RUNNER), "--php", php, "--no-php-options",
             "--test-dir", str(self.tests), "--timeout", "1", *args],
            cwd=self.tests, capture_output=True, text=True, timeout=15,
        )

    def test_pass_and_discovery(self):
        self.add_test("b.php", "print('second')")
        self.add_test("a space.php", "print('first')")
        self.add_test("ignored.txt", "raise RuntimeError('not a test')")
        fixtures = self.tests / "fixtures"
        fixtures.mkdir()
        (fixtures / "helper.php").write_text("raise RuntimeError('fixture')")
        result = self.run_tests()
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertIn("2 passed, 0 failed, 2 total", result.stdout)
        self.assertLess(result.stdout.index("Running a space.php"),
                        result.stdout.index("Running b.php"))
        self.assertNotIn("helper.php", result.stdout)

    def test_failure_does_not_stop_other_tests(self):
        self.add_test("a.php", "raise SystemExit(7)")
        self.add_test("b.php", "print('continued')")
        result = self.run_tests()
        self.assertEqual(result.returncode, 1)
        self.assertIn("a.php: FAILED (exit 7)", result.stdout)
        self.assertIn("b.php: PASS", result.stdout)
        self.assertIn("1 passed, 1 failed, 2 total", result.stdout)

    def test_outdated_call_is_failure(self):
        self.add_test("a.php", "print('\\nDeprecated: Function strftime() is deprecated')")
        self.add_test("b.php", "print('Not Deprecated: just text')")
        result = self.run_tests()
        self.assertEqual(result.returncode, 1)
        self.assertIn("a.php: FAILED (uses something outdated)", result.stdout)
        self.assertIn("Function strftime() is deprecated", result.stdout)
        self.assertIn("b.php: PASS", result.stdout)

    def test_undefined_variable_is_failure(self):
        self.add_test("a.php", "print('\\nWarning: Undefined variable $x in a.php on line 1')")
        self.add_test("b.php", "print('\\nWarning: Undefined property: A::$x in b.php on line 1')")
        self.add_test("c.php", "print('\\nWarning: Undefined array key 1 in c.php on line 1')")
        result = self.run_tests()
        self.assertEqual(result.returncode, 1)
        self.assertIn("a.php: FAILED (reads something undefined)", result.stdout)
        self.assertIn("b.php: FAILED (reads something undefined)", result.stdout)
        self.assertIn("c.php: PASS", result.stdout)

    def test_signal_is_failure(self):
        self.add_test("signal.php", "import os, signal\nos.kill(os.getpid(), signal.SIGTERM)")
        result = self.run_tests()
        self.assertEqual(result.returncode, 1)
        self.assertIn("signal.php: FAILED (signal 15)", result.stdout)

    def test_timeout_kills_worker_group_and_continues(self):
        ready = self.tests / "ready"
        survived = self.tests / "survived"
        worker = (
            "from pathlib import Path\nimport time\n"
            f"Path({str(ready)!r}).touch()\n"
            "time.sleep(2)\n"
            f"Path({str(survived)!r}).touch()\n"
        )
        self.add_test("a.php",
                      "import subprocess, sys, time\n"
                      f"subprocess.Popen([sys.executable, '-c', {worker!r}])\n"
                      "time.sleep(60)\n")
        self.add_test("b.php", "print('continued')")
        result = self.run_tests()
        self.assertEqual(result.returncode, 1)
        self.assertIn("a.php: TIMEOUT after 1s", result.stdout)
        self.assertIn("b.php: PASS", result.stdout)
        self.assertTrue(ready.exists(), "worker never started")
        time.sleep(2)
        self.assertFalse(survived.exists(), "worker survived the timeout")

    def test_empty_suite_fails(self):
        result = self.run_tests()
        self.assertEqual(result.returncode, 1)
        self.assertIn("No standalone PHP tests found", result.stderr)

    def test_missing_php_fails(self):
        result = self.run_tests(php=str(self.tests / "missing-php"))
        self.assertEqual(result.returncode, 1)
        self.assertIn("PHP executable not found", result.stderr)

    def test_invalid_timeout_fails(self):
        result = self.run_tests("--timeout", "0")
        self.assertEqual(result.returncode, 2)
        self.assertIn("timeout must be positive", result.stderr)


if __name__ == "__main__":
    unittest.main()
