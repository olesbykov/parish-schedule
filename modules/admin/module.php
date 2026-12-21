<?php
/**
 * Control panel module: settings without editing files by hand.
 * Модуль панели управления: настройки без правки файлов руками.
 *
 * It owns no zone and adds no menu item: a link to the panel must not appear on the public
 * page. The address is /?p=admin and it is hidden from the site navigation on purpose.
 * Он не занимает зон и не добавляет пункт меню: ссылка на панель не должна появляться на
 * публичной странице. Адрес — /?p=admin, и он намеренно скрыт из навигации сайта.
 *
 * The module is optional: remove its folder and the site keeps working, only the settings
 * have to be edited by hand again.
 * Модуль необязателен: удалите его папку — сайт продолжит работать, только настройки
 * придётся править руками.
 */
declare(strict_types=1);

require_once __DIR__ . '/lib/Admin.php';

return [
    'id' => 'admin',
    'contract' => 1,
    'version' => '1.7.1',
    'name' => ['ru' => 'Панель управления', 'en' => 'Control panel'],
    'settings_file' => 'config.php',
    'needs' => [],
    // Ничего не кешируем: у панели живые данные и чужая сессия.
    // Nothing is cached: the panel has live data and somebody's session.
    'ttl' => 0,

    'pages' => [
        'admin' => [
            'title' => ['ru' => 'Управление', 'en' => 'Control panel'],
            // Страница входа не должна попасть в кеш ни при каких настройках.
            // The sign-in page must never reach the cache, whatever the settings say.
            'no_cache' => true,
            'render' => static fn(array $ctx): string => Admin::page($ctx),
        ],
    ],

    'zones' => [
        // Стили панели подключаются только на её собственной странице: публичным
        // страницам её оформление не нужно.
        // The panel styles are attached to its own page only: public pages do not need them.
        'head.assets' => static function (array $ctx): string {
            if (Request::page() !== 'admin') {
                return '';
            }
            $css = BASE_PATH . '/modules/admin/style.css';
            $version = is_file($css) ? (string)filemtime($css) : '1';
            $html = '<link rel="stylesheet" href="' . htmlspecialchars(
                Request::url('modules/admin/style.css') . '?v=' . $version,
                ENT_QUOTES
            ) . '">';
            // Скрипт строк добавляет и удаляет записи списков. Без него панель
            // работает как раньше: пустая строка внизу списка.
            // The rows script adds and removes list entries. Without it the panel
            // still works as before: an empty row at the bottom of the list.
            $js = BASE_PATH . '/modules/admin/rows.js';
            if (is_file($js)) {
                $jsVersion = (string)filemtime($js);
                $html .= '<script defer src="' . htmlspecialchars(
                    Request::url('modules/admin/rows.js') . '?v=' . $jsVersion,
                    ENT_QUOTES
                ) . '"></script>';
            }
            // Скрипт предпросмотра переключает поля по типу поста без перезагрузки
            // и переносит правки в форму отправки. Без него поля переключаются
            // кнопкой «Показать», как раньше.
            // The preview script switches the fields by post kind without a reload
            // and carries the edits into the send form. Without it the fields switch
            // on the "Show" button, as before.
            $preview = BASE_PATH . '/modules/admin/preview.js';
            if (is_file($preview)) {
                $html .= '<script defer src="' . htmlspecialchars(
                    Request::url('modules/admin/preview.js') . '?v=' . (string)filemtime($preview),
                    ENT_QUOTES
                ) . '"></script>';
            }
            // Скрипт сохранения отправляет форму настроек модуля без перезагрузки
            // и показывает итог на месте. Без него форма сохраняется как раньше.
            // The save script posts the module settings form without a reload and
            // shows the result in place. Without it the form saves as before.
            $save = BASE_PATH . '/modules/admin/save.js';
            if (is_file($save)) {
                $html .= '<script defer src="' . htmlspecialchars(
                    Request::url('modules/admin/save.js') . '?v=' . (string)filemtime($save),
                    ENT_QUOTES
                ) . '"></script>';
            }
            return $html;
        },
    ],

    'settings' => [
        'login' => [
            'type' => 'text',
            'label' => ['ru' => 'Логин', 'en' => 'Login'],
            'hint' => [
                'ru' => 'Имя, под которым вы входите в панель.',
                'en' => 'The name you sign in with.',
            ],
        ],
        'password' => [
            'type' => 'password',
            'label' => ['ru' => 'Пароль', 'en' => 'Password'],
            'hint' => [
                'ru' => 'Пустое поле — пароль не меняется. Сохраняется только хешем.',
                'en' => 'An empty field keeps the current password. Only a hash is stored.',
            ],
        ],
    ],
];
