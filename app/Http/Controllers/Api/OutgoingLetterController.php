<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesNumberedLetters;
use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\OutgoingLetterRequest;
use App\Models\OutgoingLetter;
use App\Services\WhatsappNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OutgoingLetterController extends Controller
{
    use HandlesNumberedLetters;
    use PresentsApiData;

    public function __construct(private readonly WhatsappNotifier $notifier) {}

    /**
     * Daftar surat keluar beserta opsi formulir.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->numberedIndex($request, OutgoingLetter::class);
    }

    /**
     * Opsi formulir surat keluar.
     */
    public function meta(Request $request): JsonResponse
    {
        return $this->numberedMeta($request, OutgoingLetter::class);
    }

    /**
     * Rincian satu surat keluar.
     */
    public function show(Request $request, OutgoingLetter $outgoingLetter): JsonResponse
    {
        $outgoingLetter->load('user');

        return response()->json([
            'data' => $this->numberedLetterPayload($outgoingLetter, 'surat-keluar', $request->user()),
        ]);
    }

    /**
     * Simpan surat keluar baru.
     */
    public function store(OutgoingLetterRequest $request): JsonResponse
    {
        return $this->numberedStore(
            $request,
            OutgoingLetter::class,
            fn (OutgoingLetter $letter): array => $this->notifier->notifyOutgoingLetter($letter),
        );
    }

    /**
     * Perbarui surat keluar.
     */
    public function update(OutgoingLetterRequest $request, OutgoingLetter $outgoingLetter): JsonResponse
    {
        return $this->numberedUpdate($request, $outgoingLetter);
    }

    /**
     * Hapus surat keluar.
     */
    public function destroy(Request $request, OutgoingLetter $outgoingLetter): JsonResponse
    {
        return $this->numberedDestroy($request, $outgoingLetter);
    }
}
