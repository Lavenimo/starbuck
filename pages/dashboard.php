<?php
date_default_timezone_set('Asia/Makassar');
if (!defined('ROOTPATH')) {
    define('ROOTPATH', $_SERVER['DOCUMENT_ROOT'] . '/starbuck');
}
include ROOTPATH . '/include/header.php';
include ROOTPATH . '/config/config.php';

/**
 * Helper eksekusi query SELECT menggunakan MySQLi Prepared Statement
 */
function sb_fetch_all_prepared($koneksi, $sql, $types = '', $params = []) {
    $rows = [];
    if (!$koneksi) return $rows;
    $stmt = @mysqli_prepare($koneksi, $sql);
    if (!$stmt) return $rows;
    if ($types !== '' && !empty($params)) {
        @mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (@mysqli_stmt_execute($stmt)) {
        $result = @mysqli_stmt_get_result($stmt);
        if ($result) {
            while ($r = mysqli_fetch_assoc($result)) {
                $rows[] = $r;
            }
        }
    }
    @mysqli_stmt_close($stmt);
    return $rows;
}

// 0. Parameter Filter Periode Waktu
$allowed_periods = ['today', '7days', 'month', 'all'];
$periode = isset($_GET['periode']) && in_array($_GET['periode'], $allowed_periods, true) ? $_GET['periode'] : 'all';

$today_date     = date('Y-m-d');
$seven_days_ago = date('Y-m-d', strtotime('-6 days'));
$month_start    = date('Y-m-01');
$month_end      = date('Y-m-t');

$where_sql    = '';
$bind_types   = '';
$bind_params  = [];
$periode_text = 'Semua Waktu';

if ($periode === 'today') {
    $where_sql    = 'WHERE t.tanggal = ?';
    $bind_types   = 's';
    $bind_params  = [$today_date];
    $periode_text = 'Hari Ini (' . date('d M Y') . ')';
} elseif ($periode === '7days') {
    $where_sql    = 'WHERE t.tanggal >= ? AND t.tanggal <= ?';
    $bind_types   = 'ss';
    $bind_params  = [$seven_days_ago, $today_date];
    $periode_text = '7 Hari Terakhir';
} elseif ($periode === 'month') {
    $where_sql    = 'WHERE t.tanggal >= ? AND t.tanggal <= ?';
    $bind_types   = 'ss';
    $bind_params  = [$month_start, $month_end];
    $periode_text = 'Bulan Ini (' . date('M Y') . ')';
}

// 1. Total Kasir & Fallback Nama Staf Kasir
$total_kasir = 0;
$default_db_kasir = $active_kasir_nama;
$kasir_rows = sb_fetch_all_prepared($koneksi, "SELECT id_kasir, nama_kasir FROM kasir ORDER BY id_kasir ASC");
$total_kasir = count($kasir_rows);
if (!empty($kasir_rows[0]['nama_kasir'])) {
    $default_db_kasir = $kasir_rows[0]['nama_kasir'];
}

// 2. Total Produk & Deteksi Kolom Stok
$total_produk = 0;
$has_produk_table = false;
$stok_col = null;
$produk_pk = 'id_produk';
$res_chk_prod = @mysqli_query($koneksi, "SHOW TABLES LIKE 'produk'");
if ($res_chk_prod && mysqli_num_rows($res_chk_prod) > 0) {
    $has_produk_table = true;
    $prod_cnt_rows = sb_fetch_all_prepared($koneksi, "SELECT COUNT(*) AS total FROM produk");
    $total_produk = (int)($prod_cnt_rows[0]['total'] ?? 0);

    $res_p_cols = @mysqli_query($koneksi, "SHOW COLUMNS FROM produk");
    if ($res_p_cols) {
        $p_cols = [];
        while ($pc = mysqli_fetch_assoc($res_p_cols)) {
            $p_cols[] = $pc['Field'];
        }
        if (!in_array('id_produk', $p_cols, true) && in_array('id', $p_cols, true)) {
            $produk_pk = 'id';
        }
        foreach (['stok', 'stock', 'kuantitas_stok', 'sisa_stok'] as $candidate) {
            if (in_array($candidate, $p_cols, true)) {
                $stok_col = $candidate;
                break;
            }
        }
    }
}

// 3. Total Transaksi & Total Omset Periode Aktif
$total_transaksi = 0;
$total_pendapatan = 0;
$has_trx_table = false;
$trx_has_id_kasir = false;
$res_chk_trx = @mysqli_query($koneksi, "SHOW TABLES LIKE 'transaksi'");
if ($res_chk_trx && mysqli_num_rows($res_chk_trx) > 0) {
    $has_trx_table = true;
    $res_t_cols = @mysqli_query($koneksi, "SHOW COLUMNS FROM transaksi");
    if ($res_t_cols) {
        while ($tc = mysqli_fetch_assoc($res_t_cols)) {
            if ($tc['Field'] === 'id_kasir') {
                $trx_has_id_kasir = true;
            }
        }
    }

    $sql_kpi = "SELECT COUNT(*) AS total_trx, COALESCE(SUM(t.total), 0) AS total_omset FROM transaksi t $where_sql";
    $kpi_rows = sb_fetch_all_prepared($koneksi, $sql_kpi, $bind_types, $bind_params);
    if (!empty($kpi_rows)) {
        $total_transaksi  = (int)($kpi_rows[0]['total_trx'] ?? 0);
        $total_pendapatan = round((float)($kpi_rows[0]['total_omset'] ?? 0));
    }
}

// 4. Katalog Seluruh Menu & Perhitungan Penjualan Akurat (Termasuk Multi-Produk di detail_transaksi)
$is_real_stock_mode = ($stok_col !== null);
$katalog_menu = [];
$menu_id_by_name = [];
if ($has_produk_table) {
    $select_stok_expr = $is_real_stock_mode ? ", $stok_col AS stok_val" : ", NULL AS stok_val";
    $sql_katalog = "SELECT $produk_pk AS id_produk, nama_produk, harga, gambar $select_stok_expr
                    FROM produk
                    ORDER BY nama_produk ASC";
    $rows_katalog = sb_fetch_all_prepared($koneksi, $sql_katalog);
    foreach ($rows_katalog as $kp) {
        $pid = (string)$kp['id_produk'];
        $nm_clean = trim((string)$kp['nama_produk']);
        $katalog_menu[$pid] = [
            'id_produk'   => $pid,
            'nama_produk' => $nm_clean,
            'harga'       => round((float)($kp['harga'] ?? 0)),
            'gambar'      => $kp['gambar'] ?? '',
            'stok_val'    => $is_real_stock_mode ? (int)($kp['stok_val'] ?? 0) : null,
            'terjual_val' => 0,
            'omset_val'   => 0,
            'trx_count'   => 0,
        ];
        if ($nm_clean !== '') {
            $menu_id_by_name[strtolower($nm_clean)] = $pid;
        }
    }
}

$has_detail_table = false;
$dt_qty_col = null;
$dt_has_harga = false;
$dt_has_subtotal = false;
$dt_has_nama = false;
$res_chk_dt = @mysqli_query($koneksi, "SHOW TABLES LIKE 'detail_transaksi'");
if ($res_chk_dt && mysqli_num_rows($res_chk_dt) > 0) {
    $has_detail_table = true;
    $res_dt_cols = @mysqli_query($koneksi, "SHOW COLUMNS FROM detail_transaksi");
    if ($res_dt_cols) {
        $dt_cols_list = [];
        while ($dc = mysqli_fetch_assoc($res_dt_cols)) {
            $dt_cols_list[] = $dc['Field'];
        }
        foreach (['jumlah', 'qty', 'banyak', 'kuantitas'] as $qc) {
            if (in_array($qc, $dt_cols_list, true)) {
                $dt_qty_col = $qc;
                break;
            }
        }
        $dt_has_harga = in_array('harga', $dt_cols_list, true);
        $dt_has_subtotal = in_array('subtotal', $dt_cols_list, true);
        $dt_has_nama = in_array('nama_produk', $dt_cols_list, true);
    }
}

$total_cups_period = 0;
$seen_trx_per_kat = [];
$details_by_trx_period = [];
$modal_items_by_trx = [];

$accumulate_menu_sale = function($pid_in, $nama_in, $qty_in, $omset_in, $trx_id_in) use (
    &$katalog_menu, &$menu_id_by_name, &$total_cups_period, &$seen_trx_per_kat
) {
    $pid_clean = trim((string)$pid_in);
    $nama_clean = trim((string)$nama_in);
    $qty_num = max(1, (int)$qty_in);
    $omset_num = max(0, (float)$omset_in);

    $resolved_pid = '';
    if ($pid_clean !== '' && isset($katalog_menu[$pid_clean])) {
        $resolved_pid = $pid_clean;
    } elseif ($nama_clean !== '' && isset($menu_id_by_name[strtolower($nama_clean)])) {
        $resolved_pid = $menu_id_by_name[strtolower($nama_clean)];
    }

    if ($resolved_pid !== '' && isset($katalog_menu[$resolved_pid])) {
        if ($omset_num <= 0) {
            $omset_num = $katalog_menu[$resolved_pid]['harga'] * $qty_num;
        }
        $katalog_menu[$resolved_pid]['terjual_val'] += $qty_num;
        $katalog_menu[$resolved_pid]['omset_val'] += $omset_num;
        if (!isset($seen_trx_per_kat[$resolved_pid][$trx_id_in])) {
            $seen_trx_per_kat[$resolved_pid][$trx_id_in] = true;
            $katalog_menu[$resolved_pid]['trx_count']++;
        }
    }
    $total_cups_period += $qty_num;
};

if ($has_trx_table) {
    if ($has_detail_table) {
        $sel_qty_dt = $dt_qty_col ? "dt.$dt_qty_col AS dt_qty" : "1 AS dt_qty";
        $sel_hrg_dt = $dt_has_harga ? "dt.harga AS dt_harga" : "0 AS dt_harga";
        $sel_sub_dt = $dt_has_subtotal ? "dt.subtotal AS dt_sub" : "0 AS dt_sub";
        $sel_nm_dt  = $dt_has_nama ? "dt.nama_produk AS dt_nama" : "'' AS dt_nama";

        $sql_dt_period = "SELECT dt.id_transaksi, dt.id_produk, $sel_qty_dt, $sel_hrg_dt, $sel_sub_dt, $sel_nm_dt
                          FROM detail_transaksi dt
                          INNER JOIN transaksi t ON dt.id_transaksi = t.id_transaksi
                          $where_sql";
        $rows_dt_period = sb_fetch_all_prepared($koneksi, $sql_dt_period, $bind_types, $bind_params);
        foreach ($rows_dt_period as $dr) {
            $details_by_trx_period[(string)$dr['id_transaksi']][] = $dr;
        }
    }

    $sql_trx_period = "SELECT t.id_transaksi, t.nama_produk, t.jumlah, t.harga, t.subtotal, t.total
                       FROM transaksi t
                       $where_sql";
    $rows_trx_period = sb_fetch_all_prepared($koneksi, $sql_trx_period, $bind_types, $bind_params);

    foreach ($rows_trx_period as $tr) {
        $tid = (string)$tr['id_transaksi'];
        if (!empty($details_by_trx_period[$tid])) {
            foreach ($details_by_trx_period[$tid] as $dr) {
                $d_pid = trim((string)($dr['id_produk'] ?? ''));
                $d_qty = max(1, (int)($dr['dt_qty'] ?? 1));
                $d_nm  = trim((string)($dr['dt_nama'] ?? ''));
                $d_hrg = (float)($dr['dt_harga'] ?? 0);
                $d_sub = (float)($dr['dt_sub'] ?? 0);
                if ($d_pid !== '' && isset($katalog_menu[$d_pid])) {
                    if ($d_nm === '') $d_nm = $katalog_menu[$d_pid]['nama_produk'];
                    if ($d_hrg <= 0) $d_hrg = (float)$katalog_menu[$d_pid]['harga'];
                }
                if ($d_sub <= 0 && $d_hrg > 0) {
                    $d_sub = $d_hrg * $d_qty;
                }
                $accumulate_menu_sale($d_pid, $d_nm, $d_qty, $d_sub, $tid);
                $modal_items_by_trx[$tid][] = [
                    'nama'     => $d_nm !== '' ? $d_nm : 'Menu Kopi',
                    'qty'      => $d_qty,
                    'harga'    => round($d_hrg),
                    'subtotal' => round($d_sub)
                ];
            }
        } else {
            $raw_nama = trim((string)($tr['nama_produk'] ?? ''));
            if ($raw_nama === '') continue;
            $parts = array_map('trim', explode(',', $raw_nama));
            if (count($parts) > 1) {
                foreach ($parts as $part) {
                    if ($part === '') continue;
                    $p_nama = $part;
                    $p_qty = 1;
                    if (preg_match('/^(.+?)\s*\((\d+)\)$/', $part, $m)) {
                        $p_nama = trim($m[1]);
                        $p_qty = max(1, (int)$m[2]);
                    }
                    $p_hrg = isset($menu_id_by_name[strtolower($p_nama)])
                        ? (float)$katalog_menu[$menu_id_by_name[strtolower($p_nama)]]['harga']
                        : 0;
                    $p_sub = $p_hrg * $p_qty;
                    $accumulate_menu_sale('', $p_nama, $p_qty, $p_sub, $tid);
                    $modal_items_by_trx[$tid][] = [
                        'nama'     => $p_nama,
                        'qty'      => $p_qty,
                        'harga'    => round($p_hrg),
                        'subtotal' => round($p_sub)
                    ];
                }
            } else {
                $s_nama = $raw_nama;
                $s_qty = max(1, (int)($tr['jumlah'] ?? 1));
                if (preg_match('/^(.+?)\s*\((\d+)\)$/', $raw_nama, $m)) {
                    $s_nama = trim($m[1]);
                    if (empty($tr['jumlah'])) {
                        $s_qty = max(1, (int)$m[2]);
                    }
                }
                $s_omset = (float)($tr['subtotal'] ?? 0);
                if ($s_omset <= 0) {
                    $s_omset = (float)($tr['total'] ?? 0);
                }
                $s_hrg = (float)($tr['harga'] ?? 0);
                if ($s_hrg <= 0 && $s_qty > 0) {
                    $s_hrg = $s_omset / $s_qty;
                }
                $accumulate_menu_sale('', $s_nama, $s_qty, $s_omset, $tid);
                $modal_items_by_trx[$tid][] = [
                    'nama'     => $s_nama,
                    'qty'      => $s_qty,
                    'harga'    => round($s_hrg),
                    'subtotal' => round($s_omset)
                ];
            }
        }
    }
}

// 5. Susun Panel Terpadu Performa & Pantauan Menu (urutkan dari terlaris)
$pantauan_menu_list = array_values($katalog_menu);
usort($pantauan_menu_list, function($a, $b) {
    if ($b['terjual_val'] !== $a['terjual_val']) {
        return $b['terjual_val'] <=> $a['terjual_val'];
    }
    if ($b['omset_val'] !== $a['omset_val']) {
        return $b['omset_val'] <=> $a['omset_val'];
    }
    return strcasecmp($a['nama_produk'], $b['nama_produk']);
});

$max_sold_qty         = 1;
$count_pantauan_all   = count($pantauan_menu_list);
$count_pantauan_laris = 0;
$count_pantauan_low   = 0;
$count_pantauan_zero  = 0;
foreach ($pantauan_menu_list as $pm) {
    if ((int)$pm['terjual_val'] > $max_sold_qty) {
        $max_sold_qty = (int)$pm['terjual_val'];
    }
    $metric_val = $is_real_stock_mode ? (int)($pm['stok_val'] ?? 0) : (int)$pm['terjual_val'];
    if ((int)$pm['terjual_val'] > 0) {
        $count_pantauan_laris++;
    }
    if ($metric_val < 5) {
        $count_pantauan_low++;
    }
    if ((int)$pm['terjual_val'] <= 0) {
        $count_pantauan_zero++;
    }
}

// 6. Data Transaksi Terkini (3 baris ringkas agar seimbang dengan grafik yang lebih besar tanpa scroll)
$transaksi_terbaru = [];
if ($has_trx_table) {
    $join_kasir_sql = $trx_has_id_kasir ? "LEFT JOIN kasir k ON t.id_kasir = k.id_kasir" : "";
    $select_kasir_sql = $trx_has_id_kasir ? ", k.nama_kasir AS rel_nama_kasir" : ", NULL AS rel_nama_kasir";

    $sql_trx = "SELECT t.* $select_kasir_sql
                FROM transaksi t
                $join_kasir_sql
                $where_sql
                ORDER BY t.id_transaksi DESC
                LIMIT 3";
    $transaksi_terbaru = sb_fetch_all_prepared($koneksi, $sql_trx, $bind_types, $bind_params);
}

// 7. Data Grafik Tren Penjualan (10 transaksi terakhir pada periode aktif)
$chart_points_data = [];
if ($has_trx_table) {
    $sql_chart = "SELECT t.id_transaksi, t.nama_produk, t.total, t.tanggal, t.waktu
                  FROM transaksi t
                  $where_sql
                  ORDER BY t.id_transaksi DESC
                  LIMIT 10";
    $chart_points_data = sb_fetch_all_prepared($koneksi, $sql_chart, $bind_types, $bind_params);
    if (!empty($chart_points_data)) {
        $chart_points_data = array_reverse($chart_points_data);
    }
}

$chart_max_val = 100000;
$peak_idx = 0;
$peak_val = 0;
foreach ($chart_points_data as $i => $cp) {
    $v = round((float)($cp['total'] ?? 0));
    if ($v > $peak_val) {
        $peak_val = $v;
        $peak_idx = $i;
    }
}
if ($peak_val > 0) {
    $chart_max_val = ceil(($peak_val * 1.18) / 10000) * 10000;
}

$svg_coords = [];
$count_pts = count($chart_points_data);
if ($count_pts > 1) {
    $step_x = (580 - 52) / ($count_pts - 1);
    foreach ($chart_points_data as $i => $cp) {
        $v = round((float)($cp['total'] ?? 0));
        $x = round(52 + ($i * $step_x), 1);
        $y = round(140 - (($v / $chart_max_val) * 112), 1);
        $trx_code = '#TRX-' . str_pad($cp['id_transaksi'], 2, '0', STR_PAD_LEFT);
        $dt_raw = trim(($cp['tanggal'] ?? '') . ' ' . ($cp['waktu'] ?? ''));
        $ts = $dt_raw !== '' ? strtotime($dt_raw) : false;
        $time_info = $ts ? date('d M H:i', $ts) : '';
        $menu_info = !empty($cp['nama_produk']) ? $cp['nama_produk'] : 'Pesanan';
        $svg_coords[] = [
            'x'     => $x,
            'y'     => $y,
            'val'   => $v,
            'label' => $trx_code,
            'code'  => $trx_code,
            'title' => trim($trx_code . ($time_info !== '' ? ' • ' . $time_info : '') . ' • ' . $menu_info)
        ];
    }
} elseif ($count_pts === 1) {
    $v = round((float)$chart_points_data[0]['total']);
    $y = round(140 - (($v / $chart_max_val) * 112), 1);
    $trx_code = '#TRX-' . str_pad($chart_points_data[0]['id_transaksi'], 2, '0', STR_PAD_LEFT);
    $dt_raw = trim(($chart_points_data[0]['tanggal'] ?? '') . ' ' . ($chart_points_data[0]['waktu'] ?? ''));
    $ts = $dt_raw !== '' ? strtotime($dt_raw) : false;
    $time_info = $ts ? date('d M H:i', $ts) : '';
    $menu_info = $chart_points_data[0]['nama_produk'] ?? 'Pesanan';
    $svg_coords = [
        ['x' => 52,  'y' => 134, 'val' => 0,  'label' => 'Awal',    'code' => 'Awal',    'title' => 'Awal Periode'],
        ['x' => 316, 'y' => $y,  'val' => $v, 'label' => $trx_code, 'code' => $trx_code, 'title' => trim($trx_code . ($time_info !== '' ? ' • ' . $time_info : '') . ' • ' . $menu_info)],
        ['x' => 580, 'y' => min(138, $y + 12), 'val' => $v, 'label' => 'Kini', 'code' => $trx_code, 'title' => $trx_code]
    ];
    $peak_idx = 1;
} else {
    $svg_coords = [
        ['x' => 52,  'y' => 134, 'val' => 0, 'label' => '-', 'code' => '-', 'title' => 'Belum ada data'],
        ['x' => 316, 'y' => 134, 'val' => 0, 'label' => '-', 'code' => '-', 'title' => 'Belum ada data'],
        ['x' => 580, 'y' => 134, 'val' => 0, 'label' => '-', 'code' => '-', 'title' => 'Belum ada data']
    ];
    $peak_idx = 1;
}

$poly_points = [];
foreach ($svg_coords as $pt) {
    $poly_points[] = $pt['x'] . ',' . $pt['y'];
}
$line_points_str = implode(' ', $poly_points);
$first_x = $svg_coords[0]['x'];
$last_x  = $svg_coords[count($svg_coords) - 1]['x'];
$area_points_str = $first_x . ',140 ' . $line_points_str . ' ' . $last_x . ',140';
$peak_pt = $svg_coords[$peak_idx] ?? $svg_coords[0];
?>

<div class="container-fluid px-0 sb-compact-dashboard">

    <!-- HEADER BAR RINGKAS -->
    <div class="sb-dash-header">
        <div>
            <h1 class="sb-compact-title">Dashboard</h1>
        </div>

        <div class="sb-dash-header-actions">
            <div class="sb-period-filter" role="navigation" aria-label="Filter Periode Waktu">
                <a href="?periode=today" class="sb-period-btn <?php echo $periode === 'today' ? 'active' : ''; ?>">Hari Ini</a>
                <a href="?periode=7days" class="sb-period-btn <?php echo $periode === '7days' ? 'active' : ''; ?>">7 Hari</a>
                <a href="?periode=month" class="sb-period-btn <?php echo $periode === 'month' ? 'active' : ''; ?>">Bulan Ini</a>
                <a href="?periode=all" class="sb-period-btn <?php echo $periode === 'all' ? 'active' : ''; ?>">Semua</a>
            </div>
            <a href="/starbuck/pages/transactions/add.php" class="sb-gk-action-btn sb-gk-action-primary">+ POS Kasir</a>
        </div>
    </div>

    <!-- BARIS 1: 4 KARTU KPI SATU BARIS RINGKAS -->
    <div class="sb-dash-kpi-grid">
        <!-- 1. Total Omset -->
        <div class="sb-gk-stat-card sb-dash-kpi-single">
            <div class="sb-gk-stat-main mb-0">
                <div class="sb-gk-icon" style="background:#143628; color:#ffffff;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M21 18v1c0 1.1-.9 2-2 2H5c-1.11 0-2-.9-2-2V5c0-1.1.89-2 2-2h14c1.1 0 2 .9 2 2v1h-9c-1.11 0-2 .9-2 2v8c0 1.1.89 2 2 2h9zm-9-2h10V8H12v8zm4-2.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z"/>
                    </svg>
                </div>
                <div class="sb-gk-info">
                    <div class="sb-gk-label">Total Omset</div>
                    <div class="sb-gk-val-row">
                        <span class="sb-gk-val">Rp <?php echo number_format($total_pendapatan, 0, ',', '.'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Total Transaksi -->
        <div class="sb-gk-stat-card sb-dash-kpi-single">
            <div class="sb-gk-stat-main mb-0">
                <div class="sb-gk-icon" style="background:#006241; color:#ffffff;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49c.08-.14.12-.31.12-.48 0-.55-.45-1-1-1H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z"/>
                    </svg>
                </div>
                <div class="sb-gk-info">
                    <div class="sb-gk-label">Total Transaksi</div>
                    <div class="sb-gk-val-row justify-content-between">
                        <span class="sb-gk-val"><?php echo number_format($total_transaksi); ?> Order</span>
                        <span class="sb-dash-kpi-pill"><?php echo number_format($total_cups_period); ?> cup</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Produk Menu -->
        <div class="sb-gk-stat-card sb-dash-kpi-single">
            <div class="sb-gk-stat-main mb-0">
                <div class="sb-gk-icon" style="background:#2E8B6D; color:#ffffff;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M20 3H4v10c0 2.21 1.79 4 4 4h6c2.21 0 4-1.79 4-4v-3h2c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 5h-2V5h2v3zM4 19h16v2H4z"/>
                    </svg>
                </div>
                <div class="sb-gk-info">
                    <div class="sb-gk-label">Produk Menu</div>
                    <div class="sb-gk-val-row justify-content-between">
                        <span class="sb-gk-val"><?php echo number_format($total_produk); ?> Menu</span>
                        <a href="/starbuck/pages/products/list.php" class="sb-dash-kpi-link">Kelola &rarr;</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Data Kasir -->
        <div class="sb-gk-stat-card sb-dash-kpi-single">
            <div class="sb-gk-stat-main mb-0">
                <div class="sb-gk-icon" style="background:#58B496; color:#ffffff;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5s-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/>
                    </svg>
                </div>
                <div class="sb-gk-info">
                    <div class="sb-gk-label">Data Kasir</div>
                    <div class="sb-gk-val-row justify-content-between">
                        <span class="sb-gk-val"><?php echo number_format($total_kasir); ?> Staf</span>
                        <a href="/starbuck/pages/cashiers/list.php" class="sb-dash-kpi-link">Kelola &rarr;</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- BARIS 2: 2-COLUMN MAIN BENTO GRID -->
    <div class="sb-dash-bento-grid">

        <!-- KOLOM KIRI: TREN PENJUALAN (LEBIH BESAR) + TRANSAKSI TERKINI -->
        <div class="sb-dash-left-col">

            <!-- Panel 1: Tren Penjualan -->
            <div class="sb-gk-panel sb-dash-panel-compact">
                <div class="sb-gk-panel-head">
                    <h2 class="sb-gk-panel-title">Tren Penjualan</h2>
                    <span class="sb-gk-filter-pill"><?php echo htmlspecialchars($periode_text); ?></span>
                </div>

                <div class="sb-area-chart-wrap">
                    <svg viewBox="0 0 610 172" class="sb-area-chart-svg-compact">
                        <defs>
                            <linearGradient id="sbAreaGrad" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#1E6B52" stop-opacity="0.28"/>
                                <stop offset="100%" stop-color="#1E6B52" stop-opacity="0.0"/>
                            </linearGradient>
                        </defs>

                        <?php
                        $y_steps = 3;
                        for ($s = 0; $s <= $y_steps; $s++):
                            $y_pos = round(28 + ($s * (112 / $y_steps)), 1);
                            $val_step = round($chart_max_val * (1 - ($s / $y_steps)));
                            $lbl_y = $val_step >= 1000 ? round($val_step / 1000) . 'k' : $val_step;
                        ?>
                            <text x="6" y="<?php echo $y_pos + 3; ?>" class="sb-chart-axis-text"><?php echo $lbl_y; ?></text>
                            <line x1="42" y1="<?php echo $y_pos; ?>" x2="588" y2="<?php echo $y_pos; ?>" class="sb-chart-grid-line"/>
                        <?php endfor; ?>

                        <polygon points="<?php echo $area_points_str; ?>" fill="url(#sbAreaGrad)"/>
                        <polyline points="<?php echo $line_points_str; ?>" fill="none" stroke="#1E6B52" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>

                        <?php
                        $total_svg_pts = count($svg_coords);
                        foreach ($svg_coords as $idx => $pt):
                            $show_x_label = ($total_svg_pts <= 7) || ($idx === 0) || ($idx === $total_svg_pts - 1) || ($idx % 2 === 0);
                            $pt_title_js = htmlspecialchars(mb_strimwidth($pt['title'], 0, 26, '..'), ENT_QUOTES);
                            $pt_rp_js = 'Rp ' . number_format($pt['val'], 0, ',', '.');
                        ?>
                            <?php if ($show_x_label): ?>
                                <text x="<?php echo $pt['x']; ?>" y="160" text-anchor="middle" class="sb-chart-axis-text"><?php echo htmlspecialchars($pt['label']); ?></text>
                            <?php endif; ?>
                            <circle cx="<?php echo $pt['x']; ?>"
                                    cy="<?php echo $pt['y']; ?>"
                                    r="<?php echo ($idx === $peak_idx) ? '5' : '4.5'; ?>"
                                    fill="<?php echo ($idx === $peak_idx) ? '#1E6B52' : '#ffffff'; ?>"
                                    stroke="#1E6B52"
                                    stroke-width="2.2"
                                    class="sb-dash-chart-dot"
                                    onmouseenter="showChartPointTip(<?php echo $pt['x']; ?>, <?php echo $pt['y']; ?>, '<?php echo $pt_title_js; ?>', '<?php echo $pt_rp_js; ?>')"
                                    onmouseleave="resetChartPointTip()">
                                <title><?php echo htmlspecialchars($pt['title'] . ' (' . $pt_rp_js . ')'); ?></title>
                            </circle>
                        <?php endforeach; ?>

                        <?php
                        $tip_w = 148;
                        $tip_h = 36;
                        $tip_x = max(44, min(588 - $tip_w, $peak_pt['x'] - ($tip_w / 2)));
                        $tip_y = max(3, $peak_pt['y'] - $tip_h - 8);
                        ?>
                        <g id="sbChartTooltip"
                           transform="translate(<?php echo $tip_x; ?>, <?php echo $tip_y; ?>)"
                           data-default-x="<?php echo $tip_x; ?>"
                           data-default-y="<?php echo $tip_y; ?>"
                           data-default-title="<?php echo htmlspecialchars(mb_strimwidth($peak_pt['title'], 0, 26, '..'), ENT_QUOTES); ?>"
                           data-default-val="Rp <?php echo number_format($peak_val, 0, ',', '.'); ?>"
                           style="pointer-events:none;">
                            <rect x="0" y="0" width="<?php echo $tip_w; ?>" height="<?php echo $tip_h; ?>" rx="7" fill="#143628"/>
                            <text id="sbChartTipTitle" x="10" y="13.5" fill="#A7F3D0" font-size="8" font-weight="600"><?php echo htmlspecialchars(mb_strimwidth($peak_pt['title'], 0, 24, '..')); ?></text>
                            <text id="sbChartTipVal" x="10" y="28.5" fill="#FFFFFF" font-size="11" font-weight="800">Rp <?php echo number_format($peak_val, 0, ',', '.'); ?></text>
                        </g>
                    </svg>
                </div>
            </div>

            <!-- Panel 2: Transaksi Terkini (3 Baris Read-Only) -->
            <div class="sb-gk-panel sb-dash-panel-compact flex-grow-1">
                <div class="sb-gk-panel-head">
                    <h2 class="sb-gk-panel-title">Transaksi Terkini</h2>
                    <a href="/starbuck/pages/transactions/list.php" class="sb-gk-action-btn">Lihat Semua</a>
                </div>

                <div class="sb-table-wrap">
                    <table class="sb-gk-table sb-dash-table-compact">
                        <thead>
                            <tr>
                                <th>ID Order</th>
                                <th>Menu Pesanan</th>
                                <th>Waktu</th>
                                <th>Kasir</th>
                                <th>Total</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transaksi_terbaru)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-3 text-muted" style="font-size:0.8rem;">
                                        Belum ada transaksi pada periode <?php echo htmlspecialchars($periode_text); ?>.
                                    </td>
                                </tr>
                            <?php else:
                                foreach ($transaksi_terbaru as $t):
                                    $trx_id = (int)$t['id_transaksi'];
                                    $trx_code = '#TRX-' . str_pad($trx_id, 3, '0', STR_PAD_LEFT);
                                    $nama_item = !empty($t['nama_produk']) ? $t['nama_produk'] : 'Pesanan Kopi';
                                    $qty = !empty($t['jumlah']) && (int)$t['jumlah'] > 0 ? (int)$t['jumlah'] : 1;
                                    $subtotal_clean = round((float)($t['subtotal'] ?? 0));
                                    $pajak_clean    = round((float)($t['pajak'] ?? 0));
                                    $total_clean    = round((float)($t['total'] ?? 0));
                                    $harga_clean    = !empty($t['harga']) && (float)$t['harga'] > 0
                                        ? round((float)$t['harga'])
                                        : ($qty > 0 && $subtotal_clean > 0 ? round($subtotal_clean / $qty) : $total_clean);

                                    $raw_kasir = trim($t['rel_nama_kasir'] ?? ($t['nama_kasir'] ?? ''));
                                    if ($raw_kasir === '' || strcasecmp($raw_kasir, 'Kasir Starbucks') === 0) {
                                        $kasir_display = $default_db_kasir;
                                    } else {
                                        $kasir_display = $raw_kasir;
                                    }
                                    $tgl_display   = $t['tanggal'] ?? '-';
                                    $waktu_display = $t['waktu'] ?? '-';
                                    $ts_row = strtotime($tgl_display . ' ' . $waktu_display);
                                    $waktu_ringkas = $ts_row ? date('d M H:i', $ts_row) : $tgl_display;

                                    $items_for_modal = $modal_items_by_trx[(string)$trx_id] ?? [[
                                        'nama'     => $nama_item,
                                        'qty'      => $qty,
                                        'harga'    => $harga_clean,
                                        'subtotal' => $subtotal_clean
                                    ]];
                                    $items_json = htmlspecialchars(json_encode($items_for_modal), ENT_QUOTES, 'UTF-8');

                                    // Ringkaskan tampilan nama menu multi-produk agar rapi di tabel
                                    if (count($items_for_modal) > 1) {
                                        $menu_display = $items_for_modal[0]['nama'] . ' +' . (count($items_for_modal) - 1) . ' lainnya';
                                    } else {
                                        $menu_display = $items_for_modal[0]['nama'];
                                    }
                            ?>
                                <tr>
                                    <td class="text-muted fw-semibold" style="white-space:nowrap;"><?php echo htmlspecialchars($trx_code); ?></td>
                                    <td>
                                        <div class="d-flex align-items-center" style="max-width:215px;">
                                            <span class="fw-semibold text-dark text-truncate" title="<?php echo htmlspecialchars($nama_item); ?>">
                                                <?php echo htmlspecialchars($menu_display); ?>
                                            </span>
                                            <span class="sb-dash-cup-pill flex-shrink-0"><?php echo $qty; ?> cup</span>
                                        </div>
                                    </td>
                                    <td class="text-muted" style="white-space:nowrap;"><?php echo htmlspecialchars($waktu_ringkas); ?></td>
                                    <td style="white-space:nowrap;">
                                        <span class="sb-status-indicator">
                                            <span class="sb-status-dot"></span>
                                            <?php echo htmlspecialchars($kasir_display); ?>
                                        </span>
                                    </td>
                                    <td class="fw-bold" style="color:var(--sb-dark-green); white-space:nowrap;">
                                        Rp <?php echo number_format($total_clean, 0, ',', '.'); ?>
                                    </td>
                                    <td class="text-end" style="white-space:nowrap;">
                                        <button type="button"
                                                class="sb-gk-detail-btn"
                                                data-items="<?php echo $items_json; ?>"
                                                onclick="bukaDetailTransaksi('<?php echo htmlspecialchars($trx_code, ENT_QUOTES); ?>', '<?php echo htmlspecialchars(addslashes($nama_item), ENT_QUOTES); ?>', <?php echo $qty; ?>, <?php echo $harga_clean; ?>, <?php echo $subtotal_clean; ?>, <?php echo $pajak_clean; ?>, <?php echo $total_clean; ?>, '<?php echo htmlspecialchars($tgl_display, ENT_QUOTES); ?>', '<?php echo htmlspecialchars($waktu_display, ENT_QUOTES); ?>', '<?php echo htmlspecialchars(addslashes($kasir_display), ENT_QUOTES); ?>', this)">
                                            Detail
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- KOLOM KANAN: PANEL PANTAUAN MENU BERSIH & INTERAKTIF -->
        <div class="sb-dash-right-col">
            <div class="sb-gk-panel sb-dash-panel-compact h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="sb-gk-panel-head">
                        <h2 class="sb-gk-panel-title">Pantauan Menu</h2>
                        <span class="sb-gk-filter-pill" id="pantauanCountBadge"><?php echo $count_pantauan_all; ?> Menu</span>
                    </div>

                    <?php if (!empty($pantauan_menu_list)): ?>
                    <div class="sb-watch-toolbar">
                        <div class="sb-watch-tabs" role="tablist" aria-label="Filter Kategori Menu">
                            <button type="button" class="sb-watch-tab active" data-filter="all" onclick="setPantauanTab('all', this)">
                                Semua
                            </button>
                            <button type="button" class="sb-watch-tab" data-filter="popular" onclick="setPantauanTab('popular', this)">
                                Terlaris
                            </button>
                            <button type="button" class="sb-watch-tab" data-filter="low" onclick="setPantauanTab('low', this)">
                                <?php echo $is_real_stock_mode ? 'Stok &lt; 5' : '&lt; 5 Cup'; ?>
                            </button>
                            <button type="button" class="sb-watch-tab" data-filter="zero" onclick="setPantauanTab('zero', this)">
                                0 Terjual
                            </button>
                        </div>

                        <div class="sb-watch-controls">
                            <select id="pantauanSelectMenu" class="sb-watch-select" onchange="filterPantauanMenu()" aria-label="Pilih menu tertentu">
                                <option value="">-- Pilih Menu Tertentu --</option>
                                <?php foreach ($pantauan_menu_list as $pm): ?>
                                    <option value="<?php echo htmlspecialchars($pm['id_produk']); ?>">
                                        <?php echo htmlspecialchars($pm['nama_produk']); ?> (<?php echo (int)$pm['terjual_val']; ?> cup)
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <div class="sb-watch-search-wrap">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                </svg>
                                <input type="text" id="pantauanSearchInput" class="sb-watch-search" placeholder="Cari menu..." oninput="if(this.value.trim()!==''){var s=document.getElementById('pantauanSelectMenu');if(s)s.value='';}filterPantauanMenu()">
                            </div>
                        </div>
                    </div>

                    <!-- Kartu Sorotan Detail Menu Terpilih -->
                    <div id="pantauanSelectedDetail" class="sb-watch-detail-card" style="display:none;">
                        <div class="sb-watch-detail-top">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <img id="detailMenuImg" src="" alt="Menu" class="sb-watch-detail-img" style="display:none;" onerror="this.style.display='none'; document.getElementById('detailMenuPlaceholder').style.display='inline-flex';">
                                <div id="detailMenuPlaceholder" class="sb-watch-detail-placeholder">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                                        <path d="M20 3H4v10c0 2.21 1.79 4 4 4h6c2.21 0 4-1.79 4-4v-3h2c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 5h-2V5h2v3zM4 19h16v2H4z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <div id="detailMenuName" class="sb-watch-detail-name text-truncate">-</div>
                                    <div id="detailMenuPrice" class="sb-watch-detail-price">Rp 0 / cup</div>
                                </div>
                            </div>
                            <button type="button" class="sb-watch-reset-btn" onclick="resetPilihanPantauan()">Reset</button>
                        </div>
                        <div class="sb-watch-detail-stats">
                            <div class="sb-watch-stat-box">
                                <span class="sb-watch-stat-lbl"><?php echo $is_real_stock_mode ? 'Stok / Terjual' : 'Terjual'; ?></span>
                                <strong id="detailMenuSold" class="sb-watch-stat-val">0 cup</strong>
                            </div>
                            <div class="sb-watch-stat-box">
                                <span class="sb-watch-stat-lbl">Omset Menu</span>
                                <strong id="detailMenuOmset" class="sb-watch-stat-val">Rp 0</strong>
                            </div>
                            <div class="sb-watch-stat-box">
                                <span class="sb-watch-stat-lbl">Status</span>
                                <strong id="detailMenuStatus" class="sb-watch-stat-val">-</strong>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="flex-grow-1 min-h-0">
                    <?php if (empty($pantauan_menu_list)): ?>
                        <div class="text-center py-3">
                            <div class="sb-stock-ok-badge mb-2">Belum Ada Data Menu</div>
                            <div class="text-muted" style="font-size:0.75rem;">
                                Tambahkan varian menu melalui tombol di bawah ini.
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="sb-stock-watch-list sb-watch-scroll" id="pantauanMenuList">
                            <?php foreach ($pantauan_menu_list as $sk):
                                $sold_num   = (int)($sk['terjual_val'] ?? 0);
                                $omset_num  = round((float)($sk['omset_val'] ?? 0));
                                $harga_num  = round((float)($sk['harga'] ?? 0));
                                $stok_num   = $is_real_stock_mode ? (int)($sk['stok_val'] ?? 0) : $sold_num;
                                $trx_num    = (int)($sk['trx_count'] ?? 0);
                                $gambar_fn  = trim((string)($sk['gambar'] ?? ''));
                                $pct_bar    = ($max_sold_qty > 0 && $sold_num > 0) ? max(6, min(100, round(($sold_num / $max_sold_qty) * 100))) : 0;

                                if ($is_real_stock_mode) {
                                    $is_zero   = ($stok_num <= 0);
                                    $badge_txt = $is_zero ? 'Habis (0)' : ('Sisa ' . $stok_num . ' cup');
                                    $badge_cls = $is_zero ? 'sb-stock-badge-danger' : ($stok_num < 5 ? 'sb-stock-badge-warn' : 'sb-stock-badge-info');
                                } else {
                                    if ($sold_num <= 0) {
                                        $badge_txt = '0 terjual';
                                        $badge_cls = 'sb-stock-badge-muted';
                                    } elseif ($sold_num < 5) {
                                        $badge_txt = $sold_num . ' cup';
                                        $badge_cls = 'sb-stock-badge-info';
                                    } else {
                                        $badge_txt = $sold_num . ' cup';
                                        $badge_cls = 'sb-stock-badge-laris';
                                    }
                                }
                            ?>
                            <div class="sb-stock-watch-item sb-watch-clickable"
                                 role="button"
                                 tabindex="0"
                                 data-id="<?php echo htmlspecialchars($sk['id_produk']); ?>"
                                 data-name="<?php echo htmlspecialchars($sk['nama_produk']); ?>"
                                 data-price="<?php echo $harga_num; ?>"
                                 data-sold="<?php echo $sold_num; ?>"
                                 data-stok="<?php echo $stok_num; ?>"
                                 data-omset="<?php echo $omset_num; ?>"
                                 data-trx="<?php echo $trx_num; ?>"
                                 data-gambar="<?php echo htmlspecialchars($gambar_fn); ?>"
                                 onclick="pilihMenuPantauan('<?php echo htmlspecialchars($sk['id_produk'], ENT_QUOTES); ?>')"
                                 onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();pilihMenuPantauan('<?php echo htmlspecialchars($sk['id_produk'], ENT_QUOTES); ?>');}">
                                <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                                    <?php if ($gambar_fn !== ''): ?>
                                        <img src="/starbuck/assets/img/products/<?php echo htmlspecialchars($gambar_fn); ?>"
                                             alt="<?php echo htmlspecialchars($sk['nama_produk']); ?>"
                                             class="sb-watch-thumb"
                                             onerror="this.style.display='none'; if(this.nextElementSibling){this.nextElementSibling.style.display='inline-flex';}">
                                        <span class="sb-watch-thumb-fallback" style="display:none;">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor">
                                                <path d="M20 3H4v10c0 2.21 1.79 4 4 4h6c2.21 0 4-1.79 4-4v-3h2c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 5h-2V5h2v3zM4 19h16v2H4z"/>
                                            </svg>
                                        </span>
                                    <?php else: ?>
                                        <span class="sb-watch-thumb-fallback">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor">
                                                <path d="M20 3H4v10c0 2.21 1.79 4 4 4h6c2.21 0 4-1.79 4-4v-3h2c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 5h-2V5h2v3zM4 19h16v2H4z"/>
                                            </svg>
                                        </span>
                                    <?php endif; ?>
                                    <div class="min-w-0 flex-grow-1">
                                        <div class="sb-stock-watch-name text-truncate">
                                            <?php echo htmlspecialchars($sk['nama_produk']); ?>
                                        </div>
                                        <div class="sb-stock-watch-price text-truncate">
                                            Rp <?php echo number_format($harga_num, 0, ',', '.'); ?>
                                        </div>
                                        <div class="sb-menu-progress">
                                            <div class="sb-menu-progress-bar" style="width:<?php echo $pct_bar; ?>%;"></div>
                                        </div>
                                    </div>
                                </div>
                                <span class="sb-stock-badge <?php echo $badge_cls; ?>">
                                    <?php echo htmlspecialchars($badge_txt); ?>
                                </span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div id="pantauanEmptyState" class="text-center py-3 text-muted" style="display:none; font-size:0.76rem;">
                            Tidak ada menu yang cocok dengan filter.
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Footer Aksi CRUD Cepat -->
                <div class="pt-2 mt-2 border-top d-flex align-items-center justify-content-between gap-2" style="font-size:0.72rem;">
                    <a href="/starbuck/pages/products/add.php" class="text-decoration-none fw-bold" style="color:var(--sb-primary);">+ Tambah Menu</a>
                    <a href="/starbuck/pages/products/list.php" class="text-decoration-none fw-semibold text-muted">Semua Menu &rarr;</a>
                </div>
            </div>
        </div>

    </div>

