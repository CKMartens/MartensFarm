// Bewerbungsseite (Verwaltung): leere Zusatzzeilen einklappen, Link kopieren, Farbfelder abgleichen.
// Ohne JavaScript geht alles auch: Dann stehen einfach alle Zeilen da.
(function () {
    'use strict';

    function isEmpty(row) {
        var fields = row.matches('input, textarea') ? [row] : row.querySelectorAll('input[type=text], input[type=number], textarea');
        for (var i = 0; i < fields.length; i++) {
            if (fields[i].value.trim() !== '') { return false; }
        }
        return true;
    }

    document.querySelectorAll('.js-rows').forEach(function (group) {
        var rows = Array.prototype.slice.call(group.querySelectorAll('.js-row'));
        var add = group.querySelector('.js-add');
        if (!rows.length || !add) { return; }
        // Alle gefüllten Zeilen zeigen, dazu genau eine leere
        var shownEmpty = false;
        rows.forEach(function (row) {
            if (isEmpty(row)) {
                if (shownEmpty) { row.hidden = true; } else { shownEmpty = true; }
            }
        });
        function update() { add.hidden = !rows.some(function (r) { return r.hidden; }); }
        add.addEventListener('click', function () {
            var next = rows.find(function (r) { return r.hidden; });
            if (next) {
                next.hidden = false;
                var f = next.matches('input') ? next : next.querySelector('input, textarea');
                if (f) { f.focus(); }
            }
            update();
        });
        update();
    });

    document.querySelectorAll('.js-copy').forEach(function (btn) {
        var target = document.getElementById(btn.dataset.target);
        if (!target || !navigator.clipboard) { return; }
        btn.hidden = false;
        btn.addEventListener('click', function () {
            navigator.clipboard.writeText(target.value).then(function () {
                btn.textContent = 'Kopiert ✓';
                setTimeout(function () { btn.textContent = 'Link kopieren'; }, 2000);
            });
        });
    });

    var picker = document.querySelector('.js-color');
    var text = document.querySelector('.js-color-text');
    if (picker && text) {
        picker.addEventListener('input', function () { text.value = picker.value.toUpperCase(); });
        text.addEventListener('input', function () {
            var v = text.value.trim();
            if (/^#?[0-9a-fA-F]{6}$/.test(v)) { picker.value = (v[0] === '#' ? v : '#' + v).toLowerCase(); }
        });
    }
})();
