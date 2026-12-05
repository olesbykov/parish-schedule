<?php
/**
 * VK channel: publishes a finished message on a community wall.
 * Канал ВКонтакте: публикует готовое сообщение на стену сообщества.
 *
 * The module knows nothing about schedules: it receives a text, an optional link and an
 * optional picture, and posts them through the VK API. What to say and when is decided by
 * the posting module.
 * Модуль ничего не знает о расписании: он получает текст, необязательную ссылку и
 * необязательную картинку и публикует их через API ВК. Что и когда сказать — решает
 * модуль постинга.
 *
 * Measured limits of a community key (December 2026):
 * Замеренные возможности ключа сообщества (декабрь 2026):
 *  - wall.post works and accepts from_group, so a post appears as the community;
 *    wall.post работает и принимает from_group, поэтому запись выходит от имени сообщества;
 *  - wall.delete, wall.get and photos.getWallUploadServer are refused with
 *    "Group authorization failed" (error 27): a community key cannot read the wall,
 *    delete a post or upload a picture. Those need a user key of a community admin.
 *    wall.delete, wall.get и photos.getWallUploadServer отклоняются с ошибкой 27
 *    «Group authorization failed»: ключ сообщества не может читать стену, удалять записи
 *    и загружать картинки. Для этого нужен ключ пользователя-администратора.
 *
 * That is why the link goes into the text: VK builds a preview card from the page it
 * points at, so the post shows the title and the picture of the event page without an
 * upload at all.
 * Поэтому ссылка идёт в тексте: ВК сам строит карточку-превью по странице, на которую
 * она ведёт, и заголовок с картинкой страницы события появляются без всякой загрузки.
 */
declare(strict_types=1);

final class Vk
{
    private const API = 'https://api.vk.com/method/';

    // Версия API закреплена: ВК меняет поведение методов между версиями.
    // The API version is pinned: VK changes method behaviour between versions.
    private const VERSION = '5.199';

    // wall.post принимает 16384 символа; берём меньше с запасом на подписи кнопок.
    // wall.post takes 16384 characters; less is taken to leave room for button labels.
    private const TEXT_LIMIT = 16000;

