<?php

namespace App\Controllers;

class DataController extends BaseController
{
    protected $format = 'json';

    public function show()
    {
        $db = db_connect();
        $customers = $db->table('nasabah')->orderBy('id','ASC')->get()->getResultArray();
        $categories = $db->table('kategori')->orderBy('id','ASC')->get()->getResultArray();
        $transactions = $db->table('transaksi')->orderBy("CASE WHEN withdrawal_request_id IS NULL THEN 0 ELSE 1 END",'ASC',false)->orderBy('id','ASC')->get()->getResultArray();
        $payload = [];
        foreach ($transactions as $transaction) {
            if ($transaction['jenis'] === 'tarik') {
                $payload[] = [
                    'tgl'=>$transaction['tgl'],'nid'=>(int)$transaction['nid'],'jenis'=>'tarik',
                    'jumlah'=>(int)$transaction['jumlah'],'request_id'=>$transaction['withdrawal_request_id'] ? (int)$transaction['withdrawal_request_id'] : null,
                ];
            } else {
                $payload[] = [
                    'tgl'=>$transaction['tgl'],'nid'=>(int)$transaction['nid'],'jenis'=>'setor','kid'=>(int)$transaction['kid'],
                    'berat'=>(float)$transaction['berat'],'jumlah'=>(int)$transaction['jumlah'],'request_id'=>null,
                ];
            }
        }
        return $this->respond([
            'nasabah'=>array_map(fn($row)=>['id'=>(int)$row['id'],'nama'=>$row['nama'],'alamat'=>$row['alamat'],'hp'=>$row['hp']],$customers),
            'kategori'=>array_map(fn($row)=>['id'=>(int)$row['id'],'nama'=>$row['nama'],'harga'=>(int)$row['harga'],'icon'=>$row['icon']],$categories),
            'trx'=>$payload,
        ]);
    }

