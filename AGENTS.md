# Repository Guidelines

## Project Overview

`events.retroscene.org` — платформа проведения демопати: приём работ, модерация, голосование (системы `avg`, `iqm`, `sum`), подсчёт мест, публикация результатов, генерация release-архивов, расписание, live-voting, комментарии, кабинет автора, админка и API.

Стек: **PHP 7.4 + MySQL (MyISAM)** на самописном фреймворке **NFW** (`vendor/akanyuk/nfw`), расширенном классом **`NFWX`** (`src/nfw_extended.php`). Namespace'ов и Composer-автозагрузки прикладного кода нет. Два UI-стека: публичка — Bootstrap 5.3.3 (Bootswatch Cosmo), админка — Bootstrap 3 + Font Awesome 5. JS/CSS-сборки нет; ассеты «публикуются» в рантайме средствами NFW.

## Architecture & Data Flow

**Boot** (`public_html/index.php`):

```php
require '../vendor/autoload.php';
@include '../debug.php';                       // error_reporting + константы NFW_*
$config = include(SRC_ROOT . '/configs/config.php');
if (file_exists('../config.local.php')) {
    $config = array_merge($config, include('../config.local.php')); // НЕГЛУБОКИЙ merge
}
$config['include_paths'] = [SRC_ROOT . '/', NFW_ROOT . '/'];  // src перекрывает vendor
require SRC_ROOT . '/nfw_extended.php';
NFWX::run($config);
```

`NFWX::__construct()` догружает все настройки из БД (`settings`) в свойства объекта, применяет subdomain-alias redirect, блокирует `is_blocked` и вычисляет `actual_date` (эмулируется через `cfg['dbg']['actualDate']` + `dbg.userId`).

**Маршрутизация** (`vendor/akanyuk/nfw/NFW.php:207-247`): первый сегмент URL ищется как `controlers/<segment>.php` в `include_paths` (сначала `src/`, затем `vendor/akanyuk/nfw/`); если файла нет — `main`. nginx отдаёт все не-статические запросы в `index.php` через `try_files $uri /index.php$is_args$args`.

| URL | Обработчик |
|---|---|
| `/` | `controlers/main.php` → CMS-страница `pages::loadPage()` → `main.tpl` |
| `/<event>[/<compo>[/<workId>]]` | `controlers/main.php` |
| `/events`, `/works/search?q=`, `/comments/all` | одноимённые контроллеры |
| `/cabinet/works_add`, `/cabinet/works_list`, `/cabinet/works_view` | `controlers/cabinet.php` |
| `/admin/<module>?action=<action>` | `controlers/admin.php` |
| `/api/...`, `/api/v2/...`, `/internal_api?action=...` | JSON/XML API |
| `/users/*`, `/upload/<event>/<compo>`, `/sceneid`, `/timeline/<event>`, `/live_voting/<event>` | служебные контроллеры |

**Контроллеры — процедурные скрипты** (не классы). HTML-контроллер собирает `$page = ['path'=>..., 'title'=>..., 'content'=>...]`, делает `NFW::i()->assign('page', $page); NFW::i()->display('main.tpl')`; `display()` сам завершает запрос (`exit`). `NFW::stop()` используют для 404, error-page и JSON — он тоже делает `exit`, код после него не выполняется.

**Модули** — классы в `src/modules/<lowercase>.php`, автозагрузка по имени класса (`NFW::autoload()`). Наследуют:
- `active_record` — сущность с БД; таблица по умолчанию = имя класса, переопределяется `$this->db_table` в конструкторе (`users_ext` → `users`, `works_media` → `media`);
- `base_module` — сервис без своей таблицы;
- вендорные `users` (расширяется в `users_ext`), `media` (`works_media`), `logs` (`view_logs`), а также `email`, `permissions`, `settings`, `profile`.

**Действия** (`base_module::action()`): `?action=update_status` → метод `action<Controler><ActionCamel>`; для админки это `actionAdminUpdateStatus`, для публичного контроллера — `action<Controler><...>`. Метод обычно возвращает HTML действия (JSON-действия завершают запрос через `stop()`); шаблон ищется как `src/templates/<Class>/<controller>/<action>.tpl`, затем `src/templates/<Class>/<action>.tpl`, затем у родительского класса.

**Данные**: полноценного ORM нет. Метаданные полей — `$attributes` (тип, `required`, `maxlength`, `options`, `default`) для валидации и автоформ; выборки, JOIN'ы и агрегаты пишутся вручную в `getRecords()` / `load()`.

```php
$query = [
    'SELECT' => 'w.*, c.title AS competition_title',
    'FROM'   => 'works AS w',
    'JOINS'  => [['INNER JOIN' => 'competitions AS c', 'ON' => 'w.competition_id=c.id']],
    'WHERE'  => 'w.id=' . intval($id),
];
$result = NFW::i()->db->query_build($query);
$row = NFW::i()->db->fetch_assoc($result);
```

