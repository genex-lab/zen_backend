<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FAQRCode\Google2FA;
use Tests\TestCase;

class OptionalTotpTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_is_sufficient_before_enrollment(): void
    {
        $user = User::factory()->create();
        $this->assertFalse(Filament::getPanel('zenmaster')->isMultiFactorAuthenticationRequired());

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_enrolled_user_must_complete_the_totp_challenge(): void
    {
        $user = User::factory()->create();
        $otp = app(Google2FA::class);
        $secret = $otp->generateSecretKey();
        $user->saveAppAuthenticationSecret($secret);

        $login = Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertGuest();

        $login->set('data.multiFactor.app.code', $otp->getCurrentOtp($secret))
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }
}
