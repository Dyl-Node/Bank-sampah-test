<?php

namespace App\Http\Controllers;

use App\Models\NotifikasiNasabah;
use App\Models\PermintaanPenarikan;
use App\Models\Transaksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

class AccountController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                Rule::when($request->filled('from'), ['after_or_equal:from']),
            ],
            'jenis' => ['sometimes', 'nullable', Rule::in(['setor', 'tarik'])],
        ]);
        $nasabah = $request->user()->nasabah()->firstOrFail();
        $allTransactions = $nasabah->transaksi()->get();
        $balance = $allTransactions->sum(fn (Transaksi $transaction) => $transaction->jenis === 'setor'
            ? $transaction->jumlah
            : -$transaction->jumlah);
        $pendingAmount = $nasabah->permintaanPenarikan()->where('status', 'pending')->sum('jumlah');

        $monthlySummary = $allTransactions
            ->groupBy(fn (Transaksi $transaction) => substr($transaction->tgl, 0, 7))
            ->map(function ($transactions, string $month): array {
                $deposits = $transactions->where('jenis', 'setor');
                $withdrawals = $transactions->where('jenis', 'tarik');
                $depositAmount = $deposits->sum('jumlah');
                $withdrawalAmount = $withdrawals->sum('jumlah');

                return [
                    'bulan' => $month,
                    'setoran' => $depositAmount,
                    'penarikan' => $withdrawalAmount,
                    'bersih' => $depositAmount - $withdrawalAmount,
                    'berat' => $deposits->sum('berat'),
                ];
            })
            ->sortKeysDesc()
            ->values();

        $transactionQuery = $nasabah->transaksi()->with('kategori');
        if (! empty($filters['from'])) {
            $transactionQuery->whereDate('tgl', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $transactionQuery->whereDate('tgl', '<=', $filters['to']);
        }
        if (! empty($filters['jenis'])) {
            $transactionQuery->where('jenis', $filters['jenis']);
        }

        return response()->json([
            'nasabah' => [
                'id' => $nasabah->id,
                'nama' => $nasabah->nama,
                'email' => $request->user()->email,
                'alamat' => $nasabah->alamat,
                'hp' => $nasabah->hp,
            ],
            'saldo' => $balance,
            'saldo_tersedia' => $balance - $pendingAmount,
            'target_tabungan' => $nasabah->target_tabungan,
            'ringkasan_bulanan' => $monthlySummary,
            'transaksi' => $transactionQuery
                ->orderByDesc('tgl')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Transaksi $transaction): array => [
                    'id' => $transaction->id,
                    'tgl' => $transaction->tgl,
                    'jenis' => $transaction->jenis,
                    'kategori' => $transaction->kategori?->nama,
                    'berat' => $transaction->berat,
                    'jumlah' => $transaction->jumlah,
                ])
                ->values(),
            'permintaan_penarikan' => $nasabah->permintaanPenarikan()
                ->latest('id')
                ->get()
                ->map(fn (PermintaanPenarikan $withdrawal): array => $this->withdrawalPayload($withdrawal))
                ->values(),
            'notifikasi' => $request->user()->notifikasiNasabah()
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(fn (NotifikasiNasabah $notification): array => $this->notificationPayload($notification))
                ->values(),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'alamat' => ['required', 'string', 'max:120'],
            'hp' => ['required', 'regex:/^08\d{8,11}$/'],
        ]);

        DB::transaction(function () use ($user, $validated): void {
            $user->update(['email' => $validated['email']]);
            $user->nasabah()->update([
                'nama' => trim($validated['nama']),
                'alamat' => trim($validated['alamat']),
                'hp' => $validated['hp'],
            ]);
        });

        return response()->json([
            'ok' => true,
            'nasabah' => [
                'id' => $user->nasabah->id,
                'nama' => $user->nasabah->nama,
                'email' => $user->email,
                'alamat' => $user->nasabah->alamat,
                'hp' => $user->nasabah->hp,
            ],
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', Password::min(8)],
        ]);
        $user = $request->user();
        $currentToken = $user->currentAccessToken();

        $user->update(['password' => $validated['password']]);

        $tokens = $user->tokens();
        if ($currentToken instanceof PersonalAccessToken) {
            $tokens->where('id', '!=', $currentToken->getKey());
        }
        $tokens->delete();

        return response()->json(['ok' => true]);
    }

    public function updateGoal(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_tabungan' => ['present', 'nullable', 'integer', 'min:1000', 'max:2147483647'],
        ]);
        $nasabah = $request->user()->nasabah()->firstOrFail();
        $nasabah->update(['target_tabungan' => $validated['target_tabungan']]);

        return response()->json(['target_tabungan' => $nasabah->fresh()->target_tabungan]);
    }

    public function markNotificationRead(Request $request, int $notification): JsonResponse
    {
        $notification = $request->user()->notifikasiNasabah()->whereKey($notification)->firstOrFail();
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return response()->json(['notifikasi' => $this->notificationPayload($notification->fresh())]);
    }

    private function withdrawalPayload(PermintaanPenarikan $withdrawal): array
    {
        return [
            'id' => $withdrawal->id,
            'jumlah' => $withdrawal->jumlah,
            'status' => $withdrawal->status,
            'catatan_admin' => $withdrawal->catatan_admin,
            'dibuat_pada' => $withdrawal->created_at,
            'ditinjau_pada' => $withdrawal->reviewed_at,
        ];
    }

    private function notificationPayload(NotifikasiNasabah $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => $notification->title,
            'message' => $notification->message,
            'data' => $notification->data,
            'read_at' => $notification->read_at,
            'created_at' => $notification->created_at,
        ];
    }
}
