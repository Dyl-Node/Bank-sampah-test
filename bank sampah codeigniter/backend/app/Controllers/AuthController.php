<?php

namespace App\Controllers;

class AuthController extends BaseController
{
    protected $format = 'json';

    public function login()
    {
        $json = $this->request->getJSON(true) ?: [];
        $user = trim((string) ($json['user'] ?? ''));
        $password = (string) ($json['pass'] ?? '');
        $row = db_connect()->table('users')->where('name', strtolower($user))->get()->getRowArray();

        if (! $row || ! password_verify($password, $row['password'])) {
            return $this->respond(['error' => 'Nama pengguna atau kata sandi salah.'], 401);
        }

        return $this->respond([
            'user' => $row['name'],
            'role' => $row['role'] ?? 'nasabah',
            'token' => $this->createToken((int) $row['id']),
        ]);
    }

    public function register()
    {
        $json = $this->request->getJSON(true) ?: [];
        $username = strtolower(trim((string) ($json['username'] ?? '')));
        $email = strtolower(trim((string) ($json['email'] ?? '')));
        $name = trim((string) ($json['name'] ?? ''));
        $address = trim((string) ($json['address'] ?? ''));
        $hp = (string) ($json['hp'] ?? '');
        $password = (string) ($json['password'] ?? '');
        $confirmation = (string) ($json['password_confirmation'] ?? '');

        if (! preg_match('/^[A-Za-z0-9_-]{3,30}$/', $username)
            || strlen($password) < 8 || strlen($password) > 72
            || $password !== $confirmation
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || $name === '' || strlen($name) > 120
            || $address === '' || strlen($address) > 120
            || ! preg_match('/^08\d{8,11}$/', $hp)) {
            return $this->respond(['error' => 'Data pendaftaran tidak valid.'], 422);
        }

        $db = db_connect();
        if ($db->table('users')->where('name', $username)->countAllResults() || $db->table('users')->where('email', $email)->countAllResults()) {
            return $this->respond(['error' => 'Nama pengguna atau email sudah digunakan.'], 422);
        }

        $db->transStart();
        $db->table('users')->insert([
            'name' => $username,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_BCRYPT),
            'role' => 'nasabah',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $userId = (int) $db->insertID();
        $nextId = (int) ($db->table('nasabah')->selectMax('id')->get()->getRow('id') ?? 0) + 1;
        $db->table('nasabah')->insert([
            'id' => $nextId,
            'nama' => $name,
            'alamat' => $address,
            'hp' => $hp,
            'user_id' => $userId,
        ]);
        $db->transComplete();

        if (! $db->transStatus()) {
            return $this->respond(['error' => 'Pendaftaran gagal disimpan.'], 500);
        }

        return $this->respond([
            'user' => $username,
            'role' => 'nasabah',
            'token' => $this->createToken($userId),
        ], 201);
    }

    private function createToken(int $userId): string
    {
        $plain = bin2hex(random_bytes(32));
        db_connect()->table('personal_access_tokens')->insert([
            'tokenable_type' => 'App\\\\Models\\\\User',
            'tokenable_id' => $userId,
            'name' => 'web',
            'token' => hash('sha256', $plain),
            'abilities' => json_encode(['account']),
            'expires_at' => date('Y-m-d H:i:s', time() + 12 * 3600),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return $plain;
    }
}
