<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Nasabah;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_filter_transactions_and_view_monthly_summary_and_savings_goal(): void
    {
        [$user, $nasabah] = $this->createCustomer();
        $category = Kategori::create(['id' => 1, 'nama' => 'Plastik', 'harga' => 3000, 'icon' => 'cup-straw']);
        Transaksi::create([
            'tgl' => '2026-12-01',
            'nid' => $nasabah->id,
            'jenis' => 'setor',
            'kid' => $category->id,
            'berat' => 2,
            'jumlah' => 6000,
        ]);
        Transaksi::create([
            'tgl' => '2026-11-30',
            'nid' => $nasabah->id,
            'jenis' => 'tarik',
            'jumlah' => 1000,
        ]);
        Sanctum::actingAs($user, ['account']);

        $this->putJson('/api/account/goal', ['target_tabungan' => 20000])
            ->assertOk()
            ->assertJsonPath('target_tabungan', 20000);

        $this->getJson('/api/account?from=2026-12-01&to=2026-12-31&jenis=setor')
            ->assertOk()
            ->assertJsonPath('saldo', 5000)
            ->assertJsonPath('saldo_tersedia', 5000)
            ->assertJsonPath('target_tabungan', 20000)
            ->assertJsonCount(1, 'transaksi')
            ->assertJsonPath('transaksi.0.jumlah', 6000)
            ->assertJsonPath('ringkasan_bulanan.0.bulan', '2026-12')
            ->assertJsonPath('ringkasan_bulanan.0.setoran', 6000)
            ->assertJsonPath('ringkasan_bulanan.0.berat', 2);

        $this->getJson('/api/account?to=2026-12-01')
            ->assertOk()
            ->assertJsonCount(2, 'transaksi');
    }

    public function test_customer_can_update_profile_and_change_password_without_losing_current_token(): void
    {
        [$user, $nasabah] = $this->createCustomer(['password' => 'password-lama']);
        $currentToken = $user->createToken('current-device', ['account'], now()->addHours(12));
        $otherToken = $user->createToken('other-device', ['account'], now()->addHours(12));

        $this->withToken($currentToken->plainTextToken)
            ->putJson('/api/account/profile', [
                'nama' => 'Budi Santoso Baru',
                'email' => 'budi-baru@example.test',
                'alamat' => 'RT 03 / RW 04',
                'hp' => '08123456780',
                'role' => 'admin',
            ])
            ->assertOk()
            ->assertJsonPath('nasabah.nama', 'Budi Santoso Baru')
            ->assertJsonPath('nasabah.email', 'budi-baru@example.test');

        $this->withToken($currentToken->plainTextToken)
            ->putJson('/api/account/password', [
                'current_password' => 'password-salah',
                'password' => 'password-baru',
                'password_confirmation' => 'password-baru',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password']);

        $this->withToken($currentToken->plainTextToken)
            ->putJson('/api/account/password', [
                'current_password' => 'password-lama',
                'password' => 'password-baru',
                'password_confirmation' => 'password-baru',
            ])
            ->assertOk();

        $this->assertSame('Budi Santoso Baru', $nasabah->fresh()->nama);
        $this->assertSame('nasabah', $user->fresh()->role);
        $this->assertTrue(Hash::check('password-baru', $user->fresh()->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
        $this->withToken($currentToken->plainTextToken)->getJson('/api/account')->assertOk();
    }

    public function test_withdrawal_request_reserves_balance_and_approved_withdrawal_survives_admin_sync(): void
    {
        [$user, $nasabah] = $this->createCustomer();
        $category = Kategori::create(['id' => 1, 'nama' => 'Plastik', 'harga' => 3000, 'icon' => 'cup-straw']);
        Transaksi::create([
            'tgl' => '2026-12-01',
            'nid' => $nasabah->id,
            'jenis' => 'setor',
            'kid' => $category->id,
            'berat' => 2,
            'jumlah' => 10000,
        ]);
        Sanctum::actingAs($user, ['account']);
        $this->getJson('/api/admin/withdrawal-requests')->assertForbidden();
        $this->postJson('/api/account/withdrawal-requests', ['jumlah' => 6000])
            ->assertCreated()
            ->assertJsonPath('permintaan.jumlah', 6000)
            ->assertJsonPath('saldo_tersedia', 4000);

        $this->postJson('/api/account/withdrawal-requests', ['jumlah' => 5000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['jumlah']);

        $requestId = $user->nasabah->permintaanPenarikan()->firstOrFail()->id;
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin, ['*']);
        $this->putJson('/api/data', [
            'nasabah' => [[
                'id' => $nasabah->id,
                'nama' => $nasabah->nama,
                'alamat' => $nasabah->alamat,
                'hp' => $nasabah->hp,
            ]],
            'kategori' => [['id' => 1, 'nama' => 'Plastik', 'harga' => 3000, 'icon' => 'cup-straw']],
            'trx' => [[
                'tgl' => '2026-12-01',
                'nid' => $nasabah->id,
                'jenis' => 'setor',
                'kid' => 1,
                'berat' => 2,
                'jumlah' => 5000,
            ]],
        ])->assertUnprocessable()
            ->assertJsonPath('error', 'Saldo nasabah tidak mencukupi karena dana penarikan menunggu persetujuan.');

        $this->patchJson("/api/admin/withdrawal-requests/{$requestId}", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('permintaan.status', 'approved');

        $snapshot = $this->getJson('/api/data')->assertOk()->json();
        $this->assertCount(2, $snapshot['trx']);
        $this->assertSame($requestId, $snapshot['trx'][1]['request_id']);
        $overspendingSnapshot = $snapshot;
        $overspendingSnapshot['trx'][] = [
            'tgl' => '2026-12-10',
            'nid' => $nasabah->id,
            'jenis' => 'tarik',
            'jumlah' => 5000,
        ];
        $this->putJson('/api/data', $overspendingSnapshot)
            ->assertUnprocessable()
            ->assertJsonPath('error', 'Saldo nasabah tidak boleh negatif.');
        $this->putJson('/api/data', $snapshot)->assertOk();
        $this->assertDatabaseCount('transaksi', 2);

        Sanctum::actingAs($user, ['account']);
        $this->getJson('/api/account')
            ->assertOk()
            ->assertJsonPath('saldo', 4000)
            ->assertJsonPath('saldo_tersedia', 4000)
            ->assertJsonPath('permintaan_penarikan.0.status', 'approved')
            ->assertJsonPath('notifikasi.0.type', 'withdrawal_approved');
    }

    public function test_admin_transaction_sync_creates_only_one_notification_for_new_transactions(): void
    {
        [, $nasabah] = $this->createCustomer();
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin, ['*']);
        $payload = [
            'nasabah' => [[
                'id' => $nasabah->id,
                'nama' => $nasabah->nama,
                'alamat' => $nasabah->alamat,
                'hp' => $nasabah->hp,
            ]],
            'kategori' => [['id' => 1, 'nama' => 'Plastik', 'harga' => 3000, 'icon' => 'cup-straw']],
            'trx' => [
                [
                    'tgl' => '2026-12-01',
                    'nid' => $nasabah->id,
                    'jenis' => 'setor',
                    'kid' => 1,
                    'berat' => 2,
                    'jumlah' => 6000,
                ],
                [
                    'tgl' => '2026-12-02',
                    'nid' => $nasabah->id,
                    'jenis' => 'setor',
                    'kid' => 1,
                    'berat' => 1,
                    'jumlah' => 3000,
                ],
            ],
        ];

        $this->putJson('/api/data', $payload)->assertOk();
        $snapshot = $this->getJson('/api/data')->assertOk()->json();
        $this->putJson('/api/data', $snapshot)->assertOk();

        $this->assertDatabaseCount('customer_notifications', 2);
        Sanctum::actingAs($nasabah->user, ['account']);
        $this->getJson('/api/account')
            ->assertOk()
            ->assertJsonCount(2, 'notifikasi')
            ->assertJsonPath('notifikasi.0.type', 'transaction_recorded');
    }

    public function test_withdrawal_notifications_are_private_and_can_be_marked_read(): void
    {
        [$user, $nasabah] = $this->createCustomer();
        Transaksi::create([
            'tgl' => '2026-12-01',
            'nid' => $nasabah->id,
            'jenis' => 'setor',
            'jumlah' => 5000,
        ]);
        Sanctum::actingAs($user, ['account']);
        $this->postJson('/api/account/withdrawal-requests', ['jumlah' => 1000])->assertCreated();
        $requestId = $user->nasabah->permintaanPenarikan()->firstOrFail()->id;
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin, ['*']);
        $this->patchJson("/api/admin/withdrawal-requests/{$requestId}", [
            'status' => 'rejected',
            'catatan_admin' => 'Silakan ajukan kembali bulan depan.',
        ])->assertOk();

        $notification = $user->notifikasiNasabah()->firstOrFail();
        [$otherUser] = $this->createCustomer();
        Sanctum::actingAs($otherUser, ['account']);
        $this->patchJson("/api/account/notifications/{$notification->id}/read")->assertNotFound();

        Sanctum::actingAs($user, ['account']);
        $this->patchJson("/api/account/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonStructure(['notifikasi' => ['read_at']]);
        $this->assertNotNull($this->getJson('/api/account')->json('notifikasi.0.read_at'));
        $this->assertDatabaseHas('customer_notifications', [
            'id' => $notification->id,
            'user_id' => $user->id,
            'read_at' => $notification->fresh()->read_at,
        ]);
    }

    private function createCustomer(array $userAttributes = []): array
    {
        $user = User::factory()->create(array_merge(['role' => 'nasabah'], $userAttributes));
        $nasabah = Nasabah::create([
            'id' => (int) Nasabah::max('id') + 1,
            'nama' => 'Budi Santoso',
            'alamat' => 'RT 01 / RW 02',
            'hp' => '08123456789',
            'user_id' => $user->id,
        ]);

        return [$user, $nasabah];
    }
}
