<?php
// 1. Memulai ingatan server (session) jika belum aktif
function mulai_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

// 2. Menyimpan pesan sementara (flash message), misalnya: "Password salah!"
function set_flash(string $pesan): void {
    mulai_session();
    $_SESSION['flash_msg'] = $pesan;
}

// 3. Menampilkan pesan sementara ke layar, lalu langsung menghapusnya
function tampilkan_flash(): void {
    mulai_session();
    if (isset($_SESSION['flash_msg'])) {
        echo "<p style='color:red;'>".$_SESSION['flash_msg']."</p>";
        unset($_SESSION['flash_msg']);
    }
}

// 4. Mengambil nilai setelah tanda sama dengan (=)
// Contoh: dari "email=john@mail.com" diambil "john@mail.com"
function ambil_nilai(string $teks): string {
    $bagian = explode("=", $teks);
    return $bagian[1];
}

// 5. Mencatat setiap aktivitas pengguna ke berkas teks "log_aktivitas.txt"
function catat_log(string $jenis, array $data): void {
    $baris = date('Y-m-d H:i:s')." ".$jenis;
    foreach ($data as $key => $value) {
        $baris .= " ".$key."=".$value;
    }
    file_put_contents("log_aktivitas.txt", $baris . PHP_EOL, FILE_APPEND);
}
?>