<?php
require_once 'classes.php';

class UserDAO {
    private $dbconn;

    // Pass objek koneksi database saat instance dibuat
    public function __construct($dbconn) {
        $this->dbconn = $dbconn;
    }

    // Fungsi untuk mendaftarkan user baru
    public function register(string $username, string $password, string $role = 'User'): bool {
        $hashed_password = password_hash($password, PASSWORD_BCRYPT);
        $query  = "INSERT INTO users (username, password, role) VALUES ($1, $2, $3)";
        $result = @pg_query_params($this->dbconn, $query, array($username, $hashed_password, $role));

        return $result ? true : false;
    }

    // Fungsi untuk autentikasi/login user
    public function authenticate(string $username, string $password): ?User {
        $query  = "SELECT * FROM users WHERE username = $1";
        $result = @pg_query_params($this->dbconn, $query, array($username));

        if ($result && pg_num_rows($result) > 0) {
            $data = pg_fetch_assoc($result);

            if (password_verify($password, $data['password'])) {
                // Mengembalikan objek User jika password cocok
                return new User($data['username'], $data['role']);
            }
        }

        return null;
    }
}
?>