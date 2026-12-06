# Постинг в соцсети · Posting to social networks

Как приход публикует напоминания о событиях в Telegram и как отдать расписание
во ВКонтакте через RSS. Всё настраивается в конфигах: админки нет, базы данных
нет, ломать нечего.

How a parish posts event reminders to Telegram and hands the schedule to VK
through RSS. Everything is set in config files: no admin panel, no database,
nothing to break.

---

## 1. Из чего это состоит · How it is put together

Постинг разделён на две части, и это не формальность: текст и сеть меняются
независимо.

Posting is split in two, and that is not a formality: the text and the network
change independently.

| Модуль | Что делает | Папка |
|---|---|---|
| `posting` | решает, **что** и **когда** публиковать: напоминания, дайджест, шаблоны | `modules/posting/` |
| `social-telegram` | **доставляет** готовый текст в канал и чат | `modules/social-telegram/` |
| `social-rss` | пишет расписание **файлом** ленты для импорта | `modules/social-rss/` |

Из этого следуют два полезных свойства:

- нет настроенного канала — постинг просто ничего не отправляет и пишет об этом;
- текст правится в настройках постинга, а не в коде сети; сеть можно добавить
  позже, тексты уже будут готовы.

Two useful consequences:

- with no configured channel posting sends nothing and says so;
- the text lives in the posting settings, not in the network code; a network can
  be added later and the texts are ready.

### Как запускается · How it runs

Публикация не происходит во время просмотра сайта. Пост, который должен уйти в
09:00, не может зависеть от того, что кто-то откроет страницу в 09:00, а
посетитель не должен ждать сеть соцсети.

Publishing never happens during a page view. A post due at 09:00 cannot depend
on somebody opening the page at 09:00, and a visitor must not wait for a social
network.

Работу делает `cron.php` — отдельная точка входа. Способы вызова и настройка
расписания — в разделе 5.

The work is done by `cron.php`, a separate entry point. How to call it and how
to schedule it — section 5.

---

## 2. Telegram: бот, канал, чат · Bot, channel, chat

### Шаг 1. Создать бота и получить токен · Create a bot and get its token

1. Открыть `@BotFather` в Telegram.
2. `/newbot`, задать имя и адрес бота (должен заканчиваться на `bot`).
3. BotFather выдаст токен вида `1234567890:AA...` — это пароль от бота.

Токен даёт полный доступ к боту. Не публикуйте его, не храните в git (файлы
`config.php` уже в `.gitignore`) и не пересылайте в переписке.

The token gives full control of the bot. Do not publish it, do not keep it in
git (`config.php` files are already ignored) and do not paste it into chats.

### Шаг 2. Добавить бота в канал · Add the bot to the channel

1. Канал → «Управление» → «Администраторы» → «Добавить администратора».
2. Найти бота по адресу.
3. Права: достаточно «Публикация сообщений». Остальное не нужно.

Без прав администратора бот получит ошибку `403 Forbidden: bot is not a member
of the channel chat` — это самая частая причина «не публикуется».

Without admin rights the bot gets `403 Forbidden: bot is not a member of the
channel chat` — the most common reason for "nothing is published".

### Шаг 3. Узнать идентификатор канала · Find the channel id

Два варианта, оба рабочие:

**Публичный канал** — достаточно адреса: `@parish_channel`. Ничего узнавать не
нужно.

**Закрытый канал или чат** — нужен числовой id вида `-1001234567890`. Самый
простой способ:

1. Отправить в канал (или в чат) любое сообщение.
2. Открыть в браузере
   `https://api.telegram.org/bot<ТОКЕН>/getUpdates`
3. Найти `"chat":{"id":-1001234567890,...}`.

Идентификатор начинается с минуса. Для канала это обычно `-100…`, для группы
тоже минус. Плюс в начале потерять нельзя: без него Telegram ответит
`chat not found`.

The id starts with a minus. A channel usually gets `-100…`; a group is negative
too. Dropping the minus gives `chat not found`.

**Если `getUpdates` пуст.** Значит либо бот не получал сообщений, либо у него
установлен webhook — при webhook Telegram отдаёт обновления туда, а не в
`getUpdates`. Проверить: `https://api.telegram.org/bot<ТОКЕН>/getWebhookInfo`.
Пустой `"url"` — webhook нет. Если поле занято чужим адресом, `getUpdates` будет
пустым всегда, а в ответе видно и причину (`last_error_message`).

**Чат-супергруппа.** У чата id тоже `-100…`, но веб-версия Telegram в адресной
строке показывает только внутреннюю часть, без префикса `100`. Например, на
экране видно `-5643749524`, а настоящий id — `-1005643749524`. Если взять число
из адресной строки, Telegram ответит `chat not found`. Настоящий id всегда берут
из `getUpdates` (поле `chat.id`) или из `getChat`.

**Бот должен быть в чате.** Перед чтением id добавьте бота в чат участником —
без этого `getChat` и отправка отвечают `chat not found`, даже если id верный.

**If `getUpdates` is empty.** Either the bot has received nothing, or it has a
webhook set: with a webhook Telegram delivers updates there and not to
`getUpdates`. Check `https://api.telegram.org/bot<TOKEN>/getWebhookInfo`. An empty
`"url"` means no webhook. If the field holds a foreign address, `getUpdates` stays
empty forever, and `last_error_message` shows why.

**A supergroup chat.** Its id is `-100…` as well, but the Telegram web version
shows only the inner part in the address bar, without the `100` prefix. The screen
may show `-5643749524` while the real id is `-1005643749524`. Taking the number
from the address bar gives `chat not found`. The real id always comes from
`getUpdates` (the `chat.id` field) or from `getChat`.

**The bot must be in the chat.** Add the bot as a member before reading the id —
otherwise both `getChat` and sending answer `chat not found`, even with the right
id.

### Шаг 4. Зачем нужны два получателя · Why two destinations

В настройках Telegram есть **канал** и **приходской чат**. Это разные адреса
для разных аудиторий, и это осознанное решение:

- канал читают извне — там анонсы и напоминания;
- чат — место, где община уже общается; туда идут короткие напоминания.

The Telegram settings hold a **channel** and a **parish chat**. They are
different addresses for different audiences on purpose:

- the channel is read from outside — announcements and reminders go there;
- the chat is where the community already talks — short reminders fit it.

