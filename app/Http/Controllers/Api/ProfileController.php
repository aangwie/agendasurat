<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateInstitutionProfileRequest;
use App\Models\InstitutionProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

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

    /**
     * Perbarui profil instansi (khusus administrator).
     */
    public function updateInstitution(UpdateInstitutionProfileRequest $request): JsonResponse
    {
        $profile = InstitutionProfile::current();

        $data = $request->safe()->only([
            'government_name',
            'institution_name',
            'address',
            'website',
            'email',
        ]);

        if ($request->hasFile('logo')) {
            if ($profile->logo_path) {
                Storage::disk('public')->delete($profile->logo_path);
            }

            $data['logo_path'] = $request->file('logo')->store('logos', 'public');
        }

        $profile->update($data);

        return response()->json([
            'message' => 'Profil instansi berhasil diperbarui.',
            'institution' => $this->institutionPayload($profile->fresh()),
        ]);
    }
}
