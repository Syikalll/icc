<?php
session_start();

/* ---- Koneksi & pengaturan error ---- */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // lempar exception saat error
$host = "localhost";
$user = "root";
$pass = "";
$db   = "ibbicareercenter";

try {
    $conn = new mysqli($host, $user, $pass, $db);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    die("Koneksi gagal: " . $e->getMessage());
}

$error = "";

/* ---- Proses login ---- */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username_input = $_POST['username'] ?? '';
    $password_input = $_POST['password'] ?? '';

    try {
        // Pastikan kolom berikut ada di tabel users: id, username, email, password, role, related_id
        $sql  = "SELECT id, username, email, password, role, related_id
                 FROM users
                 WHERE username = ? OR email = ?";
        $stmt = $conn->prepare($sql); // jika gagal, akan throw exception (karena mysqli_report di atas)
        $stmt->bind_param("ss", $username_input, $username_input);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $user = $result->fetch_assoc();

            // TODO: gunakan password_hash / password_verify di production
            if ($password_input === $user['password']) {
                $_SESSION['user_id']    = (int)$user['id'];
                $_SESSION['role']       = $user['role'];
                $_SESSION['related_id'] = $user['related_id'] ?? null;

                // Ambil detail sesuai role, jika tabelnya ada
                $detail = null;
                $detailIdKey = null;

                if ($user['role'] === 'mahasiswa' || $user['role'] === 'alumni') {
                    $sqlDetail = "SELECT * FROM mahasiswa WHERE user_id = ?";
                    $detailIdKey = 'mahasiswa_id';
                } elseif ($user['role'] === 'perusahaan') {
                    $sqlDetail = "SELECT * FROM perusahaan WHERE user_id = ?";
                    $detailIdKey = 'perusahaan_id';
                } elseif ($user['role'] === 'admin') {
                    // Hati-hati: 'admin' bisa jadi nama tabel; pastikan memang ada tabel 'admin'
                    $sqlDetail = "SELECT * FROM admin WHERE user_id = ?";
                    $detailIdKey = 'admin_id';
                } else {
                    $sqlDetail = null; // role tak dikenal, skip detail
                }

                if ($sqlDetail) {
                    $stmtDetail = $conn->prepare($sqlDetail);
                    $stmtDetail->bind_param("i", $user['id']);
                    $stmtDetail->execute();
                    $resDetail = $stmtDetail->get_result();
                    if ($resDetail && $resDetail->num_rows > 0) {
                        $detail = $resDetail->fetch_assoc();
                        $_SESSION['detail'] = $detail;
                        if ($detailIdKey && isset($detail['id'])) {
                            $_SESSION[$detailIdKey] = (int)$detail['id'];
                        }
                    }
                }

                // Redirect sesuai role
                if ($user['role'] === 'mahasiswa' || $user['role'] === 'alumni') {
                    header("Location: main.php");
                } elseif ($user['role'] === 'perusahaan') {
                    header("Location: main_perusahaan.php");
                } elseif ($user['role'] === 'admin') {
                    header("Location: main_admin.php");
                } else {
                    // fallback jika role tidak dikenali
                    header("Location: main.php");
                }
                exit();
            } else {
                $error = "Password salah!";
            }
        } else {
            $error = "Username atau Email tidak ditemukan!";
        }
    } catch (mysqli_sql_exception $e) {
        // Tampilkan error SQL yang lebih jelas saat development
        $error = "Terjadi kesalahan pada query: " . $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - IBBI Career Center</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
  <div class="container d-flex align-items-center justify-content-center" style="height: 100vh;">
    <div class="card shadow p-4" style="width: 400px;">
      <h3 class="text-center mb-4">Login</h3>
      <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      <form method="post">
        <div class="mb-3">
          <label class="form-label">Username / Email</label>
          <input type="text" name="username" class="form-control" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Password</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary w-100">Login</button>
      </form>
    </div>
  </div>
</body>
</html>
