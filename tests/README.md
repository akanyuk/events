# Tests

Single entry point — `tests/run.sh <group>` or Makefile targets:

```bash
make test              # unit (PHPUnit)
make test-unit         # PHPUnit (tests/unit)
make test-markup       # template grep checks
make test-integration  # HTTP/DB smoke against a running site
make test-browser      # headless Chromium
make test-all          # everything
```

Test exit codes: `0` — success, `77` — skip, anything else — failure.
When tests are skipped, a `Skipped:` block with reasons is printed after the
`Summary:` line (shell tests print `skip - ...`, PHPUnit prints the
`markTestSkipped` message). `EVENTS_TEST_STRICT=1` treats skips as failures
(used in CI).

## Conventions

- PHP tests — PHPUnit 9.6, `tests/unit/<Subject>Test.php`, global namespace,
  extending `Tests\Support\TestCase` (`tmpDir()`, `rootPath()`, `srcPath()`).
- `skip` is forbidden in the unit group; temporary files are created via
  `tmpDir()` and removed automatically; fake `NFW`/DB/globals are local
  classes in the test file, shared ones live in `tests/support/` after
  repetition.
- Shell tests: `markup` (static template checks), `integration`
  (HTTP/DB smoke, requires `EVENTS_API_TEST_URL`), `browser` (Chromium).
  Skip — `echo "skip - reason"; exit 77`.
- `ReleaseSevenTest`/`ReleaseArchiveTest` require 7-Zip (`7zz`/`7z`, or
  `SEVEN_ZIP`).
- During the migration, new feature checks are not added; only a test that
  checks something other than what was claimed is fixed.

## Inventory and migration priorities

Priority 1 — security and external contracts, priority 2 — domain logic,
priority 3 — display/markup/browser.

### unit (PHPUnit)

| Test | Status |
|---|---|
| `tests/unit/ApiCorsTest.php` | migrated (pilot) |
| `tests/unit/MonitoringTest.php` | migrated (pilot) |
| `tests/unit/SecurityCriticalTest.php` | migrated (priority 1) |
| `tests/unit/SecurityHighTest.php` | migrated (priority 1) |
| `tests/unit/SecurityMediumTest.php` | migrated (priority 1) |
| `tests/unit/AuthCookieMigrationTest.php` | migrated (priority 1) |
| `tests/unit/ChatSsoTest.php` | migrated (priority 1) |
| `tests/unit/LiveVotingStreamTest.php` | migrated (priority 1) |
| `tests/unit/StreamAdminAccessTest.php` | migrated (priority 1) |
| `tests/unit/TelegramTest.php` | migrated (priority 1) |
| `tests/unit/SubdomainAliasTest.php` | migrated (priority 1) |
| `tests/unit/RequestOriginTest.php` | new test for H10 fix (Host header) |
| `tests/unit/ReleaseArchiveTest.php` | migrated (priority 2) |
| `tests/unit/ReleaseSevenTest.php` | migrated (priority 2), requires 7-Zip |
| `tests/unit/ReleaseZipTest.php` | migrated (priority 2) |
| `tests/unit/WorksMediaArchiveTest.php` | migrated (priority 2) |
| `tests/unit/WorkVideoTest.php` | migrated (priority 2) |
| `tests/unit/VideoPlayerTest.php` | migrated (priority 2), isolated process |
| `tests/unit/WorksDisplayTest.php` | migrated (priority 2) |
| `tests/unit/EventDisplayTest.php` | migrated (priority 2) |
| `tests/unit/UsersAdminEventsTest.php` | migrated (priority 2) |
| `tests/unit/AdminWorkVideoTest.php` | migrated (priority 2) |
| `tests/unit/DisplayWorkMediaTest.php` | render test: author_note, out of compo badge + wiring |
| `tests/unit/SsoPageTest.php` | render test for the SSO page |
| `tests/unit/VoteResultsWarningTest.php` | render test for the unfinished voting warning |

### markup (remain static: JS/config/layout)

| Test | Why static |
|---|---|
| `tests/markup/events_admin_markup_test.sh` | DataTables config and column order |
| `tests/markup/events_admin_release_indicator_test.sh` | lock icon/tooltip and CSS |
| `tests/markup/admin_welcome_event_filter_test.sh` | JS event filter and module action |
| `tests/markup/live_voting_admin_markup_test.sh` | current star and CSS frame in the admin template |
| `tests/markup/live_voting_telegram_announce_markup_test.sh` | passing `competition_id` between layers |
| `tests/markup/single_compo_event_markup_test.sh` | schedule block order in two layouts |

Rewritten as behavioral/render tests: `author_note_escaping`, `out_of_compo_markup`,
`sso_page_markup`, `vote_results_warning` → `tests/unit/*Test.php`;
`live_voting_current_markup` → browser test `tests/browser/live_voting_current_test.php`.

### integration and browser (remain shell/Chromium)

| Test | Group |
|---|---|
| `tests/integration/api_cors_http_test.sh` | integration |
| `tests/integration/live_voting_stream_api_test.sh` | integration |
| `tests/integration/stream_admin_access_api_test.sh` | integration |
| `tests/integration/telegram_outbox_api_test.sh` | integration |
| `tests/integration/security_high_http_test.sh` | integration |
| `tests/integration/security_medium_http_test.sh` | integration |
| `tests/integration/work_video_api_test.sh` | integration |
| `tests/browser/make_release_test.sh` | browser |
| `tests/browser/video_editor_test.php` + `video_editor_test.js` | browser |
| `tests/browser/live_voting_current_test.php` | browser (CURRENT badge via real JS) |
