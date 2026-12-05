<?php
/**
 * Settings of the control panel module itself.
 * Настройки самого модуля панели управления.
 *
 * Copy this file to config.php and change the login. The password may be written as a hash
 * (password_hash) or, for the very first launch, as plain text — the panel replaces it with
 * a hash on the first save.
 * Скопируйте этот файл в config.php и смените логин. Пароль можно записать хешем
 * (password_hash) или, для самого первого запуска, открытым текстом — панель заменит его
 * хешем при первом сохранении.
 */
declare(strict_types=1);

return [
    'login' => 'admin',
    // password_hash('change-me', PASSWORD_DEFAULT) — пример; впишите свой пароль.
    // password_hash('change-me', PASSWORD_DEFAULT) is an example; write your own password.
    'password' => 'change-me',
];
