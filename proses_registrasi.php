<?php
require_once 'dbconnection.php';

// Mengambil koneksi database
if (isset($conn)) {
    $db = $conn;
} elseif (isset($koneksi)) {
    $db = $koneksi;
} elseif (isset($dbconn)) {
    $db = $dbconn;
} else {
    die("Variabel koneksi database tidak ditemukan. Periksa dbconnection.php");
}

// Memastikan form dikirim menggunakan POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("Akses tidak valid.");
}

// Mengambil data dari form
$nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$no_hp = trim($_POST['no_hp'] ?? '');
$alamat = trim($_POST['alamat'] ?? '');
$password = $_POST['password'] ?? '';
$konfirmasi = $_POST['konfirmasi_password'] ?? '';

// Validasi data
if (
    $nama_lengkap === '' ||
    $username === '' ||
    $email === '' ||
    $no_hp === '' ||
    $password === '' ||
    $konfirmasi === ''
) {
    die("Semua data wajib harus diisi.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die("Format email tidak valid.");
}

if (strlen($password) < 8) {
    die("Password minimal 8 karakter.");
}

if ($password !== $konfirmasi) {
    die("Konfirmasi password tidak cocok.");
}

// Mengenkripsi password
$password_hash = password_hash($password, PASSWORD_DEFAULT);

// Menyimpan data pelanggan
$sql = "INSERT INTO users
        (nama_lengkap, username, password, email, no_hp, alamat, role)
        VALUES (?, ?, ?, ?, ?, ?, 'pelanggan')";

$stmt = mysqli_prepare($db, $sql);

if (!$stmt) {
    die("Gagal menyiapkan query: " . mysqli_error($db));
}

mysqli_stmt_bind_param(
    $stmt,
    "ssssss",
    $nama_lengkap,
    $username,
    $password_hash,
    $email,
    $no_hp,
    $alamat
);

if (mysqli_stmt_execute($stmt)) {
    echo "
    <!DOCTYPE html>
    <html lang='id'>
    <head>
        <meta charset='UTF-8'>
        <title>Registrasi Berhasil</title>
        <style>
            body {
                font-family: Segoe UI, sans-serif;
                background: #eaf6ff;
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
                margin: 0;
            }
            .box {
                background: white;
                padding: 40px;
                border-radius: 20px;
                text-align: center;
                max-width: 400px;
                box-shadow: 0 10px 30px #b5d9ee;
            }
            h2 { color: #37658b; }
            p { color: #8197a8; }
            a {
                display: inline-block;
                background: #77b5df;
                color: white;
                padding: 12px 25px;
                border-radius: 10px;
                text-decoration: none;
            }
        </style>
    </head>
    <body>
        <div class='box'>
            <h2>🫧 Registrasi Berhasil!</h2>
            <p>Selamat bergabung dengan Bubbly Wash.</p>
            <p>Akun kamu sudah berhasil dibuat.</p>
            <a href='index.php'>Login Sekarang</a>
        </div>
    </body>
    </html>
    ";
} else {
    if (mysqli_errno($db) == 1062) {
        echo "Username atau email sudah digunakan. Silakan gunakan yang lain.";
    } else {
        echo "Registrasi gagal: " . htmlspecialchars(mysqli_stmt_error($stmt));
    }
}

mysqli_stmt_close($stmt);
?>
