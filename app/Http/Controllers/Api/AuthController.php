<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\InstitutionProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    use PresentsApiData;

    /**
     * Masuk dari aplikasi Android dan terbitkan Bearer token.
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ], [
            'email' => 'email',
            'password' => 'kata sandi',
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'message' => 'Email atau kata sandi tidak sesuai.',
            ], 422);
        }

        $issued = ApiToken::issue(
            $user,
            $data['device_name'] ?? $request->userAgent(),
        );

        return response()->json([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at']->toIso8601String(),
            'user' => $this->userPayload($user),
            'institution' => $this->institutionPayload(InstitutionProfile::current()),
        ]);
    }

    /**
     * Data akun yang sedang masuk (dipakai saat aplikasi dibuka kembali).
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
            'institution' => $this->institutionPayload(InstitutionProfile::current()),
        ]);
    }

    /**
     * Keluar dari aplikasi: hapus token yang sedang dipakai.
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->attributes->get('api_token');

        if ($token instanceof ApiToken) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Anda telah keluar dari aplikasi.',
        ]);
    }
}
