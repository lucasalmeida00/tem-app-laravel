<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const CONFIRMATION = 'Um link para redefinição de senha foi enviado para o seu e-mail. Verifique sua caixa de entrada e a pasta de spam.';
    private const INVALID_LINK = 'Este link de redefinição de senha é inválido ou expirou.';

    private bool $recaptchaPasses = true;

    protected function setUp(): void
    {
        parent::setUp();

        // O recurso nasce desligado (config/tem.php); estes testes cobrem o recurso ligado.
        config(['tem.password_reset_enabled' => true]);

        // Fora do ambiente local a RecaptchaRule consulta o Google; aqui a resposta é simulada (aprovada por padrão).
        Http::preventStrayRequests();
        Http::fake([
            'www.google.com/recaptcha/api/siteverify' => fn () => Http::response([
                'success' => $this->recaptchaPasses,
                'score' => $this->recaptchaPasses ? 0.9 : 0.1,
            ]),
        ]);
    }

    private function user(string $email = 'maria@example.test', string $password = 'senha-antiga-123'): User
    {
        return User::create([
            'name' => 'Maria Fictícia',
            'email' => $email,
            'password' => Hash::make($password),
            'is_reviewer' => false,
            'lgpd_accepted_at' => now(),
        ]);
    }

    private function requestLink(string $email)
    {
        return $this->from('/forgot-password')->post('/forgot-password', [
            'email' => $email,
            'recaptcha_token' => 'token-de-teste',
        ]);
    }

    /** Pede o link e devolve [token, url] capturados da notificação enviada. */
    private function requestLinkAndCapture(User $user): array
    {
        Notification::fake();
        $this->requestLink($user->email);

        $captured = [];
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use (&$captured, $user) {
            $captured = [$notification->token, $notification->resetUrl($user)];

            return true;
        });

        return $captured;
    }

    private function submitNewPassword(string $token, string $email, string $password = 'nova-senha-456', ?string $confirmation = null)
    {
        return $this->post('/reset-password', [
            'token' => $token,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ]);
    }

    private function login(string $email, string $password)
    {
        return $this->postJson('/login', [
            'email' => $email,
            'password' => $password,
            'recaptcha_token' => 'token-de-teste',
        ]);
    }

    public function test_login_page_links_to_the_recovery_page(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('href="' . route('password.request') . '"', false)
            ->assertDontSee('Entre em contato com o suporte');

        $this->get('/forgot-password')
            ->assertOk()
            ->assertSee('Esqueceu a senha?')
            ->assertSee('Enviar link de redefinição')
            ->assertSee('logo-pep.png');
    }

    public function test_registered_email_receives_the_reset_email(): void
    {
        Notification::fake();
        $user = $this->user();

        $this->requestLink($user->email)
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status', self::CONFIRMATION);

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    }

    public function test_unregistered_email_gets_the_same_response_and_nothing_is_sent(): void
    {
        Notification::fake();
        $user = $this->user();

        $registered = $this->requestLink($user->email);
        $unknown = $this->requestLink('ninguem@example.test');

        $this->assertSame($registered->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($registered->headers->get('Location'), $unknown->headers->get('Location'));
        $unknown->assertSessionHas('status', self::CONFIRMATION)->assertSessionHasNoErrors();

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
        Notification::assertCount(1);
    }

    public function test_only_one_email_per_minute_per_address_with_identical_response(): void
    {
        Notification::fake();
        $user = $this->user();

        $first = $this->requestLink($user->email);
        $second = $this->requestLink($user->email);

        $this->assertSame($first->getStatusCode(), $second->getStatusCode());
        $this->assertSame($first->headers->get('Location'), $second->headers->get('Location'));
        $second->assertSessionHas('status', self::CONFIRMATION)->assertSessionHasNoErrors();
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);

        // O mesmo limite vale para e-mail não cadastrado, sem resposta diferente.
        $this->requestLink('ninguem@example.test');
        $this->requestLink('ninguem@example.test')
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status', self::CONFIRMATION)
            ->assertSessionHasNoErrors();

        $this->travel(61)->seconds();
        $this->requestLink($user->email)->assertSessionHas('status', self::CONFIRMATION);
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 2);
    }

    public function test_request_is_refused_when_recaptcha_fails(): void
    {
        Notification::fake();
        $user = $this->user();

        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHasErrors('recaptcha_token');

        $this->recaptchaPasses = false;
        $this->requestLink($user->email)->assertSessionHasErrors('recaptcha_token');

        Notification::assertNothingSent();
    }

    public function test_email_is_in_portuguese_with_button_link_and_platform_identity(): void
    {
        $user = $this->user();
        [$token, $url] = $this->requestLinkAndCapture($user);

        $mail = (new ResetPasswordNotification($token))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Redefinição de senha - TEM', $mail->subject);
        $this->assertStringContainsString('/reset-password/' . $token, $url);
        $this->assertStringContainsString('Redefinir senha', $html);
        $this->assertStringContainsString('60 minutos', $html);
        $this->assertStringContainsString('ignor', $html);
        // botão + link em texto
        $this->assertGreaterThanOrEqual(3, substr_count($html, e($url)));
        // logo com URL absoluta a partir de APP_URL e cor primária da plataforma
        $this->assertStringContainsString(rtrim(config('app.url'), '/') . '/assets/img/tem-logo.png', $html);
        $this->assertStringContainsStringIgnoringCase('#1E3A8A', $html);
        // remetente vem da configuração, nada fixo na notificação
        $this->assertEmpty($mail->from);
    }

    public function test_email_link_opens_the_new_password_form(): void
    {
        $user = $this->user();
        [, $url] = $this->requestLinkAndCapture($user);

        $this->get($url)
            ->assertOk()
            ->assertSee('Definir nova senha')
            ->assertSee('name="password_confirmation"', false)
            ->assertDontSee(self::INVALID_LINK);
    }

    public function test_password_is_changed_and_user_goes_to_login_without_being_logged_in(): void
    {
        $user = $this->user('maria@example.test', 'senha-antiga-123');
        [$token] = $this->requestLinkAndCapture($user);

        $this->submitNewPassword($token, $user->email, 'nova-senha-456')
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Senha redefinida com sucesso. Entre com a nova senha.');

        $this->assertGuest();
        $this->get('/login')->assertSee('Senha redefinida com sucesso. Entre com a nova senha.');

        $this->login($user->email, 'senha-antiga-123')->assertStatus(422);
        $this->assertGuest();
        $this->login($user->email, 'nova-senha-456')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_token_shows_clear_message_with_link_to_request_again(): void
    {
        $user = $this->user();
        $this->requestLinkAndCapture($user);

        $this->get('/reset-password/token-inventado?email=' . urlencode($user->email))
            ->assertOk()
            ->assertSee(self::INVALID_LINK)
            ->assertSee('Pedir um novo link')
            ->assertSee('href="' . route('password.request') . '"', false)
            ->assertDontSee('name="password_confirmation"', false);

        $this->submitNewPassword('token-inventado', $user->email)
            ->assertOk()
            ->assertSee(self::INVALID_LINK)
            ->assertSee('Pedir um novo link');

        $this->login($user->email, 'nova-senha-456')->assertStatus(422);
    }

    public function test_expired_token_is_refused(): void
    {
        $user = $this->user();
        [$token, $url] = $this->requestLinkAndCapture($user);

        $this->travel(59)->minutes();
        $this->get($url)->assertSee('Definir nova senha');

        $this->travel(2)->minutes();
        $this->get($url)->assertSee(self::INVALID_LINK)->assertSee('Pedir um novo link');
        $this->submitNewPassword($token, $user->email)->assertSee(self::INVALID_LINK);

        $this->login($user->email, 'nova-senha-456')->assertStatus(422);
        $this->login($user->email, 'senha-antiga-123')->assertOk();
    }

    public function test_token_works_only_once(): void
    {
        $user = $this->user();
        [$token, $url] = $this->requestLinkAndCapture($user);

        $this->submitNewPassword($token, $user->email, 'nova-senha-456')->assertRedirect('/login');

        $this->get($url)->assertSee(self::INVALID_LINK);
        $this->submitNewPassword($token, $user->email, 'outra-senha-789')->assertSee(self::INVALID_LINK);

        $this->login($user->email, 'outra-senha-789')->assertStatus(422);
        $this->login($user->email, 'nova-senha-456')->assertOk();
    }

    public function test_new_password_follows_signup_rules(): void
    {
        $user = $this->user();
        [$token, $url] = $this->requestLinkAndCapture($user);

        $this->from($url)->post('/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'curta', 'password_confirmation' => 'curta',
        ])->assertRedirect($url)->assertSessionHasErrors(['password' => 'A senha deve ter no mínimo 8 caracteres.']);

        $this->from($url)->post('/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'nova-senha-456', 'password_confirmation' => 'diferente-456',
        ])->assertRedirect($url)->assertSessionHasErrors(['password' => 'As senhas não conferem.']);

        $this->from($url)->post('/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => '', 'password_confirmation' => '',
        ])->assertSessionHasErrors(['password' => 'A senha é obrigatória.']);

        // Nada mudou e o token continua válido depois dos erros de validação.
        $this->login($user->email, 'senha-antiga-123')->assertOk();
        $this->submitNewPassword($token, $user->email, 'nova-senha-456')->assertRedirect('/login');
    }

    public function test_email_link_is_built_from_app_url_even_with_forged_host_headers(): void
    {
        config(['mail.default' => 'array', 'app.url' => 'https://tem.example.test']);
        $user = $this->user();

        $this->withHeaders([
            'Host' => 'atacante.example.test',
            'X-Forwarded-Host' => 'atacante.example.test',
            'X-Forwarded-Proto' => 'http',
        ])->from('/forgot-password')->post('/forgot-password', [
            'email' => $user->email,
            'recaptcha_token' => 'token-de-teste',
        ])->assertSessionHas('status', self::CONFIRMATION);

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $html = (string) $message->getHtmlBody();
        $text = (string) $message->getTextBody();

        $this->assertStringNotContainsString('atacante.example.test', $html);
        $this->assertStringNotContainsString('atacante.example.test', $text);

        preg_match_all('/href="([^"]*reset-password[^"]*)"/', $html, $hrefs);
        $this->assertNotEmpty($hrefs[1]);
        foreach ($hrefs[1] as $href) {
            $this->assertStringStartsWith('https://tem.example.test/reset-password/', $href);
        }

        preg_match('/\S+reset-password\S+/', $text, $textLink);
        $this->assertNotEmpty($textLink);
        $this->assertStringStartsWith('https://tem.example.test/reset-password/', $textLink[0]);
    }

    public function test_mailer_failure_gets_the_same_response_and_is_reported(): void
    {
        Exceptions::fake();
        Mail::extend('falha', fn () => new class extends \Symfony\Component\Mailer\Transport\AbstractTransport {
            protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
            {
                throw new \Symfony\Component\Mailer\Exception\TransportException('SMTP fora do ar');
            }

            public function __toString(): string
            {
                return 'falha';
            }
        });
        config(['mail.mailers.falha' => ['transport' => 'falha'], 'mail.default' => 'falha']);
        $user = $this->user();

        $failed = $this->requestLink($user->email);
        $unknown = $this->requestLink('ninguem@example.test');

        $failed->assertRedirect('/forgot-password')
            ->assertSessionHas('status', self::CONFIRMATION)
            ->assertSessionHasNoErrors();
        $this->assertSame($unknown->getStatusCode(), $failed->getStatusCode());
        $this->assertSame($unknown->headers->get('Location'), $failed->headers->get('Location'));

        Exceptions::assertReported(\Symfony\Component\Mailer\Exception\TransportException::class);
    }

    public function test_disabled_feature_answers_404_on_the_four_routes_and_hides_the_login_link(): void
    {
        config(['tem.password_reset_enabled' => false]);
        Notification::fake();
        $user = $this->user();

        $this->get('/forgot-password')->assertNotFound();
        $this->requestLink($user->email)->assertNotFound();
        $this->get('/reset-password/qualquer-token?email=' . urlencode($user->email))->assertNotFound();
        $this->submitNewPassword('qualquer-token', $user->email)->assertNotFound();

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('Esqueceu a senha?')
            ->assertDontSee('forgot-password');

        Notification::assertNothingSent();
        $this->login($user->email, 'senha-antiga-123')->assertOk();
    }
}
