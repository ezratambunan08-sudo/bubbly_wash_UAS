<?php
require_once 'fungsi_lib.php';
mulai_session();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Halaman Login</title>
</head>
<body>
    <h2>Silakan Login</h2>

    <!-- Menampilkan pesan error jika login gagal -->
    <?php tampilkan_flash(); ?>

    <form action="proses_login.php" method="post">
        <input type="text" name="username" placeholder="Username" required><br><br>
        <input type="password" name="password" placeholder="Password" required><br><br>
        <input type="submit" value="Masuk">
    </form>
</body>
</html>