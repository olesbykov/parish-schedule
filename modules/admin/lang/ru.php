<?php
/**
 * Admin panel strings, Russian.
 * Строки панели управления, русский.
 */
declare(strict_types=1);

return [
    'admin.title' => 'Управление сайтом',
    'admin.logout' => 'Выйти',
    'admin.back' => 'Вернуться на сайт',
    'admin.cancel' => 'Отмена',

    'admin.login.title' => 'Вход',
    'admin.login.lead' => 'Панель открыта только владельцу сайта. Здесь настраиваются модули: постинг, каналы, пожертвования.',
    'admin.login.user' => 'Логин',
    'admin.login.password' => 'Пароль',
    'admin.login.submit' => 'Войти',
    'admin.login.locked' => 'Слишком много неудачных попыток. Подождите {min} мин.',
    'admin.login.unconfigured' => 'Панель не настроена',
    'admin.login.unconfigured_hint' => 'Создайте файл настроек с логином и паролем:',

    'admin.tab.overview' => 'Обзор',
    'admin.tab.preview' => 'Сообщение',
    'admin.tab.site' => 'На сайт',

    'admin.over.title' => 'Состояние',
    'admin.over.feed' => 'Календарь обновлён',
    'admin.over.checked' => 'Проверен',
    'admin.over.journal' => 'Публикаций в журнале',
    'admin.over.channels' => 'Каналы',
    'admin.over.cache' => 'Кеш на диске',
    'admin.over.engine' => 'Версия движка',
    'admin.over.actions' => 'Действия',
    'admin.over.modules' => 'Модули',
    'admin.over.nofeed' => 'ещё не загружен',

    'admin.act.check' => 'Проверить связь с Telegram',
    'admin.act.run' => 'Опубликовать сейчас',
    'admin.act.run_hint' => 'Запускает то же, что делает cron: напоминания и рассылку. Уже отправленное повторно не уходит.',
    'admin.act.run_confirm' => 'Запустить публикацию сейчас? Сообщения уйдут в подключённые каналы.',

    'admin.col.module' => 'Модуль',
    'admin.col.version' => 'Версия',
    'admin.col.settings' => 'Настройки',

    'admin.set.configured' => 'настроен',
    'admin.set.defaults' => 'по умолчанию',
    'admin.set.open' => 'Настроить',
    'admin.set.save' => 'Сохранить',
    'admin.set.willcreate' => 'файл будет создан',
    'admin.saved' => 'Настройки модуля «{module}» сохранены.',

    'admin.err.auth' => 'Сессия истекла, войдите заново.',
    'admin.err.csrf' => 'Форма устарела. Обновите страницу и попробуйте снова.',

    'admin.tg.notoken' => 'Токен бота не задан.',
    'admin.tg.ok' => 'Telegram отвечает, токен верный.',
    'admin.tg.fail' => 'Telegram не принял запрос',
    'admin.tg.sent' => 'Сообщение отправлено в канал.',

    'admin.prev.title' => 'Предпросмотр сообщения',
    'admin.prev.kind' => 'Что показать',
    'admin.prev.reminder' => 'Напоминание о событии',
    'admin.prev.digest' => 'Рассылка на несколько дней',
    'admin.prev.event' => 'Событие',
    'admin.row.add' => 'Добавить строку',
    'admin.row.del' => 'Удалить строку',
    'admin.prev.hours' => 'За сколько часов',
    'admin.prev.days' => 'На сколько дней',
    'admin.prev.build' => 'Показать',
    'admin.prev.plain' => 'Простой текст (ВК, чат)',
    'admin.prev.html' => 'С разметкой (Telegram)',
    'admin.prev.buttons' => 'Кнопки',
    'admin.prev.link' => 'Ссылка',
    'admin.prev.send' => 'Отправить это в канал',
    'admin.prev.send_confirm' => 'Отправить сообщение в подключённый канал?',
    'admin.prev.noevent' => 'Нет доступных событий для предпросмотра.',

    'admin.posting.missing' => 'Модуль постинга не установлен.',
    'admin.posting.report' => 'Отчёт',
];
