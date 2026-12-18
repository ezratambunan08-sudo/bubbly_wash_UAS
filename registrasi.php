<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daftar | Bubbly Wash</title>

<style>
* {
    box-sizing: border-box;
    font-family: 'Segoe UI', sans-serif;
}

body {
    margin: 0;
    padding: 30px 15px;
    min-height: 100vh;
    background: linear-gradient(135deg, #eaf6ff, #cce7fa);
    display: flex;
    justify-content: center;
    align-items: center;
}

.container {
    width: 100%;
    max-width: 550px;
    background: white;
    padding: 40px;
    border-radius: 22px;
    box-shadow: 0 12px 35px rgba(73,126,165,.15);
}

h1 {
    color: #37658b;
    text-align: center;
    margin-bottom: 8px;
}

.subtitle {
    color: #91a7b9;
    text-align: center;
    margin-bottom: 28px;
}

label {
    display: block;
    color: #587991;
    font-weight: 600;
    margin-bottom: 7px;
}

input, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d6e8f5;
    border-radius: 10px;
    margin-bottom: 18px;
    background: #f8fcff;
    font-size: 14px;
}

textarea {
    resize: vertical;
    min-height: 75px;
}

button {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 10px;
    background: #77b5df;
    color: white;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #568fb9;
}

a {
    color: #4e91bd;
    text-decoration: none;
    font-weight: bold;
}

.footer {
    text-align: center;
    margin-top: 22px;
    color: #8197a8;
}
</style>
</head>

<body>

<div class="container">

    <h1>🫧 Join Bubbly Wash!</h1>
    <p class="subtitle">Create your account and enjoy fresh clothes ♡</p>

    <form action="proses_registrasi.php" method="POST">

        <label>Nama Lengkap</label>
        <input type="text" name="nama_lengkap"
               placeholder="Masukkan nama lengkap" required>

        <label>Username</label>
        <input type="text" name="username"
               placeholder="Buat username" required>

        <label>Email</label>
        <input type="email" name="email"
               placeholder="Masukkan email" required>

        <label>Nomor HP</label>
        <input type="tel" name="no_hp"
               placeholder="Masukkan nomor HP" required>

        <label>Alamat</label>
        <textarea name="alamat"
                  placeholder="Masukkan alamat"></textarea>

        <label>Password</label>
        <input type="password" name="password"
               placeholder="Buat password" minlength="8" required>

        <label>Konfirmasi Password</label>
        <input type="password" name="konfirmasi_password"
               placeholder="Ulangi password" minlength="8" required>

        <button type="submit">Daftar Sekarang ♡</button>

    </form>

    <div class="footer">
        Sudah punya akun?
        <a href="index.php">Login di sini</a>
    </div>

</div>

</body>
</html>
