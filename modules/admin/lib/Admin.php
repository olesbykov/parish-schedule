<?php
/**
 * The control panel: who is signed in, which module is being edited, what happens next.
 * Панель управления: кто вошёл, какой модуль правится и что произойдёт дальше.
 *
 * It is a module like any other: the panel reads the same manifests, the same settings files
 * and the same publication channels the site itself uses. Nothing here is a second system.
 * Это модуль, как и все остальные: панель читает те же манифесты, те же файлы настроек и
 * те же каналы публикации, что и сам сайт. Ничего из этого не является второй системой.
 */
declare(strict_types=1);

require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/Settings.php';

final class Admin
{
    /**
     * The whole panel, as page body.
     * Вся панель как тело страницы.
     *
     * @param array<string, mixed> $ctx module context from the core
     */
    public static function page(array $ctx): string
    {
        Auth::start();

        // Действия выполняются до вывода: иначе заголовок Location уже не отправить.
        // Actions run before any output: otherwise a Location header can no longer be sent.
        $action = $_POST['action'] ?? null;
        if (is_string($action) && $action !== '') {
            self::handle($action, $ctx);
            self::redirect(self::back());
        }

        if (!Auth::check()) {
            return View::module('admin', 'login', [
                'configured' => Auth::configured(),
                'csrf' => Auth::csrf(),
                'flash' => self::takeFlash(),
                'locked' => Auth::lockedUntil(),
            ]);
        }

        $manifests = Modules::instance()->manifests();
        $tab = self::tab();
        $id = self::moduleId();
        $data = [
            'csrf' => Auth::csrf(),
            'flash' => self::takeFlash(),
            'tab' => $tab,
            'modules' => self::moduleList($manifests),
            'engine' => defined('ENGINE_VERSION') ? (string)ENGINE_VERSION : '',
            'site' => Config::siteName(),
            'overview' => self::overview(),
            'id' => $id,
        ];

        if ($tab === 'module' && $id !== '') {
            $manifest = $manifests[$id] ?? null;
            if ($manifest === null) {
                return View::module('admin', 'admin', $data + ['error' => 'модуль не найден']);
            }
            $data['manifest'] = $manifest;
            $data['name'] = Schema::label($manifest['name'] ?? $id);
            $data['version'] = (string)($manifest['version'] ?? '');
            $data['schema_html'] = Schema::render((array)($manifest['schema'] ?? []), Settings::read($id));
            $data['settings_path'] = 'modules/' . $id . '/config.php';
            $data['has_file'] = is_file(Settings::path($id));
        }

        if ($tab === 'preview') {
            $data += self::preview($ctx);
        }

        return View::module('admin', 'admin', $data);
    }

    /**
     * One POST action. Every branch checks the token first.
     * Одно действие POST. Каждая ветка сначала проверяет токен.
     *
     * @param array<string, mixed> $ctx
     */
    private static function handle(string $action, array $ctx): void
    {
        if ($action === 'login') {
            $result = Auth::attempt((string)($_POST['login'] ?? ''), (string)($_POST['password'] ?? ''));
            self::flash($result['ok'], $result['detail']);
            return;
        }

        // Дальше всё требует входа: иначе чужой запрос мог бы править настройки.
        // Everything below requires a signed-in user: otherwise a foreign request could edit settings.
        if (!Auth::check()) {
            self::flash(false, Lang::t('admin.err.auth'));
            return;
        }
        if (!Auth::csrfOk($_POST['csrf'] ?? null)) {
            // Истёкшая сессия — самая частая причина: форма открыта вчера, токен уже другой.
            // An expired session is the usual cause: the form was opened yesterday, the token differs.
            self::flash(false, Lang::t('admin.err.csrf'));
            return;
        }

        switch ($action) {
            case 'logout':
                Auth::logout();
                return;

            case 'save':
                self::save($ctx);
                return;

            case 'check-telegram':
                self::checkTelegram();
                return;

            case 'test-send':
                self::testSend($ctx);
                return;

            case 'run-posting':
                self::runPosting($ctx);
                return;
        }
    }

    /**
     * Save one module's settings.
     * Сохраняет настройки одного модуля.
     *
     * @param array<string, mixed> $ctx
     */
    private static function save(array $ctx): void
    {
        $id = self::moduleId();
        $manifest = Modules::instance()->manifests()[$id] ?? null;
        if ($manifest === null) {
            self::flash(false, 'модуль не найден');
            return;
        }
        $schema = (array)($manifest['schema'] ?? []);
        $current = Settings::read($id);
        $submitted = $_POST['settings'] ?? [];
        $values = Schema::collect($schema, is_array($submitted) ? $submitted : [], $current);

        // Пароль панели хранится только хешем: открытый пароль в файле — подарок тому,
        // кто получит доступ к папке.
        // The panel password is stored as a hash only: a plain password in the file is a gift
        // to anyone who gets into the folder.
        if ($id === 'admin' && isset($values['password']) && (string)$values['password'] !== '') {
            $values['password_hash'] = password_hash((string)$values['password'], PASSWORD_DEFAULT);
        }
        unset($values['password']);

        // Незнакомые схеме ключи сохраняются: их мог дописать человек руками.
        // Keys the schema does not know are kept: a person may have written them by hand.
        $merged = array_replace($current, $values);
        $result = Settings::write($id, $merged);
        self::flash($result['ok'], $result['ok']
            ? Lang::t('admin.saved', ['module' => $id])
            : $result['detail']);
    }

