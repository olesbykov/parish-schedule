<?php
/**
 * Pages module strings, Russian.
 * Строки модуля страниц, русский.
 */
declare(strict_types=1);

return [
    'pages.title' => 'Страницы сайта',
    'pages.new' => 'Новая страница',
    'pages.editor' => 'Редактирование страницы',
    'pages.edit' => 'Изменить',
    'pages.back' => 'К списку',
    'pages.save' => 'Сохранить',
    'pages.delete' => 'Удалить страницу',
    'pages.confirm' => 'Удалить страницу? Это действие нельзя отменить.',
    'pages.empty' => 'Страниц пока нет. Создайте первую — например «О нас».',

    'pages.col.slug' => 'Адрес',
    'pages.col.title' => 'Заголовок',
    'pages.col.published' => 'Опубликована',
    'pages.col.menu' => 'В меню',
    'pages.col.updated' => 'Изменена',

    'pages.f.title' => 'Заголовок',
    'pages.f.slug' => 'Адрес страницы',
    'pages.f.slug_hint' => 'Латиница, цифры и дефис. Страница откроется по адресу ?p=адрес',
    'pages.f.description' => 'Короткое описание',
    'pages.f.description_hint' => 'Для поисковиков и карточки ссылки в соцсети. Необязательно.',
    'pages.f.position' => 'Порядок',
    'pages.f.position_hint' => 'Меньше число — выше в меню.',
    'pages.f.body' => 'Текст страницы',
    'pages.f.body_hint' => 'Пустая строка разделяет абзацы. ## Заголовок, - список, > цитата, **жирный**, [текст](https://адрес).',
    'pages.f.published' => 'Опубликована',
    'pages.f.in_menu' => 'Показывать в меню сайта',

    'pages.ok.saved' => 'Страница сохранена.',
    'pages.ok.deleted' => 'Страница удалена.',

    'pages.err.slug' => 'Укажите адрес страницы: латиница, цифры и дефис.',
    'pages.err.title' => 'Укажите заголовок страницы.',
    'pages.err.taken' => 'Такой адрес уже занят другой страницей.',
    'pages.err.id' => 'Страница не найдена.',
    'pages.err.db' => 'Не удалось сохранить страницу: проверьте подключение к базе.',
    'pages.err.no_db' => 'База данных не настроена.',
    'pages.err.no_db_hint' => 'Страницы хранятся в базе. Впишите DB_DSN, DB_USER и DB_PASSWORD в config.php — и вкладка заработает.',
];
