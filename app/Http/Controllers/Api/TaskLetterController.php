<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\HandlesNumberedLetters;
use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\TaskLetterRequest;
use App\Models\TaskLetter;
use App\Services\WhatsappNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskLetterController extends Controller
{
    use HandlesNumberedLetters;
    use PresentsApiData;

    public function __construct(private readonly WhatsappNotifier $notifier) {}

    /**
     * Daftar surat tugas beserta opsi formulir.
     */
    public function index(Request $request): JsonResponse
    {
        return $this->numberedIndex($request, TaskLetter::class);
    }

    /**
     * Opsi formulir surat tugas.
     */
    public function meta(Request $request): JsonResponse
    {
        return $this->numberedMeta($request, TaskLetter::class);
    }

    /**
     * Rincian satu surat tugas.
     */
    public function show(Request $request, TaskLetter $taskLetter): JsonResponse
    {
        $taskLetter->load('user');

        return response()->json([
            'data' => $this->numberedLetterPayload($taskLetter, 'surat-tugas', $request->user()),
        ]);
    }

    /**
     * Simpan surat tugas baru.
     */
    public function store(TaskLetterRequest $request): JsonResponse
    {
        return $this->numberedStore(
            $request,
            TaskLetter::class,
            fn (TaskLetter $letter): array => $this->notifier->notifyTaskLetter($letter),
        );
    }

    /**
     * Perbarui surat tugas.
     */
    public function update(TaskLetterRequest $request, TaskLetter $taskLetter): JsonResponse
    {
        return $this->numberedUpdate($request, $taskLetter);
    }

    /**
     * Hapus surat tugas.
     */
    public function destroy(Request $request, TaskLetter $taskLetter): JsonResponse
    {
        return $this->numberedDestroy($request, $taskLetter);
    }
}
