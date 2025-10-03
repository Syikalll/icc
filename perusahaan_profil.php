<?php
session_start();

// Hanya perusahaan yang boleh akses
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'perusahaan') {
  header("Location: login.php"); exit;
}

// Koneksi DB
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn = new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

// Helper
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function prepare_or_die(mysqli $c,string $sql){
  $st=$c->prepare($sql);
  if(!$st){ die("SQL error: ".$c->error."<br>SQL: <code>".h($sql)."</code>"); }
  return $st;
}
function valid_phone($s){
  $s = preg_replace('/\s+/', '', (string)$s);
  return $s==='' || preg_match('/^[0-9+\-().]{6,20}$/', $s);
}

// Ambil user_id dari sesi
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) { die("Sesi user tidak valid."); }

// Ambil profil perusahaan (berdasarkan user_id)
$st = prepare_or_die($conn, "SELECT `id`, `nama_perusahaan`, `bidang`, `alamat`, `no_telepon`, `email`, `created_at`
                             FROM `perusahaan` WHERE `user_id`=? LIMIT 1");
$st->bind_param("i", $user_id);
$st->execute();
$perusahaan = $st->get_result()->fetch_assoc();
$st->close();

$msg = $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Ambil input
  $nama_perusahaan = trim($_POST['nama_perusahaan'] ?? '');
  $bidang          = trim($_POST['bidang'] ?? '');
  $alamat          = trim($_POST['alamat'] ?? '');
  $email           = trim($_POST['email'] ?? '');
  $no_telepon      = trim($_POST['no_telepon'] ?? '');

  // Validasi sederhana
  if ($nama_perusahaan === '') {
    $err = "Nama perusahaan wajib diisi.";
  } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $err = "Format email tidak valid.";
  } elseif (!valid_phone($no_telepon)) {
    $err = "Format nomor telepon tidak valid.";
  }

  // Simpan
  if (!$err) {
    if ($perusahaan) {
      // Update
      $sql = "UPDATE `perusahaan`
              SET `nama_perusahaan`=?, `bidang`=?, `alamat`=?, `no_telepon`=?, `email`=?
              WHERE `id`=? AND `user_id`=? LIMIT 1";
      $st = prepare_or_die($conn, $sql);
      $id_perusahaan = (int)$perusahaan['id'];
      $st->bind_param("sssssii", $nama_perusahaan, $bidang, $alamat, $no_telepon, $email, $id_perusahaan, $user_id);
      if ($st->execute() && $st->affected_rows >= 0) {
        $msg = "Profil perusahaan berhasil diperbarui.";
      } else {
        $err = "Gagal memperbarui profil: ".$st->error;
      }
      $st->close();
    } else {
      // Insert (buat baru)
      $sql = "INSERT INTO `perusahaan`
              (`user_id`, `nama_perusahaan`, `bidang`, `alamat`, `no_telepon`, `email`, `created_at`)
              VALUES (?,?,?,?,?,?, NOW())";
      $st = prepare_or_die($conn, $sql);
      $st->bind_param("isssss", $user_id, $nama_perusahaan, $bidang, $alamat, $no_telepon, $email);
      if ($st->execute()) {
        $msg = "Profil perusahaan berhasil dibuat.";
        // Ambil ulang data terbaru
        $new_id = $st->insert_id;
        $perusahaan = [
          'id' => $new_id,
          'nama_perusahaan' => $nama_perusahaan,
          'bidang' => $bidang,
          'alamat' => $alamat,
          'no_telepon' => $no_telepon,
          'email' => $email,
          'created_at' => date('Y-m-d H:i:s')
        ];
      } else {
        $err = "Gagal menyimpan profil: ".$st->error;
      }
      $st->close();
    }
  }
}

// Isi default form
$nama_perusahaan_val = $perusahaan['nama_perusahaan'] ?? '';
$bidang_val          = $perusahaan['bidang'] ?? '';
$alamat_val          = $perusahaan['alamat'] ?? '';
$email_val           = $perusahaan['email'] ?? '';
$no_telepon_val      = $perusahaan['no_telepon'] ?? '';
$created_at_val      = $perusahaan['created_at'] ?? null;

?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Profil Perusahaan</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_perusahaan.php">IBBI Career Center - Perusahaan</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="main_perusahaan.php">Dashboard</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan_pekerjaan.php">Lowongan</a></li>
        <li class="nav-item"><a class="nav-link" href="perusahaan_pelamar.php">Pelamar</a></li>
        <li class="nav-item"><a class="nav-link active" href="perusahaan_profil.php">Profil Perusahaan</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h5 mb-1">Profil Perusahaan</h1>
      <?php if($created_at_val): ?>
        <div class="text-muted small">Terdaftar sejak: <?= h($created_at_val) ?></div>
      <?php endif; ?>
    </div>
    <a class="btn btn-secondary" href="main_perusahaan.php">Kembali</a>
  </div>

  <?php if($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <form method="post" class="card p-3">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Nama Perusahaan*</label>
        <input type="text" name="nama_perusahaan" class="form-control" value="<?= h($nama_perusahaan_val) ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label">Bidang</label>
        <input type="text" name="bidang" class="form-control" placeholder="Mis. IT, Finance, Marketing" value="<?= h($bidang_val) ?>">
      </div>
      <div class="col-md-12">
        <label class="form-label">Alamat</label>
        <textarea name="alamat" class="form-control" rows="3"><?= h($alamat_val) ?></textarea>
      </div>
      <div class="col-md-6">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" value="<?= h($email_val) ?>" placeholder="hr@perusahaan.com">
      </div>
      <div class="col-md-6">
        <label class="form-label">No. Telepon</label>
        <input type="text" name="no_telepon" class="form-control" value="<?= h($no_telepon_val) ?>" placeholder="08123456789">
      </div>
    </div>

    <div class="d-flex gap-2 mt-3">
      <button class="btn btn-primary" type="submit">Simpan</button>
      <a class="btn btn-outline-secondary" href="perusahaan_profil.php">Reset</a>
    </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