Каждому можно задать свои автозамены: в календаре написано «Ответственная —
Мария Лютина», в канале нужно «По вопросам участия: @maria», в чате — вообще без
этой строки.

Each can have its own replacements: the calendar says "Coordinator — Maria", the
channel needs "Contact @maria", the chat needs the line removed.

**Чат работает так же, как канал.** Проверено на живом чате (супергруппа):
обычный текст, оформленное сообщение с заголовком и абзацами, картинка файлом
(`sendPhoto`), картинка внутри оформленного сообщения и кнопка — всё доходит.
Разницы в поведении между каналом и чатом нет: канал выбирает получателя по цели
сообщения, а остальное делает один и тот же код.

**A chat behaves exactly like a channel.** Checked on a live chat (a supergroup):
plain text, a rich message with a heading and paragraphs, a picture sent as a file
(`sendPhoto`), a picture inside a rich message and a button — all arrive. There is
no difference between a channel and a chat: the channel picks the recipient by the
message target, and the same code does the rest.

---

## 3. Настройки Telegram · Telegram settings

Файл: `modules/social-telegram/config.php` (образец — `config.example.php` в
той же папке, если он есть; иначе поля видны в установщике).

| Поле | Что означает |
|---|---|
| `token` | токен от BotFather |
| `channel` | `@адрес` или `-100…` |
| `chat` | необязательно: id чата или супергруппы (`-100…`), куда идут сообщения с целью `chat` |
| `rich` | отправлять оформленные сообщения: заголовок и абзацы вместо простыни текста |
| `parse_mode` | `HTML`, `Markdown` или пусто (простой текст) |
| `disable_notification` | публиковать без звука |
| `replace` | список автозамен «что → на что», применяется к тексту |

**Автозамены** — простой поиск и замена, без регулярных выражений. Порядок в
списке сохраняется: если одна замена создаёт текст для другой, ставьте их в
нужном порядке.

**Replacements** are plain search and replace, no regular expressions. The order
is kept: if one replacement produces text for another, list them in order.

Пример:

```php
'replace' => [
    ['from' => 'Ответственная — Мария Лютина', 'to' => 'По вопросам участия: @maria_lt'],
    ['from' => 'Дом у северо-восточных ворот', 'to' => 'Дом у северо-восточных ворот (Наличная, 1с1А)'],
],
```

Если `parse_mode` = `HTML`, экранирование делается автоматически: угловые
скобки из календаря не сломают разметку и не превратятся в теги.

With `parse_mode` = `HTML` escaping is automatic: angle brackets from the feed
cannot break the markup or turn into tags.

---

## 4. Настройки постинга · Posting settings

Файл: `modules/posting/config.php`.

### 4.1 Напоминания · Reminders

Список «за сколько часов» и «куда». Пустой список — напоминаний нет.

A list of "how many hours before" and "where". An empty list means no reminders.

```php
'reminders' => [
    ['hours' => 24, 'target' => 'channel'],   // за сутки в канал
    ['hours' => 3,  'target' => 'both'],      // за три часа в канал и в чат
],
```

Правила, которые стоит знать:

- **Каждое напоминание отправляется один раз.** Журнал отправленного лежит в
  `modules/posting/state.json` (`state_file`). Журнал лежит в папке модуля, а не
  в общей `data/`: удалили модуль — унесли и его данные. Удалили журнал —
  напоминания за сегодняшние события уйдут повторно.
- **Три неудачные попытки — и напоминание закрывается.** Иначе сломанный канал
  получал бы попытку каждые несколько минут. Причина неудачи видна в отчёте
  `cron.php`.
- **Просроченное не публикуется.** Если до начала меньше `min_lead_minutes`,
  напоминание пропускается: «за сутки» за двадцать минут до начала — это
  вчерашняя новость.

Rules worth knowing:

- **Each reminder is sent once.** The journal lives in
  `modules/posting/state.json` (`state_file`) — inside the module folder rather
  than the shared `data/`, so removing the module takes its data with it. Delete
  it and reminders for today go out again.
- **Three failed attempts close a reminder.** Otherwise a broken channel would
  be retried every few minutes. The reason appears in the `cron.php` report.
- **Overdue is skipped.** With less than `min_lead_minutes` left the reminder is
  dropped: "one day ahead" twenty minutes before the start is yesterday's news.

### 4.2 Рассылка расписания · Schedule digest

Один пост в неделю: что будет в ближайшие дни.

One post a week: what is coming in the next days.

| Поле | Значение |
|---|---|
| `digest_enabled` | включить рассылку |
| `digest_weekday` | день недели, `1` — понедельник |
| `digest_hour` | час по часовому поясу сайта, `0`–`23` |
| `digest_days` | на сколько дней вперёд |
| `digest_title` | заголовок, пусто — «Расписание на N дней» |
| `digest_target` | `channel`, `chat` или `both` |

Рассылка уходит один раз в выбранный день и час. Если cron запускается раз в
пятнадцать минут, пост выйдет в первом же запуске после указанного часа.

The digest goes out once on the chosen day and hour. With a fifteen-minute cron
it is published in the first run after that hour.

### 4.3 Шаблоны · Templates

Два текста, оба необязательные: без них работают встроенные.

Two texts, both optional: built-in defaults are used without them.

**`template_reminder`** — напоминание. Метки:

| Метка | Что подставляет |
|---|---|
| `{title}` | название события |
| `{date}` | дата полностью |
| `{time}` | время, с датой окончания у многодневных |
| `{place}` | место из календаря |
| `{description}` | описание, обрезанное по `description_limit` |
| `{hours}` | за сколько часов напоминание |
| `{site}` | адрес сайта |

**`template_digest`** — рассылка. Метки: `{title}`, `{items}`, `{site}`.

Пример напоминания в духе прихода:

```text
{title}
{date}, {time}
{place}

{description}

Подробности и вся афиша: {site}
```

Пустая строка в шаблоне сохраняется: абзацы не склеиваются. Метка, оставшаяся
пустой на своей строке, убирает строку целиком, поэтому пропущенное место или
описание не добавляют лишнего просвета.

Между днями рассылки на неделю — **две пустые строки**. Проверено на живом API:
Telegram выбрасывает пустой `<p></p>` и почти не даёт просвета между соседними
абзацами, а каждый `<br>` превращается ровно в один перевод строки внутри блока.
Поэтому в оформленном сообщении тело идёт одним абзацем с явными `<br>`, и
пустые строки из текста доходят до канала без изменений.

