<?php
session_start();
require_once 'dbconnection.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

$sql = "SELECT id_user, nama_lengkap, username, password, role
        FROM users WHERE username = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $username);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

if ($user && password_verify($password, $user['password'])) {

    session_regenerate_id(true);

    $_SESSION['id_user'] = $user['id_user'];
    $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
    $_SESSION['user_login'] = $user['username'];
    $_SESSION['user_role'] = $user['role'];

    if ($user['role'] === 'admin') {
    header("Location: dashboard.php");
    } else {
        header("Location: dashboard_pelanggan.php");
    }

    exit;
}

$_SESSION['error'] = "Username atau password salah!";
header("Location: index.php");
exit;
?>
