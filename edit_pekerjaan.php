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

/* Helpers */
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
/* Pakai nama kolom perusahaan yang benar di tabel pekerjaan */
function pekerjaan_company_col(mysqli $c): string{
  if (column_exists($c,'pekerjaan','perusahaan_id'))  return 'perusahaan_id';
  if (column_exists($c,'pekerjaan','Perusahaan_ID')) return 'Perusahaan_ID';
  return 'perusahaan_id'; // fallback
}
$companyCol = pekerjaan_company_col($conn);

function ensure_upload_dir(string $abs){ if(!is_dir($abs)) @mkdir($abs,0755,true); }
function is_image_ext($ext){ return in_array(strtolower($ext),['jpg','jpeg','png','gif','webp'],true); }

/* Ambil ID */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if($id<=0){ die("ID tidak valid."); }

/* Data pekerjaan (ALIAS perusahaan_id agar konsisten) */
$sql = "SELECT id, pekerjaan, deskripsi, lokasi, gaji_min, gaji_max, deadline, gambar,
               `$companyCol` AS perusahaan_id
        FROM pekerjaan WHERE id=? LIMIT 1";
$st = prepare_or_die($conn,$sql);
$st->bind_param("i",$id); $st->execute();
$res = $st->get_result(); $data = $res->fetch_assoc();
$st->close();
if(!$data){ die("Pekerjaan tidak ditemukan."); }

/* List perusahaan */
$prs = $conn->query("SELECT id, nama_perusahaan FROM perusahaan ORDER BY nama_perusahaan ASC");
if(!$prs){ die("Query error: ".$conn->error); }

