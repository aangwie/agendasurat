<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserCanManageIncomingLetters
{
    /**
     * Batasi pencatatan surat masuk hanya pada administrator.
     * Akun bidang lain (termasuk Subbagian Umum dan Kepegawaian) hanya boleh membaca.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canManageIncomingLetters()) {
            abort(403, 'Surat masuk hanya dapat dicatat atau diubah oleh administrator.');
        }

        return $next($request);
    }
}
