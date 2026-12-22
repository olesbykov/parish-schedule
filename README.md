# Parish Schedule

A small website that shows a parish event schedule built from a public iCalendar
(`.ics`) feed.

No database and no login are required to run it: both are optional, and a parish
that only wants the schedule never creates either. The site reads the calendar the
parish already maintains — a public Google Calendar, Nextcloud, Yandex, a file
uploaded by hand — and renders it as a schedule and a month grid. The optional
control panel edits the site settings and every module from a browser.

[Русская версия ниже](#русская-версия).

## Why

Most parish sites carry a schedule page that someone updates by hand. The
schedule already lives in a shared calendar, so the page goes stale the moment
nobody remembers to copy it across.

This engine reads the calendar directly. What a parish edits in Google Calendar
appears on the site within the cache window, and the site itself holds no content
that can be lost, broken by an editor or used to attack it.

## Requirements

- PHP 8.1 or newer with `mbstring`, `json`, `libxml`, `dom`
- [Composer](https://getcomposer.org) to install dependencies
- Apache with `.htaccess` support, or any web server that can route to
  `index.php` and serve `theme/` and `modules/` statically

## Install

```bash
composer install
```

Open `install.php` in a browser. It checks the server, asks for the community
name, language, time zone and the calendar address (or an uploaded `.ics` file),
then writes `config.php` and locks itself.

Delete `install.php` once the site works.

The installer also covers the appearance and the modules: colours, logo or text
brand, and the settings every installed module declares.

A description of how to obtain an `.ics` link from the common calendar services
is in [`docs/calendar-services.md`](docs/calendar-services.md).

## Nginx

`.htaccess` does nothing here, so the same rules are written into the server
block. Everything except `index.php`, `404.php`, `theme/` and `modules/*/style.css`
is either routed to the front controller or refused:

```nginx
root /var/www/parish-schedule;
index index.php;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}

# Internal files and folders are never served as static content.
location ~ ^/(core|lang|docs|vendor|cache|logs)/ { deny all; }
location ~ ^/(README\.md|LICENSE|THIRD-PARTY-NOTICES\.md|composer\.(json|lock)|config\.example\.php)$ { deny all; }
location ~ ^/(config\.php|modules/[^/]+/(module|config|config\.example)\.php)$ { deny all; }
# Uploaded calendar files stay private; images in data/ are public.
location ~ ^/data/.*\.ics$ { deny all; }
location ~ /\.git { deny all; }

location ~ \.php$ {
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
}

error_page 404 /404.php;
```

## How it works

```text
.ics feed ──► Calendar ──► events ──► Schedule ──► theme/schedule.php
                │                                      │
                └── cache/calendar-cache.ics           └── modules (zones, pages)
```

| Path | Role |
|---|---|
| `index.php` | front controller: request → page or 404 |
| `core/bootstrap.php` | autoload, config, language, modules, error handling |
| `core/Config.php` | reads `config.php`, derives theme colours from `THEME_COLORS` |
| `core/ConfigFile.php` | replaces one constant in `config.php`, keeping the rest of the file |
| `core/SiteSettings.php` | the site settings schema the panel draws, and their validation |
| `core/Text.php` | the small text format (headings, lists, quotes, links) used by pages and news |
| `core/Slug.php` | an address segment from a title, Cyrillic included |
| `core/Db.php` | optional database: one lazy connection, table prefix, module migrations |
| `core/Calendar.php` | downloads and caches the `.ics`, expands recurring events |
| `core/Schedule.php` | normalises events, computes the display period, groups by day |
| `core/Modules.php` | loads module manifests, renders zones and pages, owns the cache |
| `core/View.php` | templates from `theme/` and from a module folder |
| `core/Lang.php` | interface strings, a module brings its own dictionary |
| `core/Cache.php` | fragment cache on disk |
| `core/PageCache.php` | whole-page cache: the finished HTML on disk |
| `theme/` | layout, schedule markup, styles, tooltip script |
| `modules/` | optional features, each in its own folder |
| `lang/` | interface strings of the core |

A module folder holds everything the feature needs: manifest, templates, styles,
translations and an example settings file. Removing the folder removes the
feature completely.

The contract, the zones (`below_schedule`, `header.brand`, `nav.header` and
others), the page rule and the caching responsibilities are described in
[`docs/modules.md`](docs/modules.md).

## Configuration

`config.example.php` documents every setting with a comment. Only the values a
parish changes need to be written to `config.php`; everything else keeps its
default from `core/Config.php`.

The settings a parish usually touches:

- `CALENDAR_NAME`, `LANGUAGE`, `TIMEZONE`, `CALENDAR_URL` or `CALENDAR_FILE`
- `MONTHS_TO_SHOW`, `SHOW_EMPTY_MONTHS`, `WEEK_START`
- `THEME_COLORS` — nine colours; shades used by chips and dividers are derived
  from `primary` and `secondary`, and the text on top of `primary` follows the
  contrast
- `HERO_MIN_HEIGHT` — height of the first screen as a percentage of the
  viewport, from 65 to 100 (100 by default); the value reaches the theme as the
  `--hero-min-height` CSS variable
- `BRAND_MODE` (`text`, `logo`, `both`) and `BRAND_LOGO` — a path from the site
  root or a full `https://…` address. The installer can also store an uploaded
  PNG, JPEG or WebP in `data/`, which is the one folder it keeps open to the web;
  `cache/` is closed, so an image there never loads. SVG is accepted by path or
  address only: as an upload it could carry a script
- `BRAND_FAVICON` — the site icon: a path from the site root or a full
  `https://…` address. Empty takes `BRAND_LOGO`; with no logo either the engine
  draws a rounded square SVG in the heading colour with the first letter of the
  site name. Ready files in `FAVICON_DIR` take precedence over this setting
- `FONTS_URL` — leave empty to use the system fonts
- `FAVICON_DIR` — folder with ready-made icons; a `<link>` tag appears only for
  files that exist. The names are fixed: `favicon.ico`, `favicon-96x96.png`,
  `favicon-256x256.png`, `apple-touch-icon.png`. The installer can upload all
  four, and the mobile address bar takes the page background colour
- `EVENT_LOOKBACK_DAYS` — how far back an event page looks for its event
  (14 days by default), so a link from a post opens after the event too

## Event pages

Every event has its own address, `/?e=<id>`, where the id is a short hash of the
event UID and its start time. The page shows the exact time, the place, the full
description and a button to the original source. A button in a social post points
here, because the schedule list carries only the title: without this page the
reader lands on the home screen and finds no details.

All addresses in the theme are built from the site root (`Request::root()`), not
relative to the current address. A page opened at a deep address — a mistyped
`/data/feed.xml`, for instance — therefore still finds `theme/style.css` and the
logo; a relative `href` would be looked up inside `/data/`.

## Caching

The feed is checked once per `CACHE_LIFETIME`, but the downloaded copy is
rewritten only when its contents actually change. Its modification time is part
of every fragment cache key, so an unchanged feed rebuilds nothing: the page is
not regenerated every five minutes for no reason. The check stamp lives in
`cache/calendar.checked`, separately from `cache/calendar.ics`.

The finished page is cached as a whole — the list view, the calendar view and
every module page — in `cache/pages/`. A hit costs one file read instead of
parsing the feed, expanding repeats and rendering several hundred events: about
150 ms becomes about 2 ms on a modest server.

Invalidation needs no cron and no manual clearing, because the key carries every
input: engine version, view, selected categories, module slug, language, the
date, and the newest modification time among the config, the feed, the core, the
theme, the language files and the modules. A changed feed or an edited template
produces a different key, so the fresh page is built at once — not after the
lifetime expires.

`PAGE_CACHE_TTL` (900 seconds by default) limits only what the key cannot see:
the current time, which moves the featured event and the "today" mark on the
grid. Set it to `0` to turn the page cache off; the site keeps working, only
slower.

A page is cached with an `ETag` equal to its cache key, so a returning visitor
gets an empty `304` instead of the whole document. A page rendered while the
feed could not be read is never cached — otherwise the error message would stick
for the whole lifetime.

## Modules

The donations module ships with the engine as a reference implementation of the
contract. It demonstrates two roles at once — a block below the schedule and its
own page at `?p=donations` — and switches itself off when no donation ways are
configured.

Posting is four modules on the same contract, and the split is deliberate: the
text and the network change independently.

| Module | Role |
|---|---|
| `posting` | decides **what** and **when** to publish: reminders, a weekly digest, templates, buttons |
| `social-telegram` | delivers a ready message to a channel and a parish chat |
| `social-vk` | publishes the same message on a community wall and in the community chat; a community key posts text to the wall and pictures into the chat, because VK silently drops a wall attachment it cannot serve. **Pictures on VK are still unreliable:** check the community itself, not only the panel report |
| `social-rss` | writes the schedule as a feed for services that import one (VK among them) |
| `contacts` | address, phone, mail, map and social links in the footer (`footer.top`); an empty field falls back to the `CONTACT_*` constants, so an existing site needs no migration |
| `clergy` | the people of the parish under the schedule (`below_schedule`): name, role, photo, a note and an optional contact link |
| `rector-word` | a short greeting above the schedule (`above_schedule`): heading, paragraphs, signature and an optional photo; an empty text hides the block entirely |
| `pages` | any address the parish invents (`?p=<slug>`), kept in the database and edited in the panel; `*` answers only for addresses no other module owns |
| `news` | dated announcements with their own addresses: the list at `?p=news`, one item at `?p=news/<slug>`, a panel tab, three newest under the schedule and a menu item that appears once there is something to show; an edit is visible at once because the data stamp enters the cache key |

Reminders go out through `cron.php`, never during a page view; the HTTP form of
that address is closed with `CRON_KEY`. Setup, templates, buttons, error codes
and the VK path are described in [`docs/posting.md`](docs/posting.md).

### Control panel

The optional `admin` module configures every module from a browser at `?p=admin`,
without editing files by hand. It reads the settings schema each manifest already
declares, so a new module gets a working form without a line of panel code, and the
panel cannot drift from what the installer asks. It also previews a message built by
the real posting code, sends one test post and runs the publication job on demand.

The same panel owns the site settings themselves — time zone, interface language,
the first day of the week, how many months the grid shows and whether empty months
are skipped. The calendar can be replaced there too: paste the `.ics` address or
upload the exported file. The panel does not know those constants: the core describes
the fields and writes `config.php` itself, so a new engine setting needs no panel
change. Writing is in place — one constant is replaced, and colours, contacts and
icons already in the file stay untouched.

Sign-in, field types, message styling, rich Telegram messages and the VK application
walkthrough are in [`docs/admin.md`](docs/admin.md).

## Contacts and the 404 page

Both are config, not code. `CONTACT_ADDRESS`, `CONTACT_PHONE`, `CONTACT_EMAIL`,
`MAP_EMBED_URL`, `MAP_LINK_URL` and `SOCIAL_LINKS` fill the footer and the
"How to get there" block on an event page; unset values are simply not printed.
The map accepts an `https` embed address only, and an address without one still
gets a plain "open on the map" search link.

The 404 page is deliberately bare: the name, a centred `404` and a button back
home. `NOTFOUND_SHOW_MENU` and `NOTFOUND_SHOW_COPYRIGHT` bring the menu and the
footer back when a parish wants them.

## Security

A parish that runs only the schedule has no login and no database, so there is
nothing to steal and no stored content to inject. Everything is optional and closed
by default: the panel is a module that can be removed, and the database layer stays
idle while `DB_DSN` is empty. When the panel is installed, the password is stored as
a hash and every action needs a session token. The surfaces that are always present
are the request parameters, the calendar data and the site settings form, all of
which are filtered:

- `view` and `type[]` are matched against a fixed list
- calendar links are checked for `http`/`https` before they reach `href`
- the calendar source is one of two: an `http(s)` address or a file inside the site
  (a path with `..` or a drive letter is refused), and an uploaded `.ics` is accepted
  by its `BEGIN:VCALENDAR` line, not by its extension
- site settings are validated per field, and `config.php` is written through a
  syntax check, a backup and a rename — a broken config never goes live
- every value printed into the markup is escaped
- `cache/`, `logs/`, `config.php` and `docs/` are closed in `.htaccess`
- module output is caught per zone: a broken module logs the error and renders
  nothing instead of breaking the page

## License

MIT — see [`LICENSE`](LICENSE). Dependencies are BSD-3-Clause, which is
compatible; see [`THIRD-PARTY-NOTICES.md`](THIRD-PARTY-NOTICES.md).

---

## Русская версия

Сайт расписания общины, собранный из публичного календаря iCalendar (`.ics`).
База данных и вход не нужны: и то, и другое необязательно, и приход, которому
нужно только расписание, не создаёт ни того, ни другого. Необязательная панель
управления правит настройки сайта и все модули из браузера.

### Установка

```bash
composer install
```

Откройте `install.php` в браузере: он проверит сервер, спросит название
общины, язык, часовой пояс и адрес календаря (или загруженный `.ics`), запишет
`config.php` и заблокирует себя. После настройки удалите `install.php`.

Установщик же настраивает оформление и модули: цвета, логотип или название,
а также поля, которые объявил каждый подключённый модуль.

### Настройка

Полный список с пояснениями — в `config.example.php`. В `config.php` пишутся
только те значения, которые отличаются от умолчаний. Цвета задаются в
`THEME_COLORS`: оттенки для плашек и разделителей вычисляются из `primary` и
`secondary`, а цвет текста поверх `primary` подбирается по контрасту. Высота
первого экрана задаётся в `HERO_MIN_HEIGHT` — целое число процентов от высоты
окна от 65 до 100 (по умолчанию 100) — и приходит в тему переменной
`--hero-min-height`.

База данных необязательна: расписание, донаты и публикация работают на файлах.
Она нужна модулям, у которых данные растут, — например «Страницам». Пустой
`DB_DSN` означает «базы нет»: сайт работает как обычно, а такой модуль честно
выключается вместо ошибки на странице. На общем хостинге база обычно доступна
только с `localhost`; префикс таблиц `DB_PREFIX` позволяет держать несколько
копий движка в одной базе.

Значки сайта кладутся в `FAVICON_DIR` (по умолчанию `data/favicon/`) под
фиксированными именами: `favicon.ico`, `favicon-96x96.png`,
`favicon-256x256.png`, `apple-touch-icon.png`. Тег выводится только для
существующего файла, поэтому папка может быть заполнена частично; установщик
умеет загрузить все четыре. Цвет адресной строки мобильного браузера берётся
из цвета фона.

### Страница события

У каждого события свой адрес — `/?e=<id>`, где `id` это короткий хеш от UID
события и времени его начала. На странице точное время, место, полное описание
и кнопка на первоисточник. Кнопка в публикации соцсети ведёт именно сюда: в
списке расписания есть только название, и без этой страницы читатель попадал на
главную, где подробностей нет.

Все адреса в теме строятся от корня сайта (`Request::root()`), а не относительно
текущего адреса. Поэтому страница, открытая по глубокому адресу — например по
опечатке в `/data/feed.xml`, — всё равно находит `theme/style.css` и логотип:
относительный `href` искался бы внутри `/data/`.

Ссылка из публикации должна открываться и после события, поэтому страница ищет
его в окне `EVENT_LOOKBACK_DAYS` (по умолчанию 14 дней), а не в двух часах,
которые показывает расписание.

### Кеш

Источник проверяется раз в `CACHE_LIFETIME`, но скачанная копия перезаписывается
только при реальном изменении содержимого. Время изменения файла входит в ключ
кеша каждого фрагмента, поэтому неизменный календарь ничего не пересобирает и
страница не обновляется каждые пять минут впустую. Метка последней проверки
лежит отдельно, в `cache/calendar.checked`.

Готовая страница кешируется целиком — список, календарь и каждая страница
модуля — в `cache/pages/`. Попадание стоит одного чтения файла вместо разбора
потока, раскрытия повторов и рендера нескольких сотен событий: 150 мс
превращаются в 2 мс на скромном сервере.

Инвалидация не требует ни cron, ни ручной чистки: ключ содержит все входные
данные — версию движка, вид, выбранные категории, адрес модуля, язык, дату и
самое свежее время правки среди конфига, потока, ядра, темы, файлов перевода и
модулей. Изменившийся календарь или правка шаблона дают другой ключ, и страница
собирается заново сразу, не дожидаясь истечения срока.

`PAGE_CACHE_TTL` (900 секунд по умолчанию) ограничивает только то, чего ключ не
видит, — текущее время, от которого зависят главный блок и отметка «сегодня» в
сетке. Значение `0` выключает кеш страниц: сайт работает как раньше, просто
дороже для сервера.

Страница отдаётся с `ETag`, равным ключу кеша, поэтому вернувшийся посетитель
получает пустой `304` вместо всего документа. Страница, собранная при
недоступном источнике, не кешируется никогда — иначе сообщение об ошибке
залипло бы на весь срок жизни.

### Модули

Модуль — это папка: манифест, шаблоны, стили, переводы и пример настроек.
Удаление папки удаляет функцию целиком. Контракт, зоны подключения и правила
кеширования описаны в `docs/modules.md`.

Постинг собран из трёх модулей, и разделение намеренное: текст и сеть меняются
независимо.

| Модуль | Задача |
|---|---|
| `posting` | решает, **что** и **когда** публиковать: напоминания, недельная рассылка, шаблоны, кнопки |
| `social-telegram` | доставляет готовое сообщение в канал и в приходской чат |
| `social-vk` | публикует то же сообщение на стене сообщества и в его беседе; ключ сообщества умеет текст на стену и картинки в беседу, а картинку к стене прикрепить не может — ВК молча выбрасывает вложение. **С картинками в ВК пока возможны проблемы:** проверяйте само сообщество, а не только отчёт панели |
| `social-rss` | пишет расписание лентой для сервисов, которые её импортируют (в том числе ВКонтакте) |
| `contacts` | адрес, телефон, почта, карта и соцсети в подвале (`footer.top`); пустое поле берёт значение из констант `CONTACT_*`, поэтому существующему сайту миграция не нужна |
| `clergy` | люди прихода под расписанием (`below_schedule`): имя, сан или должность, фотография, примечание и необязательная ссылка для связи |
| `rector-word` | короткое приветствие над расписанием (`above_schedule`): заголовок, абзацы, подпись и необязательная фотография; пустой текст скрывает блок целиком |
| `pages` | любой адрес, который придумает приход (`?p=<slug>`), хранится в базе и правится в панели; `*` отвечает только за адреса, которых нет у других модулей |
| `news` | объявления с датой и своими адресами: список `?p=news`, новость `?p=news/<slug>`, вкладка в панели, три свежие под расписанием и пункт меню, который появляется, когда есть что показать; правка видна сразу, потому что отпечаток данных входит в ключ кеша |
| `theme-colors` | цвета сайта и высота первого экрана без правки темы: наборы палитр (`warm` — схема tt.stannamsk.ru, `churchy`, `orthodox`, `catholic`), свои цвета и `hero_height` от 65 до 100; по умолчанию ничего не меняет, выводит CSS-переменные в зоне `head.assets` |

Готовые примеры календарей на 15 лет и оформления сайтов разных традиций (лютеранской, католической, православной) — в [`examples/README.md`](examples/README.md).

Напоминания уходят через `cron.php`, а не во время просмотра страницы; адрес по
HTTP закрыт ключом `CRON_KEY`. Настройка, шаблоны, кнопки, коды ошибок и путь
через ВК описаны в [`docs/posting.md`](docs/posting.md).

Кнопки разделены по типу поста: под напоминанием — `Схема прохода` и свои кнопки,
под рассылкой — `Ссылка на календарь` и свои кнопки. Так «как добраться» не
появляется под недельным расписанием, а «пожертвовать» — под напоминанием об
одной встрече.

Оформленное сообщение (Rich Messages, Bot API 10.1+) держит 32 768 символов против
4 096 у обычного — измерено на двух ботах, с Premium у владельца и без, разницы
между ними нет. Картинка в оформленном сообщении ставится блоком `<photo>` внутри
текста; `<img>` тот же API отвергает.

Список модулей — готовых и задуманных — в [`docs/plugins.md`](docs/plugins.md).

### Панель управления

Необязательный модуль `admin` настраивает все модули из браузера по адресу
`?p=admin`, без правки файлов руками. Форма строится по схеме, которую модуль уже
объявляет установщику, поэтому новый модуль получает рабочую форму без единой
строки кода панели, а панель не может разойтись с установщиком. Там же —
предпросмотр сообщения, собранного настоящим кодом постинга, отправка пробного
поста и запуск публикации по кнопке.

В той же панели — настройки самого сайта: часовой пояс, язык интерфейса, первый
день недели, сколько месяцев показывает сетка и пропускать ли пустые. Там же
меняется источник календаря: можно вставить адрес `.ics` или загрузить выгруженный
файл. Панель не знает этих констант: поля описывает ядро, оно же и пишет
`config.php`. Запись точечная — заменяется одна строка, а цвета, контакты и
значки, уже лежащие в файле, остаются как были.

Вход, типы полей, оформление сообщений, rich-сообщения Telegram и пошаговая
настройка приложения ВКонтакте — в [`docs/admin.md`](docs/admin.md).

### Контакты и страница 404

И то, и другое — конфиг, а не код. `CONTACT_ADDRESS`, `CONTACT_PHONE`,
`CONTACT_EMAIL`, `MAP_EMBED_URL`, `MAP_LINK_URL` и `SOCIAL_LINKS` заполняют
подвал и блок «Как добраться» на странице события; незаданное просто не
выводится. Карта принимает только адрес вставки по `https`, а без него адрес
всё равно получает обычную ссылку «открыть на карте».

Страница 404 намеренно минимальна: название, «404» по центру и кнопка на
главную. `NOTFOUND_SHOW_MENU` и `NOTFOUND_SHOW_COPYRIGHT` возвращают меню и
подвал, если приходу они нужны.

### Лицензия

MIT, см. `LICENSE`. Зависимости под BSD-3-Clause, что совместимо; подробности —
в `THIRD-PARTY-NOTICES.md`.
