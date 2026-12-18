<?php
session_start();

if (!isset($_SESSION['id_user']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: index.php");
    exit;
}

$nama = htmlspecialchars($_SESSION['nama_lengkap']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard Admin | Bubbly Wash</title>

<style>
* { box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
body { margin: 0; background: #f0f8ff; color: #456780; }
header {
    background: white; padding: 20px 5%;
    display: flex; justify-content: space-between;
    align-items: center; box-shadow: 0 3px 15px #dcecf7;
}
.logo { font-size: 24px; font-weight: bold; color: #37658b; }
.logout {
    background: #77b5df; color: white; padding: 10px 18px;
    border-radius: 10px; text-decoration: none;
}
main { padding: 35px 5%; }
.welcome {
    background: linear-gradient(120deg,#d9efff,#a9d5f1);
    border-radius: 20px; padding: 30px; margin-bottom: 30px;
}
.welcome h1 { color: #37658b; margin-top: 0; }
.grid {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(220px,1fr));
    gap: 20px;
}
.card {
    background: white; padding: 25px;
    border-radius: 18px;
    box-shadow: 0 5px 20px #e0edf5;
}
.card .emoji { font-size: 35px; }
.card h3 { color: #37658b; }
.card p { color: #8197a8; line-height: 1.5; }
footer { text-align: center; padding: 30px; color: #91a7b9; }
a.card { display:block; text-decoration:none; color:inherit; transition:transform .2s, box-shadow .2s; }
a.card:hover, a.card:focus-visible { transform:translateY(-4px); box-shadow:0 8px 26px #beddf1; }
</style>
</head>

<body>

<header>
    <div class="logo">🫧 Bubbly Wash</div>
    <a href="logout.php" class="logout">Logout</a>
</header>

<main>
    <section class="welcome">
        <h1>Welcome, Admin! 👋</h1>
        <p>Halo <?= $nama ?>, selamat datang di pusat pengelolaan Bubbly Wash.</p>
        <p>Kelola operasional laundry dengan mudah di sini.</p>
    </section>

    <h2>Menu Pengelolaan</h2>

    <div class="grid">
        <a class="card" href="admin_panel.php?menu=pesanan">
            <div class="emoji">📦</div>
            <h3>Pesanan Laundry</h3>
            <p>Kelola pesanan dan proses pengerjaan laundry pelanggan.</p>
        </a>

        <a class="card" href="admin_panel.php?menu=layanan">
            <div class="emoji">🧺</div>
            <h3>Layanan Laundry</h3>
            <p>Atur layanan, harga, dan jenis paket laundry.</p>
        </a>

        <a class="card" href="admin_panel.php?menu=pelanggan">
            <div class="emoji">👥</div>
            <h3>Data Pelanggan</h3>
            <p>Lihat dan kelola informasi pelanggan Bubbly Wash.</p>
        </a>

        <a class="card" href="admin_pembayaran.php">
            <div class="emoji">💳</div>
            <h3>Pembayaran</h3>
            <p>Periksa transaksi dan pembayaran pelanggan.</p>
        </a>

        <a class="card" href="admin_panel.php?menu=loyalitas">
            <div class="emoji">🎁</div>
            <h3>Loyalitas</h3>
            <p>Pantau transaksi dan program diskon pelanggan.</p>
        </a>

        <a class="card" href="admin_panel.php?menu=pengumuman">
            <div class="emoji">📢</div>
            <h3>Pengumuman</h3>
            <p>Buat informasi, promo, dan pemberitahuan laundry.</p>
        </a>

        <a class="card" href="admin_panel.php?menu=laporan">
            <div class="emoji">📊</div>
            <h3>Laporan</h3>
            <p>Lihat laporan transaksi dan aktivitas laundry.</p>
        </a>
    <a class="card" href="admin_walkin.php">
            <div class="emoji">🧾</div>
            <h3>Pesanan Walk-in</h3>
            <p>Catat pesanan pelanggan yang datang langsung.</p>
        </a>
    </div>
</main>

<footer>© 2026 Bubbly Wash · Fresh Clothes, Happy Days!</footer>

</body>
</html>
