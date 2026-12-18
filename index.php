<?php
session_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Bubbly Wash</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', sans-serif;
        }

        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #eaf6ff, #cce7fa);
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 25px;
        }

        .container {
            width: 100%;
            max-width: 950px;
            min-height: 550px;
            background: white;
            border-radius: 25px;
            display: flex;
            overflow: hidden;
            box-shadow: 0 15px 40px rgba(73, 126, 165, 0.15);
        }

        .left {
            width: 50%;
            background: #eaf6ff;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 35px;
            text-align: center;
        }

        .left img {
            width: 90%;
            max-width: 340px;
            object-fit: contain;
        }

        .left h1 {
            color: #37658b;
            font-size: 32px;
            margin-top: 15px;
        }

        .left h3 {
            color: #78a6ca;
            margin-top: 8px;
            font-weight: 500;
        }

        .left p {
            color: #8298a9;
            margin-top: 18px;
        }

        .right {
            width: 50%;
            padding: 65px 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .right h2 {
            color: #37658b;
            font-size: 30px;
            margin-bottom: 10px;
        }

        .subtitle {
            color: #91a7b9;
            margin-bottom: 35px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            color: #587991;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .form-group input {
            width: 100%;
            padding: 14px;
            border: 1px solid #d6e8f5;
            border-radius: 12px;
            outline: none;
            font-size: 14px;
            background: #f8fcff;
        }

        .form-group input:focus {
            border-color: #77b5df;
        }

        .btn-login {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 12px;
            background: #77b5df;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 10px;
        }

        .btn-login:hover {
            background: #568fb9;
        }

        .register {
            text-align: center;
            margin-top: 25px;
            color: #8197a8;
            font-size: 14px;
        }

        .register a {
            color: #4e91bd;
            font-weight: bold;
            text-decoration: none;
        }

        @media (max-width: 700px) {
            .container {
                flex-direction: column;
            }

            .left, .right {
                width: 100%;
            }

            .left {
                padding: 25px;
            }

            .left img {
                max-width: 200px;
            }

            .right {
                padding: 35px 25px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="left">
        <img src="assets/maskot-bubbly.webp" alt="Maskot Bubbly Wash">

        <h1>🫧 Bubbly Wash</h1>
        <h3>Fresh Clothes, Happy Days!</h3>
        <p>Laundry made lovely ♡</p>
    </div>

    <div class="right">
        <h2>Welcome Back!</h2>
        <?php if (isset($_SESSION['error'])): ?>
    <p style="color: #c0392b; margin: 15px 0;">
        <?= htmlspecialchars($_SESSION['error']) ?>
    </p>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>
        <p class="subtitle">Let's make your clothes fresh again ♡</p>

        <form action="proses_login.php" method="POST">

            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username"
                       placeholder="Masukkan username"
                       required>
            </div>

            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password"
                       placeholder="Masukkan password"
                       required>
            </div>

            <button type="submit" class="btn-login">
                Login
            </button>

        </form>

        <div class="register">
            Belum punya akun?
            <a href="registrasi.php">Daftar Sekarang</a>
        </div>
    </div>

</div>

</body>
</html>
