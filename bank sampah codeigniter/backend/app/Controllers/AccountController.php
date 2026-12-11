<?php

namespace App\Controllers;

class AccountController extends BaseController
{
    protected $format = 'json';

    public function show()
    {
        $user = $this->request->user;
        $customer = db_connect()->table('nasabah')->where('user_id', $user['id'])->get()->getRowArray();
        if (! $customer) {
            return $this->respond(['error' => 'Data nasabah tidak ditemukan.'], 404);
        }
        $db = db_connect();
        $transactions = $db->table('transaksi')->where('nid', $customer['id'])->orderBy('tgl', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray();
        $balance = 0;
        foreach ($transactions as $transaction) {
            $balance += $transaction['jenis'] === 'setor' ? (int) $transaction['jumlah'] : -(int) $transaction['jumlah'];
        }
        $pending = (int) $db->table('withdrawal_requests')->selectSum('jumlah')->where('nasabah_id', $customer['id'])->where('status', 'pending')->get()->getRow('jumlah');

        $monthly = [];
        foreach ($transactions as $transaction) {
            $month = substr($transaction['tgl'], 0, 7);
            $monthly[$month] ??= ['bulan'=>$month,'setoran'=>0,'penarikan'=>0,'bersih'=>0,'berat'=>0];
            if ($transaction['jenis'] === 'setor') {
                $monthly[$month]['setoran'] += (int) $transaction['jumlah'];
                $monthly[$month]['berat'] += (float) $transaction['berat'];
            } else {
                $monthly[$month]['penarikan'] += (int) $transaction['jumlah'];
            }
            $monthly[$month]['bersih'] = $monthly[$month]['setoran'] - $monthly[$month]['penarikan'];
        }
        krsort($monthly);

        $payloadTransactions = [];
        foreach ($transactions as $transaction) {
            $category = $transaction['kid'] ? $db->table('kategori')->where('id', $transaction['kid'])->get()->getRowArray() : null;
            $payloadTransactions[] = [
                'id'=>(int)$transaction['id'], 'tgl'=>$transaction['tgl'], 'jenis'=>$transaction['jenis'],
                'kategori'=>$category['nama'] ?? null, 'berat'=>$transaction['berat'],
                'jumlah'=>(int)$transaction['jumlah'],
            ];
        }

        $requests = $db->table('withdrawal_requests')->where('nasabah_id', $customer['id'])->orderBy('id', 'DESC')->get()->getResultArray();
        $notifications = $db->table('customer_notifications')->where('user_id', $user['id'])->orderBy('id', 'DESC')->limit(30)->get()->getResultArray();

        return $this->respond([
            'nasabah' => ['id'=>(int)$customer['id'],'nama'=>$customer['nama'],'email'=>$user['email'],'alamat'=>$customer['alamat'],'hp'=>$customer['hp']],
            'saldo'=>$balance,
            'saldo_tersedia'=>$balance-$pending,
            'target_tabungan'=>$customer['target_tabungan'] ?? null,
            'ringkasan_bulanan'=>array_values($monthly),
            'transaksi'=>$payloadTransactions,
            'permintaan_penarikan'=>array_map(fn($row) => [
                'id'=>(int)$row['id'],'jumlah'=>(int)$row['jumlah'],'status'=>$row['status'],'catatan_admin'=>$row['catatan_admin'],
                'dibuat_pada'=>$row['created_at'],'ditinjau_pada'=>$row['reviewed_at'],
            ], $requests),
            'notifikasi'=>array_map(fn($row) => [
                'id'=>(int)$row['id'],'type'=>$row['type'],'title'=>$row['title'],'message'=>$row['message'],
                'data'=>$row['data'] ? json_decode($row['data'], true) : null,'read_at'=>$row['read_at'],'created_at'=>$row['created_at'],
            ], $notifications),
        ]);
    }

    public function updateProfile()
    {
        $user = $this->request->user;
        $json = $this->request->getJSON(true) ?: [];
        $nama = trim((string)($json['nama'] ?? ''));
        $email = strtolower(trim((string)($json['email'] ?? '')));
        $alamat = trim((string)($json['alamat'] ?? ''));
        $hp = (string)($json['hp'] ?? '');
        if ($nama === '' || strlen($nama)>120 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>255 || $alamat === '' || strlen($alamat)>120 || !preg_match('/^08\d{8,11}$/',$hp)) {
            return $this->respond(['error'=>'Data profil tidak valid.'],422);
        }
        $db = db_connect();
        if ($db->table('users')->where('email',$email)->where('id !=',$user['id'])->countAllResults()) {
            return $this->respond(['error'=>'Email sudah digunakan.'],422);
        }
        $db->transStart();
        $db->table('users')->where('id',$user['id'])->update(['email'=>$email,'updated_at'=>date('Y-m-d H:i:s')]);
        $db->table('nasabah')->where('user_id',$user['id'])->update(['nama'=>$nama,'alamat'=>$alamat,'hp'=>$hp]);
        $db->transComplete();
        $customer = $db->table('nasabah')->where('user_id',$user['id'])->get()->getRowArray();
        return $this->respond(['ok'=>true,'nasabah'=>['id'=>(int)$customer['id'],'nama'=>$nama,'email'=>$email,'alamat'=>$alamat,'hp'=>$hp]]);
    }

    public function updatePassword()
    {
        $user = $this->request->user;
        $json = $this->request->getJSON(true) ?: [];
        $current = (string)($json['current_password'] ?? '');
        $password = (string)($json['password'] ?? '');
        if (!password_verify($current,$user['password']) || strlen($password)<8 || strlen($password)>72 || $password !== (string)($json['password_confirmation'] ?? '')) {
            return $this->respond(['error'=>'Kata sandi saat ini salah atau kata sandi baru tidak valid.'],422);
        }
        $db = db_connect();
        $db->table('users')->where('id',$user['id'])->update(['password'=>password_hash($password,PASSWORD_BCRYPT),'updated_at'=>date('Y-m-d H:i:s')]);
        $db->table('personal_access_tokens')->where('tokenable_id',$user['id'])->delete();
        return $this->respond(['ok'=>true]);
    }

    public function updateGoal()
    {
        $json = $this->request->getJSON(true) ?: [];
        $target = array_key_exists('target_tabungan',$json) ? $json['target_tabungan'] : null;
        if ($target !== null && (!is_numeric($target) || (int)$target < 1000 || (int)$target > 2147483647)) {
            return $this->respond(['error'=>'Target tabungan tidak valid.'],422);
        }
        db_connect()->table('nasabah')->where('user_id',$this->request->user['id'])->update(['target_tabungan'=>$target === null ? null : (int)$target]);
        $row = db_connect()->table('nasabah')->where('user_id',$this->request->user['id'])->get()->getRowArray();
        return $this->respond(['target_tabungan'=>$row['target_tabungan'] ?? null]);
    }

    public function markNotificationRead($notification)
    {
        $db = db_connect();
        $row = $db->table('customer_notifications')->where('id',(int)$notification)->where('user_id',$this->request->user['id'])->get()->getRowArray();
        if (!$row) return $this->respond(['error'=>'Notifikasi tidak ditemukan.'],404);
        $db->table('customer_notifications')->where('id',(int)$notification)->update(['read_at'=>$row['read_at'] ?: date('Y-m-d H:i:s')]);
        $row = $db->table('customer_notifications')->where('id',(int)$notification)->get()->getRowArray();
        return $this->respond(['notifikasi'=>[
            'id'=>(int)$row['id'],'type'=>$row['type'],'title'=>$row['title'],'message'=>$row['message'],
            'data'=>$row['data'] ? json_decode($row['data'],true) : null,'read_at'=>$row['read_at'],'created_at'=>$row['created_at'],
        ]]);
    }
}
