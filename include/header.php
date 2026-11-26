<?php
if (!defined('ROOTPATH')) {
    define('ROOTPATH', $_SERVER['DOCUMENT_ROOT'] . '/starbuck');
}
if (file_exists(ROOTPATH . '/config/config.php')) {
    include_once ROOTPATH . '/config/config.php';
}

// Ambil daftar kasir untuk slider header
$header_cashiers = [];
if (isset($koneksi) && $koneksi) {
    $res_h_kasir = @mysqli_query($koneksi, "SELECT id_kasir, nama_kasir, email FROM kasir ORDER BY id_kasir ASC");
    if ($res_h_kasir) {
        while ($hk = mysqli_fetch_assoc($res_h_kasir)) {
            $header_cashiers[] = $hk;
        }
    }
}

// Deteksi kasir aktif (dari cookie, fallback ke kasir pertama)
$active_kasir_id = isset($_COOKIE['sb_active_kasir_id']) ? (int) $_COOKIE['sb_active_kasir_id'] : ($header_cashiers[0]['id_kasir'] ?? 0);
$active_kasir_nama = isset($_COOKIE['sb_active_kasir_nama']) ? $_COOKIE['sb_active_kasir_nama'] : ($header_cashiers[0]['nama_kasir'] ?? 'Kasir');

// Validasi keberadaan kasir aktif
$kasir_match = false;
foreach ($header_cashiers as $hk) {
    if ($hk['id_kasir'] == $active_kasir_id) {
        $active_kasir_nama = $hk['nama_kasir'];
        $kasir_match = true;
        break;
    }
}
if (!$kasir_match && !empty($header_cashiers)) {
    $active_kasir_id = (int) $header_cashiers[0]['id_kasir'];
    $active_kasir_nama = $header_cashiers[0]['nama_kasir'];
}

// Deteksi halaman aktif untuk penandaan menu
$current_uri = $_SERVER['REQUEST_URI'] ?? '';
$is_dashboard = strpos($current_uri, 'dashboard.php') !== false;
$is_cashiers = strpos($current_uri, '/cashiers/') !== false;
$is_products = strpos($current_uri, '/products/') !== false;
$is_transactions = strpos($current_uri, '/transactions/') !== false;
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Starbucks POS & Admin System</title>
    <link rel="stylesheet" href="/starbuck/assets/css/bootsrap.css">
    <link rel="stylesheet" href="/starbuck/assets/css/custom.css">
</head>

