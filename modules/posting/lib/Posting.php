<?php
/**
 * Publication engine: decides what to say and when, then hands a finished message to
 * every installed channel.
 * Движок публикации: решает, что и когда сказать, и передаёт готовое сообщение каждому
 * установленному каналу.
 *
 * It knows nothing about networks. A channel is whatever module declared `channel` in its
 * manifest — Telegram today, VK or RSS tomorrow. Remove a channel module and posting keeps
 * working with the rest; install posting alone and nothing is sent at all.
 * Он ничего не знает о сетях. Канал — это любой модуль, объявивший `channel` в манифесте:
 * сегодня Telegram, завтра ВК или RSS. Удалили модуль-канал — постинг работает с
 * остальными; оставили только постинг — не отправляется ничего.
 *
 * The journal of what was already sent lives in a file, not in a database: a church site
 * has no database, and a duplicated reminder is worse than a missed one.
 * Журнал отправленного лежит в файле, а не в базе: у церковного сайта базы нет, а
 * повторное напоминание хуже пропущенного.
 */
declare(strict_types=1);

final class Posting
{
    /**
     * Default texts. A parish overrides them in the module settings.
     * Тексты по умолчанию. Приход переопределяет их в настройках модуля.
     *
     * Placeholders are the only thing a template may use: an unknown one stays as typed,
     * so a typo is visible in the published post instead of silently emptying a line.
     * Метки — единственное, что может использовать шаблон: неизвестная остаётся как
     * написана, поэтому опечатка видна в опубликованном посте, а не молча опустошает строку.
     */
    private const TEMPLATE_REMINDER = "{title}\n{date}, {time}\n{place}\n\n{description}";
    private const TEMPLATE_DIGEST = "{title}\n\n{items}";
    // Пост из данных другого модуля: заголовок, тело, адрес сайта. Метки те же,
    // что у рассылки, поэтому владельцу не нужно учить второй набор.
    // A post built from another module's data: heading, body, site address. The
    // placeholders are the ones a digest uses, so the owner learns no second set.
    private const TEMPLATE_POST = "{title}\n\n{body}\n\n{site}";

    /**
     * Gap between the days of a digest: two blank lines.
     * Просвет между днями рассылки: две пустые строки.
     *
     * One blank line proved too little: in the channel the days ran together into a
     * single solid block, and the schedule was hard to scan. Telegram keeps every
     * line break of the message text, so the gap has to be written out here.
     * Одной пустой строки оказалось мало: в канале дни сливались в сплошной блок, и
     * расписание трудно было просматривать. Telegram сохраняет каждый перевод
     * строки текста, поэтому просвет задаётся здесь.
     */
    private const DAY_GAP = "\n\n\n";

    /**
     * How many extra buttons a post may carry.
     * Сколько дополнительных кнопок может быть у поста.
     *
     * Telegram accepts more rows than this, but a post with a dozen buttons is
     * harder to read than one with three. The panel shows the same number, so an
     * edited list cannot promise more than the send will keep.
     * Telegram принимает больше рядов, но пост с десятком кнопок читать труднее,
     * чем с тремя. Панель показывает то же число, поэтому отредактированный
     * список не обещает больше, чем отправится.
     */
    public const MAX_BUTTONS = 8;

    /**
     * How many pictures one post may carry. Telegram takes ten photos in an album.
     * Сколько картинок может нести один пост. Telegram принимает десять фото в альбоме.
     */
    public const MAX_PICTURES = 10;

    /**
     * Run one publication pass. Returns a one-line report for the cron log.
     * Один проход публикации. Возвращает строку отчёта для журнала cron.
     *
     * @param array<string, mixed> $ctx
     */
    public static function run(array $ctx, callable $out): string
    {
        $settings = self::settings();
        $channels = (array)($ctx['channels'] ?? []);
        if ($channels === []) {
            $out('posting: no channels installed, nothing to publish into');
            return 'no channels';
        }

        $now = $ctx['now'] instanceof DateTimeImmutable ? $ctx['now'] : new DateTimeImmutable('now', Config::timezone());
        $events = array_values(array_filter(
            (array)($ctx['events'] ?? []),
            static fn(mixed $event): bool => is_array($event) && ($event['start'] ?? null) instanceof DateTimeImmutable
        ));

        $state = self::load($settings);
        $counters = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        $counters = self::reminders($events, $settings, $channels, $now, $state, $out, $counters);
        $counters = self::digest($events, $settings, $channels, $now, $state, $out, $counters);

        self::save($settings, $state, $now);

        $out(sprintf(
            'posting: %d sent, %d failed, %d already done',
            $counters['sent'],
            $counters['failed'],
            $counters['skipped']
        ));
        return $counters['failed'] === 0 ? 'ok' : 'with failures';
    }

