# Repository Guidelines

## This checkout only

This folder is the Tsugi you are editing. A sibling clone often exists at `/Users/csev/htdocs/tsugi`. **Do not use that tree** unless it is the Cursor workspace. PHP admin scripts must `require` via `__DIR__` so `php admin/upgrade.php` cannot pick up `dj4e/config.php` and jump to `htdocs/tsugi`. See `.cursor/rules/this-checkout-only.mdc`.

## Manifest courses

A manifest saved before `lti_content` may break. Treat a manifest course as a fresh course created after this change. Do not spend effort migrating old lesson JSON, old `lti_link` rows, or courses that already have a manifest.

File-based lessons (`$CFG->lessons`, no `manifest_id`) must keep working.

## Project Structure & Module Organization
- Root entry points live in `index.php` and `admin/` for the administration console UI. `/login` and `/logout` (and the legacy `login.php` / `logout.php` URLs) are Login/Logout controllers via `tsugi.php`.
- Core feature areas are organized by domain: `api/` (HTTP endpoints), `lti/` (LTI launch and flow), `mod/` (optional modules), `tool/` (in-tree tools shipped with this repo), `store/` (tool store), `util/` (shared helpers), and `locale/` (translations).
- Configuration starts from `config-dist.php`; copy to `config.php` and edit for local secrets and settings.
- Dependencies are vendored in `vendor/` (including `tsugi/lib` and `koseu/lib`), so changes there should be intentional and tracked.

## Dependency management (Composer)
- **`vendor/` is committed to git** on purpose: production deploys do not run Composer, which avoids deploy-time network/hiccups and keeps releases reproducible. Any dependency bump must update **`composer.json`**, **`composer.lock`**, and the **`vendor/`** tree together in the same change.
- **Dev packages are gitignored.** `.gitignore` excludes `vendor/phpunit/`, `vendor/phpstan/phpstan/`, `vendor/myclabs/`, `vendor/symfony/panther/`, and other `require-dev` trees. Production checkouts only get what git tracks. `vendor/phpstan/phpdoc-parser/` is not the phpstan tool; `mcp/sdk` needs it in production.
- **Always finish a vendor commit with `composer run finalize-vendor`** (runs `composer install --no-dev` when needed, then `qa/pre-commit-vendor-check.sh`). This also runs automatically as `post-update-cmd` after `composer update` / `composer require`, but agents must run it explicitly when unsure.
- **Install git hooks after a fresh checkout:** `bash qa/install-git-hooks.sh` (see `.cursor/rules/git-hooks-and-vendor.mdc`). Agents must verify the hook exists at session start.
- See **`docs/composer.md`** for day-to-day commands. Common patterns:
  - `composer update <package> --ignore-platform-reqs -W --no-dev` — bump one direct dependency and its transitive updates.
  - `composer install --no-dev --ignore-platform-reqs` — **required last step** before committing `vendor/`; regenerates autoload without dev references.
  - `composer audit` — check for security advisories before/after updates.
- **`platform-check` is false** and the PHP constraint is `>=8.4.0`; do not raise the PHP version unless explicitly asked. Use `--ignore-platform-reqs` locally if your CLI PHP is newer (e.g. 8.5) than a package’s declared support.
- **Pinning strategy:** security-sensitive packages (`phpseclib`, `firebase/php-jwt`, `htmlpurifier`) and patched Symfony CVE fixes use **exact versions** in `composer.json` so `composer update` cannot accidentally jump Symfony **8.0 → 8.1** or similar. Other libraries use `>=` floors; the lockfile is the real pin.
- **Symfony is mixed 7.4 + 8.0** (e.g. `http-foundation`/`http-kernel` on 7.4.x, `routing`/`mime` on 8.0.x). That is intentional. When advancing Symfony, stay on **patch releases within the current minor** (e.g. 7.4.12, 8.0.13)—do not bump to 8.1 unless planned. Pin `error-handler` and `var-dumper` to **7.4.x** when updating `http-kernel` or Composer may pull 8.1.
- **Do not remove direct dependencies** (e.g. `symfony/browser-kit`, `symfony/routing`) even if core Tsugi code does not import them; optional modules and tools rely on them.
- **Deferred / coordinated upgrades** (do not batch casually): `firebase/php-jwt` 7.x (requires `google/auth` ^1.50 and `google/apiclient` ^2.19; test LTI 1.3 launches), `minishlink/web-push` 10.x, Symfony 8.1+, and `symfony/process` 8.x. Track these with `composer audit` and plan explicit upgrade PRs.
- **`lib/composer.json` vs root `composer.json`:** `lib/` is the tsugi/lib library tree (also vendored at the root). Keep **`lib/composer.json` in sync with root `composer.json` as much as possible** for shared direct dependencies—especially security-sensitive pins (`phpseclib`, `firebase/php-jwt`, `htmlpurifier`) and the PHP constraint. When you bump or pin a package in one manifest, update the other if that package appears in both. Root-only deps (Symfony, Google, etc.) stay in root `composer.json` only; `lib/composer.lock` is gitignored and used for local lib development.

