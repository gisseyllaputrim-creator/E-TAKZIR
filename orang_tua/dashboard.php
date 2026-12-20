<?php
session_start();

if (!isset($_SESSION['id_user']) || $_SESSION['role'] != 'orang_tua') {
    header("Location: ../login.php");
    exit;
}

include '../koneksi.php';
$id_user = $_SESSION['id_user'];

// AMBIL DATA ORANG TUA
$query_ortu = mysqli_prepare($conn, "
    SELECT id_orang_tua, nama_orang_tua, no_hp
    FROM orang_tua
    WHERE id_user = ?
");

mysqli_stmt_bind_param($query_ortu, "i", $id_user);
mysqli_stmt_execute($query_ortu);
$hasil_ortu = mysqli_stmt_get_result($query_ortu);
$data_ortu = mysqli_fetch_assoc($hasil_ortu);

if (!$data_ortu) {
    die("Data orang tua tidak ditemukan.");
}

$id_orang_tua = $data_ortu['id_orang_tua'];

// AMBIL SEMUA DATA ANAK
$query_anak = mysqli_prepare($conn, "
    SELECT
        santri.id_santri,
        santri.nama_santri,
        santri.kelas,
        santri.jenis_kelamin
    FROM hubungan_orang_tua_santri
    JOIN santri
        ON hubungan_orang_tua_santri.id_santri = santri.id_santri
    WHERE hubungan_orang_tua_santri.id_orang_tua = ?
    ORDER BY santri.nama_santri ASC
");

mysqli_stmt_bind_param($query_anak, "i", $id_orang_tua);
mysqli_stmt_execute($query_anak);
$hasil_anak = mysqli_stmt_get_result($query_anak);
$daftar_anak = [];
while ($anak = mysqli_fetch_assoc($hasil_anak)) {
    $daftar_anak[] = $anak;
}
if (count($daftar_anak) == 0) {
    die("Data anak belum terhubung dengan akun orang tua.");
}

// PILIH ANAK
$id_santri = $daftar_anak[0]['id_santri'];
if (isset($_GET['id_anak'])) {
    $jumlah_anak = count($daftar_anak);
    $i = 0;
    while ($i < $jumlah_anak) {
        $anak = $daftar_anak[$i];
        if ((int) $anak['id_santri'] == (int) $_GET['id_anak']) {
            $id_santri = $anak['id_santri'];
            break;
        }
        $i++;
    }
}

// AMBIL IDENTITAS ANAK YANG DIPILIH
$data_anak = null;
$jumlah_anak = count($daftar_anak);
$i = 0;
while ($i < $jumlah_anak) {
    $anak = $daftar_anak[$i];
    if ((int) $anak['id_santri'] == (int) $id_santri) {
        $data_anak = $anak;
        break;
    }
    $i++;
}

// HITUNG TOTAL POIN
$total = mysqli_prepare($conn, "
    SELECT COALESCE(SUM(poin), 0) AS total_poin
    FROM pelanggaran
    WHERE id_santri = ?
");

mysqli_stmt_bind_param($total, "i", $id_santri);
mysqli_stmt_execute($total);
$hasil_total = mysqli_stmt_get_result($total);
$jumlah_poin = mysqli_fetch_assoc($hasil_total);

// RIWAYAT PELANGGARAN
$riwayat = mysqli_prepare($conn, "
    SELECT *
    FROM pelanggaran
    WHERE id_santri = ?
    ORDER BY tanggal DESC
");

mysqli_stmt_bind_param($riwayat, "i", $id_santri);
mysqli_stmt_execute($riwayat);
$data_pelanggaran = mysqli_stmt_get_result($riwayat);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Orang Tua E-TAKZIR</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<nav class="navbar navbar-dark bg-success">
    <div class="container">
        <span class="navbar-brand fw-bold">E-TAKZIR</span>
        <a href="../logout.php" class="btn btn-light btn-sm">Logout</a>
    </div>
</nav>

<div class="container py-5">

    <h2 class="fw-bold">Dashboard Orang Tua</h2>

    <p>
        Selamat datang,
        <?php echo htmlspecialchars($data_ortu['nama_orang_tua']); ?>!
    </p>

    <!-- PILIH ANAK -->
    <div class="card shadow-sm border-0 p-4 mt-3">
        <h5 class="fw-bold">Pilih Anak</h5>

        <p class="text-muted mb-3">
            Pilih anak yang ingin dilihat data kedisiplinannya.
        </p>

        <form method="GET">
            <select name="id_anak"
                    class="form-select"
                    onchange="this.form.submit()">

                <?php
                $jumlah_anak = count($daftar_anak);
                $i = 0;
                while ($i < $jumlah_anak) {
                    $anak = $daftar_anak[$i];
                ?>
                    <option value="<?php echo $anak['id_santri']; ?>"
                        <?php echo ($anak['id_santri'] == $id_santri) ? 'selected' : ''; ?>>

                        <?php echo htmlspecialchars($anak['nama_santri']); ?>
                        - Kelas <?php echo htmlspecialchars($anak['kelas']); ?>

                    </option>
                <?php
                    $i++;
                }
                ?>

            </select>
        </form>
    </div>

    <!-- IDENTITAS DAN TOTAL POIN -->
    <div class="row g-3 mt-3">

        <div class="col-md-6">
            <div class="card shadow-sm border-0 p-4 h-100">
                <h5 class="fw-bold">Identitas Anak</h5>
                <hr>

                <p>
                    <strong>Nama:</strong>
                    <?php echo htmlspecialchars($data_anak['nama_santri']); ?>
                </p>

                <p>
                    <strong>Kelas:</strong>
                    <?php echo htmlspecialchars($data_anak['kelas']); ?>
                </p>

                <p>
                    <strong>Jenis Kelamin:</strong>
                    <?php echo htmlspecialchars($data_anak['jenis_kelamin']); ?>
                </p>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow-sm border-0 p-4 h-100">
                <h5 class="fw-bold">Total Poin Pelanggaran Anak</h5>

                <h1 class="text-success mt-3">
                    <?php echo $jumlah_poin['total_poin']; ?>
                </h1>

                <p class="text-muted">
                    Jumlah seluruh poin pelanggaran anak.
                </p>
            </div>
        </div>

    </div>

    <!-- RIWAYAT PELANGGARAN -->
    <div class="card shadow-sm border-0 p-4 mt-4">

        <h5 class="fw-bold">Riwayat Pelanggaran Anak</h5>

        <div class="table-responsive mt-3">
            <table class="table table-bordered table-striped">

                <thead class="table-success">
                    <tr>
                        <th>No.</th>
                        <th>Jenis Pelanggaran</th>
                        <th>Poin</th>
                        <th>Tanggal</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (mysqli_num_rows($data_pelanggaran) > 0) { ?>

                        <?php $no = 1; ?>

                        <?php while ($row = mysqli_fetch_assoc($data_pelanggaran)) { ?>
                            <tr>
                                <td><?php echo $no++; ?></td>

                                <td>
                                    <?php echo htmlspecialchars($row['jenis_pelanggaran']); ?>
                                </td>

                                <td><?php echo $row['poin']; ?></td>

                                <td>
                                    <?php echo htmlspecialchars($row['tanggal']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['keterangan']); ?>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="5" class="text-center">
                                Belum ada riwayat pelanggaran.
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>