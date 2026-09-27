<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $login = trim($data['login']);
        $field = str_contains($login, '@') ? 'email' : 'mobile';
        $user = User::where($field, $field === 'email' ? strtolower($login) : $login)->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['login' => __('These credentials do not match our records.')]);
        }

        if (! $user->isActive() || ! $user->shop?->isActive()) {
            throw ValidationException::withMessages(['login' => __('This shop account is not active. Please contact support.')]);
        }

        Auth::guard('web')->login($user, (bool) ($data['remember'] ?? false));
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        app(Tenant::class)->set($user->shop);

        return $this->session($user);
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $request)
    {
        return $this->session($request->user());
    }

    private function session(User $user)
    {
        $shop = $user->shop->load('invoiceSetting');

        return response()->json([
            'user' => $user->only(['id', 'name', 'mobile', 'email', 'locale']),
            'shop' => $shop->only(['id', 'name', 'address', 'phone', 'email', 'logo_url', 'currency', 'tax_rate', 'timezone', 'is_demo']),
            'invoice_settings' => $shop->invoiceSetting,
        ]);
    }
}
