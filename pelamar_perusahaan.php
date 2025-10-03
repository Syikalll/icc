<?php
session_start();

// Wajib login sebagai perusahaan
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'perusahaan') {
  header("Location: login.php"); exit;
}

$host="localhost"; $user="root"; $pass=""; $db="ibbicareercenter";
$conn = new mysqli($host,$user,$pass,$db);
if($conn->connect_error){ die("Koneksi gagal: ".$conn->connect_error); }
$conn->set_charset('utf8mb4');

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function tgl($s){ $t=strtotime($s); return $t?date('d M Y H:i', $t):'-'; }

$pekerjaan_id = isset($_GET['pekerjaan_id']) ? (int)$_GET['pekerjaan_id'] : 0;
if ($pekerjaan_id <= 0) { die("pekerjaan_id tidak valid."); }

// ambil perusahaan dari user yang login (relasi via perusahaan.user_id = users.id)
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) { die("Sesi user tidak valid."); }

$st = $conn->prepare("SELECT id, nama_perusahaan FROM perusahaan WHERE user_id = ? LIMIT 1");
$st->bind_param("i", $user_id);
$st->execute();
$perusahaan = $st->get_result()->fetch_assoc();
$st->close();
if (!$perusahaan) { die("Data perusahaan untuk user ini tidak ditemukan."); }
$perusahaan_id = (int)$perusahaan['id'];

// validasi lowongan milik perusahaan
$st = $conn->prepare("SELECT ID, Pekerjaan FROM pekerjaan WHERE ID = ? AND Perusahaan_ID = ? LIMIT 1");
$st->bind_param("ii", $pekerjaan_id, $perusahaan_id);
$st->execute();
$low = $st->get_result()->fetch_assoc();
$st->close();
if (!$low) { die("Lowongan tidak ditemukan atau bukan milik perusahaan Anda."); }

// proses ubah status (simple)
$msg = $err = '';
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['aksi']) && $_POST['aksi']==='status') {
  $lamaran_id = (int)($_POST['lamaran_id'] ?? 0);
  $status     = $_POST['status'] ?? '';
  $allowed    = ['Pending','Diterima','Ditolak'];
  if ($lamaran_id > 0 && in_array($status, $allowed, true)) {
    $sql = "UPDATE pelamar SET status=? WHERE id=? AND perusahaan_id=? LIMIT 1";
    $st = $conn->prepare($sql);
    if($st){
      $st->bind_param("sii", $status, $lamaran_id, $perusahaan_id);
      if($st->execute() && $st->affected_rows>0){ $msg = "Status lamaran #{$lamaran_id} diperbarui."; }
      else { $err = "Gagal memperbarui status (data tidak cocok)."; }
      $st->close();
    }else{
      $err = "SQL error: ".$conn->error;
    }
  } else {
    $err = "Data status tidak valid.";
  }
}

// ambil daftar pelamar (join ke mahasiswa via mahasiswa.user_id = pelamar.user_id)
$sql = "
  SELECT pl.id, pl.tanggal, pl.status, pl.file,
         m.nama, m.email, m.nim
  FROM pelamar pl
  LEFT JOIN mahasiswa m ON m.user_id = pl.user_id
  WHERE pl.pekerjaan_id = ? AND pl.perusahaan_id = ?
  ORDER BY pl.tanggal DESC, pl.id DESC
";
$st = $conn->prepare($sql);
$st->bind_param("ii", $pekerjaan_id, $perusahaan_id);
$st->execute();
$pelamar = $st->get_result();
$st->close();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Pelamar - <?= h($low['Pekerjaan']) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand" href="main_perusahaan.php">IBBI Career Center - Perusahaan</a>
    <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
  </div>
</nav>

<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h5 mb-1">Pelamar · <?= h($low['Pekerjaan']) ?></h1>
      <div class="text-muted">Perusahaan: <?= h($perusahaan['nama_perusahaan']) ?> · Lowongan ID: <?= (int)$low['ID'] ?></div>
    </div>
    <a class="btn btn-secondary" href="main_perusahaan.php">Kembali</a>
  </div>

  <?php if($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
  <?php if($err): ?><div class="alert alert-danger"><?= h($err) ?></div><?php endif; ?>

  <div class="card">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered align-middle">
          <thead class="table-dark">
            <tr>
              <th style="width:60px;">#</th>
              <th>Tanggal</th>
              <th>Nama</th>
              <th>Email</th>
              <th>NIM</th>
              <th>CV</th>
              <th>Status</th>
              <th style="width:200px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
          <?php if($pelamar && $pelamar->num_rows>0): $no=1; while($r=$pelamar->fetch_assoc()): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><?= h(tgl($r['tanggal'])) ?></td>
              <td><?= h($r['nama'] ?? '-') ?></td>
              <td><?= h($r['email'] ?? '-') ?></td>
              <td><?= h($r['nim'] ?? '-') ?></td>
              <td>
                <?php if(!empty($r['file'])): ?>
                  <a href="<?= h($r['file']) ?>" target="_blank" rel="noopener">Lihat</a>
                <?php else: ?>-<?php endif; ?>
              </td>
              <td><span class="badge bg-secondary"><?= h($r['status']) ?></span></td>
              <td>
                <form method="post" class="d-flex gap-2">
                  <input type="hidden" name="aksi" value="status">
                  <input type="hidden" name="lamaran_id" value="<?= (int)$r['id'] ?>">
                  <select name="status" class="form-select form-select-sm" style="max-width:140px;">
                    <?php
                      $opts = ['Pending','Diterima','Ditolak'];
                      foreach($opts as $o){
                        $sel = ($r['status']===$o) ? 'selected' : '';
                        echo '<option '.$sel.'>'.h($o).'</option>';
                      }
                    ?>
                  </select>
                  <button class="btn btn-sm btn-primary" type="submit">Simpan</button>
                </form>
              </td>
            </tr>
          <?php endwhile; else: ?>
            <tr><td colspan="8" class="text-center">Belum ada pelamar.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
</body>
</html>
