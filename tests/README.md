# Тесты

Единый вход — `tests/run.sh <group>` или цели Makefile:

```bash
make test              # unit + legacy
make test-unit         # PHPUnit (tests/unit)
make test-legacy       # ещё не мигрированные TAP-скрипты
make test-markup       # grep-проверки шаблонов
make test-integration  # HTTP/DB smoke против стенда
make test-browser      # Chromium headless
make test-all          # всё
```

Коды завершения тестов: `0` — успех, `77` — skip, прочее — провал.
`EVENTS_TEST_STRICT=1` считает skip провалом (используется в CI).

## Конвенции

- PHP-тесты — PHPUnit 9.6, `tests/unit/<Subject>Test.php`, глобальный namespace,
  наследники `Tests\Support\TestCase` (`tmpDir()`, `rootPath()`, `srcPath()`).
- В unit-группе `skip` запрещён; временные файлы создаются через `tmpDir()` и
  удаляются автоматически; фейки `NFW`/БД/глобальных переменных — локальные
  классы в файле теста, общие — в `tests/support/` после повторения.
- Shell-тесты: `markup` (статические проверки шаблонов), `integration`
  (HTTP/DB smoke, требуют `EVENTS_API_TEST_URL`), `browser` (Chromium).
  Skip — `echo "skip - причина"; exit 77`.
- Для `ReleaseSevenTest`/`ReleaseArchiveTest` нужен 7-Zip (`7zz`/`7z`, либо `SEVEN_ZIP`).
- Новые проверки функциональности в ходе миграции не добавляются; правится
  только тест, проверяющий не то, что заявлено.

## Инвентарь и приоритеты миграции

Приоритет 1 — безопасность и внешние контракты, приоритет 2 — доменная логика,
приоритет 3 — отображение/маркап/браузер.

### unit (PHPUnit)

| Тест | Статус |
|---|---|
| `tests/unit/ApiCorsTest.php` | мигрирован (пилот) |
| `tests/unit/MonitoringTest.php` | мигрирован (пилот) |
| `tests/unit/SecurityCriticalTest.php` | мигрирован (priority 1) |
| `tests/unit/SecurityHighTest.php` | мигрирован (priority 1) |
| `tests/unit/SecurityMediumTest.php` | мигрирован (priority 1) |
| `tests/unit/AuthCookieMigrationTest.php` | мигрирован (priority 1) |
| `tests/unit/ChatSsoTest.php` | мигрирован (priority 1) |
| `tests/unit/LiveVotingStreamTest.php` | мигрирован (priority 1) |
| `tests/unit/StreamAdminAccessTest.php` | мигрирован (priority 1) |
| `tests/unit/TelegramTest.php` | мигрирован (priority 1) |
| `tests/unit/SubdomainAliasTest.php` | мигрирован (priority 1) |
| `tests/unit/RequestOriginTest.php` | новый тест к фиксу H10 (Host header) |
| `tests/unit/ReleaseArchiveTest.php` | мигрирован (priority 2) |
| `tests/unit/ReleaseSevenTest.php` | мигрирован (priority 2), требует 7-Zip |
| `tests/unit/ReleaseZipTest.php` | мигрирован (priority 2) |
| `tests/unit/WorksMediaArchiveTest.php` | мигрирован (priority 2) |
| `tests/unit/WorkVideoTest.php` | мигрирован (priority 2) |
| `tests/unit/VideoPlayerTest.php` | мигрирован (priority 2), изолированный процесс |
| `tests/unit/WorksDisplayTest.php` | мигрирован (priority 2) |
| `tests/unit/EventDisplayTest.php` | мигрирован (priority 2) |
| `tests/unit/UsersAdminEventsTest.php` | мигрирован (priority 2) |
| `tests/unit/AdminWorkVideoTest.php` | мигрирован (priority 2) |

### legacy

Все PHP-скрипты мигрированы в `tests/unit/`; каталог `tests/legacy/` пуст.

### markup (переписать на рендер/поведение или удалить)

| Тест | Приоритет |
|---|---|
| `tests/markup/live_voting_admin_markup_test.sh` | 3 |
| `tests/markup/live_voting_current_markup_test.sh` | 3 |
| `tests/markup/live_voting_telegram_announce_markup_test.sh` | 3 |
| `tests/markup/events_admin_markup_test.sh` | 3 |
| `tests/markup/events_admin_release_indicator_test.sh` | 3 |
| `tests/markup/single_compo_event_markup_test.sh` | 3 |
| `tests/markup/out_of_compo_markup_test.sh` | 3 |
| `tests/markup/author_note_escaping_test.sh` | 3 |
| `tests/markup/admin_welcome_event_filter_test.sh` | 3 |
| `tests/markup/sso_page_markup_test.sh` | 3 |
| `tests/markup/vote_results_warning_test.sh` | 3 |

### integration и browser (остаются shell/Chromium)

| Тест | Группа |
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
