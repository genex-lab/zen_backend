<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\RegistrationCodeMail;
use App\Notifications\WelcomeMail;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const EMAIL = 'anne@example.com';

    private const DETAILS = [
        'first_name' => 'Anne',
        'last_name' => 'Évrard',
        'password' => 'UnePhrase!42',
        'password_confirmation' => 'UnePhrase!42',
    ];

    public function test_registration_uses_a_separate_session_and_returns_to_the_site(): void
    {
        Notification::fake();
        $this->get('/api/register?return_to='.urlencode('/offres?page=2#prix'))
            ->assertOk()->assertJsonPath('step', 'email')
            ->assertCookieMissing(config('session.cookie'))
            ->assertCookie(config('session.cookie').'_site');

        $code = $this->sendCode();
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);
        Notification::assertSentOnDemand(RegistrationCodeMail::class, fn ($mail, $channels, $recipient) => $recipient->routes['mail'] === self::EMAIL);
        $this->postJson('/api/register/verify', ['code' => $code])->assertJsonPath('step', 'details');
        $this->assertDatabaseCount('users', 0);

        $this->postJson('/api/register', self::DETAILS + ['is_stuff' => true, 'email' => 'other@example.com'])
            ->assertCreated()->assertJsonPath('redirect', '/offres?page=2#prix');

        $user = User::sole();
        $this->assertSame('Anne É', $user->name);
        $this->assertSame(self::EMAIL, $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check(self::DETAILS['password'], $user->password));
        $this->assertFalse($user->is_stuff);
        $this->assertFalse($user->canAccessPanel(Filament::getDefaultPanel()));
        $this->assertAuthenticatedAs($user, 'site');
        $this->assertGuest('web');
        Notification::assertSentTo($user, WelcomeMail::class, fn (WelcomeMail $mail) => str_contains(
            $mail->toMail($user)->introLines[0], 'Votre compte est prêt à être utilisé.'
        ));
    }

    public function test_admin_can_access_panel_and_duplicate_email_is_disclosed_only_after_verification(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['email' => strtoupper(self::EMAIL), 'is_stuff' => true]);
        $this->assertTrue($admin->canAccessPanel(Filament::getDefaultPanel()));
        $code = $this->sendCode();
        $this->postJson('/api/register/verify', ['code' => $code])->assertJsonPath('step', 'existing');
        $this->postJson('/api/register', self::DETAILS)->assertConflict();
        $this->assertGuest('site');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_email_and_skipping_verification_cannot_create_a_user(): void
    {
        Notification::fake();
        $this->postJson('/api/register/code', ['email' => 'invalid'])->assertInvalid('email');
        $this->postJson('/api/register', self::DETAILS)->assertConflict();
        $this->sendCode();
        $this->postJson('/api/register', self::DETAILS)->assertConflict();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_resend_returns_429_for_60_seconds_and_invalidates_the_previous_code(): void
    {
        Notification::fake();
        $this->freezeTime();
        $first = $this->sendCode();
        $this->travel(59)->seconds();
        $this->postJson('/api/register/code', ['email' => self::EMAIL])->assertTooManyRequests();
        $this->travel(1)->second();
        $second = $this->sendCode();
        $this->postJson('/api/register/verify', ['code' => $first])->assertInvalid('code');
        $this->postJson('/api/register/verify', ['code' => $second])->assertJsonPath('step', 'details');
        $this->postJson('/api/register/verify', ['code' => $second])->assertConflict();
    }

    public function test_code_field_accepts_twelve_characters_but_only_the_exact_code_verifies(): void
    {
        Notification::fake();
        $this->get('/register')->assertSee('maxlength="12"', false)->assertDontSee('pattern="[0-9]{6}"', false);
        $code = $this->sendCode();
        $this->postJson('/api/register/verify', ['code' => $code.'abc!?#'])
            ->assertUnprocessable()->assertJsonPath('errors.code.0', 'Code incorrect ou expiré. Vérifiez le code ou demandez-en un nouveau.');
        $this->postJson('/api/register/verify', ['code' => str_repeat('a', 13)])
            ->assertUnprocessable()->assertJsonPath('errors.code.0', 'Le champ est limité à 12 caractères.');
        $this->postJson('/api/register/verify', ['code' => $code])->assertJsonPath('step', 'details');
    }

    public function test_code_expires_after_ten_minutes(): void
    {
        Notification::fake();
        $this->freezeTime();
        $code = $this->sendCode();
        $this->travel(10)->minutes();
        $this->postJson('/api/register/verify', ['code' => $code])->assertInvalid('code');
        $this->postJson('/api/register', self::DETAILS)->assertConflict();
    }

    public function test_five_wrong_attempts_invalidate_the_code(): void
    {
        Notification::fake();
        $code = $this->sendCode();
        $wrongCode = $code === '000000' ? '111111' : '000000';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/register/verify', ['code' => $wrongCode])->assertInvalid('code');
        }

        $this->postJson('/api/register/verify', ['code' => $code])->assertInvalid('code');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_panel_registration_requires_a_non_empty_last_name(): void
    {
        Notification::fake();
        $code = $this->sendCode(panel: true);
        $this->postJson('/register/verify', ['code' => $code])->assertJsonPath('step', 'details');

        $this->from('/register')->post('/register', Arr::except(self::DETAILS, 'last_name'))
            ->assertRedirect('/register')->assertSessionHasErrors('last_name');
        $this->post('/register', ['last_name' => '   '] + self::DETAILS)
            ->assertSessionHasErrors(['last_name' => 'Saisissez votre nom de famille.']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_panel_registration_creates_only_a_panel_session_and_shows_approval_once(): void
    {
        Notification::fake();
        config(['cache.default' => 'database']);
        $cookie = config('session.cookie');
        $this->get('/register')->assertOk()->assertSee('Créer un compte')
            ->assertCookie($cookie)->assertCookieMissing($cookie.'_site');
        $code = $this->sendCode(panel: true);
        $this->postJson('/register/verify', ['code' => $code])->assertJsonPath('step', 'details');
        $this->from('/register')->post('/register', ['first_name' => ''] + self::DETAILS)
            ->assertRedirect('/register')->assertSessionHasErrors('first_name');
        $response = $this->post('/register', self::DETAILS + ['return_to' => '/offres'])
            ->assertStatus(303)->assertHeader('Location', '/register/pending')
            ->assertCookieMissing($cookie.'_site');

        $user = User::sole();
        $this->assertFalse($user->is_stuff);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertGuest('site');
        Notification::assertSentToTimes($user, WelcomeMail::class, 1);
        Notification::assertSentTo($user, WelcomeMail::class, fn (WelcomeMail $mail) => str_contains(
            $mail->toMail($user)->introLines[0], 'un administrateur du site approuve votre compte'
        ));

        $this->withCookie($cookie, $response->getCookie($cookie)->getValue());
        $this->app['auth']->forgetGuards();
        $this->get('/register/pending')->assertOk()->assertSeeText('Votre compte a bien été créé.')
            ->assertSeeText('Un administrateur du site doit encore approuver votre accès')
            ->assertSeeText('Déconnexion')->assertSee('action="'.url('/logout').'"', false);
        $this->get('/register/pending')->assertForbidden();
        $this->get('/')->assertForbidden();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest('web');
        $this->get('/register/pending')->assertRedirect('/login');
    }

    public function test_pending_page_requires_a_fresh_panel_registration(): void
    {
        $this->get('/register/pending')->assertRedirect('/login');
        $user = User::factory()->create(['is_stuff' => false]);
        $this->actingAs($user, 'site')->get('/register/pending')->assertRedirect('/login');
        $this->actingAs($user, 'web')->get('/register/pending')->assertForbidden();
        $admin = User::factory()->create(['is_stuff' => true]);
        $this->actingAs($admin, 'web')->get('/register/pending')->assertRedirect('/');
    }

    public function test_an_account_created_after_verification_cannot_be_overwritten(): void
    {
        Notification::fake();
        $code = $this->sendCode();
        $this->postJson('/api/register/verify', ['code' => $code])->assertOk();
        $existing = User::factory()->create(['email' => 'Anne@Example.COM']);
        $this->postJson('/api/register', self::DETAILS)->assertJsonPath('step', 'existing');
        $this->assertGuest('site');
        $this->assertSame($existing->name, User::sole()->name);
        Notification::assertNotSentTo($existing, WelcomeMail::class);
    }

    public function test_form_requires_a_name_and_strong_matching_password_and_accepts_a_missing_last_name(): void
    {
        Notification::fake();
        $this->get('/api/register?return_to=https://external.test/')->assertOk();
        $code = $this->sendCode();
        $this->postJson('/api/register/verify', ['code' => $code])->assertOk();
        foreach (['Trop!1', 'sansmajuscule!2', 'MINUSCULE!42', 'SansChiffres!', 'SansSymboles42'] as $password) {
            $this->postJson('/api/register', [
                'password' => $password, 'password_confirmation' => $password,
            ] + self::DETAILS)->assertInvalid('password');
        }
        $this->postJson('/api/register', ['first_name' => ' ', 'password_confirmation' => 'wrong'] + self::DETAILS)
            ->assertInvalid(['first_name', 'password']);
        $this->assertDatabaseCount('users', 0);
        $this->postJson('/api/register', ['last_name' => ''] + self::DETAILS)
            ->assertCreated()->assertJsonPath('redirect', '/');
        $this->assertSame('Anne', User::sole()->name);
    }

    public function test_registration_remembers_only_local_paths_across_reloads(): void
    {
        $this->from('/produits?tri=prix')->get('/api/register')
            ->assertSessionHas('registration.return_to', '/produits?tri=prix');
        $this->from('/api/register')->get('/api/register')
            ->assertSessionHas('registration.return_to', '/produits?tri=prix');

        foreach (['//external.test', '/\external.test', '/%2fexternal.test', 'https://external.test', "/\n/external.test"] as $source) {
            $this->get('/api/register?return_to='.urlencode($source))->assertSessionHas('registration.return_to', '/');
        }
    }

    public function test_api_accepts_a_return_path_from_the_client_without_loading_the_registration_page(): void
    {
        Notification::fake();
        $code = $this->sendCode();
        $this->postJson('/api/register/verify', ['code' => $code])->assertOk();
        $this->postJson('/api/register', self::DETAILS + ['return_to' => '/produits/42'])
            ->assertCreated()->assertJsonPath('redirect', '/produits/42');
    }

    private function sendCode(bool $panel = false): string
    {
        $response = $this->postJson($panel ? '/register/code' : '/api/register/code', ['email' => 'Anne@Example.COM']);
        $response->assertOk()->assertJsonPath('step', 'code')->assertJsonPath('email', self::EMAIL);
        $cookie = config('session.cookie').($panel ? '' : '_site');
        $this->withCredentials()->withCookie($cookie, $response->getCookie($cookie)->getValue());

        return Notification::sent(new AnonymousNotifiable, RegistrationCodeMail::class)->last()->code;
    }
}
