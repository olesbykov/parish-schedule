/*
 * Collapsible header menu on a narrow screen.
 * Свёрнутое меню в шапке на узком экране.
 *
 * The burger only works when this file loads: the page marks <html> with the js
 * class before paint, and the stylesheet collapses the menu only under that
 * class. Without the script the menu stays a plain list, so a failed download
 * costs nothing but the collapse.
 * Бургер работает только когда этот файл загрузился: страница помечает <html>
 * классом js до отрисовки, и стили сворачивают меню только под этим классом.
 * Без скрипта меню остаётся обычным списком, поэтому неудачная загрузка стоит
 * ровно ничего, кроме сворачивания.
 */
(function () {
    'use strict';

    var toggle = document.querySelector('.nav-toggle');
    var menu = document.getElementById('topnav');
    if (!toggle || !menu) {
        return;
    }

    function setOpen(open) {
        menu.classList.toggle('is-open', open);
        toggle.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    toggle.addEventListener('click', function () {
        setOpen(!menu.classList.contains('is-open'));
    });

    /* A tap on a menu item leads somewhere: the panel must not stay open over the
       page the reader has just landed on. */
    /* Нажатие на пункт ведёт на другое место: панель не должна висеть над
       страницей, на которую читатель только что перешёл. */
    menu.addEventListener('click', function (event) {
        if (event.target && event.target.closest && event.target.closest('a')) {
            setOpen(false);
        }
    });

    /* Escape closes the panel, as it does for any other overlay. */
    /* Escape закрывает панель, как и любое другое всплывающее окно. */
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && menu.classList.contains('is-open')) {
            setOpen(false);
            toggle.focus();
        }
    });
}());
