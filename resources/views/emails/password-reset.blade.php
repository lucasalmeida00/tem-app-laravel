<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Redefinição de senha - TEM</title>
</head>
{{-- Cores de public/assets/css/design-tokens.css, em CSS inline e layout em tabela para clientes de e-mail. --}}
<body style="margin:0; padding:0; background-color:#F4F5F7; font-family:Roboto, Arial, Helvetica, sans-serif; color:#3F3F46;">
    <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:#F4F5F7;">
        Use o link para definir uma nova senha na TEM. Ele vale por {{ $expireMinutes }} minutos.
    </div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F4F5F7" style="background-color:#F4F5F7;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:560px;">
                    <tr>
                        <td height="6" bgcolor="#1E3A8A" style="height:6px; line-height:6px; font-size:0; background-color:#1E3A8A; border-radius:12px 12px 0 0;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td bgcolor="#FFFFFF" style="background-color:#FFFFFF; border:1px solid #E4E4E7; border-top:0; border-radius:0 0 12px 12px; padding:32px 36px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center" style="padding-bottom:24px; border-bottom:1px solid #E4E4E7;">
                                        <img src="{{ $logoUrl }}" width="180" alt="TEM - Territorial Effectuation Monitoring" style="display:block; width:180px; max-width:100%; height:auto; border:0; outline:none; text-decoration:none;">
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding-top:28px; font-size:20px; line-height:28px; font-weight:bold; color:#09090B;">
                                        Redefinição de senha
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding-top:16px; font-size:15px; line-height:24px; color:#3F3F46;">
                                        Olá, {{ $name }}!
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding-top:12px; font-size:15px; line-height:24px; color:#3F3F46;">
                                        Recebemos um pedido para redefinir a senha da sua conta na plataforma TEM.
                                        Clique no botão abaixo para escolher uma nova senha.
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding:28px 0;">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td align="center" bgcolor="#1E3A8A" style="background-color:#1E3A8A; border-radius:8px;">
                                                    <a href="{{ $resetUrl }}" target="_blank" style="display:inline-block; padding:13px 32px; font-size:15px; line-height:20px; font-weight:bold; color:#FFFFFF; text-decoration:none; border-radius:8px;">Redefinir senha</a>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="font-size:14px; line-height:22px; color:#3F3F46;">
                                        Este link vale por <strong>{{ $expireMinutes }} minutos</strong> e só pode ser usado uma vez.
                                        Se você não pediu a redefinição, basta ignorar este e-mail: sua senha continua a mesma.
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding-top:24px;">
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td bgcolor="#EFF6FF" style="background-color:#EFF6FF; border-radius:8px; padding:14px 16px; font-size:13px; line-height:20px; color:#71717A;">
                                                    Se o botão não funcionar, copie e cole este endereço no navegador:<br>
                                                    <a href="{{ $resetUrl }}" target="_blank" style="color:#1E3A8A; text-decoration:underline; word-break:break-all;">{{ $resetUrl }}</a>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:20px 16px 0; font-size:12px; line-height:18px; color:#71717A;">
                            TEM - Territorial Effectuation Monitoring<br>
                            Mensagem automática, não é preciso responder.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
