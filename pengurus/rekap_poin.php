
<?php
session_start();

if (!isset($_SESSION['id_user']) || $_SESSION['role'] != 'pengurus') {
    header("Location: ../login.php");
    exit;
}

include '../koneksi.php';

$data = mysqli_query($conn, "
    SELECT 
        santri.id_santri,
        santri.nama_santri,
        santri.kelas,
        COUNT(pelanggaran.id_pelanggaran) AS jumlah_pelanggaran,
        COALESCE(SUM(pelanggaran.poin), 0) AS total_poin
    FROM santri
    LEFT JOIN pelanggaran 
        ON santri.id_santri = pelanggaran.id_santri
    GROUP BY santri.id_santri, santri.nama_santri, santri.kelas
    ORDER BY total_poin DESC
");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Poin - E-TAKZIR</title>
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
                    <a class="nav-link active" aria-current="page"
                        href="rekap_poin.php">
                        Rekap Poin
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="data_orang_tua.php">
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

    <h2>Rekap Poin Pelanggaran</h2>
    <p>Ringkasan jumlah pelanggaran dan total poin setiap santri.</p>

    <div class="card shadow-sm p-4">
        <div class="table-responsive">
            <table class="table table-bordered table-striped">
                <thead class="table-success">
                    <tr>
                        <th>No.</th>
                        <th>Nama Santri</th>
                        <th>Kelas</th>
                        <th>Jumlah Pelanggaran</th>
                        <th>Total Poin</th>
                    </tr>
                </thead>

                <tbody>
                    <?php $no = 1; ?>

                    <?php while ($row = mysqli_fetch_assoc($data)) { ?>
                        <tr>
                            <td><?php echo $no++; ?></td>
                            <td><?php echo htmlspecialchars($row['nama_santri']); ?></td>
                            <td><?php echo htmlspecialchars($row['kelas']); ?></td>
                            <td><?php echo $row['jumlah_pelanggaran']; ?></td>
                            <td>
                                <strong><?php echo $row['total_poin']; ?></strong>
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
