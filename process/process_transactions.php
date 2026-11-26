<?php
date_default_timezone_set('Asia/Makassar');
include '../config/config.php';

// Cek kolom yang tersedia pada tabel transaksi
$check_cols = mysqli_query($koneksi, "SHOW COLUMNS FROM transaksi");
$existing_cols = [];
if ($check_cols) {
    while ($c = mysqli_fetch_assoc($check_cols)) {
        $existing_cols[] = $c['Field'];
    }
}

// Pastikan kolom nama_kasir dan id_kasir ada di tabel transaksi
if (!in_array('nama_kasir', $existing_cols)) {
    @mysqli_query($koneksi, "ALTER TABLE transaksi ADD COLUMN nama_kasir VARCHAR(100) DEFAULT NULL");
    $existing_cols[] = 'nama_kasir';
}
if (!in_array('id_kasir', $existing_cols)) {
    @mysqli_query($koneksi, "ALTER TABLE transaksi ADD COLUMN id_kasir INT(11) DEFAULT NULL");
    $existing_cols[] = 'id_kasir';
}

// Cek apakah tabel detail_transaksi ada di database
$has_detail_table = false;
$dt_cols = [];
$check_dt = mysqli_query($koneksi, "SHOW TABLES LIKE 'detail_transaksi'");
if ($check_dt && mysqli_num_rows($check_dt) > 0) {
    $has_detail_table = true;
    $res_dt_cols = mysqli_query($koneksi, "SHOW COLUMNS FROM detail_transaksi");
    if ($res_dt_cols) {
        while ($c = mysqli_fetch_assoc($res_dt_cols)) {
            $dt_cols[] = $c['Field'];
        }
    }
}

