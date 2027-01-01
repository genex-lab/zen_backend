<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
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

        foreach ([599, 599, 600] as $seconds) {
            $this->travel($seconds)->seconds();
            Auth::forgetGuards();
            session()->flush();
            $response = $this->get('/');
            if ($seconds < 600) {
                $response->assertOk();
            }
        }

        $response->assertRedirect('/login');
        $this->assertGuest('web');
    }

    public function test_site_activity_does_not_extend_the_panel_session(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['is_stuff' => true]);
        $this->actingAs($admin, 'web')->get('/')->assertOk();

        $this->travel(9)->minutes();
        $this->get('/api/register')->assertOk();
        $this->travel(1)->minute();
        $this->get('/register/pending')->assertRedirect('/login');
        $this->assertGuest('web');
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
}
