<?php
session_start();
require_once 'dbconnection.php';

if (!isset($_SESSION['id_user']) ||
    ($_SESSION['user_role'] ?? '') !== 'pelanggan') {
    header("Location: index.php");
    exit;
}

$id_user = (int)$_SESSION['id_user'];
$id_pesanan = (int)($_GET['id_pesanan'] ?? 0);
$error = "";

if ($id_pesanan <= 0) {
    header("Location: pesanan_saya.php");
    exit;
}

if (empty($_SESSION['csrf_pembayaran'])) {
    $_SESSION['csrf_pembayaran'] = bin2hex(random_bytes(32));
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

// Ambil pesanan milik pelanggan yang login
$sql = "SELECT p.*, l.nama_layanan
        FROM pesanan p
        JOIN layanan l ON p.id_layanan = l.id_layanan
        WHERE p.id_pesanan = ? AND p.id_user = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $id_pesanan, $id_user);
$stmt->execute();
$pesanan = $stmt->get_result()->fetch_assoc();

if (!$pesanan) {
    die("Pesanan tidak ditemukan.");
}

if ($pesanan['status_pesanan'] === 'dibatalkan') {
    die("Pesanan sudah dibatalkan.");
}

// Ambil pembayaran sebelumnya
$stmt = $conn->prepare(
    "SELECT * FROM pembayaran WHERE id_pesanan = ?"
);
$stmt->bind_param("i", $id_pesanan);
$stmt->execute();
$pembayaran = $stmt->get_result()->fetch_assoc();

$status_lama = $pembayaran['status_pembayaran'] ?? '';

if (in_array($status_lama, ['berhasil', 'menunggu_verifikasi'], true)) {
    header("Location: pesanan_saya.php");
    exit;
}

// Proses pembayaran
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $metode = $_POST['metode_pembayaran'] ?? '';
    $bukti = null;
    $file_baru = null;
    $transaksi_aktif = false;

    try {

        if (!hash_equals(
            $_SESSION['csrf_pembayaran'],
            $_POST['csrf_token'] ?? ''
        )) {
            throw new Exception("Permintaan tidak valid.");
        }

        if (!in_array($metode, ['tunai', 'transfer', 'qris'], true)) {
            throw new Exception("Pilih metode pembayaran.");
        }

        // Validasi bukti pembayaran non-tunai
        if ($metode !== 'tunai') {

            $file = $_FILES['bukti_pembayaran'] ?? null;

            if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Bukti pembayaran wajib diunggah.");
            }

            if ($file['size'] > 5 * 1024 * 1024) {
                throw new Exception("Ukuran file maksimal 5 MB.");
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);

            $format = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($format[$mime]) ||
                !getimagesize($file['tmp_name'])) {
                throw new Exception("Gunakan gambar JPG, PNG atau WEBP.");
            }

            // Simpan di luar folder website
            $folder = dirname(__DIR__) .
                      '/bubbly_bukti_pembayaran/';

            if (!is_dir($folder)) {
                if (!mkdir($folder, 0700, true)) {
                    throw new Exception("Folder bukti gagal dibuat.");
                }
            }

            $bukti = bin2hex(random_bytes(16)) .
                     '.' . $format[$mime];

            $file_baru = $folder . $bukti;

            if (!move_uploaded_file(
                $file['tmp_name'],
                $file_baru
            )) {
                throw new Exception("Bukti gagal disimpan.");
            }
        }

        // TRANSACTION dan LOCKING
        $conn->begin_transaction();
        $transaksi_aktif = true;

        $stmt = $conn->prepare(
            "SELECT total_harga, status_pesanan
             FROM pesanan
             WHERE id_pesanan = ? AND id_user = ?
             FOR UPDATE"
        );

        $stmt->bind_param("ii", $id_pesanan, $id_user);
        $stmt->execute();
        $locked = $stmt->get_result()->fetch_assoc();

        if (!$locked ||
            $locked['status_pesanan'] === 'dibatalkan') {
            throw new Exception("Pesanan tidak dapat dibayar.");
        }

        $jumlah = (float)$locked['total_harga'];

        // Cegah pembayaran ganda
        $stmt = $conn->prepare(
            "SELECT * FROM pembayaran
             WHERE id_pesanan = ?
             FOR UPDATE"
        );

        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();

        if ($existing && in_array(
            $existing['status_pembayaran'],
            ['berhasil', 'menunggu_verifikasi'],
            true
        )) {
            throw new Exception("Pembayaran sudah tercatat.");
        }

        $status = $metode === 'tunai'
            ? 'menunggu_pembayaran'
            : 'menunggu_verifikasi';

        $tanggal = $metode === 'tunai'
            ? null
            : date('Y-m-d H:i:s');

        if ($existing) {

            $id_pembayaran = (int)$existing['id_pembayaran'];

            $sql = "UPDATE pembayaran SET
                    metode_pembayaran = ?,
                    jumlah_bayar = ?,
                    bukti_pembayaran = ?,
                    status_pembayaran = ?,
                    tanggal_pembayaran = ?,
                    tanggal_konfirmasi = NULL,
                    dikonfirmasi_oleh = NULL,
                    catatan_admin = NULL
                    WHERE id_pembayaran = ?";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "sdsssi",
                $metode,
                $jumlah,
                $bukti,
                $status,
                $tanggal,
                $id_pembayaran
            );

        } else {

            $sql = "INSERT INTO pembayaran
                    (id_pesanan, metode_pembayaran,
                    jumlah_bayar, bukti_pembayaran,
                    status_pembayaran, tanggal_pembayaran)
                    VALUES (?, ?, ?, ?, ?, ?)";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "isdsss",
                $id_pesanan,
                $metode,
                $jumlah,
                $bukti,
                $status,
                $tanggal
            );
        }

        $stmt->execute();

        // Simpan notifikasi pelanggan
        $judul = "Pembayaran Tercatat";

        $pesan = $metode === 'tunai'
            ? "Silakan lakukan pembayaran tunai kepada pihak laundry."
            : "Bukti pembayaran berhasil dikirim dan menunggu verifikasi admin.";

        $stmt = $conn->prepare(
            "INSERT INTO notifikasi
             (id_user, id_pesanan, kategori, judul, pesan)
             VALUES (?, ?, 'pembayaran', ?, ?)"
        );

        $stmt->bind_param(
            "iiss",
            $id_user,
            $id_pesanan,
            $judul,
            $pesan
        );

        $stmt->execute();

        $conn->commit();
        $transaksi_aktif = false;

        header("Location: pesanan_saya.php");
        exit;

    } catch (Throwable $e) {

        if ($transaksi_aktif) {
            $conn->rollback();
        }

        if ($file_baru && is_file($file_baru)) {
            unlink($file_baru);
        }

        error_log($e->getMessage());

        $error = $e instanceof mysqli_sql_exception
            ? "Pembayaran gagal disimpan. Silakan coba kembali."
            : $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pembayaran | Bubbly Wash</title>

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
    padding: 20px 6%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 3px 15px #dcecf7;
}

