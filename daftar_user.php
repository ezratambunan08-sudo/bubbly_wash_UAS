<?php
// Menyusun data beberapa pengguna ke dalam array multidimensi
$daftar_user = array(
    array("nama" => "John Doe", "email" => "john@mail.com", "role" => "Admin"),
    array("nama" => "Siti Aminah", "email" => "siti@mail.com", "role" => "Dokter")
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daftar Pengguna</title>
</head>
<body>
    <h2>Daftar Pengguna</h2>

    <!-- Membuat tabel HTML -->
    <table border="1" cellpadding="6" cellspacing="0">
        <tr>
            <th>No</th>
            <th>Nama</th>
            <th>Email</th>
            <th>Role</th>
        </tr>

        <!-- Membaca array $daftar_user baris demi baris -->
        <?php foreach ($daftar_user as $i => $user) { ?>
        <tr>
            <td><?= $i + 1 ?></td>
            <td><?= $user["nama"] ?></td>
            <td><?= $user["email"] ?></td>
            <td><?= $user["role"] ?></td>
        </tr>
        <?php } ?>
    </table>
</body>
</html>