<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\PresentsApiData;
use App\Http\Controllers\Controller;
use App\Models\Agenda;
use App\Models\IncomingLetter;
use App\Models\JadwalKegiatan;
use App\Models\OutgoingLetter;
use App\Models\TaskLetter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    use PresentsApiData;

    /**
     * Ringkasan dashboard untuk beranda aplikasi Android.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $now = Carbon::now();

        $greeting = match (true) {
            $now->hour < 11 => 'Selamat pagi',
            $now->hour < 15 => 'Selamat siang',
            $now->hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };

        $incomingTotal = IncomingLetter::query()->count();
        $incomingThisMonth = IncomingLetter::query()
            ->whereBetween('received_date', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->count();

        $outgoingTotal = OutgoingLetter::query()->count();
        $outgoingThisMonth = OutgoingLetter::query()
            ->whereBetween('letter_date', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->count();

        $taskTotal = TaskLetter::query()->count();
        $taskThisMonth = TaskLetter::query()
            ->whereBetween('letter_date', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->count();

        $stats = [
            [
                'key' => 'incoming',
                'label' => 'Surat Masuk',
                'value' => $incomingTotal,
                'delta' => '+'.$incomingThisMonth,
                'hint' => 'surat bulan ini',
                'accent' => 'rose',
            ],
            [
                'key' => 'outgoing',
                'label' => 'Surat Keluar',
                'value' => $outgoingTotal,
                'delta' => '+'.$outgoingThisMonth,
                'hint' => 'surat bulan ini',
                'accent' => 'blue',
            ],
            [
                'key' => 'task',
                'label' => 'Surat Tugas',
                'value' => $taskTotal,
                'delta' => '+'.$taskThisMonth,
                'hint' => 'surat bulan ini',
                'accent' => 'amber',
            ],
            [
                'key' => 'total',
                'label' => 'Total Surat',
                'value' => $incomingTotal + $outgoingTotal + $taskTotal,
                'delta' => 'Semua',
                'hint' => 'surat tercatat',
                'accent' => 'zinc',
            ],
        ];

        $recentLetters = IncomingLetter::query()
            ->orderByDesc('received_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $upcomingAgendas = Agenda::query()
            ->visibleTo($request->user())
            ->whereDate('date', '>=', today())
            ->orderBy('date')
            ->orderBy('jam_mulai')
            ->limit(5)
            ->get();

        $upcomingJadwals = JadwalKegiatan::query()
            ->with(['pegawais.user', 'user'])
            ->whereDate('tanggal_kegiatan', '>=', today())
            ->orderBy('tanggal_kegiatan')
            ->orderBy('jam')
            ->limit(5)
            ->get();

        $user = $request->user();

        return response()->json([
            'greeting' => $greeting,
            'today' => $now->locale('id')->translatedFormat('l, j F Y'),
            'server_time' => $now->toIso8601String(),
            'user' => $this->userPayload($user),
            'stats' => $stats,
            'recent_letters' => $recentLetters
                ->map(fn (IncomingLetter $letter): array => $this->incomingLetterPayload($letter, $user))
                ->values()
                ->all(),
            'upcoming_agendas' => $upcomingAgendas
                ->map(fn (Agenda $agenda): array => $this->agendaPayload($agenda, $user))
                ->values()
                ->all(),
            'upcoming_jadwals' => $upcomingJadwals
                ->map(fn (JadwalKegiatan $jadwal): array => $this->jadwalPayload($jadwal))
                ->values()
                ->all(),
        ]);
    }
}