    /**
     * Build the message a reminder or a digest would send, without sending it.
     * Собирает сообщение, которое отправило бы напоминание или рассылка, ничего не отправляя.
     *
     * The panel shows exactly this: the same template, the same placeholders, the same
     * buttons and the same page the button leads to. A preview that assembled the text its
     * own way would be a second implementation and would drift from the real one.
     * Панель показывает именно это: тот же шаблон, те же метки, те же кнопки и ту же
     * страницу, куда кнопка ведёт. Предпросмотр, собиравший текст по-своему, был бы
     * второй реализацией и разошёлся бы с настоящей.
     *
     * @param array<string, mixed> $ctx module context: events and the current time
     * @param array<string, mixed> $options event (uid) for a reminder, hours, days for a digest
     * @return array<string, mixed>|null null when there is nothing to show
     */
    public static function preview(array $ctx, string $kind, array $options = []): ?array
    {
        $settings = self::settings();
        // Виды постов, объявленные другими модулями: сбор на нужды и подобные.
        // Постинг не знает, кто их объявляет, — список приходит из ядра, поэтому
        // удалённый модуль уносит свой вид поста с собой, а в постинге не остаётся
        // ни одной строки, знающей его имя.
        // Post kinds declared by other modules: a needs appeal and the like. Posting
        // does not know who declares them — the list comes from the core, so a removed
        // module takes its post kind with it and no line here knows its name.
        if ($kind !== 'reminder' && $kind !== 'digest') {
            return self::custom($kind, $settings, $options);
        }
        $events = array_values(array_filter(
            (array)($ctx['events'] ?? []),
            static fn(mixed $event): bool => is_array($event) && ($event['start'] ?? null) instanceof DateTimeImmutable
        ));

        if ($kind === 'digest') {
            $digest = self::digestSettings($settings);
            $days = max(1, min(31, (int)($options['days'] ?? ($digest['days'] ?? 7))));
            $now = $ctx['now'] instanceof DateTimeImmutable
                ? $ctx['now']
                : new DateTimeImmutable('now', Config::timezone());
            $until = $now->modify('+' . $days . ' days')->setTime(23, 59, 59);

            $minPriority = self::minPriority($settings);
            $items = [];
            foreach ($events as $event) {
                if ($event['start'] < $now || $event['start'] > $until) {
                    continue;
                }
                // Предпросмотр обязан показывать то же, что уйдёт: иначе владелец
                // видел бы в панели событие, которое рассылка молча пропустит.
                // The preview must show what will actually go out: otherwise the
                // owner would see an event in the panel that the digest silently
                // drops.
                if (self::priorityOf($event) < $minPriority) {
                    continue;
                }
                $items[] = $event;
            }
            if ($items === []) {
                return null;
            }
            $vars = [
                'title' => trim((string)($digest['title'] ?? '')) ?: Lang::t('posting.digestTitle', ['days' => $days]),
                'items' => self::digestItems($items),
                'site' => self::site(),
            ];
            $template = self::template($settings, 'template_digest', self::TEMPLATE_DIGEST);
            $message = [
                'text' => self::plain($vars, $template),
                'html' => self::html($vars, $template),
                'url' => self::site(),
                'url_label' => Lang::t('posting.schedule'),
                'buttons' => self::buttons($settings, 'digest'),
                'image' => self::poster($items[0], $settings),
                'items' => count($items),
            ];
            return self::withOverrides($message, $options);
        }

        $uid = (string)($options['event'] ?? '');
        $event = null;
        foreach ($events as $candidate) {
            if ((string)($candidate['uid'] ?? '') === $uid) {
                $event = $candidate;
                break;
            }
        }
        // Пустой идентификатор — берём ближайшее событие: панель открывают, чтобы
        // посмотреть, как выглядит шаблон, а не чтобы выбрать из двухсот строк.
        // An empty id means the nearest event: the panel is opened to see how a template
        // looks, not to pick from two hundred rows.
        if ($event === null) {
            $event = $events[0] ?? null;
        }
        if ($event === null) {
            return null;
        }

        $hours = max(1, (int)($options['hours'] ?? 24));
        $vars = self::reminderVars($event, $hours, $settings);
        $template = self::template($settings, 'template_reminder', self::TEMPLATE_REMINDER);
        $message = [
            'text' => self::plain($vars, $template),
            'html' => self::html($vars, $template),
            'url' => self::eventPage($event),
            'url_label' => Lang::t('posting.more'),
            'buttons' => self::buttons($settings),
            'image' => self::poster($event, $settings),
        ];
        return self::withOverrides($message, $options);
    }

    /**
     * Every kind of post the panel can offer: the two built-in ones plus what modules
     * declare. The panel builds its list from this, so it never holds a module name.
     * Все виды постов, которые может предложить панель: два встроенных плюс то, что
     * объявляют модули. Панель строит список отсюда и не держит ни одного имени модуля.
     *
     * @return array<string, string> kind => label
     */
    public static function postKinds(): array
    {
        $kinds = [
            'reminder' => Lang::t('posting.kindReminder'),
            'digest' => Lang::t('posting.kindDigest'),
        ];
        foreach (Modules::instance()->posts() as $id => $preset) {
            $kinds[(string)$id] = (string)$preset['label'];
        }
        return $kinds;
    }

    /**
     * A post built from another module's data — the parish needs, a notice.
     * Пост из данных другого модуля: нужды общины, объявление.
     *
     * The data comes from the declaring module through the core: this method never reads
     * that module's files and never names it. The preset returns a heading, a body, an
     * optional link and an optional picture; the rendering, the template and the buttons
     * stay here, so a custom post looks like any other.
     * Данные приходят от объявившего модуля через ядро: этот метод не читает его файлы и
     * не называет его. Пресет возвращает заголовок, тело, необязательную ссылку и
     * необязательную картинку; сборка, шаблон и кнопки остаются здесь, поэтому свой пост
     * выглядит как любой другой.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null null when the module has nothing to publish
     */
    private static function custom(string $kind, array $settings, array $options): ?array
    {
        $presets = Modules::instance()->posts();
        $preset = $presets[$kind] ?? null;
        if (!is_array($preset)) {
            return null;
        }
        // Сбой чужого модуля не должен ронять панель: он попадает в журнал, а
        // предпросмотр честно сообщает, что показывать нечего.
        // A failure inside a foreign module must not break the panel: it goes to the log
        // and the preview honestly says there is nothing to show.
        try {
            $vars = ($preset['vars'])((array)($preset['context'] ?? []));
        } catch (Throwable $e) {
            Modules::instance()->log('posting: post kind ' . $kind . ' failed: ' . $e->getMessage());
            return null;
        }
        if (!is_array($vars)) {
            return null;
        }
        $title = trim((string)($vars['title'] ?? ''));
        $body = trim((string)($vars['body'] ?? ''));
        if ($title === '' && $body === '') {
            return null;
        }
        $placeholders = [
            'title' => $title,
            'body' => $body,
            'site' => self::site(),
        ];
        $template = self::template($settings, 'template_post', self::TEMPLATE_POST);
        $url = trim((string)($vars['url'] ?? ''));
        $message = [
            'text' => self::plain($placeholders, $template),
            'html' => self::html($placeholders, $template),
            'url' => preg_match('~^https?://~i', $url) === 1 ? $url : self::site(),
            'url_label' => trim((string)($vars['url_label'] ?? '')) ?: Lang::t('posting.more'),
            // Свой пост — объявление вне расписания, поэтому кнопки у него только
            // общие: календарная ссылка и «как добраться» здесь были бы не к месту.
            // A custom post is an announcement outside the schedule, so it carries the
            // shared buttons only: a calendar link and directions would be out of place.
            'buttons' => array_slice(self::parseButtons((string)($settings['extra_buttons'] ?? '')), 0, self::MAX_BUTTONS),
            'image' => trim((string)($vars['image'] ?? '')),
        ];
        return self::withOverrides($message, $options);
    }

