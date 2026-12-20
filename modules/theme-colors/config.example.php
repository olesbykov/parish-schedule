<?php
/**
 * Example settings of the theme-colors module.
 * Пример настроек модуля «Цвета сайта».
 *
 * Copy to config.php (not committed). The default preset prints nothing, so the
 * plugin is off until a palette is chosen. Any colour field overrides the preset;
 * empty fields use the preset value.
 * Скопируйте в config.php (не коммитится). Набор по умолчанию ничего не
 * печатает, поэтому плагин выключен, пока не выбрана палитра. Любое поле цвета
 * перекрывает набор; пустое поле берёт значение из набора.
 */
declare(strict_types=1);

return [
    // default | warm | churchy | orthodox | catholic | custom
    'preset' => 'warm',
    // Свои цвета поверх набора (необязательно) | Custom overrides (optional)
    'primary' => '',
    'secondary' => '',
    'bg' => '',
    'nav' => '',
    'surface' => '',
    'text' => '',
    'muted' => '',
    'line' => '',
    'card' => '',
    // Высота первого экрана, % от высоты окна (65–100); 0 — не менять.
    // First screen height, % of the viewport height (65–100); 0 leaves it unchanged.
    'hero_height' => 0,
];
