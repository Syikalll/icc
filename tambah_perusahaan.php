<?php
session_start();

// load config dan buka koneksi via config.php (salinan dari config.example.php)
$cfg = require __DIR__ . '/config.php';

date_default_timezone_set($cfg['app']['timezone'] ?? 'Asia/Jakarta');

$conn = new mysqli(
  $cfg['db']['host'],
  $cfg['db']['user'],
  $cfg['db']['pass'],
  $cfg['db']['name']    // <- yang benar 'name', bukan 'ibbicareercenter'
);
if ($conn->connect_error) {
  die("Koneksi gagal: " . $conn->connect_error);
}
$conn->set_charset($cfg['db']['charset'] ?? 'utf8mb4');

// cek login admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// koneksi database
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";
$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

// helpers
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function err($s){ return '<div class="alert alert-danger">'.$s.'</div>'; }
function column_exists(mysqli $c, string $table, string $col): bool {
  $q="SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=? LIMIT 1";
  $st=$c->prepare($q); if(!$st) return false;
  $st->bind_param("ss",$table,$col); $st->execute();
  $r=$st->get_result(); $ok = $r && $r->num_rows>0; $st->close();
  return $ok;
}

$error = '';
$success = isset($_GET['msg']) && $_GET['msg']==='success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // input
    $perusahaan = trim($_POST['perusahaan'] ?? '');
    $bidang     = trim($_POST['bidang'] ?? '');
    $alamat     = trim($_POST['alamat'] ?? '');
    $no_telp    = trim($_POST['no_telp'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $username   = trim($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';

    // validasi
    if ($perusahaan === '' || $bidang === '' || $alamat === '' || $no_telp === '' || $email === '' || $username === '' || $password === '') {
        $error = "Semua field wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } else {
        // mulai transaksi
        $conn->begin_transaction();
        try {
            // 1) AMBIL/Buat user di tabel users
            // cek apakah email sudah ada
            $user_id = 0;

            $stC = $conn->prepare("SELECT id FROM users WHERE email=? LIMIT 1");
            if (!$stC) throw new Exception("SQL error: ".$conn->error);
            $stC->bind_param("s", $email);
            $stC->execute();
            $resC = $stC->get_result();
            if ($resC && $resC->num_rows>0) {
                $user_id = (int)$resC->fetch_assoc()['id'];
            }
            $stC->close();

            if ($user_id === 0) {
                // buat user baru
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stU = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'perusahaan')");
                if (!$stU) throw new Exception("SQL error: ".$conn->error);
                $stU->bind_param("sss", $username, $email, $hash);
                if (!$stU->execute()) throw new Exception("Gagal simpan user: ".$stU->error);
                $user_id = $stU->insert_id;
                $stU->close();
            } else {
                // user sudah ada → pastikan role-nya 'perusahaan' (opsional)
                $stUp = $conn->prepare("UPDATE users SET role='perusahaan' WHERE id=?");
                if ($stUp) { $stUp->bind_param("i",$user_id); $stUp->execute(); $stUp->close(); }
            }

            if ($user_id <= 0) throw new Exception("User ID tidak valid setelah proses akun.");

            // 2) INSERT ke tabel perusahaan dengan user_id (FK)
            // pastikan nama kolom sesuai skema: (user_id, nama_perusahaan, bidang, alamat, no_telepon, email)
            $stP = $conn->prepare("
                INSERT INTO perusahaan (user_id, nama_perusahaan, bidang, alamat, no_telepon, email)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            if (!$stP) throw new Exception("SQL error: ".$conn->error);
            $stP->bind_param("isssss", $user_id, $perusahaan, $bidang, $alamat, $no_telp, $email);
            if (!$stP->execute()) throw new Exception("Gagal simpan perusahaan: ".$stP->error);
            $perusahaan_id = $stP->insert_id;
            $stP->close();

            // 3) (opsional) set users.related_id = perusahaan_id jika kolomnya ada
            if (column_exists($conn, 'users', 'related_id')) {
                $stR = $conn->prepare("UPDATE users SET related_id=? WHERE id=?");
                if ($stR) { $stR->bind_param("ii", $perusahaan_id, $user_id); $stR->execute(); $stR->close(); }
            }

            $conn->commit();
            header("Location: admin_perusahaan.php?msg=success"); exit;

        } catch (Exception $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Tambah Perusahaan</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_admin.php">Admin IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="admin_mahasiswa.php">Mahasiswa</a></li>
        <li class="nav-item"><a class="nav-link active" href="admin_perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_profil.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container mt-4">
  <h2>Tambah Perusahaan</h2>

  <?php
    if (!empty($error)) echo err(h($error));
    if (!empty($success)) echo '<div class="alert alert-success">Berhasil menambah perusahaan.</div>';
  ?>

  <form method="POST" class="card p-3">
    <div class="mb-3">
      <label class="form-label">Nama Perusahaan</label>
      <input type="text" name="perusahaan" class="form-control" required>
    </div>
    <div class="mb-3">
      <label class="form-label">Bidang</label>
      <input type="text" name="bidang" class="form-control" required>
    </div>
    <div class="mb-3">
      <label class="form-label">Alamat</label>
      <textarea name="alamat" class="form-control" required></textarea>
    </div>
    <div class="mb-3">
      <label class="form-label">No Telepon</label>
      <input type="text" name="no_telp" class="form-control" required>
    </div>
    <div class="mb-3">
      <label class="form-label">Email</label>
      <input type="email" name="email" class="form-control" required>
    </div>

    <hr>
    <h6 class="mb-3">Akun Login Perusahaan</h6>
    <div class="mb-3">
      <label class="form-label">Username</label>
      <input type="text" name="username" class="form-control" required>
    </div>
    <div class="mb-3">
      <label class="form-label">Password</label>
      <input type="password" name="password" class="form-control" required>
      <div class="form-text">Password akan di-hash (bcrypt) sebelum disimpan.</div>
    </div>

    <div class="d-flex gap-2">
      <button type="submit" class="btn btn-success">Simpan</button>
      <a href="admin_perusahaan.php" class="btn btn-secondary">Kembali</a>
    </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
