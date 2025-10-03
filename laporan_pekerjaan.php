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

$sql = "
  SELECT 
    p.id AS pekerjaan_id,
    p.pekerjaan,
    pr.nama_perusahaan AS perusahaan,
    COUNT(l.id) AS jumlah_pelamar,
    MAX(l.tanggal) AS terakhir_dilamar
  FROM pekerjaan p
  JOIN perusahaan pr ON pr.id = p.perusahaan_id
  LEFT JOIN lamaran l  ON l.pekerjaan_id = p.id
  GROUP BY p.id, p.pekerjaan, pr.nama_perusahaan
  ORDER BY terakhir_dilamar DESC, p.id DESC
";
$res = $conn->query($sql);
if($res===false){ die("Query error: ".$conn->error); }

function tgl($s){ if(!$s) return '-'; $t=strtotime($s); return $t?date('d M Y H:i',$t):htmlspecialchars($s,ENT_QUOTES,'UTF-8'); }
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Laporan Pekerjaan</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <style>
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; }
    .container { max-width: 1024px; margin: 0 auto; padding: 16px; }
    h1 { margin: 0 0 4px 0; }
    .meta { color: #555; margin-bottom: 16px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #ccc; padding: 8px; }
    th { background:#222; color:#fff; }
    .no-print { margin-bottom: 16px; }
    @media print {
      .no-print { display: none; }
      th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body onload="window.print()">
<div class="container">
  <div class="no-print">
    <button onclick="window.print()">Cetak</button>
    <a href="admin_pekerjaan.php">Kembali</a>
  </div>
  <h1>Laporan Pekerjaan</h1>
  <div class="meta">Dicetak: <?= date('d M Y H:i') ?></div>

  <table>
    <thead>
      <tr>
        <th>No</th>
        <th>Pekerjaan</th>
        <th>Perusahaan</th>
        <th>Jumlah Pelamar</th>
        <th>Lamaran Terakhir</th>
      </tr>
    </thead>
    <tbody>
      <?php if($res && $res->num_rows>0): $no=1; while($r=$res->fetch_assoc()): ?>
        <tr>
          <td><?= $no++ ?></td>
          <td><?= htmlspecialchars($r['pekerjaan']??'',ENT_QUOTES,'UTF-8') ?></td>
          <td><?= htmlspecialchars($r['perusahaan']??'',ENT_QUOTES,'UTF-8') ?></td>
          <td><?= (int)($r['jumlah_pelamar']??0) ?></td>
          <td><?= tgl($r['terakhir_dilamar']??null) ?></td>
        </tr>
      <?php endwhile; else: ?>
        <tr><td colspan="5" style="text-align:center;">Tidak ada data.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
</body>
</html>
