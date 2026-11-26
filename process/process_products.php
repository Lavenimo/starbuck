<?php
include '../config/config.php';

// Deteksi nama kolom primary key (id atau id_produk)
$col_id = 'id';
$check_col = mysqli_query($koneksi, "SHOW COLUMNS FROM produk LIKE 'id_produk'");
if ($check_col && mysqli_num_rows($check_col) > 0) {
    $col_id = 'id_produk';
}

// Pastikan primary key memiliki AUTO_INCREMENT
@mysqli_query($koneksi, "ALTER TABLE produk MODIFY $col_id INT(11) NOT NULL AUTO_INCREMENT");

// Pastikan kolom gambar tersedia di tabel produk
$check_gambar = mysqli_query($koneksi, "SHOW COLUMNS FROM produk LIKE 'gambar'");
if (!$check_gambar || mysqli_num_rows($check_gambar) == 0) {
    @mysqli_query($koneksi, "ALTER TABLE produk ADD COLUMN gambar VARCHAR(255) DEFAULT NULL");
}

// Direktori penyimpanan gambar produk
$upload_dir = __DIR__ . '/../assets/img/products/';
if (!file_exists($upload_dir)) {
    @mkdir($upload_dir, 0777, true);
}

// Helper untuk validasi dan upload file gambar
function upload_product_image($file_input, $upload_dir) {
    if (!isset($_FILES[$file_input]) || $_FILES[$file_input]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $file = $_FILES[$file_input];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed_exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    if (!in_array($ext, $allowed_exts)) {
        return null;
    }

    // Maksimal 5MB
    if ($file['size'] > 5 * 1024 * 1024) {
        return null;
    }

    $new_filename = 'prod_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target_path = $upload_dir . $new_filename;

    if (move_uploaded_file($file['tmp_name'], $target_path)) {
        return $new_filename;
    }

    return null;
}

if (isset($_POST["action"]) && $_POST["action"] == "add") {
    $nama_produk = mysqli_real_escape_string($koneksi, $_POST['nama_produk'] ?? '');
    $harga = mysqli_real_escape_string($koneksi, $_POST['harga'] ?? '');

    // Validasi agar tidak bisa submit jika data masih kosong
    if (empty(trim($nama_produk)) || empty(trim($harga))) {
        echo "<script>
        alert('Semua data wajib diisi! Mohon lengkapi formulir.');
        window.location.href='../pages/products/add.php';
        </script>";
        exit;
    }

    // Upload file gambar jika ada
    $gambar = upload_product_image('gambar', $upload_dir);
    $gambar_val = $gambar ? "'$gambar'" : "NULL";

    // Perbaiki jika sebelumnya ada data yang tersimpan dengan id = 0
    $cek_nol = mysqli_query($koneksi, "SELECT * FROM produk WHERE $col_id = 0");
    if ($cek_nol && mysqli_num_rows($cek_nol) > 0) {
        $m_res = mysqli_query($koneksi, "SELECT IFNULL(MAX($col_id), 0) + 1 AS new_id FROM produk WHERE $col_id > 0");
        $m_row = mysqli_fetch_assoc($m_res);
        $new_id = (int) ($m_row['new_id'] ?? 1);
        @mysqli_query($koneksi, "UPDATE produk SET $col_id = $new_id WHERE $col_id = 0 LIMIT 1");
    }

    // Dapatkan ID berikutnya secara eksplisit
    $max_result = mysqli_query($koneksi, "SELECT IFNULL(MAX($col_id), 0) + 1 AS next_id FROM produk");
    $max_row = mysqli_fetch_assoc($max_result);
    $next_id = (int) ($max_row['next_id'] ?? 1);
    @mysqli_query($koneksi, "ALTER TABLE produk AUTO_INCREMENT = $next_id");

    // Menambahkan data produk ke tabel produk dengan ID eksplisit
    $sql = "INSERT INTO produk ($col_id, nama_produk, harga, gambar) VALUES ('$next_id', '$nama_produk', '$harga', $gambar_val)";
    $hasil = mysqli_query($koneksi, $sql);

    if ($hasil) {
        echo "<script>
        alert('Produk menu berhasil ditambahkan!');
        window.location.href='../pages/products/list.php';
        </script>";
    } else {
        echo "<script>
        alert('Gagal menambahkan produk: " . mysqli_error($koneksi) . "');
        window.location.href='../pages/products/add.php';
        </script>";
    }
} else if (isset($_POST["action"]) && $_POST["action"] == "edit") {
    $id = mysqli_real_escape_string($koneksi, $_POST["id"] ?? $_POST["id_produk"] ?? '');
    $nama_produk = mysqli_real_escape_string($koneksi, $_POST['nama_produk'] ?? '');
    $harga = mysqli_real_escape_string($koneksi, $_POST['harga'] ?? '');

    // Validasi agar tidak bisa submit jika data masih kosong
    if (empty(trim($id)) || empty(trim($nama_produk)) || empty(trim($harga))) {
        echo "<script>
        alert('Semua data wajib diisi! Mohon lengkapi formulir.');
        window.location.href='../pages/products/edit.php?id=$id&id_produk=$id';
        </script>";
        exit;
    }

    // Upload file gambar baru jika ada
    $gambar = upload_product_image('gambar', $upload_dir);

    if ($gambar) {
        // Hapus file gambar lama jika ada
        $q_old = mysqli_query($koneksi, "SELECT gambar FROM produk WHERE $col_id='$id'");
        if ($q_old && $r_old = mysqli_fetch_assoc($q_old)) {
            if (!empty($r_old['gambar']) && file_exists($upload_dir . $r_old['gambar'])) {
                @unlink($upload_dir . $r_old['gambar']);
            }
        }
        $hasil = mysqli_query($koneksi, "UPDATE produk SET nama_produk='$nama_produk', harga='$harga', gambar='$gambar' WHERE $col_id='$id'");
    } else {
        $hapus_gambar = isset($_POST['hapus_gambar']) && $_POST['hapus_gambar'] == '1';
        if ($hapus_gambar) {
            $q_old = mysqli_query($koneksi, "SELECT gambar FROM produk WHERE $col_id='$id'");
            if ($q_old && $r_old = mysqli_fetch_assoc($q_old)) {
                if (!empty($r_old['gambar']) && file_exists($upload_dir . $r_old['gambar'])) {
                    @unlink($upload_dir . $r_old['gambar']);
                }
            }
            $hasil = mysqli_query($koneksi, "UPDATE produk SET nama_produk='$nama_produk', harga='$harga', gambar=NULL WHERE $col_id='$id'");
        } else {
            $hasil = mysqli_query($koneksi, "UPDATE produk SET nama_produk='$nama_produk', harga='$harga' WHERE $col_id='$id'");
        }
    }

    if (!$hasil) {
        echo "<script>
        alert('Gagal mengupdate data produk: " . mysqli_error($koneksi) . "');
        window.location.href='../pages/products/edit.php?id=$id&id_produk=$id';
        </script>";
    } else {
        echo "<script>
        alert('Data produk menu berhasil diperbarui.');
        window.location.href='../pages/products/list.php';
        </script>";
    }

} else if (isset($_GET["action"]) && $_GET["action"] == "delete") {
    $id = mysqli_real_escape_string($koneksi, trim((string)($_GET["id"] ?? $_GET["id_produk"] ?? '')));

    if ($id === '') {
        echo "<script>
        alert('ID produk tidak valid!');
        window.location.href='../pages/products/list.php';
        </script>";
        exit;
    }

    // 1. Ambil data produk sebelum dihapus (file gambar hanya dihapus jika DELETE sukses)
    $old_nama = '';
    $old_harga = 0;
    $old_gambar = '';
    $q_old = mysqli_query($koneksi, "SELECT * FROM produk WHERE $col_id='$id' LIMIT 1");
    if ($q_old && $r_old = mysqli_fetch_assoc($q_old)) {
        $old_nama = $r_old['nama_produk'] ?? '';
        $old_harga = (float)($r_old['harga'] ?? 0);
        $old_gambar = $r_old['gambar'] ?? '';
    }

    // 2. Pastikan riwayat detail_transaksi menyimpan snapshot nama & harga historis, lalu lepas FK ke produk
    $check_dt = @mysqli_query($koneksi, "SHOW TABLES LIKE 'detail_transaksi'");
    if ($check_dt && mysqli_num_rows($check_dt) > 0) {
        $dt_cols = [];
        $res_dt_cols = @mysqli_query($koneksi, "SHOW COLUMNS FROM detail_transaksi");
        if ($res_dt_cols) {
            while ($c = mysqli_fetch_assoc($res_dt_cols)) {
                $dt_cols[] = $c['Field'];
            }
        }

        if (!in_array('nama_produk', $dt_cols)) {
            @mysqli_query($koneksi, "ALTER TABLE detail_transaksi ADD COLUMN nama_produk VARCHAR(150) DEFAULT NULL");
        }
        if (!in_array('harga', $dt_cols)) {
            @mysqli_query($koneksi, "ALTER TABLE detail_transaksi ADD COLUMN harga DECIMAL(15,2) DEFAULT NULL");
        }

        // Salin nama_produk & harga dari master produk sebelum dihapus agar riwayat order tetap utuh
        @mysqli_query($koneksi, "UPDATE detail_transaksi dt
                                 INNER JOIN produk p ON dt.id_produk = p.$col_id
                                 SET dt.nama_produk = COALESCE(NULLIF(dt.nama_produk, ''), p.nama_produk),
                                     dt.harga = IF(dt.harga IS NULL OR dt.harga = 0, p.harga, dt.harga)");

        if ($old_nama !== '') {
            $old_nama_esc = mysqli_real_escape_string($koneksi, $old_nama);
            @mysqli_query($koneksi, "UPDATE detail_transaksi
                                     SET nama_produk = COALESCE(NULLIF(nama_produk, ''), '$old_nama_esc'),
                                         harga = IF(harga IS NULL OR harga = 0, '$old_harga', harga)
                                     WHERE id_produk = '$id'");
        }

        // Lepas Foreign Key constraint yang mereferensikan tabel produk (mis. detail_transaksi_ibfk_1)
        $q_fk = @mysqli_query($koneksi, "SELECT CONSTRAINT_NAME
                                         FROM information_schema.KEY_COLUMN_USAGE
                                         WHERE TABLE_SCHEMA = DATABASE()
                                           AND TABLE_NAME = 'detail_transaksi'
                                           AND REFERENCED_TABLE_NAME = 'produk'");
        if ($q_fk) {
            while ($fk = mysqli_fetch_assoc($q_fk)) {
                $fk_name = $fk['CONSTRAINT_NAME'] ?? '';
                if ($fk_name !== '') {
                    @mysqli_query($koneksi, "ALTER TABLE detail_transaksi DROP FOREIGN KEY `" . mysqli_real_escape_string($koneksi, $fk_name) . "`");
                }
            }
        }
    }

    // 3. Menghapus data produk di tabel produk secara aman
    $hasil = false;
    $err_msg = '';
    try {
        @mysqli_query($koneksi, "SET FOREIGN_KEY_CHECKS = 0");
        $hasil = mysqli_query($koneksi, "DELETE FROM produk WHERE $col_id='$id'");
        if (!$hasil) {
            $err_msg = mysqli_error($koneksi);
        }
    } catch (Throwable $e) {
        $hasil = false;
        $err_msg = $e->getMessage();
    } finally {
        @mysqli_query($koneksi, "SET FOREIGN_KEY_CHECKS = 1");
    }

    if (!$hasil) {
        $msg_js = json_encode('Gagal menghapus data produk: ' . $err_msg);
        echo "<script>
        alert($msg_js);
        window.location.href='../pages/products/list.php';
        </script>";
    } else {
        // Hapus file gambar produk dari disk hanya setelah baris database terhapus
        if (!empty($old_gambar) && file_exists($upload_dir . $old_gambar)) {
            @unlink($upload_dir . $old_gambar);
        }

        // Reset AUTO_INCREMENT agar ID berikutnya mengikuti data terakhir yang masih ada
        $max_result = mysqli_query($koneksi, "SELECT IFNULL(MAX($col_id), 0) + 1 AS next_id FROM produk");
        $max_row = mysqli_fetch_assoc($max_result);
        $next_id = (int) ($max_row['next_id'] ?? 1);
        @mysqli_query($koneksi, "ALTER TABLE produk AUTO_INCREMENT = $next_id");

        echo "<script>
        alert('Data produk berhasil dihapus.');
        window.location.href='../pages/products/list.php';
        </script>";
    }
}
?>
