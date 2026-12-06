<?php
/**
 * Donations module strings, Russian.
 * Строки модуля пожертвований, русский.
 *
 * The file is merged into the core dictionary when the module loads, so templates call
 * Lang::t('donations.title') exactly like any engine string.
 * Файл сливается со словарём ядра при загрузке модуля, поэтому шаблоны зовут
 * Lang::t('donations.title') так же, как любую строку движка.
 */
declare(strict_types=1);

return [
    'donations.title' => 'Пожертвования',
    'donations.intro' => 'Поддержать общину можно так:',
    'donations.more' => 'Все способы поддержки',
    'donations.empty' => 'Способы пожертвований пока не указаны.',

    /*
     * Подписи банковских реквизитов.
     * В настройках модуля достаточно указать ключ поля ('account', 'bik', …), и подпись
     * возьмётся отсюда. Свою подпись тоже можно задать — полем 'label'.
     * Набор покрывает российские реквизиты (р/с, к/с, БИК, ИНН, КПП) и международные
     * (IBAN, SWIFT): движок рассчитан не только на российские приходы.
     *
     * Bank detail labels.
     * The module settings only name the field key ('account', 'bik', …) and the label is
     * taken from here. A custom label is possible too, through the 'label' field.
     * The set covers Russian details (account, correspondent account, BIC, INN, KPP) and
     * international ones (IBAN, SWIFT): the engine is not limited to Russian parishes.
     */
    'donations.field.recipient' => 'Получатель',
    'donations.field.account' => 'Расчётный счёт',
    'donations.field.corr_account' => 'Корреспондентский счёт',
    'donations.field.bik' => 'БИК',
    'donations.field.bank' => 'Банк',
    'donations.field.inn' => 'ИНН',
    'donations.field.kpp' => 'КПП',
    'donations.field.purpose' => 'Назначение платежа',
    'donations.field.iban' => 'IBAN',
    'donations.field.swift' => 'SWIFT / BIC',
    'donations.field.phone' => 'Телефон',
    'donations.needs' => 'На что собираем',
    'donations.needMore' => 'Подробнее о сборе',
    'donations.postTitle' => 'Поддержите общину',
    'donations.postWays' => 'Как помочь:',
    'donations.postButton' => 'Пожертвовать',
];