Blank lines in a template survive: paragraphs are not glued together. A
placeholder left empty on its own line removes that line entirely, so a missing
venue or description adds no extra gap.

Between the days of a weekly digest there are **two blank lines**. Verified
against the live API: Telegram drops an empty `<p></p>`, neighbouring paragraphs
arrive with almost no gap, and every `<br>` becomes exactly one line break inside
the block. So a rich message carries its body as one paragraph with explicit
`<br>`s, and the blank lines of the text reach the channel unchanged.

### 4.4 Картинка и афиша · Picture and poster

Картинка к посту задаётся настройкой `Общая афиша` (путь к файлу или адрес
http/https) либо файлом в папке афиш по событиям.

A picture comes from the "Shared poster" setting (a file path or an http/https
address) or from a file in the per-event poster folder.

Оформленное сообщение умеет нести картинку внутри текста: блок даёт только
**самозакрывающийся** `<img src="…"/>`, а `<img>` без слеша API выбрасывает и
`<photo>URL</photo>` превращает в обычную ссылку. Движок ставит картинку под
заголовком, чтобы она не вытеснила название события из первых строк канала.

A rich message can carry a picture inside the text: only a **self-closed**
`<img src="…"/>` produces a media block, while `<img>` without the slash is
dropped and `<photo>URL</photo>` becomes a plain link. The engine puts the picture
under the heading so it does not push the event name out of the first lines.

Но скачивание по адресу на практике не работает вовсе: на исправном файле,
который браузер и `curl` открывают, Telegram отвечает
`RICH_MESSAGE_PHOTO_NO_MEDIA_FOUND`. Замерено на файлах от 114 КБ до 3 МБ, PNG и
JPEG, с латинскими именами и с кириллицей — отказ во всех случаях, связи с
размером и форматом нет.

Причина видна по журналу доступа: запросов от Telegram в `access.log` нет совсем —
он не обращается к сайту. Единственный адрес, который проходит, — картинка,
загруженная когда-то раньше: её Telegram отдаёт из своего кэша, а тот же файл под
новым адресом (`?v=1`) снова получает отказ. Проверялось при доступном IPv4 и
IPv6, сервер отвечает 200 и на `User-Agent` Telegram, и на обычный.

Fetching by address does not work at all in practice: on a good file a browser and
`curl` open, Telegram answers `RICH_MESSAGE_PHOTO_NO_MEDIA_FOUND`. Measured on
files from 114 KB to 3 MB, PNG and JPEG, Latin and Cyrillic names — a refusal in
every case, with no relation to size or format.

The access log shows why: there are no requests from Telegram at all — it never
contacts the site. The only address that passes is a picture fetched earlier:
Telegram serves it from its own cache, while the same file under a new address
(`?v=1`) is refused again. Checked with IPv4 and IPv6 reachable, the server
answering 200 to both the Telegram user agent and a normal one.

Поэтому при любой ошибке оформленного сообщения с картинкой движок отправляет
её файлом вместе с запросом (`sendPhoto`, multipart): картинка доходит всегда,
подпись ограничена 1024 символами. В отчёте остаётся «rich failed …, sent as
photo», и пост не теряется.

So on any failure of a rich message with a picture the engine sends it as an
upload in the same request (`sendPhoto`, multipart): the picture always arrives,
and the caption is capped at 1024 characters. The report keeps "rich failed …,
sent as photo", and no post is lost.

Локальный файл с кириллицей или пробелами в имени копируется под ASCII-именем
(по содержимому) — это снимает одну из возможных причин отказа, но не главную:
отказ приходит и на чисто латинский адрес.

Попытка оформленного сообщения с картинкой всё равно делается: одна лишняя
ошибка в отчёте дешевле, чем потерянное оформление, если доставка по адресу
когда-нибудь заработает. Сейчас результат всегда один — «sent as photo».

A local file whose name has Cyrillic or spaces is copied under an ASCII name
(derived from the content) — that removes one possible cause of the refusal, but
not the main one: a purely Latin address is refused as well.

The rich attempt with a picture is still made: one extra error in the report is
cheaper than losing the layout should fetching by address ever work. Today the
outcome is always the same — "sent as photo".

#### Несколько картинок · Several pictures

Пост несёт **список** картинок, а не одну. Порядок в списке — это порядок
публикации: первая картинка несёт подпись, остальные идут следом.

A post carries a **list** of pictures rather than one. The order in the list is
the publishing order: the first picture carries the caption, the rest follow it.

В панели список выглядит сеткой превью, и с ним можно делать всё, что нужно до
отправки:

| Что | Как |
|---|---|
| Понять, что уйдёт | превью каждой картинки, первая помечена плашкой |
| Поменять порядок | стрелки ↑ ↓ |
| Убрать лишнюю | × — загруженный файл стирается с диска |
| Добавить с телефона или компьютера | выбор файла запускает загрузку **сразу**, спиннер показывает, что запрос пошёл |
| Добавить путём или адресом | файл внутри сайта или `http(s)`-адрес |
| Увидеть предел | счётчик `N / 10` |

In the panel the list is a grid of previews, and everything needed before a send
can be done right there:

| What | How |
|---|---|
| See what will go out | a preview of every picture, the first one marked |
| Change the order | the ↑ ↓ arrows |
| Drop a picture | × — an uploaded file is deleted from disk |
| Add from a phone or a computer | choosing a file starts the upload **at once**, a spinner shows the request is running |
| Add by path or address | a file inside the site, or an `http(s)` address |
| See the limit | the `N / 10` counter |

**Telegram.** Одно фото уходит `sendPhoto` с подписью и кнопками. Две картинки и
больше — **один альбом** `sendMediaGroup`, подпись на первой.

Альбом не принимает кнопок: `sendMediaGroup` молча игнорирует `reply_markup`
(ответ `ok`, кнопок нет), и добавить их потом через `editMessageReplyMarkup`
нельзя — проверено запросами к живому API. Раньше из-за этого первое фото уходило
отдельным сообщением с кнопками, а остальные альбомом, и при двух картинках
выходило два поста там, где владелец ждал один альбом.

Теперь картинки остаются вместе, а кнопки уходят коротким сообщением «Ссылки»
сразу после (`telegram.links`). Если альбом всё же отклонят, работает откат:
первое фото с подписью и кнопками, остальные следом — пост не теряет ни
картинок, ни кнопок.

