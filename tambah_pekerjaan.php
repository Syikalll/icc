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
if (!isset($_SESSION['role']) || $_SESSION['role']!=='admin'){ header("Location: login.php"); exit; }

$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn=new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

/* ---------- Helpers ---------- */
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
function ensure_columns(mysqli $c){
  $defs=[
    'deskripsi'  =>'TEXT NULL',
    'lokasi'     =>'VARCHAR(150) NULL',
    'gaji_min'   =>'INT NULL',
    'gaji_max'   =>'INT NULL',
    'deadline'   =>'DATE NULL',
    'created_at' =>'DATETIME NULL',
    'gambar'     =>'VARCHAR(255) NULL'  // poster/flyer
  ];
  foreach($defs as $col=>$type){
    if(!column_exists($c,'pekerjaan',$col)){
      $c->query("ALTER TABLE `pekerjaan` ADD COLUMN `$col` $type");
    }
  }
}
function ensure_upload_dir(string $abs){
  if(!is_dir($abs)){ @mkdir($abs,0755,true); }
}
ensure_columns($conn);

/* ---------- Ambil list perusahaan ---------- */
$prs = $conn->query("SELECT id, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan ASC");
if(!$prs){ die("Query error: ".$conn->error); }

/* ---------- Proses submit ---------- */
$err='';
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $perusahaan_id = (int)($_POST['perusahaan_id']??0);
  $pekerjaan     = trim($_POST['pekerjaan']??'');
  $deskripsi     = trim($_POST['deskripsi']??'');
  $lokasi        = trim($_POST['lokasi']??'');
  $gaji_min      = (isset($_POST['gaji_min']) && $_POST['gaji_min']!=='') ? (int)$_POST['gaji_min'] : null;
  $gaji_max      = (isset($_POST['gaji_max']) && $_POST['gaji_max']!=='') ? (int)$_POST['gaji_max'] : null;
  $deadline      = (isset($_POST['deadline']) && $_POST['deadline']!=='') ? $_POST['deadline'] : null;

  if($perusahaan_id<=0 || $pekerjaan===''){
    $err = "Perusahaan dan Pekerjaan wajib diisi.";
  } elseif($gaji_min!==null && $gaji_max!==null && $gaji_min>$gaji_max){
    $err = "Gaji Min tidak boleh lebih besar dari Gaji Max.";
  }

  // ---- Upload poster (opsional) ----
  $poster_path = null;
  if(!$err && isset($_FILES['poster']) && is_array($_FILES['poster']) && $_FILES['poster']['error']!==UPLOAD_ERR_NO_FILE){
    $f = $_FILES['poster'];
    if($f['error']!==UPLOAD_ERR_OK){
      $err = "Upload gagal (kode ".$f['error'].").";
    }else{
      $MAX = 5*1024*1024; // 5MB
      if($f['size']>$MAX){ $err="Ukuran file melebihi 5MB."; }
      else{
        $allowed_ext = ['jpg','jpeg','png','gif','webp','pdf'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if(!in_array($ext,$allowed_ext,true)){ $err="Tipe file tidak didukung. Gunakan: JPG, JPEG, PNG, GIF, WEBP, atau PDF."; }
        else{
          $finfo = @finfo_open(FILEINFO_MIME_TYPE);
          $mime  = $finfo ? @finfo_file($finfo, $f['tmp_name']) : '';
          if($finfo) @finfo_close($finfo);
          $allowed_mime = ['image/jpeg','image/png','image/gif','image/webp','application/pdf'];
          if($mime && !in_array($mime,$allowed_mime,true)){ $err="Tipe MIME tidak valid ($mime)."; }
          else{
            $absDir = __DIR__.'/uploads/pekerjaan';
            $relDir = 'uploads/pekerjaan';
            ensure_upload_dir($absDir);
            $uniq = bin2hex(random_bytes(4));
            $new  = 'poster_admin_'.date('Ymd_His')."_$uniq.$ext";
            $abs  = $absDir.'/'.$new;
            if(move_uploaded_file($f['tmp_name'],$abs)){
              $poster_path = $relDir.'/'.$new;
            }else{
              $err="Gagal menyimpan file ke server.";
            }
          }
        }
      }
    }
  }

  // ---- Insert ----
  if(!$err){
    $sql = "INSERT INTO pekerjaan
            (perusahaan_id, pekerjaan, deskripsi, lokasi, gaji_min, gaji_max, deadline, created_at, gambar)
            VALUES (?,?,?,?,?,?,?,NOW(),?)";
    $st = prepare_or_die($conn,$sql);
    // i s s s i i s s
    $st->bind_param("isssiiss", $perusahaan_id, $pekerjaan, $deskripsi, $lokasi, $gaji_min, $gaji_max, $deadline, $poster_path);
    if($st->execute()){
      header("Location: admin_pekerjaan.php?msg=Pekerjaan+berhasil+ditambah"); exit;
    } else {
      $err = "Gagal simpan: ".$st->error;
    }
    $st->close();
  }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Tambah Pekerjaan (Admin)</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<!-- NAVBAR Admin -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_admin.php">Admin IBBI Career Center</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain"><span class="navbar-toggler-icon"></span></button>
    <div id="navMain" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="admin_mahasiswa.php">Mahasiswa</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_perusahaan.php">Perusahaan</a></li>
        <li class="nav-item"><a class="nav-link active" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_profil.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-4">
  <h1 class="h4 mb-3">Tambah Pekerjaan</h1>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <!-- PENTING: enctype untuk upload file -->
  <form method="post" enctype="multipart/form-data" class="card p-3">
    <div class="mb-3">
      <label class="form-label">Perusahaan*</label>
      <select name="perusahaan_id" class="form-select" required>
        <option value="">-- Pilih --</option>
        <?php if($prs) while($r=$prs->fetch_assoc()): ?>
          <option value="<?= (int)$r['id'] ?>"><?= h($r['nama_perusahaan']) ?></option>
        <?php endwhile; ?>
      </select>
    </div>

    <div class="mb-3">
      <label class="form-label">Pekerjaan*</label>
      <input type="text" name="pekerjaan" class="form-control" required>
    </div>

    <div class="mb-3">
      <label class="form-label">Deskripsi</label>
      <textarea name="deskripsi" rows="5" class="form-control"></textarea>
    </div>

    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label">Lokasi</label>
        <input type="text" name="lokasi" class="form-control">
      </div>
      <div class="col-md-3 mb-3">
        <label class="form-label">Gaji Min</label>
        <input type="number" name="gaji_min" class="form-control" min="0">
      </div>
      <div class="col-md-3 mb-3">
        <label class="form-label">Gaji Max</label>
        <input type="number" name="gaji_max" class="form-control" min="0">
      </div>
    </div>

    <div class="mb-3">
      <label class="form-label">Deadline</label>
      <input type="date" name="deadline" class="form-control">
    </div>

    <div class="mb-3">
      <label class="form-label">Poster/Flyer Lowongan (gambar/PDF, maks 5MB)</label>
      <input type="file" name="poster" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf">
      <div class="form-text">Format: JPG, JPEG, PNG, GIF, WEBP, atau PDF.</div>
    </div>

    <div class="d-flex gap-2">
      <a href="admin_pekerjaan.php" class="btn btn-secondary">Kembali</a>
      <button class="btn btn-primary" type="submit">Simpan</button>
    </div>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
