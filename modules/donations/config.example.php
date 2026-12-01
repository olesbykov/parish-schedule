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
 *   kind   — caption: 'СБП', 'Реквизиты', 'Boosty' or ['ru' => '…', 'en' => '…']
 *   value  — a payment link (http/https) or plain details on one line
 *            платёжная ссылка (http/https) или реквизиты одной строкой
 *   fields — the same details listed field by field, shown as a "label - value" table:
 *            те же реквизиты, перечисленные по полям, — выводятся таблицей «подпись — значение»:
 *              ['key' => 'account', 'value' => '40700000000000000000']
 *            a known key takes its caption from the module dictionary (account, corr_account,
 *            bik, bank, inn, kpp, purpose, recipient, iban, swift, phone);
 *            известный ключ берёт подпись из словаря модуля (account, corr_account, bik,
 *            bank, inn, kpp, purpose, recipient, iban, swift, phone);
 *              ['label' => ['ru' => 'Лицевой счёт', 'en' => 'Personal account'], 'value' => '…']
 *            a custom caption for anything the dictionary does not cover;
 *            своя подпись для всего, чего в словаре нет;
 *   note   — optional explanation | необязательное пояснение
 *   qr     — optional path to a ready QR image inside this folder
 *            необязательный путь к готовой картинке QR в этой папке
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
            // Обязательные реквизиты российского счёта: получатель, р/с, к/с, БИК и банк.
            // ИНН и КПП — дополнительные, но их обычно просят для платёжного поручения.
            // Mandatory parts of a Russian account: recipient, account, correspondent account,
            // BIC and the bank. INN and KPP are optional but usually needed for a transfer.
            'fields' => [
                ['key' => 'recipient', 'value' => 'Местная религиозная организация «Община»'],
                ['key' => 'account', 'value' => '40700000000000000000'],
                ['key' => 'corr_account', 'value' => '30100000000000000000'],
                ['key' => 'bik', 'value' => '044525000'],
                ['key' => 'bank', 'value' => 'ПАО «Банк», г. Москва'],
                ['key' => 'inn', 'value' => '7700000000'],
                ['key' => 'kpp', 'value' => '770001001'],
                ['key' => 'purpose', 'value' => 'Пожертвование'],
            ],
        ],
        /*
         * Счёт вне России описывается теми же полями: в словаре модуля уже есть IBAN
         * и SWIFT, остальное добавляется своей подписью.
         * An account outside Russia uses the same fields: the module dictionary already
         * ships IBAN and SWIFT, anything else gets a custom label.
         *
         * [
         *     'kind' => ['ru' => 'Банковский перевод', 'en' => 'Bank transfer'],
         *     'fields' => [
         *         ['key' => 'recipient', 'value' => 'Gemeinde St. Anna'],
         *         ['key' => 'iban', 'value' => 'DE00000000000000000000'],
         *         ['key' => 'swift', 'value' => 'ABCDEFGHXXX'],
         *         ['key' => 'bank', 'value' => 'Beispielbank AG'],
         *         ['label' => ['ru' => 'Назначение', 'en' => 'Reference'], 'value' => 'Spende'],
         *     ],
         * ],
         */
    ],
];