Prepared statements отсутствуют: подставляйте `intval()` для чисел и `NFW::i()->db->escape()` для строк. Сериализованные массивы (`events.options`, `works.media_info`, `settings.values`) хранятся как `base64_encode(serialize(...))` — используйте `NFW::serializeArray()` / `unserializeArray()`.

**Доменная цепочка**: `events` 1─N `competitions_groups` / `competitions`; `competitions` 1─N `works`; `works` 1─N `votes`, `works_comments`, `works_activity`, `works_links`; `votekeys` → `votes`; полиморфные `media(owner_class, owner_id)`; `users` ↔ `permissions` через `users_role`. В `works` нет `event_id` — событие берётся через `competitions.event_id`.

**Шаблоны** — обычный PHP в `.tpl`, без шаблонизатора. Публичный layout `src/templates/main.tpl`, админский — `src/templates/admin.tpl`; партиалы начинаются с `_`. Контроллер/`renderAction()` передаёт переменные через `NFW::i()->assign()`; пользовательские данные в шаблонах экранируйте через `htmlspecialchars()`.

**Ассеты**: `NFW::registerResource('<bundle>')` копирует `src/resources/**` и `vendor/akanyuk/nfw/resources/**` в `public_html/assets/**`; `NFW::assets('main/logo.gif')` возвращает URL. В `renderPage()` зарегистрированные CSS/JS склеиваются в единые `<md5>.css` / `<md5>.js`; при `NFW_SEPARATED_RESOURCES` (в `debug.php`) конкатенация и минификация отключаются. Правьте исходники в `src/resources/`, а не в `public_html/assets/`.

**Права**: `permissions(role, module, action)` + `users_role(user_id, role)`; роль может назначаться группе-пользователю (`users.is_group=1`). `NFWX::checkPermissions()` добавляет правила для авторов работ и менеджеров событий (`events_managers`, `events::getManaged()`). Меню админки фильтруется по `perm => 'module,action'` в `src/configs/admin_top_menu.php`. Аутентификация — cookie, JSON-логин `?action=login`, OAuth SceneID.

## Live voting stream API

`POST /api/stream/admin-access` — подписанный server-to-server endpoint для админки stream: тело `{action:"access", alias, uid, ts}` (≤8192 байт), подпись `X-Stream-Signature` = HMAC-SHA256 от `"stream-admin-access\n" . <raw body>` с `sso.chat_secret`, окно `ts` ±300 с. Ответ `{ok:true, operator:bool}`; `operator` = uid проходит `chat_sso_user_allowed` и либо состоит в `events_managers` события, либо имеет глобальное право `events/manage`. Любой непустой `Origin` — `403`, не-POST — `405`, пустой секрет — `503`, неизвестный alias — `404`, отсутствующий uid — `401`. Помощник — `src/helpers/stream_admin_access.inc.php`, тесты — `tests/unit/StreamAdminAccessTest.php` и `tests/integration/stream_admin_access_api_test.sh` (skip без приложения/БД).

`POST /api/stream/live-voting` — подписанный server-to-server endpoint для stream-фронтенда. Браузерные запросы к нему не принимаются: любой непустой `Origin` получает `403`, а метод кроме `POST` — `405`; ответы идут с `Cache-Control: no-store`. Тело — JSON не больше 8192 байт, обязательно с `action`, `alias` и целочисленным `ts`.

- Подпись: `X-Stream-Signature` = HMAC-SHA256 от `"stream-live-voting\n" . <raw body>` с ключом `sso.chat_secret`. Проверка — `live_voting_stream_verify()`: `hash_equals`, нижний регистр hex и `abs(now - ts) <= 300` (TTL включительно). Пустой `chat_secret` даёт `503` до проверки подписи; отсутствующая или неверная подпись — `403`.
- `alias` проверяется как `^[a-z0-9_-]{1,32}$`, затем событие ищется через `events::loadByAlias()`; неизвестный алиас — `404`.
- Действия:
  - `state` — публичное состояние `live_voting::PublicState()`: `open`, `current` (`int|null`), `category`, `coming`, `end`, `works[]` (`id`, `title`, `startedAt`, `competitionTitle`, `position`, `screenshot`, `options`). Автор работы не отдаётся; работы сортируются по `position`, затем `id`.
  - `myVotes` — `{ok: true, voted: {workID: value}}` для текущего пользователя; пустой набор работ даёт `{}` без SQL `IN ()`. Ошибка БД при поиске/создании `votekey` или в `vote::getWorksVotes()` отвечает `503`, а не `200 {ok:true,voted:{}}`.
  - `vote` — `{workID, vote}`; `vote: 0` снимает голос, иначе значение должно входить в `events::votingOptions()`. Успех — `{ok: true, voted: {workID: value}}`, отклонение — `400`.
