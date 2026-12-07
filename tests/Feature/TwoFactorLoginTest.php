<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    private function userWith2fa(): User
    {
        return User::factory()->create([
            'password' => 'correct-horse-123',
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_user_can_register_and_log_in_without_2fa(): void
    {
        $this->post('/register', [
            'name' => 'Arslan',
            'email' => 'arslan@example.com',
            'password' => 'a-long-password-123',
            'password_confirmation' => 'a-long-password-123',
        ])->assertRedirect(route('miners.index'));

        $this->assertAuthenticated();
        $this->post(route('logout'));
        $this->assertGuest();

        $this->post('/login', ['email' => 'arslan@example.com', 'password' => 'a-long-password-123'])
            ->assertRedirect(route('miners.index'));
        $this->assertAuthenticated();
    }

    public function test_password_alone_is_not_enough_when_2fa_is_on(): void
    {
        $user = $this->userWith2fa();

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-123'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
        $this->get(route('miners.index'))->assertRedirect(route('login'));
    }

    public function test_wrong_code_is_rejected_and_correct_code_logs_in(): void
    {
        $user = $this->userWith2fa();
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-123']);

        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['code' => Totp::code($user->two_factor_secret)])
            ->assertRedirect(route('miners.index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_used_code_cannot_be_replayed(): void
    {
        $user = $this->userWith2fa();
        $code = Totp::code($user->two_factor_secret);

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-123']);
        $this->post('/two-factor-challenge', ['code' => $code]);
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'));
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-123']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_2fa_turned_off_during_login_fails_cleanly_not_500(): void
    {
        $user = $this->userWith2fa();
        $code = Totp::code($user->two_factor_secret);
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-123']);

        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_enabling_2fa_requires_a_valid_code(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-123']);

        $this->actingAs($user)->post(route('two-factor.enable'), ['password' => 'correct-horse-123']);
        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasTwoFactorEnabled());

        $this->actingAs($user)->post(route('two-factor.confirm'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        $this->actingAs($user)->post(route('two-factor.confirm'), ['code' => Totp::code($user->two_factor_secret)]);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_secret_is_encrypted_in_the_database(): void
    {
        $user = $this->userWith2fa();
        $raw = \DB::table('users')->where('id', $user->id)->value('two_factor_secret');

        $this->assertNotSame($user->two_factor_secret, $raw);
    }

    public function test_unknown_email_and_wrong_password_look_the_same(): void
    {
        $user = User::factory()->create(['password' => 'correct-horse-123']);

        $wrongPassword = $this->post('/login', ['email' => $user->email, 'password' => 'nope-nope-123']);
        $unknownEmail = $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'nope-nope-123']);

        $wrongPassword->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $unknownEmail->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertStatus(429);
    }
}
