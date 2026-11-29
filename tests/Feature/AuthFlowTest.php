<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Support\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('user', 'web');
    }

    public function test_registration_creates_an_unverified_user_and_redirects_to_the_notice(): void
    {
        Notification::fake();

        $this->post(route('register'), [
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'budi@example.com')->sole();

        $this->assertNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_registration_starts_with_zero_balance_and_points(): void
    {
        Notification::fake();

        $this->post(route('register'), [
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $user = User::query()->where('email', 'budi@example.com')->sole()->fresh();

        $this->assertSame(0, $user->balance);
        $this->assertSame(0, $user->points);
    }

    public function test_unverified_user_is_redirected_to_the_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Verifikasi email Anda');
    }

    public function test_the_forgot_and_reset_password_pages_render(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('Lupa kata sandi?');

        $this->get(route('password.reset', ['token' => 'dummy-token', 'email' => 'a@b.com']))
            ->assertOk()
            ->assertSee('dummy-token', false);
    }

    public function test_the_two_factor_challenge_page_requires_a_pending_login(): void
    {
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_user_can_verify_their_email_with_a_signed_link(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_the_verification_email_can_be_resent(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertSessionHas('status');

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_a_password_reset_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_a_password_reset_request_for_an_unknown_email_has_a_neutral_response(): void
    {
        $this->post(route('password.email'), ['email' => 'unknown@example.com'])
            ->assertSessionHas('status', 'Jika email terdaftar, tautan reset kata sandi telah dikirim.')
            ->assertSessionHasNoErrors();
    }

    public function test_a_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('sandi-baru-123', $user->fresh()->password));
    }

    public function test_login_without_two_factor_logs_the_user_in(): void
    {
        $user = User::factory()->create(['password' => 'password']);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        $user = User::factory()->create(['password' => 'password']);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login'), [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertRedirect();
        }

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }

    public function test_login_with_two_factor_requires_the_challenge(): void
    {
        $secret = TwoFactorAuthentication::generateSecret();

        $user = User::factory()->create([
            'password' => 'password',
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        $this->post(route('two-factor.challenge.verify'), [
            'code' => TwoFactorAuthentication::currentCode($secret),
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_two_factor_challenge_rejects_an_invalid_code(): void
    {
        $user = User::factory()->create([
            'password' => 'password',
            'two_factor_secret' => TwoFactorAuthentication::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->post(route('two-factor.challenge.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_two_factor_challenge_is_cleared_after_too_many_invalid_codes(): void
    {
        $user = User::factory()->create([
            'password' => 'password',
            'two_factor_secret' => TwoFactorAuthentication::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);

        for ($attempt = 1; $attempt < 5; $attempt++) {
            $this->post(route('two-factor.challenge.verify'), ['code' => 'WRONG'])
                ->assertSessionHasErrors('code');
        }

        $this->post(route('two-factor.challenge.verify'), ['code' => 'WRONG'])
            ->assertRedirect(route('login'));

        $this->assertFalse(session()->has('auth.two_factor.id'));
        $this->assertGuest();
    }

    public function test_a_two_factor_code_cannot_be_used_twice(): void
    {
        $secret = TwoFactorAuthentication::generateSecret();
        $user = User::factory()->create([
            'password' => 'password',
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);
        $code = TwoFactorAuthentication::currentCode($secret);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.challenge.verify'), ['code' => $code]);
        $this->assertAuthenticatedAs($user);

        auth()->logout();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.challenge.verify'), ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_google_login_requires_two_factor_when_enabled(): void
    {
        $user = User::factory()->create([
            'two_factor_secret' => TwoFactorAuthentication::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);
        $this->enableGoogleSignIn();
        $this->fakeGoogleUser($user->email);

        $this->get(route('auth.google.callback'))->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
    }

    public function test_google_login_revokes_the_password_of_an_unverified_account(): void
    {
        $user = User::factory()->unverified()->create(['password' => 'attacker-password']);
        $this->enableGoogleSignIn();
        $this->fakeGoogleUser($user->email);

        $this->get(route('auth.google.callback'));

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse(Hash::check('attacker-password', $user->password));
    }

    private function fakeGoogleUser(string $email): void
    {
        $googleUser = (new SocialiteUser)->map(['id' => '123', 'name' => 'Google User', 'email' => $email]);
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_google_redirect_returns_to_login_when_not_configured(): void
    {
        config()->set('services.google.enabled', true);
        config()->set('services.google.client_id', '');

        $this->get(route('auth.google.redirect'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    public function test_google_sign_in_is_disabled_by_default(): void
    {
        $this->assertFalse((bool) config('services.google.enabled'));

        $this->get(route('login'))->assertOk()->assertDontSee('Masuk dengan Google');
        $this->get(route('register'))->assertOk()->assertDontSee('Daftar dengan Google');

        $this->get(route('auth.google.redirect'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    private function enableGoogleSignIn(): void
    {
        config()->set('services.google.enabled', true);
        config()->set('services.google.client_id', 'test-client-id');
    }
}