    /**
     * Publish a message on the community wall.
     * Публикует сообщение на стене сообщества.
     *
     * @param array<string, mixed> $message
     * @param array<string, mixed> $settings
     * @return array{ok: bool, detail: string}
     */
    public static function send(array $message, array $settings): array
    {
        // ВК — это одна стена: у сообщества нет второго адреса вроде приходского чата.
        // VK is a single wall: a community has no second address like a parish chat.
        $target = (string)($message['target'] ?? 'channel');
        if ($target !== 'channel') {
            return ['ok' => true, 'detail' => 'nothing to do for target ' . $target];
        }

        $token = trim((string)($settings['token'] ?? ''));
        if ($token === '') {
            return ['ok' => false, 'detail' => 'token is not configured'];
        }

        $owner = self::owner((string)($settings['owner_id'] ?? ''));
        if ($owner === '') {
            return ['ok' => false, 'detail' => 'owner_id must be a community id like -241988923'];
        }

        // ВК не принимает разметку: берём простой вариант текста, а размеченный
        // очищаем на случай, если постинг прислал только его.
        // VK takes no markup: the plain variant is used, and the marked one is cleaned
        // in case posting sent only that.
        $text = trim((string)($message['text'] ?? ''));
        if ($text === '') {
            $text = self::plainFromHtml((string)($message['html'] ?? ''));
        }
        $text = self::replaceAll($text, (array)($settings['replace'] ?? []));
        if ($text === '') {
            return ['ok' => false, 'detail' => 'empty message'];
        }

        // Кнопок в ВК нет. Основная ссылка идёт строкой: ВК превратит её в карточку
        // с заголовком и картинкой страницы события.
        // VK has no buttons. The main link goes as a line: VK turns it into a card
        // with the title and the picture of the event page.
        $linkInText = !isset($settings['link_in_text']) || !empty($settings['link_in_text']);
        $url = self::safeUrl((string)($message['url'] ?? ''));
        if ($linkInText && $url !== '' && !str_contains($text, $url)) {
            $text = rtrim($text) . "\n\n" . $url;
        }

        // Дополнительные кнопки Telegram здесь становятся строками «подпись: адрес»:
        // владелец задаёт их один раз, и они работают в обеих сетях.
        // Telegram's extra buttons become "label: address" lines here: the owner sets
        // them once and they work in both networks.
        foreach ((array)($message['buttons'] ?? []) as $button) {
            if (!is_array($button)) {
                continue;
            }
            $extra = self::safeUrl((string)($button['url'] ?? ''));
            if ($extra === '' || str_contains($text, $extra)) {
                continue;
            }
            $label = trim((string)($button['text'] ?? ''));
            $text .= "\n" . ($label !== '' ? $label . ': ' : '') . $extra;
        }

        $fields = [
            'owner_id' => $owner,
            'message' => self::limit($text, self::TEXT_LIMIT),
            'access_token' => $token,
            'v' => self::VERSION,
        ];
        // От имени сообщества, а не от имени владельца ключа: у общины должен быть
        // один голос независимо от того, кто именно её ведёт.
        // As the community rather than as the key owner: a parish must speak with one
        // voice no matter who runs it.
        if (!isset($settings['from_group']) || !empty($settings['from_group'])) {
            $fields['from_group'] = 1;
        }
        // guid защищает от повторной публикации, если cron запустился дважды подряд.
        // guid guards against a double post when cron runs twice in a row.
        $guid = trim((string)($message['guid'] ?? ''));
        if ($guid !== '') {
            $fields['guid'] = substr(hash('sha256', $guid), 0, 32);
        }

        $result = self::call('wall.post', $fields, $token);
        if (empty($result['ok'])) {
            return $result;
        }
        $post = (int)($result['post_id'] ?? 0);
        $detail = 'wall.post sent' . ($post > 0 ? ' (post ' . $post . ')' : '');

        // Картинка: ключ сообщества её загрузить не может (ошибка 27), поэтому
        // честно пишем в отчёт, что она не приложена, а не молчим.
        // A picture: a community key cannot upload one (error 27), so the report says
        // plainly that it was left out instead of staying silent.
        if (trim((string)($message['image'] ?? '')) !== '') {
            $detail .= '; picture skipped: a community key cannot upload photos';
        }
        return ['ok' => true, 'detail' => $detail];
    }

    /**
     * Connection check without publishing: the community name proves the key works.
     * Проверка связи без публикации: название сообщества доказывает, что ключ рабочий.
     *
     * @param array<string, mixed> $settings
     * @return array{ok: bool, detail: string}
     */
    public static function check(array $settings): array
    {
        $token = trim((string)($settings['token'] ?? ''));
        if ($token === '') {
            return ['ok' => false, 'detail' => 'token is not configured'];
        }
        $owner = self::owner((string)($settings['owner_id'] ?? ''));
        if ($owner === '') {
            return ['ok' => false, 'detail' => 'owner_id is not configured'];
        }
        // groups.getById принимает id без минуса.
        // groups.getById takes the id without the minus sign.
        $result = self::call('groups.getById', [
            'group_id' => ltrim($owner, '-'),
            'fields' => 'members_count',
            'access_token' => $token,
            'v' => self::VERSION,
        ], $token);
        if (empty($result['ok'])) {
            return $result;
        }
        // groups.getById отвечает списком, даже когда сообщество одно.
        // groups.getById answers with a list even when there is one community.
        $groups = (array)($result['groups'] ?? []);
        $group = (array)($groups[0] ?? []);
        $name = trim((string)($group['name'] ?? ''));
        $members = $group['members_count'] ?? null;
        return [
            'ok' => true,
            'detail' => 'vk: ' . ($name !== '' ? $name : $owner)
                . ($members !== null ? ', ' . (string)$members . ' members' : ''),
        ];
    }