- Для `myVotes` и `vote` нужен `uid > 0`: пользователь загружается из `users`, проверяется `chat_sso_user_allowed()` (гость, заблокированный, групповой и неподтверждённый аккаунт получают `401`). `vote` дополнительно требует, чтобы работа принадлежала этому событию; запись идёт через `vote::addLiveVoteForUser()` — `votekey` создаётся/находится по email, старый голос за ту же работу удаляется, новый пишется с `username`, `poster_ip` и `useragent`.
- `client_ip` и `user_agent` приходят из stream (реальный адрес зрителя, а не адрес stream-сервера): IP валидируется `FILTER_VALIDATE_IP`, UA очищается от управляющих символов, обрезается до 512 байт и тримится; невалидный IP заменяется пустой строкой (в `doVote()` затем используется адрес запроса).
- Состояние голосования (`live_voting::GetState()`) лежит в APCu (`live-voting-storage-key<eventID>`, TTL 1 час) и наполняется админкой events; `live_voting::IsAllowed()` разрешает голос только для работы из этого состояния. Без APCu голосование не работает.
- Тесты: `vendor/bin/phpunit tests/unit/LiveVotingStreamTest.php` (подпись, TTL-границы, разбор голоса, публичная проекция) и `bash tests/integration/live_voting_stream_api_test.sh` (endpoint через `php -S`; без БД или при отсутствии события `the_event` печатает `skip` и выходит с кодом 77).

## Live voting: текущая работа

Состояние live voting (`live_voting::GetState()`, APCu `live-voting-storage-key<eventID>`, TTL 1 час) хранит `works` с ключом по id работы и необязательный `currentWorkID`. Текущая работа всегда одна, и это только работа из `works`, то есть с открытым live-голосованием; `startedAt` и порядок в списке не используются как fallback. Публичный `current` — это `currentWorkID`, если он совпадает с работой из `works`, иначе `null`; легаси-фолбэка нет, после деплоя current появляется только после первого действия админа.

`action=state` (`live_voting::PublicState()` → `live_voting_stream_public_state()`) добавляет к публичному состоянию `current` (`int|null`); текущая работа по-прежнему входит в `works[]`. `category` заполняется `competition_title` первой работы, а при пустых `works` — `description` активного объявления (`comingAnnounce` или `endAnnounce`), поэтому категория видна и в `COMING UP`/`COMPO END`.

Админка (`/admin` → live voting, `src/templates/live_voting/admin/admin.tpl`):

- каждая работа с открытым голосованием получает звезду в правом верхнем углу плитки — отдельную кнопку-сестру ссылки старта: золотая заливка — current, золотой контур — открыта, но не current;
- клик по контуру отправляет `setCurrent=<workID>`; events отвечает `400`, если работы нет в `works`. Клик по заливке отправляет `clearCurrent`, и голосование работы остаётся открытым. Отдельной кнопки «снять current» нет;
- текущая плитка получает золотую рамку (inset) и звезду с `title="Current"`; чёрно-жёлтой подписи `CURRENT` на плитке нет (user override). Helper-текст объясняет звезду и обычный pipeline: `COMING UP` → старт live-голосования → звезда на работе → `COMPO END`.

Переходы состояния (`actionAdminUpdateState()`):

- `start` делает работу текущей (`currentWorkID`) и снимает `comingAnnounce`/`endAnnounce`;
- `stop` удаляет работу из `works` и, если она была текущей, снимает `currentWorkID`;
- `comingAnnounce` очищает `currentWorkID` и `works`;
- `endAnnounce` очищает `currentWorkID`, но оставляет `works`;
- `stopAll` удаляет состояние целиком.

Публичная страница `/live_voting/<event>` (`internal_api.php` → `liveVoting()`, шаблон `main/live_voting.tpl`) использует то же явное current: `state.current` — его id, `state.currentAnnounce` — `NOW: <position>. <title>` для текущей работы (или `null`, когда её нет), строка текущей работы выделена и получает бейдж `CURRENT`, а `stateHash` включает current, поэтому страница обновляется при его смене.

Тесты current: `bash tests/markup/live_voting_admin_markup_test.sh` (звезда, `currentWorkID`, `clearCurrent`, отсутствие подписи `CURRENT`) и `bash tests/markup/live_voting_current_markup_test.sh` (`live_voting_stream_current_work` на публичной странице, бейдж `CURRENT`). `tests/unit/LiveVotingStreamTest.php` дополнительно проверяет явный `current`, `null` без работ и `current` вне `works`, а также категорию из объявления.

## CORS для 53c-эндпоинтов

Редактор `https://53c.retroscene.org` (`app/53c.js`) обращается к `GET /api/competitions/get53c` и `POST /api/competitions/upload53c` кросс-доменно, с `XMLHttpRequest.withCredentials = true`. CORS включён **только** для этих двух путей; остальной API остаётся same-origin.

