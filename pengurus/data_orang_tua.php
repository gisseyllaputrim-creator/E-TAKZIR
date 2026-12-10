
<?php
session_start();

if (!isset($_SESSION['id_user']) || $_SESSION['role'] != 'pengurus') {
    header("Location: ../login.php");
    exit;
}

include '../koneksi.php';

$pesan = "";

/* CEK APAKAH SANTRI BOLEH DIPILIH */
function santriBolehDipilih($conn, $id_santri, $id_orang_tua = 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT santri.id_santri
        FROM santri
        WHERE santri.id_santri = ?
        AND (
            NOT EXISTS (
                SELECT 1
                FROM hubungan_orang_tua_santri h
                WHERE h.id_santri = santri.id_santri
            )
            OR EXISTS (
                SELECT 1
                FROM hubungan_orang_tua_santri h
                WHERE h.id_santri = santri.id_santri
                AND h.id_orang_tua = ?
            )
        )
    ");

    mysqli_stmt_bind_param($stmt, "ii", $id_santri, $id_orang_tua);
    mysqli_stmt_execute($stmt);

    return mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;
}

/* AMBIL PILIHAN SANTRI DARI FORM */
function ambilPilihanSantri() {
    if (!isset($_POST['id_santri']) || !is_array($_POST['id_santri'])) {
        return [];
    }

    $hasil = [];

    foreach ($_POST['id_santri'] as $id) {
        $id = (int) $id;

        if ($id > 0 && !in_array($id, $hasil)) {
            $hasil[] = $id;
        }
    }

    return $hasil;
}