**Telegram.** One photo goes as `sendPhoto` with the caption and the buttons. Two
pictures or more become **one album** (`sendMediaGroup`), the caption on the
first.

An album takes no buttons: `sendMediaGroup` silently ignores `reply_markup` (the
answer is `ok`, the buttons are absent), and `editMessageReplyMarkup` cannot add
them afterwards — checked against the live API. This is why the first photo used
to go as a separate message with the buttons and the rest as an album, which with
two pictures produced two posts where the owner expected one album.

Pictures now stay together while the buttons go as a short "Links" message right
after (`telegram.links`). If an album is rejected anyway, the fallback applies:
the first photo with the caption and the buttons, the rest following it — the
post loses neither pictures nor buttons.

**ВКонтакте.** В беседу прикрепляется до десяти вложений. **На стену ключ
сообщества картинку прикрепить не может** — это ограничение ВК, а не движка.

> **Внимание: с картинками в ВК пока возможны проблемы.**
> Отправка фото в ВК работает нестабильно и зависит от типа ключа доступа.
> С ключом сообщества картинки доходят только в беседу: на стене ВК молча
> выбрасывает вложение, хотя отвечает успехом. С ключом
> пользователя-администратора работает и стена, но такой ключ привязан к
> человеку и отзывается вместе с его правами. Поэтому, если пост в ВК важен,
> проверяйте результат в самом сообществе, а не только по отчёту панели.

> **Warning: pictures on VK are still unreliable.**
> Sending photos to VK is not stable and depends on the kind of access key.
> With a community key pictures arrive in the chat only: the VK wall silently
> drops the attachment while answering with success. A user administrator key
> makes the wall work too, but such a key belongs to a person and dies with
> their rights. So when a VK post matters, check the community itself rather
> than trusting the panel report alone.

Замерено на живых записях:

| Что пробовали | Результат |
|---|---|
| `photos.getWallUploadServer` | ошибка 27 |
| `photos.saveWallPhoto` | ошибка 27 |
| `photos.copy` | ошибка 27 |
| `docs.getWallUploadServer` | ошибка 15 |
| `wall.post` с `attachments` из сообщенческой загрузки | `post_id` приходит, **картинки в записи нет** |
| то же, с `access_key` у фото | так же, картинки нет |
| ссылка на страницу события первой строкой | только ссылка, карточку-превью ВК не строит |

То есть ВК принимает запрос, отвечает успехом и молча выбрасывает вложение.
Поэтому прикрепление к стене включается только настройкой **«Прикреплять
картинки к стене»** — она имеет смысл с ключом пользователя-администратора,
которому доступен стеновой загрузчик. С ключом сообщества картинки уходят в
беседу, а запись на стене выходит текстом, и отчёт говорит об этом прямо:
`pictures go to the chat only: a community key cannot attach them to the wall`.

В беседе ВК иногда отклоняет загрузки, идущие подряд, поэтому между ними пауза
300 мс, а неудача одной картинки не отменяет остальные: сообщение уходит с тем,
что удалось приложить, причина остаётся в отчёте.

**VKontakte.** Up to ten attachments reach the community chat. **A community key
cannot attach a picture to the wall** — that is a VK limit, not the engine's.

Measured on live posts:

| Attempt | Result |
|---|---|
| `photos.getWallUploadServer` | error 27 |
| `photos.saveWallPhoto` | error 27 |
| `photos.copy` | error 27 |
| `docs.getWallUploadServer` | error 15 |
| `wall.post` with an attachment from the message upload | a `post_id` comes back and **the post holds no picture** |
| the same with an `access_key` on the photo | the same, no picture |
| an event page link on the first line | a plain link, no preview card |

VK accepts the request, answers with success and silently drops the attachment.
Attaching to the wall is therefore switched on by the **"Attach pictures to the
wall"** setting alone, which only makes sense with a user key of an
administrator that may use the wall upload server. With a community key the
pictures go to the chat, the wall post comes out as text, and the report says so
outright: `pictures go to the chat only: a community key cannot attach them to
the wall`.

In the chat VK sometimes rejects back-to-back uploads, so there is a 300 ms pause
between them and a failed picture does not cancel the rest: the message goes out
with what could be attached, and the reason stays in the report.

**Что происходит с загруженными файлами:**

| Ситуация | Что с файлом |
|---|---|
| Разовый пост опубликован | файл **удаляется сразу после успешной отправки** |
| Отправка прошла частично | файлы остаются, чтобы можно было повторить |
| Загрузили новую вместо прежней | прежняя удаляется при загрузке |
| Нажали × в списке | удаляется |
| Афиша из настроек модуля (общая или по событиям) | **не удаляется никогда** — ею пользуется каждая следующая публикация |
| Загрузили и не отправили | живёт неделю, потом вычищается при следующей загрузке |

**What happens to uploaded files:**

| Case | What happens |
|---|---|
| A one-off post is published | the file is **deleted right after a successful send** |
| The send went only partly | the files stay, so the send can be repeated |
| A new picture replaces the old one | the old file is deleted on upload |
| The × in the list is pressed | the file is deleted |
| A poster from the module settings (shared or per event) | **never deleted** — every following publication uses it |
| Uploaded but never sent | lives for a week, then removed on the next upload |

Загруженное имя генерирует движок (`20261206-…jpg`), расширение берётся из
проверенного содержимого (`getimagesize`), поэтому переименованный скрипт в
`.jpg` отклоняется. Предел размера — `POSTER_MAX_KB`, по умолчанию 5 МБ.

The engine generates the uploaded name (`20261206-…jpg`) and takes the extension
from the checked content (`getimagesize`), so a script renamed to `.jpg` is
refused. The size limit is `POSTER_MAX_KB`, 5 MB by default.

### 4.5 Кнопки под постом · Buttons under the post

Кнопка «Подробнее» на страницу события добавляется всегда. Остальные задаёт
владелец. Настройки разделены по типу поста: под напоминанием и под рассылкой
нужны разные ссылки.

The "More" button to the event page is always added. The rest come from the
owner. The settings are split by post kind: a reminder and a digest need
different links.

| Настройка | Где появляется | Для чего |
|---|---|---|
| `Схема прохода` | напоминание | одна ссылка «Как добраться», без повторения в списке |
| `Кнопки напоминания` | напоминание | по одной на строку, `Подпись \| адрес` |
| `Ссылка на календарь` | рассылка | кнопка «Добавить в календарь» |
| `Кнопки рассылки` | рассылка | по одной на строку, например «Пожертвовать» |

