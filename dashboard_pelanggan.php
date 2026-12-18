<?php
session_start();

if (!isset($_SESSION['id_user']) || $_SESSION['user_role'] !== 'pelanggan') {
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
<title>Dashboard | Bubbly Wash</title>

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
    padding: 35px; border-radius: 20px;
    display: flex; justify-content: space-between;
    align-items: center; margin-bottom: 30px;
}
.welcome h1 { color: #37658b; }
.welcome img { width: 150px; }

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
.emoji { font-size: 35px; }
.card h3 { color: #37658b; }
.card p { color: #8197a8; line-height: 1.5; }

footer { text-align: center; padding: 30px; color: #91a7b9; }

@media(max-width:600px) {
    .welcome img { width: 90px; }
}
a.card{display:block;color:inherit;text-decoration:none;transition:transform .2s,box-shadow .2s}a.card:hover,a.card:focus-visible{transform:translateY(-4px);box-shadow:0 8px 25px #beddf1}
</style>
</head>

<body>

<header>
    <div class="logo">🫧 Bubbly Wash</div>
    <a href="logout.php" class="logout">Logout</a>
</header>

<main>

<section class="welcome">
    <div>
        <h1>Hi, <?= $nama ?>! 💙</h1>
        <p>Welcome to Bubbly Wash.</p>
        <p>Fresh clothes, happy days. Let's make your laundry lovely!</p>
    </div>

    <img src="assets/maskot-bubbly.webp" alt="Maskot Bubbly Wash">
</section>

<h2>Menu Pelanggan</h2>

<div class="grid">

    <a class="card" href="pesan_laundry.php">
        <div class="emoji">🧺</div>
        <h3>Pesan Laundry</h3>
        <p>Pilih layanan laundry sesuai kebutuhanmu.</p>
    </a>

    <a class="card" href="pesanan_saya.php">
        <div class="emoji">📦</div>
        <h3>Pesanan Saya</h3>
        <p>Lihat daftar dan status pesanan laundry.</p>
    </a>

    <a class="card" href="pesanan_saya.php">
        <div class="emoji">💳</div>
        <h3>Pembayaran</h3>
        <p>Lihat informasi pembayaran pesananmu.</p>
    </a>

    <a class="card" href="pelanggan_panel.php?menu=loyalitas">
        <div class="emoji">🎁</div>
        <h3>Loyalty Rewards</h3>
        <p>Pantau progres transaksi dan diskon loyalitasmu.</p>
    </a>

    <a class="card" href="pelanggan_panel.php?menu=updates">
        <div class="emoji">📢</div>
        <h3>Bubbly Updates</h3>
        <p>Lihat promo dan pengumuman terbaru dari Bubbly Wash.</p>
    </a>

    <a class="card" href="pelanggan_panel.php?menu=profil">
        <div class="emoji">👤</div>
        <h3>Profil Saya</h3>
        <p>Lihat informasi akun pelangganmu.</p>
    </a>

</div>
</main>

<footer>© 2026 Bubbly Wash · Laundry made lovely ♡</footer>

</body>
</html>
