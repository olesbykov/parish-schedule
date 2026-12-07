<?php
/**
 * Example settings of the clergy module.
 * Пример настроек модуля служителей.
 *
 * Copy to config.php (not committed). An empty members list switches the module
 * off: no block, no styles, no menu item.
 * Скопируйте в config.php (не коммитится). Пустой список выключает модуль
 * целиком: ни блока, ни стилей, ни пункта меню.
 */
declare(strict_types=1);

return [
    'title' => '',
    'intro' => 'Мы рады познакомиться. Напишите любому из нас — подскажем, куда прийти и с чего начать.',
    // 0 — все. На главной обычно хватает четырёх.
    // 0 means all. Four is usually enough on the main page.
    'limit' => 4,
    'show_contacts' => true,

    'members' => [
        [
            'name' => 'Отец Иоанн',
            'role' => 'Настоятель',
            'photo' => 'data/clergy/rector.jpg',
            'note' => 'Отвечает на вопросы о крещении, венчании и исповеди.',
            'contact_label' => 'По вопросам участия',
            'contact_url' => 'https://t.me/example',
        ],
        [
            'name' => 'Мария Лютина',
            'role' => 'Ответственная за молодёжь',
            'photo' => '',
            'note' => 'Молодёжные встречи по субботам.',
            'contact_label' => 'Написать',
            'contact_url' => 'mailto:youth@example.org',
        ],
    ],
];
