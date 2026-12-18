<?php
session_start();
if (!isset($_SESSION['id_user']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
    header('Location: index.php'); exit;
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/dbconnection.php';
require_once __DIR__ . '/bubbly_order.php';

$admin = (int) $_SESSION['id_user'];
$menus = ['pesanan'=>'Pesanan Laundry','layanan'=>'Layanan Laundry','pelanggan'=>'Data Pelanggan',
          'loyalitas'=>'Loyalitas','pengumuman'=>'Pengumuman','laporan'=>'Laporan'];
$menu = $_GET['menu'] ?? 'pesanan';
if (!isset($menus[$menu])) $menu = 'pesanan';
if (empty($_SESSION['csrf_admin_panel'])) $_SESSION['csrf_admin_panel'] = bin2hex(random_bytes(32));

function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function uang($v) { return 'Rp' . number_format((float)$v,0,',','.'); }
function labelStatus($v) { return ucwords(str_replace('_',' ',(string)$v)); }
function badge($v) { 
    $class = in_array($v,['berhasil','selesai','siap_diambil','diskon_tersedia','diterbitkan'],true) ? 'good' :
        (in_array($v,['dibatalkan','ditolak','gagal','diarsipkan'],true) ? 'bad' :
        (in_array($v,['dicuci','dikeringkan','disetrika'],true) ? 'progress' : 'pending'));
    return '<span class="badge '.$class.'">'.e(labelStatus($v)).'</span>';
}
function rows($conn,$sql) { return $conn->query($sql)->fetch_all(MYSQLI_ASSOC); }
function optionsStatus($status,$layanan,$payment) {
    $allowed = [
        'menunggu_konfirmasi'=>['menunggu_antrean','dibatalkan'],
        'menunggu_antrean'=>['dicuci','dibatalkan'],
        'dicuci'=>['dikeringkan'],
        'dikeringkan'=>['disetrika','siap_diambil'],
        'disetrika'=>['siap_diambil'],
        'siap_diambil'=>['selesai']
    ][$status] ?? [];
    if (stripos($layanan,'cuci kering') !== false) $allowed = array_diff($allowed,['disetrika']);
    if (stripos($layanan,'cuci setrika') !== false && $status==='dikeringkan')
        $allowed = array_diff($allowed,['siap_diambil']);
    if (in_array($payment,['berhasil','menunggu_verifikasi'],true))
        $allowed = array_diff($allowed,['dibatalkan']); // Refund/verifikasi tidak otomatis dibatalkan.
    if ($payment !== 'berhasil') $allowed = array_diff($allowed,['selesai']);
    return $allowed;
}
function tanggalForm($v,$optional=false) {
    $v = trim((string)$v);
    if ($v === '' && $optional) return null;
    $d = DateTime::createFromFormat('!Y-m-d\TH:i',$v);
    if (!$d || $d->format('Y-m-d\TH:i') !== $v) throw new InvalidArgumentException('Tanggal tidak valid.');
    return $d->format('Y-m-d H:i:s');
}
function hargaValid($v) {
    if (!is_numeric($v) || (float)$v<0 || (float)$v>9999999999.99) throw new InvalidArgumentException('Harga tidak valid.');
    return round((float)$v,2);
}
function token() { return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf_admin_panel']).'">'; }

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $aksi=$_POST['aksi']??''; $aktif=false; $pesan='Perubahan berhasil disimpan.';
    try {
        if (!hash_equals($_SESSION['csrf_admin_panel'],(string)($_POST['csrf']??'')))
            throw new InvalidArgumentException('Permintaan tidak valid. Muat ulang halaman.');

        if ($aksi==='status_pesanan' && $menu==='pesanan') {
            $id=(int)($_POST['id']??0); $baru=$_POST['status']??'';
            $conn->begin_transaction(); $aktif=true;
            $s=$conn->prepare('SELECT id_user FROM pesanan WHERE id_pesanan=?');$s->bind_param('i',$id);$s->execute();
            $owner=$s->get_result()->fetch_assoc();
            if (!$owner) throw new InvalidArgumentException('Pesanan tidak ditemukan.');
            bwLockCustomer($conn,(int)$owner['id_user']);
            $s=$conn->prepare('SELECT p.id_user,p.status_pesanan,l.nama_layanan FROM pesanan p JOIN layanan l ON l.id_layanan=p.id_layanan WHERE p.id_pesanan=? FOR UPDATE');
            $s->bind_param('i',$id); $s->execute(); $p=$s->get_result()->fetch_assoc();
            if (!$p) throw new InvalidArgumentException('Pesanan tidak ditemukan.');
            $s=$conn->prepare('SELECT status_pembayaran FROM pembayaran WHERE id_pesanan=? FOR UPDATE');
            $s->bind_param('i',$id); $s->execute(); $b=$s->get_result()->fetch_assoc();
            $bayar=$b['status_pembayaran']??'';
            if (!in_array($baru,optionsStatus($p['status_pesanan'],$p['nama_layanan'],$bayar),true))
                throw new InvalidArgumentException('Perubahan status tidak diizinkan. Periksa status pembayaran dan proses laundry.');
            $s=$conn->prepare('UPDATE pesanan SET status_pesanan=? WHERE id_pesanan=?');
            $s->bind_param('si',$baru,$id); $s->execute();
            $uid=(int)$p['id_user'];
            if ($baru==='selesai') bwSyncLoyalty($conn,$uid);
            if ($baru==='dibatalkan') bwRestoreReward($conn,$uid,$id); $judul='Status Pesanan Diperbarui';
            $isi='Status pesanan #'.$id.' berubah menjadi '.labelStatus($baru).'.';
            $s=$conn->prepare("INSERT INTO notifikasi (id_user,id_pesanan,kategori,judul,pesan) VALUES (?,?,'pesanan',?,?)");
            $s->bind_param('iiss',$uid,$id,$judul,$isi); $s->execute();
            $conn->commit(); $aktif=false;
            $pesan='Status pesanan berhasil diperbarui.';

        } elseif ($aksi==='layanan' && $menu==='layanan') {
            $id=(int)($_POST['id']??0); $harga=hargaValid($_POST['harga']??'');
            $deskripsi=trim((string)($_POST['deskripsi']??''));
            $durasi=($_POST['durasi_jam']??'')==='' ? null : filter_var($_POST['durasi_jam'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>8760]]);
            if ($durasi===false) throw new InvalidArgumentException('Durasi harus berupa angka jam yang valid.');
            $on=isset($_POST['aktif'])?1:0;
            $s=$conn->prepare('UPDATE layanan SET harga=?, deskripsi=?, durasi_jam=?, aktif=? WHERE id_layanan=?');
            $s->bind_param('dsiii',$harga,$deskripsi,$durasi,$on,$id); $s->execute();
            $pesan='Tarif dan informasi layanan diperbarui.';

        } elseif ($aksi==='tambahan' && $menu==='layanan') {
            $id=(int)($_POST['id']??0); $harga=hargaValid($_POST['harga']??''); $on=isset($_POST['aktif'])?1:0;
            $s=$conn->prepare('UPDATE tambahan SET harga=?,aktif=? WHERE id_tambahan=?');
            $s->bind_param('dii',$harga,$on,$id); $s->execute();

        } elseif ($aksi==='pengumuman_simpan' && $menu==='pengumuman') {
            $id=(int)($_POST['id']??0);
            $judul=trim((string)($_POST['judul']??''));
            $isi=trim((string)($_POST['isi']??''));
            $kategori=$_POST['kategori']??'';
            $status=$_POST['status']??'';
            $mulai=tanggalForm($_POST['tanggal_mulai']??'');
            $selesai=tanggalForm($_POST['tanggal_selesai']??'',true);
            if ($judul==='' || strlen($judul)>150 || $isi==='' || strlen($isi)>15000)
                throw new InvalidArgumentException('Judul (maksimal 150 byte) dan isi wajib diisi.');
            if (!in_array($kategori,['promo','loyalitas','informasi','layanan'],true) ||
                !in_array($status,['draft','diterbitkan','diarsipkan'],true))
                throw new InvalidArgumentException('Kategori atau status tidak valid.');
            if ($selesai!==null && $selesai<$mulai) throw new InvalidArgumentException('Tanggal selesai tidak boleh sebelum mulai.');
            if ($id>0) {
                $s=$conn->prepare('UPDATE pengumuman SET judul=?,isi=?,kategori=?,tanggal_mulai=?,tanggal_selesai=?,status=? WHERE id_pengumuman=?');
                $s->bind_param('ssssssi',$judul,$isi,$kategori,$mulai,$selesai,$status,$id); $s->execute();
            } else {
                $s=$conn->prepare('INSERT INTO pengumuman (judul,isi,kategori,tanggal_mulai,tanggal_selesai,status,dibuat_oleh) VALUES (?,?,?,?,?,?,?)');
                $s->bind_param('ssssssi',$judul,$isi,$kategori,$mulai,$selesai,$status,$admin); $s->execute();
            }
            $pesan='Pengumuman berhasil disimpan.';
        } elseif ($aksi==='pengumuman_arsip' && $menu==='pengumuman') {
            $id=(int)($_POST['id']??0);
            $s=$conn->prepare("UPDATE pengumuman SET status='diarsipkan' WHERE id_pengumuman=?");
            $s->bind_param('i',$id); $s->execute();
            $pesan='Pengumuman diarsipkan.';
        } else throw new InvalidArgumentException('Aksi tidak valid.');

        $_SESSION['panel_flash']=['ok'=>true,'pesan'=>$pesan];
    } catch(Throwable $err) {
        if ($aktif) $conn->rollback();
        error_log('Admin panel: '.$err->getMessage());
        $_SESSION['panel_flash']=['ok'=>false,'pesan'=>$err instanceof InvalidArgumentException ? $err->getMessage() : 'Gagal menyimpan perubahan. Coba periksa koneksi dan data.'];
    }
    header('Location: admin_panel.php?menu='.urlencode($menu)); exit;
}

$flash=$_SESSION['panel_flash']??null; unset($_SESSION['panel_flash']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($menus[$menu]) ?> | Bubbly Wash</title>
<style>
*{box-sizing:border-box;font-family:'Segoe UI',sans-serif}body{margin:0;background:#eff8ff;color:#456780}header{background:white;padding:18px 5%;display:flex;justify-content:space-between;align-items:center;gap:15px;box-shadow:0 3px 15px #dcecf7}.logo{font-size:24px;font-weight:700;color:#37658b}a{color:#397eae;text-decoration:none;font-weight:600}main{max-width:1240px;margin:30px auto;padding:0 22px 40px}h1,h2,h3{color:#37658b}h1{margin-bottom:8px}h2{font-size:21px;margin:0 0 17px}.intro{color:#728da0;line-height:1.5;margin-top:0}.nav{display:flex;gap:8px;flex-wrap:wrap;margin:24px 0}.nav a{background:white;padding:10px 14px;border-radius:11px;font-size:14px}.nav a.current{background:#397eae;color:white}.card{background:white;border-radius:18px;padding:23px;margin-bottom:18px;box-shadow:0 5px 20px #dcecf7}.top{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.top h2{margin:0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:16px;margin:20px 0}.field small,.stat small{display:block;color:#728da0;margin-bottom:6px}.field strong{overflow-wrap:anywhere}.stat{padding:18px;background:#f1f9ff;border-radius:14px}.stat strong{font-size:25px;color:#37658b}.badge{padding:6px 10px;border-radius:16px;font-size:12px;font-weight:700;display:inline-block}.good{background:#dcf3e5;color:#287047}.bad{background:#ffe4e4;color:#af4545}.pending{background:#fff3d9;color:#916919}.progress{background:#e1f1ff;color:#397eae}.formrow{display:flex;gap:12px;flex-wrap:wrap;align-items:end;margin-top:15px}.formrow>div{flex:1;min-width:165px}label{font-weight:600;display:block;margin:8px 0;color:#456780}input,select,textarea{width:100%;border:1px solid #d6e5f0;border-radius:10px;background:#f8fbff;padding:10px;color:#456780;font-size:15px}textarea{resize:vertical}input[type=checkbox]{width:auto;accent-color:#397eae}button,.btn{background:#589bd0;color:white;padding:11px 17px;border:0;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;display:inline-block}button:hover,.btn:hover{background:#397eae}.btn.secondary{background:#e1f1ff;color:#397eae}.btn.archive{background:#ffe4e4;color:#af4545}.notice{padding:15px;border-radius:12px;background:#e3f2ff;margin-bottom:20px;color:#397eae}.flash{padding:14px 16px;border-radius:12px;margin-bottom:18px}.scroll{overflow:auto}table{border-collapse:collapse;width:100%;min-width:580px;text-align:left}th,td{padding:13px;border-bottom:1px solid #e9f0f5;vertical-align:top}th{color:#37658b;background:#f0f8ff;font-size:13px}td{font-size:14px}.muted{color:#728da0;font-size:14px;line-height:1.5}.preserve{white-space:pre-wrap;overflow-wrap:anywhere}.inline-form{display:inline-flex;align-items:center;gap:8px}.empty{padding:25px;text-align:center;color:#728da0}@media(max-width:650px){header{flex-direction:column;align-items:flex-start}main{padding:0 14px 30px}.card{padding:17px}.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.stat strong{font-size:18px}.nav{gap:6px}}
</style>
</head>
<body>
<header><div class="logo">🫧 Bubbly Wash</div><a href="dashboard.php">← Dashboard Admin</a></header>
<main>
<h1><?= e($menus[$menu]) ?></h1>
<nav class="nav">
<?php foreach($menus as $key=>$title): ?>
<a class="<?= $key===$menu?'current':'' ?>" href="admin_panel.php?menu=<?= e($key) ?>"><?= e($title) ?></a>
<?php endforeach; ?>
<a href="admin_pembayaran.php">Pembayaran</a>
<a href="admin_walkin.php">Walk-in</a>
</nav>
<?php if ($flash): ?><div role="status" class="flash <?= $flash['ok']?'good':'bad' ?>"><?= e($flash['pesan']) ?></div><?php endif; ?>

<?php if($menu==='pesanan'):
$list=rows($conn,"SELECT p.*, u.nama_lengkap, l.nama_layanan, b.status_pembayaran FROM pesanan p JOIN users u ON u.id_user=p.id_user JOIN layanan l ON l.id_layanan=p.id_layanan LEFT JOIN pembayaran b ON b.id_pesanan=p.id_pesanan ORDER BY p.id_pesanan DESC");
?>
<p class="intro">Konfirmasi pesanan dan perbarui tahap pengerjaan. Pesanan hanya dapat diselesaikan setelah pembayaran berhasil.</p><p><a class="btn" href="admin_walkin.php">+ Pesanan Walk-in</a></p>
<?php if(!$list): ?><div class="card empty">Belum ada pesanan.</div><?php endif; ?>
<?php foreach($list as $p): $pilihan=optionsStatus($p['status_pesanan'],$p['nama_layanan'],$p['status_pembayaran']??''); ?>
<article class="card"><div class="top"><h2>Pesanan #<?= (int)$p['id_pesanan'] ?></h2><?= badge($p['status_pesanan']) ?></div>
<div class="grid">
<div class="field"><small>Pelanggan</small><strong><?= e($p['nama_lengkap']) ?></strong></div>
<div class="field"><small>Layanan</small><strong><?= e($p['nama_layanan']) ?></strong></div>
<div class="field"><small>Berat cucian</small><strong><?= e($p['berat_kg']) ?> kg</strong></div>
<div class="field"><small>Total</small><strong><?= uang($p['total_harga']) ?></strong></div>
<div class="field"><small>Pembayaran</small><?= badge($p['status_pembayaran']??'belum_ada_pembayaran') ?></div>
<div class="field"><small>Tanggal</small><strong><?= e($p['tanggal_pesanan']) ?></strong></div></div>
<?php if(!empty($p['catatan'])): ?><p class="muted preserve">Catatan: <?= e($p['catatan']) ?></p><?php endif; ?>
<?php if($pilihan): ?>
<form method="post" class="formrow"><?= token() ?><input type="hidden" name="aksi" value="status_pesanan"><input type="hidden" name="id" value="<?= (int)$p['id_pesanan'] ?>">
<div><label>Status berikutnya</label><select name="status" required><?php foreach($pilihan as $v): ?><option value="<?= e($v) ?>"><?= e(labelStatus($v)) ?></option><?php endforeach; ?></select></div>
<button type="submit" onclick="return confirm('Perbarui status pesanan ini?')">Update Status</button>
</form>
<?php elseif($p['status_pesanan']==='siap_diambil'): ?><p class="notice">Konfirmasi pembayaran sebelum menyelesaikan pesanan.</p><?php endif; ?>
</article><?php endforeach; ?>

<?php elseif($menu==='layanan'):
$list=rows($conn,'SELECT * FROM layanan ORDER BY id_layanan');
$extra=rows($conn,'SELECT * FROM tambahan ORDER BY id_tambahan');
?>
<p class="intro">Ubah tarif, deskripsi, durasi, dan ketersediaan layanan. Tarif lama pada pesanan yang sudah dibuat tidak diubah.</p>
<?php foreach($list as $l): ?>
<article class="card"><div class="top"><h2><?= e($l['nama_layanan']) ?></h2><span class="badge <?= $l['aktif']?'good':'bad' ?>"><?= $l['aktif']?'Aktif':'Nonaktif' ?></span></div>
<p class="muted">Satuan: <?= e($l['satuan']) ?><?= $l['satuan']==='mesin'?' · Kapasitas '.e($l['kapasitas_kg']).' kg/mesin':'' ?> · <?= $l['boleh_diskon']?'Memenuhi kriteria diskon':'Tidak menggunakan diskon' ?></p>
<form method="post"><?= token() ?><input type="hidden" name="aksi" value="layanan"><input type="hidden" name="id" value="<?= (int)$l['id_layanan'] ?>">
<div class="formrow"><div><label>Harga (Rp)</label><input name="harga" type="number" min="0" max="9999999999.99" step="0.01" value="<?= e($l['harga']) ?>" required></div>
<div><label>Durasi (jam, opsional)</label><input name="durasi_jam" type="number" min="1" max="8760" value="<?= e($l['durasi_jam']) ?>"></div></div>
<label>Deskripsi</label><textarea name="deskripsi" rows="2"><?= e($l['deskripsi']) ?></textarea>
<div class="formrow"><label><input type="checkbox" name="aktif" <?= $l['aktif']?'checked':'' ?>> Layanan aktif</label><button>Simpan Perubahan</button></div></form></article>
<?php endforeach; ?>
<h2>Tambahan Laundry</h2>
<?php foreach($extra as $t): ?>
<article class="card"><h2><?= e($t['nama_tambahan']) ?></h2><form method="post" class="formrow"><?= token() ?><input type="hidden" name="aksi" value="tambahan"><input type="hidden" name="id" value="<?= (int)$t['id_tambahan'] ?>">
<div><label>Harga per <?= e($t['satuan']) ?> (Rp)</label><input type="number" name="harga" min="0" max="9999999999.99" step="0.01" required value="<?= e($t['harga']) ?>"></div>
<label><input type="checkbox" name="aktif" <?= $t['aktif']?'checked':'' ?>> Aktif</label><button>Simpan</button></form></article>
<?php endforeach; ?>

<?php elseif($menu==='pelanggan'):
$list=rows($conn,"SELECT u.id_user,u.nama_lengkap,u.username,u.email,u.no_hp,u.alamat,COUNT(p.id_pesanan) AS jumlah_pesanan,
    COALESCE(SUM(CASE WHEN b.status_pembayaran='berhasil' THEN b.jumlah_bayar ELSE 0 END),0) AS total_bayar
    FROM users u LEFT JOIN pesanan p ON p.id_user=u.id_user LEFT JOIN pembayaran b ON b.id_pesanan=p.id_pesanan
    WHERE u.role='pelanggan' GROUP BY u.id_user,u.nama_lengkap,u.username,u.email,u.no_hp,u.alamat ORDER BY u.id_user DESC");
?>
<p class="intro">Daftar pelanggan terdaftar beserta jumlah pesanan dan total pembayaran terverifikasi.</p>
<div class="card"><div class="stat"><small>Pelanggan terdaftar</small><strong><?= count($list) ?></strong></div><div class="scroll"><table><thead><tr><th>ID</th><th>Nama / Username</th><th>Kontak</th><th>Alamat</th><th>Pesanan</th><th>Total terverifikasi</th></tr></thead><tbody>
<?php foreach($list as $u): ?><tr><td><?= (int)$u['id_user'] ?></td><td><strong><?= e($u['nama_lengkap']) ?></strong><br><?= e($u['username']) ?></td><td><?= e($u['email']) ?><br><?= e($u['no_hp']) ?></td><td><?= e($u['alamat']??'-') ?></td><td><?= (int)$u['jumlah_pesanan'] ?></td><td><?= uang($u['total_bayar']) ?></td></tr><?php endforeach; ?>
<?php if(!$list): ?><tr><td colspan="6">Belum ada pelanggan.</td></tr><?php endif; ?></tbody></table></div></div>

<?php elseif($menu==='loyalitas'):
$cycles=rows($conn,'SELECT c.*,u.nama_lengkap FROM loyalty_cycles c JOIN users u ON u.id_user=c.id_user ORDER BY c.id_cycle DESC');
$history=rows($conn,'SELECT t.*,p.diskon,c.nomor_siklus,u.nama_lengkap FROM loyalty_transactions t JOIN loyalty_cycles c ON c.id_cycle=t.id_cycle JOIN users u ON u.id_user=c.id_user JOIN pesanan p ON p.id_pesanan=t.id_pesanan ORDER BY t.id_loyalty_transaction DESC');
?>
<p class="intro">Pantau siklus loyalitas dan transaksi yang tercatat pada database.</p>
<div class="notice">Ketentuan: 4 transaksi dan minimal 20 kg, diskon 25% untuk transaksi berikutnya yang memenuhi syarat Cuci Kering atau Cuci Setrika. Pencatatan berjalan otomatis saat pesanan berstatus selesai dan sudah dibayar. Diskon otomatis pada biaya layanan yang memenuhi syarat.</div>
<div class="card"><h2>Siklus Loyalitas</h2><div class="scroll"><table><thead><tr><th>Pelanggan</th><th>Siklus</th><th>Transaksi</th><th>Berat</th><th>Status</th><th>Mulai</th></tr></thead><tbody>
<?php foreach($cycles as $c): ?><tr><td><?= e($c['nama_lengkap']) ?></td><td><?= (int)$c['nomor_siklus'] ?></td><td><?= (int)$c['total_transaksi'] ?> / 4</td><td><?= e($c['total_berat_kg']) ?> / 20 kg</td><td><?= badge($c['status_siklus']) ?></td><td><?= e($c['tanggal_mulai']) ?></td></tr><?php endforeach; ?>
<?php if(!$cycles): ?><tr><td colspan="6">Belum ada siklus yang tercatat.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="card"><h2>Riwayat Transaksi Loyalitas</h2><div class="scroll"><table><thead><tr><th>Pelanggan</th><th>Siklus</th><th>Pesanan</th><th>Berat</th><th>Tanggal</th></tr></thead><tbody>
<?php foreach($history as $t): ?><tr><td><?= e($t['nama_lengkap']) ?></td><td><?= (int)$t['nomor_siklus'] ?></td><td>#<?= (int)$t['id_pesanan'] ?><?= (float)$t['diskon']>0?' (Diskon digunakan)':'' ?></td><td><?= e($t['berat_kg']) ?> kg</td><td><?= e($t['tanggal_transaksi']) ?></td></tr><?php endforeach; ?>
<?php if(!$history): ?><tr><td colspan="5">Belum ada transaksi loyalitas.</td></tr><?php endif; ?></tbody></table></div></div>

<?php elseif($menu==='pengumuman'):
$edit=null;
if (isset($_GET['edit'])) {$id=(int)$_GET['edit'];$s=$conn->prepare('SELECT * FROM pengumuman WHERE id_pengumuman=?');$s->bind_param('i',$id);$s->execute();$edit=$s->get_result()->fetch_assoc();}
$list=rows($conn,'SELECT p.*,u.nama_lengkap, (SELECT COUNT(*) FROM pengumuman_dibaca d WHERE d.id_pengumuman=p.id_pengumuman) AS jumlah_dibaca FROM pengumuman p JOIN users u ON u.id_user=p.dibuat_oleh ORDER BY p.id_pengumuman DESC');
?>
<p class="intro">Buat, jadwalkan, edit, dan arsipkan pengumuman. Pengumuman terbit yang berada dalam jadwal akan tampil di Bubbly Updates pelanggan.</p>
<div class="card"><h2><?= $edit?'Edit Pengumuman':'Buat Pengumuman Baru' ?></h2>
<form method="post"><?= token() ?><input type="hidden" name="aksi" value="pengumuman_simpan"><input type="hidden" name="id" value="<?= (int)($edit['id_pengumuman']??0) ?>">
<label>Judul</label><input name="judul" required maxlength="150" value="<?= e($edit['judul']??'') ?>">
<label>Isi pengumuman</label><textarea name="isi" rows="5" required><?= e($edit['isi']??'') ?></textarea>
<div class="formrow"><div><label>Kategori</label><select name="kategori"><?php foreach(['promo','loyalitas','informasi','layanan'] as $v): ?><option value="<?= e($v) ?>" <?= ($edit['kategori']??'informasi')===$v?'selected':'' ?>><?= e(labelStatus($v)) ?></option><?php endforeach; ?></select></div>
<div><label>Status</label><select name="status"><?php foreach(['draft','diterbitkan','diarsipkan'] as $v): ?><option value="<?= e($v) ?>" <?= ($edit['status']??'draft')===$v?'selected':'' ?>><?= e(labelStatus($v)) ?></option><?php endforeach; ?></select></div></div>
<div class="formrow"><div><label>Tanggal mulai</label><input type="datetime-local" name="tanggal_mulai" required value="<?= e(isset($edit['tanggal_mulai'])?str_replace(' ','T',substr($edit['tanggal_mulai'],0,16)):date('Y-m-d\TH:i')) ?>"></div>
<div><label>Tanggal selesai (opsional)</label><input type="datetime-local" name="tanggal_selesai" value="<?= e(!empty($edit['tanggal_selesai'])?str_replace(' ','T',substr($edit['tanggal_selesai'],0,16)):'') ?>"></div></div>
<div class="formrow"><button>Simpan Pengumuman</button><?php if($edit): ?><a class="btn secondary" href="admin_panel.php?menu=pengumuman">Batal Edit</a><?php endif; ?></div>
</form></div>
<h2>Daftar Pengumuman</h2>
<?php if(!$list): ?><div class="card empty">Belum ada pengumuman.</div><?php endif; ?>
<?php foreach($list as $p): ?><article class="card"><div class="top"><h2><?= e($p['judul']) ?></h2><?= badge($p['status']) ?></div>
<p class="muted"><?= e(labelStatus($p['kategori'])) ?> · <?= e($p['tanggal_mulai']) ?><?= !empty($p['tanggal_selesai'])?' sampai '.e($p['tanggal_selesai']):'' ?> · <?= (int)$p['jumlah_dibaca'] ?> dibaca</p>
<p class="preserve"><?= e($p['isi']) ?></p>
<div class="formrow"><a class="btn secondary" href="admin_panel.php?menu=pengumuman&amp;edit=<?= (int)$p['id_pengumuman'] ?>">Edit</a>
<?php if($p['status']!=='diarsipkan'): ?><form method="post" class="inline-form"><?= token() ?><input type="hidden" name="aksi" value="pengumuman_arsip"><input type="hidden" name="id" value="<?= (int)$p['id_pengumuman'] ?>"><button class="btn archive" onclick="return confirm('Arsipkan pengumuman ini?')">Arsipkan</button></form><?php endif; ?></div></article><?php endforeach; ?>

<?php elseif($menu==='laporan'):
$summary=rows($conn,"SELECT COUNT(*) AS jumlah,COALESCE(SUM(berat_kg),0) AS berat,
    COALESCE(SUM(CASE WHEN status_pesanan='selesai' THEN 1 ELSE 0 END),0) AS selesai,
    COALESCE(SUM(CASE WHEN status_pesanan='dibatalkan' THEN 1 ELSE 0 END),0) AS batal FROM pesanan")[0];
$payment=rows($conn,"SELECT COALESCE(SUM(CASE WHEN status_pembayaran='berhasil' THEN jumlah_bayar ELSE 0 END),0) AS pendapatan,
    COALESCE(SUM(CASE WHEN status_pembayaran='berhasil' THEN 1 ELSE 0 END),0) AS lunas,
    COALESCE(SUM(CASE WHEN status_pembayaran IN ('menunggu_pembayaran','menunggu_verifikasi') THEN 1 ELSE 0 END),0) AS belum FROM pembayaran")[0];
$daily=rows($conn,"SELECT DATE(tanggal_konfirmasi) AS hari,COUNT(*) AS transaksi,SUM(jumlah_bayar) AS total FROM pembayaran WHERE status_pembayaran='berhasil' AND tanggal_konfirmasi IS NOT NULL GROUP BY DATE(tanggal_konfirmasi) ORDER BY hari DESC");
?>
<p class="intro">Ringkasan transaksi sepanjang waktu. Penerimaan dihitung hanya dari pembayaran yang telah dikonfirmasi, bukan seluruh pesanan atau keuntungan bersih.</p>
<div class="card"><div class="grid">
<div class="stat"><small>Total Pesanan</small><strong><?= (int)$summary['jumlah'] ?></strong></div>
<div class="stat"><small>Pesanan Selesai</small><strong><?= (int)$summary['selesai'] ?></strong></div>
<div class="stat"><small>Pesanan Dibatalkan</small><strong><?= (int)$summary['batal'] ?></strong></div>
<div class="stat"><small>Berat Pesanan (termasuk batal)</small><strong><?= e($summary['berat']) ?> kg</strong></div>
<div class="stat"><small>Pembayaran Terverifikasi</small><strong><?= (int)$payment['lunas'] ?></strong></div>
<div class="stat"><small>Pembayaran Tertunda</small><strong><?= (int)$payment['belum'] ?></strong></div>
<div class="stat"><small>Total Penerimaan Terverifikasi</small><strong><?= uang($payment['pendapatan']) ?></strong></div>
</div></div>
<div class="card"><h2>Penerimaan Harian (Tanggal Konfirmasi)</h2><div class="scroll"><table><thead><tr><th>Tanggal</th><th>Transaksi</th><th>Nominal</th></tr></thead><tbody>
<?php foreach($daily as $r): ?><tr><td><?= e($r['hari']) ?></td><td><?= (int)$r['transaksi'] ?></td><td><?= uang($r['total']) ?></td></tr><?php endforeach; ?>
<?php if(!$daily): ?><tr><td colspan="3">Belum ada pembayaran terverifikasi.</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; ?>
</main></body></html>