<body>

    <div class="sb-app-shell">

        <!-- SIDEBAR KIRI (DONEZO STYLE) -->
        <aside class="sb-sidebar">
            <!-- Brand Logo -->
            <a class="sb-brand" href="/starbuck/pages/dashboard.php">
                <div class="sb-brand-logo">
                    <svg viewBox="0 0 24 24">
                        <path
                            d="M18.5 3H6c-1.1 0-2 .9-2 2v5.71c0 3.83 2.95 7.18 6.78 7.29 3.96.12 7.22-3.06 7.22-7V8h.5c1.93 0 3.5-1.57 3.5-3.5S20.43 3 18.5 3zm-2 5h-11V5h11v3zm2 0h-.5V5h.5c.83 0 1.5.67 1.5 1.5S19.33 8 18.5 8zM4 19h16v2H4z" />
                    </svg>
                </div>
                <div class="sb-brand-text">
                    Starbucks
                    <span class="sb-brand-sub">POS System</span>
                </div>
            </a>

            <!-- Menu Utama -->
            <div class="sb-sidebar-group">
                <div class="sb-sidebar-heading">MENU</div>
                <ul class="sb-nav-links">
                    <li class="sb-nav-item">
                        <a class="sb-nav-link <?php echo $is_dashboard ? 'active' : ''; ?>"
                            href="/starbuck/pages/dashboard.php">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z" />
                            </svg>
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li class="sb-nav-item">
                        <a class="sb-nav-link <?php echo ($is_transactions && strpos($current_uri, 'add.php') !== false) ? 'active' : ''; ?>"
                            href="/starbuck/pages/transactions/add.php">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-2 10h-4v4h-2v-4H7v-2h4V7h2v4h4v2z" />
                            </svg>
                            <span>POS Kasir</span>
                        </a>
                    </li>
                    <li class="sb-nav-item">
                        <a class="sb-nav-link <?php echo ($is_transactions && strpos($current_uri, 'add.php') === false) ? 'active' : ''; ?>"
                            href="/starbuck/pages/transactions/list.php">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M14 2H6c-1.1 0-2 .9-2 2v16c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z" />
                            </svg>
                            <span>Riwayat Transaksi</span>
                        </a>
                    </li>
                    <li class="sb-nav-item">
                        <a class="sb-nav-link <?php echo $is_products ? 'active' : ''; ?>"
                            href="/starbuck/pages/products/list.php">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M20 3H4v10c0 2.21 1.79 4 4 4h6c2.21 0 4-1.79 4-4v-3h2c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 5h-2V5h2v3zM4 19h16v2H4z" />
                            </svg>
                            <span>Produk Menu</span>
                        </a>
                    </li>
                    <li class="sb-nav-item">
                        <a class="sb-nav-link <?php echo $is_cashiers ? 'active' : ''; ?>"
                            href="/starbuck/pages/cashiers/list.php">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z" />
                            </svg>
                            <span>Data Kasir</span>
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Menu Pintasan (General) -->
            <div class="sb-sidebar-group">
                <div class="sb-sidebar-heading">GENERAL</div>
                <ul class="sb-nav-links">
                    <li class="sb-nav-item">
                        <a class="sb-nav-link" href="/starbuck/pages/products/add.php">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z" />
                            </svg>
                            <span>Tambah Menu</span>
                        </a>
                    </li>
                    <li class="sb-nav-item">
                        <a class="sb-nav-link" href="/starbuck/pages/cashiers/add.php">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M15 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm-9-2V7H4v3H1v2h3v3h2v-3h3v-2H6zm9 4c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z" />
                            </svg>
                            <span>Tambah Kasir</span>
                        </a>
                    </li>
                </ul>
            </div>


        </aside>

        <!-- PANEL UTAMA KANAN -->
        <div class="sb-main-panel">

            <!-- TOPBAR PUTIH (DONEZO HEADER) -->
            <header class="sb-topbar">
                <!-- Left: Slider Pemilih Kasir Aktif -->
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <?php if (!empty($header_cashiers)): ?>
                        <div class="sb-cashier-slider-bar" id="sbCashierSliderBar">
                            <span class="sb-cashier-label">KASIR:</span>
                            <button type="button" class="sb-slider-btn" onclick="slideCashierNav(-1)"
                                title="Geser Kasir Sebelumnya">&lsaquo;</button>
                            <div class="sb-slider-viewport" id="sbSliderViewport">
                                <div class="sb-slider-track" id="sbSliderTrack">
                                    <?php foreach ($header_cashiers as $hk):
                                        $is_act = ($hk['id_kasir'] == $active_kasir_id);
                                        $ini = strtoupper(substr($hk['nama_kasir'], 0, 2));
                                        ?>
                                        <div class="sb-cashier-chip <?php echo $is_act ? 'active' : ''; ?>"
                                            data-id="<?php echo $hk['id_kasir']; ?>"
                                            data-name="<?php echo htmlspecialchars($hk['nama_kasir']); ?>"
                                            data-email="<?php echo htmlspecialchars($hk['email'] ?? 'kasir@starbucks.co.id'); ?>"
                                            onclick="selectActiveCashier(<?php echo $hk['id_kasir']; ?>, '<?php echo addslashes($hk['nama_kasir']); ?>', this)"
                                            title="Pilih <?php echo htmlspecialchars($hk['nama_kasir']); ?> sebagai kasir aktif">
                                            <span class="sb-chip-avatar"><?php echo $ini; ?></span>
                                            <span class="sb-chip-name"><?php echo htmlspecialchars($hk['nama_kasir']); ?></span>
                                            <?php if ($is_act): ?>
                                                <span class="sb-chip-dot"></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <button type="button" class="sb-slider-btn" onclick="slideCashierNav(1)"
                                title="Geser Kasir Berikutnya">&rsaquo;</button>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Right: Clock Pill & Active Cashier Profile Badge (Donezo Top Right Style) -->
                <div class="sb-topbar-right">
                    <div class="sb-live-clock" id="sbLiveClock">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor">
                            <path
                                d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67z" />
                        </svg>
                        <span id="sbClockText" role="timer" aria-label="Waktu saat ini dalam zona WITA">--:--:--
                            WITA</span>
                    </div>

                    <?php
                    $active_kasir_email = 'kasir@starbucks.co.id';
                    foreach ($header_cashiers as $hk) {
                        if ($hk['id_kasir'] == $active_kasir_id && !empty($hk['email'])) {
                            $active_kasir_email = $hk['email'];
                            break;
                        }
                    }
                    $active_ini = strtoupper(substr($active_kasir_nama, 0, 2));
                    ?>
                    <div class="sb-topbar-profile">
                        <div class="sb-topbar-avatar" id="topbarKasirAvatar">


                            <?php echo htmlspecialchars($active_ini); ?>
                        </div>
                        <div class="sb-topbar-user">

                            <div class="sb-topbar-name" id="topbarKasirName">


                                <?php echo htmlspecialchars($active_kasir_nama); ?>
                            </div>
                            <div class="sb-topbar-email" id="topbarKasirEmail">

                                <?php echo htmlspecialchars($active_kasir_email); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <script>
                function selectActiveCashier(id, name, el) {
                    var d = new Date();
                    d.setTime(d.getTime() + (30 * 24 * 60 * 60 * 1000));
                    var expires = "expires=" + d.toUTCString();
                    document.cookie = "sb_active_kasir_id=" + id + ";" + expires + ";path=/";
                    document.cookie = "sb_active_kasir_nama=" + encodeURIComponent(name) + ";" + expires + ";path=/";

                    try {
                        localStorage.setItem('sb_active_kasir_id', id);
                        localStorage.setItem('sb_active_kasir_nama', name);
                    } catch (e) { }

                    var chips = document.querySelectorAll('.sb-cashier-chip');
                    chips.forEach(function (c) {
                        c.classList.remove('active');
                        var dot = c.querySelector('.sb-chip-dot');
                        if (dot) dot.remove();
                    });

                    var email = 'kasir@starbucks.co.id';
                    if (el) {
                        el.classList.add('active');
                        var dot = document.createElement('span');
                        dot.className = 'sb-chip-dot';
                        el.appendChild(dot);
                        el.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
                        if (el.getAttribute('data-email')) {
                            email = el.getAttribute('data-email');
                        }
                    }

                    var inpId = document.getElementById('active_id_kasir');
                    var inpName = document.getElementById('active_nama_kasir');
                    if (inpId) inpId.value = id;
                    if (inpName) inpName.value = name;
                    var lblKasir = document.getElementById('displayActiveKasir');
                    if (lblKasir) lblKasir.textContent = name;
                    var rcptKasir = document.getElementById('receiptKasirName');
                    if (rcptKasir) rcptKasir.textContent = name;
                    var heroKasir = document.getElementById('heroKasirName');
                    if (heroKasir) heroKasir.textContent = name;

                    // Update Donezo Topbar Profile
                    var tbName = document.getElementById('topbarKasirName');
                    var tbEmail = document.getElementById('topbarKasirEmail');
                    var tbAvatar = document.getElementById('topbarKasirAvatar');
                    if (tbName) tbName.textContent = name;
                    if (tbEmail) tbEmail.textContent = email;
                    if (tbAvatar && name) tbAvatar.textContent = name.substring(0, 2).toUpperCase();
                }

                function slideCashierNav(direction) {
                    var vp = document.getElementById('sbSliderViewport');
                    if (vp) {
                        vp.scrollBy({ left: direction * 120, behavior: 'smooth' });
                    }
                }

                document.addEventListener('DOMContentLoaded', function () {
                    var actChip = document.querySelector('.sb-cashier-chip.active');
                    if (actChip) {
                        actChip.scrollIntoView({ block: 'nearest', inline: 'center' });
                    }
                });
            </script>

            <!-- Page Content Wrapper -->
            <main class="sb-wrapper">