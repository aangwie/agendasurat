<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Rilis aplikasi Android: informasi versi terbaru dan unduhan APK.
 */
class AndroidReleaseController extends Controller
{
    /**
     * Informasi versi terbaru untuk pemeriksaan versi saat aplikasi dibuka.
     *
     * Endpoint ini publik agar aplikasi tetap dapat memeriksa versi sebelum
     * pengguna masuk atau ketika token sudah kedaluwarsa.
     */
    public function version(): JsonResponse
    {
        $versionCode = (int) config('android.version_code', 1);
        $minVersionCode = (int) config('android.min_version_code', $versionCode);

        return response()->json([
            'data' => [
                'version' => (string) config('android.version'),
                'version_code' => $versionCode,
                'min_version_code' => $minVersionCode,
                'mandatory' => true,
                'message' => 'Versi terbaru aplikasi Android tersedia. '
                    .'Perbarui aplikasi Anda untuk melanjutkan.',
                'downloads' => collect(config('android.builds', []))
                    ->map(fn (array $build): array => [
                        'label' => (string) $build['label'],
                        'abi' => (string) $build['abi'],
                        'url' => route('android.download', ['abi' => $build['abi']]),
                    ])
                    ->values()
                    ->all(),
            ],
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /**
     * Unduh berkas APK rilis berdasarkan ABI perangkat.
     */
    public function download(Request $request, string $abi): BinaryFileResponse
    {
        $build = collect(config('android.builds', []))
            ->first(fn (array $item): bool => ($item['abi'] ?? null) === $abi);

        abort_if($build === null, 404);

        $path = rtrim((string) config('android.apk_directory'), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR
            .basename((string) $build['file']);

        abort_unless(is_file($path), 404);

        return response()->download(
            $path,
            basename($path),
            ['Content-Type' => 'application/vnd.android.package-archive'],
        );
    }
}
