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
        $keyboard = $url === '' ? null : [
            'inline_keyboard' => [[
                ['text' => (string)($message['url_label'] ?? 'Подробнее'), 'url' => $url],
            ]],
        ];

        $image = self::imagePath((string)($message['image'] ?? ''));
        if ($image !== null) {
            // Подпись к фото ограничена 1024 символами против 4096 у сообщения.
            // A photo caption is limited to 1024 characters against 4096 for a message.
            $photo = self::call($token, 'sendPhoto', [
                'chat_id' => $to,
                'caption' => self::limit($text, 1024),
                'parse_mode' => $parseMode,
                'disable_notification' => $silent,
                'photo' => new CURLFile($image),
            ], true, $keyboard);
            if ($photo['ok']) {
                return $photo;
            }
            // Картинка не ушла (формат, размер, права бота) — текст важнее картинки,
            // поэтому отправляем сообщением, а причину возвращаем в отчёт.
            // The picture failed (format, size, bot rights) — the text matters more, so it is
            // sent as a message and the reason is returned in the report.
            $fallback = self::call($token, 'sendMessage', [
                'chat_id' => $to,
                'text' => self::limit($text, 4096),
                'parse_mode' => $parseMode,
                'disable_notification' => $silent,
                'disable_web_page_preview' => true,
            ], false, $keyboard);
            $fallback['detail'] = 'photo failed (' . $photo['detail'] . '), sent as text';
            return $fallback;
        }

        return self::call($token, 'sendMessage', [
            'chat_id' => $to,
            'text' => self::limit($text, 4096),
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
    private static function call(string $token, string $method, array $fields, bool $multipart, ?array $keyboard): array
    {
        if ($keyboard !== null) {
            // reply_markup передаётся строкой JSON даже в multipart-запросе.
            // reply_markup is passed as a JSON string even in a multipart request.
            $fields['reply_markup'] = json_encode($keyboard, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        // Таймаут короткий: cron не должен висеть, если Telegram не отвечает.
        // A short timeout: cron must not hang when Telegram does not answer.
        $timeout = max(3, (int)Config::int('POSTING_TIMEOUT', 15));
        $endpoint = 'https://api.telegram.org/bot' . $token . '/' . $method;

        $response = '';
        $error = '';
        if (function_exists('curl_init')) {
            $curl = curl_init($endpoint);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_POSTFIELDS => $multipart ? $fields : http_build_query($fields),
            ]);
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
                    'header' => $multipart
                        ? 'Content-Type: multipart/form-data'
                        : 'Content-Type: application/x-www-form-urlencoded',
                    'content' => $multipart ? '' : http_build_query($fields),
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
     */
    private static function limit(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        // Запас на многоточие: лимит Telegram считает в символах уже обрезанной строки.
        // Room for the ellipsis: Telegram counts characters of the already cut string.
        return mb_substr($text, 0, $max - 1) . '…';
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
