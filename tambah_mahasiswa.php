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

// Hanya admin
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
  header("Location: login.php"); exit;
}

// Koneksi
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

// Helpers
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function prepare_or_die(mysqli $c,string $sql){
  $st=$c->prepare($sql);
  if(!$st){ die("SQL error: ".$c->error."<br>SQL: <code>".h($sql)."</code>"); }
  return $st;
}
function column_exists(mysqli $c, string $table, string $col): bool{
  $q="SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=? LIMIT 1";
  $st=$c->prepare($q); if(!$st) return false;
  $st->bind_param("ss",$table,$col); $st->execute();
  $r=$st->get_result(); $ok = $r && $r->num_rows>0; $st->close(); return $ok;
}

/**
 * Buat atau ambil user untuk mahasiswa/alumni.
 * - Cari dulu by email (jika ada), jika tidak ada cari by username.
 * - Jika belum ada, buat baru: username=nim (atau dari email), password=hash(nim), role sesuai status.
 * - Kembalikan users.id
 */
function ensure_user_for_student(mysqli $conn, ?string $email, string $nim, string $status): int {
  $email = $email ? trim($email) : null;
  $username_base = $nim !== '' ? $nim : ($email ? explode('@',$email)[0] : ('mhs'.time()));

  // 1) Coba cari by email
  if ($email){
    $st = prepare_or_die($conn, "SELECT id FROM users WHERE email=? LIMIT 1");
    $st->bind_param("s",$email);
    $st->execute(); $res=$st->get_result();
    if($res && $res->num_rows>0){ $id=(int)$res->fetch_assoc()['id']; $st->close(); return $id; }
    $st->close();
  }

  // 2) Coba cari by username
  $st = prepare_or_die($conn, "SELECT id FROM users WHERE username=? LIMIT 1");
  $st->bind_param("s",$username_base);
  $st->execute(); $res=$st->get_result();
  if($res && $res->num_rows>0){ $id=(int)$res->fetch_assoc()['id']; $st->close(); return $id; }
  $st->close();

  // 3) Buat user baru
  $username = $username_base;
  // Pastikan username unik (jaga2)
  $suffix = 1;
  while (true) {
    $chk = prepare_or_die($conn,"SELECT 1 FROM users WHERE username=? LIMIT 1");
    $chk->bind_param("s",$username);
    $chk->execute(); $chk->store_result();
    if($chk->num_rows===0){ $chk->close(); break; }
    $chk->close();
    $suffix++;
    $username = $username_base.$suffix;
  }

  // Email final (jika NULL, buat dummy agar tidak NULL kalau users.email NOT NULL)
  $email_final = $email ?: ($username.'@noemail.local');
  $password_plain = ($nim !== '' ? $nim : 'pass'.substr(md5(uniqid('',true)),0,6));
  $password_hash = password_hash($password_plain, PASSWORD_BCRYPT);

  $st = prepare_or_die($conn, "INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
  $st->bind_param("ssss", $username, $email_final, $password_hash, $status /* 'mahasiswa' atau 'alumni' */);
  if(!$st->execute()){
    $err = $st->error; $st->close();
    die("Gagal membuat user: ".$err);
  }
  $user_id = $st->insert_id;
  $st->close();

  return (int)$user_id;
}

// Default nilai form
$nama=""; $nim=""; $email=""; $jurusan=""; $angkatan=""; $status="mahasiswa";
$tanggal_lahir=""; $no_telepon=""; $alamat="";
$err="";

if($_SERVER["REQUEST_METHOD"]==="POST"){
  // Ambil dari form
  $nama          = trim($_POST['nama'] ?? '');
  $nim           = trim($_POST['nim'] ?? '');
  $email         = trim($_POST['email'] ?? '');
  $jurusan       = trim($_POST['jurusan'] ?? '');
  $angkatan      = trim($_POST['angkatan'] ?? '');
  $status        = trim($_POST['status'] ?? 'mahasiswa'); // 'mahasiswa' atau 'alumni'
  $tanggal_lahir = trim($_POST['tanggal_lahir'] ?? '');
  $no_telepon    = trim($_POST['no_telepon'] ?? '');
  $alamat        = trim($_POST['alamat'] ?? '');

  // Validasi sederhana
  if($nama==='' || $nim==='' || $jurusan==='' || $angkatan==='' || $status===''){
    $err = "Nama, NIM, Jurusan, Angkatan, dan Status wajib diisi.";
  } elseif($email!=='' && !filter_var($email, FILTER_VALIDATE_EMAIL)){
    $err = "Format email tidak valid.";
  }

  // Konversi string kosong -> NULL untuk kolom opsional
  $email_null         = ($email==='') ? null : $email;
  $no_telepon_null    = ($no_telepon==='') ? null : $no_telepon;
  $alamat_null        = ($alamat==='') ? null : $alamat;
  $tanggal_lahir_null = ($tanggal_lahir==='') ? null : $tanggal_lahir;

  if(!$err){
    // Transaksi: buat/ambil users.id -> insert mahasiswa -> (opsional) set users.related_id
    $conn->begin_transaction();
    try {
      // 1) Pastikan ada user untuk mahasiswa ini
      $user_id = ensure_user_for_student($conn, $email_null, $nim, $status);
      if ($user_id <= 0) { throw new Exception("User ID tidak valid."); }

      // 2) Insert ke mahasiswa (user_id TIDAK NULL)
      $sql = "INSERT INTO mahasiswa
              (user_id, nim, email, no_telepon, alamat, nama, tanggal_lahir, jurusan, angkatan, status, created_at)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
      $st = prepare_or_die($conn, $sql);
      $st->bind_param(
        "isssssssss",
        $user_id, $nim, $email_null, $no_telepon_null, $alamat_null, $nama, $tanggal_lahir_null, $jurusan, $angkatan, $status
      );
      if(!$st->execute()){
        throw new Exception("Gagal simpan mahasiswa: ".$st->error);
      }
      $mahasiswa_id = $st->insert_id;
      $st->close();

      // 3) Opsional: set users.related_id = mahasiswa.id jika kolomnya ada
      if (column_exists($conn, 'users', 'related_id')) {
        $st2 = prepare_or_die($conn, "UPDATE users SET related_id=? WHERE id=?");
        $st2->bind_param("ii", $mahasiswa_id, $user_id);
        $st2->execute();
        $st2->close();
      }

      $conn->commit();
      header("Location: admin_mahasiswa.php?msg=Mahasiswa+berhasil+ditambah"); exit;

    } catch (Exception $e) {
      $conn->rollback();
      $err = $e->getMessage();
    }
  }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Tambah Mahasiswa</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_admin.php">Admin IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" aria-controls="navMain" aria-expanded="false" aria-label="Toggle navigation">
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
  <h2 class="mb-3">Tambah Mahasiswa</h2>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <form method="post" class="card p-3">
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label">Nama*</label>
        <input type="text" name="nama" class="form-control" value="<?= h($nama) ?>" required>
      </div>
      <div class="col-md-6">
        <label class="form-label">NIM*</label>
        <input type="text" name="nim" class="form-control" value="<?= h($nim) ?>" required>
      </div>

      <div class="col-md-6">
        <label class="form-label">Email (opsional)</label>
        <input type="email" name="email" class="form-control" value="<?= h($email) ?>" placeholder="">
      </div>
      <div class="col-md-6">
        <label class="form-label">No. Telepon (opsional)</label>
        <input type="text" name="no_telepon" class="form-control" value="<?= h($no_telepon) ?>">
      </div>

      <div class="col-md-12">
        <label class="form-label">Alamat (opsional)</label>
        <textarea name="alamat" rows="2" class="form-control"><?= h($alamat) ?></textarea>
      </div>

      <div class="col-md-4">
        <label class="form-label">Tanggal Lahir (opsional)</label>
        <input type="date" name="tanggal_lahir" class="form-control" value="<?= h($tanggal_lahir) ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Jurusan*</label>
        <input type="text" name="jurusan" class="form-control" value="<?= h($jurusan) ?>" required>
      </div>
      <div class="col-md-2">
        <label class="form-label">Angkatan*</label>
        <input type="text" name="angkatan" class="form-control" value="<?= h($angkatan) ?>" required>
      </div>
      <div class="col-md-2">
        <label class="form-label">Status*</label>
        <select name="status" class="form-select" required>
          <option value="mahasiswa" <?= $status==='mahasiswa'?'selected':''; ?>>Mahasiswa</option>
          <option value="alumni" <?= $status==='alumni'?'selected':''; ?>>Alumni</option>
        </select>
      </div>
    </div>

    <div class="d-flex gap-2 mt-3">
      <button type="submit" class="btn btn-success">Simpan</button>
      <a href="admin_mahasiswa.php" class="btn btn-secondary">Kembali</a>
    </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
