<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Admin\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Entrada da área administrativa (e-mail e senha). Só admins entram; erros e tentativas demais são registrados.
 */
class AdminLoginController extends Controller
{
    public function create(): View
    {
        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:120'],
            'password' => ['required', 'string'],
        ]);

        $email = mb_strtolower(trim($credentials['email']));
        $throttleKey = Str::transliterate('admin|'.$email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, config('admin.login_max_attempts'))) {
            Audit::record('admin.login_locked', data: ['email' => $email]);

            throw ValidationException::withMessages([
                'email' => 'Muitas tentativas. Espere '.RateLimiter::availableIn($throttleKey).' segundos e tente de novo.',
            ]);
        }

        $user = User::where('email', $email)->first();

        if (! $user?->isAdmin() || $user->password === null || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey);
            Audit::record('admin.login_failed', data: ['email' => $email]);

            throw ValidationException::withMessages([
                'email' => 'E-mail ou senha não conferem.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        Auth::login($user);
        $request->session()->regenerate();

        Audit::record('admin.login', $user);

        return redirect()->route('admin.inicio');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Audit::record('admin.logout', $request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.entrar');
    }
}
