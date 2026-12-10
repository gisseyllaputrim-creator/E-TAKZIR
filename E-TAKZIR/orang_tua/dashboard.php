
<?php
session_start();

if (!isset($_SESSION['id_user']) || $_SESSION['role'] != 'orang_tua') {
    header("Location: ../login.php");
    exit;
}

include '../koneksi.php';

$id_user = $_SESSION['id_user'];

// Mengambil identitas orang tua
$query_ortu = mysqli_prepare($conn, "
    SELECT nama_orang_tua, no_hp
    FROM orang_tua
    WHERE id_user = ?
    LIMIT 1
");

mysqli_stmt_bind_param($query_ortu, "i", $id_user);
mysqli_stmt_execute($query_ortu);
$hasil_ortu = mysqli_stmt_get_result($query_ortu);
$data_ortu = mysqli_fetch_assoc($hasil_ortu);

if (!$data_ortu) {
    die("Data orang tua tidak ditemukan.");
}

// Mengambil seluruh anak yang terhubung dengan akun orang tua
$query_anak = mysqli_prepare($conn, "
    SELECT DISTINCT
        santri.id_santri,
        santri.nama_santri,
        santri.kelas,
        santri.jenis_kelamin
    FROM orang_tua
    JOIN hubungan_orang_tua_santri
        ON orang_tua.id_orang_tua = hubungan_orang_tua_santri.id_orang_tua
    JOIN santri
        ON hubungan_orang_tua_santri.id_santri = santri.id_santri
    WHERE orang_tua.id_user = ?
    ORDER BY santri.nama_santri ASC
");

mysqli_stmt_bind_param($query_anak, "i", $id_user);
mysqli_stmt_execute($query_anak);
$hasil_anak = mysqli_stmt_get_result($query_anak);

$daftar_anak = [];

while ($anak = mysqli_fetch_assoc($hasil_anak)) {
    $daftar_anak[] = $anak;
}

if (count($daftar_anak) == 0) {
    die("Belum ada anak yang terhubung dengan akun ini.");
}

// Memilih anak berdasarkan pilihan pengguna
$id_santri = isset($_GET['id_anak']) ? (int) $_GET['id_anak'] : 0;

$data_anak = null;

foreach ($daftar_anak as $anak) {
    if ($anak['id_santri'] == $id_santri) {
        $data_anak = $anak;
        break;
    }
}

// Jika pilihan tidak valid, gunakan anak pertama
if (!$data_anak) {
    $data_anak = $daftar_anak[0];
}

$id_santri = $data_anak['id_santri'];

// Mengambil total poin anak
$total = mysqli_prepare($conn, "
    SELECT COALESCE(SUM(poin), 0) AS total_poin
    FROM pelanggaran
    WHERE id_santri = ?
");

mysqli_stmt_bind_param($total, "i", $id_santri);
mysqli_stmt_execute($total);
$hasil_total = mysqli_stmt_get_result($total);
$jumlah_poin = mysqli_fetch_assoc($hasil_total);

// Mengambil riwayat pelanggaran anak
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

<nav class="navbar navbar-dark bg-success shadow-sm">
    <div class="container">
        <a href="dashboard.php" class="navbar-brand fw-bold">
            E-TAKZIR
        </a>

        <div class="d-flex gap-2">
            <a href="#riwayat" class="btn btn-light btn-sm">
                Riwayat Pelanggaran
            </a>

            <a href="../logout.php" class="btn btn-outline-light btn-sm">
                Logout
            </a>
        </div>
    </div>
</nav>

<div class="container py-4">

    <h2 class="fw-bold">Dashboard Orang Tua - test</h2>

    <p class="text-muted">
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
            <select name="id_anak" class="form-select"
                    onchange="this.form.submit()">

                <?php foreach ($daftar_anak as $anak) { ?>
                    <option value="<?php echo $anak['id_santri']; ?>"
                        <?php echo ($anak['id_santri'] == $id_santri) ? 'selected' : ''; ?>>

                        <?php echo htmlspecialchars($anak['nama_santri']); ?>
                        - Kelas <?php echo htmlspecialchars($anak['kelas']); ?>

                    </option>
                <?php } ?>

            </select>
        </form>
    </div>

    <!-- IDENTITAS DAN TOTAL POIN -->
    <div class="row g-3 mt-2">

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
                <h5 class="fw-bold">Total Poin Pelanggaran</h5>

                <h1 class="text-success fw-bold mt-3">
                    <?php echo $jumlah_poin['total_poin']; ?>
                </h1>

                <p class="text-muted">
                    Jumlah seluruh poin pelanggaran anak.
                </p>
            </div>
        </div>

    </div>

    <!-- RIWAYAT PELANGGARAN -->
    <div class="card shadow-sm border-0 p-4 mt-4" id="riwayat">

        <h5 class="fw-bold">Riwayat Pelanggaran Anak</h5>

        <p class="text-muted">
            Riwayat pelanggaran:
            <?php echo htmlspecialchars($data_anak['nama_santri']); ?>
        </p>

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
