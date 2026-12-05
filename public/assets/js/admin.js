// Área de administração: "selecionar todos" da tabela de empreendimentos.
(function () {
    var selectAll = document.getElementById('admin-select-all');
    if (!selectAll) return;

    function rows() {
        return Array.prototype.slice.call(document.querySelectorAll('.js-admin-select'));
    }

    function syncSelectAll() {
        var all = rows();
        var checked = all.filter(function (box) { return box.checked; }).length;

        selectAll.checked = all.length > 0 && checked === all.length;
        selectAll.indeterminate = checked > 0 && checked < all.length;
    }

    selectAll.addEventListener('change', function () {
        rows().forEach(function (box) { box.checked = selectAll.checked; });
        syncSelectAll();
    });

    rows().forEach(function (box) {
        box.addEventListener('change', syncSelectAll);
    });

    syncSelectAll();
})();

// Tooltips do motivo de "incompleto" e das pendências cadastrais (coluna "Completo").
(function () {
    if (!window.bootstrap || !window.bootstrap.Tooltip) return;

    Array.prototype.slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]')).forEach(function (el) {
        new window.bootstrap.Tooltip(el);
    });
})();
