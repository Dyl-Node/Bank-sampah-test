<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateBankSampahTables extends Migration
{
    public function up()
    {
        $forge = $this->forge;
        $db = $this->db;

        if (! $db->tableExists('users')) {
            $forge->addField([
                'id' => ['type'=>'INT','constraint'=>11,'unsigned'=>true,'auto_increment'=>true],
                'name' => ['type'=>'VARCHAR','constraint'=>255],
                'email' => ['type'=>'VARCHAR','constraint'=>255],
                'email_verified_at' => ['type'=>'DATETIME','null'=>true],
                'password' => ['type'=>'VARCHAR','constraint'=>255],
                'role' => ['type'=>'VARCHAR','constraint'=>20,'default'=>'nasabah'],
                'remember_token' => ['type'=>'VARCHAR','constraint'=>100,'null'=>true],
                'created_at' => ['type'=>'DATETIME','null'=>true],
                'updated_at' => ['type'=>'DATETIME','null'=>true],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('email');
            $forge->createTable('users');
        } elseif (! $db->fieldExists('role', 'users')) {
            $forge->addColumn('users', ['role' => ['type'=>'VARCHAR','constraint'=>20,'default'=>'nasabah','after'=>'password']]);
        }

        if (! $db->tableExists('nasabah')) {
            $forge->addField([
                'id' => ['type'=>'BIGINT','unsigned'=>true,'auto_increment'=>false],
                'nama' => ['type'=>'VARCHAR','constraint'=>120],
                'alamat' => ['type'=>'VARCHAR','constraint'=>120],
                'hp' => ['type'=>'VARCHAR','constraint'=>20],
                'user_id' => ['type'=>'INT','unsigned'=>true,'null'=>true],
                'target_tabungan' => ['type'=>'INT','unsigned'=>true,'null'=>true],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('user_id');
            $forge->createTable('nasabah');
        } else {
            if (! $db->fieldExists('user_id', 'nasabah')) {
                $forge->addColumn('nasabah', ['user_id' => ['type'=>'INT','unsigned'=>true,'null'=>true]]);
            }
            if (! $db->fieldExists('target_tabungan', 'nasabah')) {
                $forge->addColumn('nasabah', ['target_tabungan' => ['type'=>'INT','unsigned'=>true,'null'=>true]]);
            }
        }

        if (! $db->tableExists('kategori')) {
            $forge->addField([
                'id' => ['type'=>'INT','unsigned'=>true,'auto_increment'=>false],
                'nama' => ['type'=>'VARCHAR','constraint'=>120],
                'harga' => ['type'=>'INT','unsigned'=>true],
                'icon' => ['type'=>'VARCHAR','constraint'=>40],
            ]);
            $forge->addKey('id', true);
            $forge->createTable('kategori');
        }

        if (! $db->tableExists('transaksi')) {
            $forge->addField([
                'id' => ['type'=>'BIGINT','unsigned'=>true,'auto_increment'=>true],
                'tgl' => ['type'=>'DATE'],
                'nid' => ['type'=>'BIGINT','unsigned'=>true],
                'jenis' => ['type'=>'ENUM','constraint'=>['setor','tarik']],
                'kid' => ['type'=>'INT','unsigned'=>true,'null'=>true],
                'berat' => ['type'=>'DECIMAL','constraint'=>'10,2','null'=>true],
                'jumlah' => ['type'=>'INT','unsigned'=>true],
                'withdrawal_request_id' => ['type'=>'BIGINT','unsigned'=>true,'null'=>true],
            ]);
            $forge->addKey('id', true);
            $forge->addKey('nid');
            $forge->createTable('transaksi');
        } elseif (! $db->fieldExists('withdrawal_request_id', 'transaksi')) {
            $forge->addColumn('transaksi', ['withdrawal_request_id' => ['type'=>'BIGINT','unsigned'=>true,'null'=>true]]);
        }

        if (! $db->tableExists('personal_access_tokens')) {
            $forge->addField([
                'id' => ['type'=>'BIGINT','unsigned'=>true,'auto_increment'=>true],
                'tokenable_type' => ['type'=>'VARCHAR','constraint'=>255],
                'tokenable_id' => ['type'=>'BIGINT','unsigned'=>true],
                'name' => ['type'=>'TEXT'],
                'token' => ['type'=>'VARCHAR','constraint'=>64],
                'abilities' => ['type'=>'TEXT','null'=>true],
                'last_used_at' => ['type'=>'DATETIME','null'=>true],
                'expires_at' => ['type'=>'DATETIME','null'=>true],
                'created_at' => ['type'=>'DATETIME','null'=>true],
                'updated_at' => ['type'=>'DATETIME','null'=>true],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('token');
            $forge->addKey(['tokenable_type','tokenable_id']);
            $forge->createTable('personal_access_tokens');
        }

        if (! $db->tableExists('withdrawal_requests')) {
            $forge->addField([
                'id' => ['type'=>'BIGINT','unsigned'=>true,'auto_increment'=>true],
                'nasabah_id' => ['type'=>'BIGINT','unsigned'=>true],
                'jumlah' => ['type'=>'INT','unsigned'=>true],
                'status' => ['type'=>'VARCHAR','constraint'=>20,'default'=>'pending'],
                'catatan_admin' => ['type'=>'VARCHAR','constraint'=>500,'null'=>true],
                'reviewed_by' => ['type'=>'INT','unsigned'=>true,'null'=>true],
                'reviewed_at' => ['type'=>'DATETIME','null'=>true],
                'created_at' => ['type'=>'DATETIME','null'=>true],
                'updated_at' => ['type'=>'DATETIME','null'=>true],
            ]);
            $forge->addKey('id', true);
            $forge->addKey(['nasabah_id','status']);
            $forge->createTable('withdrawal_requests');
        }

        if (! $db->tableExists('customer_notifications')) {
            $forge->addField([
                'id' => ['type'=>'BIGINT','unsigned'=>true,'auto_increment'=>true],
                'user_id' => ['type'=>'INT','unsigned'=>true],
                'type' => ['type'=>'VARCHAR','constraint'=>40],
                'title' => ['type'=>'VARCHAR','constraint'=>120],
                'message' => ['type'=>'VARCHAR','constraint'=>255],
                'data' => ['type'=>'TEXT','null'=>true],
                'deduplication_key' => ['type'=>'VARCHAR','constraint'=>255,'null'=>true],
                'read_at' => ['type'=>'DATETIME','null'=>true],
                'created_at' => ['type'=>'DATETIME','null'=>true],
                'updated_at' => ['type'=>'DATETIME','null'=>true],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('deduplication_key');
            $forge->addKey(['user_id','read_at','id']);
            $forge->createTable('customer_notifications');
        }

        if ($db->table('kategori')->countAllResults() === 0) {
            $db->table('kategori')->insertBatch([
                ['id'=>1,'nama'=>'Plastik','harga'=>3000,'icon'=>'cup-straw'],
                ['id'=>2,'nama'=>'Kertas','harga'=>2000,'icon'=>'newspaper'],
                ['id'=>3,'nama'=>'Logam','harga'=>7000,'icon'=>'nut'],
                ['id'=>4,'nama'=>'Kaca','harga'=>1000,'icon'=>'cup'],
                ['id'=>5,'nama'=>'Elektronik','harga'=>10000,'icon'=>'cpu'],
            ]);
        }
    }

    public function down()
    {
        // The migration is compatibility-preserving and does not remove existing application data.
    }
}
