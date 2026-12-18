
<?php
// Koneksi ke database MySQL Bubbly Wash

$host     = "localhost";
$user     = "root";
$password = "Eca_Tbn_040206";
$database = "bubbly_wash";

$conn = mysqli_connect(
    $host,
    $user,
    $password,
    $database
);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");
?>