</div>

<!-- MODAL READ-ONLY RINCIAN PESANAN / STRUK TRANSAKSI -->
<dialog id="detailTrxModal" style="max-width:400px; width:92%; background:#ffffff; color:#111111 !important; border:none; border-radius:16px; padding:0; box-shadow:0 25px 60px rgba(0,0,0,0.35);">
    <div style="background:#143628; padding:0.9rem 1.25rem; display:flex; justify-content:space-between; align-items:center; border-top-left-radius:16px; border-top-right-radius:16px;">
        <h5 style="margin:0; font-size:0.92rem; color:#ffffff; font-weight:700;">
            Detail Rincian Transaksi
        </h5>
        <button type="button" onclick="document.getElementById('detailTrxModal').close()" style="background:none; border:none; color:#ffffff; font-size:22px; cursor:pointer; line-height:1; padding:0 4px;" title="Tutup">&times;</button>
    </div>
    <div style="padding:1.2rem; background:#F3F5F4;">
        <div id="printArea" style="background:#ffffff !important; color:#111111 !important; padding:1.15rem; font-family:'Courier New', Courier, monospace; font-size:12px; border:1px solid #E5EAE7; border-radius:10px; line-height:1.45;">
            <div style="text-align:center; margin-bottom:10px;">
                <div style="font-weight:bold; font-size:14px; letter-spacing:1px;">STARBUCKS COFFEE</div>
                <div style="font-size:11px; color:#555555;">Struk Monitoring Transaksi POS</div>
            </div>
            <div style="border-top:1px dashed #888888; margin:8px 0;"></div>
            <div style="display:flex; justify-content:space-between;">
                <span>ID Order:</span>
                <strong id="detTrxId">#TRX-001</strong>
            </div>
            <div style="display:flex; justify-content:space-between;">
                <span>Waktu:</span>
                <span id="detTime">-</span>
            </div>
            <div style="display:flex; justify-content:space-between;">
                <span>Kasir:</span>
                <strong id="detKasir">-</strong>
            </div>
            <div style="border-top:1px dashed #888888; margin:8px 0;"></div>
            <div id="detItemsContainer" style="margin-bottom:6px;"></div>
            <div style="border-top:1px dashed #888888; margin:8px 0;"></div>
            <div style="display:flex; justify-content:space-between;">
                <span>Subtotal:</span>
                <span id="detSubtotal2">Rp 0</span>
            </div>
            <div style="display:flex; justify-content:space-between;">
                <span>PPN (10%):</span>
                <span id="detPajak">Rp 0</span>
            </div>
            <div style="border-top:1px solid #111111; margin:8px 0;"></div>
            <div style="display:flex; justify-content:space-between; font-weight:bold; font-size:14px;">
                <span>TOTAL HARGA:</span>
                <span id="detTotal">Rp 0</span>
            </div>
        </div>

        <div class="mt-3 d-flex gap-2">
            <button type="button" class="sb-btn sb-btn-secondary w-50 justify-content-center py-2" onclick="document.getElementById('detailTrxModal').close()">
                Tutup
            </button>
            <button type="button" class="sb-btn sb-btn-primary w-50 justify-content-center py-2" onclick="window.print()">
                Cetak Struk
            </button>
        </div>
    </div>
