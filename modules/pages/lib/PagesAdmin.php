<?php
/**
 * The "Pages" tab of the control panel: a list, an editor and a delete button.
 * Вкладка «Страницы» в панели управления: список, редактор и удаление.
 *
 * The module brings its own tab: the panel only asks the core which tabs exist and
 * wraps whatever body it gets. Nothing here is known to the panel and nothing about
 * the panel is imported — the flash message travels through the session key the panel
 * already reads.
 * Модуль приносит свою вкладку: панель только спрашивает у ядра список вкладок и
 * оборачивает полученное тело. Панель ничего не знает об этом файле, а файл ничего не
 * подключает из панели — сообщение о результате идёт через ключ сессии, который панель
 * и так читает.
 */
declare(strict_types=1);

final class PagesAdmin
{
    private const FLASH = 'admin_flash';

    /**
     * Body of the tab: the list, or the editor with the chosen page.
     * Тело вкладки: список или редактор выбранной страницы.
     *
     * @param array<string, mixed> $ctx
     */
    public static function panel(array $ctx): string
    {
        if (!Db::available()) {
            return '<div class="admin-note admin-note-err">'
                . h(Lang::t('pages.err.no_db'))
                . '</div>'
                . '<p class="admin-muted">' . h(Lang::t('pages.err.no_db_hint')) . '</p>';
        }
        Pages::boot();

        $editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
        $page = $editId > 0 ? Pages::byId($editId) : null;
        // Токен приходит от панели в контексте: модуль не создаёт его сам, иначе
        // форма перестала бы совпадать с проверкой панели.
        // The token comes from the panel in the context: the module does not make its
        // own, or the form would stop matching the panel check.
        $csrf = (string)($ctx['csrf'] ?? '');

        if ($editId > 0 || isset($_GET['new'])) {
            return self::editor($page ?? [], $csrf);
        }

        return self::list();
    }

    /**
     * Panel actions: pages:save and pages:delete.
     * Действия панели: pages:save и pages:delete.
     *
     * @param array<string, mixed> $ctx
     */
    public static function action(string $action, array $ctx): void
    {
        if (!Db::available()) {
            self::flash(false, Lang::t('pages.err.no_db'));
            return;
        }
        $data = $_POST['page'] ?? [];
        if (!is_array($data)) {
            $data = [];
        }

        if ($action === 'pages:delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id < 1) {
                self::flash(false, Lang::t('pages.err.id'));
                return;
            }
            Pages::delete($id);
            self::flash(true, Lang::t('pages.ok.deleted'));
            return;
        }