.logo {
    color: #37658b;
    font-size: 24px;
    font-weight: bold;
}

.back {
    color: #579bc5;
    text-decoration: none;
    font-weight: bold;
}

main {
    max-width: 800px;
    margin: 35px auto;
    padding: 0 20px;
}

h1, h2, h3 {
    color: #37658b;
}

.card {
    background: white;
    padding: 28px;
    border-radius: 20px;
    margin-bottom: 22px;
    box-shadow: 0 5px 20px #dcecf7;
}

.detail {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    margin: 15px 0;
}

.total {
    background: #e6f4ff;
    padding: 22px;
    border-radius: 15px;
    text-align: center;
    margin-top: 20px;
}

.total h1 {
    margin: 10px 0;
    font-size: 34px;
}

.method {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 20px;
    border: 2px solid #e1edf5;
    border-radius: 15px;
    margin: 15px 0;
    cursor: pointer;
    transition: .2s;
}

.method:hover {
    background: #f0f9ff;
    border-color: #77b5df;
}

.method:has(input:checked) {
    background: #eaf6ff;
    border-color: #77b5df;
}

.method input {
    accent-color: #77b5df;
    width: 18px;
    height: 18px;
}

.emoji {
    font-size: 32px;
}

.method strong {
    display: block;
    color: #37658b;
    margin-bottom: 5px;
}

small {
    color: #8197a8;
}

.info {
    background: #eaf6ff;
    padding: 20px;
    border-radius: 12px;
    margin: 20px 0;
    line-height: 1.7;
}

.upload {
    border: 2px dashed #a9cce5;
    background: #f8fcff;
    padding: 20px;
    border-radius: 12px;
    margin-top: 20px;
}

input[type=file] {
    width: 100%;
    margin: 12px 0;
}

button {
    width: 100%;
    border: none;
    background: #77b5df;
    color: white;
    padding: 16px;
    font-size: 17px;
    font-weight: bold;
    border-radius: 12px;
    cursor: pointer;
    margin-top: 20px;
}

button:hover {
    background: #568fb9;
}

.error {
    background: #ffe7e7;
    color: #a33b3b;
    padding: 18px;
    border-radius: 12px;
    margin-bottom: 20px;
}

footer {
    text-align: center;
    padding: 25px;
    color: #8197a8;
}

[hidden] {
    display: none !important;
}
</style>
</head>

<body>

<header>
    <div class="logo">🫧 Bubbly Wash</div>
    <a href="pesanan_saya.php" class="back">
        ← Pesanan Saya
    </a>
</header>

<main>

<h1>Pembayaran Laundry 💳</h1>
<p>Yuk, selesaikan pembayaran laundry kamu!</p>

<?php if ($error): ?>
    <div class="error">
        <?= htmlspecialchars($error) ?>
    </div>
<?php endif; ?>

