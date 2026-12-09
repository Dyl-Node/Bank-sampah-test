<?php

namespace App\Http\Controllers;

use App\Models\Kategori;
use App\Models\Nasabah;
use App\Models\NotifikasiNasabah;
use App\Models\PermintaanPenarikan;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DataController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'nasabah' => Nasabah::orderBy('id')->get(['id', 'nama', 'alamat', 'hp']),
            'kategori' => Kategori::orderBy('id')->get(['id', 'nama', 'harga', 'icon']),
            'trx' => Transaksi::orderByRaw('CASE WHEN withdrawal_request_id IS NULL THEN 0 ELSE 1 END')
                ->orderBy('id')
                ->get()
                ->map(fn ($t) => $t->jenis === 'tarik'
                ? [
                    'tgl' => $t->tgl,
                    'nid' => $t->nid,
                    'jenis' => 'tarik',
                    'jumlah' => $t->jumlah,
                    'request_id' => $t->withdrawal_request_id,
                ]
                : [
                    'tgl' => $t->tgl,
                    'nid' => $t->nid,
                    'jenis' => 'setor',
                    'kid' => $t->kid,
                    'berat' => $t->berat,
                    'jumlah' => $t->jumlah,
                    'request_id' => $t->withdrawal_request_id,
                ]
                )->values(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nasabah' => ['present', 'array'],
            'nasabah.*.id' => ['required', 'integer', 'distinct'],
            'nasabah.*.nama' => ['required', 'string', 'max:120'],
            'nasabah.*.alamat' => ['required', 'string', 'max:120'],
            'nasabah.*.hp' => ['required', 'regex:/^08\d{8,11}$/'],
            'kategori' => ['present', 'array'],
            'kategori.*.id' => ['required', 'integer', 'distinct'],
            'kategori.*.nama' => ['required', 'string', 'max:120'],
            'kategori.*.harga' => ['required', 'integer', 'min:0'],
            'kategori.*.icon' => ['required', 'string', 'max:40'],
            'trx' => ['present', 'array'],
            'trx.*.tgl' => ['required', 'date_format:Y-m-d'],
            'trx.*.nid' => ['required', 'integer'],
            'trx.*.jenis' => ['required', 'in:setor,tarik'],
            'trx.*.kid' => ['nullable', 'integer'],
            'trx.*.berat' => ['nullable', 'numeric'],
            'trx.*.jumlah' => ['required', 'integer', 'min:0'],
            'trx.*.request_id' => ['nullable', 'integer', 'min:1'],
        ]);
        if ($validator->fails()) {
            return response()->json(['error' => 'Data tidak valid: '.$validator->errors()->first()], 422);
        }

        $data = $validator->validated();

        return DB::transaction(function () use ($data): JsonResponse {
            $nasabahIds = array_flip(array_column($data['nasabah'], 'id'));
            $kategoriIds = array_flip(array_column($data['kategori'], 'id'));
            Nasabah::query()->orderBy('id')->lockForUpdate()->get(['id']);

            $durableTransactions = Transaksi::query()
                ->whereNotNull('withdrawal_request_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('withdrawal_request_id');
            $includedRequestIds = [];
            $transactionsToValidate = $data['trx'];

            foreach ($data['trx'] as $transaction) {
                if (! isset($transaction['request_id'])) {
                    continue;
                }

                if (isset($includedRequestIds[$transaction['request_id']])) {
                    return response()->json(['error' => 'Penarikan yang disetujui tidak boleh diduplikasi.'], 422);
                }

                $durable = $durableTransactions->get($transaction['request_id']);
                if (
                    ! $durable
                    || $transaction['jenis'] !== 'tarik'
                    || $transaction['nid'] !== $durable->nid
                    || $transaction['tgl'] !== $durable->tgl
                    || $transaction['jumlah'] !== $durable->jumlah
                    || ($transaction['kid'] ?? null) !== null
                    || ($transaction['berat'] ?? null) !== null
                ) {
                    return response()->json(['error' => 'Penarikan yang disetujui tidak boleh diubah.'], 422);
                }
                $includedRequestIds[$transaction['request_id']] = true;
            }

            foreach ($durableTransactions as $requestId => $transaction) {
                if (
                    isset($nasabahIds[$transaction->nid])
                    && ! isset($includedRequestIds[$requestId])
                ) {
                    $transactionsToValidate[] = [
                        'tgl' => $transaction->tgl,
                        'nid' => $transaction->nid,
                        'jenis' => $transaction->jenis,
                        'kid' => $transaction->kid,
                        'berat' => $transaction->berat,
                        'jumlah' => $transaction->jumlah,
                        'request_id' => $requestId,
                    ];
                }
            }

            $saldoPerNasabah = [];
            foreach ($transactionsToValidate as $transaction) {
                if (! isset($nasabahIds[$transaction['nid']])) {
                    return response()->json(['error' => 'Transaksi untuk nasabah yang tidak ada.'], 422);
                }
                if (isset($transaction['request_id'])) {
                    $saldoPerNasabah[$transaction['nid']] = ($saldoPerNasabah[$transaction['nid']] ?? 0) - $transaction['jumlah'];
                    if ($saldoPerNasabah[$transaction['nid']] < 0) {
                        return response()->json(['error' => 'Saldo nasabah tidak boleh negatif.'], 422);
                    }

                    continue;
                }
                if ($transaction['jenis'] === 'setor') {
                    if (! isset($kategoriIds[$transaction['kid'] ?? -1]) || ($transaction['berat'] ?? 0) <= 0) {
                        return response()->json(['error' => 'Setoran tidak valid.'], 422);
                    }
                    $saldoPerNasabah[$transaction['nid']] = ($saldoPerNasabah[$transaction['nid']] ?? 0) + $transaction['jumlah'];
                } else {
                    $saldoPerNasabah[$transaction['nid']] = ($saldoPerNasabah[$transaction['nid']] ?? 0) - $transaction['jumlah'];
                }
                if ($saldoPerNasabah[$transaction['nid']] < 0) {
                    return response()->json(['error' => 'Saldo nasabah tidak boleh negatif.'], 422);
                }
            }

            $pendingByNasabah = PermintaanPenarikan::query()
                ->whereIn('nasabah_id', array_keys($nasabahIds))
                ->where('status', 'pending')
                ->get(['nasabah_id', 'jumlah'])
                ->groupBy('nasabah_id')
                ->map(fn ($requests) => $requests->sum('jumlah'));
            foreach ($pendingByNasabah as $nasabahId => $reservedAmount) {
                if (($saldoPerNasabah[$nasabahId] ?? 0) < $reservedAmount) {
                    return response()->json([
                        'error' => 'Saldo nasabah tidak mencukupi karena dana penarikan menunggu persetujuan.',
                    ], 422);
                }
            }

            $previousTransactions = Transaksi::query()->whereNull('withdrawal_request_id')->get();
            $previousCounts = [];
            foreach ($previousTransactions as $transaction) {
                $signature = $this->transactionFingerprint($transaction->getAttributes());
                $previousCounts[$signature] = ($previousCounts[$signature] ?? 0) + 1;
            }

            $nextCounts = [];
            $newTransactions = [];
            foreach ($data['trx'] as $transaction) {
                if (isset($transaction['request_id'])) {
                    continue;
                }

                $signature = $this->transactionFingerprint($transaction);
                $occurrence = $nextCounts[$signature] ?? 0;
                $nextCounts[$signature] = $occurrence + 1;
                if ($occurrence >= ($previousCounts[$signature] ?? 0)) {
                    $newTransactions[] = [$transaction, $occurrence, $signature];
                }
            }

            Transaksi::query()->whereNull('withdrawal_request_id')->delete();

            if ($data['kategori'] !== []) {
                Kategori::upsert(array_map(fn ($category) => [
                    'id' => $category['id'],
                    'nama' => trim($category['nama']),
                    'harga' => $category['harga'],
                    'icon' => $category['icon'],
                ], $data['kategori']), ['id'], ['nama', 'harga', 'icon']);
            }
            Kategori::query()->whereNotIn('id', array_keys($kategoriIds))->delete();

            if ($data['nasabah'] !== []) {
                Nasabah::upsert(array_map(fn ($customer) => [
                    'id' => $customer['id'],
                    'nama' => trim($customer['nama']),
                    'alamat' => trim($customer['alamat']),
                    'hp' => $customer['hp'],
                ], $data['nasabah']), ['id'], ['nama', 'alamat', 'hp']);
            }

            $removedNasabah = Nasabah::query()
                ->whereNotIn('id', array_keys($nasabahIds))
                ->get(['id', 'user_id']);
            $removedUserIds = $removedNasabah->pluck('user_id')->filter()->all();

            if ($removedUserIds !== []) {
                foreach (User::whereKey($removedUserIds)->get() as $user) {
                    $user->tokens()->delete();
                    $user->delete();
                }
            }
            if ($removedNasabah->isNotEmpty()) {
                Nasabah::whereIn('id', $removedNasabah->pluck('id'))->delete();
            }

            $transactions = array_map(fn ($transaction) => [
                'tgl' => $transaction['tgl'],
                'nid' => $transaction['nid'],
                'jenis' => $transaction['jenis'],
                'kid' => $transaction['kid'] ?? null,
                'berat' => $transaction['berat'] ?? null,
                'jumlah' => $transaction['jumlah'],
            ], array_values(array_filter($data['trx'], fn ($transaction) => ! isset($transaction['request_id']))));

            foreach (array_chunk($transactions, 500) as $chunk) {
                Transaksi::insert($chunk);
            }

            $customers = Nasabah::query()
                ->whereIn('id', array_unique(array_column(array_map(fn ($row) => $row[0], $newTransactions), 'nid')))
                ->whereNotNull('user_id')
                ->get(['id', 'user_id'])
                ->keyBy('id');

            foreach ($newTransactions as [$transaction, $occurrence, $signature]) {
                $customer = $customers->get($transaction['nid']);
                if (! $customer) {
                    continue;
                }

                $setoran = $transaction['jenis'] === 'setor';
                $label = $setoran ? 'setoran' : 'penarikan';
                $deduplicationKey = 'transaction:'.$customer->user_id.':'.hash('sha256', $signature).':'.$occurrence;
                NotifikasiNasabah::firstOrCreate(
                    ['deduplication_key' => $deduplicationKey],
                    [
                        'user_id' => $customer->user_id,
                        'type' => 'transaction_recorded',
                        'title' => 'Transaksi baru tercatat',
                        'message' => 'Transaksi '.$label.' sebesar Rp'.number_format($transaction['jumlah'], 0, ',', '.').' telah dicatat.',
                        'data' => [
                            'tgl' => $transaction['tgl'],
                            'jenis' => $transaction['jenis'],
                            'jumlah' => $transaction['jumlah'],
                        ],
                    ],
                );
            }

            return response()->json(['ok' => true]);
        });
    }

    private function transactionFingerprint(array $transaction): string
    {
        return implode('|', [
            (int) $transaction['nid'],
            $transaction['tgl'],
            $transaction['jenis'],
            (int) ($transaction['kid'] ?? 0),
            number_format((float) ($transaction['berat'] ?? 0), 2, '.', ''),
            (int) $transaction['jumlah'],
        ]);
    }
}