        if ($action === 'pages:save') {
            $error = Pages::save($data);
            if ($error === null) {
                self::flash(true, Lang::t('pages.ok.saved'));
                return;
            }
            self::flash(false, Lang::t('pages.err.' . $error));
        }
    }

    /**
     * @return string
     */
    private static function list(): string
    {
        $pages = Pages::all();
        $rows = '';
        foreach ($pages as $page) {
            $slug = (string)$page['slug'];
            $rows .= '<tr>'
                . '<td><code>' . h($slug) . '</code></td>'
                . '<td>' . h((string)$page['title']) . '</td>'
                . '<td>' . ((int)$page['published'] === 1 ? '✓' : '—') . '</td>'
                . '<td>' . ((int)$page['in_menu'] === 1 ? '✓' : '—') . '</td>'
                . '<td>' . h((string)$page['updated_at']) . '</td>'
                . '<td><a class="admin-btn admin-btn-small" href="'
                . h(self::url(['edit' => (string)$page['id']])) . '">'
                . h(Lang::t('pages.edit')) . '</a></td>'
                . '</tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="6" class="admin-muted">' . h(Lang::t('pages.empty')) . '</td></tr>';
        }

        return '<div class="admin-pages-head">'
            . '<h2 class="admin-h2">' . h(Lang::t('pages.title')) . '</h2>'
            . '<a class="admin-btn admin-btn-main" href="' . h(self::url(['new' => '1']))
            . '">' . h(Lang::t('pages.new')) . '</a>'
            . '</div>'
            . '<table class="admin-table"><thead><tr>'
            . '<th>' . h(Lang::t('pages.col.slug')) . '</th>'
            . '<th>' . h(Lang::t('pages.col.title')) . '</th>'
            . '<th>' . h(Lang::t('pages.col.published')) . '</th>'
            . '<th>' . h(Lang::t('pages.col.menu')) . '</th>'
            . '<th>' . h(Lang::t('pages.col.updated')) . '</th>'
            . '<th></th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /**
     * @param array<string, mixed> $page
     */
    private static function editor(array $page, string $csrf): string
    {
        $id = (int)($page['id'] ?? 0);
        $slug = (string)($page['slug'] ?? '');
        $title = (string)($page['title'] ?? '');
        $body = (string)($page['body'] ?? '');
        $description = (string)($page['description'] ?? '');
        $published = $id === 0 ? true : (int)($page['published'] ?? 1) === 1;
        $inMenu = $id === 0 ? false : (int)($page['in_menu'] ?? 0) === 1;
        $position = (int)($page['position'] ?? 0);

        $html = '<div class="admin-pages-head">'
            . '<h2 class="admin-h2">' . h($id > 0 ? Lang::t('pages.editor') : Lang::t('pages.new')) . '</h2>'
            . '<a class="admin-btn" href="' . h(self::url()) . '">' . h(Lang::t('pages.back')) . '</a>'
            . '</div>'
            . '<form method="post" action="' . h(self::url()) . '" class="admin-form">'
            . '<input type="hidden" name="action" value="pages:save">'
            . '<input type="hidden" name="csrf" value="' . h($csrf) . '">'
            . '<input type="hidden" name="page[id]" value="' . $id . '">';

        $html .= self::field('page[title]', Lang::t('pages.f.title'), $title, 'text');
        $html .= self::field('page[slug]', Lang::t('pages.f.slug'), $slug, 'text', Lang::t('pages.f.slug_hint'));
        $html .= self::field('page[description]', Lang::t('pages.f.description'), $description, 'text', Lang::t('pages.f.description_hint'));
        $html .= self::field('page[position]', Lang::t('pages.f.position'), (string)$position, 'number');

        $html .= '<div class="field">'
            . '<label class="field-label" for="page-body">' . h(Lang::t('pages.f.body')) . '</label>'
            . '<textarea id="page-body" name="page[body]" rows="18" class="admin-textarea">'
            . h($body) . '</textarea>'
            . '<span class="field-hint">' . h(Lang::t('pages.f.body_hint')) . '</span>'
            . '</div>';

        $html .= '<label class="switch"><input type="checkbox" name="page[published]" value="1"'
            . ($published ? ' checked' : '') . '> ' . h(Lang::t('pages.f.published')) . '</label>';
        $html .= '<label class="switch"><input type="checkbox" name="page[in_menu]" value="1"'
            . ($inMenu ? ' checked' : '') . '> ' . h(Lang::t('pages.f.in_menu')) . '</label>';

        $html .= '<div class="admin-actions">'
            . '<button type="submit" class="admin-btn admin-btn-main">' . h(Lang::t('pages.save')) . '</button>'
            . '</div></form>';

        if ($id > 0) {
            $html .= '<form method="post" action="' . h(self::url()) . '" class="admin-form admin-form-row"'
                . ' onsubmit="return confirm(' . htmlspecialchars(
                    json_encode(Lang::t('pages.confirm'), JSON_UNESCAPED_UNICODE),
                    ENT_QUOTES
                ) . ');">'
                . '<input type="hidden" name="action" value="pages:delete">'
                . '<input type="hidden" name="csrf" value="' . h($csrf) . '">'
                . '<input type="hidden" name="id" value="' . $id . '">'
                . '<button type="submit" class="admin-btn admin-btn-danger">'
                . h(Lang::t('pages.delete')) . '</button>'
                . '</form>';
        }

        return $html;
    }

    private static function field(string $name, string $label, string $value, string $type, string $hint = ''): string
    {
        $html = '<div class="field">'
            . '<label class="field-label" for="' . h($name) . '">' . h($label) . '</label>'
            . '<input type="' . h($type) . '" id="' . h($name) . '" name="' . h($name) . '"'
            . ' value="' . h($value) . '">';
        if ($hint !== '') {
            $html .= '<span class="field-hint">' . h($hint) . '</span>';
        }
        return $html . '</div>';
    }

    /**
     * Address of the tab, with optional extra parameters.
     * Адрес вкладки, при необходимости с дополнительными параметрами.
     *
     * @param array<string, string> $extra
     */
    private static function url(array $extra = []): string
    {
        $query = ['p' => 'admin', 'tab' => 'pages'] + $extra;
        return Request::url('?' . http_build_query($query));
    }

    private static function flash(bool $ok, string $text): void
    {
        // Ключ принадлежит панели: она читает его на следующем запросе и показывает
        // полосу. Модуль не подключает класс панели, чтобы не зависеть от неё.
        // The key belongs to the panel: it reads it on the next request and shows the
        // bar. The module does not include the panel class, so it does not depend on it.
        $_SESSION[self::FLASH] = ['ok' => $ok, 'text' => $text];
    }
}
