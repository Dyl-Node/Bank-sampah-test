<?php

namespace App\Http\Controllers;

use App\Models\Nasabah;
use App\Models\NotifikasiNasabah;
use App\Models\PermintaanPenarikan;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WithdrawalRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
        ]);

        $requests = PermintaanPenarikan::with('nasabah:id,nama,alamat,hp')
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest('id')
            ->get()
            ->map(fn (PermintaanPenarikan $withdrawal): array => $this->payload($withdrawal))
            ->values();

        return response()->json(['permintaan' => $requests]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'jumlah' => ['required', 'integer', 'min:1000', 'max:2147483647'],
        ]);
        $nasabah = $request->user()->nasabah()->firstOrFail();

        $withdrawal = DB::transaction(function () use ($nasabah, $validated): PermintaanPenarikan {
            $lockedCustomer = $nasabah->newQuery()->whereKey($nasabah->id)->lockForUpdate()->firstOrFail();
            $transactions = $lockedCustomer->transaksi()->get(['jenis', 'jumlah']);
            $balance = $transactions->sum(fn (Transaksi $transaction) => $transaction->jenis === 'setor'
                ? $transaction->jumlah
                : -$transaction->jumlah);
            $reserved = $lockedCustomer->permintaanPenarikan()->where('status', 'pending')->sum('jumlah');

            if ($validated['jumlah'] > $balance - $reserved) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah penarikan melebihi saldo yang tersedia.',
                ]);
            }

            return $lockedCustomer->permintaanPenarikan()->create([
                'jumlah' => $validated['jumlah'],
                'status' => 'pending',
            ]);
        });

        return response()->json([
            'permintaan' => $this->payload($withdrawal),
            'saldo_tersedia' => $nasabah->transaksi()->get(['jenis', 'jumlah'])
                ->sum(fn (Transaksi $transaction) => $transaction->jenis === 'setor' ? $transaction->jumlah : -$transaction->jumlah)
                - $nasabah->permintaanPenarikan()->where('status', 'pending')->sum('jumlah'),
        ], 201);
    }

    public function review(Request $request, int $withdrawalRequest): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'catatan_admin' => ['nullable', 'string', 'max:500'],
        ]);

        $withdrawal = DB::transaction(function () use ($request, $withdrawalRequest, $validated): PermintaanPenarikan {
            $nasabahId = PermintaanPenarikan::whereKey($withdrawalRequest)->value('nasabah_id');
            abort_if($nasabahId === null, 404);
            $nasabah = Nasabah::query()->whereKey($nasabahId)->lockForUpdate()->firstOrFail();
            $withdrawal = PermintaanPenarikan::whereKey($withdrawalRequest)->lockForUpdate()->firstOrFail();
            $withdrawal->setRelation('nasabah', $nasabah);

            if ($withdrawal->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Permintaan ini sudah ditinjau.',
                ]);
            }

            if ($validated['status'] === 'approved') {
                $transactions = $nasabah->transaksi()->get(['jenis', 'jumlah']);
                $balance = $transactions->sum(fn (Transaksi $transaction) => $transaction->jenis === 'setor'
                    ? $transaction->jumlah
                    : -$transaction->jumlah);

                if ($balance < $withdrawal->jumlah) {
                    throw ValidationException::withMessages([
                        'status' => 'Saldo nasabah tidak lagi mencukupi untuk menyetujui penarikan ini.',
                    ]);
                }

                Transaksi::create([
                    'tgl' => now()->toDateString(),
                    'nid' => $withdrawal->nasabah_id,
                    'jenis' => 'tarik',
                    'kid' => null,
                    'berat' => null,
                    'jumlah' => $withdrawal->jumlah,
                    'withdrawal_request_id' => $withdrawal->id,
                ]);
            }

            $withdrawal->update([
                'status' => $validated['status'],
                'catatan_admin' => isset($validated['catatan_admin']) ? trim($validated['catatan_admin']) : null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $user = $withdrawal->nasabah->user;
            if ($user) {
                $approved = $withdrawal->status === 'approved';
                $statusLabel = $approved ? 'disetujui' : 'ditolak';
                NotifikasiNasabah::firstOrCreate(
                    ['deduplication_key' => "withdrawal:{$withdrawal->id}:{$withdrawal->status}"],
                    [
                        'user_id' => $user->id,
                        'type' => "withdrawal_{$withdrawal->status}",
                        'title' => 'Permintaan penarikan '.ucfirst($statusLabel),
                        'message' => 'Permintaan penarikan sebesar Rp'.number_format($withdrawal->jumlah, 0, ',', '.').' telah '.$statusLabel.'.',
                        'data' => ['withdrawal_request_id' => $withdrawal->id],
                    ],
                );
            }

            return $withdrawal->fresh(['nasabah:id,nama,alamat,hp']);
        });

        return response()->json(['permintaan' => $this->payload($withdrawal)]);
    }

    private function payload(PermintaanPenarikan $withdrawal): array
    {
        return [
            'id' => $withdrawal->id,
            'nasabah' => [
                'id' => $withdrawal->nasabah->id,
                'nama' => $withdrawal->nasabah->nama,
                'alamat' => $withdrawal->nasabah->alamat,
                'hp' => $withdrawal->nasabah->hp,
            ],
            'jumlah' => $withdrawal->jumlah,
            'status' => $withdrawal->status,
            'catatan_admin' => $withdrawal->catatan_admin,
            'dibuat_pada' => $withdrawal->created_at,
            'ditinjau_pada' => $withdrawal->reviewed_at,
        ];
    }
}