## Build, Test, and Development Commands
- `bash qa/install-git-hooks.sh` — install the local **pre-commit** hook (not automatic on clone; Cursor agents should verify it exists at session start).
- `bash qa/pre-commit-vendor-check.sh` — sanity-check that committed autoload does not reference gitignored dev packages.
- `docker compose build` — build the local Docker image.
- `docker compose up` — start the app and initialize the database; default URL is `http://localhost:8888/tsugi`.
- `composer update tsugi/lib` — update the Tsugi PHP runtime without bumping all transitive dependencies (see `docs/composer.md`).
- `composer update --ignore-platform-reqs` — advance dependencies when explicitly needed.

## Session and auth helpers (`ReqScope`)
- **`ReqScope::isLoggedInLegacy()`** means the current user id is non-zero (`ReqScope::loggedInUserIdLegacy() !== 0`). It **does not** require a non-zero **`ReqScope::currentContextIdLegacy()`** (course/context). Users can be authenticated site-wide without a course.
- **Contexts and LTI:** The long-term model is that users **log in first**, then **pick among multiple contexts** (courses). **For now**, there is typically **one** active context at a time unless the request is an **LTI launch** (where the LMS may bind a course). **LTI launches can also be “no context”** (system-wide or non-course tools), so “logged in” must remain valid when **`ReqScope::currentContextIdLegacy()` is zero**.
- Use **`ReqScope::currentContextIdLegacy()`** (and checks like `ReqScope::currentContextIdLegacy() !== 0`) only when the code path **requires** a course/context. Do **not** change `ReqScope::isLoggedInLegacy()` to require context, and do not “fix” call sites by folding context into login unless the product requirement explicitly asks for it.
- **`ReqScope::loggedInUserIdLegacy()`** and **`ReqScope::currentContextIdLegacy()`** are paired by source (session vs `$USER`/`$CONTEXT`). `ReqScope` caches that pair for the request. After a mid-request course change, call `ReqScope::resetIdentity()`. Call the readers only after the session has started.
- **`ReqScope::loggedInUserId()`**, **`ReqScope::currentContextId()`**, and **`ReqScope::isLoggedIn()`** read only the user and course already stored on `ReqScope::current()`. A missing user or course is 0. `isLoggedIn()` is a non-zero user id and does not require a course.

## Coding Style & Naming Conventions
- Follow the existing PHP style in nearby files: 4-space indentation, braces on the same line, and compact, readable conditionals.
- Use established naming patterns (`$CFG` for config, `Tsugi\` namespaces for core classes) and keep filenames lowercase with hyphens/underscores as already used.
- Prefer small, focused changes in `admin/`, `api/`, or `lti/` that mirror current structure and routing patterns. Stay inside the requested task. A shared pattern you notice along the way is reported, not implemented, unless the task asks for it. See Don't Repeat Yourself.

## Don't Repeat Yourself

Tsugi prefers one shared implementation of a common behavior, and it prefers less duplicated code when that sharing is already earned. That is an architectural preference. It is not permission to widen the task.

When implementing a change:

- Before adding CSS or JavaScript, look for an existing shared implementation, especially in Tsugi Static.
- Prefer a shared implementation for a common visual element, animation, interaction, or behavior over a page-specific one.
- Notice when duplicated CSS or JavaScript in PHP could move into a shared static resource.
- If you meet a real consolidation opportunity while doing the requested work, mention it briefly in the completion summary as a possible later change. When it is worth remembering, open a GitHub issue. An issue is easier to find later than a chat note, and it avoids TODO-file churn. Use judgment. A small or premature duplication does not need an issue.
- Opening that issue records the opportunity. It does not authorize the refactor.
- Do not refactor unrelated code, search the tree for duplication, or expand the task unless the request says so.
- Do not create or edit TODO files unless asked.
- Leave duplication in place when a shared abstraction would be premature.

The aim is to notice the architecture while working. It is not to keep rewriting it.

## Testing Guidelines
- This repository does not include a formal automated test suite; `test/old_test.php` is legacy.
- Validate changes manually by running the app, visiting key admin screens, and re-running the database upgrade flow if schema changes are involved.
- **App Store test harness (no login):** anything under `mod/` and anything under `tool/` can be launched from the store without signing in. Start at `$CFG->wwwroot/tool` (redirects to the store) or go directly to `$CFG->wwwroot/store/test/{name}` (for example `/tsugi/store/test/trophy`). Use **Try It**, pick an identity (Jane Instructor or a student), and exercise the tool in the iframe. Some instructor views (Trophy is one) show a launch var dump — that is expected, not a broken page. Do not assume a site login is required for this path.

## Commit & Pull Request Guidelines
- Do not commit, push, or open a pull request when a task is finished, unless this conversation already approved it. Stop and ask when that approval is absent. Approval sounds like "commit this", "push it", or "open the PR". "Commit and push" and "open the PR" are approval for that request. Do not wait for a second confirmation. See `.cursor/rules/ask-before-commit.mdc`.
- Never merge into `master` or `main`, and never push those branches. The user merges to `master` by hand. The word "merge" never means merge to `master`. Leave the pull request open. See `.cursor/rules/no-merge-to-master.mdc`.
- Recent commits are short, sentence-style summaries (e.g., “Add item to headers.”). Keep messages concise and action-oriented.
- PRs go through GitHub and require a CLA before acceptance (see `CONTRIBUTING.md`).
- If you touch vendored libraries in `vendor/`, include clear notes in the PR so maintainers can propagate changes across related repos.

## Security & Configuration Tips
- Treat `config.php` as local-only: never commit real secrets or production credentials.
- Rotate any exposed keys immediately and update `config-dist.php` only with non-sensitive defaults.