    /**
     * Ask Telegram whether the token works, without publishing anything.
     * Спрашивает у Telegram, работает ли токен, ничего не публикуя.
     */
    private static function checkTelegram(): void
    {
        $settings = Settings::read('social-telegram');
        $token = trim((string)($settings['token'] ?? ''));
        if ($token === '') {
            self::flash(false, Lang::t('admin.tg.notoken'));
            return;
        }
        require_once BASE_PATH . '/modules/social-telegram/lib/Telegram.php';
        $result = Telegram::check($token);
        self::flash($result['ok'], $result['ok'] ? Lang::t('admin.tg.ok') : Lang::t('admin.tg.fail') . ': ' . $result['detail']);
    }

    /**
     * Build a sample message and send it to the channel.
     * Собирает пример сообщения и отправляет его в канал.
     *
     * @param array<string, mixed> $ctx
     */
    private static function testSend(array $ctx): void
    {
        require_once BASE_PATH . '/modules/posting/lib/Posting.php';
        // Тип берётся из формы: раньше здесь всегда стоял «reminder», и выбранная
        // в предпросмотре рассылка уходила в канал как напоминание об одном событии.
        // The kind comes from the form: it used to be hard-wired to "reminder", so a
        // digest chosen in the preview went out as a single-event reminder.
        $kind = (string)($_POST['kind'] ?? 'reminder');
        if ($kind !== 'digest') {
            $kind = 'reminder';
        }
        $eventId = (string)($_POST['event'] ?? '');
        $hours = max(1, (int)($_POST['hours'] ?? 24));
        $days = max(1, min(31, (int)($_POST['days'] ?? 7)));
        $message = Posting::preview($ctx, $kind, ['event' => $eventId, 'hours' => $hours, 'days' => $days]);
        if ($message === null) {
            self::flash(false, Lang::t('admin.prev.noevent'));
            return;
        }
        $channels = Modules::instance()->channels();
        $channel = $channels['social-telegram'] ?? null;
        if ($channel === null || !is_callable($channel['send'] ?? null)) {
            self::flash(false, Lang::t('admin.tg.notoken'));
            return;
        }
        $message['target'] = 'channel';
        /** @var array{ok: bool, detail: string} $result */
        $result = ($channel['send'])($message, $channel['settings'] ?? []);
        self::flash((bool)$result['ok'], $result['ok'] ? Lang::t('admin.tg.sent') : Lang::t('admin.tg.fail') . ': ' . $result['detail']);
    }

