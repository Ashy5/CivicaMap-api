<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Verificación del token de Google reCAPTCHA (v2 casilla) en el servidor.
 */
class RecaptchaService
{
    public function enabled(): bool
    {
        return (string) config('services.recaptcha.secret') !== '';
    }

    public function verify(?string $token, ?string $ip = null): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(10)->post('https://www.google.com/recaptcha/api/siteverify', array_filter([
                'secret' => config('services.recaptcha.secret'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (ConnectionException) {
            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }
}
