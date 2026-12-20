<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\RequiresRuntimeDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use DatabaseTransactions;
    use RequiresRuntimeDatabase;

    public function test_mobile_token_authenticates_and_logout_revokes_it(): void
    {
        $user = User::factory()->create(['password' => 'fictional-test-password']);
        $login = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'fictional-test-password', 'device_name' => 'test'])->assertOk();
        $token = $login->json('token');
        $this->withToken($token)->getJson('/api/v1/businesses')->assertOk();
        $this->withToken($token)->postJson('/api/v1/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_invalid_credentials_and_public_registration_are_rejected(): void
    {
        $this->postJson('/api/v1/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/v1/register', [])->assertNotFound();
    }

    public function test_invited_staff_can_login_to_web(): void
    {
        $user = User::factory()->create(['password' => 'fictional-test-password']);
        $business = DB::table('businesses')->insertGetId(['name' => 'Fictional login business']);
        DB::table('business_memberships')->insert(['business_id' => $business, 'user_id' => $user->id, 'role' => 'staff']);
        $this->post('/login', ['email' => $user->email, 'password' => 'fictional-test-password'])->assertRedirect("/businesses/$business");
        $this->assertAuthenticatedAs($user);
    }

    public function test_api_logout_handles_session_auth_without_a_personal_token(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/logout')->assertNoContent();

        $this->assertGuest('web');
    }
}
