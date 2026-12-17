<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Sair da conta pelo botão do menu lateral (desktop). Faz o mesmo que o `SignsOut` das telas Livewire.
 */
class SignOutController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        SocialAuthController::forgetPendingLink();

        return redirect()->route('boas-vindas');
    }
}
