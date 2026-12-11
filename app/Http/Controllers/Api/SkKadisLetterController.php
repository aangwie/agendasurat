<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesNumberedLetters;
use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\SkKadisLetterRequest;
use App\Models\SkKadisLetter;
use App\Services\WhatsappNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SkKadisLetterController extends Controller
{
    use HandlesNumberedLetters;
    use PresentsApiData;

    public function __construct(private readonly WhatsappNotifier $notifier) {}

    /**
     * Daftar SK Kadis beserta opsi formulir.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->numberedIndex($request, SkKadisLetter::class);
    }

    /**
     * Opsi formulir SK Kadis.
     */
    public function meta(Request $request): JsonResponse
    {
        return $this->numberedMeta($request, SkKadisLetter::class);
    }

    /**
     * Rincian satu SK Kadis.
     */
    public function show(Request $request, SkKadisLetter $skKadisLetter): JsonResponse
    {
        $skKadisLetter->load('user');

        return response()->json([
            'data' => $this->numberedLetterPayload($skKadisLetter, 'sk-kadis', $request->user()),
        ]);
    }

    /**
     * Simpan SK Kadis baru.
     */
    public function store(SkKadisLetterRequest $request): JsonResponse
    {
        return $this->numberedStore(
            $request,
            SkKadisLetter::class,
            fn (SkKadisLetter $letter): array => $this->notifier->notifySkKadisLetter($letter),
        );
    }

    /**
     * Perbarui SK Kadis.
     */
    public function update(SkKadisLetterRequest $request, SkKadisLetter $skKadisLetter): JsonResponse
    {
        return $this->numberedUpdate($request, $skKadisLetter);
    }

    /**
     * Hapus SK Kadis.
     */
    public function destroy(Request $request, SkKadisLetter $skKadisLetter): JsonResponse
    {
        return $this->numberedDestroy($request, $skKadisLetter);
    }
}
