// Edição do empreendimento na administração: máscaras de CPF e CNPJ
// (mesmos formatos que o questionário grava).
(function () {
    function digits(value, max) {
        return String(value || '').replace(/\D/g, '').slice(0, max);
    }

    function maskCpf(value) {
        var v = digits(value, 11);
        if (v.length <= 3) return v;
        if (v.length <= 6) return v.slice(0, 3) + '.' + v.slice(3);
        if (v.length <= 9) return v.slice(0, 3) + '.' + v.slice(3, 6) + '.' + v.slice(6);
        return v.slice(0, 3) + '.' + v.slice(3, 6) + '.' + v.slice(6, 9) + '-' + v.slice(9);
    }

    function maskCnpj(value) {
        var v = digits(value, 14);
        if (v.length <= 2) return v;
        if (v.length <= 5) return v.slice(0, 2) + '.' + v.slice(2);
        if (v.length <= 8) return v.slice(0, 2) + '.' + v.slice(2, 5) + '.' + v.slice(5);
        if (v.length <= 12) return v.slice(0, 2) + '.' + v.slice(2, 5) + '.' + v.slice(5, 8) + '/' + v.slice(8);
        return v.slice(0, 2) + '.' + v.slice(2, 5) + '.' + v.slice(5, 8) + '/' + v.slice(8, 12) + '-' + v.slice(12);
    }

    function bind(id, mask) {
        var input = document.getElementById(id);
        if (!input) return;
        input.addEventListener('input', function () { input.value = mask(input.value); });
    }

    bind('admin-edit-cpf', maskCpf);
    bind('admin-edit-cnpj', maskCnpj);
})();
