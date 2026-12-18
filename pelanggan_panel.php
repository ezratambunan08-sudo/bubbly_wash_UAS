<?php
session_start();
if (!isset($_SESSION['id_user']) || ($_SESSION['user_role']??'')!=='pelanggan') {header('Location: index.php');exit;}
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
require_once __DIR__.'/dbconnection.php';
require_once __DIR__.'/bubbly_order.php';
$uid=(int)$_SESSION['id_user'];
$menus=['loyalitas'=>'Loyalty Rewards','updates'=>'Bubbly Updates','profil'=>'Profil Saya'];
$menu=$_GET['menu']??'updates';
if(!isset($menus[$menu]))$menu='updates';
if(empty($_SESSION['csrf_pelanggan_panel']))$_SESSION['csrf_pelanggan_panel']=bin2hex(random_bytes(32));
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function token(){return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf_pelanggan_panel']).'">';}
function statusLabel($v){return ucwords(str_replace('_',' ',(string)$v));}
if($_SERVER['REQUEST_METHOD']==='POST'){
    $active=false;
    try{
        if(!hash_equals($_SESSION['csrf_pelanggan_panel'],(string)($_POST['csrf']??'')))throw new InvalidArgumentException('Permintaan tidak valid.');
        $action=$_POST['aksi']??'';$id=(int)($_POST['id']??0);
        if($action==='baca_pengumuman'){
            $conn->begin_transaction();$active=true;bwLockCustomer($conn,$uid);
            $s=$conn->prepare("SELECT id_pengumuman FROM pengumuman WHERE id_pengumuman=? AND status='diterbitkan' AND tanggal_mulai<=NOW() AND (tanggal_selesai IS NULL OR tanggal_selesai>=NOW())");
            $s->bind_param('i',$id);$s->execute();if(!$s->get_result()->fetch_assoc())throw new InvalidArgumentException('Pengumuman tidak tersedia.');
            $s=$conn->prepare('SELECT id_baca FROM pengumuman_dibaca WHERE id_pengumuman=? AND id_user=?');
            $s->bind_param('ii',$id,$uid);$s->execute();
            if(!$s->get_result()->fetch_assoc()){$s=$conn->prepare('INSERT INTO pengumuman_dibaca (id_pengumuman,id_user) VALUES (?,?)');$s->bind_param('ii',$id,$uid);$s->execute();}
            $conn->commit();$active=false;
        }elseif($action==='baca_notifikasi'){
            $s=$conn->prepare("UPDATE notifikasi SET status_baca='sudah_dibaca',tanggal_dibaca=NOW() WHERE id_notifikasi=? AND id_user=?");
            $s->bind_param('ii',$id,$uid);$s->execute();
        }else throw new InvalidArgumentException('Aksi tidak tersedia.');
    }catch(Throwable $err){if($active)$conn->rollback();error_log($err->getMessage());$_SESSION['pelanggan_panel_error']='Perubahan belum tersimpan.';}
    header('Location: pelanggan_panel.php?menu='.urlencode($menu));exit;
}
$error=$_SESSION['pelanggan_panel_error']??'';unset($_SESSION['pelanggan_panel_error']);
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($menus[$menu]) ?> | Bubbly Wash</title>
<style>
*{box-sizing:border-box;font-family:'Segoe UI',sans-serif}body{margin:0;background:#eff8ff;color:#456780}header{background:white;display:flex;align-items:center;justify-content:space-between;padding:20px 6%;box-shadow:0 3px 15px #dcecf7;gap:13px}.logo{font-size:25px;font-weight:700;color:#37658b}a{color:#397eae;text-decoration:none;font-weight:600}main{max-width:1000px;margin:35px auto;padding:0 20px 40px}h1,h2,h3{color:#37658b}h1{margin-bottom:8px}.nav{display:flex;gap:9px;flex-wrap:wrap;margin:20px 0}.nav a{background:white;border-radius:10px;padding:10px 14px}.nav .current{background:#397eae;color:white}.card{background:white;padding:25px;border-radius:18px;box-shadow:0 5px 20px #dcecf7;margin:18px 0}.muted{color:#728da0;line-height:1.5}.pill{background:#e1f1ff;color:#397eae;border-radius:20px;padding:6px 10px;font-size:13px;font-weight:700;display:inline-block}.success{background:#dff4e7;color:#287047}.bar{height:13px;background:#e7f2fa;border-radius:20px;overflow:hidden;margin:8px 0 18px}.bar span{display:block;background:#7db8df;height:100%;border-radius:20px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:20px;margin:20px 0}.stat{background:#f0f8ff;padding:18px;border-radius:13px}.stat small{display:block;color:#728da0;margin-bottom:8px}.stat strong{font-size:23px;color:#37658b;overflow-wrap:anywhere}button,.btn{background:#579bc5;color:white;font-size:14px;font-weight:700;border:0;border-radius:10px;padding:12px 16px;cursor:pointer;display:inline-block}button:hover,.btn:hover{background:#397eae}.top{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.top h2{margin:0}.preserve{white-space:pre-wrap;overflow-wrap:anywhere}.notice{background:#e7f5ff;color:#397eae;padding:15px;border-radius:12px;margin:15px 0}.err{background:#ffe4e4;color:#af4545}.small{font-size:13px}.line{border-top:1px solid #e6eef5;padding:13px 0}@media(max-width:620px){header{flex-direction:column;align-items:flex-start}main{padding:0 14px 25px}.card{padding:19px}.grid{grid-template-columns:1fr 1fr}.stat strong{font-size:19px}}
</style></head><body>
<header><div class="logo">🫧 Bubbly Wash</div><a href="dashboard_pelanggan.php">← Kembali ke Dashboard</a></header>
<main><h1><?= e($menus[$menu]) ?></h1><nav class="nav"><?php foreach($menus as $key=>$name):?><a class="<?= $key===$menu?'current':'' ?>" href="pelanggan_panel.php?menu=<?= e($key) ?>"><?= e($name) ?></a><?php endforeach;?></nav>
<?php if($error):?><div class="notice err"><?= e($error) ?></div><?php endif;?>
<?php if($menu==='loyalitas'):
$v=bwOverview($conn,$uid);$cycle=$v['cycle'];$n=(int)($cycle['total_transaksi']??0);$kg=(float)($cycle['total_berat_kg']??0);
$s=$conn->prepare('SELECT nomor_siklus,total_transaksi,total_berat_kg,status_siklus,tanggal_mulai,tanggal_selesai FROM loyalty_cycles WHERE id_user=? ORDER BY nomor_siklus DESC');$s->bind_param('i',$uid);$s->execute();$history=$s->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<div class="card"><div class="top"><h2>🎁 Progres Rewards</h2><span class="pill <?= $v['ready']?'success':'' ?>"><?= $v['ready']?'Diskon tersedia':'Kumpulkan transaksi' ?></span></div><p class="muted">Selesaikan dan bayarkan 4 pesanan dengan akumulasi minimal 20 kg untuk mendapatkan diskon 25% biaya layanan Cuci Kering atau Cuci Setrika.</p>
<strong><?= $n ?> / 4 transaksi</strong><div class="bar" role="img" aria-label="Progres transaksi"><span style="width:<?= min(100,$n/4*100) ?>%"></span></div>
<strong><?= e(number_format($kg,2,',','.')) ?> / 20 kg</strong><div class="bar" role="img" aria-label="Progres berat"><span style="width:<?= min(100,$kg/20*100) ?>%"></span></div>
<?php if($v['ready']):?><div class="notice">Selamat! Diskon otomatis digunakan pada pesanan layanan yang memenuhi syarat berikutnya. Tambahan laundry tidak termasuk diskon.</div><a class="btn" href="pesan_laundry.php">Gunakan Diskon</a><?php endif;?></div>
<div class="card"><h2>Riwayat Siklus</h2><?php if(!$history):?><p class="muted">Belum ada pesanan selesai yang memenuhi pencatatan.</p><?php endif;?>
<?php foreach($history as $c):?><div class="line top"><div><strong>Siklus <?= (int)$c['nomor_siklus'] ?></strong><p class="muted small"><?= (int)$c['total_transaksi'] ?> transaksi · <?= e($c['total_berat_kg']) ?> kg</p></div><span class="pill"><?= e(statusLabel($c['status_siklus'])) ?></span></div><?php endforeach;?></div>
<?php elseif($menu==='updates'):
$s=$conn->prepare("SELECT p.id_pengumuman,p.judul,p.isi,p.kategori,p.tanggal_mulai,
    EXISTS(SELECT 1 FROM pengumuman_dibaca d WHERE d.id_pengumuman=p.id_pengumuman AND d.id_user=?) AS dibaca
    FROM pengumuman p WHERE p.status='diterbitkan' AND p.tanggal_mulai<=NOW() AND (p.tanggal_selesai IS NULL OR p.tanggal_selesai>=NOW()) ORDER BY p.tanggal_mulai DESC,p.id_pengumuman DESC");$s->bind_param('i',$uid);$s->execute();$ann=$s->get_result()->fetch_all(MYSQLI_ASSOC);
$s=$conn->prepare('SELECT id_notifikasi,judul,pesan,status_baca,tanggal_dibuat FROM notifikasi WHERE id_user=? ORDER BY id_notifikasi DESC LIMIT 100');$s->bind_param('i',$uid);$s->execute();$not=$s->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<h2>Pengumuman & Promo</h2>
<?php if(!$ann):?><div class="card"><p class="muted">Belum ada pengumuman aktif.</p></div><?php endif;?>
<?php foreach($ann as $a):?><article class="card"><div class="top"><h2><?= e($a['judul']) ?></h2><span class="pill"><?= e(statusLabel($a['kategori'])) ?></span></div><p class="muted small"><?= e($a['tanggal_mulai']) ?></p><p class="preserve"><?= e($a['isi']) ?></p><?php if(!$a['dibaca']):?><form method="post"><?= token() ?><input type="hidden" name="aksi" value="baca_pengumuman"><input type="hidden" name="id" value="<?= (int)$a['id_pengumuman'] ?>"><button> Tandai Sudah Dibaca</button></form><?php else:?><span class="pill success">Sudah dibaca</span><?php endif;?></article><?php endforeach;?>
<h2>Notifikasi Saya</h2><div class="card"><?php if(!$not):?><p class="muted">Belum ada notifikasi.</p><?php endif;?>
<?php foreach($not as $n):?><div class="line"><div class="top"><strong><?= e($n['judul']) ?></strong><span class="pill <?= $n['status_baca']==='sudah_dibaca'?'success':'' ?>"><?= e(statusLabel($n['status_baca'])) ?></span></div><p class="preserve"><?= e($n['pesan']) ?></p><p class="muted small"><?= e($n['tanggal_dibuat']) ?></p><?php if($n['status_baca']!=='sudah_dibaca'):?><form method="post"><?= token() ?><input type="hidden" name="aksi" value="baca_notifikasi"><input type="hidden" name="id" value="<?= (int)$n['id_notifikasi'] ?>"><button>Tandai Sudah Dibaca</button></form><?php endif;?></div><?php endforeach;?></div>
<?php elseif($menu==='profil'):
$s=$conn->prepare("SELECT nama_lengkap,username,email,no_hp,alamat,role,created_at FROM users WHERE id_user=? AND role='pelanggan'");$s->bind_param('i',$uid);$s->execute();$u=$s->get_result()->fetch_assoc();
?>
<div class="card"><h2>👤 <?= e($u['nama_lengkap']??'Pelanggan') ?></h2><div class="grid"><?php foreach(['username'=>'Username','email'=>'Email','no_hp'=>'Nomor HP','alamat'=>'Alamat','role'=>'Role','created_at'=>'Terdaftar sejak'] as $k=>$label):?><div class="stat"><small><?= e($label) ?></small><strong><?= e($u[$k]??'-') ?></strong></div><?php endforeach;?></div><a class="btn" href="logout.php">Logout</a></div>
<?php endif;?>
</main></body></html>