- Разрешённые origin — ключ `api.cors_origins` в `src/configs/config.php` (по умолчанию `['https://53c.retroscene.org']`). Сравнение точное, с учётом схемы, хоста и нестандартного порта; хвостовой `/` игнорируется. В `config.local.php` блок заменяется целиком (merge неглубокий).
- Разрешённому origin отдаются `Access-Control-Allow-Origin: <origin>` (никогда `*`), `Access-Control-Allow-Credentials: true`, `Allow-Methods: GET, POST, OPTIONS`, `Allow-Headers: Content-Type`, `Max-Age: 600`, `Vary: Origin`.
- `OPTIONS` завершается `204` в начале `src/controlers/api.php` до `switch`, поэтому обработчик `upload53c` не выполняется. Заголовки выставляются до `switch`, поэтому `apiError()` их тоже несёт.
- Чужой или отсутствующий `Origin` не получает CORS-заголовков, но запрос обрабатывается как раньше (без `403`).
- Хелпер: `src/helpers/api_cors.inc.php` (`api_cors_endpoint()`, `api_cors_origin_allowed()`, `api_cors_headers()`, `api_cors_apply()`).

- Тесты: `vendor/bin/phpunit tests/unit/ApiCorsTest.php` (чистые функции) и `bash tests/integration/api_cors_http_test.sh` (заголовки на стенде; без приложения/БД — skip, код 77).

## Telegram notifications (outbox + Go worker)

Сайт **не вызывает** `api.telegram.org`: на проде прямой HTTPS к Telegram недоступен. PHP только рендерит сообщения в таблицу `telegram_posts` и отдаёт подписанный endpoint, а отдельное CLI-приложение на Go (воркер на хосте с доступом) забирает очередь и отправляет её в Bot API. Токен бота хранится только на воркер-хосте.

Пять автоматических уведомлений:

|kind|Когда|Срок актуальности|
|---|---|---|
|`reception`|открылось окно `reception_from..reception_to`|до `reception_to`|
|`voting`|открылось окно `voting_from..voting_to` или админское «Open normal voting»|до `voting_to`|
|`coming_up`|админское действие COMING UP в live voting|5 минут|
|`compo_end`|админское действие COMPO END в live voting|5 минут|
|`current_work`|смена `currentWorkID` (`start`/`setCurrent`)|1 минута|

- `telegram::sync()` вызывается на каждом `pull` воркера, поэтому cron на проде не нужен. Окна, начавшиеся до `baseline_at` (время миграции), помечаются `skipped` без публикации.
- Запоздавший анонс отправляется, пока окно ещё открыто; закрытое окно → `skipped`.
- Новый `current_work` помечает все pending-посты `current_work` этого события как `superseded`. `stop` и `clearCurrent` тоже вытесняют pending current. `COMING UP` вытесняет pending `compo_end`, а `COMPO END` — pending `coming_up` и `current_work`.
- `actionAdminOpenVoting` идемпотентен: если голосование уже открыто, дата не меняется и пост не создаётся.
- Ручной отправки нет. Повторный анонс возможен только изменением даты (новый dedup-ключ `kind:competition_id:from`).
- Пустое поле `competitions.reception_announce` не выводится; текст plain, экранируется, переводы строк сохраняются. Автор работы в постах не раскрывается. В посте `current_work` выводится номер работы (`position. title`), если он известен.

Данные: `competitions.reception_announce` (TEXT NULL), `telegram_posts` (очередь, `dedup_key` UNIQUE, статусы `pending|sent|failed|skipped|superseded|expired`, `claimed_until`, `attempts`, `expires_at`, `message_id`, `error`), `telegram_state` (`baseline_at`).

Конфиг сайта (`config.local.php`):

```php
'telegram' => [
    'site_url' => 'https://events.retroscene.org',
    'worker_secret' => '…',
    'default_chat_id' => '',
],
```

Каналы — запись `settings` с `varname=telegram_channels`; атрибуты `group` и `chat_id` (строки формы: `group=retroscene`, `chat_id=-100…`). Резолв: `group[alias_group]` → `group[alias]` → `default_chat_id` → `skipped_no_chat`. Скрытые события пропускаются.

`POST /api/telegram/outbox` — только server-to-server: непустой `Origin` → `403`, не-POST → `405`, пустой секрет → `503`. Тело ≤ 8192 байт, подпись `X-Telegram-Signature = HMAC-SHA256("telegram-outbox\n" . rawBody, telegram.worker_secret)`, `ts ±300`.

```json
{"action":"pull","ts":1730000000,"worker_id":"vps-1","limit":10}
→ {"ok":true,"posts":[{"id":1,"method":"sendPhoto","params":{…},"expires_at":1730000060}]}

{"action":"ack","ts":1730000000,"id":1,"ok":true,"message_id":456}
{"action":"ack","ts":1730000000,"id":2,"ok":false,"error_code":400,"description":"chat not found","retry_after":0}
→ {"ok":true}
```

