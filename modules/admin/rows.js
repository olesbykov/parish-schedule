/**
 * Rows of a settings list: add, remove, renumber.
 * Строки списка настроек: добавить, удалить, перенумеровать.
 *
 * The panel works without this script: an empty row at the bottom of a list is
 * filled and saved, and the next empty one appears. The script only makes that
 * obvious — an explicit button instead of a silent convention.
 * Панель работает и без этого скрипта: пустая строка внизу списка заполняется и
 * сохраняется, после чего появляется следующая. Скрипт лишь делает это очевидным —
 * явная кнопка вместо молчаливого соглашения.
 *
 * Every row carries data-row-path — the full field path the server built, such as
 * settings[ways][0][fields][1]. Renumbering replaces the LAST segment of that path and
 * rebuilds each field name from it. Working from the server-built path instead of
 * searching for "[number]" in a name is what makes nested lists safe: a name like
 * settings[ways][0][fields][1][value] has two indexes, and only the second belongs to
 * the row being moved.
 * Каждая строка несёт data-row-path — полный путь, собранный сервером, например
 * settings[ways][0][fields][1]. Переиндексация меняет ПОСЛЕДНИЙ сегмент этого пути и
 * пересобирает имена полей из него. Работа от пути, а не от поиска «[число]» в имени,
 * и делает вложенные списки безопасными: в имени settings[ways][0][fields][1][value]
 * два индекса, и только второй принадлежит перемещаемой строке.
 */
(function () {
    'use strict';

    /** Id is derived from the field name exactly as the server does it. */
    function idFor(name) {
        return 'f_' + name.replace(/[^a-z0-9_]/gi, '_');
    }

    /** Renumber every visible row of one list. */
    function renumber(list) {
        var rows = list.querySelectorAll('[data-row]');
        var index = 0;
        Array.prototype.forEach.call(rows, function (row) {
            if (row.hidden) {
                return;
            }
            var path = row.getAttribute('data-row-path') || '';
            if (path === '') {
                return;
            }
            var base = path.replace(/\[\d+\]$/, '');
            if (base === path) {
                return;
            }
            var next = base + '[' + index + ']';

            var renamedIds = {};

            Array.prototype.forEach.call(row.querySelectorAll('[name]'), function (field) {
                var name = field.getAttribute('name');
                if (name.indexOf(path + '[') !== 0) {
                    return;
                }
                var renamed = next + name.slice(path.length);
                field.setAttribute('name', renamed);
                if (field.id) {
                    var newId = idFor(renamed);
                    renamedIds[field.id] = newId;
                    field.id = newId;
                }
            });

            // Подписи держатся за поля по id. Если id поля переехал, а for остался
            // прежним, браузер связывает подпись с чужим полем — и одна строка
            // получает три подписи, а другая ни одной. Поэтому for переносится вслед.
            // Labels hold on to fields by id. If a field id moves and its for stays,
            // the browser ties the label to a foreign field: one row gets three labels
            // and another none. So for follows the field.
            Array.prototype.forEach.call(row.querySelectorAll('label[for]'), function (label) {
                var target = label.getAttribute('for');
                if (Object.prototype.hasOwnProperty.call(renamedIds, target)) {
                    label.setAttribute('for', renamedIds[target]);
                }
            });

            row.setAttribute('data-row-path', next);
            index++;
        });
    }

    /** Clear every field of a row so that it is dropped as empty on save. */
    function clear(row) {
        Array.prototype.forEach.call(row.querySelectorAll('input, select, textarea'), function (field) {
            if (field.type === 'checkbox' || field.type === 'radio') {
                field.checked = false;
                return;
            }
            field.value = field.tagName === 'SELECT' ? field.options[0].value : '';
        });
    }

    function init(list) {
        var add = list.querySelector('[data-row-add]');

        // Кнопки скрыты в разметке: человек без скрипта видит прежнее поведение.
        // The buttons are hidden in the markup: without the script the old behaviour
        // stays.
        if (add) {
            add.hidden = false;
        }
        Array.prototype.forEach.call(list.querySelectorAll('[data-row-del]'), function (button) {
            button.hidden = false;
        });

        if (add) {
            add.addEventListener('click', function () {
                var empty = list.querySelector('.row-empty');
                if (!empty) {
                    return;
                }
                var copy = empty.cloneNode(true);
                clear(copy);
                copy.hidden = false;
                copy.classList.remove('row-empty');
                var del = copy.querySelector('[data-row-del]');
                if (del) {
                    del.hidden = false;
                }
                empty.parentNode.insertBefore(copy, empty);
                renumber(list);
                var first = copy.querySelector('input, select, textarea');
                if (first) {
                    first.focus();
                }
            });
        }

        list.addEventListener('click', function (event) {
            var button = event.target.closest('[data-row-del]');
            if (!button) {
                return;
            }
            var row = button.closest('[data-row]');
            if (!row) {
                return;
            }
            // Строка очищается и скрывается, а не удаляется из разметки: так
            // сохранение не зависит от того, успел ли скрипт что-то перестроить.
            // The row is cleared and hidden rather than removed from the markup, so
            // saving does not depend on the script having rebuilt anything.
            clear(row);
            row.hidden = true;
            renumber(list);
        });
    }

    function start() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-rows]'), init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