Пример для напоминания:

```text
Схема прохода:       https://vk.ru/@annenkirche_moscow-kak-nas-naiti
Кнопки напоминания:  Записаться на выезд | https://forms.yandex.ru/u/xxxx
```

Пример для рассылки:

```text
Ссылка на календарь: https://calendar.google.com/calendar/u/0/r
Кнопки рассылки:     Пожертвовать | https://stannamsk.ru/?p=donations
                     Наш сайт | https://stannamsk.ru/
```

Что нужно знать:

- принимаются только адреса `http://` и `https://`; строка `javascript:` или
  просто подпись без разделителя молча отбрасывается;
- движок ограничивает список восемью кнопками — это предел читаемости, а не
  лимит Telegram: замерено, что API принимает и 64 ряда;
- подпись длиннее 64 символов обрезается — это ограничение Telegram;
- дополнительные кнопки идут по две в ряд под основной;
- поле `Общие кнопки` оставлено для старых настроек: его содержимое добавляется
  и к напоминаниям, и к рассылке.

What to know:

- only `http://` and `https://` addresses are taken; a `javascript:` line or a
  label without the separator is dropped silently;
- the engine caps the list at eight buttons — that is a readability limit, not a
  Telegram one: measured, the API accepts 64 rows;
- a label longer than 64 characters is cut — a Telegram limit;
- extra buttons sit two per row under the main one;
- the `Shared buttons` field stays for old settings: its content is added to both
  reminders and digests.

### 4.6 Что анонсировать, а что нет · What deserves an announcement

Настройка `Анонсировать от важности` (`min_priority`) отсекает мелкие события.
Вес берётся из слов в названии события по словарю `EVENT_PRIORITIES` в
`config.php` — тот же вес, по которому сайт выбирает событие для первого
экрана.

| Значение | Что уходит |
|---|---|
| `0` | всё подряд (поведение по умолчанию: после обновления ничего не меняется) |
| `40` | только важное — как `FEATURED_MIN_PRIORITY` у первого экрана |
| `100` | только богослужения и службы |

Порог действует и на напоминания, и на рассылку, и на предпросмотр: панель не
покажет событие, которое публикация пропустит.

The `Announce from priority` setting (`min_priority`) drops small events. The
weight comes from the words in the event title through the `EVENT_PRIORITIES`
dictionary in `config.php` — the same weight the site uses to pick the event for
its first screen. `0` publishes everything (the default, so an update changes
nothing), `40` keeps what the main block would show, `100` keeps services only.
The floor applies to reminders, to the digest and to the preview alike: the
panel never shows an event the publication would drop.

### 4.7 Правка поста в панели · Editing a post in the panel

Вкладка `Сообщение` собирает пост тем же кодом, что и публикация, и позволяет
поправить его перед отправкой:

- **Тип поста** переключается без перезагрузки: обе группы полей уже в
  разметке, скрипт показывает нужную. Раньше группу выбирал сервер, и вернуться
  назад без нажатия «Показать» было нельзя.
- **Кнопки этого поста** — обычные строки `Подпись | адрес`, заполнены тем, что
  реально уйдёт. Список заменяет настроенный целиком, а не дополняет его:
  предпросмотр обещает ровно то, что отправится.
- **Ссылка поста** и **подпись кнопки** — правка основной кнопки для одного
  поста (например, форма записи на выезд).
- **Картинки поста** — список, а не одно поле: каждая картинка видна превью,
  порядок задаёт порядок публикации, первая несёт подпись. Пути внутри сайта
  (`data/img-posts/poster.jpg`) и адреса `http(s)` можно смешивать; стрелки ↑ ↓
  меняют порядок, × убирает картинку из поста. Список заполнен тем, что уйдёт
  сейчас; очистили — пост пойдёт без картинок. Так у прихода может быть одна
  афиша на неделю, другая на выезд и третья на сбор.
- **Загрузить картинку с устройства** — отдельная форма под предпросмотром,
  потому что форма предпросмотра отправляется методом `GET` и файл принять не
  может. Загрузка начинается **сразу при выборе файла**, спиннер показывает, что
  запрос пошёл, а кнопки на это время блокируются. Принимаются JPEG, PNG, WebP и
  GIF до 5 МБ; тип определяется по содержимому (`getimagesize`), поэтому скрипт,
  переименованный в `.jpg`, отклоняется, а имя файла придумывает движок.
  Параметры поста (тип, событие, дни, кнопки, ссылка) переносятся скрытыми
  полями, так что после загрузки открывается тот же пост с новой картинкой.

  Файл ложится в `modules/posting/uploads/` и **удаляется после успешной
  публикации**: отправка из панели разовая, повторять её нечем. При частичном
  сбое файл остаётся, чтобы можно было отправить ещё раз. Афиша, заданная в
  настройках модуля, не удаляется никогда — ею пользуется каждая следующая
  публикация. Загруженная картинка заменяет предыдущую загрузку того же поста, а
  неиспользованные файлы старше недели вычищаются при следующей загрузке.
- **Подпись картинки** — уходит в `alt`: её видно там, где картинка не
  загрузилась или её читает программа.
- **Помимо напоминания и рассылки** в списке типов есть посты, объявленные
  другими модулями: например, «Сбор на нужды» от модуля пожертвований. Список
  приходит из ядра, поэтому установленный модуль добавляет свой вид поста сам, а
  удалённый — убирает.
- **Куда отправить** — все подключённые каналы или один выбранный; раньше кнопка
  всегда отправляла в Telegram, хотя стоит на странице всего постинга.
- **Куда именно** — в канал (стену), в чат или в оба. Канал, не умеющий цель,
  пропускается; если цель не принимает никто, панель так и пишет.

Правки действуют только на эту отправку: настройки модуля не меняются, а
постоянные кнопки живут в разделе настроек постинга.

### Пост о сборе на нужды · Needs appeal post

Модуль пожертвований объявляет готовый вид поста: список нужд с суммами и
пояснениями, способы помощи ссылками и кнопку на страницу пожертвований.
Афиша задаётся в настройках модуля полем «Афиша для поста о сборе», а в панели
её можно подменить для одного поста.

Текст собирается по шаблону `{title}\n\n{body}\n\n{site}`; изменить его можно
настройкой `template_post`, если она появится в схеме модуля.

