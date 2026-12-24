<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\DatabaseIdentityVerifier;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RequiresRuntimeDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Unique client per test; the real middleware remains enabled.
        $this->withServerVariables(['REMOTE_ADDR' => '198.18.'.(hexdec(substr(hash('sha256', $this->name()), 0, 2))).'.'.(hexdec(substr(hash('sha256', $this->name()), 2, 2)))]);
        DatabaseIdentityVerifier::verifyAuthConnection();
    }

    public function test_mobile_token_authenticates_and_logout_revokes_it(): void
    {
        $login = $this->postJson('/api/v1/login', ['email' => 'fixture-owner-a@riceflow.test', 'password' => 'fictional-only-test-password', 'device_name' => 'test'])->assertOk();
        $token = $login->json('token');
        $this->withToken($token)->getJson('/api/v1/businesses')->assertOk();
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/v1/logout')->assertNoContent();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/businesses')->assertUnauthorized();
    }

    public function test_invalid_credentials_and_public_registration_are_rejected(): void
    {
        $unknown = $this->postJson('/api/v1/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertUnprocessable();
        $known = $this->postJson('/api/v1/login', ['email' => 'fixture-owner-a@riceflow.test', 'password' => 'wrong'])->assertUnprocessable();
        $this->assertSame($unknown->json('errors.email.0'), $known->json('errors.email.0'));
        $this->postJson('/api/v1/register', [])->assertNotFound();
    }

    public function test_web_login_rejects_invalid_credentials_with_the_same_generic_message(): void
    {
        $unknown = $this->from('/login')->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong']);
        $known = $this->from('/login')->post('/login', ['email' => 'fixture-owner-a@riceflow.test', 'password' => 'wrong']);

        $unknown->assertRedirect('/login')->assertSessionHasErrors('email');
        $known->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertSame(
            $unknown->getSession()->get('errors')->first('email'),
            $known->getSession()->get('errors')->first('email'),
        );
    }

    public function test_invited_staff_can_login_to_web(): void
    {
        $this->post('/login', ['email' => 'fixture-owner-a@riceflow.test', 'password' => 'fictional-only-test-password'])
            ->assertRedirect('/businesses/910001');
        $this->assertAuthenticated();

        $this->get('/businesses/910001')->assertOk();
    }

    public function test_mobile_login_rejects_a_malformed_email_without_exposing_identity_details(): void
    {
        $this->postJson('/api/v1/login', ['email' => 'not-an-email', 'password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_web_login_rehashes_an_outdated_password_using_laravels_configured_hasher(): void
    {
        $user = User::query()->where('email', 'fixture-owner-a@riceflow.test')->firstOrFail();
        $originalHash = $user->getAuthPassword();
        $originalRounds = (int) config('hashing.bcrypt.rounds', 4);
        Hash::driver()->setRounds(4);
        $user->forceFill(['password' => Hash::make('fictional-only-test-password', ['rounds' => 4])])->save();

        try {
            config(['hashing.bcrypt.rounds' => 5]);
            Hash::driver()->setRounds(5);
            $outdatedHash = $user->fresh()->getAuthPassword();
            $this->assertTrue(Hash::needsRehash($outdatedHash));

            $this->post('/login', ['email' => 'fixture-owner-a@riceflow.test', 'password' => 'fictional-only-test-password'])
                ->assertRedirect('/businesses/910001');

            $rehash = User::query()->where('email', 'fixture-owner-a@riceflow.test')->firstOrFail()->getAuthPassword();
            $this->assertNotSame($outdatedHash, $rehash);
            $this->assertFalse(Hash::needsRehash($rehash));
        } finally {
            Hash::driver()->setRounds($originalRounds);
            config(['hashing.bcrypt.rounds' => $originalRounds]);
            $user->forceFill(['password' => $originalHash])->save();
        }
    }

    public function test_api_logout_handles_session_auth_without_a_personal_token(): void
    {
        $this->post('/login', ['email' => 'fixture-owner-a@riceflow.test', 'password' => 'fictional-only-test-password'])
            ->assertRedirect('/businesses/910001');
        $this->postJson('/api/v1/logout')->assertNoContent();

        $this->assertGuest('web');
    }
}
