<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RoleAuthorization;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Sanctum\TransientToken;

final class AuthController extends Controller
{
    private static ?string $dummyPasswordHash = null;

    public function page()
    {
        return Inertia::render('Login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string', 'device_name' => 'sometimes|string|max:100']);
        self::$dummyPasswordHash ??= Hash::make(Str::random(48));
        $user = User::where('email', $data['email'])->first();
        $passwordMatches = Hash::check($data['password'], $user?->password ?? self::$dummyPasswordHash);
        if (! $user || ! $passwordMatches) {
            throw ValidationException::withMessages(['email' => 'The provided credentials are invalid.']);
        }
        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $data['password']])->save();
        }
        if ($request->is('api/*')) {
            $token = app(TenantContext::class)->run($user, null, function () use ($data) {
                $plain = bin2hex(random_bytes(32));
                $row = DB::selectOne('SELECT riceflow_private.issue_personal_token(?, ?) AS id', [$data['device_name'] ?? 'mobile', hash('sha256', $plain)]);

                return $row->id.'|'.$plain;
            }, 'actor');

            return response()->json(['token' => $token]);
        }
        $membership = app(TenantContext::class)->run($user, null, function () use ($user): ?object {
            foreach (DB::table('business_memberships')->where('user_id', $user->id)->where('status', 'active')->orderBy('business_id')->get(['business_id']) as $candidate) {
                if (app(RoleAuthorization::class)->roles($user, (int) $candidate->business_id) !== []) {
                    $candidate->destination = app(RoleAuthorization::class)->allows($user, (int) $candidate->business_id, 'inventory.view')
                        ? '/businesses/'.$candidate->business_id
                        : '/businesses/'.$candidate->business_id.'/pos';

                    return $candidate;
                }
            }

            return null;
        }, 'discover');
        abort_unless($membership, 403, 'An assigned business role is required.');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect($membership->destination);
    }

    public function logout(Request $request)
    {
        if ($request->is('api/*')) {
            $token = $request->user()->currentAccessToken();
            if ($token instanceof TransientToken) {
                Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }
            } else {
                app(TenantContext::class)->run($request->user(), null, fn () => DB::selectOne('SELECT riceflow_private.revoke_personal_token(?) AS revoked', [$token->getKey()]), 'actor');
            }

            return response()->noContent();
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