</dialog>

<script>
function sbEscHtml(str) {
    var d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}

function bukaDetailTransaksi(trxId, item, qty, harga, subtotal, pajak, total, tgl, waktu, kasir, btnEl) {
    var fmt = function(n) {
        return 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
    };
    document.getElementById('detTrxId').textContent = trxId;
    document.getElementById('detTime').textContent = tgl + ' ' + waktu + ' WITA';
    document.getElementById('detKasir').textContent = kasir;
    document.getElementById('detSubtotal2').textContent = fmt(subtotal);
    document.getElementById('detPajak').textContent = fmt(pajak);
    document.getElementById('detTotal').textContent = fmt(total);

    var itemsWrap = document.getElementById('detItemsContainer');
    var itemsData = null;
    if (btnEl && btnEl.getAttribute('data-items')) {
        try {
            itemsData = JSON.parse(btnEl.getAttribute('data-items'));
        } catch (e) {
            itemsData = null;
        }
    }

    if (itemsWrap) {
        if (Array.isArray(itemsData) && itemsData.length > 0) {
            var html = '';
            itemsData.forEach(function(it) {
                html += '<div style="margin-bottom:5px;">' +
                    '<div style="font-weight:bold; font-size:12.5px;">' + sbEscHtml(it.nama || '-') + '</div>' +
                    '<div style="display:flex; justify-content:space-between;">' +
                    '<span>' + (it.qty || 1) + ' cup x ' + fmt(it.harga || 0) + '</span>' +
                    '<strong>' + fmt(it.subtotal || 0) + '</strong>' +
                    '</div></div>';
            });
            itemsWrap.innerHTML = html;
        } else {
            itemsWrap.innerHTML = '<div style="margin-bottom:5px;">' +
                '<div style="font-weight:bold; font-size:12.5px;">' + sbEscHtml(item) + '</div>' +
                '<div style="display:flex; justify-content:space-between;">' +
                '<span>' + qty + ' cup x ' + fmt(harga) + '</span>' +
                '<strong>' + fmt(subtotal) + '</strong>' +
                '</div></div>';
        }
    }

    var modal = document.getElementById('detailTrxModal');
    if (modal && typeof modal.showModal === 'function') {
        modal.showModal();
    }
}