Реквизиты в пост не попадают: в социальной сети их читают с телефона, и
двадцать цифр счёта оттуда никто не копирует. Для этого есть страница
пожертвований, на неё и ведёт основная кнопка.

The donations module declares a ready post kind: the needs list with amounts and
notes, the ways to help as links, and a button to the donations page. The poster
comes from the module setting "Poster for the appeal post" and can be replaced
for a single post in the panel. Bank details never enter the post: nobody copies
twenty digits of an account from a phone in a social network — the donations page
exists for that, and the main button leads there.

The `Message` tab builds the post with the same code as the publication and lets
the owner edit it before sending. The post kind switches without a reload (both
field groups are in the markup and a script shows the right one), the button
editor is filled with the list that actually goes out and replaces it entirely,
the main link is editable per post, and both the channel and the target
(channel, chat, both) are chosen explicitly. The edits apply to this one send
only — the module settings stay as they are.

---

## 5. Запуск по расписанию · Scheduling

### 5.1 Ключ · The key

В `config.php` сайта добавьте случайную строку:

```php
const CRON_KEY = 'длинная-случайная-строка';
```

Без `CRON_KEY` вызов по HTTP отвечает **404**: открытый адрес, который по
запросу публикует в соцсеть, — приглашение к спаму.

Without `CRON_KEY` the HTTP call answers **404**: an open address that posts to
a social network on demand is an invitation to spam.

### 5.2 Два способа вызова · Two ways to call

**Через cron на сервере** (предпочтительно: сеть не участвует, ключ не нужен):

```cron
*/15 * * * * /usr/bin/php /полный/путь/cron.php posting:run >> /полный/путь/logs/posting.log 2>&1
```

**Через HTTP** (если cron недоступен, например на shared-хостинге без CLI):

```text
https://example.org/cron.php?task=posting:run&key=CRON_KEY
```

Частота — раз в 10–15 минут. Чаще не нужно: напоминания привязаны к часам, а не
к минутам.

Every 10–15 minutes is enough: reminders are tied to hours, not minutes.

### 5.3 Что показывает отчёт · What the report says

Обе формы вызова печатают строки отчёта:

```text
reminder 24h: Молитвенный завтрак → social-telegram/channel: ok
reminder 3h: Беги ради Бога → social-telegram/chat: ok
digest → social-telegram/channel: ok
```

`failed` в выводе означает, что попытка не удалась; причина рядом. Код возврата:
`0` — всё прошло, `1` — что-то упало, чтобы это заметила система мониторинга.

`failed` means the attempt did not work; the reason is next to it. Exit code:
`0` — everything ran, `1` — something failed, so monitoring notices.

---

## 6. ВКонтакте через RSS · VK through RSS

### 6.1 Почему лента, а не прямое API · Why a feed instead of the API

RSS-канал не требует ни токена, ни приложения, ни прав администратора: он пишет
файл, который ВКонтакте забирает сам.

The RSS channel needs no token, no application and no admin rights: it writes a
file and VK fetches it.

Это ещё и устойчивее. У прямой публикации картинки на стену ВК ограничение API:
загрузка фото токеном сообщества через стеновой сервер отвечает ошибкой `27`
(`Group authorization failed`). Модуль `social-vk` обходит это, загружая файл
сервером беседы, — но обход целиком держится на ключе сообщества и его правах:
ушёл администратор или отозвали ключ, и картинка перестала прикрепляться. Лента
такой развилки не имеет — она просто описывает события, а картинку к записи
прикладывает сам ВК.

It is also more durable. Direct picture posting to the VK wall has an API limit:
the photo upload with a community token through the wall server answers error `27`
(`Group authorization failed`). The `social-vk` module works around it by
uploading the file through the chat server — but the workaround rests entirely on
the community key and its rights: let the administrator go or the key be revoked,
and the picture stops being attached. A feed has no such fork — it simply
describes the events, and VK itself attaches the picture to the post.

### 6.2 Настройка ленты · Configuring the feed

Файл: `modules/social-rss/config.php`.

| Поле | Значение |
|---|---|
| `path` | путь файла внутри сайта, например `data/feed.xml` |
| `site_url` | адрес сайта — нужен для абсолютных ссылок |
| `title` | название ленты, пусто — название сайта |
| `description` | описание ленты |
| `limit` | сколько событий, от 1 до 200 |

Папку `data/` движок не закрывает от чтения: именно оттуда ВК забирает файл.
Календарь внутри `data/` защищён отдельно — правило закрывает `*.ics`, но не
`*.xml`.

The engine keeps `data/` readable: that is where VK fetches the file. The feed
inside `data/` is protected separately — the rule blocks `*.ics`, not `*.xml`.

Лента обновляется тем же `cron.php`: канал `social-rss` получает задачу вместе
с остальными.

The feed is refreshed by the same `cron.php`: the `social-rss` channel gets the
task along with the others.

### 6.3 Подключение в ВК · Connecting it in VK

1. Сообщество → «Управление» → «Импорт записей» (раздел может называться
   «Импорт записей с других сайтов»).
2. Вставить адрес ленты: `https://example.org/data/feed.xml`.
3. Сохранить и нажать «Импортировать».

ВК забирает записи по расписанию, сам ставит дату публикации и не дублирует
уже импортированное.

VK pulls the entries on a schedule, sets the publish date itself and does not
repeat what it already imported.

**Важно про повторы.** ВК узнаёт запись по `guid`. У нас `guid` — короткий
идентификатор конкретной встречи, поэтому повторяющиеся события («каждое
воскресенье») дают разные записи, а не одну. Если `guid` поменять, ВК сочтёт
все записи новыми и продублирует их — тогда лишние удаляются вручную, дальше
дублей не будет.

**On repeats.** VK recognises an entry by `guid`. Here `guid` is the short id of
one particular meeting, so recurring events ("every Sunday") produce separate
entries rather than one. Change `guid` and VK treats every entry as new and
duplicates them — delete the extras by hand once, and no further duplicates
appear.

### 6.4 Что попадает в ленту · What goes into the feed

Каждый элемент: название, время, место, описание и ссылка на страницу события
на сайте — ту же, куда ведёт кнопка в Telegram. Одна и та же страница отвечает
читателю в любой сети.

Each entry carries the title, the time, the place, the description and a link to
the event page on the site — the same one the Telegram button opens. One page
answers the reader in every network.

### 6.5 Прямая публикация модулем `social-vk` · Direct posting with the `social-vk` module

