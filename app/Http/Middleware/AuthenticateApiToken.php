<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi Bearer token untuk API aplikasi Android.
 *
 * Dipakai sebagai pengganti sesi + CSRF pada permintaan dari aplikasi mobile:
 * token dikirim pada header `Authorization: Bearer <token>`.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if (blank($plain)) {
            return response()->json([
                'message' => 'Token akses tidak ditemukan. Silakan masuk kembali.',
            ], 401);
        }

        $token = ApiToken::findValid((string) $plain);

        if ($token === null) {
            return response()->json([
                'message' => 'Sesi Anda telah berakhir. Silakan masuk kembali.',
            ], 401);
        }

        $token->touchLastUsed();

        // Set pengguna pada guard web agar FormRequest yang sudah ada
        // ($request->user(), authorize(), canManageIncomingLetters()) dapat
        // dipakai ulang tanpa perubahan.
        Auth::setUser($token->user);
        $request->setUserResolver(fn () => $token->user);

        // Token aktif disimpan agar endpoint logout dapat menghapusnya.
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
