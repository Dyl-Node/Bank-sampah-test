<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run()
    {
        $now = date('Y-m-d H:i:s');
        $admin = [
            'name' => 'admin',
            'email' => 'admin@bank-sampah.local',
            'password' => password_hash('sadil123', PASSWORD_DEFAULT),
            'role' => 'admin',
            'updated_at' => $now,
        ];

        $existing = $this->db->table('users')
            ->where('name', 'admin')
            ->get()
            ->getRowArray();

        if ($existing) {
            $this->db->table('users')
                ->where('id', $existing['id'])
                ->update($admin);

            return;
        }

        $admin['created_at'] = $now;
        $this->db->table('users')->insert($admin);
    }
}
