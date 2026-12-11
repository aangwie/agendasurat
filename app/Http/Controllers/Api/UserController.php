<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /**
     * Pilihan jumlah baris per halaman.
     *
     * @var list<int>
     */
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    private const DEFAULT_PER_PAGE = 10;

    /**
     * Daftar akun pengguna (bidang).
     */
    public function index(Request $request): JsonResponse
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);
        if (! in_array($perPage, self::PER_PAGE_OPTIONS, true)) {
            $perPage = self::DEFAULT_PER_PAGE;
        }

        $users = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhere('kode_bidang', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => collect($users->items())
                ->map(fn (User $user): array => $this->adminUserPayload($user))
                ->all(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'from' => $users->firstItem(),
                'to' => $users->lastItem(),
            ],
            'filters' => [
                'q' => $search,
                'per_page' => $perPage,
                'total' => User::query()->count(),
                'admin_count' => User::query()->where('is_admin', true)->count(),
                'is_admin' => (bool) $request->user()?->isAdmin(),
            ],
        ]);
    }

    /**
     * Simpan akun pengguna baru.
     */
    public function store(UserRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'alias' => $request->validated('alias'),
            'kode_bidang' => $request->validated('kode_bidang'),
            'email' => $request->validated('email'),
            'phone' => $request->validated('phone'),
            'password' => Hash::make($request->validated('password')),
            'email_verified_at' => now(),
            'is_admin' => $request->boolean('is_admin'),
        ]);

        return response()->json([
            'message' => "Pengguna {$user->name} berhasil ditambahkan.",
            'data' => $this->adminUserPayload($user),
        ], 201);
    }

    /**
     * Perbarui akun pengguna.
     */
    public function update(UserRequest $request, User $pengguna): JsonResponse
    {
        $wantsAdmin = $request->boolean('is_admin');

        if ($pengguna->isAdmin() && ! $wantsAdmin) {
            if ($request->user()->is($pengguna)) {
                throw ValidationException::withMessages([
                    'is_admin' => 'Anda tidak dapat mencabut hak administrator akun sendiri.',
                ]);
            }

            if (User::query()->where('is_admin', true)->count() <= 1) {
                throw ValidationException::withMessages([
                    'is_admin' => 'Minimal harus ada satu administrator.',
                ]);
            }
        }

        $data = [
            'name' => $request->validated('name'),
            'alias' => $request->validated('alias'),
            'kode_bidang' => $request->validated('kode_bidang'),
            'email' => $request->validated('email'),
            'phone' => $request->validated('phone'),
            'is_admin' => $wantsAdmin,
        ];

        if (filled($request->validated('password'))) {
            $data['password'] = Hash::make($request->validated('password'));
        }

        $pengguna->update($data);

        return response()->json([
            'message' => "Pengguna {$pengguna->name} berhasil diperbarui.",
            'data' => $this->adminUserPayload($pengguna->fresh()),
        ]);
    }

    /**
     * Hapus akun pengguna.
     */
    public function destroy(Request $request, User $pengguna): JsonResponse
    {
        if ($request->user()->is($pengguna)) {
            throw ValidationException::withMessages([
                'pengguna' => 'Anda tidak dapat menghapus akun yang sedang dipakai.',
            ]);
        }

        if (User::query()->count() <= 1) {
            throw ValidationException::withMessages([
                'pengguna' => 'Pengguna terakhir tidak dapat dihapus.',
            ]);
        }

        if ($pengguna->isAdmin() && User::query()->where('is_admin', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'pengguna' => 'Administrator terakhir tidak dapat dihapus.',
            ]);
        }

        $name = $pengguna->name;
        $pengguna->delete();

        return response()->json([
            'message' => "Pengguna {$name} berhasil dihapus.",
        ]);
    }

    /**
     * Data akun untuk halaman pengguna.
     *
     * @return array<string, mixed>
     */
    private function adminUserPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'alias' => $user->alias,
            'initials' => $user->initials,
            'kode_bidang' => $user->kode_bidang,
            'bidang_label' => $user->bidangLabel(),
            'email' => $user->email,
            'phone' => $user->phone,
            'is_admin' => $user->isAdmin(),
        ];
    }
}