Лента и прямая публикация не заменяют, а дополняют друг друга. Лента отдаёт
расписание целиком и обновляется сама; модуль `social-vk` публикует то же
напоминание и ту же рассылку, что уходят в Telegram, в тот же час и с теми же
автозаменами.

The feed and direct posting complement each other. The feed offers the whole
schedule and updates itself; the `social-vk` module publishes the same reminder
and the same digest that go to Telegram, at the same hour and with the same
replacement rules.

**Что нужно.** Ключ доступа сообщества: Управление сообществом → Работа с API →
Ключи доступа → Создать ключ, право «запись на стене». Идентификатор сообщества
можно **не указывать вовсе**: для ключа сообщества ВК отдаёт своё сообщество на
`groups.getById` без параметров, и движок сам подставляет его. Если поле всё же
заполнено, принимается и число с минусом, и число без него, и ссылка:
`vk.com/club241988923`, `vk.com/annenkirche_moscow` — короткое имя движок
разрешает через тот же `groups.getById`.

**What is needed.** A community access key: Community management → API usage →
Access keys → Create a key, the "wall posting" right. The community id may be
**left out entirely**: for a community key VK reports its own community when
`groups.getById` is called without parameters, and the engine fills it in. When
the field is filled, a number with or without the minus and a link are all
accepted — `vk.com/club241988923`, `vk.com/annenkirche_moscow` — and a short name
is resolved through the same `groups.getById`.

**Что умеет ключ сообщества — замерено, декабрь 2026.**

**What a community key can do — measured, December 2026.**

| Вызов · Call | Итог · Result |
|---|---|
| `wall.post` | работает, запись выходит от имени сообщества (`from_group=1`) · works, the post appears as the community |
| `wall.get` | `27 Group authorization failed` — стену читать нельзя · the wall cannot be read |
| `wall.delete` | `27` — удалить запись ключом сообщества нельзя · a post cannot be deleted |
| `photos.getWallUploadServer` | `27` — этот способ загрузки ключу сообщества недоступен · this upload method is closed to a community key |
| `docs.getWallUploadServer` | `15` — документы на стену тоже недоступны · documents for the wall are closed too |
| `photos.getMessagesUploadServer` | работает: картинку можно загрузить для сообщений · works: a picture can be uploaded for messages |
| `wall.post` с `attachments=photo<owner>_<id>` | `post_id` приходит, но **вложение ВК выбрасывает** · a `post_id` comes back while **VK drops the attachment** |
| `photos.saveWallPhoto`, `photos.copy` | `27` — сохранить фото для стены ключом сообщества нельзя · a photo cannot be saved for the wall |

Следствие: **картинки доходят до беседы, но не до стены**. Ключ сообщества
прикрепляет их только к сообщению; на стене запись выходит текстом. Проверить это
изнутри нельзя — стена ключу сообщества не читается (`wall.get` → ошибка 27), а
`wall.post` на неудачное вложение не жалуется. Поэтому проверка была сделана
снаружи: посты 44, 45 и 46 открыты в браузере — вложений нет ни с `access_key`,
ни без него, ни со ссылкой на страницу события.

Consequence: **pictures reach the chat but not the wall**. A community key
attaches them to a message only; the wall post comes out as text. This cannot be
checked from the inside — a community key cannot read the wall (`wall.get` →
error 27) and `wall.post` does not complain about a dropped attachment. The
check was therefore made from the outside: posts 44, 45 and 46 were opened in a
browser and hold no attachment, neither with an `access_key`, nor without one,
nor with an event page link.

**Почему это остаётся проблемой.** Раньше здесь было написано, что ВК сам
построит карточку-превью по ссылке. **Это неверно.** Запись 46 создана со ссылкой
на страницу события в первой строке — ВК показал её обычной ссылкой, без
заголовка, описания и картинки. Тег `og:image` на странице при этом есть и отдаёт
верную картинку, то есть дело не в разметке сайта: ВК не строит превью в записях,
созданных через API.

Вывод для владельца: **картинка на стене возможна либо с ключом
пользователя-администратора** (тогда работает настройка «Прикреплять картинки к
стене»), **либо через импорт ленты RSS** — там ВК прикладывает картинку из
`enclosure` сам.

**Why it is still a problem.** This used to say that VK builds a preview card
from the link. **That is wrong.** Post 46 carried an event page link on its first
line and VK showed a plain link, with no title, description or picture. The page
does serve `og:image` with the right picture, so the site markup is not at fault:
VK builds no preview in posts created through the API.

The conclusion for the owner: **a picture on the wall needs either a user key of
an administrator** (then the "Attach pictures to the wall" setting works) **or
the RSS feed import**, where VK attaches the `enclosure` picture itself.

**Настройки модуля** (панель или `modules/social-vk/config.php`):

- `token` — ключ сообщества, поле `secret`: панель показывает только хвост;
- `owner_id` — сообщество: число, ссылка или короткое имя; пустое поле означает
  сообщество самого ключа;
- `from_group` — публиковать от имени сообщества, а не владельца ключа;
- `link_in_text` — добавлять ссылку на страницу события строкой;
- `chat` — peer id беседы сообщества (`2000000001` или `1`); пусто — постинг в
  беседу выключен;
- `replace` — свои автозамены, независимые от телеграмных.

**Module settings** (the panel or `modules/social-vk/config.php`): `token`,
`owner_id`, `from_group`, `link_in_text`, `chat` and `replace` — the same meaning
as above.

**Кнопок в ВК нет**, поэтому дополнительные кнопки, заданные для Telegram,
превращаются в строки «подпись: адрес». Так владелец задаёт их один раз, и они
работают в обеих сетях.

**VK has no buttons**, so the extra buttons set for Telegram become
"label: address" lines. The owner sets them once and they work in both networks.

**ВК умеет две цели: стена и беседа сообщества.** Канал объявляет
`targets => ['channel', 'chat']`. Стена — для внешней аудитории, беседа
сообщества — для самой общины, как канал и чат в Telegram.

**VK has two targets: the wall and the community chat.** The channel declares
`targets => ['channel', 'chat']`. The wall is for the outside audience, the
community chat for the parish itself — the same split as Telegram.

Что замерено ключом сообщества (не по документации):

