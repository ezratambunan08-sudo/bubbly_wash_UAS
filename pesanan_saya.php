<?php
session_start();
require_once 'dbconnection.php';

if (!isset($_SESSION['id_user']) || ($_SESSION['user_role'] ?? '') !== 'pelanggan') {
    header("Location: index.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nama = htmlspecialchars($_SESSION['nama_lengkap'] ?? 'Pelanggan');

$sql = "CALL sp_riwayat_pesanan(?)";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $id_user);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$pesanan = [];

while ($row = mysqli_fetch_assoc($result)) {
    $pesanan[] = $row;
}

function rupiah($angka) {
    return 'Rp' . number_format((float)$angka, 0, ',', '.');
}

function formatStatus($status) {
    return ucwords(str_replace('_', ' ', $status ?? 'belum tersedia'));
}

function warnaStatus($status) {
    switch ($status) {
        case 'berhasil':
        case 'siap_diambil':
        case 'selesai':
            return 'success';

        case 'ditolak':
        case 'dibatalkan':
            return 'danger';

        case 'dicuci':
        case 'dikeringkan':
        case 'disetrika':
            return 'processing';

        case 'menunggu_verifikasi':
            return 'warning';

        default:
            return 'pending';
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Saya | Bubbly Wash</title>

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
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 3px 15px #dcecf7;
        }

        .logo {
            font-size: 25px;
            font-weight: bold;
            color: #37658b;
        }

        .back {
            color: #579bc5;
            text-decoration: none;
            font-weight: bold;
        }

        .container {
            max-width: 1100px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .heading {
            margin-bottom: 30px;
        }

        .heading h1 {
            color: #37658b;
            font-size: 30px;
        }

        .heading p {
            color: #8197a8;
        }

        .order-card {
            background: white;
            border-radius: 18px;
            padding: 25px;
            margin-bottom: 22px;
            box-shadow: 0 5px 20px #dcecf7;
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            border-bottom: 1px solid #edf3f7;
            padding-bottom: 15px;
        }

        .order-header h3 {
            margin: 0;
            color: #37658b;
        }

        .date {
            color: #91a7b9;
            font-size: 13px;
        }

        .detail {
            padding: 18px 0;
            line-height: 1.9;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
        }

        .detail-row span:first-child {
            color: #8197a8;
        }

        .detail-row strong {
            text-align: right;
        }

        .total {
            background: #eaf6ff;
            padding: 17px;
            border-radius: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 10px;
            font-size: 18px;
            font-weight: bold;
            color: #37658b;
        }

        .badge {
            padding: 7px 13px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            display: inline-block;
        }

        .pending,
        .warning {
            background: #fff3d9;
            color: #a77a24;
        }

        .success {
            background: #e0f5e8;
            color: #368357;
        }

        .danger {
            background: #ffe5e5;
            color: #c34c4c;
        }

        .processing {
            background: #e1f1ff;
            color: #397eae;
        }

        .payment-info {
            margin-top: 17px;
            padding: 15px;
            background: #f7fbff;
            border-radius: 12px;
        }

        .payment-info p {
            margin: 5px 0;
        }

        .btn {
            display: inline-block;
            text-decoration: none;
            background: #76b6df;
            color: white;
            padding: 12px 22px;
            border-radius: 10px;
            font-weight: bold;
            margin-top: 15px;
        }

        .btn:hover {
            background: #579bc5;
        }

        .empty {
            background: white;
            padding: 55px 20px;
            text-align: center;
            border-radius: 18px;
            box-shadow: 0 5px 20px #dcecf7;
        }

        .empty-icon {
            font-size: 60px;
        }

        .empty h2 {
            color: #477da3;
        }

        .empty p {
            color: #91a7b9;
        }

        footer {
            text-align: center;
            padding: 30px;
            color: #91a7b9;
        }

        @media (max-width: 600px) {
            .detail-row {
                font-size: 14px;
            }

            .total {
                font-size: 15px;
            }

            .logo {
                font-size: 19px;
            }

            .back {
                font-size: 12px;
            }
        }
    </style>
</head>

<body>

    <header>
        <div class="logo">🫧 Bubbly Wash</div>

        <a href="dashboard_pelanggan.php" class="back">
            ← Kembali ke Dashboard
        </a>
    </header>

    <main class="container">

        <div class="heading">
            <h1>Pesanan Saya 🧺</h1>
            <p>Halo <?= $nama ?>! Berikut daftar pesanan laundry kamu.</p>
        </div>

        <?php if (!empty($pesanan)): ?>

            <?php foreach ($pesanan as $p): ?>

                <div class="order-card">

                    <div class="order-header">

                        <div>
                            <h3>Pesanan #<?= $p['id_pesanan'] ?></h3>

                            <span class="date">
                                <?= date('d/m/Y H:i', strtotime($p['tanggal_pesanan'])) ?>
                            </span>
                        </div>

                        <span class="badge <?= warnaStatus($p['status_pesanan']) ?>">
                            <?= htmlspecialchars(formatStatus($p['status_pesanan'])) ?>
                        </span>

                    </div>

                    <div class="detail">

                        <div class="detail-row">
                            <span>Jenis layanan</span>
                            <strong><?= htmlspecialchars($p['nama_layanan'] ?? '-') ?></strong>
                        </div>

                        <div class="detail-row">
                            <span>Berat cucian</span>
                            <strong><?= number_format((float)$p['berat_kg'], 1, ',', '.') ?> kg</strong>
                        </div>

                        <?php if ($p['satuan'] === 'mesin'): ?>

                            <div class="detail-row">
                                <span>Jumlah mesin</span>
                                <strong><?= (int)$p['jumlah_mesin'] ?> mesin</strong>
                            </div>

                        <?php endif; ?>

                        <div class="detail-row">
                            <span>Biaya layanan</span>
                            <strong><?= rupiah($p['biaya_layanan']) ?></strong>
                        </div>

                        <div class="detail-row">
                            <span>Biaya tambahan</span>
                            <strong><?= rupiah($p['biaya_tambahan']) ?></strong>
                        </div>

                        <div class="detail-row">
                            <span>Antar jemput</span>
                            <strong><?= rupiah($p['biaya_antar_jemput']) ?></strong>
                        </div>

                        <div class="detail-row">
                            <span>Diskon</span>
                            <strong><?= rupiah($p['diskon']) ?></strong>
                        </div>

                    </div>

                    <div class="total">
                        <span>Total Pembayaran</span>
                        <span><?= rupiah($p['total_harga']) ?></span>
                    </div>

                    <div class="payment-info">

                        <strong>Informasi Pembayaran</strong>

                        <?php if (empty($p['id_pembayaran'])): ?>

                            <p>Belum ada pembayaran.</p>

                            <a class="btn"
                               href="pembayaran.php?id_pesanan=<?= $p['id_pesanan'] ?>">
                                Bayar Sekarang →
                            </a>

                        <?php else: ?>

                            <p>
                                Metode:
                                <?= htmlspecialchars(strtoupper($p['metode_pembayaran'] ?? '-')) ?>
                            </p>

                            <p>
                                Status:

                                <span class="badge <?= warnaStatus($p['status_pembayaran']) ?>">

                                    <?= htmlspecialchars(formatStatus($p['status_pembayaran'])) ?>

                                </span>
                            </p>

                            <?php if (
                                $p['status_pembayaran'] === 'menunggu_pembayaran'
                                || $p['status_pembayaran'] === 'ditolak'
                            ): ?>

                                <a class="btn"
                                   href="pembayaran.php?id_pesanan=<?= $p['id_pesanan'] ?>">

                                    <?= $p['status_pembayaran'] === 'ditolak'
                                        ? 'Bayar Ulang →'
                                        : 'Lanjutkan Pembayaran →' ?>

                                </a>

                            <?php elseif ($p['status_pembayaran'] === 'menunggu_verifikasi'): ?>

                                <p>⏳ Bukti pembayaran sedang diperiksa admin.</p>

                            <?php elseif ($p['status_pembayaran'] === 'berhasil'): ?>

                                <p>💙 Pembayaran sudah berhasil dikonfirmasi.</p>

                            <?php endif; ?>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">🧺</div>

                <h2>Belum Ada Pesanan</h2>

                <p>Kamu belum memiliki pesanan laundry.</p>

                <a href="pesan_laundry.php" class="btn">
                    Pesan Laundry Sekarang
                </a>

            </div>

        <?php endif; ?>

    </main>

    <footer>
        © 2026 Bubbly Wash · Laundry made lovely ♡
    </footer>

</body>
</html>