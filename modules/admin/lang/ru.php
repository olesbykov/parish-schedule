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

    'admin.act.check' => 'Проверить связь с каналами',
    'admin.act.run' => 'Опубликовать сейчас',
    'admin.act.run_hint' => 'Запускает то же, что делает cron: напоминания и рассылку. Уже отправленное повторно не уходит.',
    'admin.act.run_confirm' => 'Запустить публикацию сейчас? Сообщения уйдут в подключённые каналы.',
    'admin.act.cache_clear' => 'Очистить кеш',
    'admin.act.cache_warm' => 'Очистить и пересобрать',
    'admin.act.cache_hint' => 'Кеш хранит готовые страницы и скачанный календарь. Обычно сбрасывать его не нужно: при правке настроек, шаблонов или календаря он обновляется сам. Журнал уже опубликованного не затрагивается, повторной рассылки не будет.',
    'admin.act.cache_confirm' => 'Очистить кеш? Следующие страницы соберутся заново.',

    'admin.cache.cleared' => 'Кеш очищен',
    'admin.cache.pages' => 'страниц: {n}',
    'admin.cache.fragments' => 'фрагментов: {n}',
    'admin.cache.feed' => 'календарь будет скачан заново',
    'admin.cache.warmed' => 'страницы собраны заново: {n}',
    'admin.cache.warm_failed' => 'страницы не удалось собрать, они соберутся при первом заходе',
    'admin.cache.warm_nocurl' => 'страницы соберутся при первом заходе: расширение curl недоступно',
    'admin.cache.warm_nourl' => 'страницы соберутся при первом заходе: не задан SITE_URL',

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

    'admin.check.none' => 'Ни один модуль не умеет проверять связь.',
    'admin.check.ok' => 'Связь есть',
    'admin.check.fail' => 'Связь не подтверждена',
    'admin.task.none' => 'Нет задачи, которую можно запустить: установите модуль постинга.',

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
    'admin.prev.send' => 'Отправить',
    'admin.prev.send_confirm' => 'Отправить сообщение в выбранные каналы?',
    'admin.prev.noevent' => 'Нет доступных событий для предпросмотра.',
    'admin.prev.buttons_edit' => 'Кнопки этого поста',
    'admin.prev.url' => 'Ссылка поста',
    'admin.prev.url_label' => 'Подпись кнопки',
    'admin.prev.image' => 'Картинка поста',
    'admin.prev.image_hint' => 'Путь к файлу внутри сайта (например data/img-posts/poster.jpg) или адрес http(s). Пусто — без картинки.',
    'admin.prev.image_alt' => 'Подпись картинки',
    // Загрузка картинки с устройства: отдельная форма, потому что предпросмотр
    // отправляется методом GET и файл принять не может.
    // Uploading a picture from a device: a separate form, because the preview is
    // sent with GET and cannot take a file.
    'admin.img.label' => 'Загрузить картинку с устройства',
    'admin.img.hint' => 'JPEG, PNG, WebP или GIF до 5 МБ. Загруженная картинка заменит текущую и удалится после публикации этого поста.',
    'admin.img.upload' => 'Загрузить',
    'admin.img.drop' => 'Удалить картинку',
    'admin.img.nofile' => 'Файл не выбран',
    'admin.img.failed' => 'Картинку загрузить не удалось',
    'admin.img.stored' => 'Картинка загружена',
    'admin.img.dropped' => 'Картинка удалена',
    'admin.img.notuploaded' => 'Удалить можно только загруженную через панель картинку: файл из настроек принадлежит сайту',
    'admin.img.cleanup' => 'картинка удалена после публикации',

    'admin.send.channel' => 'Куда отправить',
    'admin.send.all' => 'Во все подключённые',
    'admin.send.target' => 'Куда именно',
    'admin.send.to_channel' => 'В канал (стену)',
    'admin.send.to_chat' => 'В чат',
    'admin.send.to_both' => 'В канал и в чат',
    'admin.send.ok' => 'Сообщение отправлено',
    'admin.send.partial' => 'Отправлено не везде',
    'admin.send.nochannels' => 'Нет подключённых каналов: включите Telegram, ВК или RSS.',
    'admin.send.notarget' => 'Ни один канал не принимает выбранную цель.',

    'admin.posting.report' => 'Отчёт',
];
