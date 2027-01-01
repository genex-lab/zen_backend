<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_panel_activity_renews_the_ten_minute_idle_timeout(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['is_stuff' => true]);
        Auth::guard('web')->login($admin);
        $response = $this->get('/')->assertOk();
        $cookie = config('session.cookie');
        $this->withCookie($cookie, $response->getCookie($cookie)->getValue());

        $this->requestAfter(599, '/')->assertOk();
        $this->requestAfter(599, '/')->assertOk();
        $this->requestAfter(600, '/')->assertRedirect('/login');
        $this->assertGuest('web');
    }

    public function test_site_and_panel_idle_timeouts_are_independent(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['is_stuff' => true]);
        $cookie = config('session.cookie');
        Auth::guard('web')->login($admin);
        $panel = $this->get('/')->assertOk();
        $this->withCookie($cookie, $panel->getCookie($cookie)->getValue());

        Auth::forgetGuards();
        session()->flush();
        session()->migrate();
        Auth::guard('site')->login($admin);
        $site = $this->get('/api/register')->assertRedirect('/');
        $this->withCookie($cookie.'_site', $site->getCookie($cookie.'_site')->getValue());

        $this->requestAfter(0, '/')->assertOk();
        $this->requestAfter(540, '/api/register')->assertRedirect('/');
        $this->requestAfter(60, '/register/pending')->assertRedirect('/login');
        $this->assertGuest('web');
        $this->requestAfter(601, '/api/register')->assertRedirect('/');
        $this->assertAuthenticatedAs($admin, 'site');
    }

    public function test_admin_login_does_not_offer_remember_me(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSeeLivewire(Login::class)
            ->assertSee('Connexion')
            ->assertDontSee('Se souvenir de moi')
            ->assertDontSee('type="checkbox"', false);
    }

    public function test_admin_login_ignores_a_submitted_remember_flag(): void
    {
        $admin = User::factory()->create(['is_stuff' => true, 'remember_token' => null]);

        Livewire::test(Login::class)
            ->set('data.email', $admin->email)
            ->set('data.password', 'password')
            ->set('data.remember', true)
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertNull($admin->refresh()->remember_token);
    }

    private function requestAfter(int $seconds, string $path): TestResponse
    {
        $this->travel($seconds)->seconds();
        Auth::forgetGuards();
        session()->flush();

        return $this->get($path);
    }
}