    /**
     * Run the real publication job once.
     * Запускает настоящую задачу публикации один раз.
     *
     * @param array<string, mixed> $ctx
     */
    private static function runPosting(array $ctx): void
    {
        $task = Modules::instance()->tasks()['posting:run'] ?? null;
        if ($task === null) {
            self::flash(false, Lang::t('admin.posting.missing'));
            return;
        }
        $lines = [];
        $report = ($task['run'])(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        }, $ctx);
        self::flash(true, Lang::t('admin.posting.report') . ': ' . $report . ' — ' . implode('; ', array_slice($lines, -6)));
    }

    /**
     * Preview state for the "message" tab.
     * Состояние предпросмотра для вкладки «Сообщение».
     *
     * @param array<string, mixed> $ctx
     * @return array<string, mixed>
     */
    private static function preview(array $ctx): array
    {
        $events = [];
        foreach ((array)($ctx['events'] ?? []) as $event) {
            if (!is_array($event) || !isset($event['start'])) {
                continue;
            }
            $events[] = $event;
        }
        // Ближайшие двенадцать: выбирать из двухсот событий в списке неудобно, а дальние
        // для проверки шаблона не нужны.
        // The next twelve: choosing from two hundred events is awkward, and distant ones do
        // not help check a template.
        $events = array_slice($events, 0, 12);

        $selected = (string)($_GET['event'] ?? ($events[0]['uid'] ?? ''));
        $hours = max(1, (int)($_GET['hours'] ?? 24));
        $days = max(1, min(31, (int)($_GET['days'] ?? 7)));
        $kind = (string)($_GET['kind'] ?? 'reminder');
        if ($kind !== 'digest') {
            $kind = 'reminder';
        }

        require_once BASE_PATH . '/modules/posting/lib/Posting.php';
        $message = Posting::preview($ctx, $kind, ['event' => $selected, 'hours' => $hours, 'days' => $days]);

        return [
            'events' => $events,
            'selected' => $selected,
            'hours' => $hours,
            'days' => $days,
            'kind' => $kind,
            'message' => $message,
            'rich' => !empty(Settings::read('social-telegram')['rich']),
            'csrfless' => true,
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $manifests
     * @return list<array{id: string, name: string, version: string, configured: bool, settings: int}>
     */
    private static function moduleList(array $manifests): array
    {
        $list = [];
        foreach ($manifests as $id => $manifest) {
            $settings = (array)($manifest['schema'] ?? []);
            $list[] = [
                'id' => (string)$id,
                'name' => Schema::label($manifest['name'] ?? $id),
                'version' => (string)($manifest['version'] ?? ''),
                'configured' => is_file(Settings::path((string)$id)),
                'settings' => count($settings),
            ];
        }
        return $list;
    }

    /**
     * Numbers a parish administrator actually asks about.
     * Цифры, о которых приходской администратор действительно спрашивает.
     *
     * @return array<string, string>
     */
    private static function overview(): array
    {
        $cache = Config::path('cache');
        $ics = $cache . '/calendar.ics';
        $checked = $cache . '/calendar.checked';
        $stateFile = BASE_PATH . '/data/posting-state.json';

        $journal = ['total' => '0', 'last' => '—'];
        if (is_file($stateFile)) {
            $decoded = json_decode((string)@file_get_contents($stateFile), true);
            if (is_array($decoded)) {
                $journal['total'] = (string)count($decoded);
                $last = 0;
                foreach ($decoded as $entry) {
                    $at = is_array($entry) ? (int)($entry['at'] ?? 0) : (int)$entry;
                    $last = max($last, $at);
                }
                if ($last > 0) {
                    $journal['last'] = (new DateTimeImmutable('@' . $last))
                        ->setTimezone(Config::timezone())
                        ->format('d.m.Y H:i');
                }
            }
        }

        $channels = [];
        foreach (Modules::instance()->channels() as $channel) {
            $channels[] = $channel['label'];
        }

        return [
            'calendar' => is_file($ics)
                ? (new DateTimeImmutable('@' . (int)filemtime($ics)))->setTimezone(Config::timezone())->format('d.m.Y H:i')
                : Lang::t('admin.over.nofeed'),
            'checked' => is_file($checked)
                ? (new DateTimeImmutable('@' . (int)filemtime($checked)))->setTimezone(Config::timezone())->format('d.m.Y H:i')
                : '—',
            'journal' => $journal['total'] . ' · ' . $journal['last'],
            'channels' => $channels === [] ? '—' : implode(', ', $channels),
            'cache' => self::size((string)$cache),
        ];
    }

    /**
     * Human size of a folder, or a dash when it is missing.
     * Размер папки для человека или прочерк, если её нет.
     */
    private static function size(string $dir): string
    {
        if (!is_dir($dir)) {
            return '—';
        }
        $bytes = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            $bytes += (int)$file->getSize();
        }
        return $bytes > 1048576
            ? round($bytes / 1048576, 1) . ' МБ'
            : max(1, (int)round($bytes / 1024)) . ' КБ';
    }

    public static function tab(): string
    {
        $tab = $_GET['tab'] ?? 'overview';
        return is_string($tab) && in_array($tab, ['overview', 'module', 'preview'], true) ? $tab : 'overview';
    }

    public static function moduleId(): string
    {
        $id = $_GET['id'] ?? '';
        return is_string($id) && preg_match('~^[a-z0-9_-]{1,32}$~', $id) === 1 ? $id : '';
    }

    /**
     * The page the panel returns to after an action.
     * Страница, на которую панель возвращается после действия.
     */
    private static function back(): string
    {
        $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
        // Возврат только внутрь панели: чужой адрес в Referer не должен увести владельца.
        // Return only inside the panel: a foreign address in Referer must not carry the owner away.
        $root = Request::root();
        if ($referer !== '' && str_contains($referer, 'p=admin')) {
            $path = (string)parse_url($referer, PHP_URL_PATH);
            $query = (string)parse_url($referer, PHP_URL_QUERY);
            if ($path !== '' && str_starts_with($path, $root)) {
                return $path . ($query !== '' ? '?' . $query : '');
            }
        }
        return Request::url('?p=admin');
    }

    private static function redirect(string $to): never
    {
        if (!headers_sent()) {
            header('Location: ' . $to, true, 303);
        }
        exit;
    }

    private static function flash(bool $ok, string $text): void
    {
        $_SESSION['admin_flash'] = ['ok' => $ok, 'text' => $text];
    }

    /**
     * Read and forget the message of the previous action.
     * Читает и забывает сообщение предыдущего действия.
     *
     * @return array{ok: bool, text: string}|null
     */
    private static function takeFlash(): ?array
    {
        $flash = $_SESSION['admin_flash'] ?? null;
        unset($_SESSION['admin_flash']);
        if (!is_array($flash) || !isset($flash['text'])) {
            return null;
        }
        return ['ok' => (bool)($flash['ok'] ?? false), 'text' => (string)$flash['text']];
    }
}
