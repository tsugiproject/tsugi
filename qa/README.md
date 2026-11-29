# QA Harness (Panther)

End-to-end tests use Symfony Panther (Chrome) against a Docker Tsugi, not your MAMP site. Run every command from the repo root.

`https://local.dj4e.com/tsugi` is the wrong target. That host sends `/admin/` to the DJ4E login before the admin passphrase, so a fresh Chrome never sees the tests' unlock form. The script always opens `http://localhost:8000/tsugi` and ignores a `TSUGI_BASE_URL` already set in the shell.

## Run the suite

```bash
./qa/local-panther.sh
```

The script installs Composer dev tools, browser drivers, and recreates the Docker stack on port **8000** (MAMP keeps 8888). Inside the container, config is `docker/tsugi-docker-config.php`, not your `config.php`. The admin passphrase is `tsugi-admin`. Demo login is on, with secret `tsugi-demo`.

The first run builds the image. Later runs stay on this machine and skip the image rebuild:

```bash
./qa/local-panther.sh --reuse --filter CourseControllersTest --testdox
```

`--reuse` skips Composer and chromedriver setup when they are already there, and starts Docker without building the image. The site is bind-mounted, so a PHP change is picked up. Leave `--reuse` off after a Dockerfile or compose change. `--skip-composer` only skips Composer. Put either flag before anything meant for PHPUnit.

```bash
./qa/local-panther.sh --skip-composer
```

## One class, and a log you can read

`--filter` matches the class or method name. This is the reliable way to run a subset. Do not pass `tests/AdminTest.php`. Those files are in `qa/tests/`, and PHPUnit looks for a path from the repo root, so that short path does not open.

```bash
./qa/local-panther.sh --filter AdminTest --testdox
```

`--testdox` prints each test name as it finishes. Admin covers the console smoke pages and one more click into each section (add forms and list rows when a row exists). It does not click upgrade, delete, expire, blob cleanup, or send mail.

A single file, if you want the path:

```bash
./qa/local-panther.sh qa/tests/ToolLaunchTest.php --testdox
```

Other classes in `qa/tests/` include `SmokeTest`, `StoreTest`, `ToolLaunchTest`, `ToolHappyPathTest`, `DemoCourseTest`, `CourseControllersTest`, `OrgAdminTest`, and `KeysetTest`. `KeysetTest` fetches `/lti/keyset.php` and checks the JWKS JSON. It does not open Chrome.

`ApiGuardTest`, `ApiCookieTest`, and `ApiLaunchTest` call `/api/` over HTTP and do not open Chrome. Guards need no session. Cookie tests log in through `/login/simulate`. Launch tests POST the store Try It form for Gift and reuse that LTI session id. `McpTest` POSTs to `/mcp` and launches the MCP tool from the store. `ping` stays public. `whoami`, `courses`, `pages`, `files`, `outline`, and `due_dates` require the student token. `pages`, `files`, `outline`, and `due_dates` need a shared course. It does not open Chrome either.

## Watch Chrome

`./qa/panther-watch.sh` opens a real Chrome window, prints each test name, and holds each new URL for 3 seconds. Panther stays headless unless `PANTHER_NO_HEADLESS=1`, which that script sets. With no arguments it runs `AdminTest`. Hold longer with `PANTHER_WATCH_PAUSE=5`.

```bash
./qa/panther-watch.sh
./qa/panther-watch.sh --reuse
./qa/panther-watch.sh --skip-composer --filter ToolLaunchTest
```

`--skip-composer` still has to come before `--filter`. The headless equivalent is `./qa/local-panther.sh --filter AdminTest --testdox`.

## After a run

`composer install` rewrites tracked files under `vendor/composer/`. If you did not change `composer.json` or `composer.lock`, put those back before you commit:

```bash
git restore vendor/composer
```

## Unit tests for tsugi/lib

These do not start Docker or Chrome:

```bash
./qa/test-lib.sh
./qa/test-lib.sh tests/Core/LaunchTest.php
./qa/test-lib.sh tests/Util/
```

`qa/test-lib.sh` runs from the repo root and then looks inside `lib/`, so those `tests/...` paths are correct for that script only.

## What not to do by hand

`qa/phpunit.xml` still names `http://localhost:8888/tsugi`. The script overrides that with port 8000. Running `vendor/bin/phpunit -c qa/phpunit.xml` yourself, with no `TSUGI_BASE_URL`, hits MAMP on 8888.

CI is `.github/workflows/ci-qa.yml`. It uses port 8888 because nothing else is bound there.