/* Proses submit */
$err = '';
if($_SERVER['REQUEST_METHOD']==='POST'){
  $perusahaan_id = (int)($_POST['perusahaan_id']??0);
  $pekerjaan     = trim($_POST['pekerjaan']??'');
  $deskripsi     = trim($_POST['deskripsi']??'');
  $lokasi        = trim($_POST['lokasi']??'');
  $gaji_min      = ($_POST['gaji_min']!=='') ? (int)$_POST['gaji_min'] : null;
  $gaji_max      = ($_POST['gaji_max']!=='') ? (int)$_POST['gaji_max'] : null;
  $deadline      = ($_POST['deadline']!=='') ? $_POST['deadline'] : null;

  if($perusahaan_id<=0 || $pekerjaan===''){
    $err = "Perusahaan dan Pekerjaan wajib diisi.";
  } elseif($gaji_min!==null && $gaji_max!==null && $gaji_min>$gaji_max){
    $err = "Gaji Min tidak boleh lebih besar dari Gaji Max.";
  }

  /* Kelola poster (opsional) */
  $poster_now = (string)($data['gambar'] ?? '');
  $poster_set = $poster_now;
  $absDir = __DIR__.'/uploads/pekerjaan';
  $relDir = 'uploads/pekerjaan';

  if(!$err && isset($_POST['hapus_poster']) && $_POST['hapus_poster']=='1'){
    if($poster_now){
      $absOld = (strpos($poster_now,'/')===0 ? $poster_now : $absDir.'/'.basename($poster_now));
      if(file_exists($absOld)) @unlink($absOld);
    }
    $poster_set = null;
  }

  if(!$err && isset($_FILES['poster']) && $_FILES['poster']['error']!==UPLOAD_ERR_NO_FILE){
    $f = $_FILES['poster'];
    if($f['error']!==UPLOAD_ERR_OK){ $err="Upload gagal (kode {$f['error']})."; }
    else{
      $MAX=5*1024*1024; if($f['size']>$MAX) $err="Ukuran file melebihi 5MB.";
      else{
        $ext=strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $allowed_ext=['jpg','jpeg','png','gif','webp','pdf'];
        if(!in_array($ext,$allowed_ext,true)) $err="Tipe file tidak didukung.";
        else{
          $finfo=@finfo_open(FILEINFO_MIME_TYPE);
          $mime=$finfo?@finfo_file($finfo,$f['tmp_name']):''; if($finfo) @finfo_close($finfo);
          $allowed_mime=['image/jpeg','image/png','image/gif','image/webp','application/pdf'];
          if($mime && !in_array($mime,$allowed_mime,true)) $err="Tipe MIME tidak valid ($mime).";
          else{
            ensure_upload_dir($absDir);
            $new='poster_edit_'.$id.'_'.date('Ymd_His').'_'.bin2hex(random_bytes(4)).'.'.$ext;
            if(move_uploaded_file($f['tmp_name'],$absDir.'/'.$new)){
              if($poster_now){ $absOld=(strpos($poster_now,'/')===0?$poster_now:$absDir.'/'.basename($poster_now)); if(file_exists($absOld)) @unlink($absOld); }
              $poster_set=$relDir.'/'.$new;
            } else { $err="Gagal menyimpan file."; }
          }
        }
      }
    }
  }

  /* Update — pakai nama kolom perusahaan yang benar */
  if(!$err){
    $sql = "UPDATE pekerjaan
            SET `$companyCol`=?, pekerjaan=?, deskripsi=?, lokasi=?,
                gaji_min=?, gaji_max=?, deadline=?, gambar=?, updated_at=NOW()
            WHERE id=?";
    $st = prepare_or_die($conn,$sql);
    $st->bind_param("isssssssi",
      $perusahaan_id, $pekerjaan, $deskripsi, $lokasi,
      $gaji_min, $gaji_max, $deadline, $poster_set, $id
    );
    if($st->execute()){
      header("Location: admin_pekerjaan.php?msg=Pekerjaan+berhasil+diupdate"); exit;
    } else {
      $err = "Gagal update: ".$st->error;
    }
    $st->close();
  }

  // refresh data form
  $data = [
    'perusahaan_id'=>$perusahaan_id,
    'pekerjaan'=>$pekerjaan,
    'deskripsi'=>$deskripsi,
    'lokasi'=>$lokasi,
    'gaji_min'=>$gaji_min,
    'gaji_max'=>$gaji_max,
    'deadline'=>$deadline,
    'gambar'=>$poster_set
  ];
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Edit Pekerjaan</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>.poster-thumb{width:100%;max-width:220px;max-height:160px;object-fit:contain;border:1px solid #ddd;border-radius:.5rem;background:#fff}</style>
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
        <li class="nav-item"><a class="nav-link active" href="admin_pekerjaan.php">Pekerjaan</a></li>
        <li class="nav-item"><a class="nav-link" href="admin_profil.php">Profil Admin</a></li>
      </ul>
      <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container py-4">
  <h1 class="h4 mb-3">Edit Pekerjaan</h1>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="card p-3">
    <div class="mb-3">
      <label class="form-label">Perusahaan*</label>
      <select name="perusahaan_id" class="form-select" required>
        <?php if($prs) while($r=$prs->fetch_assoc()): ?>
          <option value="<?= (int)$r['id'] ?>" <?= ((int)$r['id']==(int)($data['perusahaan_id'] ?? 0))?'selected':''; ?>>
            <?= h($r['nama_perusahaan']) ?>
          </option>
        <?php endwhile; ?>
      </select>
    </div>

    <div class="mb-3">
      <label class="form-label">Pekerjaan*</label>
      <input type="text" name="pekerjaan" class="form-control" value="<?= h($data['pekerjaan'] ?? '') ?>" required>
    </div>

    <div class="mb-3">
      <label class="form-label">Deskripsi</label>
      <textarea name="deskripsi" rows="5" class="form-control"><?= h($data['deskripsi'] ?? '') ?></textarea>
    </div>

    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label">Lokasi</label>
        <input type="text" name="lokasi" class="form-control" value="<?= h($data['lokasi'] ?? '') ?>">
      </div>
      <div class="col-md-3 mb-3">
        <label class="form-label">Gaji Min</label>
        <input type="number" name="gaji_min" class="form-control" min="0" value="<?= h((string)($data['gaji_min'] ?? '')) ?>">
      </div>
      <div class="col-md-3 mb-3">
        <label class="form-label">Gaji Max</label>
        <input type="number" name="gaji_max" class="form-control" min="0" value="<?= h((string)($data['gaji_max'] ?? '')) ?>">
      </div>
    </div>

    <div class="mb-3">
      <label class="form-label">Deadline</label>
      <input type="date" name="deadline" class="form-control" value="<?= h($data['deadline'] ?? '') ?>">
    </div>

    <div class="mb-3">
      <label class="form-label">Poster/Flyer (gambar/PDF, maks 5MB)</label>
      <?php if(!empty($data['gambar'])): ?>
        <div class="d-flex align-items-start gap-3 mb-2">
          <?php
            $poster=(string)$data['gambar'];
            $ext=strtolower(pathinfo($poster, PATHINFO_EXTENSION));
            if (is_image_ext($ext)) echo '<img src="'.h($poster).'" class="poster-thumb" alt="Poster">';
            else echo '<div class="poster-thumb d-flex align-items-center justify-content-center"><span class="text-muted small">Poster</span></div>';
          ?>
          <div>
            <div class="mb-2">
              <a href="<?= h($poster) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Lihat</a>
              <a href="<?= h($poster) ?>" download class="btn btn-sm btn-outline-secondary">Unduh</a>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="hapus_poster" name="hapus_poster" value="1">
              <label class="form-check-label" for="hapus_poster">Hapus poster saat disimpan</label>
            </div>
          </div>
        </div>
      <?php endif; ?>
      <input type="file" name="poster" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf">
      <div class="form-text">Kosongkan jika tidak ingin mengganti.</div>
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
