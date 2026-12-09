<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class ResetAdmin extends Command
{
    protected $signature = 'app:reset-admin';

    protected $description = 'Buat atau atur ulang akun admin dengan kata sandi yang aman';

    public function handle(): int
    {
        $password = $this->secret('Masukkan kata sandi admin (minimal 8 karakter)');

        if (! is_string($password) || mb_strlen($password) < 8 || mb_strlen($password) > 72) {
            $this->error('Kata sandi admin harus terdiri dari 8 hingga 72 karakter.');

            return self::FAILURE;
        }

        if ($password !== $this->secret('Ulangi kata sandi admin')) {
            $this->error('Konfirmasi kata sandi tidak cocok.');

            return self::FAILURE;
        }

        $admin = User::firstOrNew(['email' => 'admin@bank-sampah.test']);
        if ($admin->exists) {
            $admin->tokens()->delete();
        }
        $admin->name = 'admin';
        $admin->password = $password;
        $admin->role = 'admin';
        $admin->save();

        $this->info('Akun admin siap. Nama pengguna: admin.');

        return self::SUCCESS;
    }
}
