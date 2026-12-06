<?php
/**
 * Telegram Bot API client for one parish.
 * Клиент Bot API Telegram для одного прихода.
 *
 * Deliberately small: two calls are needed to publish (sendMessage and sendPhoto) and one
 * to check the token. Everything else — retries, queues, a database — would be a second
 * system next to a site that has no database at all.
 * Намеренно маленький: для публикации нужны два вызова (sendMessage и sendPhoto) и один
 * для проверки токена. Всё остальное — повторы, очереди, база — было бы второй системой
 * рядом с сайтом, у которого базы нет вовсе.
 *
 * The token never reaches the log or an exception message: the request URL contains it,
 * so a "failed to open stream" error would print the token in clear text.
 * Токен никогда не попадает в журнал или текст исключения: адрес запроса содержит его,
 * поэтому ошибка «failed to open stream» напечатала бы токен открытым текстом.
 */
declare(strict_types=1);

final class Telegram
{
    /**
     * Send one message to the configured destination.
     * Отправляет одно сообщение настроенному получателю.
     *
     * @param array<string, mixed> $message text, image, url, url_label, target
     * @param array<string, mixed> $settings module settings
     * @return array{ok: bool, detail: string}
     */
    public static function send(array $message, array $settings): array
    {
        $token = trim((string)($settings['token'] ?? ''));
        if ($token === '') {
            return ['ok' => false, 'detail' => 'token is not configured'];
        }

        // Куда отправлять. Цель выбирает постинг: канал для внешней аудитории,
        // чат для самой общины.
        // Where to send. Posting chooses the target: the channel for the outside audience,
        // the chat for the community itself.
        $target = (string)($message['target'] ?? 'channel');
        $to = trim((string)($settings[$target === 'chat' ? 'chat' : 'channel'] ?? ''));
        if ($to === '') {
            return ['ok' => false, 'detail' => $target . ' is not configured'];
        }

        $parseMode = (string)($settings['parse_mode'] ?? 'HTML');
        $isHtml = $parseMode === 'HTML';
        $silent = !empty($settings['disable_notification']);

        // Постинг отдаёт два варианта текста: с разметкой и без. Канал берёт тот, который
        // соответствует его режиму, и не гадает, что именно ему прислали.
        // Posting returns two variants of the text: marked and plain. The channel takes the one
        // matching its mode instead of guessing what it was given.
        $raw = (string)($message[$parseMode === 'HTML' ? 'html' : 'text'] ?? '');
        if (trim($raw) === '') {
            $raw = (string)($message['text'] ?? '');
        }
        $text = self::replaceAll($raw, (array)($settings['replace'] ?? []));
        if (trim($text) === '') {
            return ['ok' => false, 'detail' => 'empty message'];
        }

        // Ссылка идёт кнопкой, а не строкой: кнопку видно и в свёрнутом сообщении,
        // и она не растягивает текст.
        // The link goes as a button rather than a line: a button stays visible in a collapsed
        // message and does not stretch the text.
        $url = self::safeUrl((string)($message['url'] ?? ''));
        // Основная кнопка на страницу события стоит первой, дополнительные идут
        // за ней по две в ряд: одна кнопка на всю ширину выглядит как призыв к
        // действию, ряд из двух читается спокойнее.
        // The main button to the event page comes first; extra ones follow it
        // two per row: a single full-width button reads as a call to action,
        // while a pair looks calmer.
        $row = [];
        if ($url !== '') {
            $row[] = ['text' => (string)($message['url_label'] ?? 'Подробнее'), 'url' => $url];
        }
        $keyboard = null;
        if ($row !== []) {
            $keyboard = ['inline_keyboard' => [$row]];
            $pending = [];
            foreach ((array)($message['buttons'] ?? []) as $extra) {
                if (!is_array($extra)) {
                    continue;
                }
                $extraUrl = self::safeUrl((string)($extra['url'] ?? ''));
                if ($extraUrl === '') {
                    continue;
                }
                $pending[] = ['text' => (string)($extra['text'] ?? $extraUrl), 'url' => $extraUrl];
                if (count($pending) === 2) {
                    $keyboard['inline_keyboard'][] = $pending;
                    $pending = [];
                }
            }
            if ($pending !== []) {
                $keyboard['inline_keyboard'][] = $pending;
            }
        }

        // Картинка задаётся либо файлом внутри сайта, либо готовым адресом:
        // у прихода афиши часто лежат на внешнем хостинге, и такой адрес
        // Telegram скачивает сам.
        // A picture is either a file inside the site or a ready address: parishes
        // often keep posters on an external host, and Telegram downloads such an
        // address itself.
        $pictures = self::pictureList($message);

        // Rich-сообщение (Bot API 10.1+): заголовок, абзацы и списки вместо одной
        // простыни текста. Включается настройкой канала. С картинкой остаёмся на
        // обычной отправке: подпись к фото ограничена 1024 символами и блоков не
        // принимает, а терять оформление ради картинки хуже, чем наоборот.
        // A rich message (Bot API 10.1+): a heading, paragraphs and lists instead of one
        // wall of text. Turned on in the channel settings. With a picture the ordinary
        // send stays: a photo caption is capped at 1024 characters and takes no blocks,
        // and losing the layout for a picture is worse than the other way round.
        if (!empty($settings['rich'])) {
            // Картинка в rich-сообщении ставится отдельным тегом внутри текста, а не
            // подписью под ним: Telegram скачивает её по адресу. Проверено запросами —
            // блок photo даёт только самозакрывающийся <img src="…"/>; <img> без слеша
            // API выбрасывает, а <photo>URL</photo> превращается в обычную ссылку.
            // In a rich message a picture goes as a separate tag inside the text rather
            // than a caption under it: Telegram downloads it by address. Checked by
            // request — only a self-closed <img src="…"/> produces a photo block; <img>
            // without the slash is dropped, and <photo>URL</photo> becomes a plain link.
            $photoUrls = [];
            foreach ($pictures as $picture) {
                $url = $picture['file'] !== null ? self::imageUrl($picture['file']) : $picture['link'];
                if (is_string($url) && $url !== '') {
                    $photoUrls[] = $url;
                }
            }
            $richBody = self::richHtml(self::limit($text, 30000, $isHtml));
            if ($photoUrls !== []) {
                $richBody = self::withPhotos($richBody, $photoUrls, (string)($message['image_alt'] ?? ''));
            }
            $rich = self::call($token, 'sendRichMessage', [
                'chat_id' => $to,
                // Замерено на двух ботах (владелец аккаунта с Premium и без):
                // 32 000 символов проходят, 40 000 отклоняются, у обоих
                // одинаково — подписка владельца предела не меняет. Берём
                // 30 000 с запасом на разметку, которая тоже считается.
                // Measured on two bots (account owner with Premium and without):
                // 32,000 characters pass and 40,000 are rejected, the same on
                // both — the owner's subscription changes no limit. 30,000 leaves
                // room for the markup, which counts as well.
                'rich_message' => ['html' => $richBody],
                'disable_notification' => $silent,
            ], false, $keyboard, true);
            if ($rich['ok']) {
                return $rich;
            }
            // Rich не приняли. Если была картинка, отправляем её с подписью: файл
            // уходит вместе с запросом, а не скачивается Telegram'ом по адресу —
            // именно скачивание по адресу иногда отвечает NO_MEDIA_FOUND на
            // исправном файле, который браузер открывает.
            // Rich was rejected. With a picture it goes as a photo with a caption: the
            // file travels with the request instead of being fetched by address — that
            // fetch sometimes answers NO_MEDIA_FOUND on a good file a browser opens.
            if ($pictures !== []) {
                $photo = self::photosMessage($token, $to, $text, $isHtml, $parseMode, $silent, $keyboard, $pictures, (string)($message['image_alt'] ?? ''));
                if ($photo['ok']) {
                    // Деталь канала сохраняется: по ней видно, ушло одно фото или
                    // альбом, а причина отказа rich просто дописывается.
                    // The channel detail is kept: it says whether a single photo or
                    // an album went out, and the rich failure is only appended.
                    $photo['detail'] .= ' (rich failed: ' . $rich['detail'] . ')';
                    return $photo;
                }
            }
            // Rich не приняли (старый сервер, неожиданная разметка) — отправляем
            // обычным сообщением: пост важнее оформления, а причина остаётся в отчёте.
            // Rich was rejected (an older server, unexpected markup) — the message goes as
            // usual: the post matters more than the layout, and the reason stays in the report.
            $fallback = self::call($token, 'sendMessage', [
                'chat_id' => $to,
                'text' => self::limit($text, 4096, $isHtml),
                'parse_mode' => $parseMode,
                'disable_notification' => $silent,
                'disable_web_page_preview' => true,
            ], false, $keyboard);
            $fallback['detail'] = 'rich failed (' . $rich['detail'] . '), sent as plain';
            return $fallback;
        }

        if ($pictures !== []) {
            $photo = self::photosMessage($token, $to, $text, $isHtml, $parseMode, $silent, $keyboard, $pictures, (string)($message['image_alt'] ?? ''));
            if ($photo['ok']) {
                return $photo;
            }
            // Картинка не ушла (формат, размер, права бота) — текст важнее картинки,
            // поэтому отправляем сообщением, а причину возвращаем в отчёт.
            // The picture failed (format, size, bot rights) — the text matters more, so it is
            // sent as a message and the reason is returned in the report.
            $fallback = self::call($token, 'sendMessage', [
                'chat_id' => $to,
                'text' => self::limit($text, 4096, $isHtml),
                'parse_mode' => $parseMode,
                'disable_notification' => $silent,
                'disable_web_page_preview' => true,
            ], false, $keyboard);
            $fallback['detail'] = 'photo failed (' . $photo['detail'] . '), sent as text';
            return $fallback;
        }

        return self::call($token, 'sendMessage', [
            'chat_id' => $to,
            'text' => self::limit($text, 4096, $isHtml),
            'parse_mode' => $parseMode,
            'disable_notification' => $silent,
            // Превью ссылки выключено: рядом с текстом оно занимает пол-экрана,
            // а ссылка уже есть кнопкой.
            // The link preview is off: next to the text it takes half the screen, and the
            // link is already there as a button.
            'disable_web_page_preview' => true,
        ], false, $keyboard);
    }

