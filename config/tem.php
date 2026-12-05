<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Recuperação de senha por e-mail
    |--------------------------------------------------------------------------
    |
    | Trava de publicação: desligada (padrão), as rotas de recuperação de senha
    | respondem 404 e o link "Esqueceu a senha?" some do login. Só ligar em
    | produção com SMTP configurado e o texto do e-mail aprovado.
    |
    */

    'password_reset_enabled' => (bool) env('TEM_PASSWORD_RESET_ENABLED', false),

];