    public function update()
    {
        $data = $this->request->getJSON(true) ?: [];
        foreach (['nasabah','kategori','trx'] as $key) {
            if (! array_key_exists($key,$data) || !is_array($data[$key])) {
                return $this->respond(['error'=>'Data tidak valid.'],422);
            }
        }

        $customerIds = [];
        foreach ($data['nasabah'] as $customer) {
            $id=(int)($customer['id']??0); $nama=trim((string)($customer['nama']??'')); $alamat=trim((string)($customer['alamat']??'')); $hp=(string)($customer['hp']??'');
            if ($id<1 || $nama==='' || strlen($nama)>120 || $alamat==='' || strlen($alamat)>120 || !preg_match('/^08\d{8,11}$/',$hp) || isset($customerIds[$id])) {
                return $this->respond(['error'=>'Data nasabah tidak valid.'],422);
            }
            $customerIds[$id]=true;
        }

        $categoryIds=[];
        foreach ($data['kategori'] as $category) {
            $id=(int)($category['id']??0); $nama=trim((string)($category['nama']??'')); $harga=(int)($category['harga']??-1); $icon=(string)($category['icon']??'');
            if ($id<1 || $nama==='' || strlen($nama)>120 || $harga<0 || $icon==='' || strlen($icon)>40 || isset($categoryIds[$id])) {
                return $this->respond(['error'=>'Data kategori tidak valid.'],422);
            }
            $categoryIds[$id]=true;
        }

        $db=db_connect();
        $db->transStart();
        $db->table('nasabah')->orderBy('id','ASC')->get();

        $balance=[];
        $durable=$db->table('transaksi')->where('withdrawal_request_id IS NOT NULL',null,false)->get()->getResultArray();
        $durableByRequest=[];
        foreach($durable as $transaction) $durableByRequest[(int)$transaction['withdrawal_request_id']]=$transaction;
        $included=[];

        foreach($data['trx'] as $transaction) {
            $tgl=(string)($transaction['tgl']??'');
            $nid=(int)($transaction['nid']??0);
            $jenis=(string)($transaction['jenis']??'');
            $jumlah=(int)($transaction['jumlah']??-1);
            $requestId=isset($transaction['request_id']) ? (int)$transaction['request_id'] : null;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$tgl) || !isset($customerIds[$nid]) || !in_array($jenis,['setor','tarik'],true) || $jumlah<0) {
                $db->transRollback(); return $this->respond(['error'=>'Transaksi tidak valid.'],422);
            }
            if ($requestId !== null) {
                if (isset($included[$requestId])) { $db->transRollback(); return $this->respond(['error'=>'Penarikan yang disetujui tidak boleh diduplikasi.'],422); }
                $d=$durableByRequest[$requestId]??null;
                if(!$d || $jenis!=='tarik' || (int)$d['nid']!==$nid || $d['tgl']!==$tgl || (int)$d['jumlah']!==$jumlah) {
                    $db->transRollback(); return $this->respond(['error'=>'Penarikan yang disetujui tidak boleh diubah.'],422);
                }
                $included[$requestId]=true;
                $balance[$nid]=($balance[$nid]??0)-$jumlah;
            } elseif ($jenis==='setor') {
                $kid=(int)($transaction['kid']??0); $berat=(float)($transaction['berat']??0);
                if(!isset($categoryIds[$kid]) || $berat<=0) { $db->transRollback(); return $this->respond(['error'=>'Setoran tidak valid.'],422); }
                $balance[$nid]=($balance[$nid]??0)+$jumlah;
            } else {
                $balance[$nid]=($balance[$nid]??0)-$jumlah;
            }
            if (($balance[$nid]??0)<0) { $db->transRollback(); return $this->respond(['error'=>'Saldo nasabah tidak boleh negatif.'],422); }
        }
        foreach ($durable as $transaction) {
            $requestId=(int)$transaction['withdrawal_request_id']; $nid=(int)$transaction['nid'];
            if (isset($customerIds[$nid]) && !isset($included[$requestId])) {
                $balance[$nid]=($balance[$nid]??0)-(int)$transaction['jumlah'];
                if ($balance[$nid]<0) { $db->transRollback(); return $this->respond(['error'=>'Saldo nasabah tidak boleh negatif.'],422); }
            }
        }

        foreach($db->table('withdrawal_requests')->where('status','pending')->get()->getResultArray() as $request) {
            $nid=(int)$request['nasabah_id'];
            if(isset($customerIds[$nid]) && ($balance[$nid]??0)<(int)$request['jumlah']) {
                $db->transRollback(); return $this->respond(['error'=>'Saldo nasabah tidak mencukupi karena dana penarikan menunggu persetujuan.'],422);
            }
        }

        $db->table('transaksi')->where('withdrawal_request_id',null)->delete();

        foreach ($data['kategori'] as $category) {
            $db->table('kategori')->replace([
                'id'=>(int)$category['id'],'nama'=>trim($category['nama']),'harga'=>(int)$category['harga'],'icon'=>$category['icon'],
            ]);
        }
        if ($categoryIds) $db->table('kategori')->whereNotIn('id',array_keys($categoryIds))->delete();
        else $db->table('kategori')->emptyTable();

        foreach ($data['nasabah'] as $customer) {
            $row=$db->table('nasabah')->where('id',(int)$customer['id'])->get()->getRowArray();
            $db->table('nasabah')->replace([
                'id'=>(int)$customer['id'],'nama'=>trim($customer['nama']),'alamat'=>trim($customer['alamat']),
                'hp'=>$customer['hp'],'user_id'=>$row['user_id']??null,'target_tabungan'=>$row['target_tabungan']??null,
            ]);
        }
        $removed=$db->table('nasabah')->whereNotIn('id',array_keys($customerIds))->get()->getResultArray();
        foreach($removed as $customer) {
            if(!empty($customer['user_id'])) $db->table('users')->where('id',$customer['user_id'])->delete();
            $db->table('nasabah')->where('id',$customer['id'])->delete();
        }

        foreach($data['trx'] as $transaction) {
            if(isset($transaction['request_id'])) continue;
            $db->table('transaksi')->insert([
                'tgl'=>$transaction['tgl'],'nid'=>(int)$transaction['nid'],'jenis'=>$transaction['jenis'],
                'kid'=>$transaction['jenis']==='setor' ? (int)$transaction['kid'] : null,
                'berat'=>$transaction['jenis']==='setor' ? (float)$transaction['berat'] : null,
                'jumlah'=>(int)$transaction['jumlah'],'withdrawal_request_id'=>null,
            ]);
        }
        $db->transComplete();
        if(!$db->transStatus()) return $this->respond(['error'=>'Perubahan gagal disimpan.'],500);
        return $this->respond(['ok'=>true]);
    }
}
