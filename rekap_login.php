<?php
require_once 'fungsi_lib.php';
mulai_session();

// Mencegah akses tanpa login
if (!isset($_SESSION['user_login'])) {
    set_flash("Anda harus login terlebih dahulu!");
    header("Location: login_form.php");
    exit;
}

$log_file = 'log_aktivitas.txt';
$logs = [];

// Membaca file log baris demi baris jika filenya ada
if (file_exists($log_file)) {
    $logs = file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Log Aktivitas</title>
    <style>
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { border: 1px solid #ddd; padding: 10px; text-align: left; }
        th { background-color: #f2f2f2; }
    </style>
</head>
<body>
    <h2>Rekap Log Aktivitas Sistem</h2>
    <p>Pengguna Aktif: <strong><?= htmlspecialchars($_SESSION['user_login']); ?></strong> (Role: <?= htmlspecialchars($_SESSION['user_role'] ?? 'User'); ?>)</p>

    <?php if (!empty($logs)): ?>
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Catatan Log Aktivitas</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $index => $log): ?>
                    <tr>
                        <td><?= $index + 1; ?></td>
                        <td><code><?= htmlspecialchars($log); ?></code></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>Belum ada catatan log aktivitas.</p>
    <?php endif; ?>

    <br><br>
    <a href="dashboard.php">← Kembali ke Dashboard</a>
</body>
</html>