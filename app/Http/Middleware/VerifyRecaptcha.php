<?php

namespace App\Http\Middleware;

use App\Services\RecaptchaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rechaza la petición si el token reCAPTCHA ("recaptcha_token") no es válido.
 * Si RECAPTCHA_SECRET_KEY no está definido (desarrollo/pruebas) no se exige.
 */
class VerifyRecaptcha
{
    public function __construct(private RecaptchaService $recaptcha)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->recaptcha->enabled()) {
            return $next($request);
        }

        if (! $this->recaptcha->verify($request->input('recaptcha_token'), $request->ip())) {
            $mensaje = 'No pudimos verificar que eres una persona. Marca la casilla reCAPTCHA e inténtalo de nuevo.';

            return response()->json([
                'success' => false,
                'message' => $mensaje,
                'data' => null,
                'errors' => ['recaptcha_token' => [$mensaje]],
            ], 422);
        }

        return $next($request);
    }
}
