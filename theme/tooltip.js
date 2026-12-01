/*
 * Calendar tooltip: shows a chip's data-tip above or below, whichever keeps it on screen.
 * Подсказка календаря: показывает data-tip плашки сверху или снизу — так, чтобы она
 * осталась в пределах экрана.
 *
 * The tooltip itself is a CSS pseudo element on .cal-event, so a page with no JavaScript
 * still shows the full text through the native title-like attribute in browsers that
 * render it; this script only adds the placement logic.
 * Сама подсказка — псевдоэлемент в CSS, поэтому страница без JavaScript ничего не теряет:
 * скрипт только выбирает сторону и координаты.
 */
(function () {
    var chips = document.querySelectorAll('.cal-event');
    if (!chips.length) return;

    var WIDTH = 250; // ширина подсказки из CSS | the tooltip width from the CSS
    var GAP = 6;     // зазор между плашкой и подсказкой | gap between chip and tooltip
    var EDGE = 8;    // отступ от края окна | margin from the window edge
    var open = null;

    function hide() {
        if (open) {
            open.classList.remove('tip-open');
            open = null;
        }
    }

    function show(chip) {
        if (open === chip) return;
        hide();
        open = chip;

        // Ставим класс заранее и уводим подсказку за экран, чтобы измерить её высоту.
        // Set the class in advance and push the tooltip off screen to measure its height.
        chip.style.setProperty('--tip-left', '-9999px');
        chip.style.setProperty('--tip-top', '0px');
        chip.classList.add('tip-open');

        var rect = chip.getBoundingClientRect();
        var vh = window.innerHeight;
        var vw = document.documentElement.clientWidth;
        var height = parseFloat(getComputedStyle(chip, '::after').height) || 160;

        // По умолчанию подсказка идёт вниз; вверх — только если снизу не помещается.
        // Below by default; upwards only when there is no room below.
        var top = rect.bottom + GAP;
        if (top + height > vh - EDGE && rect.top - GAP - height > EDGE) {
            top = rect.top - GAP - height;
        }

        // По горизонтали прижимаем к краю окна, чтобы подсказка не вылезала вбок.
        // Clamp horizontally so the tooltip never sticks out sideways.
        var left = rect.left;
        if (left + WIDTH > vw - EDGE) left = vw - EDGE - WIDTH;
        if (left < EDGE) left = EDGE;

        chip.style.setProperty('--tip-left', Math.round(left) + 'px');
        chip.style.setProperty('--tip-top', Math.round(top) + 'px');
    }

    document.addEventListener('pointerover', function (e) {
        var chip = e.target.closest ? e.target.closest('.cal-event') : null;
        if (chip) show(chip);
        else hide();
    });

    // Прокрутка и изменение размера сдвигают плашки — подсказку закрываем, чтобы не висела не там.
    // Scrolling and resizing move the chips — close the tooltip so it does not hang in the wrong place.
    window.addEventListener('scroll', hide, { passive: true });
    window.addEventListener('resize', hide);
})();
