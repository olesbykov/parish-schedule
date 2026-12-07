<?php
/**
 * Example settings of the contacts module.
 * Пример настроек модуля контактов.
 *
 * Copy to config.php (not committed) and fill in what the parish wants to show.
 * An empty field falls back to the CONTACT_* constants of config.php, so an
 * existing site can install the module and change nothing else.
 * Скопируйте в config.php (не коммитится) и заполните то, что община хочет
 * показывать. Пустое поле берёт значение из констант CONTACT_* в config.php,
 * поэтому существующий сайт может поставить модуль и больше ничего не менять.
 */
declare(strict_types=1);

return [
    // Адрес как его показывать в подвале.
    // The address as it should appear in the footer.
    'address' => 'Москва, ул. Наличная, 1с1А',

    // Телефон в любом виде: ссылка tel: собирается сама.
    // The phone in any format: the tel: link is built from it.
    'phone' => '+7 (999) 123-45-67',

    'email' => 'hello@example.org',

    // Ссылка на карту. Пусто — берётся MAP_URL, иначе карта собирается из адреса.
    // A map link. Empty means MAP_URL, otherwise a map is built from the address.
    'map' => 'https://yandex.ru/maps/?text=Москва, ул. Наличная, 1с1А',

    // Пустые заголовки — «Связаться с нами» и «Мы в соцсетях».
    // Empty titles mean "Contact us" and "We are on social media".
    'title' => '',
    'social_title' => '',

    // Порядок строк — порядок вывода. Пустой список берёт SOCIAL_LINKS из конфига.
    // The row order is the output order. An empty list falls back to SOCIAL_LINKS.
    'social' => [
        ['label' => 'Telegram', 'url' => 'https://t.me/example'],
        ['label' => 'ВКонтакте', 'url' => 'https://vk.com/example'],
    ],
];
