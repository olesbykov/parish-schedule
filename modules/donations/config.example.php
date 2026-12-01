<?php
/**
 * Donations module settings — copy to config.php and edit. Not committed.
 * Настройки модуля пожертвований — скопируйте в config.php и правьте. В репозиторий не попадает.
 *
 * 'ways' is a list; an empty list means the module is off: the block is not rendered,
 * the styles are not linked, and the page only says that nothing is configured yet.
 * 'ways' — список; пустой список выключает модуль: блок не выводится, стили не
 * подключаются, а страница сообщает, что способы пока не указаны.
 *
 * Each way / Каждый способ:
 *   kind  — caption: 'СБП', 'Реквизиты', 'Boosty' or ['ru' => '…', 'en' => '…']
 *   value — a payment link (http/https) or plain details such as a bank account
 *           платёжная ссылка (http/https) или обычные реквизиты
 *   note  — optional explanation | необязательное пояснение
 *   qr    — optional path to a ready QR image inside this folder
 *           необязательный путь к готовой картинке QR в этой папке
 */
declare(strict_types=1);

return [
    'ways' => [
        [
            'kind' => ['ru' => 'СБП по ссылке', 'en' => 'Instant payment link'],
            'value' => 'https://example.org/pay/parish',
            'note' => ['ru' => 'Любая сумма', 'en' => 'Any amount'],
        ],
        [
            'kind' => ['ru' => 'СБП по QR-коду', 'en' => 'Instant payment QR'],
            'value' => '',
            'qr' => 'modules/donations/qr-sbp.png',
            'note' => ['ru' => 'Откройте приложение банка и отсканируйте код', 'en' => 'Scan the code in your bank app'],
        ],
        [
            'kind' => ['ru' => 'Банковские реквизиты', 'en' => 'Bank details'],
            'value' => 'р/с 40700000000000000000, БИК 000000000',
            'note' => ['ru' => 'С назначением «Пожертвование»', 'en' => 'Purpose: donation'],
        ],
    ],
];
