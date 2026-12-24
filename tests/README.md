# Тесты

Единый вход — `tests/run.sh <group>` или цели Makefile:

```bash
make test              # unit (PHPUnit)
make test-unit         # PHPUnit (tests/unit)
make test-markup       # grep-проверки шаблонов
make test-integration  # HTTP/DB smoke против стенда
make test-browser      # Chromium headless
make test-all          # всё
```

Коды завершения тестов: `0` — успех, `77` — skip, прочее — провал.
При пропусках после строки `Summary:` выводится блок `Skipped:` с причиной
(для shell — строка `skip - ...`, для PHPUnit — сообщение `markTestSkipped`).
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
| `tests/unit/DisplayWorkMediaTest.php` | рендер-тест: author_note, out of compo badge + wiring |
| `tests/unit/SsoPageTest.php` | рендер-тест страницы SSO |
| `tests/unit/VoteResultsWarningTest.php` | рендер-тест предупреждения о незавершённом голосовании |

### markup (остаются статическими: JS/конфиг/вёрстка)

| Тест | Почему статический |
|---|---|
| `tests/markup/events_admin_markup_test.sh` | конфиг DataTables и порядок колонок |
| `tests/markup/events_admin_release_indicator_test.sh` | иконка замка/tooltip и CSS |
| `tests/markup/admin_welcome_event_filter_test.sh` | JS-фильтр событий и action модуля |
| `tests/markup/live_voting_admin_markup_test.sh` | звезда current и CSS-рамка в шаблоне админки |
| `tests/markup/live_voting_telegram_announce_markup_test.sh` | проброс `competition_id` между слоями |
| `tests/markup/single_compo_event_markup_test.sh` | порядок блоков расписания в двух layout |

Переписаны на поведенческие/рендер-тесты: `author_note_escaping`, `out_of_compo_markup`,
`sso_page_markup`, `vote_results_warning` → `tests/unit/*Test.php`;
`live_voting_current_markup` → браузерный `tests/browser/live_voting_current_test.php`.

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
| `tests/browser/live_voting_current_test.php` | browser (CURRENT badge via real JS) |
