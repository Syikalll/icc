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
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

/* Helpers */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function prepare_or_die(mysqli $c,string $sql){
  $st=$c->prepare($sql);
  if(!$st){ die("SQL error: ".$c->error."<br>SQL: <code>".h($sql)."</code>"); }
  return $st;
}

/* Ambil ID */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if($id<=0){ die("ID tidak valid."); }

/* Ambil data mahasiswa */
$st = prepare_or_die($conn, "SELECT id, user_id, nim, email, no_telepon, alamat, nama, tanggal_lahir, jurusan, angkatan, status, created_at FROM mahasiswa WHERE id=? LIMIT 1");
$st->bind_param("i", $id);
$st->execute();
$mhs = $st->get_result()->fetch_assoc();
$st->close();
if(!$mhs){ die("Data mahasiswa tidak ditemukan."); }

$err = '';
if($_SERVER["REQUEST_METHOD"]==="POST"){
  // Field sesuai tabel (huruf kecil)
  $nama          = trim($_POST['nama'] ?? '');
  $nim           = trim($_POST['nim'] ?? '');
  $email         = trim($_POST['email'] ?? '');
  $no_telepon    = trim($_POST['no_telepon'] ?? '');
  $alamat        = trim($_POST['alamat'] ?? '');
  $tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
  $jurusan       = trim($_POST['jurusan'] ?? '');
  $angkatan      = trim($_POST['angkatan'] ?? '');
  $status        = trim($_POST['status'] ?? 'mahasiswa');

  // Validasi
  if($nama==='' || $nim==='' || $jurusan==='' || $angkatan==='' || $status===''){
    $err = "Nama, NIM, Jurusan, Angkatan, dan Status wajib diisi.";
  } elseif($email!=='' && !filter_var($email, FILTER_VALIDATE_EMAIL)){
    $err = "Format email tidak valid.";
  }
  if(!in_array($status, ['mahasiswa','alumni'], true)){
    $status = 'mahasiswa';
  }

  // Kosong -> NULL untuk kolom opsional
  $email         = ($email==='') ? null : $email;
  $no_telepon    = ($no_telepon==='') ? null : $no_telepon;
  $alamat        = ($alamat==='') ? null : $alamat;
  $tanggal_lahir = ($tanggal_lahir==='') ? null : $tanggal_lahir;

  if(!$err){
    $sql = "UPDATE mahasiswa
            SET nim=?, email=?, no_telepon=?, alamat=?, nama=?, tanggal_lahir=?, jurusan=?, angkatan=?, status=?
            WHERE id=? LIMIT 1";
    $st = prepare_or_die($conn, $sql);
    // 9 string + 1 int
    $st->bind_param(
      "ssssssssi",
      $nim, $email, $no_telepon, $alamat, $nama, $tanggal_lahir, $jurusan, $angkatan, $status, $id
    );
    if($st->execute()){
      header("Location: admin_mahasiswa.php?msg=Mahasiswa+berhasil+diupdate");
      exit;
    } else {
      $err = "Gagal update: ".$st->error;
    }
    $st->close();
  }

  // Jika error, isi ulang agar tetap tampak di form
  if($err){
    $mhs['nama']=$nama; $mhs['nim']=$nim; $mhs['email']=$email;
    $mhs['no_telepon']=$no_telepon; $mhs['alamat']=$alamat;
    $mhs['tanggal_lahir']=$tanggal_lahir; $mhs['jurusan']=$jurusan;
    $mhs['angkatan']=$angkatan; $mhs['status']=$status;
  }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Edit Mahasiswa</title>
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
        <li class="nav-item"><a class="nav-link active" href="admin_mahasiswa.php">Mahasiswa</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_profil.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container mt-4">
  <h2 class="mb-3">Edit Mahasiswa</h2>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <form method="post" class="card p-3">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Nama*</label>
        <input type="text" name="nama" class="form-control" value="<?= h($mhs['nama'] ?? '') ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label">NIM*</label>
        <input type="text" name="nim" class="form-control" value="<?= h($mhs['nim'] ?? '') ?>" required>
      </div>

      <div class="col-md-6">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" value="<?= h($mhs['email'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">No. Telepon</label>
        <input type="text" name="no_telepon" class="form-control" value="<?= h($mhs['no_telepon'] ?? '') ?>">
      </div>

      <div class="col-12">
        <label class="form-label">Alamat</label>
        <textarea name="alamat" rows="2" class="form-control"><?= h($mhs['alamat'] ?? '') ?></textarea>
      </div>

      <div class="col-md-4">
        <label class="form-label">Tanggal Lahir</label>
        <input type="date" name="tanggal_lahir" class="form-control" value="<?= h($mhs['tanggal_lahir'] ?? '') ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Jurusan*</label>
        <input type="text" name="jurusan" class="form-control" value="<?= h($mhs['jurusan'] ?? '') ?>" required>
      </div>
      <div class="col-md-2">
        <label class="form-label">Angkatan*</label>
        <input type="text" name="angkatan" class="form-control" value="<?= h($mhs['angkatan'] ?? '') ?>" required>
      </div>
      <div class="col-md-2">
        <label class="form-label">Status*</label>
        <select name="status" class="form-select" required>
          <option value="mahasiswa" <?= ($mhs['status']??'')==='mahasiswa'?'selected':''; ?>>Mahasiswa</option>
          <option value="alumni"     <?= ($mhs['status']??'')==='alumni'?'selected':''; ?>>Alumni</option>
        </select>
      </div>
    </div>

    <div class="d-flex gap-2 mt-3">
      <button type="submit" class="btn btn-success">Update</button>
      <a href="admin_mahasiswa.php" class="btn btn-secondary">Kembali</a>
    </div>

    <?php if(!empty($mhs['created_at'])): ?>
      <div class="mt-3">
        <small class="text-muted">Dibuat: <?= h($mhs['created_at']) ?></small>
      </div>
    <?php endif; ?>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