<div class="card">

    <h2>Ringkasan Pesanan</h2>

    <div class="detail">
        <span>Nomor pesanan</span>
        <strong>#<?= $id_pesanan ?></strong>
    </div>

    <div class="detail">
        <span>Jenis layanan</span>
        <strong>
            <?= htmlspecialchars($pesanan['nama_layanan']) ?>
        </strong>
    </div>

    <div class="detail">
        <span>Berat cucian</span>
        <strong>
            <?= (float)$pesanan['berat_kg'] ?> kg
        </strong>
    </div>

    <div class="detail">
        <span>Biaya layanan</span>
        <strong>
            <?= rupiah($pesanan['biaya_layanan']) ?>
        </strong>
    </div>

    <div class="detail">
        <span>Tambahan</span>
        <strong>
            <?= rupiah($pesanan['biaya_tambahan']) ?>
        </strong>
    </div>

    <div class="detail">
        <span>Antar-jemput</span>
        <strong>
            <?= rupiah($pesanan['biaya_antar_jemput']) ?>
        </strong>
    </div>

    <div class="detail">
        <span>Diskon</span>
        <strong>
            - <?= rupiah($pesanan['diskon']) ?>
        </strong>
    </div>

    <div class="total">
        Total Pembayaran
        <h1><?= rupiah($pesanan['total_harga']) ?></h1>
    </div>

</div>

<form method="POST" enctype="multipart/form-data">

<input type="hidden" name="csrf_token"
       value="<?= htmlspecialchars($_SESSION['csrf_pembayaran']) ?>">

<div class="card">

    <h2>Pilih Metode Pembayaran</h2>

    <label class="method">
        <input type="radio"
               name="metode_pembayaran"
               value="tunai"
               checked>

        <span class="emoji">💵</span>

        <div>
            <strong>Tunai / Cash</strong>
            <small>Bayar langsung kepada pihak laundry.</small>
        </div>
    </label>

    <label class="method">
        <input type="radio"
               name="metode_pembayaran"
               value="transfer">

        <span class="emoji">🏦</span>

        <div>
            <strong>Transfer Bank</strong>
            <small>Pembayaran melalui rekening bank.</small>
        </div>
    </label>

    <label class="method">
        <input type="radio"
               name="metode_pembayaran"
               value="qris">

        <span class="emoji">📱</span>

        <div>
            <strong>QRIS</strong>
            <small>Pembayaran melalui aplikasi yang mendukung QRIS.</small>
        </div>
    </label>

    <div class="info" id="infoTunai">
        <strong>💵 Pembayaran Tunai</strong><br>
        Lakukan pembayaran langsung kepada pihak
        Bubbly Wash. Admin akan mengonfirmasi setelah
        menerima pembayaran.
    </div>

    <div class="info" id="infoTransfer" hidden>
        <strong>🏦 Transfer Bank</strong><br>
        Hubungi admin untuk informasi rekening resmi
        Bubbly Wash.<br>
        Setelah transfer, unggah bukti pembayaran.
    </div>

    <div class="info" id="infoQris" hidden>
        <strong>📱 Pembayaran QRIS</strong><br>
        Gunakan QRIS resmi yang diberikan oleh admin
        Bubbly Wash.<br>
        Setelah membayar, unggah bukti pembayaran.
    </div>

    <div class="upload" id="uploadBukti" hidden>

        <strong>📎 Upload Bukti Pembayaran</strong>

        <input type="file"
               name="bukti_pembayaran"
               id="bukti"
               accept="image/jpeg,image/png,image/webp">

        <small>Format JPG, PNG, WEBP. Maksimal 5 MB.</small>

        <img id="preview"
             alt="Preview bukti pembayaran"
             style="max-width:100%; max-height:250px; border-radius:12px;"
             hidden>

    </div>

    <button type="submit" id="btnBayar">
        Konfirmasi Metode Pembayaran 💙
    </button>

</div>
</form>

</main>

<footer>
    © 2026 Bubbly Wash · Fresh Clothes, Happy Days!
</footer>

<script>
const metode = document.querySelectorAll(
    'input[name="metode_pembayaran"]'
);

const upload = document.getElementById('uploadBukti');
const bukti = document.getElementById('bukti');
const preview = document.getElementById('preview');

function ubahMetode() {

    const pilihan = document.querySelector(
        'input[name="metode_pembayaran"]:checked'
    ).value;

    document.getElementById('infoTunai').hidden =
        pilihan !== 'tunai';

    document.getElementById('infoTransfer').hidden =
        pilihan !== 'transfer';

    document.getElementById('infoQris').hidden =
        pilihan !== 'qris';

    upload.hidden = pilihan === 'tunai';
    bukti.required = pilihan !== 'tunai';

    document.getElementById('btnBayar').textContent =
        pilihan === 'tunai'
        ? 'Konfirmasi Pembayaran Tunai 💙'
        : 'Kirim Bukti Pembayaran 💙';
}

metode.forEach(input => {
    input.addEventListener('change', ubahMetode);
});

bukti.addEventListener('change', function() {

    const file = this.files[0];

    if (file) {
        const reader = new FileReader();

        reader.onload = function(e) {
            preview.src = e.target.result;
            preview.hidden = false;
        };

        reader.readAsDataURL(file);
    } else {
        preview.hidden = true;
    }
});

ubahMetode();
</script>

</body>
</html>
