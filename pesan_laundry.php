<?php
session_start();
if (!isset($_SESSION['id_user']) || ($_SESSION['user_role'] ?? '') !== 'pelanggan') { header('Location: index.php'); exit; }
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/dbconnection.php';
require_once __DIR__ . '/bubbly_order.php';
$uid=(int)$_SESSION['id_user'];
$nama=htmlspecialchars($_SESSION['nama_lengkap']??'Pelanggan',ENT_QUOTES,'UTF-8');
$pesan='';$error='';
if (empty($_SESSION['csrf_pesan'])) $_SESSION['csrf_pesan']=bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!hash_equals($_SESSION['csrf_pesan'],(string)($_POST['csrf']??''))) throw new InvalidArgumentException('Permintaan tidak valid.');
        bwCreateOrder($conn,$uid,$_POST);
        // PRG: refreshing Pesanan Saya does not duplicate the order.
        header('Location: pesanan_saya.php');exit;
    } catch(Throwable $err) {
        error_log('Pemesanan: '.$err->getMessage());
        $error=$err instanceof InvalidArgumentException?$err->getMessage():'Pesanan gagal dibuat. Silakan coba lagi.';
    }
}
$layanan=$conn->query('SELECT * FROM layanan WHERE aktif=1 ORDER BY id_layanan')->fetch_all(MYSQLI_ASSOC);
$tambahan=$conn->query('SELECT * FROM tambahan WHERE aktif=1 ORDER BY id_tambahan')->fetch_all(MYSQLI_ASSOC);
$reward=bwOverview($conn,$uid);
?>


<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Pesan Laundry | Bubbly Wash</title>

<style>
* {
    box-sizing: border-box;
    font-family: 'Segoe UI', sans-serif;
}

body {
    margin: 0;
    background: #eff8ff;
    color: #456780;
}

header {
    background: white;
    padding: 18px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 15px #dcecf7;
}

.logo {
    font-size: 24px;
    font-weight: bold;
    color: #37658b;
}

.back {
    color: #579bc5;
    text-decoration: none;
    font-weight: bold;
}

main {
    max-width: 850px;
    margin: 35px auto;
    padding: 0 20px;
}

.heading {
    margin-bottom: 25px;
}

.heading h1 {
    color: #37658b;
}

.form-card {
    background: white;
    padding: 30px;
    border-radius: 20px;
    box-shadow: 0 5px 25px #dcecf7;
    margin-bottom: 22px;
}

.form-card h2 {
    color: #477da3;
    margin-top: 0;
}

label {
    display: block;
    margin: 18px 0 8px;
    font-weight: 600;
}

input, select, textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #d8e7f1;
    border-radius: 10px;
    background: #fafdff;
    font-size: 15px;
    color: #456780;
}

.addon {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #edf3f7;
}

.addon input {
    width: 90px;
}

.total {
    background: #e6f4ff;
    padding: 22px;
    border-radius: 15px;
    margin-top: 20px;
}

.total h2 {
    color: #37658b;
}

button {
    width: 100%;
    padding: 16px;
    background: #76b6df;
    color: white;
    border: none;
    border-radius: 12px;
    font-size: 17px;
    font-weight: bold;
    cursor: pointer;
    margin-top: 20px;
}

button:hover {
    background: #579bc5;
}

.notice {
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
    background: #e2f5e8;
    color: #31794a;
}

.error {
    background: #ffe7e7;
    color: #a33b3b;
}

small {
    color: #8197a8;
}

footer {
    text-align: center;
    padding: 25px;
    color: #91a7b9;
}
</style>
</head>

<body>

<header>
    <div class="logo">🫧 Bubbly Wash</div>
    <a href="dashboard_pelanggan.php" class="back">← Kembali</a>
</header>

<main>

<div class="heading">
    <h1>Pesan Laundry 🧺</h1>
    <p>Halo <?= $nama ?>! Yuk, buat cucianmu kembali fresh.</p>
</div>

<?php if ($pesan): ?>
<div class="notice">
    <?= htmlspecialchars($pesan) ?>
    <br><br>
    <a href="dashboard_pelanggan.php">Kembali ke dashboard</a>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div class="notice error">
    <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<?php if ($reward['ready']): ?><div class="notice">🎁 Diskon 25% siap digunakan untuk biaya layanan Cuci Kering atau Cuci Setrika. Diskon diterapkan otomatis saat pemesanan.</div><?php endif; ?>
<form method="POST">
<input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_pesan'],ENT_QUOTES,'UTF-8') ?>">