    /**
     * A community id with a minus: the only form wall.post accepts.
     * Идентификатор сообщества с минусом: единственная форма, которую принимает wall.post.
     */
    private static function owner(string $raw): string
    {
        // Убираем всё, кроме цифр и минуса: частые опечатки — ссылка целиком,
        // пробелы, знак плюс.
        // Everything but digits and the minus is removed: common typos are a whole link,
        // spaces and a plus sign.
        $clean = (string)preg_replace('~[^0-9-]~', '', $raw);
        return $clean !== '' && $clean[0] === '-' && $clean !== '-' ? $clean : '';
    }

    /**
     * Marked text turned into plain text: VK shows tags as text.
     * Размеченный текст, превращённый в простой: ВК показал бы теги как текст.
     */
    private static function plainFromHtml(string $html): string
    {
        $text = str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Три и больше переводов строки сжимаются до двух, как в постинге.
        // Three or more newlines collapse to two, as in posting.
        return trim((string)preg_replace("~\n{4,}~", "\n\n\n", $text));
    }

    /**
     * Owner replacement rules, applied in one pass.
     * Правила автозамен владельца, применённые за один проход.
     *
     * @param array<int|string, mixed> $rules
     */
    private static function replaceAll(string $text, array $rules): string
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
        // strtr не переразбирает уже заменённое — иначе правило A→B и B→C дало бы C.
        // strtr does not re-scan what it replaced — otherwise A→B with B→C would give C.
        return $pairs === [] ? $text : strtr($text, $pairs);
    }

    private static function safeUrl(string $url): string
    {
        $url = trim($url);
        return preg_match('~^https?://~i', $url) === 1 ? $url : '';
    }

    /**
     * Cut to the limit on a character boundary.
     * Обрезает до предела по границе символа.
     */
    private static function limit(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        return mb_substr($text, 0, $max - 1) . '…';
    }

    /**
     * One API call. The token travels in the POST body, never in the address.
     * Один вызов API. Токен идёт в теле POST и никогда в адресе.
     *
     * @param array<string, mixed> $fields
     * @return array{ok: bool, detail: string}
     */
    private static function call(string $method, array $fields, string $token): array
    {
        // Таймаут короткий: cron не должен висеть, если ВК не отвечает.
        // A short timeout: cron must not hang when VK does not answer.
        $timeout = max(3, (int)Config::int('POSTING_TIMEOUT', 15));
        $endpoint = self::API . $method . '?v=' . self::VERSION;
        $payload = http_build_query($fields);

        $response = '';
        $error = '';
        if (function_exists('curl_init')) {
            $curl = curl_init($endpoint);
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_POSTFIELDS => $payload,
            ]);
            $body = curl_exec($curl);
            if ($body === false) {
                // Текст ошибки cURL адрес не содержит, поэтому токен не утечёт.
                // The cURL error text carries no address, so the token does not leak.
                $error = (string)curl_error($curl);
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
                    'header' => 'Content-Type: application/x-www-form-urlencoded',
                    'content' => $payload,
                    'timeout' => $timeout,
                    'ignore_errors' => true,
                ],
            ]);
            $body = @file_get_contents($endpoint, false, $context);
            if ($body === false) {
                // Текст ошибки PHP содержит адрес, а в адресе версия API и метод:
                // он не нужен ни в журнале, ни в панели.
                // The PHP error text carries the address, and the address has the API
                // version and the method: it belongs neither in the log nor in the panel.
                return ['ok' => false, 'detail' => 'network error (details hidden)'];
            }
            $response = (string)$body;
        }

        if ($error !== '') {
            return ['ok' => false, 'detail' => 'network: ' . $error];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'detail' => 'unexpected answer from VK'];
        }
        if (isset($decoded['error']) && is_array($decoded['error'])) {
            // Описание ВК токена не содержит: его можно писать в журнал как есть.
            // The VK description carries no token: it can go to the log as is.
            $code = (string)($decoded['error']['error_code'] ?? '');
            $message = (string)($decoded['error']['error_msg'] ?? 'unknown error');
            return ['ok' => false, 'detail' => trim($code . ' ' . $message)];
        }

        return ['ok' => true, 'detail' => $method] + (array)($decoded['response'] ?? []);
    }
}
