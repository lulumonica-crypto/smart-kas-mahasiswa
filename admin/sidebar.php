<?php
// Deteksi otomatis alamat dasar proyek
$scriptDir = str_replace(
    '\\',
    '/',
    dirname($_SERVER['SCRIPT_NAME'])
);

$baseProject = rtrim(
    str_replace('\\', '/', dirname($scriptDir)),
    '/'
);

$baseProject = ($baseProject === '')
    ? '/'
    : $baseProject . '/';

$baseAdmin = $baseProject . 'admin/';

$halaman = basename($_SERVER['PHP_SELF']);
?>

<!-- Sidebar -->
<aside class="app-sidebar bg-body-secondary shadow"
       data-bs-theme="dark">

    <!-- Brand -->
    <div class="sidebar-brand">
        <a href="<?= $baseAdmin ?>dashboard.php"
           class="brand-link">

            <span class="brand-text fw-light">
                <b>SMART KAS</b> MAHASISWA
            </span>

        </a>
    </div>

    <!-- Identitas Admin -->
    <div class="user-panel mt-2 pb-2 mb-2 d-flex">
        <div class="info" style="padding-left: 12px;">
            <span class="d-block text-white">
                <?= htmlspecialchars($_SESSION['nama'] ?? 'Admin'); ?> / Admin
            </span>
        </div>
    </div>

    <!-- Sidebar Wrapper -->
    <div class="sidebar-wrapper">
        <nav class="mt-2">

            <ul class="nav sidebar-menu flex-column"
                data-lte-toggle="treeview"
                role="menu"
                data-accordion="false">

                <!-- 1. Dashboard -->
                <li class="nav-item">
                    <a href="<?= $baseAdmin ?>dashboard.php"
                       class="nav-link <?= $halaman == 'dashboard.php' ? 'active' : '' ?>">

                        <i class="nav-icon bi bi-speedometer2"></i>
                        <p>Dashboard</p>

                    </a>
                </li>

                <!-- 2. Logout -->
                <li class="nav-item">
                    <a href="<?= $baseProject ?>logout.php"
                       class="nav-link">

                        <i class="nav-icon bi bi-box-arrow-right"></i>
                        <p>Logout</p>

                    </a>
                </li>

            </ul>

        </nav>
    </div>

</aside>
