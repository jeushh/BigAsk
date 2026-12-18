<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Sanctum\TransientToken;

final class AuthController extends Controller
{
    public function page()
    {
        return Inertia::render('Login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string', 'device_name' => 'sometimes|string|max:100']);
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'The credentials do not match a pilot account.']);
        }
        if ($request->is('api/*')) {
            return response()->json(['token' => $user->createToken($data['device_name'] ?? 'mobile', ['*'], now()->addDays(7))->plainTextToken]);
        }
        $membership = DB::table('business_memberships')->where('user_id', $user->id)->whereIn('role', ['owner', 'staff'])->orderBy('business_id')->first();
        abort_unless($membership, 403, 'A staff membership is required.');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/businesses/'.$membership->business_id);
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
                $token->delete();
            }

            return response()->noContent();
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
