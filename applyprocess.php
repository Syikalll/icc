<?php
session_start();

// Pastikan hanya mahasiswa / alumni yang bisa apply
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['mahasiswa', 'alumni'])) {
    die("Akses ditolak! Hanya mahasiswa atau alumni yang bisa melamar.");
}

// Koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";
$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// Ambil data dari form
$pekerjaan_id  = $_POST['pekerjaan_id'] ?? null;
$perusahaan_id = $_POST['perusahaan_id'] ?? null;
$user_id       = $_SESSION['user_id']; // dari login

if (!$pekerjaan_id || !$perusahaan_id) {
    die("Data lamaran tidak lengkap.");
}

// Upload file lamaran (CV)
$fileName = null;
if (isset($_FILES['file']) && $_FILES['file']['error'] == 0) {
    $uploadDir = "uploads/lamaran/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $fileName = time() . "_" . basename($_FILES['file']['name']);
    $targetPath = $uploadDir . $fileName;

    if (!move_uploaded_file($_FILES['file']['tmp_name'], $targetPath)) {
        die("Gagal upload file lamaran.");
    }
} else {
    die("File lamaran wajib diupload!");
}

// Simpan ke database
$sql = "INSERT INTO lamaran (pekerjaan_id, perusahaan_id, user_id, file, tanggal)
        VALUES (?, ?, ?, ?, NOW())";

$stmt = $conn->prepare($sql);
$stmt->bind_param("iiis", $pekerjaan_id, $perusahaan_id, $user_id, $fileName);

if ($stmt->execute()) {
    // redirect ke profil mahasiswa / alumni
    header("Location: profil.php?status=success");
    exit();
} else {
    die("Error simpan database: " . $conn->error);
}