/* TAMBAH AKUN ORANG TUA */
if (isset($_POST['simpan'])) {
    $nama = trim($_POST['nama_orang_tua']);
    $no_hp = trim($_POST['no_hp']);
    $daftar_santri = ambilPilihanSantri();
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    if (count($daftar_santri) == 0) {
        $pesan = "Pilih minimal satu santri!";
    } else {
        $cek = mysqli_prepare($conn,
            "SELECT id_user FROM users WHERE username = ?"
        );
        mysqli_stmt_bind_param($cek, "s", $username);
        mysqli_stmt_execute($cek);
        $hasil = mysqli_stmt_get_result($cek);

        if (mysqli_num_rows($hasil) > 0) {
            $pesan = "Username sudah digunakan!";
        } else {
            mysqli_begin_transaction($conn);

            try {
                foreach ($daftar_santri as $id) {
                    if (!santriBolehDipilih($conn, $id)) {
                        throw new Exception("Santri sudah terhubung dengan orang tua lain.");
                    }
                }

                $role = "orang_tua";
                $id_santri_utama = $daftar_santri[0];

                $stmt1 = mysqli_prepare($conn,
                    "INSERT INTO users (username, password, role)
                     VALUES (?, ?, ?)"
                );
                mysqli_stmt_bind_param($stmt1, "sss", $username, $password, $role);
                mysqli_stmt_execute($stmt1);

                $id_user = mysqli_insert_id($conn);

                $stmt2 = mysqli_prepare($conn,
                    "INSERT INTO orang_tua
                     (id_user, id_santri, nama_orang_tua, no_hp)
                     VALUES (?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param(
                    $stmt2, "iiss",
                    $id_user, $id_santri_utama, $nama, $no_hp
                );
                mysqli_stmt_execute($stmt2);

                $id_orang_tua = mysqli_insert_id($conn);

                $stmt3 = mysqli_prepare($conn,
                    "INSERT INTO hubungan_orang_tua_santri
                     (id_orang_tua, id_santri)
                     VALUES (?, ?)"
                );

                foreach ($daftar_santri as $id) {
                    mysqli_stmt_bind_param($stmt3, "ii", $id_orang_tua, $id);
                    mysqli_stmt_execute($stmt3);
                }

                mysqli_commit($conn);
                $pesan = "Akun orang tua berhasil dibuat!";

            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $pesan = "Gagal membuat akun. Pastikan santri belum dimiliki orang tua lain.";
            }
        }
    }
}

/* EDIT AKUN ORANG TUA */
if (isset($_POST['update'])) {
    $id_orang_tua = (int) $_POST['id_orang_tua'];
    $id_user = (int) $_POST['id_user'];
    $nama = trim($_POST['nama_orang_tua']);
    $no_hp = trim($_POST['no_hp']);
    $daftar_santri = ambilPilihanSantri();
    $username = trim($_POST['username']);
    $password_baru = trim($_POST['password']);

    $cek = mysqli_prepare($conn,
        "SELECT id_user FROM users
         WHERE username = ? AND id_user != ?"
    );
    mysqli_stmt_bind_param($cek, "si", $username, $id_user);
    mysqli_stmt_execute($cek);
    $hasil = mysqli_stmt_get_result($cek);

    if (mysqli_num_rows($hasil) > 0) {
        $pesan = "Username sudah digunakan akun lain!";

    } elseif (count($daftar_santri) == 0) {
        $pesan = "Pilih minimal satu santri!";

    } else {
        mysqli_begin_transaction($conn);

        try {
            foreach ($daftar_santri as $id) {
                if (!santriBolehDipilih($conn, $id, $id_orang_tua)) {
                    throw new Exception("Santri sudah terhubung dengan orang tua lain.");
                }
            }

            $id_santri_utama = $daftar_santri[0];

            $stmt1 = mysqli_prepare($conn,
                "UPDATE orang_tua
                 SET nama_orang_tua = ?, no_hp = ?, id_santri = ?
                 WHERE id_orang_tua = ?"
            );
            mysqli_stmt_bind_param(
                $stmt1, "ssii",
                $nama, $no_hp, $id_santri_utama, $id_orang_tua
            );
            mysqli_stmt_execute($stmt1);

            if ($password_baru != "") {
                $password_hash = password_hash($password_baru, PASSWORD_DEFAULT);

                $stmt2 = mysqli_prepare($conn,
                    "UPDATE users
                     SET username = ?, password = ?
                     WHERE id_user = ?"
                );
                mysqli_stmt_bind_param(
                    $stmt2, "ssi",
                    $username, $password_hash, $id_user
                );
            } else {
                $stmt2 = mysqli_prepare($conn,
                    "UPDATE users SET username = ? WHERE id_user = ?"
                );
                mysqli_stmt_bind_param($stmt2, "si", $username, $id_user);
            }

            mysqli_stmt_execute($stmt2);

            $hapus_hubungan = mysqli_prepare($conn,
                "DELETE FROM hubungan_orang_tua_santri
                 WHERE id_orang_tua = ?"
            );
            mysqli_stmt_bind_param($hapus_hubungan, "i", $id_orang_tua);
            mysqli_stmt_execute($hapus_hubungan);

            $tambah_hubungan = mysqli_prepare($conn,
                "INSERT INTO hubungan_orang_tua_santri
                 (id_orang_tua, id_santri)
                 VALUES (?, ?)"
            );

            foreach ($daftar_santri as $id) {
                mysqli_stmt_bind_param(
                    $tambah_hubungan, "ii",
                    $id_orang_tua, $id
                );
                mysqli_stmt_execute($tambah_hubungan);
            }

            mysqli_commit($conn);
            $pesan = "Data orang tua berhasil diperbarui!";

        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $pesan = "Gagal memperbarui data. Periksa kembali pilihan santri.";
        }
    }
}

/* HAPUS AKUN ORANG TUA */
if (isset($_GET['hapus'])) {
    $id_orang_tua = (int) $_GET['hapus'];

    $stmt = mysqli_prepare($conn,
        "SELECT id_user FROM orang_tua WHERE id_orang_tua = ?"
    );
    mysqli_stmt_bind_param($stmt, "i", $id_orang_tua);
    mysqli_stmt_execute($stmt);
    $hasil = mysqli_stmt_get_result($stmt);
    $orang_tua_hapus = mysqli_fetch_assoc($hasil);

    if ($orang_tua_hapus) {
        mysqli_begin_transaction($conn);

        try {
            $id_user_hapus = (int) $orang_tua_hapus['id_user'];

            $stmt1 = mysqli_prepare($conn,
                "DELETE FROM orang_tua WHERE id_orang_tua = ?"
            );
            mysqli_stmt_bind_param($stmt1, "i", $id_orang_tua);
            mysqli_stmt_execute($stmt1);

            $stmt2 = mysqli_prepare($conn,
                "DELETE FROM users WHERE id_user = ?"
            );
            mysqli_stmt_bind_param($stmt2, "i", $id_user_hapus);
            mysqli_stmt_execute($stmt2);

            mysqli_commit($conn);
            $pesan = "Data dan akun orang tua berhasil dihapus!";

        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $pesan = "Gagal menghapus akun orang tua.";
        }
    } else {
        $pesan = "Data orang tua tidak ditemukan.";
    }
}

/* DATA UNTUK FORM EDIT */
$edit = null;
$anak_edit = [];

if (isset($_GET['edit'])) {
    $id_orang_tua = (int) $_GET['edit'];

    $stmt = mysqli_prepare($conn,
        "SELECT orang_tua.*, users.username
         FROM orang_tua
         JOIN users ON orang_tua.id_user = users.id_user
         WHERE orang_tua.id_orang_tua = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $id_orang_tua);
    mysqli_stmt_execute($stmt);
    $hasil_edit = mysqli_stmt_get_result($stmt);
    $edit = mysqli_fetch_assoc($hasil_edit);

    if ($edit) {
        $stmt_anak = mysqli_prepare($conn,
            "SELECT id_santri
             FROM hubungan_orang_tua_santri
             WHERE id_orang_tua = ?"
        );
        mysqli_stmt_bind_param($stmt_anak, "i", $id_orang_tua);
        mysqli_stmt_execute($stmt_anak);
        $hasil_anak_edit = mysqli_stmt_get_result($stmt_anak);

        while ($anak = mysqli_fetch_assoc($hasil_anak_edit)) {
            $anak_edit[] = (int) $anak['id_santri'];
        }
    }
}

/* PILIHAN SANTRI */
if ($edit) {
    $id_edit = (int) $edit['id_orang_tua'];

    $stmt_santri = mysqli_prepare($conn, "
        SELECT santri.id_santri, santri.nama_santri
        FROM santri
        WHERE NOT EXISTS (
            SELECT 1
            FROM hubungan_orang_tua_santri h
            WHERE h.id_santri = santri.id_santri
        )
        OR EXISTS (
            SELECT 1
            FROM hubungan_orang_tua_santri h
            WHERE h.id_santri = santri.id_santri
            AND h.id_orang_tua = ?
        )
        ORDER BY santri.nama_santri ASC
    ");
    mysqli_stmt_bind_param($stmt_santri, "i", $id_edit);

} else {
    $stmt_santri = mysqli_prepare($conn, "
        SELECT santri.id_santri, santri.nama_santri
        FROM santri
        WHERE NOT EXISTS (
            SELECT 1
            FROM hubungan_orang_tua_santri h
            WHERE h.id_santri = santri.id_santri
        )
        ORDER BY santri.nama_santri ASC
    ");
}

mysqli_stmt_execute($stmt_santri);
$santri = mysqli_stmt_get_result($stmt_santri);

/* DAFTAR ORANG TUA DAN ANAK-ANAKNYA */
$data = mysqli_query($conn, "
    SELECT
        orang_tua.id_orang_tua,
        orang_tua.id_user,
        orang_tua.nama_orang_tua,
        orang_tua.no_hp,
        users.username,
        GROUP_CONCAT(
            DISTINCT santri.nama_santri
            ORDER BY santri.nama_santri
            SEPARATOR ', '
        ) AS daftar_nama_santri
    FROM orang_tua
    JOIN users ON orang_tua.id_user = users.id_user
    LEFT JOIN hubungan_orang_tua_santri h
        ON orang_tua.id_orang_tua = h.id_orang_tua
    LEFT JOIN santri
        ON h.id_santri = santri.id_santri
    GROUP BY
        orang_tua.id_orang_tua,
        orang_tua.id_user,
        orang_tua.nama_orang_tua,
        orang_tua.no_hp,
        users.username
    ORDER BY orang_tua.id_orang_tua DESC
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Orang Tua - E-TAKZIR</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<!-- NAVIGASI PENGURUS -->
<nav class="navbar navbar-expand-lg navbar-dark bg-success shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="dashboard.php">
            E-TAKZIR
        </a>

        <button class="navbar-toggler" type="button"
            data-bs-toggle="collapse" data-bs-target="#navbarPengurus"
            aria-controls="navbarPengurus" aria-expanded="false"
            aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarPengurus">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">

                <li class="nav-item">
                    <a class="nav-link" href="dashboard.php">
                        Dashboard
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="data_santri.php">
                        Data Santri
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="data_pelanggaran.php">
                        Pelanggaran
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="rekap_poin.php">
                        Rekap Poin
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" aria-current="page"
                        href="data_orang_tua.php">
                        Data Orang Tua
                    </a>
                </li>

            </ul>

            <a href="../logout.php" class="btn btn-light btn-sm">
                Logout
            </a>
        </div>
    </div>
</nav>

<div class="container py-4">

    <h2>Data Orang Tua</h2>
    <p>Kelola akun orang tua dan hubungkan dengan santri.</p>

    <?php if ($pesan != "") { ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($pesan); ?>
        </div>
    <?php } ?>

    <div class="card shadow-sm p-4 mb-4">

        <h5 class="mb-3">
            <?php echo $edit ? "Edit Data Orang Tua" : "Tambah Akun Orang Tua"; ?>
        </h5>

        <form method="POST">

            <?php if ($edit) { ?>
                <input type="hidden" name="id_orang_tua"
                    value="<?php echo $edit['id_orang_tua']; ?>">

                <input type="hidden" name="id_user"
                    value="<?php echo $edit['id_user']; ?>">
            <?php } ?>

            <div class="mb-3">
                <label class="form-label">Nama Orang Tua</label>

                <input type="text"
                    name="nama_orang_tua"
                    class="form-control"
                    value="<?php echo $edit ? htmlspecialchars($edit['nama_orang_tua']) : ''; ?>"
                    required>
            </div>

            <div class="mb-3">
                <label class="form-label">Nomor HP</label>

                <input type="text"
                    name="no_hp"
                    class="form-control"
                    value="<?php echo $edit ? htmlspecialchars($edit['no_hp']) : ''; ?>">
            </div>

            <!-- CHECKBOX PILIH SANTRI -->
            <div class="mb-3">

                <label class="form-label fw-bold">Pilih Santri</label>

                <div class="border rounded p-3 bg-white"
                    style="max-height: 220px; overflow-y: auto;">

                    <?php if (mysqli_num_rows($santri) > 0) { ?>

                        <?php while ($s = mysqli_fetch_assoc($santri)) { ?>

                            <div class="form-check mb-2">

                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="id_santri[]"
                                    value="<?php echo $s['id_santri']; ?>"
                                    id="santri_<?php echo $s['id_santri']; ?>"
                                    <?php
                                    echo in_array((int) $s['id_santri'], $anak_edit)
                                        ? "checked"
                                        : "";
                                    ?>
                                >

                                <label class="form-check-label"
                                    for="santri_<?php echo $s['id_santri']; ?>">

                                    <?php echo htmlspecialchars($s['nama_santri']); ?>

                                </label>

                            </div>

                        <?php } ?>

                    <?php } else { ?>

                        <p class="text-muted mb-0">
                            Belum ada santri yang tersedia untuk dipilih.
                        </p>

                    <?php } ?>

                </div>

                <small class="text-muted">
                    Centang satu atau beberapa santri yang merupakan anak dari orang tua tersebut.
                    Santri yang sudah terhubung dengan orang tua lain tidak ditampilkan.
                </small>

            </div>

            <hr>

            <h6>Akun Login Orang Tua</h6>

            <div class="mb-3">
                <label class="form-label">Username</label>

                <input type="text"
                    name="username"
                    class="form-control"
                    value="<?php echo $edit ? htmlspecialchars($edit['username']) : ''; ?>"
                    required>
            </div>

            <div class="mb-3">
                <label class="form-label">
                    Password
                    <?php echo $edit ? "(Kosongkan jika tidak diganti)" : ""; ?>
                </label>

                <input type="password"
                    name="password"
                    class="form-control"
                    <?php echo $edit ? "" : "required"; ?>>
            </div>

            <?php if ($edit) { ?>

                <button type="submit" name="update" class="btn btn-primary">
                    Update Data
                </button>

                <a href="data_orang_tua.php" class="btn btn-secondary">
                    Batal
                </a>

            <?php } else { ?>

                <button type="submit" name="simpan" class="btn btn-success">
                    Simpan Akun Orang Tua
                </button>

            <?php } ?>

        </form>

    </div>

    <div class="card shadow-sm p-4">

        <h5 class="mb-3">Daftar Orang Tua</h5>

        <div class="table-responsive">

            <table class="table table-bordered table-striped">

                <thead class="table-success">
                    <tr>
                        <th>No.</th>
                        <th>Nama Orang Tua</th>
                        <th>Nomor HP</th>
                        <th>Nama Santri</th>
                        <th>Username</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($data)) { ?>

                        <tr>
                            <td><?php echo $no++; ?></td>

                            <td>
                                <?php echo htmlspecialchars($row['nama_orang_tua']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['no_hp']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['daftar_nama_santri'] ?? '-'); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['username']); ?>
                            </td>

                            <td>
                                <a href="data_orang_tua.php?edit=<?php echo $row['id_orang_tua']; ?>"
                                    class="btn btn-warning btn-sm">
                                    Edit
                                </a>

                                <a href="data_orang_tua.php?hapus=<?php echo $row['id_orang_tua']; ?>"
                                    class="btn btn-danger btn-sm"
                                    onclick="return confirm('Yakin ingin menghapus akun orang tua ini? Akun login juga akan dihapus.');">
                                    Hapus
                                </a>
                            </td>
                        </tr>

                    <?php } ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
