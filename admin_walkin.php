<?php
session_start();
if(!isset($_SESSION['id_user'])||($_SESSION['user_role']??'')!=='admin'){header('Location: index.php');exit;}
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
require_once __DIR__.'/dbconnection.php';
require_once __DIR__.'/bubbly_order.php';
if(empty($_SESSION['csrf_walkin']))$_SESSION['csrf_walkin']=bin2hex(random_bytes(32));
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        if(!hash_equals($_SESSION['csrf_walkin'],(string)($_POST['csrf']??'')))throw new InvalidArgumentException('Permintaan tidak valid.');
        $uid=(int)($_POST['id_user']??0);
        $order=bwCreateOrder($conn,$uid,$_POST,true);
        $_SESSION['panel_flash']=['ok'=>true,'pesan'=>'Pesanan walk-in #'.$order.' berhasil dibuat.'];
        header('Location: admin_panel.php?menu=pesanan');exit;
    }catch(Throwable $err){error_log($err->getMessage());$error=$err instanceof InvalidArgumentException?$err->getMessage():'Pesanan gagal dibuat. Silakan coba kembali.';}
}
$users=$conn->query("SELECT id_user,nama_lengkap,username FROM users WHERE role='pelanggan' ORDER BY nama_lengkap")->fetch_all(MYSQLI_ASSOC);
$services=$conn->query('SELECT * FROM layanan WHERE aktif=1 ORDER BY id_layanan')->fetch_all(MYSQLI_ASSOC);
$extras=$conn->query('SELECT * FROM tambahan WHERE aktif=1 ORDER BY id_tambahan')->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Pesanan Walk-in | Bubbly Wash</title>
<style>
*{box-sizing:border-box;font-family:'Segoe UI',sans-serif}body{margin:0;background:#eff8ff;color:#456780}header{display:flex;justify-content:space-between;align-items:center;gap:10px;background:white;padding:20px 6%;box-shadow:0 3px 15px #dcecf7}.logo{font-weight:700;font-size:24px;color:#37658b}header a{color:#397eae;text-decoration:none;font-weight:600}main{max-width:900px;margin:35px auto;padding:0 20px 35px}h1,h2{color:#37658b}.card{background:white;border-radius:18px;padding:24px;margin:18px 0;box-shadow:0 5px 20px #dcecf7}label{display:block;font-weight:600;margin:15px 0 6px}input,select,textarea{width:100%;border:1px solid #d6e5f0;border-radius:10px;background:#f8fbff;color:#456780;font-size:15px;padding:11px}button{width:100%;background:#579bc5;color:white;border:0;border-radius:10px;padding:14px;font-weight:700;font-size:16px;cursor:pointer}.muted{color:#728da0;line-height:1.5}.addon{display:grid;grid-template-columns:1fr 100px;gap:15px;align-items:center;margin:15px 0}.err{background:#ffe4e4;color:#af4545;border-radius:12px;padding:15px}.total{font-size:23px;font-weight:700;color:#37658b;background:#e1f1ff;padding:15px;border-radius:12px}
</style></head><body>
<header><div class="logo">🫧 Bubbly Wash</div><a href="dashboard.php">← Dashboard Admin</a></header>
<main><h1>Pesanan Walk-in 🧾</h1><p class="muted">Pilih akun pelanggan terdaftar. Untuk pelanggan baru, buat akun melalui registrasi pelanggan terlebih dahulu. Pesanan langsung masuk antrean.</p>
<?php if($error):?><p class="err"><?=e($error)?></p><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_walkin'])?>">
<div class="card"><h2>Data Pelanggan</h2><label>Pelanggan</label><select name="id_user" required><option value="">Pilih pelanggan</option><?php foreach($users as $u):?><option value="<?=(int)$u['id_user']?>"><?=e($u['nama_lengkap'])?> (<?=e($u['username'])?>)</option><?php endforeach;?></select></div>
<div class="card"><h2>Layanan Laundry</h2><label>Jenis layanan</label><select name="id_layanan" id="layanan" required><option value="">Pilih layanan</option><?php foreach($services as $l):?><option value="<?=(int)$l['id_layanan']?>" data-harga="<?=e($l['harga'])?>" data-satuan="<?=e($l['satuan'])?>" data-kap="<?=e($l['kapasitas_kg'])?>"><?=e($l['nama_layanan'])?> - Rp<?=number_format((float)$l['harga'],0,',','.')?>/<?=e($l['satuan'])?><?= $l['satuan']==='mesin'?' (maks. '.e($l['kapasitas_kg']).' kg/mesin)':'' ?></option><?php endforeach;?></select>
<label>Berat (kg)</label><input type="number" id="berat" name="berat_kg" min="0.1" max="9999.99" step="0.01" placeholder="Contoh: 5" required>
<label>Catatan</label><textarea name="catatan" rows="3" maxlength="5000"></textarea></div>
<div class="card"><h2>Tambahan Laundry</h2><?php foreach($extras as $x):?><div class="addon"><span><strong><?=e($x['nama_tambahan'])?></strong><br><small>Rp<?=number_format((float)$x['harga'],0,',','.')?>/<?=e($x['satuan'])?></small></span><input class="qty" type="number" name="tambahan[<?=(int)$x['id_tambahan']?>]" data-harga="<?=e($x['harga'])?>" min="0" max="10000" value="0" required></div><?php endforeach;?></div>
<div class="card"><h2>Pembayaran</h2><label>Rencana pembayaran</label><select name="metode"><option value="">Belum ditentukan</option><option value="tunai">Tunai (menunggu diterima)</option></select><p class="muted">Konfirmasi tunai nanti melalui menu Pembayaran setelah uang diterima. Diskon loyalitas yang tersedia dihitung otomatis oleh server.</p><p class="total">Estimasi sebelum diskon: <span id="total">Rp0</span></p><button>Buat Pesanan Walk-in</button></div></form></main>
<script>
const s=document.querySelector('#layanan'),w=document.querySelector('#berat'),qty=[...document.querySelectorAll('.qty')];
function calc(){const o=s.selectedOptions[0],kg=Number(w.value)||0,price=Number(o?.dataset.harga)||0,cap=Number(o?.dataset.kap)||0;const base=o?.dataset.satuan==='mesin'?(cap>0?Math.ceil(kg/cap)*price:0):kg*price;const extra=qty.reduce((sum,x)=>sum+(Number(x.value)||0)*(Number(x.dataset.harga)||0),0);document.querySelector('#total').textContent='Rp'+Math.round(base+extra).toLocaleString('id-ID');}
w.addEventListener('input',()=>{qty.forEach(x=>x.value=Math.min(10000,Math.ceil(Number(w.value)||0)));calc();});s.addEventListener('change',calc);qty.forEach(x=>x.addEventListener('input',calc));calc();
</script></body></html>
