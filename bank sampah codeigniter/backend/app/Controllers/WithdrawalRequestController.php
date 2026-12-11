<?php

namespace App\Controllers;

class WithdrawalRequestController extends BaseController
{
    protected $format = 'json';

    public function index()
    {
        $status=$this->request->getGet('status');
        $builder=db_connect()->table('withdrawal_requests');
        if(in_array($status,['pending','approved','rejected'],true)) $builder->where('status',$status);
        $rows=$builder->orderBy('id','DESC')->get()->getResultArray();
        $db=db_connect();
        $payload=[];
        foreach($rows as $row) {
            $customer=$db->table('nasabah')->where('id',$row['nasabah_id'])->get()->getRowArray();
            $payload[]=$this->payload($row,$customer);
        }
        return $this->respond(['permintaan'=>$payload]);
    }

    public function store()
    {
        $json=$this->request->getJSON(true)?:[];
        $amount=(int)($json['jumlah']??0);
        if($amount<1000 || $amount>2147483647) return $this->respond(['error'=>'Jumlah penarikan tidak valid.'],422);
        $db=db_connect();
        $db->transStart();
        $customer=$db->table('nasabah')->where('user_id',$this->request->user['id'])->get()->getRowArray();
        if(!$customer) { $db->transRollback(); return $this->respond(['error'=>'Data nasabah tidak ditemukan.'],404); }
        $db->table('nasabah')->where('id',$customer['id'])->get();
        $transactions=$db->table('transaksi')->where('nid',$customer['id'])->get()->getResultArray();
        $balance=0;
        foreach($transactions as $transaction) $balance += $transaction['jenis']==='setor' ? (int)$transaction['jumlah'] : -(int)$transaction['jumlah'];
        $pending=(int)$db->table('withdrawal_requests')->selectSum('jumlah')->where('nasabah_id',$customer['id'])->where('status','pending')->get()->getRow('jumlah');
        $available=$balance-$pending;
        if($amount>$available) { $db->transRollback(); return $this->respond(['error'=>'Jumlah penarikan melebihi saldo yang tersedia.'],422); }
        $db->table('withdrawal_requests')->insert([
            'nasabah_id'=>$customer['id'],'jumlah'=>$amount,'status'=>'pending',
            'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s'),
        ]);
        $id=$db->insertID();
        $db->transComplete();
        $row=$db->table('withdrawal_requests')->where('id',$id)->get()->getRowArray();
        return $this->respond(['permintaan'=>$this->payload($row,$customer),'saldo_tersedia'=>$available-$amount],201);
    }

    public function review($withdrawalRequest)
    {
        $json=$this->request->getJSON(true)?:[];
        $status=(string)($json['status']??'');
        $note=isset($json['catatan_admin']) ? trim((string)$json['catatan_admin']) : null;
        if(!in_array($status,['approved','rejected'],true) || ($note!==null && strlen($note)>500)) return $this->respond(['error'=>'Status atau catatan tidak valid.'],422);
        $db=db_connect(); $db->transStart();
        $row=$db->table('withdrawal_requests')->where('id',(int)$withdrawalRequest)->get()->getRowArray();
        if(!$row) { $db->transRollback(); return $this->respond(['error'=>'Permintaan tidak ditemukan.'],404); }
        if($row['status']!=='pending') { $db->transRollback(); return $this->respond(['error'=>'Permintaan ini sudah ditinjau.'],422); }
        $customer=$db->table('nasabah')->where('id',$row['nasabah_id'])->get()->getRowArray();
        if($status==='approved') {
            $transactions=$db->table('transaksi')->where('nid',$customer['id'])->get()->getResultArray();
            $balance=0; foreach($transactions as $transaction) $balance += $transaction['jenis']==='setor'?(int)$transaction['jumlah']:-(int)$transaction['jumlah'];
            if($balance<(int)$row['jumlah']) { $db->transRollback(); return $this->respond(['error'=>'Saldo nasabah tidak lagi mencukupi untuk menyetujui penarikan ini.'],422); }
            $db->table('transaksi')->insert([
                'tgl'=>date('Y-m-d'),'nid'=>$customer['id'],'jenis'=>'tarik','kid'=>null,'berat'=>null,
                'jumlah'=>(int)$row['jumlah'],'withdrawal_request_id'=>(int)$row['id'],
            ]);
        }
        $db->table('withdrawal_requests')->where('id',$row['id'])->update([
            'status'=>$status,'catatan_admin'=>$note,'reviewed_by'=>$this->request->user['id'],
            'reviewed_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s'),
        ]);
        if(!empty($customer['user_id'])) {
            $approved=$status==='approved'; $key="withdrawal:{$row['id']}:{$status}";
            $db->table('customer_notifications')->replace([
                'user_id'=>$customer['user_id'],'type'=>"withdrawal_{$status}",'title'=>'Permintaan penarikan '.($approved?'Disetujui':'Ditolak'),
                'message'=>'Permintaan penarikan sebesar Rp'.number_format((int)$row['jumlah'],0,',','.').' telah '.($approved?'disetujui':'ditolak').'.',
                'data'=>json_encode(['withdrawal_request_id'=>(int)$row['id']]),'deduplication_key'=>$key,
                'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s'),
            ]);
        }
        $db->transComplete();
        $row=$db->table('withdrawal_requests')->where('id',$row['id'])->get()->getRowArray();
        return $this->respond(['permintaan'=>$this->payload($row,$customer)]);
    }

    private function payload(array $row,array $customer): array
    {
        return [
            'id'=>(int)$row['id'],'nasabah'=>['id'=>(int)$customer['id'],'nama'=>$customer['nama'],'alamat'=>$customer['alamat'],'hp'=>$customer['hp']],
            'jumlah'=>(int)$row['jumlah'],'status'=>$row['status'],'catatan_admin'=>$row['catatan_admin'],
            'dibuat_pada'=>$row['created_at'],'ditinjau_pada'=>$row['reviewed_at'],
        ];
    }
}
