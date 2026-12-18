<?php
session_start();

if (!isset($_SESSION['id_user']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/dbconnection.php';

$admin = (int) $_SESSION['id_user'];
if (empty($_SESSION['csrf_admin_pembayaran'])) {
    $_SESSION['csrf_admin_pembayaran'] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($value) {
    return 'Rp' . number_format((float) $value, 0, ',', '.');
}

// Bukti hanya dibaca dari folder privat yang dipakai pembayaran.php.
function lokasiBukti($nama) {
    if (!is_string($nama) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/D', $nama)) {
        return null;
    }
    $folder = realpath(dirname(__DIR__) . '/bubbly_bukti_pembayaran');
    if ($folder === false) return null;
    $path = realpath($folder . DIRECTORY_SEPARATOR . $nama);
    if ($path === false || dirname($path) !== $folder || !is_file($path)) return null;
    return $path;
}

// Akses gambar lewat halaman admin, bukan melalui URL folder publik.
if (isset($_GET['bukti'])) {
    $id = (int) $_GET['bukti'];
    $stmt = $conn->prepare('SELECT bukti_pembayaran FROM pembayaran WHERE id_pembayaran = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $path = lokasiBukti($row['bukti_pembayaran'] ?? null);
    if (!$path) {
        http_response_code(404);
        exit('Bukti pembayaran tidak ditemukan.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(415);
        exit('Format bukti tidak didukung.');
    }
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id_pembayaran'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';
    $catatan = trim((string) ($_POST['catatan_admin'] ?? ''));
    $aktif = false;
    $pesanError = 'Verifikasi gagal. Silakan coba kembali.';

    try {
        if (!hash_equals($_SESSION['csrf_admin_pembayaran'], (string) ($_POST['csrf_token'] ?? ''))) {
            $pesanError = 'Permintaan tidak valid. Muat ulang halaman.';
            throw new RuntimeException($pesanError);
        }
        if ($id <= 0 || !in_array($aksi, ['konfirmasi', 'tolak'], true)) {
            $pesanError = 'Data pembayaran tidak valid.';
            throw new RuntimeException($pesanError);
        }
        if ($aksi === 'tolak' && $catatan === '') {
            $pesanError = 'Isi alasan penolakan pembayaran.';
            throw new RuntimeException($pesanError);
        }
        if (strlen($catatan) > 1000) {
            $pesanError = 'Catatan maksimal 1000 byte.';
            throw new RuntimeException($pesanError);
        }

        $conn->begin_transaction();
        $aktif = true;

        // Kunci pesanan dahulu, kemudian pembayaran, sama dengan alur pelanggan.
        $stmt = $conn->prepare('SELECT id_pesanan FROM pembayaran WHERE id_pembayaran = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $ref = $stmt->get_result()->fetch_assoc();
        if (!$ref) {
            $pesanError = 'Pembayaran tidak ditemukan.';
            throw new RuntimeException($pesanError);
        }
        $idPesanan = (int) $ref['id_pesanan'];

        $stmt = $conn->prepare('SELECT id_user, total_harga, status_pesanan FROM pesanan WHERE id_pesanan = ? FOR UPDATE');
        $stmt->bind_param('i', $idPesanan);
        $stmt->execute();
        $pesanan = $stmt->get_result()->fetch_assoc();

        $stmt = $conn->prepare('SELECT * FROM pembayaran WHERE id_pembayaran = ? AND id_pesanan = ? FOR UPDATE');
        $stmt->bind_param('ii', $id, $idPesanan);
        $stmt->execute();
        $bayar = $stmt->get_result()->fetch_assoc();

        if (!$pesanan || !$bayar || $pesanan['status_pesanan'] === 'dibatalkan') {
            $pesanError = 'Pesanan tidak dapat diverifikasi.';
            throw new RuntimeException($pesanError);
        }

        $tunai = $bayar['metode_pembayaran'] === 'tunai';
        $boleh = $tunai
            ? $bayar['status_pembayaran'] === 'menunggu_pembayaran'
            : $bayar['status_pembayaran'] === 'menunggu_verifikasi';

        if (!$boleh || ($tunai && $aksi === 'tolak')) {
            $pesanError = 'Pembayaran tidak dapat diproses lagi.';
            throw new RuntimeException($pesanError);
        }
        if ($aksi === 'konfirmasi') {
            if ((string) $bayar['jumlah_bayar'] !== (string) $pesanan['total_harga']) {
                $pesanError = 'Nominal pembayaran tidak sama dengan total pesanan.';
                throw new RuntimeException($pesanError);
            }
            if (!$tunai && !lokasiBukti($bayar['bukti_pembayaran'])) {
                $pesanError = 'Bukti pembayaran tidak ditemukan. Jangan konfirmasi.';
                throw new RuntimeException($pesanError);
            }
        }

        $status = $aksi === 'konfirmasi' ? 'berhasil' : 'ditolak';
        $stmt = $conn->prepare("UPDATE pembayaran
            SET status_pembayaran = ?,
                tanggal_konfirmasi = NOW(),
                dikonfirmasi_oleh = ?,
                catatan_admin = ?,
                tanggal_pembayaran = CASE WHEN ? = 'berhasil'
                    THEN COALESCE(tanggal_pembayaran, NOW()) ELSE tanggal_pembayaran END
            WHERE id_pembayaran = ?");
        $stmt->bind_param('sissi', $status, $admin, $catatan, $status, $id);
        $stmt->execute();

        $idUser = (int) $pesanan['id_user'];
        $judul = $status === 'berhasil' ? 'Pembayaran Berhasil' : 'Pembayaran Ditolak';
        $isi = $status === 'berhasil'
            ? "Pembayaran pesanan #$idPesanan telah dikonfirmasi admin."
            : "Pembayaran pesanan #$idPesanan ditolak. Alasan: $catatan";
        $stmt = $conn->prepare("INSERT INTO notifikasi
            (id_user, id_pesanan, kategori, judul, pesan)
            VALUES (?, ?, 'pembayaran', ?, ?)");
        $stmt->bind_param('iiss', $idUser, $idPesanan, $judul, $isi);
        $stmt->execute();

        $conn->commit();
        $aktif = false;
        $_SESSION['admin_bayar_flash'] = ['ok' => true, 'text' => $judul . '.'];
    } catch (Throwable $err) {
        if ($aktif) $conn->rollback();
        error_log('Admin pembayaran: ' . $err->getMessage());
        $_SESSION['admin_bayar_flash'] = ['ok' => false, 'text' => $pesanError];
    }

    header('Location: admin_pembayaran.php');
    exit;
}

$flash = $_SESSION['admin_bayar_flash'] ?? null;
unset($_SESSION['admin_bayar_flash']);

$result = $conn->query("SELECT b.*, p.total_harga, p.status_pesanan, u.nama_lengkap,
                        l.nama_layanan
    FROM pembayaran b
    JOIN pesanan p ON p.id_pesanan = b.id_pesanan
    JOIN users u ON u.id_user = p.id_user
    LEFT JOIN layanan l ON l.id_layanan = p.id_layanan
    ORDER BY CASE WHEN b.status_pembayaran IN ('menunggu_verifikasi','menunggu_pembayaran')
                  THEN 0 ELSE 1 END, b.id_pembayaran DESC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verifikasi Pembayaran | Bubbly Wash</title>
<style>
* { box-sizing:border-box; font-family:'Segoe UI',sans-serif; }
body { margin:0; color:#456780; background:#eff8ff; }
header { display:flex; gap:16px; align-items:center; justify-content:space-between; padding:20px 6%; background:white; box-shadow:0 3px 15px #dcecf7; }
.logo { font-size:25px; font-weight:bold; color:#37658b; }
a { color:#397eae; text-decoration:none; font-weight:600; }
main { max-width:1100px; margin:35px auto; padding:0 20px 40px; }
h1,h2,h3 { color:#37658b; }
h1 { margin-bottom:6px; }
.intro { color:#66859a; margin-bottom:26px; }
.card { background:white; border-radius:18px; padding:24px; margin-bottom:18px; box-shadow:0 5px 20px #dcecf7; }
.top { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; }
.top h2 { margin:0; font-size:22px; }
.detail { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; padding:20px 0; }
.detail small { display:block; color:#728da0; margin-bottom:5px; }
.detail strong { overflow-wrap:anywhere; }
.badge { display:inline-block; border-radius:20px; padding:8px 13px; font-weight:700; font-size:13px; }
.menunggu_verifikasi,.menunggu_pembayaran { color:#946819; background:#fff3d9; }
.berhasil { color:#287047; background:#e0f5e8; }
.ditolak { color:#ad4242; background:#ffe5e5; }
.actions { border-top:1px solid #e4eef5; padding-top:18px; margin-top:18px; }
label { font-weight:600; display:block; margin-bottom:8px; }
textarea { width:100%; border:1px solid #d7e6f0; background:#f7fbff; border-radius:10px; padding:11px; resize:vertical; font-size:15px; color:#456780; }
.buttons { display:flex; gap:10px; flex-wrap:wrap; margin-top:12px; }
button,.link-btn { display:inline-block; border:0; padding:12px 18px; border-radius:10px; font-size:15px; font-weight:700; cursor:pointer; }
.link-btn { background:#e1f1ff; color:#397eae; }
.approve { background:#39845b; color:white; }
.reject { background:#ffe5e5; color:#ad4242; }
.flash { padding:14px 18px; border-radius:12px; margin-bottom:20px; font-weight:600; }
.flash.ok { background:#e0f5e8; color:#287047; }
.flash.err { background:#ffe5e5; color:#ad4242; }
.info { color:#66859a; font-size:14px; line-height:1.5; }
@media(max-width:600px) { header { align-items:flex-start; flex-direction:column; } .detail { grid-template-columns:1fr; } }
.proof-preview { margin:15px 0; padding:16px; border-radius:14px; border:1px solid #dcecf7; background:#f7fbff; }
.proof-image-link { display:block; margin:12px 0; max-width:420px; }
.proof-image-link img { display:block; width:auto; max-width:100%; max-height:420px; object-fit:contain; border-radius:10px; border:1px solid #d9e7f1; background:white; }
.proof-image-link img[hidden], .proof-image-link span[hidden] { display:none; }
</style>
</head>
<body>
<header>
    <div class="logo">🫧 Bubbly Wash</div>
    <a href="dashboard.php">← Kembali ke Dashboard</a>
</header>
<main>
    <h1>Verifikasi Pembayaran 💳</h1>
    <p class="intro">Periksa bukti transfer atau QRIS. Untuk pembayaran tunai, konfirmasi setelah uang diterima.</p>
    <?php if ($flash): ?>
        <div class="flash <?= $flash['ok'] ? 'ok' : 'err' ?>" role="status"><?= e($flash['text']) ?></div>
    <?php endif; ?>

    <?php if ($result->num_rows === 0): ?>
        <div class="card"><h2>Belum Ada Pembayaran</h2><p>Pembayaran pelanggan akan muncul di sini.</p></div>
    <?php endif; ?>

    <?php while ($b = $result->fetch_assoc()):
        $tunai = $b['metode_pembayaran'] === 'tunai';
        $bisa = $b['status_pesanan'] !== 'dibatalkan' &&
            ($tunai ? $b['status_pembayaran'] === 'menunggu_pembayaran'
                    : $b['status_pembayaran'] === 'menunggu_verifikasi');
    ?>
    <article class="card">
        <div class="top">
            <h2>Pesanan #<?= (int) $b['id_pesanan'] ?></h2>
            <span class="badge <?= e($b['status_pembayaran']) ?>">
                <?= e(ucwords(str_replace('_', ' ', $b['status_pembayaran']))) ?>
            </span>
        </div>
        <div class="detail">
            <div><small>Pelanggan</small><strong><?= e($b['nama_lengkap']) ?></strong></div>
            <div><small>Layanan</small><strong><?= e($b['nama_layanan'] ?? '-') ?></strong></div>
            <div><small>Total pesanan</small><strong><?= rupiah($b['total_harga']) ?></strong></div>
            <div><small>Nominal tercatat</small><strong><?= rupiah($b['jumlah_bayar']) ?></strong></div>
            <div><small>Metode</small><strong><?= e(strtoupper($b['metode_pembayaran'])) ?></strong></div>
            <div><small>Waktu pembayaran</small><strong><?= e($b['tanggal_pembayaran'] ?? 'Belum dicatat') ?></strong></div>
        </div>
        <?php if (!$tunai && lokasiBukti($b['bukti_pembayaran'])): ?>
            <div class="proof-preview">
                <strong>Bukti pembayaran pelanggan</strong>
                <a class="proof-image-link" href="admin_pembayaran.php?bukti=<?= (int) $b['id_pembayaran'] ?>" target="_blank" rel="noopener">
                    <img src="admin_pembayaran.php?bukti=<?= (int) $b['id_pembayaran'] ?>"
                         alt="Bukti pembayaran pesanan #<?= (int) $b['id_pesanan'] ?>"
                         loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false;">
                    <span class="info" hidden>Gambar tidak dapat dimuat. Buka bukti untuk memeriksa file.</span>
                </a>
                <a class="link-btn" href="admin_pembayaran.php?bukti=<?= (int) $b['id_pembayaran'] ?>" target="_blank" rel="noopener">Perbesar Bukti Pembayaran ↗</a>
            </div>
        <?php elseif (!$tunai): ?>
            <p class="info">Bukti pembayaran tidak ditemukan.</p>
        <?php endif; ?>
        <?php if ($bisa): ?>
            <form class="actions" method="post">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin_pembayaran']) ?>">
                <input type="hidden" name="id_pembayaran" value="<?= (int) $b['id_pembayaran'] ?>">
                <label for="catatan-<?= (int) $b['id_pembayaran'] ?>">Catatan admin (wajib jika ditolak)</label>
                <textarea id="catatan-<?= (int) $b['id_pembayaran'] ?>" name="catatan_admin" rows="2" maxlength="1000" placeholder="Contoh: nominal transfer tidak sesuai"></textarea>
                <div class="buttons">
                    <button class="approve" name="aksi" value="konfirmasi" type="submit" onclick="return confirm('Pastikan uang benar-benar sudah diterima. Konfirmasi pembayaran?')"><?= $tunai ? 'Konfirmasi Tunai Diterima' : 'Konfirmasi Pembayaran' ?></button>
                    <?php if (!$tunai): ?>
                        <button class="reject" name="aksi" value="tolak" type="submit" onclick="return confirm('Tolak pembayaran ini?')">Tolak Pembayaran</button>
                    <?php endif; ?>
                </div>
            </form>
        <?php else: ?>
            <?php if ($b['status_pesanan'] === 'dibatalkan'): ?><p class="info">Pesanan dibatalkan.</p><?php endif; ?>
            <?php if (!empty($b['catatan_admin'])): ?><p class="info">Catatan: <?= e($b['catatan_admin']) ?></p><?php endif; ?>
        <?php endif; ?>
    </article>
    <?php endwhile; ?>
</main>
</body>
</html>
