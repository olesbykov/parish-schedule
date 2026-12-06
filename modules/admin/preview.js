/**
 * Message preview: switch the field groups and keep the send form in step.
 * Предпросмотр сообщения: переключает группы полей и держит форму отправки в такт.
 *
 * Two things used to be wrong here. The field group was chosen on the server, so
 * changing the post kind needed a full page reload and switching back was
 * impossible without one. And the send form carried hidden copies of the
 * parameters printed by the server, so a value edited right before pressing
 * "Send" was silently ignored.
 * Здесь было неверно две вещи. Группу полей выбирал сервер, поэтому смена типа
 * поста требовала перезагрузки, а вернуться назад без неё было нельзя. Форма
 * отправки несла скрытые копии параметров, напечатанные сервером, поэтому
 * значение, поправленное прямо перед «Отправить», молча терялось.
 *
 * Without this script everything still works, only with a reload when the kind
 * changes: the hidden fields already hold what the preview showed.
 * Без этого скрипта всё тоже работает, только при смене типа нужна перезагрузка:
 * скрытые поля уже содержат то, что показал предпросмотр.
 */
(function () {
    'use strict';

    var form = document.querySelector('[data-preview-form]');
    if (!form) {
        return;
    }

    var kind = form.querySelector('[data-kind]');
    var groups = Array.prototype.slice.call(form.querySelectorAll('[data-kind-group]'));

    // Показывает группу полей выбранного типа и прячет остальные.
    // Shows the field group of the chosen kind and hides the others.
    function toggleGroups() {
        var value = kind ? kind.value : 'reminder';
        groups.forEach(function (group) {
            group.hidden = group.getAttribute('data-kind-group') !== value;
        });
    }

    if (kind) {
        kind.addEventListener('change', toggleGroups);
    }
    toggleGroups();

    var send = document.querySelector('[data-send-form]');
    if (!send) {
        return;
    }

    // Поля, которые форма отправки повторяет скрытыми: их значения должны
    // совпадать с тем, что владелец видит в предпросмотре.
    // The fields the send form repeats as hidden inputs: their values must match
    // what the owner sees in the preview.
    var names = ['kind', 'event', 'hours', 'days', 'buttons', 'post_url', 'post_url_label', 'post_image', 'post_image_alt'];

    function sync() {
        names.forEach(function (name) {
            var from = form.elements[name];
            var to = send.elements[name];
            if (from && to) {
                to.value = from.value;
            }
        });
    }

    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    send.addEventListener('submit', sync);
    sync();
})();
