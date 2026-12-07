<?php
/**
 * Example settings of the rector-word module.
 * Пример настроек модуля «Слово настоятеля».
 *
 * Copy to config.php (not committed). An empty text switches the module off: the
 * schedule moves up and no empty card is left behind.
 * Скопируйте в config.php (не коммитится). Пустой текст выключает модуль:
 * расписание поднимается наверх, пустая карточка не остаётся.
 */
declare(strict_types=1);

return [
    'title' => '',
    'text' => "Дорогие друзья!\n\nМы собираемся вместе каждую неделю: молимся, читаем Писание и просто бываем рядом. Заходите — здесь всегда есть место для вас.\n\nЕсли что-то непонятно или хочется поговорить, напишите нам.",
    'signature' => 'Отец Иоанн, настоятель',
    'photo' => 'data/clergy/rector.jpg',
    'link_label' => '',
    'link_url' => '',
];
