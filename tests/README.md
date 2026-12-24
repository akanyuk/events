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
- Не мигрированные PHP-скрипты лежат в `tests/legacy/` как есть и запускаются
  раннером; после перевода на PHPUnit файл удаляется из `legacy/`.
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

### legacy (ожидает миграции в unit)

| Тест | Приоритет |
|---|---|
| `tests/legacy/release_archive_test.php` | 2 |
| `tests/legacy/release_seven_test.php` | 2 |
| `tests/legacy/release_zip_test.php` | 2 |
| `tests/legacy/works_media_archive_test.php` | 2 |
| `tests/legacy/work_video_test.php` | 2 |
| `tests/legacy/video_player_test.php` | 2 |
| `tests/legacy/works_display_test.php` | 2 |
| `tests/legacy/event_display_test.php` | 2 |
| `tests/legacy/users_admin_events_test.php` | 2 |
| `tests/legacy/admin_work_video_test.php` | 2 |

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