// === HOVER TOOLTIP GRAFIK PENJUALAN ===
function showChartPointTip(px, py, titleTxt, valTxt) {
    var tip = document.getElementById('sbChartTooltip');
    if (!tip) return;
    var tipW = 148;
    var tipH = 36;
    var tx = Math.max(44, Math.min(588 - tipW, px - (tipW / 2)));
    var ty = Math.max(3, py - tipH - 8);
    tip.setAttribute('transform', 'translate(' + tx + ', ' + ty + ')');
    var tEl = document.getElementById('sbChartTipTitle');
    var vEl = document.getElementById('sbChartTipVal');
    if (tEl) tEl.textContent = titleTxt;
    if (vEl) vEl.textContent = valTxt;
}

function resetChartPointTip() {
    var tip = document.getElementById('sbChartTooltip');
    if (!tip) return;
    var dx = tip.getAttribute('data-default-x') || '44';
    var dy = tip.getAttribute('data-default-y') || '2';
    tip.setAttribute('transform', 'translate(' + dx + ', ' + dy + ')');
    var tEl = document.getElementById('sbChartTipTitle');
    var vEl = document.getElementById('sbChartTipVal');
    if (tEl) tEl.textContent = tip.getAttribute('data-default-title') || '';
    if (vEl) vEl.textContent = tip.getAttribute('data-default-val') || '';
}

