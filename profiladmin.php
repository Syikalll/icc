<?php
session_start();

// (opsional saat debug)
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

// pastikan hanya admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// ambil user_id dari session (sesuaikan dengan sistem login Anda)
$current_user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

// koneksi DB
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";
$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) { die("Koneksi gagal: " . $conn->connect_error); }
$conn->set_charset('utf8mb4');

// ---- KONFIGURASI ----
// Ganti sesuai nama tabel sebenarnya jika berbeda.
// Dari screenshot diasumsikan tabel bernama `profil_admin`.
$TABLE_NAME = "profil_admin";

// ambil data profil milik current user; jika user_id tidak ada di session, fallback ke baris pertama
$profile = null;
if ($current_user_id > 0) {
    $stmt = $conn->prepare("SELECT id, user_id, nama, email, jabatan, created_at FROM {$TABLE_NAME} WHERE user_id = ? LIMIT 1");
    $stmt->bind_param("i", $current_user_id);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} else {
    $res = $conn->query("SELECT id, user_id, nama, email, jabatan, created_at FROM {$TABLE_NAME} ORDER BY id ASC LIMIT 1");
    if ($res) $profile = $res->fetch_assoc();
}

// handle submit
$msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // jika session tidak punya user_id, izinkan input manual user_id
    $user_id = $current_user_id > 0 ? $current_user_id : (int)($_POST['user_id'] ?? 0);
    $nama    = trim($_POST['nama'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $jabatan = trim($_POST['jabatan'] ?? '');

    if ($user_id <= 0 || $nama === '') {
        $err = "Field 'user_id' dan 'nama' wajib diisi.";
    } else {
        if ($profile) {
            // UPDATE
            $stmt = $conn->prepare("
                UPDATE {$TABLE_NAME}
                   SET nama = ?, email = NULLIF(?, ''), jabatan = NULLIF(?, '')
                 WHERE user_id = ?
                LIMIT 1
            ");
            $stmt->bind_param("sssi", $nama, $email, $jabatan, $user_id);
            if ($stmt->execute()) {
                $msg = "Profil berhasil diperbarui.";
            } else {
                $err = "Gagal update: " . $stmt->error;
            }
            $stmt->close();
        } else {
            // INSERT
            $stmt = $conn->prepare("
                INSERT INTO {$TABLE_NAME} (user_id, nama, email, jabatan, created_at)
                VALUES (?, ?, NULLIF(?, ''), NULLIF(?, ''), NOW())
            ");
            $stmt->bind_param("isss", $user_id, $nama, $email, $jabatan);
            if ($stmt->execute()) {
                $msg = "Profil berhasil dibuat.";
            } else {
                $err = "Gagal simpan: " . $stmt->error;
            }
            $stmt->close();
        }

        // refresh data terbaru
        $stmt = $conn->prepare("SELECT id, user_id, nama, email, jabatan, created_at FROM {$TABLE_NAME} WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $profile = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // jika sebelumnya tidak ada session user_id, set agar konsisten sesudah insert
        if ($current_user_id === 0) {
            $_SESSION['user_id'] = $user_id;
            $current_user_id = $user_id;
        }
    }
}

// helper
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl($s){ if(!$s) return '-'; $t=strtotime($s); return $t?date('d M Y H:i', $t):h($s); }
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Profil Admin</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_admin.php">Admin IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="admin_mahasiswa.php">Mahasiswa</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link active" href="profiladmin.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-4">
  <h1 class="h4 mb-3">Profil Admin</h1>

  <?php if($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <div class="row">
    <div class="col-lg-7">
      <form method="post" class="card p-3">
        <?php if ($current_user_id === 0): ?>
          <div class="mb-3">
            <label class="form-label">User ID</label>
            <input type="number" name="user_id" class="form-control" value="<?= h($profile['user_id'] ?? '') ?>" required>
            <div class="form-text">Karena session tidak memiliki user_id, isi manual di sini.</div>
          </div>
        <?php else: ?>
          <div class="mb-3">
            <label class="form-label">User ID</label>
            <input type="text" class="form-control" value="<?= h($current_user_id) ?>" disabled>
          </div>
        <?php endif; ?>

        <div class="mb-3">
          <label class="form-label">Nama</label>
          <input type="text" name="nama" class="form-control" value="<?= h($profile['nama'] ?? '') ?>" required>
        </div>

        <div class="mb-3">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" value="<?= h($profile['email'] ?? '') ?>" placeholder="opsional">
        </div>

        <div class="mb-3">
          <label class="form-label">Jabatan</label>
          <input type="text" name="jabatan" class="form-control" value="<?= h($profile['jabatan'] ?? '') ?>" placeholder="opsional">
        </div>

        <div class="d-flex gap-2">
          <button class="btn btn-primary" type="submit">Simpan</button>
          <a href="main_admin.php" class="btn btn-secondary">Kembali</a>
        </div>
      </form>
    </div>

    <div class="col-lg-5">
      <div class="card p-3">
        <h2 class="h6">Ringkasan (sesuai tabel)</h2>
        <table class="table table-sm table-bordered mb-0">
          <tbody>
            <tr><th style="width:160px;">id</th><td><?= h($profile['id'] ?? '-') ?></td></tr>
            <tr><th>user_id</th><td><?= h($profile['user_id'] ?? ($current_user_id ?: '-')) ?></td></tr>
            <tr><th>nama</th><td><?= h($profile['nama'] ?? '-') ?></td></tr>
            <tr><th>email</th><td><?= h($profile['email'] ?? '-') ?></td></tr>
            <tr><th>jabatan</th><td><?= h($profile['jabatan'] ?? '-') ?></td></tr>
            <tr><th>created_at</th><td><?= isset($profile['created_at']) ? tgl($profile['created_at']) : '-' ?></td></tr>
          </tbody>
        </table>
        <div class="text-muted small