    /**
     * Check that the token is valid, without publishing anything.
     * Проверяет, что токен верный, ничего не публикуя.
     *
     * @return array{ok: bool, detail: string}
     */
    public static function check(string $token): array
    {
        return self::call(trim($token), 'getMe', [], false, null);
    }

    /**
     * Apply the replacement rules of this network to a text.
     * Применяет правила замен этой сети к тексту.
     *
     * Rules are applied in one pass and never to each other's output: "А"→"Б" together with
     * "Б"→"В" must not turn А into В, otherwise a rule could loop the text away.
     * Правила применяются за один проход и никогда к результату друг друга: «А»→«Б» вместе
     * с «Б»→«В» не должны превращать А в В, иначе правило могло бы увести текст.
     *
     * @param array<int, mixed> $rules
     */
    public static function replaceAll(string $text, array $rules): string
    {
        $pairs = [];
        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $from = (string)($rule['from'] ?? '');
            if ($from === '') {
                continue;
            }
            $pairs[$from] = (string)($rule['to'] ?? '');
        }
        // strtr заменяет всё за один проход и не переразбирает уже заменённое.
        // strtr replaces everything in one pass and does not re-scan what it replaced.
        return $pairs === [] ? $text : strtr($text, $pairs);
    }

    /**
     * One Bot API call. Never throws: a network failure is a report line, not a crash.
     * Один вызов Bot API. Не бросает исключений: сбой сети — строка отчёта, а не падение.
     *
     * @param array<string, mixed> $fields
     * @param array{inline_keyboard: array<int, array<int, array<string, string>>>}|null $keyboard
     * @return array{ok: bool, detail: string}
     */
    private static function call(string $token, string $method, array $fields, bool $multipart, ?array $keyboard, bool $json = false): array
    {
        if ($keyboard !== null) {
            // reply_markup передаётся строкой JSON даже в multipart-запросе.
            // reply_markup is passed as a JSON string even in a multipart request.
            //
            // В JSON-запросе (rich-сообщение) он остаётся объектом: там всё тело —
            // один JSON, и строка внутри него стала бы текстом.
            // In a JSON request (a rich message) it stays an object: the whole body is one
            // JSON there, and a string inside it would become text.
            $fields['reply_markup'] = $json ? $keyboard : json_encode($keyboard, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        // Таймаут короткий: cron не должен висеть, если Telegram не отвечает.
        // A short timeout: cron must not hang when Telegram does not answer.
        $timeout = max(3, (int)Config::int('POSTING_TIMEOUT', 15));
        $endpoint = 'https://api.telegram.org/bot' . $token . '/' . $method;

        $response = '';
        $error = '';
        // Тело запроса: JSON для rich-сообщений, форма или multipart для остальных вызовов.
        // The request body: JSON for rich messages, a form or multipart for the other calls.
        $payload = $json
            ? (string)json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : ($multipart ? $fields : http_build_query($fields));
        if (function_exists('curl_init')) {
            $curl = curl_init($endpoint);
            $options = [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_POSTFIELDS => $payload,
            ];
            if ($json) {
                $options[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
            }
            curl_setopt_array($curl, $options);
            $body = curl_exec($curl);
            if ($body === false) {
                // Текст ошибки cURL адрес не содержит, поэтому токен не утечёт.
                // The cURL error text does not contain the address, so the token does not leak.
                $error = curl_error($curl);
            } else {
                $response = (string)$body;
            }
            curl_close($curl);
        } else {
            // Запасной путь без cURL: на редком хостинге его нет.
            // A fallback without cURL, missing on a rare host.
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => $json
                        ? 'Content-Type: application/json'
                        : ($multipart
                            ? 'Content-Type: multipart/form-data'
                            : 'Content-Type: application/x-www-form-urlencoded'),
                    'content' => $multipart ? '' : (string)$payload,
                    'timeout' => $timeout,
                    'ignore_errors' => true,
                ],
            ]);
            if ($multipart) {
                // Без cURL отправка файла не поддерживается: лучше честный отказ,
                // чем сообщение без картинки, о котором никто не узнает.
                // Without cURL file upload is unsupported: an honest refusal beats a message
                // without the picture that nobody hears about.
                return ['ok' => false, 'detail' => 'file upload needs the curl extension'];
            }
            $body = @file_get_contents($endpoint, false, $context);
            if ($body === false) {
                // Сюда попадает и текст ошибки PHP, а он содержит адрес с токеном.
                // This also carries the PHP error text, and that text contains the address
                // with the token.
                return ['ok' => false, 'detail' => 'network error (details hidden: the address contains the token)'];
            }
            $response = (string)$body;
        }

        if ($error !== '') {
            return ['ok' => false, 'detail' => 'network: ' . $error];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'detail' => 'unexpected answer from Telegram'];
        }
        if (($decoded['ok'] ?? false) === true) {
            return ['ok' => true, 'detail' => $method . ' sent'];
        }

        // Описание от Telegram не содержит токена: его можно писать в журнал как есть.
        // The Telegram description does not contain the token: it can go to the log as is.
        $description = (string)($decoded['description'] ?? 'unknown error');
        $code = (string)($decoded['error_code'] ?? '');
        $retry = $decoded['parameters']['retry_after'] ?? null;
        $detail = trim($code . ' ' . $description);
        if ($retry !== null) {
            $detail .= ', retry after ' . (string)$retry . 's';
        }
        return ['ok' => false, 'detail' => $detail];
    }

    /**
     * Cut a text to the limit of the field, marking the cut.
     * Обрезает текст по лимиту поля, отмечая обрезку.
     *
     * Why the HTML mode matters: Telegram parses entities before it checks the
     * length, so a cut in the middle of "</b>" or inside "&amp;" makes it
     * reject the whole message with "can't parse entities". A long digest would
     * therefore never be published. The cut is moved to a safe boundary and the
     * tags left open are closed.
     * Почему важен режим HTML: Telegram разбирает разметку раньше, чем проверяет
     * длину, поэтому разрез посреди «</b>» или внутри «&amp;» заставляет его
     * отклонить всё сообщение с ошибкой «can't parse entities». Длинная рассылка
     * тогда не ушла бы никогда. Разрез сдвигается на безопасную границу, а
     * незакрытые теги закрываются.
     */
    private static function limit(string $text, int $max, bool $html = false): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        // Запас на многоточие: лимит Telegram считает в символах уже обрезанной строки.
        // Room for the ellipsis: Telegram counts characters of the already cut string.
        $cut = mb_substr($text, 0, $max - 1);
        if ($html) {
            $cut = self::safeCut($cut);
        }
        return $cut . '…';
    }

    /**
     * Turn a posted text into the HTML a rich message understands.
     * Превращает текст поста в HTML, который понимает rich-сообщение.
     *
     * Two cases, and the order matters. If the owner already wrote block markup in the
     * template (h2, p, ul, table), it is passed through untouched — they got exactly what
     * they meant. Otherwise the text is shaped for them: the first line becomes a heading,
     * the rest a paragraph, because that is how an announcement reads.
     * Два случая, и порядок важен. Если владелец уже написал блочную разметку в шаблоне
     * (h2, p, ul, table) — она проходит как есть: он получил ровно то, что задумал.
     * Иначе текст оформляется за него: первая строка становится заголовком, остальное —
     * абзацем, потому что так и читается анонс.
     */
    private static function richHtml(string $html): string
    {
        if (preg_match('~<(?:h[1-6]|p|ul|ol|table|hr|div|blockquote)\b~i', $html) === 1) {
            return $html;
        }
        $lines = preg_split('~\R~u', trim($html)) ?: [];
        if ($lines === []) {
            return '<p></p>';
        }

        // Проверено на живом API: пустой <p></p> Telegram выбрасывает, соседние абзацы
        // идут почти без просвета, а каждый <br> превращается ровно в один перевод
        // строки внутри блока. Поэтому тело уходит одним абзацем с явными <br>:
        // пустая строка в тексте остаётся пустой строкой в канале.
        // Verified against the live API: Telegram drops an empty <p></p>, neighbouring
        // paragraphs arrive with almost no gap, and every <br> becomes exactly one line
        // break inside the block. So the body goes as one paragraph with explicit <br>s:
        // a blank line in the text stays a blank line in the channel.
        $heading = (string)array_shift($lines);
        $out = '<h2>' . $heading . '</h2>';
        // Просвет после заголовка даёт сам блок заголовка: переводы строки в начале
        // тела дали бы вторую пустую строку подряд.
        // The heading block itself provides the gap after the heading: line breaks at the
        // start of the body would add a second blank line in a row.
        while ($lines !== [] && trim((string)$lines[0]) === '') {
            array_shift($lines);
        }
        $body = rtrim(implode('<br>', $lines));
        if (trim(str_replace('<br>', '', $body)) !== '') {
            $out .= '<p>' . $body . '</p>';
        }
        return $out;
    }

    /**
     * Move the end of a cut HTML text to a boundary Telegram accepts.
     * Сдвигает конец обрезанного HTML-текста на границу, которую примет Telegram.
     *
     * Three steps, in this order: drop a half-written entity, drop a half-written
     * tag, then close whatever tags are still open. Escaped "<" arrives as
     * "&lt;", so a "<" left in the text is always the start of a real tag.
     * Три шага по порядку: убрать недописанную сущность, убрать недописанный тег,
     * затем закрыть оставшиеся открытыми теги. Экранированный «<» приходит как
     * «&lt;», поэтому оставшийся «<» — всегда начало настоящего тега.
     */
    private static function safeCut(string $text): string
    {
        $amp = mb_strrpos($text, '&');
        if ($amp !== false) {
            $semicolon = mb_strrpos($text, ';');
            if ($semicolon === false || $semicolon < $amp) {
                $text = mb_substr($text, 0, $amp);
            }
        }

        $lt = mb_strrpos($text, '<');
        if ($lt !== false) {
            $gt = mb_strrpos($text, '>');
            if ($gt === false || $gt < $lt) {
                $text = mb_substr($text, 0, $lt);
            }
        }

        // Стек открытых тегов: закрываем в обратном порядке открытия.
        // A stack of open tags: they are closed in the reverse order.
        preg_match_all('~<(/)?([a-zA-Z][a-zA-Z0-9-]*)~', $text, $matches, PREG_SET_ORDER);
        $stack = [];
        foreach ($matches as $tag) {
            $name = strtolower($tag[2]);
            if (($tag[1] ?? '') === '/') {
                for ($i = count($stack) - 1; $i >= 0; $i--) {
                    if ($stack[$i] === $name) {
                        array_splice($stack, $i, 1);
                        break;
                    }
                }
                continue;
            }
            $stack[] = $name;
        }
        foreach (array_reverse($stack) as $name) {
            $text .= '</' . $name . '>';
        }

        return $text;
    }

    /**
     * An image path inside the project, or null.
     * Путь к картинке внутри проекта или null.
     *
     * Only a file inside the project is accepted: an arbitrary path from a settings file
     * would let a careless edit read anything the web user can read.
     * Принимается только файл внутри проекта: произвольный путь из файла настроек позволил
     * бы небрежной правкой прочитать всё, что доступно веб-пользователю.
     */
    /**
     * Public address of a local picture, or null when it cannot be reached from outside.
     * Публичный адрес локальной картинки или null, если снаружи её не достать.
     *
     * A picture block needs a URL: Telegram fetches the file itself. Only a file inside
     * the site folder becomes a URL — anything else is skipped rather than guessed.
     * Картинке нужен адрес: файл скачивает сам Telegram. Адресом становится только
     * файл внутри папки сайта — остальное пропускается, а не угадывается.
     */
    private static function imageUrl(?string $full): ?string
    {
        if ($full === null) {
            return null;
        }
        $root = realpath(BASE_PATH);
        if ($root === false || !str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($full, strlen($root) + 1));
        // Telegram не скачивает картинку по адресу с не-ASCII символами: имя
        // «богослужение.jpg» в ответ приходит RICH_MESSAGE_PHOTO_NO_MEDIA_FOUND,
        // хотя браузер тот же адрес открывает, а копия того же файла под латинским
        // именем уходит картинкой. Для такого файла кладём копию под ASCII-именем.
        // Telegram does not fetch a picture by an address with non-ASCII characters:
        // "богослужение.jpg" answers RICH_MESSAGE_PHOTO_NO_MEDIA_FOUND although a
        // browser opens the same address, while a copy of the same file under a Latin
        // name goes as a picture. Such a file is copied under an ASCII name.
        if (preg_match('~[^A-Za-z0-9._/-]~', $relative) === 1) {
            $relative = self::asciiCopy($full);
            if ($relative === null) {
                return null;
            }
        }
        // Request::absolute даёт полный адрес и кодирует пробелы с кириллицей:
        // Request::url отдаёт только путь «/data/…», а он вне сайта ничего не значит.
        // Request::absolute returns a full address and encodes spaces and Cyrillic:
        // Request::url gives only the "/data/…" path, which means nothing outside the site.
        $url = Request::absolute($relative);
        return preg_match('~^https?://~i', $url) === 1 ? $url : null;
    }

    /**
     * An ASCII copy of a picture whose own name Telegram cannot fetch.
     * ASCII-копия картинки, имя которой Telegram не может скачать.
     *
     * The copy is named after the file content, so the same picture is stored once and
     * a changed picture gets a new name instead of staying in the reader's cache.
     * Копия называется по содержимому, поэтому одна картинка лежит один раз, а
     * изменённая получает новое имя вместо того, чтобы залипнуть в кеше читателя.
     */
    private static function asciiCopy(string $full): ?string
    {
        $extension = strtolower((string)pathinfo($full, PATHINFO_EXTENSION));
        if (preg_match('~^[a-z0-9]{1,5}$~', $extension) !== 1) {
            $extension = 'img';
        }
        $hash = @sha1_file($full);
        if (!is_string($hash)) {
            return null;
        }
        // Копия лежит в папке модуля, а не в общей data/: удалили Telegram —
        // унесли и его служебные файлы.
        // The copy lives in the module folder rather than the shared data/: remove
        // Telegram and its service files go with it.
        $relative = 'modules/social-telegram/poster-links';
        $dir = BASE_PATH . '/' . $relative;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return null;
        }
        $name = substr($hash, 0, 16) . '.' . $extension;
        $target = $dir . '/' . $name;
        if (!is_file($target)) {
            if (!@copy($full, $target)) {
                return null;
            }
        }
        return $relative . '/' . $name;
    }

    /**
     * A ready picture address from the settings, or null.
     * Готовый адрес картинки из настроек или null.
     *
     * An http(s) address is handed to Telegram as is: it fetches the file itself, so
     * nothing is downloaded on this server and no foreign file reaches the disk.
     * Адрес http(s) передаётся Telegram как есть: файл скачивает он сам, поэтому на
     * этом сервере ничего не скачивается и чужой файл на диск не попадает.
     */
    private static function externalImage(string $path): ?string
    {
        if (preg_match('~^https?://~i', $path) !== 1) {
            return null;
        }
        return filter_var($path, FILTER_VALIDATE_URL) !== false ? $path : null;
    }

    /**
     * Put a picture under the heading, above the text.
     * Ставит картинку под заголовком, над текстом.
     *
     * After the heading rather than at the very top: a channel shows the first lines
     * before "more", and the picture should not push the name of the event out of them.
     * После заголовка, а не в самом верху: канал показывает первые строки до «ещё», и
     * картинка не должна вытеснить оттуда название события.
     */
    /**
     * A picture with a caption. A local file goes with the request.
     * Картинка с подписью. Локальный файл уходит вместе с запросом.
     *
     * The reliable path: the file is uploaded in the same request, so nothing depends on
     * Telegram fetching it by address — that fetch answers NO_MEDIA_FOUND on some good
     * files. A caption is capped at 1024 characters against 4096 for a message.
     * Надёжный путь: файл загружается тем же запросом, и ничего не зависит от того,
     * скачает ли его Telegram по адресу — на части исправных файлов он отвечает
     * NO_MEDIA_FOUND. Подпись ограничена 1024 символами против 4096 у сообщения.
     *
     * @return array{ok: bool, detail: string}
     */
    private static function photoMessage(
        string $token,
        string $to,
        string $text,
        bool $isHtml,
        string $parseMode,
        bool $silent,
        ?array $keyboard,
        ?string $file,
        ?string $link
    ): array {
        return self::call($token, 'sendPhoto', [
            'chat_id' => $to,
            'caption' => self::limit($text, 1024, $isHtml),
            'parse_mode' => $parseMode,
            'disable_notification' => $silent,
            'photo' => $file !== null ? new CURLFile($file) : $link,
        ], $file !== null, $keyboard);
    }

    /**
     * Pictures of one message: files inside the site and http(s) addresses.
     * Картинки одного сообщения: файлы внутри сайта и адреса http(s).
     *
     * A list is the only shape the sender reads. Older callers set a single
     * "image", so it becomes a one-item list here rather than in every branch.
     * Список — единственная форма, которую читает отправитель. Старые вызовы
     * задавали одну картинку "image", поэтому она становится списком из одной
     * записи здесь, а не в каждой ветке.
     *
     * @param array<string, mixed> $message
     * @return list<array{file: string|null, link: string|null}>
     */
    private static function pictureList(array $message): array
    {
        $raw = $message['images'] ?? null;
        if (!is_array($raw)) {
            $single = trim((string)($message['image'] ?? ''));
            $raw = $single === '' ? [] : [$single];
        }
        $list = [];
        foreach ($raw as $value) {
            if (!is_string($value)) {
                continue;
            }
            $file = self::imagePath($value);
            $link = $file === null ? self::externalImage($value) : null;
            if ($file === null && $link === null) {
                continue;
            }
            $list[] = ['file' => $file, 'link' => $link];
            if (count($list) >= 10) {
                break;
            }
        }
        return $list;
    }

    /**
     * Pictures with a caption: one photo, or one album when there are several.
     * Картинки с подписью: одно фото или один альбом, когда их несколько.
     *
     * An album takes no buttons: sendMediaGroup ignores reply_markup, checked by
     * request against the live API. Splitting the pictures into two messages to
     * keep the buttons made two posts where the owner expected one album, so the
     * buttons now go out as a short follow-up message and the pictures stay
     * together.
     * Альбом не принимает кнопок: sendMediaGroup молча игнорирует reply_markup,
     * проверено запросом к живому API. Делить картинки на два сообщения ради
     * кнопок означало два поста там, где владелец ждал один альбом, поэтому
     * кнопки теперь уходят коротким сообщением сразу после, а картинки остаются
     * вместе.
     */
    private static function photosMessage(
        string $token,
        string $to,
        string $text,
        bool $isHtml,
        string $parseMode,
        bool $silent,
        ?array $keyboard,
        array $pictures,
        string $alt
    ): array {
        if (count($pictures) === 1) {
            return self::photoMessage($token, $to, $text, $isHtml, $parseMode, $silent, $keyboard, $pictures[0]['file'], $pictures[0]['link']);
        }

        // Все картинки одним альбомом: подпись на первой, порядок сохраняется.
        // Every picture in one album: the caption on the first, the order kept.
        $album = self::album($token, $to, $pictures, $silent, $text, $isHtml, $parseMode);
        if (!$album['ok']) {
            // Альбом не приняли — первое фото с подписью и кнопками, остальные
            // дальше: порядок тот же, но двумя сообщениями. Лучше два сообщения,
            // чем текст без картинок.
            // The album was rejected — the first photo with the caption and the
            // buttons, the rest after it: the same order in two messages. Two
            // messages beat text without pictures.
            $first = self::photoMessage($token, $to, $text, $isHtml, $parseMode, $silent, $keyboard, $pictures[0]['file'], $pictures[0]['link']);
            if (!$first['ok']) {
                return $first;
            }
            $rest = array_slice($pictures, 1);
            $second = count($rest) === 1
                ? self::photoMessage($token, $to, '', $isHtml, $parseMode, $silent, null, $rest[0]['file'], $rest[0]['link'])
                : self::album($token, $to, $rest, $silent, '', $isHtml, $parseMode);
            $first['detail'] = 'photo sent, album failed (' . $album['detail'] . ')'
                . ($second['ok'] ? '' : ', rest failed (' . $second['detail'] . ')');
            return $first;
        }

        $album['detail'] = 'album of ' . count($pictures) . ' photos (' . $album['detail'] . ')';
        if ($keyboard !== null) {
            // Кнопки отдельным сообщением: альбом их не принимает.
            // The buttons as a follow-up message: an album takes none.
            $links = self::call($token, 'sendMessage', [
                'chat_id' => $to,
                'text' => Lang::t('telegram.links'),
                'disable_notification' => true,
                'disable_web_page_preview' => true,
            ], false, $keyboard);
            $album['detail'] .= $links['ok']
                ? ', buttons sent as a follow-up message'
                : ', buttons failed (' . $links['detail'] . ')';
        }
        return $album;
    }

    /**
     * An album of the remaining photos; local files travel with the request.
     * Альбом оставшихся фото; локальные файлы уходят вместе с запросом.
     *
     * @param list<array{file: string|null, link: string|null}> $pictures
     * @return array{ok: bool, detail: string}
     */
    private static function album(
        string $token,
        string $to,
        array $pictures,
        bool $silent,
        string $caption = '',
        bool $isHtml = false,
        string $parseMode = 'HTML'
    ): array {
        $media = [];
        $fields = ['chat_id' => $to, 'disable_notification' => $silent];
        $multipart = false;
        foreach (array_values($pictures) as $index => $picture) {
            $item = $picture['file'] !== null
                ? (function () use (&$fields, &$multipart, $picture, $index): array {
                    $key = 'file' . $index;
                    $fields[$key] = new CURLFile($picture['file']);
                    $multipart = true;
                    return ['type' => 'photo', 'media' => 'attach://' . $key];
                })()
                : ['type' => 'photo', 'media' => (string)$picture['link']];
            // Подпись несёт первая картинка: альбом показывает её под собой.
            // The first picture carries the caption: an album shows it underneath.
            if ($index === 0 && trim($caption) !== '') {
                $item['caption'] = self::limit($caption, 1024, $isHtml);
                $item['parse_mode'] = $parseMode;
            }
            $media[] = $item;
        }
        $fields['media'] = (string)json_encode($media, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return self::call($token, 'sendMediaGroup', $fields, $multipart, null);
    }

    /**
     * Put every picture in order after the heading.
     * Ставит все картинки по порядку после заголовка.
     *
     * @param list<string> $urls
     */
    private static function withPhotos(string $html, array $urls, string $alt = ''): string
    {
        $tags = '';
        foreach ($urls as $url) {
            $tags .= '<img src="' . htmlspecialchars($url, ENT_QUOTES) . '"'
                . ($alt !== '' ? ' alt="' . htmlspecialchars($alt, ENT_QUOTES) . '"' : '')
                . '/>';
        }
        if (preg_match('~^(<h[1-6]\b.*?</h[1-6]>)~is', $html, $match) === 1) {
            return $match[1] . $tags . substr($html, strlen($match[1]));
        }
        return $tags . $html;
    }

    private static function imagePath(string $path): ?string
    {
        $path = trim($path);
        if ($path === '' || preg_match('~^https?://~i', $path) === 1) {
            // Адрес не скачиваем: это лишний сетевой вызов в cron и ещё один способ
            // подставить чужой файл.
            // An address is not downloaded: an extra network call in cron and one more way
            // to substitute a foreign file.
            return null;
        }
        $full = str_starts_with($path, '/') ? $path : BASE_PATH . '/' . $path;
        $real = realpath($full);
        $root = realpath(BASE_PATH);
        if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return is_file($real) ? $real : null;
    }

    /**
     * An http(s) address safe to put in a button, or an empty string.
     * Адрес http(s), безопасный для кнопки, или пустая строка.
     */
    private static function safeUrl(string $url): string
    {
        $url = trim($url);
        return preg_match('~^https?://~i', $url) === 1 ? $url : '';
    }
}
