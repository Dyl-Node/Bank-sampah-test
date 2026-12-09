<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResetAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_password_can_be_eight_characters(): void
    {
        $this->artisan('app:reset-admin')
            ->expectsQuestion('Masukkan kata sandi admin (minimal 8 karakter)', 'password')
            ->expectsQuestion('Ulangi kata sandi admin', 'password')
            ->expectsOutput('Akun admin siap. Nama pengguna: admin.')
            ->assertSuccessful();

        $admin = User::where('name', 'admin')->firstOrFail();

        $this->assertSame('admin', $admin->role);
        $this->assertTrue(Hash::check('password', $admin->password));
    }

    public function test_admin_password_shorter_than_eight_characters_is_rejected(): void
    {
        $this->artisan('app:reset-admin')
            ->expectsQuestion('Masukkan kata sandi admin (minimal 8 karakter)', 'short7!')
            ->expectsOutput('Kata sandi admin harus terdiri dari 8 hingga 72 karakter.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }
}
