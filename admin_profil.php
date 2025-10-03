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

// ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);

// hanya admin boleh masuk
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
  header("Location: login.php"); exit;
}

// koneksi DB
$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

// gunakan tabel users (bukan tabel admin)
$TABLE_USERS = 'users';
$ROLE_ADMIN  = 'admin';

// helper
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl($s){ if(!$s) return '-'; $t=strtotime($s); return $t?date('d M Y H:i',$t):h($s); }

$msg=$err='';

// ============ Tambah admin baru (ke tabel users, role=admin) ============
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='tambah'){
  $username = trim($_POST['username'] ?? '');
  $email    = trim($_POST['email'] ?? '');
  $password = (string)($_POST['password'] ?? '');
  $password2= (string)($_POST['password2'] ?? '');

  if($username==='' || $password===''){
    $err="Username dan Password wajib diisi.";
  } elseif($password !== $password2){
    $err="Konfirmasi password tidak sama.";
  } else {
    // cek duplikat username
    $cek = $conn->prepare("SELECT id FROM {$TABLE_USERS} WHERE username = ? LIMIT 1");
    if(!$cek){ $err="SQL error: ".$conn->error; }
    else{
      $cek->bind_param("s",$username);
      $cek->execute(); $cek->store_result();
      if($cek->num_rows>0){
        $err="Username sudah dipakai.";
      } else {
        // NOTE: disimpan plain agar cocok dengan login Anda saat ini.
        // Jika mau hash: $password = password_hash($password, PASSWORD_BCRYPT);
        $ins = $conn->prepare("
          INSERT INTO {$TABLE_USERS} (username, email, password, role, related_id, created_at)
          VALUES (?, NULLIF(?,''), ?, ?, NULL, NOW())
        ");
        if(!$ins){ $err="SQL error: ".$conn->error; }
        else{
          $ins->bind_param("ssss", $username, $email, $password, $ROLE_ADMIN);
          if($ins->execute()){ $msg="Admin baru berhasil ditambahkan."; }
          else { $err="Gagal menambahkan admin: ".$ins->error; }
          $ins->close();
        }
      }
      $cek->close();
    }
  }
}

// ============ Ambil daftar semua admin dari users ============
$daftar = $conn->query("
  SELECT id, username, email, created_at
  FROM {$TABLE_USERS}
  WHERE role = '{$ROLE_ADMIN}'
  ORDER BY id ASC
");
if($daftar===false){ die("Query error: ".$conn->error); }

// Tentukan admin yang ditampilkan di bagian profil
$selected_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if($selected_id<=0 && $daftar && $daftar->num_rows>0){
  $first = $daftar->fetch_assoc();
  $selected_id = (int)$first['id'];
  $daftar->data_seek(0); // reset pointer untuk tabel list
}

// Ambil detail admin terpilih
$profil = null;
if($selected_id>0){
  $st = $conn->prepare("
    SELECT id, username, email, role, related_id, created_at
    FROM {$TABLE_USERS}
    WHERE id = ? AND role = ?
    LIMIT 1
  ");
  if($st){
    $st->bind_param("is", $selected_id, $ROLE_ADMIN);
    $st->execute();
    $profil = $st->get_result()->fetch_assoc();
    $st->close();
  }
}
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
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain"><span class="navbar-toggler-icon"></span></button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="admin_mahasiswa.php">Mahasiswa</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link active" href="admin_profil.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-4">
  <h1 class="h4 mb-1">Profil Admin</h1>

  <?php if($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <!-- Pilih Admin -->
  <form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-md-6">
      <label class="form-label">Pilih Admin</label>
      <select name="id" class="form-select" onchange="this.form.submit()">
        <?php if($daftar && $daftar->num_rows>0): ?>
          <?php while($r=$daftar->fetch_assoc()): ?>
            <option value="<?= (int)$r['id'] ?>" <?= ((int)$r['id']===$selected_id?'selected':'') ?>>
              #<?= (int)$r['id'] ?> — <?= h($r['username'] ?? '(tanpa username)') ?> <?= $r['email']? ' — '.h($r['email']):'' ?>
            </option>
          <?php endwhile; $daftar->data_seek(0); ?>
        <?php else: ?>
          <option value="">— Belum ada admin —</option>
        <?php endif; ?>
      </select>
    </div>
    <div class="col-md-2">
      <button class="btn btn-outline-primary w-100" type="submit">Tampilkan</button>
    </div>
  </form>

  <!-- Detail Admin Terpilih -->
  <div class="card mb-4">
    <div class="card-header">Detail Admin</div>
    <div class="card-body">
      <?php if($profil): ?>
        <table class="table table-sm table-bordered mb-0" style="max-width:700px;">
          <tbody>
            <tr><th style="width:180px;">ID</th><td><?= h($profil['id']) ?></td></tr>
            <tr><th>Username</th><td><?= h($profil['username'] ?? '-') ?></td></tr>
            <tr><th>Email</th><td><?= h($profil['email'] ?? '-') ?></td></tr>
            <tr><th>Role</th><td><?= h($profil['role'] ?? '-') ?></td></tr>
            <tr><th>Related ID</th><td><?= h($profil['related_id'] ?? '-') ?></td></tr>
            <tr><th>Dibuat</th><td><?= tgl($profil['created_at'] ?? null) ?></td></tr>
          </tbody>
        </table>
      <?php else: ?>
        <div class="text-muted">Belum ada data admin.</div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Tambah Admin Baru -->
  <div class="card mb-4">
    <div class="card-header">Tambah Admin Baru (tabel users)</div>
    <div class="card-body">
      <form method="post" class="row g-3">
        <input type="hidden" name="aksi" value="tambah">
        <div class="col-md-3">
          <label class="form-label">Username <span class="text-danger">*</span></label>
          <input type="text" name="username" class="form-control" required>
        </div>
        <div class="col-md-3">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" placeholder="opsional">
        </div>
        <div class="col-md-3">
          <label class="form-label">Password <span class="text-danger">*</span></label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <div class="col-md-3">
          <label class="form-label">Ulangi Password <span class="text-danger">*</span></label>
          <input type="password" name="password2" class="form-control" required>
        </div>
        <div class="col-12">
          <button class="btn btn-primary" type="submit">Simpan</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Daftar Semua Admin -->
  <div class="card">
    <div class="card-header">Daftar Semua Admin</div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-dark">
            <tr>
              <th style="width:70px;">#</th>
              <th>ID</th>
              <th>Username</th>
              <th>Email</th>
              <th>Dibuat</th>
            </tr>
          </thead>
          <tbody>
            <?php if($daftar && $daftar->num_rows>0): $no=1; while($r=$daftar->fetch_assoc()): ?>
              <tr>
                <td><?= $no++ ?></td>
                <td><?= h($r['id']) ?></td>
                <td><?= h($r['username'] ?? '-') ?></td>
                <td><?= h($r['email'] ?? '-') ?></td>
                <td><?= tgl($r['created_at'] ?? null) ?></td>
              </tr>
            <?php endwhile; else: ?>
              <tr><td colspan="5" class="text-center">Belum ada admin.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