| Вызов | Результат |
|---|---|
| `wall.post` с `from_group=1` | работает |
| `wall.get`, `wall.delete` | ошибка 27 — не удалить запись этим ключом |
| `photos.getWallUploadServer` | ошибка 27 — картинку для стены не загрузить |
| `photos.getMessagesUploadServer` | работает — картинку для беседы загрузить можно |
| `photos.saveMessagesPhoto` | работает: возвращает фото с id |
| `messages.getConversations` | работает: беседа сообщества видна |
| `messages.send` в `peer_id` беседы | работает, текст, ссылки и картинка вложением |
| `messages.getHistory` | работает |
| `channels.get`, `channels.getById` | ошибка 27 — канал только с ключом пользователя |

Measured with a community key (not from the docs):

| Call | Result |
|---|---|
| `wall.post` with `from_group=1` | works |
| `wall.get`, `wall.delete` | error 27 — the key cannot delete a post |
| `photos.getWallUploadServer` | error 27 — no picture upload for the wall |
| `photos.getMessagesUploadServer` | works — a picture for the chat can be uploaded |
| `photos.saveMessagesPhoto` | works: returns the photo with an id |
| `messages.getConversations` | works: the community chat is listed |
| `messages.send` to the chat `peer_id` | works: text, links and a picture as an attachment |
| `messages.getHistory` | works |
| `channels.get`, `channels.getById` | error 27 — channels need a user key |

Peer ID беседы — `2000000000 + local_id`, например `2000000001`. Панель
принимает и полное значение, и короткое (`1`): второе достраивается. Пустое
значение выключает постинг в беседу.

The chat peer id is `2000000000 + local_id`, for example `2000000001`. The panel
accepts both the full value and the short one (`1`); the short one is completed.
An empty value switches posting to the chat off.

Картинка в беседу прикладывается: движок получает адрес загрузки
(`photos.getMessagesUploadServer`), кладёт файл, сохраняет его
(`photos.saveMessagesPhoto`) и отправляет сообщение с `attachment`. Замерено:
файл 755 КБ доходит до беседы. Адрес загрузки выдаётся заново на каждую попытку,
и при отказе движок повторяет загрузку один раз — ВК изредка отклоняет первый
запрос по только что выданному адресу.

A chat message does carry a picture: the engine asks for an upload address
(`photos.getMessagesUploadServer`), puts the file there, saves it
(`photos.saveMessagesPhoto`) and sends the message with an `attachment`. Measured:
a 755 KB file reaches the chat. The upload address is issued anew for every
attempt, and on refusal the engine retries once — VK occasionally rejects the
first request to a freshly issued address.

---

## 7. Проверка и типичные ошибки · Checking and common errors

### 7.1 Первый запуск · First run

```bash
php cron.php posting:run
```

Ожидаемый вывод — строки с `ok`. Если каналов нет, в отчёте будет сказано прямо.

The expected output is a line with `ok`. With no channels configured the report
says so explicitly.

### 7.2 Что означают ошибки · What the errors mean

| Сообщение | Причина | Что делать |
|---|---|---|
| `403 bot is not a member of the channel chat` | бот не админ канала | добавить администратором с правом публикации |
| `400 chat not found` | неверный id или потерян минус | взять id из `getUpdates`, минус обязателен |
| `400 message is too long` | текст больше лимита | уменьшить `description_limit` |
| `401 Unauthorized` | токен неверный или отозван | новый токен у BotFather |
| `exception RuntimeException` | ошибка сети или cURL | проверить, что на хостинге есть cURL |
| `failed` без текста | канал вернул отказ | смотреть отчёт целиком: причина в той же строке |

Текст исключения в журнал не пишется: он может содержать токен или адрес. В
журнал попадает только тип ошибки.

An exception message is never written to the log: it may carry a token or an
address. Only the error type is recorded.

### 7.3 Проверка без отправки · Checking without sending

Удалить `modules/posting/state.json` — напоминания по сегодняшним событиям уйдут
заново. Это самый быстрый способ увидеть результат на тестовом канале.

Для старых установок файл мог остаться в `data/posting-state.json`: движок
переносит его в папку модуля при первом запуске, но исходный не удаляет.

Delete `modules/posting/state.json` and reminders for today's events go out
again. The quickest way to see the result on a test channel.

On an older installation the file may still sit in `data/posting-state.json`:
the engine copies it into the module folder on the first run but does not remove
the original.

Осторожно: на живом канале это создаст дубли. На тестовом — безопасно.

Careful: on a live channel this creates duplicates. On a test one it is safe.

---

## 8. Как выключить · Turning it off

| Что нужно | Как |
|---|---|
| Остановить напоминания | `'reminders' => []` |
| Остановить рассылку | `'digest_enabled' => false` |
| Отключить Telegram | убрать `modules/social-telegram/config.php` |
| Отключить ленту | убрать `modules/social-rss/config.php` |
| Отключить весь постинг | убрать `modules/posting/config.php` |

Модуль без файла настроек считается ненастроенным и молчит. Ничего не падает:
страница сайта от постинга не зависит.

A module without its settings file counts as not configured and stays silent.
Nothing breaks: the site page does not depend on posting.

---

## 9. Что появится с админкой · What an admin panel will add

Сейчас владелец задаёт кнопки и тексты в конфиге — этого достаточно для
прихода, который публикует одно и то же расписание.

Today the owner sets buttons and texts in the config — enough for a parish that
publishes one and the same schedule.

Модуль админки добавит то, чего конфиг дать не может:

- **кабинет записей**: система составляет план постов на месяц, владелец
  дописывает текст, меняет или убирает кнопки для каждого поста отдельно;
- **разные тексты для разных событий**: анонс выезда и анонс богослужения пишутся
  по-разному, а шаблон один;
- **предпросмотр**: как пост выглядит в канале до отправки;
- **журнал с интерфейсом**: что ушло, что нет и почему;
- **необязательный слой ИИ**: черновик текста по событию. Обязательно с
  вариантом без ИИ: без ключа работает шаблон, и это не вырожденный режим, а
  обычный.

The admin module will add what a config cannot:

- **a post desk**: the system drafts a month of posts, the owner adds text and
  changes or removes buttons per post;
- **different texts for different events**: a trip and a service are announced
  differently, while the template is one;
- **a preview**: how the post looks in the channel before sending;
- **a journal with an interface**: what went out, what did not and why;
- **an optional AI layer**: a draft text for an event. Always with a no-AI
  option: without a key the template works, and that is a normal mode rather
  than a degraded one.