    /**
     * Apply the panel's per-post edits to a built message.
     * Применяет правки панели к собранному сообщению.
     *
     * The owner edits buttons and the main link for one post without changing the
     * module settings: a trip sign-up form is needed once, not every week. An
     * edited list replaces the configured one entirely — a half-merged list would
     * make the panel's "what you see is what is sent" promise false.
     * Владелец правит кнопки и основную ссылку одного поста, не меняя настройки
     * модуля: форма записи на выезд нужна один раз, а не каждую неделю.
     * Отредактированный список заменяет настроенный целиком — частично слитый
     * список сделал бы обещание панели «что видно, то и уйдёт» ложным.
     *
     * @param array<string, mixed> $message
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private static function withOverrides(array $message, array $options): array
    {
        if (array_key_exists('buttons', $options)) {
            $message['buttons'] = self::parseButtons((string)$options['buttons']);
        }
        $url = trim((string)($options['url'] ?? ''));
        if ($url !== '' && preg_match('~^https?://~i', $url) === 1) {
            $message['url'] = $url;
            $label = trim((string)($options['url_label'] ?? ''));
            if ($label !== '') {
                $message['url_label'] = mb_substr($label, 0, 64);
            }
        }
        // Картинку тоже можно подменить для одного поста: у прихода одна афиша на
        // неделю и другая на выезд. Пустое значение убирает картинку, поэтому ключ
        // проверяется по наличию, а не по непустоте.
        // The picture is editable for a single post too: a parish has one poster for the
        // week and another for a trip. An empty value removes the picture, so the key is
        // checked for presence rather than for being non-empty.
        if (array_key_exists('images', $options)) {
            $list = self::pictures($options['images']);
            $message['image'] = $list[0] ?? '';
            $message['images'] = $list;
        } elseif (array_key_exists('image', $options)) {
            $single = self::picture((string)$options['image']);
            $message['image'] = $single;
            $message['images'] = $single !== '' ? [$single] : [];
        }
        // Подпись к картинке: она уходит в alt и видна там, где картинка не
        // загрузилась или её читает программа.
        // A caption for the picture: it goes into alt and is seen where the picture did
        // not load or is read by software.
        $alt = trim((string)($options['image_alt'] ?? ''));
        if ($alt !== '') {
            $message['image_alt'] = mb_substr($alt, 0, 200);
        }
        // Список картинок всегда есть в сообщении: каналы читают только его, а
        // одиночная картинка из пресета или настроек становится списком из одной.
        // The picture list is always present in the message: channels read only
        // it, and a single picture from a preset or settings becomes a one-item list.
        $message['images'] = self::pictures($message['images'] ?? ($message['image'] ?? ''));
        return $message;
    }

    /**
     * A picture path from the panel: a file inside the site or an http(s) address.
     * Путь к картинке из панели: файл внутри сайта или адрес http(s).
     *
     * A local path must exist and must not climb out of the site folder: the sender
     * opens that path, and a careless entry would let it read anything the web user
     * can read. ".." and a leading slash are therefore refused rather than guessed at.
     * Локальный путь должен существовать и не выходить за папку сайта: отправитель
     * открывает этот путь, и небрежная запись позволила бы прочитать всё, что доступно
     * веб-пользователю. Поэтому «..» и ведущий слеш отклоняются, а не толкуются.
     */
    private static function picture(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $value) === 1) {
            return $value;
        }
        $value = ltrim($value, '/');
        if ($value === '' || str_contains($value, '..')) {
            return '';
        }
        return is_file(BASE_PATH . '/' . $value) ? $value : '';
    }

    /**
     * A list of pictures for one post.
     * Список картинок одного поста.
     *
     * Accepts what the panel sends: a list from the browser, a newline-separated
     * string or a single value. Every entry goes through picture(), so a local
     * path must exist and an address must be http(s); duplicates are dropped and
     * the list is cut at MAX_PICTURES.
     * Принимает то, что присылает панель: список из браузера, строку с
     * переводами строк или одно значение. Каждая запись проходит через picture(),
     * поэтому локальный путь должен существовать, а адрес — быть http(s);
     * повторы отбрасываются, список обрезается по MAX_PICTURES.
     *
     * @return list<string>
     */
    public static function pictures(mixed $value): array
    {
        $raw = [];
        if (is_array($value)) {
            $raw = $value;
        } elseif (is_string($value)) {
            $raw = preg_split('~\R~u', $value) ?: [];
        }
        $list = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                continue;
            }
            $path = self::picture($item);
            if ($path === '' || in_array($path, $list, true)) {
                continue;
            }
            $list[] = $path;
            if (count($list) >= self::MAX_PICTURES) {
                break;
            }
        }
        return $list;
    }

    /**
     * Folder for pictures uploaded through the control panel.
     * Папка для картинок, загруженных через панель управления.
     *
     * It lives inside the module rather than in the shared data/: a module keeps its
     * own files, and removing its folder takes its pictures with it.
     * Она лежит внутри модуля, а не в общей data/: модуль держит свои файлы, и
     * удаление его папки уносит картинки вместе с ним.
     */
    public const UPLOAD_DIR = 'modules/posting/uploads';

    /**
     * Store a picture uploaded from a phone or a computer.
     * Сохраняет картинку, загруженную с телефона или компьютера.
     *
     * The type comes from the file contents rather than from the name the browser
     * sent: getimagesize reads the header, so a PHP script renamed to .jpg is
     * refused. The stored name is generated here, so a name from the client never
     * reaches the disk.
     * Тип определяется по содержимому, а не по имени, которое прислал браузер:
     * getimagesize читает заголовок, поэтому PHP-скрипт, переименованный в .jpg,
     * отклоняется. Имя файла придумывается здесь, поэтому имя от клиента на диск
     * не попадает.
     *
     * @param array<string, mixed> $file one entry of $_FILES
     * @return array{ok: bool, path: string, detail: string}
     */
    public static function storeUpload(array $file): array
    {
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'path' => '', 'detail' => 'no file'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            // Текст ошибки PHP остаётся как есть: по коду видно, что случилось —
            // файл больше лимита сервера или загрузка оборвалась.
            // The PHP error text stays as is: its code tells what happened — the
            // file is over the server limit or the upload was interrupted.
            return ['ok' => false, 'path' => '', 'detail' => 'upload error ' . $error];
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);
        // Размер проверяется первым: иначе о слишком большом файле сообщалось бы
        // «нет временного файла», и владелец искал бы причину не там.
        // The size is checked first: otherwise an oversized file was reported as
        // "no temporary file", and the owner would look for the cause in the wrong
        // place.
        $limit = max(1, (int)Config::int('POSTER_MAX_KB', 5120)) * 1024;
        if ($size <= 0 || $size > $limit) {
            return ['ok' => false, 'path' => '', 'detail' => 'file size'];
        }
        if ($tmp === '' || !is_file($tmp)) {
            return ['ok' => false, 'path' => '', 'detail' => 'no temporary file'];
        }
        $info = @getimagesize($tmp);
        $extension = match ((int)($info[2] ?? 0)) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            IMAGETYPE_GIF => 'gif',
            default => '',
        };
        if ($extension === '') {
            return ['ok' => false, 'path' => '', 'detail' => 'not a picture'];
        }
        $dir = BASE_PATH . '/' . self::UPLOAD_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'path' => '', 'detail' => 'cannot create the folder'];
        }
        $hash = (string)@sha1_file($tmp);
        if ($hash === '') {
            try {
                $hash = bin2hex(random_bytes(8));
            } catch (Throwable) {
                $hash = (string)time();
            }
        }
        $name = date('Ymd') . '-' . substr($hash, 0, 12) . '.' . $extension;
        $target = $dir . '/' . $name;
        // В тестах файл приходит не через HTTP, поэтому move_uploaded_file
        // отказывает: тогда годится обычное перемещение.
        // In tests the file does not arrive over HTTP, so move_uploaded_file
        // refuses: a plain rename does there.
        $moved = is_uploaded_file($tmp) ? @move_uploaded_file($tmp, $target) : @rename($tmp, $target);
        if (!$moved) {
            return ['ok' => false, 'path' => '', 'detail' => 'cannot save the file'];
        }
        @chmod($target, 0644);
        return ['ok' => true, 'path' => self::UPLOAD_DIR . '/' . $name, 'detail' => $name];
    }

    /**
     * Whether a path points at a picture uploaded through the panel.
     * Указывает ли путь на картинку, загруженную через панель.
     */
    public static function isUploaded(string $path): bool
    {
        $path = ltrim(trim($path), '/');
        return $path !== ''
            && str_starts_with($path, self::UPLOAD_DIR . '/')
            && !str_contains($path, '..');
    }

    /**
     * Delete an uploaded picture. Anything else is left alone.
     * Удаляет загруженную картинку. Всё остальное не трогается.
     *
     * A file from the settings (a shared poster) stays: the owner did not upload it
     * for this post, and deleting it would break the next one.
     * Файл из настроек (общая афиша) остаётся: владелец не загружал его для этого
     * поста, и удаление сломало бы следующий.
     */
    public static function removeUpload(string $path): bool
    {
        if (!self::isUploaded($path)) {
            return false;
        }
        $file = BASE_PATH . '/' . ltrim($path, '/');
        return is_file($file) && @unlink($file);
    }

    /**
     * Drop uploaded pictures nobody used, so the folder does not grow forever.
     * Убирает загруженные картинки, которые не пригодились, чтобы папка не росла
     * бесконечно.
     *
     * A week by default: a picture chosen on Friday may be sent on Monday.
     * По умолчанию неделя: картинку, выбранную в пятницу, могут отправить в
     * понедельник.
     */
    public static function cleanUploads(int $maxAge = 604800): int
    {
        $dir = BASE_PATH . '/' . self::UPLOAD_DIR;
        if (!is_dir($dir)) {
            return 0;
        }
        $removed = 0;
        $limit = time() - max(3600, $maxAge);
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file) && (int)@filemtime($file) < $limit && @unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    /**
     * The priority of an event, zero when the feed carries none.
     * Важность события, ноль если в ленте её нет.
     *
     * @param array<string, mixed> $event
     */
    private static function priorityOf(array $event): int
    {
        return (int)($event['priority'] ?? 0);
    }

    /**
     * The priority floor from the settings, zero when unset.
     * Порог важности из настроек, ноль если не задан.
     *
     * @param array<string, mixed> $settings
     */
    private static function minPriority(array $settings): int
    {
        return max(0, (int)($settings['min_priority'] ?? 0));
    }

    /**
     * Reminders for single events: "in N hours" for each configured lead time.
     * Напоминания об отдельных событиях: «через N часов» для каждого настроенного срока.
     *
     * @param array<int, array<string, mixed>> $events
     * @param array<string, mixed> $settings
     * @param array<string, array<string, mixed>> $channels
     * @param array<string, int> $state
     * @param array{sent: int, failed: int, skipped: int} $counters
     * @return array{sent: int, failed: int, skipped: int}
     */
    private static function reminders(
        array $events,
        array $settings,
        array $channels,
        DateTimeImmutable $now,
        array &$state,
        callable $out,
        array $counters
    ): array {
        $reminders = (array)($settings['reminders'] ?? []);
        if ($reminders === []) {
            return $counters;
        }
        // Допуск: если cron не работал сутки, напоминание «за 24 часа» уже опоздало бы.
        // Слишком близкое к началу не отправляем — иначе «за сутки» придёт за двадцать минут.
        // A tolerance: if cron was down for a day, the "in 24 hours" reminder is already late.
        // One too close to the start is not sent — otherwise "in a day" arrives in twenty minutes.
        $minLead = max(0, (int)($settings['min_lead_minutes'] ?? 30)) * 60;
        // Порог важности: приход сам решает, что стоит анонсировать. У главного
        // блока сайта порог есть давно (FEATURED_MIN_PRIORITY), и без такого же
        // порога в соцсетях уходило всё подряд — включая мелкие объявления,
        // которые нужны только знающим.
        // A priority floor: the parish decides what deserves an announcement. The
        // main block of the site has had one for a long time (FEATURED_MIN_PRIORITY),
        // and without the same floor a social feed carried everything, including
        // small notices that only insiders need.
        $minPriority = self::minPriority($settings);

        foreach ($events as $event) {
            $start = $event['start'];
            $lead = $start->getTimestamp() - $now->getTimestamp();
            // Событие уже началось или закончилось — напоминать не о чем.
            // The event has started or ended — there is nothing to remind about.
            if ($lead <= 0) {
                continue;
            }
            if (self::priorityOf($event) < $minPriority) {
                continue;
            }

            foreach ($reminders as $reminder) {
                if (!is_array($reminder)) {
                    continue;
                }
                $hours = max(1, (int)($reminder['hours'] ?? 24));
                if ($lead > $hours * 3600) {
                    // Срок ещё не наступил.
                    // The time has not come yet.
                    continue;
                }
                if ($lead < $minLead) {
                    continue;
                }

                $key = 'reminder|' . $event['uid'] . '|' . $hours;
                $entry = $state[$key] ?? null;
                if ($entry !== null) {
                    // Успешная отправка закрывает вопрос навсегда; после трёх неудач сдаёмся,
                    // чтобы сломанный канал не получал попытку каждые пятнадцать минут.
                    // A successful publication closes the matter for good; after three failures
                    // we give up so a broken channel is not retried every fifteen minutes.
                    if ($entry['ok'] || $entry['tries'] >= 3) {
                        $counters['skipped']++;
                        continue;
                    }
                }

                $targets = self::targets($reminder);
                // Кнопка ведёт на страницу события: там время, место и описание,
                // которых в коротком напоминании нет. Своя ссылка события не
                // подходит — она может вести куда угодно, а читателю нужны
                // подробности.
                // The button leads to the event page: it carries the time, the
                // place and the description a short reminder omits. The event's
                // own link does not do — it may lead anywhere, while the reader
                // needs the details.
                $message = [
                    'text' => self::plain(self::reminderVars($event, $hours, $settings), self::template($settings, 'template_reminder', self::TEMPLATE_REMINDER)),
                    'html' => self::html(self::reminderVars($event, $hours, $settings), self::template($settings, 'template_reminder', self::TEMPLATE_REMINDER)),
                    'url' => self::eventPage($event),
                    'url_label' => Lang::t('posting.more'),
                    // Дополнительные кнопки задаёт владелец: «Как добраться»,
                    // «Пожертвовать», «Записаться». Основная кнопка на страницу
                    // события остаётся первой всегда.
                    // Extra buttons come from the owner: directions, donations, a
                    // sign-up form. The main button to the event page always
                    // stays first.
                    'buttons' => self::buttons($settings),
                    'image' => self::poster($event, $settings),
                ];

                [$ok, $failed] = self::deliver($message, $targets, $channels, $out, 'reminder ' . $hours . 'h: ' . $event['summary']);
                $counters['sent'] += $ok;
                $counters['failed'] += $failed;
                if ($ok > 0) {
                    $state[$key] = ['at' => $now->getTimestamp(), 'ok' => true, 'tries' => ($entry['tries'] ?? 0) + 1];
                } elseif ($failed > 0) {
                    // Неудача не закрывает напоминание: следующий запуск попробует снова,
                    // пока не исчерпает три попытки. Причина уже в отчёте.
                    // A failure does not close the reminder: the next run tries again until the
                    // three attempts are used up. The reason is already in the report.
                    $state[$key] = ['at' => $now->getTimestamp(), 'ok' => false, 'tries' => ($entry['tries'] ?? 0) + 1];
                }
            }
        }
        return $counters;
    }

    /**
     * The weekly digest: next N days in one post.
     * Дайджест на неделю: ближайшие N дней одним постом.
     *
     * @param array<int, array<string, mixed>> $events
     * @param array<string, mixed> $settings
     * @param array<string, array<string, mixed>> $channels
     * @param array<string, int> $state
     * @param array{sent: int, failed: int, skipped: int} $counters
     * @return array{sent: int, failed: int, skipped: int}
     */
    private static function digest(
        array $events,
        array $settings,
        array $channels,
        DateTimeImmutable $now,
        array &$state,
        callable $out,
        array $counters
    ): array {
        $digest = self::digestSettings($settings);
        if (empty($digest['enabled'])) {
            return $counters;
        }

        // День недели и час: рассылка выходит раз в неделю, а не при каждом запуске cron.
        // Day of week and hour: the digest goes out once a week, not on every cron run.
        $weekday = max(1, min(7, (int)($digest['weekday'] ?? 7)));
        $hour = max(0, min(23, (int)($digest['hour'] ?? 18)));
        if ((int)$now->format('N') !== $weekday || (int)$now->format('G') < $hour) {
            return $counters;
        }

        $key = 'digest|' . $now->format('Y-m-d');
        $entry = $state[$key] ?? null;
        // Рассылка выходит раз в сутки: успешная закрывает день, неудачная повторяется
        // при следующем запуске в тот же час.
        // The digest goes out once a day: a successful one closes the day, a failed one is
        // retried on the next run within the same hour.
        if ($entry !== null && ($entry['ok'] || $entry['tries'] >= 3)) {
            $counters['skipped']++;
            return $counters;
        }

        $days = max(1, min(31, (int)($digest['days'] ?? 7)));
        $until = $now->modify('+' . $days . ' days')->setTime(23, 59, 59);
        $minPriority = self::minPriority($settings);
        $items = [];
        foreach ($events as $event) {
            if ($event['start'] < $now || $event['start'] > $until) {
                continue;
            }
            // Мелкие объявления в рассылку не попадают: она приходит раз в неделю,
            // и место в ней дороже, чем в напоминании.
            // Small notices stay out of the digest: it comes once a week, and its
            // space is dearer than a reminder's.
            if (self::priorityOf($event) < $minPriority) {
                continue;
            }
            $items[] = $event;
        }
        if ($items === []) {
            // Пустой дайджест не публикуем: пост «на этой неделе ничего нет» выглядит
            // как сломанный сайт, а не как честная информация.
            // An empty digest is not published: a post saying "nothing this week" looks like a
            // broken site rather than honest information.
            $state[$key] = ['at' => $now->getTimestamp(), 'ok' => true, 'tries' => 1];
            $out('digest: nothing in the next ' . $days . ' days, skipped');
            $counters['skipped']++;
            return $counters;
        }

        $vars = [
            'title' => trim((string)($digest['title'] ?? '')) ?: Lang::t('posting.digestTitle', ['days' => $days]),
            'items' => self::digestItems($items),
            'site' => self::site(),
        ];
        $template = self::template($settings, 'template_digest', self::TEMPLATE_DIGEST);
        $message = [
            'text' => self::plain($vars, $template),
            'html' => self::html($vars, $template),
            'url' => self::site(),
            'url_label' => Lang::t('posting.schedule'),
            'image' => self::poster($items[0], $settings),
        ];

        $targets = self::targets($digest);
        [$ok, $failed] = self::deliver($message, $targets, $channels, $out, 'digest ' . $days . 'd');
        $counters['sent'] += $ok;
        $counters['failed'] += $failed;
        $state[$key] = [
            'at' => $now->getTimestamp(),
            'ok' => $ok > 0,
            'tries' => ($entry['tries'] ?? 0) + 1,
        ];
        return $counters;
    }

    /**
     * Send the message into every channel, for every requested target.
     * Отправляет сообщение в каждый канал для каждой запрошенной цели.
     *
     * A channel that reports failure does not stop the others: one broken network must not
     * block the rest.
     * Канал, сообщивший об ошибке, не останавливает остальные: одна сломанная сеть не должна
     * блокировать прочие.
     *
     * @param array<string, mixed> $message
     * @param array<int, mixed> $targets
     * @param array<string, array<string, mixed>> $channels
     * @return array{0: int, 1: int} [sent, failed]
     */
    private static function deliver(array $message, array $targets, array $channels, callable $out, string $what): array
    {
        $sent = 0;
        $failed = 0;
        foreach ($channels as $id => $channel) {
            $send = $channel['send'] ?? null;
            if (!is_callable($send)) {
                continue;
            }
            // Канал может не уметь часть целей: у ВК есть только стена, приходского
            // чата нет. Такая цель пропускается молча — иначе каждый пост в режиме
            // «канал и чат» давал бы ложную ошибку в журнале.
            // A channel may not serve every target: VK has a wall only and no parish
            // chat. Such a target is skipped silently — otherwise every post in the
            // "channel and chat" mode would put a false failure into the log.
            $supported = (array)($channel['targets'] ?? []);
            foreach ($targets as $target) {
                if ($supported !== [] && !in_array($target, $supported, true)) {
                    continue;
                }
                if (!is_string($target) || $target === '') {
                    continue;
                }
                $one = $message;
                $one['target'] = $target;
                try {
                    $result = (array)$send($one, (array)($channel['settings'] ?? []));
                } catch (Throwable $e) {
                    // Текст исключения может содержать токен или адрес — в журнал только тип.
                    // An exception message may carry a token or an address — only the type is logged.
                    $out($what . ' → ' . $id . '/' . $target . ': exception ' . get_class($e));
                    $failed++;
                    continue;
                }
                if (!empty($result['ok'])) {
                    $out($what . ' → ' . $id . '/' . $target . ': ok');
                    $sent++;
                } else {
                    $out($what . ' → ' . $id . '/' . $target . ': ' . (string)($result['detail'] ?? 'failed'));
                    $failed++;
                }
            }
        }
        return [$sent, $failed];
    }

    /**
     * Digest settings, flat or nested.
     * Настройки дайджеста — плоские или вложенные.
     *
     * The installer draws fields from a flat schema, so a settings file written by it has
     * flat keys. A hand-written file may group them; both are accepted, and the nested form
     * wins because it states the intent explicitly.
     * Установщик рисует поля по плоской схеме, поэтому записанный им файл настроек содержит
     * плоские ключи. Написанный руками файл может их группировать; принимаются оба варианта,
     * и вложенный важнее, потому что явно выражает намерение.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private static function digestSettings(array $settings): array
    {
        $nested = is_array($settings['digest'] ?? null) ? $settings['digest'] : [];
        $flat = [
            'enabled' => $settings['digest_enabled'] ?? false,
            'weekday' => $settings['digest_weekday'] ?? 7,
            'hour' => $settings['digest_hour'] ?? 18,
            'days' => $settings['digest_days'] ?? 7,
            'title' => $settings['digest_title'] ?? '',
            'target' => $settings['digest_target'] ?? 'channel',
        ];
        return $nested + $flat;
    }

    /**
     * Where a publication goes: the channel, the parish chat or both.
     * Куда идёт публикация: в канал, в приходской чат или и туда, и туда.
     *
     * A parish sets one word in the settings; the list of destinations is derived here, so
     * the settings stay readable and the channels keep receiving a uniform list.
     * Приход задаёт одно слово в настройках; список получателей выводится здесь, поэтому
     * настройки остаются читаемыми, а каналы получают единообразный список.
     *
     * @param array<string, mixed> $item
     * @return array<int, string>
     */
    private static function targets(array $item): array
    {
        $raw = $item['targets'] ?? null;
        if (is_array($raw)) {
            $clean = array_values(array_filter($raw, static fn(mixed $t): bool => is_string($t) && $t !== ''));
            return $clean === [] ? ['channel'] : $clean;
        }
        return match ((string)($item['target'] ?? 'channel')) {
            'chat' => ['chat'],
            'both' => ['channel', 'chat'],
            default => ['channel'],
        };
    }

    /**
     * Template from the settings, or the built-in one.
     * Шаблон из настроек или встроенный.
     *
     * @param array<string, mixed> $settings
     */
    private static function template(array $settings, string $key, string $default): string
    {
        $value = (string)($settings[$key] ?? '');
        return trim($value) === '' ? $default : $value;
    }

    /**
     * Extra buttons for a post, one per line as "Label | https://address".
     * Дополнительные кнопки к посту: по одной на строку «Подпись | адрес».
     *
     * The owner decides what they say: directions, a donation page, a sign-up
     * form. Only http(s) addresses are taken — a button is an href, and a
     * javascript: entry there would run in the channel's reader.
     * Что на них написано, решает владелец: дорога, пожертвования, запись.
     * Принимаются только адреса http(s): кнопка — это href, и запись
     * javascript: выполнилась бы у читателя канала.
     *
     * Telegram allows eight buttons, so the list is cut at eight.
     * Telegram разрешает восемь кнопок, поэтому список обрезается на восьми.
     *
     * @param array<string, mixed> $settings
     * @return list<array{text: string, url: string}>
     */
    private static function buttons(array $settings, string $kind = 'reminder'): array
    {
        $buttons = [];

        // Заранее объявленные ссылки идут первыми: «как добраться» под напоминанием,
        // «календарь» под рассылкой. Владельцу не нужно повторять адрес в общем списке.
        // Predeclared links come first: directions under a reminder, the calendar
        // under a digest. The owner does not have to repeat the address by hand.
        $named = $kind === 'digest'
            ? ['calendar_url' => 'posting.btn.calendar']
            : ['directions_url' => 'posting.btn.directions'];
        foreach ($named as $key => $labelKey) {
            $url = trim((string)($settings[$key] ?? ''));
            if (preg_match('~^https?://~i', $url) === 1) {
                $buttons[] = ['text' => Lang::t($labelKey), 'url' => $url];
            }
        }

        // Свои кнопки вида плюс устаревшее общее поле: приход, у которого адреса
        // уже вписаны в extra_buttons, не должен потерять их после обновления.
        // The kind-specific list plus the legacy shared field: a parish that already
        // wrote addresses into extra_buttons must not lose them on update.
        $raw = (string)($settings[$kind === 'digest' ? 'buttons_digest' : 'buttons_reminder'] ?? '')
            . "\n" . (string)($settings['extra_buttons'] ?? '');
        foreach (self::parseButtons($raw) as $button) {
            $buttons[] = $button;
            if (count($buttons) >= self::MAX_BUTTONS) {
                break;
            }
        }
        return $buttons;
    }

    /**
     * Turn "Label | https://address" lines into buttons.
     * Превращает строки «Подпись | https://адрес» в кнопки.
     *
     * Public because the control panel edits a post's buttons before sending it:
     * the panel must accept exactly what the publication itself accepts, or the
     * preview would promise a button the send drops.
     * Публичный, потому что панель правит кнопки поста перед отправкой: она
     * должна принимать ровно то же, что и сама публикация, иначе предпросмотр
     * обещал бы кнопку, которую отправка выбросит.
     *
     * @return list<array{text: string, url: string}>
     */
    public static function parseButtons(string $raw): array
    {
        $buttons = [];
        foreach (preg_split('~\R~u', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line, 2));
            $label = $parts[0];
            $url = $parts[1] ?? '';
            // Строка без разделителя считается ошибкой ввода, а не ссылкой:
            // подставлять туда подпись вместо адреса нельзя.
            // A line without the separator is a typo, not a link: the label must
            // not be mistaken for an address.
            if ($url === '' || preg_match('~^https?://~i', $url) !== 1) {
                continue;
            }
            // У Telegram подпись кнопки ограничена 64 символами, у ВК кнопок нет
            // вовсе — лишнее просто срезается.
            // Telegram caps a button label at 64 characters and VK has no buttons
            // at all — anything longer is simply cut.
            $label = mb_substr($label !== '' ? $label : $url, 0, 64);
            $buttons[] = ['text' => $label, 'url' => $url];
            if (count($buttons) >= self::MAX_BUTTONS) {
                break;
            }
        }
        return $buttons;
    }

    /**
     * Buttons of a post written back as editable lines.
     * Кнопки поста, записанные обратно редактируемыми строками.
     *
     * The panel fills its editor with this text, so what the owner sees is the
     * list that would actually be sent, not the raw settings behind it.
     * Панель заполняет этим текстом свой редактор, поэтому владелец видит тот
     * список, который действительно уйдёт, а не сырые настройки за ним.
     *
     * @param list<array{text: string, url: string}> $buttons
     */
    public static function buttonsToText(array $buttons): string
    {
        $lines = [];
        foreach ($buttons as $button) {
            $label = trim((string)($button['text'] ?? ''));
            $url = trim((string)($button['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $lines[] = ($label !== '' ? $label : $url) . ' | ' . $url;
        }
        return implode("\n", $lines);
    }

    /**
     * Placeholders for one event.
     * Метки для одного события.
     *
     * @param array<string, mixed> $event
     * @param array<string, mixed> $settings
     * @return array<string, string>
     */
    private static function reminderVars(array $event, int $hours, array $settings): array
    {
        $limit = max(0, (int)($settings['description_limit'] ?? 600));
        $description = (string)($event['description'] ?? '');
        if ($limit > 0 && mb_strlen($description) > $limit) {
            $description = mb_substr($description, 0, $limit) . '…';
        }
        return [
            'title' => (string)$event['summary'],
            'date' => Lang::dateFull($event['start']),
            'time' => Schedule::timeLabel($event),
            'place' => (string)($event['location'] ?? ''),
            'description' => $description,
            'hours' => (string)$hours,
            'site' => self::site(),
        ];
    }

    /**
     * Plain text from a template: empty placeholders leave no dangling blank line.
     * Простой текст из шаблона: пустая метка не оставляет висящей пустой строки.
     *
     * @param array<string, string> $vars
     */
    private static function plain(array $vars, string $template): string
    {
        // Метки в шаблоне записаны со скобками, поэтому и заменяются вместе со скобками:
        // strtr ищет точное вхождение, и «title» внутри «{title}» дало бы «{Молитвенный завтрак}».
        // Placeholders are written with braces, so they are replaced with the braces:
        // strtr looks for an exact occurrence, and "title" inside "{title}" would produce
        // "{Morning prayer}".
        $map = [];
        foreach ($vars as $name => $value) {
            // Пустая метка, стоящая на своей строке, убирает строку целиком: иначе
            // вместо одной пустой строки их остаётся две, и просвет выглядит случайным.
            // An empty placeholder alone on its line removes the whole line: otherwise one
            // blank line turns into two and the gap looks accidental.
            if ($value === '') {
                $template = str_replace('{' . $name . "}\n", '', $template);
            }
            $map['{' . $name . '}'] = $value;
        }
        $text = strtr($template, $map);
        // Четыре и больше переводов строки подряд — это след пустых меток, а не замысел.
        // Три оставлены намеренно: столько даёт просвет между днями рассылки.
        // Four or more line breaks in a row are the trace of empty placeholders, not
        // intent. Three are kept on purpose: that is the gap between the days of a digest.
        $text = (string)preg_replace("~\n{4,}~", self::DAY_GAP, $text);
        return trim($text);
    }

    /**
     * The same text with the title in bold and the venue in italics.
     * Тот же текст, но заголовок жирным, а место курсивом.
     *
     * Every substituted value is escaped: a feed may contain a `<` that must not become markup.
     * Каждое подставленное значение экранируется: в потоке может быть `<`, который не должен
     * стать разметкой.
     *
     * @param array<string, string> $vars
     */
    private static function html(array $vars, string $template): string
    {
        // Собираем из уже экранированных значений: в названии события из чужого календаря
        // может стоять «<», и он не должен стать разметкой.
        // Built from the already escaped values: a title from a foreign calendar may contain
        // "<", and it must not become markup.
        $escaped = self::escapeValues($vars);
        $text = self::plain($escaped, $template);
        $lines = explode("\n", $text);
        if ($lines !== [] && $lines[0] !== '') {
            $lines[0] = '<b>' . $lines[0] . '</b>';
        }
        $place = $escaped['place'] ?? '';
        if ($place !== '') {
            foreach ($lines as $index => $line) {
                if ($line === $place) {
                    $lines[$index] = '<i>' . $line . '</i>';
                }
            }
        }
        return implode("\n", $lines);
    }

    /**
     * Same as plain(), but escaping the substituted values for HTML.
     * То же, что plain(), но с экранированием подставленных значений для HTML.
     *
     * @param array<string, string> $vars
     */
    public static function escapeValues(array $vars): array
    {
        $out = [];
        foreach ($vars as $key => $value) {
            $out[$key] = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        return $out;
    }

    /**
     * Digest body: one block per day.
     * Тело дайджеста: блок на каждый день.
     *
     * @param array<int, array<string, mixed>> $items
     */
    private static function digestItems(array $items): string
    {
        $byDay = [];
        foreach ($items as $event) {
            $byDay[$event['start']->format('Y-m-d')][] = $event;
        }
        $blocks = [];
        foreach ($byDay as $day => $dayEvents) {
            $date = new DateTimeImmutable($day, Config::timezone());
            $lines = [Lang::dateFull($date)];
            foreach ($dayEvents as $event) {
                $line = Schedule::timeLabel($event) . ' ' . $event['summary'];
                if (($event['location'] ?? '') !== '') {
                    // Тире-разделитель вместо запятой: в названии запятая встречается чаще.
                    // A dash rather than a comma: a comma occurs in titles more often.
                    $line .= ' — ' . $event['location'];
                }
                $lines[] = '  ' . $line;
            }
            $blocks[] = implode("\n", $lines);
        }
        return implode(self::DAY_GAP, $blocks);
    }

    /**
     * Poster for an event: its own picture if present, otherwise the shared one.
     * Афиша события: своя картинка, если есть, иначе общая.
     *
     * The file name is the event UID, so a parish only has to drop `data/posters/<uid>.jpg`
     * to give one service its own picture, without any settings and without a generator.
     * Имя файла — UID события, поэтому приходу достаточно положить `data/posters/<uid>.jpg`,
     * чтобы у одной службы была своя картинка: без настроек и без генератора.
     *
     * @param array<string, mixed> $event
     * @param array<string, mixed> $settings
     */
    private static function poster(array $event, array $settings): string
    {
        // Афиши живут в папке модуля: удалили модуль — ушли и картинки. Старую
        // папку data/posters проверяем тоже: приход мог положить файлы туда до
        // обновления движка, и терять их при обновлении нельзя.
        // Posters live in the module folder: remove the module and the pictures go
        // with it. The old data/posters folder is checked as well: a parish may
        // have put files there before the engine update, and an update must not
        // lose them.
        $dir = trim((string)($settings['poster_dir'] ?? 'modules/posting/posters'), '/');
        $dirs = [];
        if ($dir !== '' && !str_contains($dir, '..')) {
            $dirs[] = $dir;
        }
        if (!in_array('data/posters', $dirs, true)) {
            $dirs[] = 'data/posters';
        }
        $uid = (string)($event['uid'] ?? '');
        // UID приходит из чужого файла: в имени допустимы только безопасные символы.
        // The UID comes from a foreign file: only safe characters are allowed in a name.
        $safe = (string)preg_replace('~[^A-Za-z0-9_-]~', '', $uid);
        if ($safe !== '') {
            foreach ($dirs as $candidateDir) {
                foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
                    $candidate = BASE_PATH . '/' . $candidateDir . '/' . $safe . '.' . $extension;
                    if (is_file($candidate)) {
                        return $candidateDir . '/' . $safe . '.' . $extension;
                    }
                }
            }
        }
        $shared = trim((string)($settings['poster'] ?? ''));
        if ($shared === '') {
            return '';
        }
        // Адрес http(s) возвращается как есть: картинку скачивает Telegram, а
        // is_file() на адресе всегда false — из-за этого афиша по ссылке раньше
        // молча терялась.
        // An http(s) address is returned as is: Telegram fetches the picture, and
        // is_file() on an address is always false — that is why a poster given as a
        // link used to be lost silently.
        if (preg_match('~^https?://~i', $shared) === 1) {
            return $shared;
        }
        return is_file(BASE_PATH . '/' . ltrim($shared, '/')) ? $shared : '';
    }

    /**
     * Public site address for links inside a post.
     * Публичный адрес сайта для ссылок внутри поста.
     */
    private static function site(): string
    {
        return rtrim(Config::string('SITE_URL'), '/');
    }

    /**
     * Address of one event on the site, built the way the engine builds it.
     * Адрес одного события на сайте, собранный так же, как его строит движок.
     *
     * The id is taken from Schedule, not invented here: the button must open the
     * very event the post announces, including one occurrence of a repeating
     * event.
     * Идентификатор берётся из Schedule, а не придумывается здесь: кнопка должна
     * открывать именно то событие, о котором пост, включая одно вхождение
     * повторяющегося.
     */
    private static function eventPage(array $event): string
    {
        $site = self::site();
        return $site === '' ? '' : $site . '/?e=' . Schedule::eventId($event);
    }

    /**
     * @return array<string, mixed>
     */
    private static function settings(): array
    {
        $file = __DIR__ . '/../config.php';
        if (!is_file($file)) {
            return [];
        }
        $settings = require $file;
        return is_array($settings) ? $settings : [];
    }

    /**
     * The journal: key => unix time of the publication.
     * Журнал: ключ => время публикации.
     *
     * A broken or unreadable file is treated as empty: a lost journal means a possible repeat,
     * which is better than a site that stops publishing.
     * Битый или нечитаемый файл считается пустым: потерянный журнал означает возможный повтор,
     * и это лучше сайта, который перестал публиковать.
     *
     * @param array<string, mixed> $settings
     * @return array<string, array{at: int, ok: bool, tries: int}>
     */
    private static function load(array $settings): array
    {
        $file = self::stateFile($settings);
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($file), true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if (is_array($value) && isset($value['at'])) {
                $out[$key] = [
                    'at' => (int)$value['at'],
                    'ok' => !empty($value['ok']),
                    'tries' => max(1, (int)($value['tries'] ?? 1)),
                ];
                continue;
            }
            // Старый формат: одно число, всегда успешная отправка.
            // The old format: a single number, always a successful publication.
            if (is_numeric($value)) {
                $out[$key] = ['at' => (int)$value, 'ok' => true, 'tries' => 1];
            }
        }
        return $out;
    }

    /**
     * Write the journal, dropping entries older than 90 days.
     * Записывает журнал, выбрасывая записи старше 90 дней.
     *
     * @param array<string, mixed> $settings
     * @param array<string, array{at: int, ok: bool, tries: int}> $state
     */
    private static function save(array $settings, array $state, DateTimeImmutable $now): void
    {
        $cut = $now->getTimestamp() - 90 * 86400;
        foreach ($state as $key => $entry) {
            if ($entry['at'] < $cut) {
                unset($state[$key]);
            }
        }
        $file = self::stateFile($settings);
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false) {
            return;
        }
        // Через временный файл: оборванная запись не должна оставить половину журнала.
        // Through a temporary file: an interrupted write must not leave half a journal.
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $json, LOCK_EX) !== false) {
            @rename($tmp, $file);
        } else {
            @unlink($tmp);
        }
    }

    /**
     * @param array<string, mixed> $settings
     */
    private static function stateFile(array $settings): string
    {
        // Журнал лежит в папке модуля: удалили модуль — унесли и его данные.
        // Раньше он писался в data/, то есть в общую папку сайта, и модуль
        // оставлял за собой файл, о котором движок ничего не знал.
        // The journal lives in the module folder: remove the module and its data
        // goes with it. It used to be written into data/, the shared folder of
        // the site, leaving a file behind that the engine knew nothing about.
        $default = 'modules/posting/state.json';
        $legacy = 'data/posting-state.json';
        $path = trim((string)($settings['state_file'] ?? $default));
        if ($path === '' || str_contains($path, '..')) {
            $path = $default;
        }
        $file = BASE_PATH . '/' . ltrim($path, '/');
        // Старый журнал переносим один раз: без него уже опубликованные
        // напоминания ушли бы заново.
        // The old journal is carried over once: without it the reminders that
        // have already gone out would repeat.
        if ($path === $default && !is_file($file) && is_file(BASE_PATH . '/' . $legacy)) {
            $dir = dirname($file);
            if (is_dir($dir) || @mkdir($dir, 0755, true)) {
                @copy(BASE_PATH . '/' . $legacy, $file);
            }
        }
        return $file;
    }
}
