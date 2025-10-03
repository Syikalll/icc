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
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
  header("Location: login.php"); exit;
}

$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn = new mysqli($host,$user,$pass,$db);
if ($conn->connect_error) { die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

/* Helpers */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function prepare_or_die(mysqli $c, string $sql){
  $st = $c->prepare($sql);
  if(!$st){ die("SQL error: ".$c->error."<br>SQL: <code>".h($sql)."</code>"); }
  return $st;
}

/* Ambil ID perusahaan */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { die("ID tidak valid."); }

/* Ambil data perusahaan */
$st = prepare_or_die($conn, "SELECT id, user_id, nama_perusahaan, bidang, alamat, no_telepon, email, created_at FROM perusahaan WHERE id=? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$perusahaan = $st->get_result()->fetch_assoc();
$st->close();
if (!$perusahaan) { die("Data perusahaan tidak ditemukan."); }

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $nama_perusahaan = trim($_POST['nama_perusahaan'] ?? '');
  $bidang          = trim($_POST['bidang'] ?? '');
  $alamat          = trim($_POST['alamat'] ?? '');
  $no_telepon      = trim($_POST['no_telepon'] ?? '');
  $email           = trim($_POST['email'] ?? '');

  if ($nama_perusahaan === '') {
    $err = "Nama perusahaan wajib diisi.";
  } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $err = "Format email tidak valid.";
  }

  // kosong -> NULL untuk kolom opsional
  $email      = ($email==='') ? null : $email;
  $bidang     = ($bidang==='') ? null : $bidang;
  $alamat     = ($alamat==='') ? null : $alamat;
  $no_telepon = ($no_telepon==='') ? null : $no_telepon;

  if (!$err) {
    $sql = "UPDATE perusahaan 
            SET nama_perusahaan=?, bidang=?, alamat=?, no_telepon=?, email=? 
            WHERE id=? LIMIT 1";
    $st = prepare_or_die($conn, $sql);
    $st->bind_param("sssssi", $nama_perusahaan, $bidang, $alamat, $no_telepon, $email, $id);
    if ($st->execute()) {
      header("Location: admin_perusahaan.php?msg=Perusahaan+berhasil+diupdate");
      exit;
    } else {
      $err = "Gagal update: ".$st->error;
    }
    $st->close();
  }

  // jika error, isi ulang agar tetap tampil di form
  if ($err) {
    $perusahaan['nama_perusahaan'] = $nama_perusahaan;
    $perusahaan['bidang']          = $bidang;
    $perusahaan['alamat']          = $alamat;
    $perusahaan['no_telepon']      = $no_telepon;
    $perusahaan['email']           = $email;
  }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Edit Perusahaan</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<!-- NAVBAR Admin -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_admin.php">Admin IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div id="navMain" class="collapse navbar-collapse">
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

<div class="container py-4">
  <h1 class="h4 mb-3">Edit Perusahaan</h1>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <form method="post" class="card p-3">
    <div class="row g-3">
      <div class="col-md-8">
        <label class="form-label">Nama Perusahaan*</label>
        <input type="text" name="nama_perusahaan" class="form-control" value="<?= h($perusahaan['nama_perusahaan']) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label">Bidang</label>
        <input type="text" name="bidang" class="form-control" value="<?= h($perusahaan['bidang'] ?? '') ?>">
      </div>

      <div class="col-md-6">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" value="<?= h($perusahaan['email'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">No. Telepon</label>
        <input type="text" name="no_telepon" class="form-control" value="<?= h($perusahaan['no_telepon'] ?? '') ?>">
      </div>

      <div class="col-12">
        <label class="form-label">Alamat</label>
        <textarea name="alamat" rows="3" class="form-control"><?= h($perusahaan['alamat'] ?? '') ?></textarea>
      </div>

      <div class="col-12">
        <small class="text-muted">
          ID: <?= (int)$perusahaan['id'] ?><?php if(!empty($perusahaan['user_id'])): ?> · User ID: <?= (int)$perusahaan['user_id'] ?><?php endif; ?>
          <?php if(!empty($perusahaan['created_at'])): ?> · Dibuat: <?= h($perusahaan['created_at']) ?><?php endif; ?>
        </small>
      </div>
    </div>

    <div class="d-flex gap-2 mt-3">
      <a href="admin_perusahaan.php" class="btn btn-secondary">Kembali</a>
      <button class="btn btn-primary" type="submit">Simpan</button>
    </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
