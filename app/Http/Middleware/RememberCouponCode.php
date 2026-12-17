<?php

namespace App\Http\Middleware;

use App\Support\Billing\CouponCode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Link de cupom (`/?cupom=AMIGO20`): guarda o código na sessão em qualquer página, para ele chegar ao pagamento
 * depois do cadastro. Se o cupom não valer, "Meu plano" avisa.
 */
class RememberCouponCode
{
    public function __construct(private CouponCode $couponCode) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->query('cupom');

        if (is_string($code)) {
            $this->couponCode->remember($code);
        }

        return $next($request);
    }
}
