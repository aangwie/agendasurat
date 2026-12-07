<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Models\InstitutionProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    use PresentsApiData;

    /**
     * Profil akun yang sedang masuk.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
            'institution' => $this->institutionPayload(InstitutionProfile::current()),
        ]);
    }

    /**
     * Profil instansi (kop aplikasi).
     */
    public function institution(): JsonResponse
    {
        return response()->json([
            'institution' => $this->institutionPayload(InstitutionProfile::current()),
        ]);
    }
}
