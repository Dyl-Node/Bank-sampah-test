<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Nasabah;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_nasabah_can_register_and_receive_a_linked_account(): void
    {
        $response = $this->postJson('/api/register', [
            'username' => 'BudiSantoso',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'address' => 'RT 01 / RW 02',
            'hp' => '08123456789',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'admin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user', 'budisantoso')
            ->assertJsonPath('role', 'nasabah')
            ->assertJsonStructure(['token']);

        $user = User::where('email', 'budi@example.test')->firstOrFail();

        $this->assertSame('nasabah', $user->role);
        $this->assertSame('Budi Santoso', $user->nasabah->nama);
        $this->assertDatabaseHas('nasabah', [
            'user_id' => $user->id,
            'nama' => 'Budi Santoso',
        ]);

        $this->postJson('/api/login', ['user' => 'BUDISANTOSO', 'pass' => 'password'])
            ->assertOk()
            ->assertJsonPath('role', 'nasabah');
    }

    public function test_registration_rejects_an_invalid_phone_number(): void
    {
        $this->postJson('/api/register', [
            'username' => 'budi',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'address' => 'RT 01 / RW 02',
            'hp' => '12345',
            'password' => 'password-aman',
            'password_confirmation' => 'password-aman',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['hp']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('nasabah', 0);
    }

    public function test_admin_data_requires_authentication(): void
    {
        $this->getJson('/api/data')->assertUnauthorized();
    }

    public function test_nasabah_can_only_access_their_own_account_and_not_admin_data(): void
    {
        $this->postJson('/api/register', [
            'username' => 'budi',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'address' => 'RT 01 / RW 02',
            'hp' => '08123456789',
            'password' => 'password-aman',
            'password_confirmation' => 'password-aman',
        ])->assertCreated();

        $user = User::where('email', 'budi@example.test')->firstOrFail();
        $otherNasabah = Nasabah::create([
            'id' => 999,
            'nama' => 'Nasabah Lain',
            'alamat' => 'RT 02 / RW 03',
            'hp' => '08123456788',
        ]);
        Kategori::create(['id' => 1, 'nama' => 'Plastik', 'harga' => 3000, 'icon' => 'cup-straw']);
        Transaksi::create([
            'tgl' => '2026-12-01',
            'nid' => $user->nasabah->id,
            'jenis' => 'setor',
            'kid' => 1,
            'berat' => 2,
            'jumlah' => 6000,
        ]);
        Transaksi::create([
            'tgl' => '2026-12-02',
            'nid' => $otherNasabah->id,
            'jenis' => 'setor',
            'kid' => 1,
            'berat' => 3,
            'jumlah' => 9000,
        ]);
        Sanctum::actingAs($user, ['*']);

        $this->getJson('/api/account')
            ->assertOk()
            ->assertJsonPath('nasabah.nama', 'Budi Santoso')
            ->assertJsonCount(1, 'transaksi')
            ->assertJsonPath('transaksi.0.jumlah', 6000);

        $this->getJson('/api/data')->assertForbidden();
        $this->putJson('/api/data', ['nasabah' => [], 'kategori' => [], 'trx' => []])->assertForbidden();
    }

    public function test_admin_can_clear_nasabah_and_transactions_with_empty_data(): void
    {
        $this->postJson('/api/register', [
            'username' => 'budi',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'address' => 'RT 01 / RW 02',
            'hp' => '08123456789',
            'password' => 'password-aman',
            'password_confirmation' => 'password-aman',
        ])->assertCreated();

        $customer = User::where('email', 'budi@example.test')->firstOrFail();
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();
        Kategori::create(['id' => 1, 'nama' => 'Plastik', 'harga' => 3000, 'icon' => 'cup-straw']);
        $nasabah = $customer->nasabah;
        Transaksi::create([
            'tgl' => '2026-12-01',
            'nid' => $nasabah->id,
            'jenis' => 'setor',
            'kid' => 1,
            'berat' => 2,
            'jumlah' => 6000,
        ]);
        Sanctum::actingAs($admin, ['*']);

        $this->putJson('/api/data', ['nasabah' => [], 'kategori' => [], 'trx' => []])->assertOk();

        $this->assertDatabaseCount('nasabah', 0);
        $this->assertDatabaseCount('transaksi', 0);
        $this->assertDatabaseCount('kategori', 0);
        $this->assertDatabaseMissing('users', ['id' => $customer->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_admin_data_sync_preserves_a_registered_nasabah_account(): void
    {
        $this->postJson('/api/register', [
            'username' => 'budi',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'address' => 'RT 01 / RW 02',
            'hp' => '08123456789',
            'password' => 'password-aman',
            'password_confirmation' => 'password-aman',
        ])->assertCreated();

        $nasabah = Nasabah::where('nama', 'Budi Santoso')->firstOrFail();
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();
        Sanctum::actingAs($admin, ['*']);

        $this->putJson('/api/data', [
            'nasabah' => [[
                'id' => $nasabah->id,
                'nama' => 'Budi Santoso Baru',
                'alamat' => 'RT 01 / RW 02',
                'hp' => '08123456789',
            ]],
            'kategori' => [],
            'trx' => [],
        ])->assertOk();

        $this->assertDatabaseHas('nasabah', [
            'id' => $nasabah->id,
            'user_id' => $nasabah->user_id,
            'nama' => 'Budi Santoso Baru',
        ]);

        Sanctum::actingAs(User::where('email', 'budi@example.test')->firstOrFail(), ['*']);

        $this->getJson('/api/account')
            ->assertOk()
            ->assertJsonPath('nasabah.nama', 'Budi Santoso Baru');
    }

    public function test_admin_data_sync_rejects_a_withdrawal_before_the_deposit_that_funds_it(): void
    {
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();
        Sanctum::actingAs($admin, ['*']);

        $this->putJson('/api/data', [
            'nasabah' => [['id' => 1, 'nama' => 'Budi', 'alamat' => 'RT 01', 'hp' => '08123456789']],
            'kategori' => [['id' => 1, 'nama' => 'Plastik', 'harga' => 3000, 'icon' => 'cup-straw']],
            'trx' => [
                ['tgl' => '2026-12-02', 'nid' => 1, 'jenis' => 'tarik', 'jumlah' => 6000],
                ['tgl' => '2026-12-01', 'nid' => 1, 'jenis' => 'setor', 'kid' => 1, 'berat' => 2, 'jumlah' => 6000],
            ],
        ])->assertUnprocessable()
            ->assertJsonPath('error', 'Saldo nasabah tidak boleh negatif.');

        $this->assertDatabaseCount('transaksi', 0);
    }
}