`sendMessage` уходит в Bot API JSON-ом. Для `sendPhoto` воркер скачивает `photo` по URL с сайта и отправляет файл через `multipart/form-data` — Telegram не должен сам обращаться к сайту (его доступ к `events.retroscene.org` может быть заблокирован). При ошибке скачивания или ответе Telegram `400/413` воркер повторяет `sendMessage`, используя `caption` как `text`; `401/403/429/5xx` уходят в ack без fallback. `429` → ретрай через `retry_after`; постоянные `400/401/403/404/413` → `failed`; остальное — backoff (5/10/20/30 секунд) до `expires_at`.

### Go-воркер (внешний репозиторий)

Воркер вынесен в отдельный публичный репозиторий [`akanyuk/events-telegram-worker`](https://github.com/akanyuk/events-telegram-worker): там код, README, сборка и CI. В этом репозитории кода воркера нет; протокол выше — общий контракт обеих сторон, менять его нужно синхронно.

Конфиг воркера (env): обязательны `EVENTS_SITE_URL`, `TELEGRAM_WORKER_SECRET`, `TELEGRAM_BOT_TOKEN`; опциональны `TELEGRAM_POLL_INTERVAL` (`5s`), `TELEGRAM_BATCH` (`10`, клампится в `1..50`), `TELEGRAM_WORKER_ID` (`telegram-worker`), `TELEGRAM_API_BASE` (`https://api.telegram.org`), `TELEGRAM_HTTP_TIMEOUT` (`10s`), `TELEGRAM_LOG_FILE`. Флаги: `-once`, `-test -chat-id <id> [-text <text>]`, `-env-file <path>`, `-verbose`.

Проверки (в клоне внешнего репозитория): `go test ./...`, `go vet ./...`, `go build ./...`.


Админка: поле «Reception announcement for Telegram» в форме конкурса и read-only блок «Telegram posts» (последние 10 записей по управляемым событиям) на главной `/admin`. Новых прав не требуется.

Тесты: `vendor/bin/phpunit tests/unit/TelegramTest.php` (рендер, чаты, окна, HMAC, expiry) и `bash tests/integration/telegram_outbox_api_test.sh` (405/403/400, подпись/TTL, pull/ack; без `telegram.worker_secret` — skip после проверок метода и Origin).

## Key Directories

| Путь | Назначение |
|---|---|
| `public_html/index.php` | Единственная точка входа, сборка конфигурации |
| `src/controlers/` | Процедурные контроллеры (`main`, `admin`, `cabinet`, `api`, ...). **Внимание: каталог с одной `l`** |
| `src/modules/` | Доменные классы и бизнес-логика; имя файла = имя класса |
| `src/templates/` | `.tpl` по схеме `<Class>/<controller|main|admin|cabinet>/<action>.tpl`; `*.js.tpl` — JS/JSON-фрагменты (часто для DataTables) |
| `src/configs/` | `config.php`, `admin_top_menu.php`, константы видов логов |
| `src/functions/` | Глобальные функции, регистрируемые `NFW::registerFunction()` |
| `src/helpers/` | `api_v2.inc.php`, `sceneid3.inc.php`, `subdomain_alias.inc.php` |
| `src/hooks/` | Event-specific хуки: `src/hooks/<eventAlias>/<hookName>.php` |
| `src/lang/{English,Russian}/` | Массивы переводов (`main.php`, `users.php`, ...) |
| `src/resources/` | Исходники CSS/JS/иконок проекта (копируются в `public_html/assets`) |
| `public_html/` | Docroot; `assets`, `cache`, `files`, `media`, `vendor` — генерируемые |
| `var/` | `images_cache`, `protected_media`, `SxGeo*.dat` (генерируемые) |
| `tests/unit/`, `tests/support/`, `tests/legacy/` | PHPUnit-тесты, базовый `TestCase`, ещё не мигрированные TAP-скрипты |
| `tests/markup/`, `tests/integration/`, `tests/browser/` | Shell-проверки маркапа, HTTP/DB smoke, Chromium headless |
| `tests/run.sh`, `phpunit.xml.dist` | Единый раннер групп и конфигурация PHPUnit |
| `migration/`, `docker/` | Ручные SQL-миграции, nginx/PHP-образы |
| `github.com/akanyuk/events-telegram-worker` | Внешний репозиторий Go-воркера Telegram: код, README, CI |
| `vendor/akanyuk/nfw/` | Фреймворк: `NFW.php`, `modules/`, `dblayer/`, `controlers/`, `resources/` |

## Development Commands

Первичная установка:

```bash
cp .env.example .env
composer install
composer run-script post-update-cmd   # публикация BS5/иконок/SxGeo; при наличии lock install этот hook не запускает
make up                               # docker compose up --build -d
sh restore_db empty.sql               # схема + демо-данные (admin/admin)
cp config.local.php.example config.local.php
cp debug.php.example debug.php        # опционально
```

`config.local.php` обязателен для локального запуска: базовый конфиг использует драйвер `db.type=mysql`, которому нужен удалённый из PHP 7 ext-mysql; в примере выбран `mysqli`.

Повседневные команды:

```bash
make up
make down
docker compose ps
docker compose logs -f nginx php mysql
docker compose exec php sh
docker compose exec mysql mysql -uroot -proot events
sh restore_db path/to/migration.sql   # ручная миграция (runner'а нет)
docker compose down -v                # УДАЛИТ volume с БД
```

Composer-скрипты выполняются **на хосте** (в PHP-контейнере composer отсутствует) и требуют `wget`, `unzip`, `sed`, `cp`, `rm`.

## Code Conventions & Common Patterns

- **PHP 7.4**, без namespace'ов и strict types. Классы модулей — `snake_case` в нижнем регистре, совпадают с именем файла (`works_media.php` → `class works_media`); классы-хелперы могут быть CamelCase (`apiV2`, `SceneID3`). Свойства — легаси `var`, местами типизированные.
- **Как добавить фичу**: контроллер (если нужен новый URL) → модуль в `src/modules/` → `action<Controler><Action>()` → шаблон `src/templates/<Class>/<controller>/<action>.tpl` → при необходимости `perm` в `admin_top_menu.php` и запись в `permissions`.
- **Модель**: объявляйте поля в `$attributes` с `type`/`desc`/`required`/`maxlength`; не пишите SQL для базового CRUD — используйте `load()`, `save()`, `delete()`, `formatAttributes()`. Сложные выборки — в `getRecords()`.
- **Формы и валидация**: типичный вызов — `$errors = $this->validate();` (проверяет `$this->record` по `$this->attributes`); ошибки также доступны в `$this->errors`. Выводите их рядом с полем. Ошибка уровня модуля — `$this->error($message)`.
- **Выборки возвращают разное**: `works::getRecords()` по умолчанию → `[records, total, filtered]` (при `skip_pagination` — просто массив), `events::getRecords()` / `pages::getRecords()` → массив. Всегда смотрите реализацию конкретного модуля.
- **JSON**: новый код — `NFWX::jsonSuccess($data)` / `NFWX::jsonError(int $errorCode, $req = [], $generalMsg = '')`; legacy `NFW::renderJSON()` оборачивает ответ в `<textarea>`, если запрос не XHR. Оба хелпера завершают запрос через `NFW::stop()` (`exit`).
- **Завершение запроса**: для 404, error-page и JSON используйте `NFW::stop()` (например, `NFW::i()->stop(404)`), а не `exit`; `display()` завершает обычную страницу сам.
- **Шаблоны**: пользовательские данные экранируйте через `htmlspecialchars()`; не добавляйте бизнес-логику в layout; сложные блоки — в партиалы `_*.tpl`; передавайте данные через `assign()` или `renderAction([...], 'action')`.
- **JS**: сборки нет. Легаси-код — jQuery 1.12 + ES5, новый — `const`/`let`, `fetch`, `async/await`; ES-модулей нет, прикладные хелперы глобальные (`gSuccessToast`, `UpdateHeaderUnread`), IIFE встречаются только в вендорных плагинах. AJAX-URL собирайте через `$Module->formatURL('action')` или `NFW::i()->base_path`.
- **CSS**: обычный CSS без препроцессоров; один файл на область, секционные комментарии; тёмная тема — `[data-bs-theme="dark"]`; языковая видимость — `html[lang="ru"] ...`.
- **i18n**: строки — массивы в `src/lang/<Language>/*.php` с ключами-фразами (`'cabinet add work'`); в коде `$lang = NFW::i()->getLang('main')`. Новые строки добавляйте в оба языка.
- **Расширение под событие**: используйте `NFWX::hook($name, $eventAlias, $params)` и файл `src/hooks/<eventAlias>/<name>.php` вместо правки общих шаблонов.
- **Стиль комментариев**: модуль — `/** @desc ... */` перед классом; шаблон — `/** @var array $page */`; в конфигах допустимы русские комментарии. Коммиты — по-английски, короткие, без Conventional Commits; рабочая ветка — `master` (ветки `develop` в репозитории нет), PR — в `master`.
- **Не редактируйте** `public_html/assets`, `public_html/vendor`, `public_html/{cache,files,media}`, `var/{images_cache,protected_media,SxGeo*}` — это генерируемые каталоги (gitignored).
- **Кэш ассетов**: после правки `src/resources/**` удалите соответствующий файл/папку в `public_html/assets` — обычные ресурсы перезаписываются только при разнице mtime > 1 часа, а `copy`-бандлы (`ckeditor`, `dataTables`) — только когда файла ещё нет.
- `current_controler` влияет и на имя action-метода, и на путь шаблона; в `controlers/events.php` его намеренно переключают на `main`, чтобы найти `templates/events/main/*.tpl`.

## Important Files

| Файл | Роль |
|---|---|
| `public_html/index.php` | Bootstrap, константы, `include_paths`, `NFWX::run()` |
| `src/nfw_extended.php` | `NFWX`: настройки из БД, права, JSON-хелперы, `hook()`, `paginate()`, subdomain aliases |
| `vendor/akanyuk/nfw/NFW.php` | Роутинг, `assets()`, `registerResource()`, `renderPage()`, `findTemplatePath()`, i18n |
| `vendor/akanyuk/nfw/modules/base_module.php` | `action()`, `formatURL()`, `renderAction()`, `validate()` |
| `vendor/akanyuk/nfw/modules/active_record.php` | CRUD, метаданные `$attributes` |
| `src/controlers/admin.php` | Диспетчеризация `/admin/<module>?action=` |
| `src/controlers/api.php` | JSON/XML API: SSO, CORS для 53c, `POST /api/stream/live-voting`, `POST /api/stream/admin-access`, `POST /api/telegram/outbox`, публичные выборки |
| `src/helpers/api_cors.inc.php` | CORS-allowlist 53c: матчинг origin, набор заголовков, ответ на `OPTIONS` |
| `src/helpers/request_origin.inc.php` | Безопасный origin для `absolute_path`, когда `site_url` пуст: allowlist Host (`localhost`, `127.0.0.1`, `::1`, `main_domain` и поддомены) |
| `src/helpers/live_voting_stream.inc.php` | Подпись/проверка запросов stream, публичная проекция состояния, санитизация IP/UA |
| `src/helpers/telegram_outbox.inc.php` | Чистые хелперы Telegram: рендер 4 сообщений, чаты, окна, HMAC воркера |
| `src/modules/telegram.php` | Outbox: sync окон, enqueue live-постов, claim/ack, статусы для админки |
| `src/modules/live_voting.php` | Состояние LIVE-голосования в APCu, `PublicState()`, `IsAllowed()` |
| `src/modules/works.php`, `competitions.php`, `events.php`, `vote.php` | Ключевая доменная логика |
| `src/modules/works_media.php` | Release-zip, ZX-конвертация, ID3/DIZ |
| `src/configs/config.php`, `src/configs/admin_top_menu.php` | Конфигурация, меню и права |
| `src/templates/main.tpl`, `admin.tpl` | Layout'ы публички и админки |
| `empty.sql` | Схема + seed (admin/admin, роли `dm-000.base`, `dm-100.admin`) |
| `migration/{latest,archive}.sql` | Ручные миграции (runner'а нет) |
| `docker-compose.yml`, `docker/php/Dockerfile`, `docker/nginx/config/nginx.conf` | Окружение |
| `tests/unit/LiveVotingStreamTest.php` | PHPUnit-тест подписи, TTL и публичной проекции live-voting (`current`, категория) |
| `tests/unit/StreamAdminAccessTest.php` | PHPUnit-тест подписи, TTL и правила «менеджер события или events/manage» |
| `tests/integration/stream_admin_access_api_test.sh` | Smoke `POST /api/stream/admin-access`: отказы, устаревший `ts`, плюс позитивный кейс через `EVENTS_API_TEST_ALIAS`/`UID` (skip без приложения/БД) |
| `tests/integration/live_voting_stream_api_test.sh` | Smoke `POST /api/stream/live-voting` (skip без приложения/БД) |
| `tests/markup/live_voting_admin_markup_test.sh` | Маркап звезды current в админке, `setCurrent`/`clearCurrent`, отсутствие подписи `CURRENT` |
| `tests/markup/live_voting_current_markup_test.sh` | Явный current на публичной странице `/live_voting`: бейдж `CURRENT`, `live_voting_stream_current_work` |
| `tests/unit/TelegramTest.php` | PHPUnit-тест рендера 5 сообщений, чатов, окон, HMAC и expiry |
| `tests/integration/telegram_outbox_api_test.sh` | Smoke `POST /api/telegram/outbox`: 405/403/503, подпись/TTL, pull/ack (skip без секрета/БД) |
| `tests/unit/ApiCorsTest.php` | PHPUnit-тест матчинга origin для 53c, набора CORS-заголовков, отсутствия `*` при credentials |
| `tests/unit/MonitoringTest.php` | PHPUnit-тест админки Monitoring: запросы, фильтры, рендер и удаление видео |
| `tests/unit/RequestOriginTest.php` | PHPUnit-тест `request_origin()`: настроенный `site_url`, allowlist Host, порты, IPv6, fallback |
| `tests/run.sh` | Раннер групп `unit|legacy|markup|integration|browser|all` со сводкой и `EVENTS_TEST_STRICT` |
| `phpunit.xml.dist`, `tests/bootstrap.php`, `tests/support/TestCase.php` | Конфигурация PHPUnit 9.6, bootstrap с `SRC_ROOT`, базовый `TestCase` (`tmpDir`, `rootPath`) |
| `.github/workflows/tests.yml` | CI на PHP 7.4: `tests/run.sh unit legacy markup` |
| `tests/integration/api_cors_http_test.sh` | Smoke CORS `get53c`/`upload53c` и `OPTIONS` (skip без приложения/БД) |
| `tests/unit/SubdomainAliasTest.php` | Тест subdomain aliases |

## Runtime/Tooling Preferences

- **PHP 7.4-fpm** зафиксирован в `docker/php/Dockerfile`; локальный PHP может быть новее (тест проходит и на 8.x), но код пишите совместимо с 7.4. Нужны расширения: `gd`, `zip`, `mbstring`, `iconv`, `json`, `dom`, `simplexml`, `libxml`, `apcu`, `mysqli`/`pdo_mysql`.
- **Composer — только на хосте**; `composer.lock` в `.gitignore`. `post-update-cmd` публикует Bootstrap 5 + тему Cosmo в `public_html/vendor/bootstrap5`, копирует иконки и скачивает SxGeo в `var/`.
- **Порты**: приложение `http://localhost/` и `https://localhost/` (self-signed, может быть просрочен), Adminer `http://localhost:8081` (server `mysql`, `root`/`root`, БД `events`), Maildev `http://localhost:1080` (SMTP `maildev:25`), MySQL `127.0.0.1:3306`, eventslides2 `:84` (каталог в репозиторий не входит).
- **Запись обязательна** для PHP-FPM: `public_html/{assets,cache,files,media}`, `var/images_cache`, `var/protected_media`.
- `live_voting` хранит состояние в **APCu** — без расширения функция не работает.
- `.env`, `config.local.php`, `debug.php`, `vendor/`, `composer.lock` и все сгенерированные каталоги не коммитятся.

## Testing & QA

Единый раннер — `tests/run.sh <group>` (или `make test`, `test-unit`, `test-legacy`, `test-markup`, `test-integration`, `test-browser`, `test-all`). Группы:

- `unit` — PHPUnit 9.6 (`composer install` на хосте, `vendor/bin/phpunit`), тесты в `tests/unit/*Test.php`, классы в глобальном namespace наслед от `Tests\Support\TestCase` (`tmpDir()` с автоочисткой, `rootPath()`, `srcPath()`); фейки `NFW`/`БД`/глобалов — локальные классы в файле теста. `skip` в unit запрещён.
- `legacy` — ещё не мигрированные plain-PHP TAP-скрипты в `tests/legacy/`; после миграции файл переезжает в `tests/unit/<Subject>Test.php`.
- `markup` — shell-проверки шаблонов (`tests/markup/`), переписываются на проверку отрендеренного поведения по мере миграции.
- `integration` — HTTP/DB smoke (`tests/integration/`), требуют стенд (`EVENTS_API_TEST_URL`).
- `browser` — Chromium headless (`tests/browser/`).
- `all` — все группы.

Конвенция завершения: `0` — успех, `77` — skip (тест сам сообщает `skip - причина`), прочее — провал. `EVENTS_TEST_STRICT=1` превращает skip в провал (CI). CI — `.github/workflows/tests.yml` (PHP 7.4, `tests/run.sh unit legacy markup`).

```bash
make test                                          # unit + legacy
make test-markup                                   # markup
vendor/bin/phpunit tests/unit/SubdomainAliasTest.php  # один PHPUnit-класс
bash tests/integration/live_voting_stream_api_test.sh   # endpoint; без БД/события — skip, код 77
EVENTS_API_TEST_URL=http://localhost make test-integration
vendor/bin/phpunit --filter MonitoringTest          # один PHPUnit-класс
docker compose exec -T -w /opt/www php vendor/bin/phpunit      # PHPUnit в контейнере PHP 7.4
php -l path/to/file.php                            # для linter.php применим только этот синтаксис-чек
```

- Новые PHP-тесты — только PHPUnit: `tests/unit/<Subject>Test.php`, `assertSame`, `@dataProvider`, отсутствие вывода (`echo`) и внешнего состояния, временные файлы через `tmpDir()`. Новые shell-тесты — сразу в нужную группу (`markup`/`integration`/`browser`) с кодом `77` для skip.
- `tests/README.md` — инвентарь тестов, статус миграции и приоритеты.
- `linter.php` — не тест и не standalone-раннер, а список вызовов `actionAdmin*`/iframe-хелперов для статического анализа IDE; запускать его бессмысленно (нет bootstrap, многие методы завершаются `stop()`/`exit`).
- Ручная проверка: `/admin` (admin/admin), `http://localhost/api_test` для API, демо-данные из `empty.sql`.
- `empty.sql` синхронизирован с кодом, включая `timeline` (`uid`, `location`); `migration/01.archive.sql` — исторические изменения, `migration/02.telegram.sql` — текущие (Telegram outbox). Синтаксис миграций проверяйте импортом в чистую БД; `02.telegram.sql` идемпотентен, в `01.archive.sql` устранён дублирующий `ADD content_column`.
- Перед завершением правки PHP минимум прогоняйте `php -l` затронутых файлов и `make test` (или релевантную группу `tests/run.sh`); изменения в шаблонах проверяйте в браузере или через `make test-markup`/`make test-browser`, так как покрытия нет.
