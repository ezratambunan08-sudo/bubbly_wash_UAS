<?php
// Helpers shared by customer checkout, walk-in and admin order completion.
// All loyalty mutations must run inside a transaction with the customer row locked.
function bwLockCustomer(mysqli $conn, int $uid): void {
    $s=$conn->prepare("SELECT id_user FROM users WHERE id_user=? AND role='pelanggan' FOR UPDATE");
    $s->bind_param('i',$uid);$s->execute();
    if (!$s->get_result()->fetch_assoc()) throw new InvalidArgumentException('Pelanggan tidak ditemukan.');
}
function bwActiveCycle(mysqli $conn,int $uid): ?array {
    $s=$conn->prepare("SELECT * FROM loyalty_cycles WHERE id_user=? AND status_siklus IN ('mengumpulkan','diskon_tersedia') ORDER BY id_cycle DESC LIMIT 1 FOR UPDATE");
    $s->bind_param('i',$uid);$s->execute();
    return $s->get_result()->fetch_assoc()?:null;
}
function bwReadyCycle(mysqli $conn,int $uid): ?array {
    $s=$conn->prepare("SELECT * FROM loyalty_cycles WHERE id_user=? AND status_siklus='diskon_tersedia' AND total_transaksi>=4 AND total_berat_kg>=20 ORDER BY id_cycle LIMIT 1 FOR UPDATE");
    $s->bind_param('i',$uid);$s->execute();
    return $s->get_result()->fetch_assoc()?:null;
}
// Credit existing completed, paid, non-discount orders exactly once.
function bwSyncLoyalty(mysqli $conn,int $uid): void {
    $s=$conn->prepare("SELECT p.id_pesanan,p.berat_kg FROM pesanan p JOIN pembayaran b ON b.id_pesanan=p.id_pesanan
        WHERE p.id_user=? AND p.status_pesanan='selesai' AND b.status_pembayaran='berhasil'
        AND COALESCE(p.diskon,0)=0
        ORDER BY p.id_pesanan");
    $s->bind_param('i',$uid);$s->execute();$orders=$s->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach($orders as $o) {
        // Use a current locking read: another transaction may have credited this order.
        $order=(int)$o['id_pesanan'];
        $s=$conn->prepare('SELECT id_loyalty_transaction FROM loyalty_transactions WHERE id_pesanan=? FOR UPDATE');
        $s->bind_param('i',$order);$s->execute();
        if ($s->get_result()->fetch_assoc()) continue;
        $cycle=bwActiveCycle($conn,$uid);
        if (!$cycle) {
            $s=$conn->prepare('SELECT COALESCE(MAX(nomor_siklus),0)+1 AS nomor FROM loyalty_cycles WHERE id_user=?');
            $s->bind_param('i',$uid);$s->execute();$nomor=(int)$s->get_result()->fetch_assoc()['nomor'];
            $s=$conn->prepare("INSERT INTO loyalty_cycles (id_user,nomor_siklus,total_transaksi,total_berat_kg,status_siklus) VALUES (?,?,0,0,'mengumpulkan')");
            $s->bind_param('ii',$uid,$nomor);$s->execute();
            $cycle=['id_cycle'=>(int)$conn->insert_id,'total_transaksi'=>0,'total_berat_kg'=>0,'status_siklus'=>'mengumpulkan'];
        }
        $id=(int)$cycle['id_cycle'];$order=(int)$o['id_pesanan'];$kg=(float)$o['berat_kg'];
        $s=$conn->prepare('INSERT INTO loyalty_transactions (id_cycle,id_pesanan,berat_kg) VALUES (?,?,?)');
        $s->bind_param('iid',$id,$order,$kg);$s->execute();
        $count=(int)$cycle['total_transaksi']+1;$weight=round((float)$cycle['total_berat_kg']+$kg,2);
        $status=($count>=4 && $weight>=20)?'diskon_tersedia':'mengumpulkan';
        $s=$conn->prepare('UPDATE loyalty_cycles SET total_transaksi=?,total_berat_kg=?,status_siklus=? WHERE id_cycle=?');
        $s->bind_param('idsi',$count,$weight,$status,$id);$s->execute();
        if ($status==='diskon_tersedia' && $cycle['status_siklus']!=='diskon_tersedia') {
            $judul='Diskon Loyalitas Tersedia';$isi='Selamat! Diskon 25% biaya layanan Cuci Kering atau Cuci Setrika siap digunakan.';
            $s=$conn->prepare("INSERT INTO notifikasi (id_user,id_pesanan,kategori,judul,pesan) VALUES (?,?,'loyalitas',?,?)");
            $s->bind_param('iiss',$uid,$order,$judul,$isi);$s->execute();
        }
    }
}
function bwEligible(array $service): bool {
    return (int)($service['boleh_diskon']??0)===1 &&
        in_array(strtolower(trim($service['nama_layanan'])),['cuci kering','cuci setrika'],true);
}
function bwOverview(mysqli $conn,int $uid): array {
    $conn->begin_transaction();
    try {
        bwLockCustomer($conn,$uid);bwSyncLoyalty($conn,$uid);
        $ready=bwReadyCycle($conn,$uid);$cycle=$ready?:bwActiveCycle($conn,$uid);
        $conn->commit();return ['ready'=>$ready!==null,'cycle'=>$cycle];
    } catch(Throwable $err) {$conn->rollback();throw $err;}
}
// A cancelled unpaid discounted order restores the reward reservation.
function bwRestoreReward(mysqli $conn,int $uid,int $order): void {
    $s=$conn->prepare("SELECT t.id_cycle,t.id_loyalty_transaction FROM loyalty_transactions t JOIN loyalty_cycles c ON c.id_cycle=t.id_cycle
        JOIN pesanan p ON p.id_pesanan=t.id_pesanan WHERE t.id_pesanan=? AND c.id_user=? AND p.diskon>0 AND c.status_siklus='diskon_digunakan' FOR UPDATE");
    $s->bind_param('ii',$order,$uid);$s->execute();$r=$s->get_result()->fetch_assoc();
    if ($r) {
        $id=(int)$r['id_cycle'];$tx=(int)$r['id_loyalty_transaction'];
        $s=$conn->prepare('DELETE FROM loyalty_transactions WHERE id_loyalty_transaction=?');$s->bind_param('i',$tx);$s->execute();
        $s=$conn->prepare("UPDATE loyalty_cycles SET status_siklus='diskon_tersedia',tanggal_selesai=NULL WHERE id_cycle=?");
        $s->bind_param('i',$id);$s->execute();
    }
}
function bwCreateOrder(mysqli $conn,int $uid,array $data,bool $walkin=false): int {
    $serviceId=(int)($data['id_layanan']??0);$raw=$data['berat_kg']??'';
    if (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw<0.1 || (float)$raw>9999.99)
        throw new InvalidArgumentException('Berat cucian harus antara 0,1 dan 9999,99 kg.');
    $kg=round((float)$raw,2);$catatan=trim((string)($data['catatan']??''));
    if (strlen($catatan)>5000) throw new InvalidArgumentException('Catatan terlalu panjang.');
    $conn->begin_transaction();
    try {
        bwLockCustomer($conn,$uid);bwSyncLoyalty($conn,$uid);
        $s=$conn->prepare('SELECT * FROM layanan WHERE id_layanan=? AND aktif=1 FOR UPDATE');
        $s->bind_param('i',$serviceId);$s->execute();$service=$s->get_result()->fetch_assoc();
        if (!$service) throw new InvalidArgumentException('Pilih layanan yang masih aktif.');
        $harga=(float)$service['harga'];$mesin=0;
        if ($service['satuan']==='mesin') {
            $kap=(float)$service['kapasitas_kg'];
            if ($kap<=0) throw new InvalidArgumentException('Kapasitas mesin belum diatur.');
            $mesin=(int)ceil($kg/$kap);$biaya=round($mesin*$harga,2);
        } else {$biaya=round($kg*$harga,2);}
        $extras=$conn->query('SELECT id_tambahan,harga FROM tambahan WHERE aktif=1 ORDER BY id_tambahan FOR UPDATE')->fetch_all(MYSQLI_ASSOC);
        $items=[];$biayaExtra=0;$request=$data['tambahan']??[];
        if (!is_array($request)) throw new InvalidArgumentException('Data tambahan tidak valid.');
        foreach($extras as $x) {
            $id=(int)$x['id_tambahan'];$q=filter_var($request[$id]??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);
            if ($q===false) throw new InvalidArgumentException('Jumlah tambahan tidak valid.');
            if ($q>0) {$h=(float)$x['harga'];$biayaExtra+=round($q*$h,2);$items[]=[$id,$q,$h];}
        }
        $reward=bwEligible($service)?bwReadyCycle($conn,$uid):null;
        $diskon=$reward?round($biaya*0.25,2):0;
        // Zero-value services must not consume the reward.
        if ($diskon<=0) $reward=null;
        $total=round($biaya+$biayaExtra-$diskon,2);$antar=0;
        if ($total>9999999999.99 || $biaya>9999999999.99 || $biayaExtra>9999999999.99)
            throw new InvalidArgumentException('Nominal pesanan melebihi batas.');
        $status=$walkin?'menunggu_antrean':'menunggu_konfirmasi';
        $s=$conn->prepare('INSERT INTO pesanan (id_user,id_layanan,tanggal_pesanan,berat_kg,jumlah_mesin,harga_satuan,biaya_layanan,biaya_tambahan,biaya_antar_jemput,diskon,total_harga,status_pesanan,catatan)
            VALUES (?,?,NOW(),?,?,?,?,?,?,?,?,?,?)');
        $s->bind_param('iididdddddss',$uid,$serviceId,$kg,$mesin,$harga,$biaya,$biayaExtra,$antar,$diskon,$total,$status,$catatan);$s->execute();$order=(int)$conn->insert_id;
        foreach($items as [$id,$q,$h]) {
            $s=$conn->prepare('INSERT INTO detail_tambahan (id_pesanan,id_tambahan,jumlah,harga_satuan) VALUES (?,?,?,?)');
            $s->bind_param('iiid',$order,$id,$q,$h);$s->execute();
        }
        if ($reward) {
            $cycle=(int)$reward['id_cycle'];
            $s=$conn->prepare("UPDATE loyalty_cycles SET status_siklus='diskon_digunakan',tanggal_selesai=NOW() WHERE id_cycle=?");
            $s->bind_param('i',$cycle);$s->execute();
            // Record the redeemed order separately; qualifying totals stay unchanged.
            $s=$conn->prepare('INSERT INTO loyalty_transactions (id_cycle,id_pesanan,berat_kg) VALUES (?,?,?)');
            $s->bind_param('iid',$cycle,$order,$kg);$s->execute();
        }
        if ($walkin && ($data['metode']??'')==='tunai') {
            $s=$conn->prepare("INSERT INTO pembayaran (id_pesanan,metode_pembayaran,jumlah_bayar,status_pembayaran) VALUES (?,'tunai',?,'menunggu_pembayaran')");
            $s->bind_param('id',$order,$total);$s->execute();
        }
        $judul='Pesanan Tercatat';$isi='Pesanan #'.$order.' berhasil dibuat.'.($diskon>0?' Diskon loyalitas sudah diterapkan.':'');
        $s=$conn->prepare("INSERT INTO notifikasi (id_user,id_pesanan,kategori,judul,pesan) VALUES (?,?,'pesanan',?,?)");
        $s->bind_param('iiss',$uid,$order,$judul,$isi);$s->execute();
        $conn->commit();return $order;
    } catch(Throwable $err) {$conn->rollback();throw $err;}
}
