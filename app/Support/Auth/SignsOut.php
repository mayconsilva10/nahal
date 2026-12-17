<?php

namespace App\Support\Auth;

use App\Http\Controllers\SocialAuthController;
use Illuminate\Support\Facades\Auth;

/**
 * Ação "Sair" dos componentes Livewire: encerra o login e descarta a sessão (inclusive os dados da demonstração)
 * e um pedido de ligar conta que tenha ficado pela metade neste aparelho.
 */
trait SignsOut
{
    public function signOut(): void
    {
        Auth::guard('web')->logout();

        session()->invalidate();
        session()->regenerateToken();

        SocialAuthController::forgetPendingLink();

        $this->redirectRoute('boas-vindas');
    }
}
