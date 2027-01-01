# Standalone PHP regression tests

All standalone tests must pass on PHP 8.4 and every newer PHP version. GitHub
Actions runs the complete suite independently on each version. A test also
fails when PHP reports that it uses something outdated ("Deprecated"), because
a later PHP version will drop it, or that it reads a variable or property that
doesn't exist, because PHP 9 turns that into an error.

Run from the repository root with PHP and Python 3 installed:

```sh
python3 tools/lint/run-php-tests.py
```

The runner executes every top-level `tests/*.php` file in sorted order,
in a separate PHP process with the repository root as its working
directory. Tests must exit nonzero (for example, by throwing an
exception) on failure. Do not rely on PHP assertions being enabled.
Use subdirectories for fixtures and shared helpers.

Tests must be deterministic and must not require live API calls, bot
credentials or a database. A test that runs for more than 30 seconds
is terminated along with its process group. Change the limit locally
with `--timeout SECONDS`. The runner continues after failures and returns
a nonzero exit status if any test fails, times out, or if there are no tests.

`locale-dates.php` checks how the bot writes and reads dates in every
language. It brings the names of months and days along. On a machine that
has all locales installed (Debian: `locales-all`), it can use the machine's
own names instead, which is what the bot does:

```sh
IABOT_TEST_LOCALES=1 php tests/locale-dates.php
```

The runner targets Linux and other POSIX systems, including macOS.
Run its own tests with:

```sh
python3 tools/lint/test-run-php-tests.py
```