<div class="form-card">
    <h2>1. Pilih Layanan</h2>

    <label>Jenis layanan</label>
    <select name="id_layanan" id="layanan" required>
        <option value="">-- Pilih layanan --</option>

        <?php foreach ($layanan as $l): ?>
        <option
            value="<?= $l['id_layanan'] ?>"
            data-harga="<?= $l['harga'] ?>"
            data-satuan="<?= $l['satuan'] ?>"
            data-kapasitas="<?= $l['kapasitas_kg'] ?>"
            data-diskon="<?= bwEligible($l) ? 1 : 0 ?>"
        >
            <?= htmlspecialchars($l['nama_layanan']) ?>
            - Rp<?= number_format($l['harga'], 0, ',', '.') ?>
            <?php if ($l['satuan'] === 'mesin'): ?>
                /mesin (maks. <?= (float)$l['kapasitas_kg'] ?> kg/mesin)
            <?php else: ?>
                /<?= htmlspecialchars($l['satuan']) ?>
            <?php endif; ?>
        </option>
        <?php endforeach; ?>
    </select>

    <label>Berat cucian (kg)</label>
    <input type="number" name="berat_kg" id="berat"
        min="0.1" step="0.1" placeholder="Contoh: 5"
        required>

    <label>Catatan tambahan</label>
    <textarea name="catatan" rows="3"
        placeholder="Contoh: Pisahkan pakaian putih dan berwarna"></textarea>
</div>

<div class="form-card">
    <h2>2. Tambahan Laundry</h2>
    <p>Pilih kebutuhan deterjen dan pewangi.</p>

    <?php foreach ($tambahan as $t): ?>
    <div class="addon">
        <div>
            <strong><?= htmlspecialchars($t['nama_tambahan']) ?></strong>
            <br>
            <small>
                Rp<?= number_format($t['harga'], 0, ',', '.') ?>
                /<?= htmlspecialchars($t['satuan']) ?>
            </small>
        </div>

        <input type="number"
            name="tambahan[<?= $t['id_tambahan'] ?>]"
            class="qty"
            data-harga="<?= htmlspecialchars((string)$t['harga'], ENT_QUOTES, 'UTF-8') ?>"
            max="10000"
            min="0"
            value="0">
    </div>
    <?php endforeach; ?>
</div>

<div class="form-card">
    <h2>3. Ringkasan Harga</h2>

    <p id="info">Pilih layanan dan masukkan berat cucian.</p>

    <div class="total">
        <p>Biaya layanan: <strong id="biaya">Rp0</strong></p>
        <p>Biaya tambahan: <strong id="biayaAddon">Rp0</strong></p>
        <p>Diskon loyalitas: <strong id="diskon">Rp0</strong></p>
        <hr>
        <h2>Total: <span id="total">Rp0</span></h2>
    </div>

    <button type="submit">Buat Pesanan 💙</button>
</div>

</form>
</main>

<footer>© 2026 Bubbly Wash · Fresh Clothes, Happy Days!</footer>

<script>
const layanan = document.getElementById('layanan');
const berat = document.getElementById('berat');
const qty = document.querySelectorAll('.qty');
const rewardReady = <?= $reward['ready'] ? 'true' : 'false' ?>;

const rupiah = angka =>
    'Rp' + Math.round(angka).toLocaleString('id-ID');

function hitung() {
    const option = layanan.selectedOptions[0];

    let biaya = 0;
    let mesin = 0;
    let addon = 0;

    const kg = parseFloat(berat.value) || 0;

    if (option && option.value && kg > 0) {
        const harga = parseFloat(option.dataset.harga);
        const satuan = option.dataset.satuan;
        const kapasitas = parseFloat(option.dataset.kapasitas);

        if (satuan === 'mesin') {
            mesin = Math.ceil(kg / kapasitas);
            biaya = mesin * harga;

            document.getElementById('info').textContent =
                'Jumlah mesin: ' + mesin +
                ' (kapasitas ' + kapasitas + ' kg/mesin)';
        } else {
            biaya = kg * harga;

            document.getElementById('info').textContent =
                'Berat cucian: ' + kg + ' kg';
        }
    } else {
        document.getElementById('info').textContent =
            'Pilih layanan dan masukkan berat cucian.';
    }

    qty.forEach(input => {
        const harga = parseFloat(input.dataset.harga) || 0;

        addon += Math.max(0, parseInt(input.value) || 0) * harga;
    });

    document.getElementById('biaya').textContent = rupiah(biaya);
    document.getElementById('biayaAddon').textContent = rupiah(addon);
    const diskon = rewardReady && option?.dataset.diskon === '1' ? Math.round(biaya * 25) / 100 : 0;
    document.getElementById('diskon').textContent = rupiah(diskon);
    document.getElementById('total').textContent = rupiah(biaya + addon - diskon);
}

// Rekomendasi otomatis deterjen dan pewangi
function rekomendasiTambahan() {
    const kg = parseFloat(berat.value) || 0;

    // 1 kg = 1 sachet
    const jumlah = Math.ceil(kg);

    qty.forEach(input => {
        input.value = jumlah;
    });

    hitung();
}

// Ketika berat cucian berubah
berat.addEventListener('input', rekomendasiTambahan);

// Ketika layanan berubah
layanan.addEventListener('change', hitung);

// Ketika jumlah tambahan diedit manual
qty.forEach(input => {
    input.addEventListener('input', hitung);
});

// Jalankan saat halaman dibuka
rekomendasiTambahan();
</script>

</body>
</html>