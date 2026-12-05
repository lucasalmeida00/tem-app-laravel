// Pedido de redefinição de senha: obtém o token do reCAPTCHA v3 (mesmo padrão do login) e envia o formulário.
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('forgot-form');
    const submitButton = document.getElementById('forgot-submit');
    if (!form) return;

    let ready = false;

    function submitWithToken(token) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'recaptcha_token';
        input.value = token;
        form.appendChild(input);

        ready = true;
        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Aguarde...';
        }
        form.submit();
    }

    form.addEventListener('submit', function (e) {
        if (ready) return;
        e.preventDefault();

        const fallback = 'bypass_for_local_testing';

        if (typeof grecaptcha !== 'undefined' && window.recaptchaSiteKey) {
            try {
                grecaptcha.ready(function () {
                    grecaptcha.execute(window.recaptchaSiteKey, { action: 'password_reset' })
                        .then(submitWithToken)
                        .catch(function () { submitWithToken(fallback); });
                });
            } catch (err) {
                submitWithToken(fallback);
            }
        } else {
            submitWithToken(fallback);
        }
    });
});
