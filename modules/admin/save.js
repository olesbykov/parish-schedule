/**
 * Module settings form: save without reloading the page and show what was stored.
 * Форма настроек модуля: сохраняет без перезагрузки страницы и показывает, что
 * сохранилось.
 *
 * The plain form still works: the script is an enhancement, and any failure falls
 * back to the ordinary POST and redirect.
 * Обычная форма работает и без скрипта: скрипт только улучшает поведение, а при
 * любой ошибке форма отправляется обычным POST с редиректом.
 */
(function () {
    'use strict';

    function applyValues(form, values) {
        if (!values || typeof values !== 'object') {
            return;
        }
        Object.keys(values).forEach(function (key) {
            var field = form.elements.namedItem('settings[' + key + ']');
            if (!field || field.length) {
                // Списки и группы одноимённых полей не обновляются: строки
                // перестраивает свой скрипт, а не сохранение.
                // Lists and radio groups are left alone: their rows belong to the
                // rows script, not to the save answer.
                return;
            }
            var value = values[key];
            if (value !== null && typeof value === 'object') {
                return;
            }
            if (field.type === 'checkbox') {
                field.checked = !!value;
                return;
            }
            if (field.type === 'password' || field.type === 'file') {
                return;
            }
            field.value = value === null || value === undefined ? '' : String(value);
        });
    }

    function init(form) {
        var note = form.querySelector('[data-save-note]');
        var button = form.querySelector('button[type="submit"]');

        function show(ok, text) {
            if (!note) {
                return;
            }
            note.hidden = false;
            note.classList.remove('admin-note-ok', 'admin-note-err');
            note.classList.add(ok ? 'admin-note-ok' : 'admin-note-err');
            note.textContent = text;
        }

        function release() {
            form.removeAttribute('data-busy');
            if (button) {
                button.disabled = false;
            }
        }

        form.addEventListener('submit', function (event) {
            if (typeof window.fetch !== 'function' || typeof window.FormData !== 'function') {
                return;
            }
            event.preventDefault();
            if (form.getAttribute('data-busy') === '1') {
                return;
            }
            form.setAttribute('data-busy', '1');
            if (button) {
                button.disabled = true;
            }

            var data = new FormData(form);
            data.set('ajax', '1');

            fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'fetch',
                    'Accept': 'application/json'
                }
            }).then(function (response) {
                return response.json();
            }).then(function (result) {
                var ok = !!(result && result.ok);
                show(ok, String((result && result.text) || ''));
                if (ok) {
                    applyValues(form, result.values);
                }
                release();
            }).catch(function () {
                // Ответ пришёл не JSON-ом: отправляем форму старым способом,
                // чтобы владелец не потерял набранное.
                // The answer was not JSON: send the form the old way so the owner
                // never loses what they typed.
                release();
                form.submit();
            });
        });
    }

    function start() {
        Array.prototype.forEach.call(document.querySelectorAll('form[data-ajax-save]'), init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
