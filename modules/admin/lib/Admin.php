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
            // Сохранение из формы модуля скрипт панели отправляет без перезагрузки:
            // в ответ приходит JSON, а не страница с редиректом.
            // The panel script saves the module form without a reload: the answer is
            // JSON rather than a page with a redirect.
            if ($action === 'save' && self::isAjax()) {
                self::saveAjax();
            }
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

        // Настройки сайта: ядро описывает поля и их умолчания, панель их рисует.
        // Имён констант панель не знает — иначе каждая новая настройка движка
        // требовала бы правки админки.
        // Site settings: the core describes the fields and their defaults, the panel
        // draws them. The panel knows no constant names — otherwise every new engine
        // setting would need a panel edit.
        if ($tab === 'site') {
            $data['site_groups'] = self::siteForm();
            $data['site_config_path'] = 'config.php';
        }

        // Вкладки модулей: панель спрашивает у ядра список и отдаёт тело тому
        // модулю, чья вкладка открыта. Так «Страницы» или «Новости» появляются в
        // панели сами, а удаление папки убирает вкладку.
        // Module tabs: the panel asks the core for the list and gives the body to the
        // module whose tab is open. That is how "Pages" or "News" appear on their own,
        // and removing a folder removes its tab.
        $adminTabs = Modules::instance()->adminTabs();
        $data['admin_tabs'] = $adminTabs;
        if ($tab !== '' && isset($adminTabs[$tab]) && !isset($data['manifest'])) {
            $data['module_body'] = Modules::instance()->adminPage($tab, ['csrf' => Auth::csrf()]) ?? '';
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
                self::checkChannels($ctx);
                return;

            case 'test-send':
                self::testSend($ctx);
                return;

            case 'run-posting':
                self::runMainTask($ctx);
                return;

            case 'clear-cache':
                self::clearCache(isset($_POST['warm']));
                return;

            // Настройки сайта: часовой пояс, язык, первый день недели, периоды
            // показа и источник календаря. Панель только собирает POST и пишет
            // итог — проверка и запись живут в ядре, потому что config.php
            // принадлежит движку, а не админке.
            // Site settings: time zone, language, first day of the week, display
            // periods and the calendar source. The panel only collects the POST and
            // reports the result — validation and writing live in the core, because
            // config.php belongs to the engine, not to the panel.
            case 'save-site':
                self::saveSite();
                return;

            case 'upload-calendar':
                self::uploadCalendar();
                return;

            // Картинку к посту можно выбрать на телефоне или на компьютере, а не
            // только вписать путь руками. Загрузка и удаление — отдельные действия,
            // потому что форма предпросмотра отправляется методом GET и файлы
            // принять не может.
            // A post picture can be chosen on a phone or a computer rather than
            // typed as a path. Upload and drop are separate actions because the
            // preview form is a GET one and cannot take files.
            case 'upload-image':
                self::uploadImage();
                return;

            case 'drop-image':
                self::dropImage();
                return;

            case 'add-image':
                self::addImage();
                return;

            case 'move-image':
                self::moveImage((string)($_POST['dir'] ?? ''));
                return;
        }

        // Действие вида "<модуль>:<что>" принадлежит модулю: панель не растёт
        // отдельным case-ом на каждую установленную папку. Модуль сам решает, что
        // делать, и сам пишет итог во всплывающее сообщение.
        // An action named "<module>:<what>" belongs to the module: the panel does
        // not grow a case per installed folder. The module decides what to do and
        // writes the result into the flash message itself.
        Modules::instance()->adminAction($action, $ctx);
    }

    /**
     * Store a picture chosen on a phone or a computer and return to the preview.
     * Сохраняет картинку, выбранную на телефоне или компьютере, и возвращает в
     * предпросмотр.
     *
     * The stored file replaces the previous upload of the same post: the owner is
     * preparing one post, and two pictures for it are only clutter.
     * Сохранённый файл заменяет прошлую загрузку того же поста: владелец готовит
     * один пост, и две картинки к нему — только мусор.
     */
    private static function uploadImage(): void
    {
        $file = $_FILES['image'] ?? null;
        if (!is_array($file)) {
            self::flash(false, Lang::t('admin.img.nofile'));
            self::backToPreview();
            return;
        }
        $stored = Posting::storeUpload($file);
        if (!$stored['ok']) {
            self::flash(false, Lang::t('admin.img.failed') . ': ' . $stored['detail']);
            self::backToPreview();
            return;
        }
        $images = self::imageList();
        // Предел тот же, что у альбома Telegram: одиннадцатую картинку он не
        // примет, поэтому лишний файл сразу убирается с диска.
        // The limit is the same as Telegram's album: it takes no eleventh photo,
        // so a surplus file is removed from the disk at once.
        if (count($images) >= Posting::MAX_PICTURES) {
            Posting::removeUpload($stored['path']);
            self::flash(false, Lang::t('admin.img.limit'));
            self::backToPreview($images);
            return;
        }
        // Загрузка добавляет картинку к списку, а не заменяет его: у поста может
        // быть афиша, фотография с выезда и снимок зала.
        // An upload appends to the list rather than replacing it: a post may carry
        // a poster, a photo from the trip and a picture of the hall.
        $images[] = $stored['path'];
        Posting::cleanUploads();
        self::flash(true, Lang::t('admin.img.stored') . ': ' . $stored['detail']);
        self::backToPreview($images);
    }

    /**
     * Add a picture by path or address, without uploading a file.
     * Добавляет картинку путём или адресом, без загрузки файла.
     *
     * An address is taken as is: a parish often keeps posters on an external host.
     * A local path must exist inside the site, otherwise it is refused instead of
     * being guessed at.
     * Адрес принимается как есть: приход часто держит афиши на внешнем хостинге.
     * Локальный путь должен существовать внутри сайта, иначе он отклоняется, а не
     * толкуется наугад.
     */
    private static function addImage(): void
    {
        $images = self::imageList();
        $added = Posting::pictures((string)($_POST['image_path'] ?? ''));
        if ($added === []) {
            self::flash(false, Lang::t('admin.img.badpath'));
            self::backToPreview($images);
            return;
        }
        foreach ($added as $path) {
            if (!in_array($path, $images, true) && count($images) < Posting::MAX_PICTURES) {
                $images[] = $path;
            }
        }
        self::flash(true, Lang::t('admin.img.added'));
        self::backToPreview($images);
    }

    /**
     * Move a picture one place up or down: the first one becomes the main picture.
     * Двигает картинку на место вверх или вниз: первая становится главной.
     *
     * The order matters: Telegram puts the caption and the buttons on the first
     * photo, and VK attaches them in the same order.
     * Порядок важен: Telegram ставит подпись и кнопки на первое фото, а ВК
     * прикладывает их в том же порядке.
     */
    private static function moveImage(string $direction): void
    {
        $images = self::imageList();
        $path = trim((string)($_POST['image'] ?? ''));
        $index = array_search($path, $images, true);
        if ($index === false) {
            self::backToPreview($images);
        }
        $target = $direction === 'up' ? $index - 1 : $index + 1;
        if ($target < 0 || $target >= count($images)) {
            self::backToPreview($images);
        }
        [$images[$index], $images[$target]] = [$images[$target], $images[$index]];
        self::backToPreview($images);
    }

    /**
     * Drop one picture from this post; an upload is also removed from the disk.
     * Убирает одну картинку из этого поста; загруженный файл удаляется с диска.
     *
     * A file from the settings is only taken out of the list: it belongs to the
     * site and every next publication uses it.
     * Файл из настроек только убирается из списка: он принадлежит сайту, и его
     * использует каждая следующая публикация.
     */
    private static function dropImage(): void
    {
        $path = trim((string)($_POST['image'] ?? ''));
        $images = self::imageList();
        $kept = array_values(array_filter($images, static fn(string $item): bool => $item !== $path));
        if (count($kept) === count($images)) {
            self::flash(false, Lang::t('admin.img.notuploaded'));
            self::backToPreview($images);
        }
        if ($path !== '' && Posting::isUploaded($path)) {
            Posting::removeUpload($path);
        }
        self::flash(true, Lang::t('admin.img.dropped'));
        self::backToPreview($kept);
    }

    /**
     * Picture list of the post being edited, as the forms carry it.
     * Список картинок редактируемого поста в том виде, в каком его несут формы.
     *
     * @return list<string>
     */
    private static function imageList(): array
    {
        $raw = $_POST['post_images'] ?? $_POST['post_image'] ?? '';
        return Posting::pictures($raw);
    }

    /**
     * Return to the preview with the same kind, event and edits.
     * Возвращает в предпросмотр с тем же видом поста, событием и правками.
     *
     * Without this the page would come back as a bare preview and the owner would
     * lose the chosen event and the edited buttons on every upload.
     * Без этого страница вернулась бы пустым предпросмотром, и владелец терял бы
     * выбранное событие и правленые кнопки при каждой загрузке.
     *
     * @param list<string>|null $images pictures to carry over, null keeps the submitted ones
     */
    private static function backToPreview(?array $images = null): never
    {
        $params = ['p' => 'admin', 'tab' => 'preview'];
        foreach (['kind', 'event', 'hours', 'days', 'buttons', 'post_url', 'post_url_label', 'post_image_alt'] as $key) {
            $value = $_POST[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $params[$key] = $value;
            }
        }
        if ($images === null) {
            $images = self::imageList();
        }
        if ($images !== []) {
            $params['post_images'] = implode("\n", $images);
        }
        self::redirect(Request::url('') . '?' . http_build_query($params));
    }

    /**
     * Drop the rendered pages and fragments, and optionally warm them up again.
     * Сбрасывает собранные страницы и фрагменты и, если попросили, собирает их заново.
     *
     * The journal of published posts is not touched: it is not a cache but the memory
     * of what has already been sent, and clearing it would repeat every reminder.
     * Журнал уже опубликованного не трогается: это не кеш, а память об отправленном,
     * и его очистка повторила бы все напоминания.
     *
     * The downloaded feed is deleted too: the next page view fetches it again. Without
     * that, «очистить кеш» would leave a stale calendar in place and the owner would
     * wonder why nothing changed.
     * Скачанный календарь удаляется тоже: следующее открытие страницы заберёт его
     * заново. Иначе «очистить кеш» оставил бы старый календарь, и владелец не понял
     * бы, почему ничего не изменилось.
     */
    private static function clearCache(bool $warm): void
    {
        @set_time_limit(30);
        $root = Config::path('cache');

        $pages = (new PageCache($root))->flush();
        $fragments = (new Cache($root))->flush();

        $feed = 0;
        foreach (['calendar.ics', 'calendar.checked'] as $name) {
            $file = $root . '/' . $name;
            if (is_file($file) && @unlink($file)) {
                $feed++;
            }
        }

        $parts = [
            Lang::t('admin.cache.pages', ['n' => $pages]),
            Lang::t('admin.cache.fragments', ['n' => $fragments]),
        ];
        if ($feed > 0) {
            $parts[] = Lang::t('admin.cache.feed');
        }

        $message = Lang::t('admin.cache.cleared') . ': ' . implode(', ', $parts);
        if ($warm) {
            $message .= '. ' . self::warmPages();
        }
        self::flash(true, $message);
    }

    /**
     * Ask the site for its own main page so the cache is filled again at once.
     * Просит сайт отдать собственную главную страницу, чтобы кеш сразу наполнился.
     *
     * Through the public address rather than by including index.php: that file ends with
     * exit, and including it inside the panel would end the panel request instead of
     * warming anything.
     * Через публичный адрес, а не подключением index.php: тот файл заканчивается
     * exit, и подключение внутри панели оборвало бы запрос панели, ничего не прогрев.
     */
    private static function warmPages(): string
    {
        if (!function_exists('curl_init')) {
            return Lang::t('admin.cache.warm_nocurl');
        }
        $base = rtrim(trim(Config::string('SITE_URL')), '/');
        if ($base === '') {
            return Lang::t('admin.cache.warm_nourl');
        }
        $done = 0;
        foreach ([$base . '/', $base . '/?view=calendar'] as $url) {
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            $body = curl_exec($curl);
            curl_close($curl);
            if (is_string($body) && $body !== '') {
                $done++;
            }
        }
        return $done > 0
            ? Lang::t('admin.cache.warmed', ['n' => $done])
            : Lang::t('admin.cache.warm_failed');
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
        $result = self::writeModuleSettings($id, $manifest);
        self::flash($result['ok'], $result['ok']
            ? Lang::t('admin.saved', ['module' => $id])
            : $result['detail']);
    }

    /**
     * Save module settings and answer the script with JSON.
     * Сохраняет настройки модуля и отвечает скрипту JSON-ом.
     *
     * Same CSRF and password rules as the plain form: the AJAX path is only a
     * different way to deliver the answer, not a second door into the settings.
     * Те же проверки токена и пароля, что у обычной формы: AJAX — только другой
     * способ доставить ответ, а не вторая дверь к настройкам.
     */
    private static function saveAjax(): never
    {
        if (!Auth::check()) {
            self::json(['ok' => false, 'text' => Lang::t('admin.err.auth')]);
        }
        if (!Auth::csrfOk($_POST['csrf'] ?? null)) {
            self::json(['ok' => false, 'text' => Lang::t('admin.err.csrf')]);
        }
        $id = self::moduleId();
        $manifest = Modules::instance()->manifests()[$id] ?? null;
        if ($manifest === null) {
            self::json(['ok' => false, 'text' => 'модуль не найден']);
        }
        $result = self::writeModuleSettings($id, $manifest);
        $payload = [
            'ok' => $result['ok'],
            'text' => $result['ok']
                ? Lang::t('admin.saved', ['module' => $id])
                : $result['detail'],
        ];
        if ($result['ok']) {
            // Значения возвращаются, чтобы форма показала ровно то, что легло в
            // config.php: сохранённые числа и обрезанные пробелы. Пароли и токены
            // не уходят даже в ответ.
            // The values come back so the form shows exactly what was written to
            // config.php: saved numbers and trimmed spaces. Passwords and tokens are
            // never sent, not even in the answer.
            $payload['values'] = self::safeValues(
                (array)($manifest['schema'] ?? []),
                Settings::read($id)
            );
        }
        self::json($payload);
    }

    /**
     * Write one module's settings from the submitted form.
     * Записывает настройки одного модуля из присланной формы.
     *
     * @param array<string, mixed> $manifest
     * @return array{ok: bool, detail: string}
     */
    private static function writeModuleSettings(string $id, array $manifest): array
    {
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
        if ($result['ok']) {
            // Настройки модуля меняют и HTML (цвета, блоки), поэтому кеш страниц и
            // фрагментов сбрасывается сразу: иначе сохранённые цвета появились бы на
            // сайте только после clear-cache или истечения ttl.
            // Module settings change HTML too (colours, blocks), so page and fragment
            // caches are dropped at once: otherwise saved colours would show on the site
            // only after a clear-cache or when the ttl runs out.
            self::flushSiteCache();
        }
        return $result;
    }

    /**
     * Values safe to echo back into the form: no secrets, no password fields.
     * Значения, которые можно вернуть в форму: без секретов и полей пароля.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function safeValues(array $schema, array $values): array
    {
        $out = [];
        foreach ($schema as $key => $field) {
            if (!is_string($key) || !is_array($field)) {
                continue;
            }
            $type = (string)($field['type'] ?? 'text');
            if ($type === 'secret' || $type === 'password' || $type === 'list') {
                continue;
            }
            if (array_key_exists($key, $values)) {
                $out[$key] = $values[$key];
            }
        }
        return $out;
    }

    /**
     * Is this request the panel script rather than a plain form submit?
     * Это запрос скрипта панели, а не обычная отправка формы?
     */
    private static function isAjax(): bool
    {
        return (string)($_POST['ajax'] ?? '') === '1'
            || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';
    }

    /**
     * Answer with JSON and stop: the page around it is not built.
     * Отвечает JSON-ом и завершает работу: страница вокруг не собирается.
     *
     * @param array<string, mixed> $payload
     */
    private static function json(array $payload): never
    {
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Drop rendered pages and fragments without touching the calendar feed.
     * Сбрасывает собранные страницы и фрагменты, не трогая календарь.
     */
    private static function flushSiteCache(): void
    {
        $root = Config::path('cache');
        (new PageCache($root))->flush();
        (new Cache($root))->flush();
    }

    /**
     * Save the site settings: the core validates and writes config.php.
     * Сохраняет настройки сайта: проверку и запись config.php делает ядро.
     */
    private static function saveSite(): void
    {
        $submitted = $_POST['settings'] ?? [];
        $result = SiteSettings::save(is_array($submitted) ? $submitted : []);
        self::flash($result['ok'], $result['detail']);
    }

    /**
     * Accept an uploaded .ics and switch the site to it.
     * Принимает загруженный .ics и переключает сайт на него.
     *
     * A parish that keeps its calendar in Google or Yandex has an address; a parish
     * that has none exports a file once and uploads it. Both are one setting, so the
     * upload writes CALENDAR_FILE and clears the address — one source at a time.
     * У прихода с календарём в Google или Яндексе есть адрес; у прихода без него
     * есть один раз выгруженный файл. Это одна настройка, поэтому загрузка пишет
     * CALENDAR_FILE и очищает адрес — источник всегда один.
     */
    private static function uploadCalendar(): void
    {
        $result = SiteSettings::storeCalendar($_FILES['ics'] ?? null);
        self::flash($result['ok'], $result['detail']);
    }

    /**
     * The settings form, one block per group.
     * Форма настроек, по блоку на группу.
     *
     * The fields come from the core as a schema, the same shape a module declares, so
     * the panel reuses one renderer and one set of styles for both.
     * Поля приходят из ядра схемой, той же формы, что объявляет модуль, поэтому
     * панель переиспользует и рендерер, и стили.
     *
     * @return list<array{id: string, label: string, hint: string, html: string}>
     */
    private static function siteForm(): array
    {
        $values = SiteSettings::values();
        $groups = [];
        foreach (SiteSettings::groups() as $id => $group) {
            $groups[] = [
                'id' => (string)$id,
                'label' => Lang::pick((array)($group['label'] ?? [])),
                'hint' => Lang::pick((array)($group['hint'] ?? [])),
                'html' => Schema::render((array)($group['fields'] ?? []), $values),
            ];
        }
        return $groups;
    }

    /**
     * Ask Telegram whether the token works, without publishing anything.
     * Спрашивает у Telegram, работает ли токен, ничего не публикуя.
     */
    private static function checkChannels(array $ctx): void
    {
        // Панель не знает, какие каналы установлены: она запускает объявленные
        // модулями проверки «<канал>:check». Раньше здесь был жёстко вписан
        // Telegram, и ВК проверить было нечем.
        // The panel does not know which channels are installed: it runs the checks
        // the modules declare as "<channel>:check". Telegram used to be hard-wired
        // here, and there was no way to check VK.
        $lines = [];
        $ok = true;
        foreach (Modules::instance()->tasks() as $name => $task) {
            if (!str_ends_with((string)$name, ':check')) {
                continue;
            }
            $report = (string)($task['run'])(static function (string $line) use (&$lines): void {
                $lines[] = $line;
            }, $ctx);
            if ($report !== 'ok') {
                $ok = false;
            }
        }
        if ($lines === []) {
            self::flash(false, Lang::t('admin.check.none'));
            return;
        }
        self::flash($ok, ($ok ? Lang::t('admin.check.ok') : Lang::t('admin.check.fail')) . ': ' . implode('; ', $lines));
    }

    /**
     * Whether any configured channel sends formatted (rich) messages.
     * Отправляет ли хоть один настроенный канал оформленные сообщения.
     *
     * The panel only shows a "rich" mark next to the markup preview: it must not
     * know which channel invented that mode, so the flag is read from the settings
     * of every installed channel.
     * Панель лишь помечает предпросмотр словом «rich»: она не должна знать, какой
     * канал придумал этот режим, поэтому признак читается из настроек всех
     * установленных каналов.
     */
    private static function richChannel(): bool
    {
        foreach (array_keys(Modules::instance()->channels()) as $id) {
            if (!empty(Settings::read((string)$id)['rich'])) {
                return true;
            }
        }
        return false;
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
        // Список берётся из постинга, а не из двух зашитых значений: иначе пост,
        // объявленный модулем пожертвований, при отправке превращался бы в
        // напоминание о событии.
        // The list comes from posting rather than from two hard-wired values:
        // otherwise a post declared by the donations module would turn into an event
        // reminder on send.
        if (!isset(Posting::postKinds()[$kind])) {
            $kind = 'reminder';
        }
        $eventId = (string)($_POST['event'] ?? '');
        $hours = max(1, (int)($_POST['hours'] ?? 24));
        $days = max(1, min(31, (int)($_POST['days'] ?? 7)));

        // Кнопки и основная ссылка правятся для одного поста. Настройки модуля при
        // этом не меняются: форма записи на выезд нужна раз, а не каждую неделю.
        // Buttons and the main link are edited for one post. The module settings stay
        // as they are: a trip sign-up form is needed once, not every week.
        $options = ['event' => $eventId, 'hours' => $hours, 'days' => $days];
        $rawButtons = $_POST['buttons'] ?? null;
        if (is_string($rawButtons)) {
            $options['buttons'] = $rawButtons;
        }
        $postUrl = trim((string)($_POST['post_url'] ?? ''));
        if ($postUrl !== '') {
            $options['url'] = $postUrl;
        }
        $postLabel = trim((string)($_POST['post_url_label'] ?? ''));
        if ($postLabel !== '') {
            $options['url_label'] = $postLabel;
        }
        // Картинка идёт с постом ровно в том виде, в каком её показал предпросмотр.
        // The picture goes with the post exactly as the preview showed it.
        // Список картинок, а не одна: предпросмотр показывает ровно его, и то же
        // самое уходит в каналы.
        // The picture list rather than a single one: the preview shows exactly it,
        // and the same goes to the channels.
        $options['images'] = self::imageList();
        $postImageAlt = trim((string)($_POST['post_image_alt'] ?? ''));
        if ($postImageAlt !== '') {
            $options['image_alt'] = $postImageAlt;
        }

        $message = Posting::preview($ctx, $kind, $options);
        if ($message === null) {
            self::flash(false, Lang::t('admin.prev.noevent'));
            return;
        }

        // Куда отправлять: выбранный канал или все настроенные. Раньше здесь жёстко
        // стоял social-telegram, и кнопка врала: она обещала публикацию, а ВК не
        // получал ничего. Один и тот же код теперь отвечает за оба канала.
        // Where to send: the chosen channel or every configured one. It used to be
        // hard-wired to social-telegram, and the button lied: it promised a
        // publication while VK received nothing. One code path serves both.
        $only = (string)($_POST['channel'] ?? '');
        $targetMode = (string)($_POST['target'] ?? 'channel');
        $targets = match ($targetMode) {
            'chat' => ['chat'],
            'both' => ['channel', 'chat'],
            default => ['channel'],
        };

        $channels = Modules::instance()->channels();
        if ($channels === []) {
            self::flash(false, Lang::t('admin.send.nochannels'));
            return;
        }

        $sent = 0;
        $failed = 0;
        $notes = [];
        foreach ($channels as $id => $channel) {
            if ($only !== '' && $only !== (string)$id) {
                continue;
            }
            $send = $channel['send'] ?? null;
            if (!is_callable($send)) {
                continue;
            }
            // Канал может не уметь часть целей: у ВК нет приходского чата. Такая
            // цель пропускается, а не считается ошибкой.
            // A channel may not serve every target: VK has no parish chat. Such a
            // target is skipped rather than counted as a failure.
            $supported = (array)($channel['targets'] ?? []);
            foreach ($targets as $target) {
                if ($supported !== [] && !in_array($target, $supported, true)) {
                    continue;
                }
                $one = $message;
                $one['target'] = $target;
                try {
                    $result = (array)$send($one, (array)($channel['settings'] ?? []));
                } catch (Throwable $e) {
                    // Текст исключения может нести токен — в отчёт только тип.
                    // An exception message may carry a token — only the type is reported.
                    $notes[] = $id . '/' . $target . ': ' . get_class($e);
                    $failed++;
                    continue;
                }
                if (!empty($result['ok'])) {
                    // Отчёт канала, а не голое «ok»: «album failed» или «photo
                    // sent, second photo failed» иначе не видно, и владелец
                    // считает, что картинка ушла, хотя её нет.
                    // The channel report rather than a bare "ok": "album failed"
                    // or "photo sent, second photo failed" is invisible
                    // otherwise, and the owner thinks the picture went out.
                    $detail = trim((string)($result['detail'] ?? ''));
                    $notes[] = $id . '/' . $target . ': ' . ($detail !== '' ? $detail : 'ok');
                    $sent++;
                } else {
                    $notes[] = $id . '/' . $target . ': ' . (string)($result['detail'] ?? 'failed');
                    $failed++;
                }
            }
        }

        if ($sent === 0 && $failed === 0) {
            self::flash(false, Lang::t('admin.send.notarget'));
            return;
        }
        $ok = $failed === 0;
        // Отправка из панели разовая: пост ушёл в каналы и больше не повторится,
        // значит загруженная для него картинка больше не нужна. Постоянные афиши
        // из настроек модуля не трогаются — их использует каждая следующая
        // публикация. При частичном сбое файл остаётся: владелец повторит отправку.
        // A send from the panel happens once: the post has gone to the channels and
        // will not repeat, so the picture uploaded for it is no longer needed. Shared
        // posters from the module settings stay: every next publication uses them.
        // After a partial failure the file stays, because the owner will retry.
        //
        // Удаляются все картинки, загруженные для этого поста, а не одна: пост
        // разовый, и после отправки они больше не нужны. Общие афиши из настроек
        // removeUpload не трогает — их проверяет isUploaded.
        // Every picture uploaded for this post is dropped, not just one: the post
        // happens once. Shared posters from the settings are left alone by
        // removeUpload, which checks isUploaded.
        if ($ok && $sent > 0) {
            $removed = 0;
            foreach ((array)($options['images'] ?? []) as $picture) {
                if (is_string($picture) && Posting::removeUpload($picture)) {
                    $removed++;
                }
            }
            if ($removed > 0) {
                $notes[] = Lang::t('admin.img.cleanup');
            }
        }
        self::flash(
            $ok,
            ($ok ? Lang::t('admin.send.ok') : Lang::t('admin.send.partial')) . ': ' . implode('; ', $notes)
        );
    }

    /**
     * Run the real publication job once.
     * Запускает настоящую задачу публикации один раз.
     *
     * @param array<string, mixed> $ctx
     */
    private static function runMainTask(array $ctx): void
    {
        // Первая объявленная задача, кроме проверок связи: панель не знает, что
        // это «posting:run», — имя задачи принадлежит модулю, а не движку.
        // The first declared task other than a connection check: the panel does not
        // know it is "posting:run" — a task name belongs to a module, not the engine.
        $task = null;
        foreach (Modules::instance()->tasks() as $name => $candidate) {
            if (str_ends_with((string)$name, ':check')) {
                continue;
            }
            $task = $candidate;
            break;
        }
        if ($task === null) {
            self::flash(false, Lang::t('admin.task.none'));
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

        require_once BASE_PATH . '/modules/posting/lib/Posting.php';
        // Виды постов приходят из постинга: два встроенных плюс те, что объявляют
        // другие модули. Панель не держит список у себя, поэтому новый модуль
        // появляется в форме сам, а удалённый — исчезает.
        // Kinds come from posting: two built-in plus the ones other modules declare.
        // The panel keeps no list of its own, so a new module shows up in the form by
        // itself and a removed one disappears.
        $kinds = Posting::postKinds();
        $kind = (string)($_GET['kind'] ?? 'reminder');
        if (!isset($kinds[$kind])) {
            $kind = 'reminder';
        }

        $options = ['event' => $selected, 'hours' => $hours, 'days' => $days];
        // Правку кнопок и ссылки форма присылает вместе с остальными параметрами:
        // «Показать» пересобирает пост уже с ними, поэтому в предпросмотре видно
        // ровно то, что уйдёт после «Отправить».
        // The form sends the edited buttons and link along with the other
        // parameters: "Show" rebuilds the post with them, so the preview shows
        // exactly what "Send" will publish.
        $editedButtons = $_GET['buttons'] ?? null;
        if (is_string($editedButtons)) {
            $options['buttons'] = $editedButtons;
        }
        $postUrl = trim((string)($_GET['post_url'] ?? ''));
        if ($postUrl !== '') {
            $options['url'] = $postUrl;
        }
        $postLabel = trim((string)($_GET['post_url_label'] ?? ''));
        if ($postLabel !== '') {
            $options['url_label'] = $postLabel;
        }
        // Картинка и подпись к ней правятся для одного поста так же, как кнопки.
        // Ключ проверяется по наличию, а не по непустоте: очищенное поле должно
        // убрать картинку, иначе «что видно, то и уйдёт» перестаёт быть правдой.
        // The picture and its caption are edited for one post like the buttons. The key
        // is checked for presence rather than for being non-empty: a cleared field must
        // remove the picture, or "what you see is what is sent" stops being true.
        // Список правится в панели; пока форма его не прислала, картинку задают
        // настройки модуля, и перекрывать их пустым списком нельзя.
        // The list is edited in the panel; until the form sends it, the picture
        // comes from the module settings and must not be overridden by an empty list.
        if (isset($_GET['post_images']) && is_string($_GET['post_images'])) {
            $options['images'] = $_GET['post_images'];
        }
        $postImageAlt = trim((string)($_GET['post_image_alt'] ?? ''));
        if ($postImageAlt !== '') {
            $options['image_alt'] = $postImageAlt;
        }

        $message = Posting::preview($ctx, $kind, $options);

        $channels = [];
        foreach (Modules::instance()->channels() as $id => $channel) {
            $channels[(string)$id] = (string)($channel['label'] ?? $id);
        }

        return [
            'events' => $events,
            'selected' => $selected,
            'hours' => $hours,
            'days' => $days,
            'kind' => $kind,
            'message' => $message,
            // Редактор заполняется тем, что реально уйдёт с постом, а не сырыми
            // настройками: иначе владелец правил бы один список, а уходил другой.
            // The editor is filled with what actually goes out with the post rather
            // than the raw settings: otherwise the owner would edit one list while
            // another is sent.
            'buttons' => $message === null ? '' : Posting::buttonsToText((array)($message['buttons'] ?? [])),
            'post_url' => $message === null ? '' : (string)($message['url'] ?? ''),
            'post_url_label' => $message === null ? '' : (string)($message['url_label'] ?? ''),
            // Список видов поста и текущая картинка: форма строится по ним, а не
            // по зашитым в шаблон двум вариантам.
            // The list of post kinds and the current picture: the form is built from
            // them rather than from two variants hard-wired in the template.
            'kinds' => $kinds,
            'post_image_alt' => $message === null ? '' : (string)($message['image_alt'] ?? ''),
            'images' => $message === null ? [] : (array)($message['images'] ?? []),
            // Кнопка «Удалить картинку» нужна только для загрузки через панель:
            // файл из настроек принадлежит сайту, и удалять его из формы поста
            // нельзя — им пользуются все следующие публикации.
            // The "Delete the picture" button is shown for a panel upload only: a
            // file from the settings belongs to the site and must not be deleted
            // from the post form, as every next publication uses it.
            'post_images' => $message === null ? '' : implode("\n", (array)($message['images'] ?? [])),
            'max_images' => Posting::MAX_PICTURES,
            'channels' => $channels,
            'channel' => (string)($_GET['channel'] ?? ''),
            'target' => (string)($_GET['target'] ?? 'channel'),
            'rich' => self::richChannel(),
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

        // Журнал публикаций панель сама не читает: он принадлежит модулю постинга,
        // и путь к нему — его внутреннее дело. Модуль отдаёт строку через «stats».
        // The panel does not read the publication journal itself: it belongs to the
        // posting module, and its path is that module's own business. The module
        // returns the line through "stats".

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
            'channels' => $channels === [] ? '—' : implode(', ', $channels),
            'cache' => self::size((string)$cache),
            'stats' => self::moduleStats(),
        ];
    }

    /**
     * Extra facts for the overview, one row per module that declares "stats".
     * Дополнительные строки обзора: по строке от каждого модуля с ключом «stats».
     *
     * A module knows where its own data lives, so the panel asks instead of guessing a
     * path — that guessing is how the publication journal once showed zero after its
     * file moved into the module folder.
     * Модуль знает, где лежат его данные, поэтому панель спрашивает, а не угадывает
     * путь — именно из-за угадывания журнал публикаций однажды показал ноль после
     * переезда файла в папку модуля.
     *
     * A failing module must not break the overview: its row is skipped and the reason
     * goes to the module log.
     * Падающий модуль не должен ломать обзор: его строка пропускается, а причина
     * уходит в журнал модулей.
     *
     * @return list<array{label: string, value: string}>
     */
    private static function moduleStats(): array
    {
        $rows = [];
        foreach (Modules::instance()->manifests() as $id => $manifest) {
            $stats = $manifest['stats'] ?? null;
            if (!is_callable($stats)) {
                continue;
            }
            try {
                foreach ((array)$stats([]) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $label = Schema::label($row['label'] ?? '');
                    if ($label === '') {
                        continue;
                    }
                    $rows[] = ['label' => $label, 'value' => (string)($row['value'] ?? '')];
                }
            } catch (Throwable $e) {
                Modules::instance()->log($id . ': stats failed: ' . $e->getMessage());
            }
        }
        return $rows;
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
        if (!is_string($tab)) {
            return 'overview';
        }
        $tab = strtolower(trim($tab));
        if (in_array($tab, ['overview', 'module', 'preview', 'site'], true)) {
            return $tab;
        }
        // Вкладку модуля панель не знает заранее: её id приходит из манифеста,
        // поэтому проверяется только форма — тот же slug, что и у страницы.
        // The panel does not know a module tab in advance: its id comes from the
        // manifest, so only the shape is checked — the same slug as a page.
        return preg_match('~^[a-z0-9_-]{1,32}$~', $tab) === 1 ? $tab : 'overview';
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