if (isset($_POST["action"]) && $_POST["action"] == "add") {
    $tanggal_in  = trim($_POST['tanggal'] ?? '');
    $waktu_in    = trim($_POST['waktu'] ?? '');
    $tanggal     = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_in) ? $tanggal_in : date('Y-m-d');
    $waktu       = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $waktu_in) ? (strlen($waktu_in) === 5 ? $waktu_in . ':00' : $waktu_in) : date('H:i:s');

    // Kumpulkan item pesanan (mendukung multi-produk items_id_produk[] maupun single id_produk)
    $raw_ids = isset($_POST['items_id_produk']) && is_array($_POST['items_id_produk'])
        ? $_POST['items_id_produk']
        : (!empty($_POST['id_produk']) ? [$_POST['id_produk']] : []);
    $raw_qtys = isset($_POST['items_jumlah']) && is_array($_POST['items_jumlah'])
        ? $_POST['items_jumlah']
        : [$_POST['jumlah'] ?? 1];

    // Gabungkan kuantitas jika produk yang sama dipilih di beberapa baris
    $grouped_req = [];
    foreach ($raw_ids as $idx => $pid) {
        $pid = trim((string)$pid);
        $q_val = isset($raw_qtys[$idx]) ? (int)$raw_qtys[$idx] : 1;
        if ($pid === '') continue;
        if ($q_val <= 0) {
            echo "<script>
            alert('Jumlah beli minimal 1 untuk setiap produk!');
            window.location.href='../pages/transactions/add.php';
            </script>";
            exit;
        }
        if (!isset($grouped_req[$pid])) {
            $grouped_req[$pid] = 0;
        }
        $grouped_req[$pid] += $q_val;
    }

    if (empty($grouped_req) && empty(trim($_POST['nama_produk'] ?? ''))) {
        echo "<script>
        alert('Silakan pilih minimal 1 produk terlebih dahulu!');
        window.location.href='../pages/transactions/add.php';
        </script>";
        exit;
    }

    // Validasi setiap produk ke tabel produk di database
    $order_items = [];
    foreach ($grouped_req as $pid => $qty_item) {
        $qp = mysqli_query($koneksi, "SELECT * FROM produk WHERE id_produk = '" . mysqli_real_escape_string($koneksi, $pid) . "' LIMIT 1");
        if ($qp && mysqli_num_rows($qp) > 0) {
            $pr = mysqli_fetch_assoc($qp);
            $harga_satuan = (float)$pr['harga'];
            $order_items[] = [
                'id_produk'   => $pr['id_produk'],
                'nama_produk' => $pr['nama_produk'],
                'harga'       => $harga_satuan,
                'jumlah'      => $qty_item,
                'subtotal'    => $harga_satuan * $qty_item
            ];
        }
    }

    // Fallback pencarian berdasarkan nama_produk jika id_produk kosong
    if (empty($order_items) && !empty($_POST['nama_produk'])) {
        $nm_fallback = trim($_POST['nama_produk']);
        $qp = mysqli_query($koneksi, "SELECT * FROM produk WHERE nama_produk = '" . mysqli_real_escape_string($koneksi, $nm_fallback) . "' LIMIT 1");
        if ($qp && mysqli_num_rows($qp) > 0) {
            $pr = mysqli_fetch_assoc($qp);
            $qty_fb = max(1, (int)($_POST['jumlah'] ?? 1));
            $harga_satuan = (float)$pr['harga'];
            $order_items[] = [
                'id_produk'   => $pr['id_produk'],
                'nama_produk' => $pr['nama_produk'],
                'harga'       => $harga_satuan,
                'jumlah'      => $qty_fb,
                'subtotal'    => $harga_satuan * $qty_fb
            ];
        }
    }

    if (empty($order_items)) {
        echo "<script>
        alert('Produk tidak ditemukan di database! Silakan pilih produk dari daftar.');
        window.location.href='../pages/transactions/add.php';
        </script>";
        exit;
    }

    // Hitung total keseluruhan pesanan
    $subtotal = 0;
    $jumlah_total_cup = 0;
    $label_items = [];
    foreach ($order_items as $oi) {
        $subtotal += $oi['subtotal'];
        $jumlah_total_cup += $oi['jumlah'];
        if (count($order_items) > 1) {
            $label_items[] = $oi['nama_produk'] . ' (' . $oi['jumlah'] . ')';
        } else {
            $label_items[] = $oi['nama_produk'];
        }
    }

    $nama_produk_summary = implode(', ', $label_items);
    $harga_primary       = $order_items[0]['harga'];
    $pajak               = round($subtotal * 0.10); // Pajak 10%
    $total               = $subtotal + $pajak;

    // Tentukan ID transaksi berikutnya secara eksplisit agar selalu unik dan tidak 0
    $max_result = mysqli_query($koneksi, "SELECT IFNULL(MAX(id_transaksi), 0) + 1 AS next_id FROM transaksi");
    $max_row    = mysqli_fetch_assoc($max_result);
    $next_id    = (int)($max_row['next_id'] ?? 1);

    // Ambil kasir yang melayani transaksi (dari form atau cookie active kasir)
    $id_kasir   = !empty($_POST['id_kasir']) ? (int)$_POST['id_kasir'] : (isset($_COOKIE['sb_active_kasir_id']) ? (int)$_COOKIE['sb_active_kasir_id'] : null);
    $nama_kasir = !empty($_POST['nama_kasir']) ? trim($_POST['nama_kasir']) : (isset($_COOKIE['sb_active_kasir_nama']) ? urldecode($_COOKIE['sb_active_kasir_nama']) : null);

    if (empty($nama_kasir) && empty($id_kasir)) {
        $q_k = mysqli_query($koneksi, "SELECT id_kasir, nama_kasir FROM kasir ORDER BY id_kasir ASC LIMIT 1");
        if ($q_k && $r_k = mysqli_fetch_assoc($q_k)) {
            $id_kasir = (int)$r_k['id_kasir'];
            $nama_kasir = $r_k['nama_kasir'];
        }
    }

    // 1. Simpan header transaksi ke tabel transaksi
    $cols = ['id_transaksi', 'subtotal', 'pajak', 'total', 'tanggal', 'waktu'];
    $vals = ["'$next_id'", "'$subtotal'", "'$pajak'", "'$total'", "'$tanggal'", "'$waktu'"];

    if (in_array('nama_produk', $existing_cols)) {
        $cols[] = 'nama_produk';
        $vals[] = "'" . mysqli_real_escape_string($koneksi, $nama_produk_summary) . "'";
    }
    if (in_array('harga', $existing_cols)) {
        $cols[] = 'harga';
        $vals[] = "'$harga_primary'";
    }
    if (in_array('jumlah', $existing_cols)) {
        $cols[] = 'jumlah';
        $vals[] = "'$jumlah_total_cup'";
    }
    if (in_array('nama_kasir', $existing_cols) && !empty($nama_kasir)) {
        $cols[] = 'nama_kasir';
        $vals[] = "'" . mysqli_real_escape_string($koneksi, $nama_kasir) . "'";
    }
    if (in_array('id_kasir', $existing_cols) && !empty($id_kasir)) {
        $cols[] = 'id_kasir';
        $vals[] = "'$id_kasir'";
    }

    $sql = "INSERT INTO transaksi (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
    $hasil = mysqli_query($koneksi, $sql);

    // 2. Jika tabel detail_transaksi ada, simpan seluruh baris item produk yang dipesan
    if ($hasil && $has_detail_table) {
        $pk_dt = $dt_cols[0] ?? '';
        foreach ($order_items as $oi) {
            $dt_insert_cols = [];
            $dt_insert_vals = [];

            if (!empty($pk_dt) && $pk_dt != 'id_transaksi' && $pk_dt != 'id_produk') {
                $m_dt = mysqli_query($koneksi, "SELECT IFNULL(MAX($pk_dt), 0) + 1 AS next_id FROM detail_transaksi");
                $m_dt_row = mysqli_fetch_assoc($m_dt);
                $next_dt_id = (int)($m_dt_row['next_id'] ?? 1);
                $dt_insert_cols[] = $pk_dt;
                $dt_insert_vals[] = "'$next_dt_id'";
            }

            if (in_array('id_transaksi', $dt_cols)) {
                $dt_insert_cols[] = 'id_transaksi';
                $dt_insert_vals[] = "'$next_id'";
            }
            if (in_array('id_produk', $dt_cols)) {
                $dt_insert_cols[] = 'id_produk';
                $dt_insert_vals[] = "'" . mysqli_real_escape_string($koneksi, $oi['id_produk']) . "'";
            }
            if (in_array('nama_produk', $dt_cols)) {
                $dt_insert_cols[] = 'nama_produk';
                $dt_insert_vals[] = "'" . mysqli_real_escape_string($koneksi, $oi['nama_produk']) . "'";
            }
            if (in_array('jumlah', $dt_cols)) {
                $dt_insert_cols[] = 'jumlah';
                $dt_insert_vals[] = "'" . $oi['jumlah'] . "'";
            }
            if (in_array('qty', $dt_cols)) {
                $dt_insert_cols[] = 'qty';
                $dt_insert_vals[] = "'" . $oi['jumlah'] . "'";
            }
            if (in_array('harga', $dt_cols)) {
                $dt_insert_cols[] = 'harga';
                $dt_insert_vals[] = "'" . $oi['harga'] . "'";
            }
            if (in_array('subtotal', $dt_cols)) {
                $dt_insert_cols[] = 'subtotal';
                $dt_insert_vals[] = "'" . $oi['subtotal'] . "'";
            }
            if (in_array('total', $dt_cols)) {
                $dt_insert_cols[] = 'total';
                $dt_insert_vals[] = "'" . $oi['subtotal'] . "'";
            }
            if (in_array('id_kasir', $dt_cols) && !empty($id_kasir)) {
                $dt_insert_cols[] = 'id_kasir';
                $dt_insert_vals[] = "'$id_kasir'";
            }

            if (!empty($dt_insert_cols)) {
                $sql_dt = "INSERT INTO detail_transaksi (" . implode(', ', $dt_insert_cols) . ") VALUES (" . implode(', ', $dt_insert_vals) . ")";
                mysqli_query($koneksi, $sql_dt);
            }
        }
    }

    if ($hasil) {
        echo "<script>
        alert('Data transaksi berhasil ditambahkan!');
        window.location.href='../pages/transactions/list.php';
        </script>";
    } else {
        echo "<script>
        alert('Data gagal ditambahkan: " . mysqli_error($koneksi) . "');
        window.location.href='../pages/transactions/add.php';
        </script>";
    }

} else if (isset($_POST["action"]) && $_POST["action"] == "edit") {
    $id_transaksi = trim((string)($_POST["id_transaksi"] ?? ''));
    $tanggal_in   = trim($_POST['tanggal'] ?? '');
    $waktu_in     = trim($_POST['waktu'] ?? '');
    $tanggal      = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_in) ? $tanggal_in : date('Y-m-d');
    $waktu        = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $waktu_in) ? (strlen($waktu_in) === 5 ? $waktu_in . ':00' : $waktu_in) : date('H:i:s');

    if ($id_transaksi === '') {
        echo "<script>
        alert('ID Transaksi tidak valid!');
        window.location.href='../pages/transactions/list.php';
        </script>";
        exit;
    }

    $id_trx_esc = mysqli_real_escape_string($koneksi, $id_transaksi);
    $edit_redirect = '../pages/transactions/edit.php?id_transaksi=' . urlencode($id_transaksi);

    // Kumpulkan item pesanan (mendukung multi-produk items_id_produk[] maupun single id_produk)
    $raw_ids = isset($_POST['items_id_produk']) && is_array($_POST['items_id_produk'])
        ? $_POST['items_id_produk']
        : (!empty($_POST['id_produk']) ? [$_POST['id_produk']] : []);
    $raw_qtys = isset($_POST['items_jumlah']) && is_array($_POST['items_jumlah'])
        ? $_POST['items_jumlah']
        : [$_POST['jumlah'] ?? 1];

    // Gabungkan kuantitas jika produk yang sama dipilih di beberapa baris
    $grouped_req = [];
    foreach ($raw_ids as $idx => $pid) {
        $pid = trim((string)$pid);
        $q_val = isset($raw_qtys[$idx]) ? (int)$raw_qtys[$idx] : 1;
        if ($pid === '') continue;
        if ($q_val <= 0) {
            echo "<script>
            alert('Jumlah beli minimal 1 untuk setiap produk!');
            window.location.href='$edit_redirect';
            </script>";
            exit;
        }
        if (!isset($grouped_req[$pid])) {
            $grouped_req[$pid] = 0;
        }
        $grouped_req[$pid] += $q_val;
    }

    if (empty($grouped_req) && empty(trim($_POST['nama_produk'] ?? ''))) {
        echo "<script>
        alert('Silakan pilih minimal 1 produk terlebih dahulu!');
        window.location.href='$edit_redirect';
        </script>";
        exit;
    }

    // Validasi setiap produk ke tabel produk di database
    $order_items = [];
    foreach ($grouped_req as $pid => $qty_item) {
        $qp = mysqli_query($koneksi, "SELECT * FROM produk WHERE id_produk = '" . mysqli_real_escape_string($koneksi, $pid) . "' LIMIT 1");
        if ($qp && mysqli_num_rows($qp) > 0) {
            $pr = mysqli_fetch_assoc($qp);
            $harga_satuan = (float)$pr['harga'];
            $order_items[] = [
                'id_produk'   => $pr['id_produk'],
                'nama_produk' => $pr['nama_produk'],
                'harga'       => $harga_satuan,
                'jumlah'      => $qty_item,
                'subtotal'    => $harga_satuan * $qty_item
            ];
        }
    }

    // Fallback pencarian berdasarkan nama_produk jika id_produk kosong
    if (empty($order_items) && !empty($_POST['nama_produk'])) {
        $nm_fallback = trim($_POST['nama_produk']);
        $qp = mysqli_query($koneksi, "SELECT * FROM produk WHERE nama_produk = '" . mysqli_real_escape_string($koneksi, $nm_fallback) . "' LIMIT 1");
        if ($qp && mysqli_num_rows($qp) > 0) {
            $pr = mysqli_fetch_assoc($qp);
            $qty_fb = max(1, (int)($_POST['jumlah'] ?? 1));
            $harga_satuan = (float)$pr['harga'];
            $order_items[] = [
                'id_produk'   => $pr['id_produk'],
                'nama_produk' => $pr['nama_produk'],
                'harga'       => $harga_satuan,
                'jumlah'      => $qty_fb,
                'subtotal'    => $harga_satuan * $qty_fb
            ];
        }
    }

    if (empty($order_items)) {
        echo "<script>
        alert('Produk tidak ditemukan di database!');
        window.location.href='$edit_redirect';
        </script>";
        exit;
    }

    // Hitung total keseluruhan pesanan
    $subtotal = 0;
    $jumlah_total_cup = 0;
    $label_items = [];
    foreach ($order_items as $oi) {
        $subtotal += $oi['subtotal'];
        $jumlah_total_cup += $oi['jumlah'];
        if (count($order_items) > 1) {
            $label_items[] = $oi['nama_produk'] . ' (' . $oi['jumlah'] . ')';
        } else {
            $label_items[] = $oi['nama_produk'];
        }
    }

    $nama_produk_summary = implode(', ', $label_items);
    $harga_primary       = $order_items[0]['harga'];
    $pajak               = round($subtotal * 0.10);
    $total               = $subtotal + $pajak;

    // 1. Update tabel transaksi
    $sets = [
        "subtotal='$subtotal'",
        "pajak='$pajak'",
        "total='$total'",
        "tanggal='$tanggal'",
        "waktu='$waktu'"
    ];

    if (in_array('nama_produk', $existing_cols)) {
        $sets[] = "nama_produk='" . mysqli_real_escape_string($koneksi, $nama_produk_summary) . "'";
    }
    if (in_array('harga', $existing_cols)) {
        $sets[] = "harga='$harga_primary'";
    }
    if (in_array('jumlah', $existing_cols)) {
        $sets[] = "jumlah='$jumlah_total_cup'";
    }

    $id_kasir   = !empty($_POST['id_kasir']) ? (int)$_POST['id_kasir'] : null;
    $nama_kasir = !empty($_POST['nama_kasir']) ? trim($_POST['nama_kasir']) : null;
    if (in_array('nama_kasir', $existing_cols) && !empty($nama_kasir)) {
        $sets[] = "nama_kasir='" . mysqli_real_escape_string($koneksi, $nama_kasir) . "'";
    }
    if (in_array('id_kasir', $existing_cols) && !empty($id_kasir)) {
        $sets[] = "id_kasir='$id_kasir'";
    }

    $sql = "UPDATE transaksi SET " . implode(', ', $sets) . " WHERE id_transaksi='$id_trx_esc'";
    $hasil = mysqli_query($koneksi, $sql);

    // 2. Ganti seluruh detail item pesanan di detail_transaksi jika tabel tersedia
    if ($hasil && $has_detail_table) {
        mysqli_query($koneksi, "DELETE FROM detail_transaksi WHERE id_transaksi='$id_trx_esc'");

        $pk_dt = $dt_cols[0] ?? '';
        foreach ($order_items as $oi) {
            $dt_insert_cols = [];
            $dt_insert_vals = [];

            if (!empty($pk_dt) && $pk_dt != 'id_transaksi' && $pk_dt != 'id_produk') {
                $m_dt = mysqli_query($koneksi, "SELECT IFNULL(MAX($pk_dt), 0) + 1 AS next_id FROM detail_transaksi");
                $m_dt_row = mysqli_fetch_assoc($m_dt);
                $next_dt_id = (int)($m_dt_row['next_id'] ?? 1);
                $dt_insert_cols[] = $pk_dt;
                $dt_insert_vals[] = "'$next_dt_id'";
            }

            if (in_array('id_transaksi', $dt_cols)) {
                $dt_insert_cols[] = 'id_transaksi';
                $dt_insert_vals[] = "'$id_trx_esc'";
            }
            if (in_array('id_produk', $dt_cols)) {
                $dt_insert_cols[] = 'id_produk';
                $dt_insert_vals[] = "'" . mysqli_real_escape_string($koneksi, $oi['id_produk']) . "'";
            }
            if (in_array('nama_produk', $dt_cols)) {
                $dt_insert_cols[] = 'nama_produk';
                $dt_insert_vals[] = "'" . mysqli_real_escape_string($koneksi, $oi['nama_produk']) . "'";
            }
            if (in_array('jumlah', $dt_cols)) {
                $dt_insert_cols[] = 'jumlah';
                $dt_insert_vals[] = "'" . $oi['jumlah'] . "'";
            }
            if (in_array('qty', $dt_cols)) {
                $dt_insert_cols[] = 'qty';
                $dt_insert_vals[] = "'" . $oi['jumlah'] . "'";
            }
            if (in_array('harga', $dt_cols)) {
                $dt_insert_cols[] = 'harga';
                $dt_insert_vals[] = "'" . $oi['harga'] . "'";
            }
            if (in_array('subtotal', $dt_cols)) {
                $dt_insert_cols[] = 'subtotal';
                $dt_insert_vals[] = "'" . $oi['subtotal'] . "'";
            }
            if (in_array('total', $dt_cols)) {
                $dt_insert_cols[] = 'total';
                $dt_insert_vals[] = "'" . $oi['subtotal'] . "'";
            }
            if (in_array('id_kasir', $dt_cols) && !empty($id_kasir)) {
                $dt_insert_cols[] = 'id_kasir';
                $dt_insert_vals[] = "'$id_kasir'";
            }

            if (!empty($dt_insert_cols)) {
                $sql_dt = "INSERT INTO detail_transaksi (" . implode(', ', $dt_insert_cols) . ") VALUES (" . implode(', ', $dt_insert_vals) . ")";
                mysqli_query($koneksi, $sql_dt);
            }
        }
    }

    if (!$hasil) {
        echo "<script>
        alert('Gagal mengupdate data transaksi: " . mysqli_error($koneksi) . "');
        window.location.href='$edit_redirect';
        </script>";
    } else {
        echo "<script>
        alert('Data transaksi berhasil diupdate.');
        window.location.href='../pages/transactions/list.php';
        </script>";
    }

} else if (isset($_GET["action"]) && $_GET["action"] == "delete") {
    $id_transaksi = $_GET["id_transaksi"] ?? '';

    // Hapus dari detail_transaksi terlebih dahulu agar aman dari foreign key
    if ($has_detail_table) {
        mysqli_query($koneksi, "DELETE FROM detail_transaksi WHERE id_transaksi='$id_transaksi'");
    }

    // Menghapus data dari transaksi
    $hasil = mysqli_query($koneksi, "DELETE FROM transaksi WHERE id_transaksi='$id_transaksi'");

    if (!$hasil) {
        echo "<script>
        alert('Gagal menghapus data transaksi: " . mysqli_error($koneksi) . "');
        window.location.href='../pages/transactions/list.php';
        </script>";
    } else {
        echo "<script>
        alert('Data transaksi berhasil dihapus.');
        window.location.href='../pages/transactions/list.php';
        </script>";
    }
}
?>