// === INTERAKSI PERFORMA & PANTAUAN MENU ===
var sbCurrentPantauanTab = 'all';
var sbIsRealStockMode = <?php echo $is_real_stock_mode ? 'true' : 'false'; ?>;

function setPantauanTab(filterType, btnEl) {
    sbCurrentPantauanTab = filterType || 'all';
    var tabs = document.querySelectorAll('.sb-watch-tab');
    tabs.forEach(function(tab) {
        tab.classList.remove('active');
    });
    if (btnEl) {
        btnEl.classList.add('active');
    }

    var selectEl = document.getElementById('pantauanSelectMenu');
    if (selectEl && selectEl.value !== '') {
        selectEl.value = '';
    }
    filterPantauanMenu();
}

function pilihMenuPantauan(idProduk) {
    var selectEl = document.getElementById('pantauanSelectMenu');
    if (selectEl) {
        if (selectEl.value === String(idProduk)) {
            selectEl.value = '';
        } else {
            selectEl.value = String(idProduk);
        }
    }
    filterPantauanMenu();
}

function resetPilihanPantauan() {
    var selectEl = document.getElementById('pantauanSelectMenu');
    if (selectEl) {
        selectEl.value = '';
    }
    filterPantauanMenu();
}

function renderDetailKartuPantauan(itemEl) {
    var detailCard = document.getElementById('pantauanSelectedDetail');
    if (!detailCard) return;

    if (!itemEl) {
        detailCard.style.display = 'none';
        return;
    }

    var fmtRp = function(n) {
        return 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
    };

    var name = itemEl.getAttribute('data-name') || '-';
    var price = parseFloat(itemEl.getAttribute('data-price')) || 0;
    var sold = parseInt(itemEl.getAttribute('data-sold'), 10) || 0;
    var stok = parseInt(itemEl.getAttribute('data-stok'), 10) || 0;
    var omset = parseFloat(itemEl.getAttribute('data-omset')) || 0;
    var trx = parseInt(itemEl.getAttribute('data-trx'), 10) || 0;
    var gambar = (itemEl.getAttribute('data-gambar') || '').trim();

    document.getElementById('detailMenuName').textContent = name;
    document.getElementById('detailMenuPrice').textContent = fmtRp(price) + ' / cup';
    document.getElementById('detailMenuOmset').textContent = fmtRp(omset);

    var imgEl = document.getElementById('detailMenuImg');
    var placeholderEl = document.getElementById('detailMenuPlaceholder');
    if (gambar !== '') {
        imgEl.src = '/starbuck/assets/img/products/' + gambar;
        imgEl.style.display = 'block';
        placeholderEl.style.display = 'none';
    } else {
        imgEl.style.display = 'none';
        placeholderEl.style.display = 'inline-flex';
    }

    var soldEl = document.getElementById('detailMenuSold');
    var statusEl = document.getElementById('detailMenuStatus');
    statusEl.className = 'sb-watch-stat-val';

    if (sbIsRealStockMode) {
        soldEl.textContent = stok + ' sisa / ' + sold + ' terjual';
        if (stok <= 0) {
            statusEl.textContent = 'Stok Habis';
            statusEl.classList.add('text-danger');
        } else if (stok < 5) {
            statusEl.textContent = 'Stok Menipis';
            statusEl.classList.add('text-warning');
        } else {
            statusEl.textContent = 'Stok Aman';
            statusEl.classList.add('text-success');
        }
    } else {
        soldEl.textContent = sold + ' cup (' + trx + ' order)';
        if (sold >= 5) {
            statusEl.textContent = 'Menu Terlaris';
            statusEl.classList.add('text-success');
        } else if (sold > 0) {
            statusEl.textContent = 'Penjualan Aktif';
            statusEl.classList.add('text-success');
        } else {
            statusEl.textContent = 'Belum Terjual';
            statusEl.classList.add('text-muted');
        }
    }

    detailCard.style.display = 'block';
}

function filterPantauanMenu() {
    var listWrap = document.getElementById('pantauanMenuList');
    if (!listWrap) return;

    var selectEl = document.getElementById('pantauanSelectMenu');
    var searchEl = document.getElementById('pantauanSearchInput');
    var emptyEl = document.getElementById('pantauanEmptyState');
    var countBadge = document.getElementById('pantauanCountBadge');

    var selectedId = selectEl ? selectEl.value : '';
    var keyword = searchEl ? searchEl.value.trim().toLowerCase() : '';

    var items = listWrap.querySelectorAll('.sb-stock-watch-item');
    var visibleCount = 0;
    var selectedItemEl = null;

    items.forEach(function(item) {
        var itemId = item.getAttribute('data-id') || '';
        var itemName = (item.getAttribute('data-name') || '').toLowerCase();
        var sold = parseInt(item.getAttribute('data-sold'), 10) || 0;
        var stok = parseInt(item.getAttribute('data-stok'), 10) || 0;
        var metric = sbIsRealStockMode ? stok : sold;

        if (selectedId !== '' && itemId === selectedId) {
            selectedItemEl = item;
            item.classList.add('selected');
        } else {
            item.classList.remove('selected');
        }

        var matchTab = true;
        if (sbCurrentPantauanTab === 'popular') {
            matchTab = (sold > 0);
        } else if (sbCurrentPantauanTab === 'low') {
            matchTab = (metric < 5);
        } else if (sbCurrentPantauanTab === 'zero') {
            matchTab = (sold <= 0);
        }

        var matchSearch = (keyword === '' || itemName.indexOf(keyword) !== -1);
        var matchSelect = (selectedId === '' || itemId === selectedId);

        if (matchSelect && (selectedId !== '' || (matchTab && matchSearch))) {
            item.style.display = 'flex';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });

    renderDetailKartuPantauan(selectedItemEl);

    if (countBadge) {
        countBadge.textContent = visibleCount + ' Menu';
    }
    if (emptyEl) {
        emptyEl.style.display = (visibleCount === 0) ? 'block' : 'none';
    }
}
</script>

<?php include ROOTPATH . '/include/footer.php'; ?>
