<?php
date_default_timezone_set('Asia/Makassar');
if (!defined('ROOTPATH')) {
    define('ROOTPATH', $_SERVER['DOCUMENT_ROOT'] . '/starbuck');
}
include ROOTPATH . '/include/header.php';
include ROOTPATH . '/config/config.php';

$id = $_GET['id_transaksi'] ?? '';
$id_esc = mysqli_real_escape_string($koneksi, $id);
$query = "SELECT * FROM transaksi WHERE id_transaksi = '$id_esc'";
$result = mysqli_query($koneksi, $query);
$row = $result ? mysqli_fetch_assoc($result) : null;

if (!$row) {
    echo "<script>alert('Data transaksi tidak ditemukan!'); window.location.href='list.php';</script>";
    exit;
}

// Ambil daftar produk & lookup map
$produk_list = [];
$produk_by_id = [];
$produk_by_name = [];
$res_p = mysqli_query($koneksi, "SELECT id_produk, nama_produk, harga, gambar FROM produk ORDER BY nama_produk ASC");
if (!$res_p) {
    $res_p = mysqli_query($koneksi, "SELECT id AS id_produk, nama_produk, harga, gambar FROM produk ORDER BY nama_produk ASC");
}
if ($res_p) {
    while ($p = mysqli_fetch_assoc($res_p)) {
        $produk_list[] = $p;
        $produk_by_id[(string)$p['id_produk']] = $p;
        $produk_by_name[strtolower(trim($p['nama_produk']))] = $p;
    }
}

// Ambil seluruh item pesanan dari detail_transaksi (tanpa LIMIT 1)
$existing_items = [];
$check_dt = mysqli_query($koneksi, "SHOW TABLES LIKE 'detail_transaksi'");
if ($check_dt && mysqli_num_rows($check_dt) > 0) {
    $q_dt = mysqli_query($koneksi, "SELECT * FROM detail_transaksi WHERE id_transaksi = '$id_esc'");
    if ($q_dt) {
        while ($row_dt = mysqli_fetch_assoc($q_dt)) {
            $dt_pid = trim((string)($row_dt['id_produk'] ?? ''));
            $dt_nama = trim((string)($row_dt['nama_produk'] ?? ''));
            $dt_qty = (int)($row_dt['jumlah'] ?? ($row_dt['qty'] ?? ($row_dt['banyak'] ?? ($row_dt['kuantitas'] ?? 1))));
            if ($dt_qty <= 0) {
                $dt_qty = 1;
            }
            $dt_harga = (float)($row_dt['harga'] ?? 0);

            if ($dt_pid === '' && $dt_nama !== '' && isset($produk_by_name[strtolower($dt_nama)])) {
                $dt_pid = (string)$produk_by_name[strtolower($dt_nama)]['id_produk'];
            }
            if ($dt_pid !== '' && isset($produk_by_id[$dt_pid])) {
                if ($dt_nama === '') {
                    $dt_nama = $produk_by_id[$dt_pid]['nama_produk'];
                }
                if ($dt_harga <= 0) {
                    $dt_harga = (float)$produk_by_id[$dt_pid]['harga'];
                }
            }

            $existing_items[] = [
                'id_produk'   => $dt_pid,
                'nama_produk' => $dt_nama,
                'jumlah'      => $dt_qty,
                'harga'       => round($dt_harga)
            ];
        }
    }
}

// Fallback jika tabel detail_transaksi kosong / data transaksi lama
if (empty($existing_items) && !empty($row['nama_produk'])) {
    $raw_nama = trim((string)$row['nama_produk']);
    $parts = array_map('trim', explode(',', $raw_nama));
    if (count($parts) > 1) {
        foreach ($parts as $part) {
            if ($part === '') continue;
            $part_nama = $part;
            $part_qty = 1;
            if (preg_match('/^(.+?)\s*\((\d+)\)$/', $part, $m)) {
                $part_nama = trim($m[1]);
                $part_qty = max(1, (int)$m[2]);
            }
            $matched = $produk_by_name[strtolower($part_nama)] ?? null;
            $existing_items[] = [
                'id_produk'   => $matched ? (string)$matched['id_produk'] : '',
                'nama_produk' => $matched ? $matched['nama_produk'] : $part_nama,
                'jumlah'      => $part_qty,
                'harga'       => $matched ? round((float)$matched['harga']) : 0
            ];
        }
    } else {
        $single_nama = $raw_nama;
        $single_qty = (int)($row['jumlah'] ?? 0);
        if (preg_match('/^(.+?)\s*\((\d+)\)$/', $raw_nama, $m)) {
            $single_nama = trim($m[1]);
            if ($single_qty <= 0) {
                $single_qty = max(1, (int)$m[2]);
            }
        }
        $matched = $produk_by_name[strtolower($single_nama)] ?? null;
        $hrg = $matched ? (float)$matched['harga'] : (float)($row['harga'] ?? 0);
        if ($single_qty <= 0 && $hrg > 0 && !empty($row['subtotal'])) {
            $single_qty = max(1, (int)round((float)$row['subtotal'] / $hrg));
        }
        if ($single_qty <= 0) {
            $single_qty = 1;
        }
        $existing_items[] = [
            'id_produk'   => $matched ? (string)$matched['id_produk'] : '',
            'nama_produk' => $matched ? $matched['nama_produk'] : $single_nama,
            'jumlah'      => $single_qty,
            'harga'       => round($hrg)
        ];
    }
}

if (empty($existing_items)) {
    $existing_items[] = [
        'id_produk'   => '',
        'nama_produk' => '',
        'jumlah'      => max(1, (int)($row['jumlah'] ?? 1)),
        'harga'       => round((float)($row['harga'] ?? 0))
    ];
}
?>

<div class="container">

    <!-- BREADCRUMB & TITLE -->
    <div class="sb-page-header mb-4">
        <div>
            <div class="sb-breadcrumb">
                <a href="/starbuck/pages/dashboard.php">Dashboard</a> &bull; 
                <a href="/starbuck/pages/transactions/list.php">Riwayat Transaksi</a> &bull; 
                <span>Edit Order #TRX-<?php echo str_pad($row['id_transaksi'], 3, '0', STR_PAD_LEFT); ?></span>
            </div>
            <h1 class="sb-page-title">
                Edit Transaksi Kasir
            </h1>
            <p class="sb-page-subtitle">Ubah rincian pesanan multi-produk, tambah menu, atau sesuaikan kuantitas transaksi</p>
        </div>
        <div>
            <a href="list.php" class="sb-btn sb-btn-secondary sb-btn-sm">
                &larr; Riwayat Transaksi
            </a>
        </div>
    </div>

    <!-- DUAL LAYOUT: FORM PESANAN MULTI-PRODUK (KIRI) + LIVE STRUK PREVIEW (KANAN) -->
    <form action="../../process/process_transactions.php" method="post" id="formTransaksi">
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="id_transaksi" value="<?php echo htmlspecialchars($row['id_transaksi']); ?>">
        <input type="hidden" name="id_produk" id="id_produk_legacy" value="">
        <input type="hidden" name="nama_produk" id="nama_produk" value="<?php echo htmlspecialchars($row['nama_produk'] ?? ''); ?>">
        <input type="hidden" name="harga" id="harga_legacy" value="0">
        <input type="hidden" name="jumlah" id="jumlah_legacy" value="1">
        <input type="hidden" name="id_kasir" id="active_id_kasir" value="<?php echo htmlspecialchars($row['id_kasir'] ?? $active_kasir_id); ?>">
        <input type="hidden" name="nama_kasir" id="active_nama_kasir" value="<?php echo htmlspecialchars($row['nama_kasir'] ?? $active_kasir_nama); ?>">

        <div class="row g-4">
            
            <!-- KOLOM KIRI: KONFIGURASI PESANAN MULTI-PRODUK -->
            <div class="col-lg-7">
                <div class="sb-card">
                    <div class="sb-card-header">
                        <h2 class="sb-card-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M20 3H4v10c0 2.21 1.79 4 4 4h6c2.21 0 4-1.79 4-4v-3h2c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 5h-2V5h2v3zM4 19h16v2H4z"/>
                            </svg>
                            Perbarui Item Pesanan Pelanggan
                        </h2>
                        <button type="button" class="sb-btn sb-btn-secondary sb-btn-sm" onclick="tambahBarisProduk()">
                            + Tambah Produk
                        </button>
                    </div>
                    <div class="sb-card-body">
                        
                        <!-- Indikator Kasir Melayani -->
                        <div class="d-flex align-items-center justify-content-between p-2 px-3 bg-light rounded-3 mb-3 border">
                            <div class="d-flex align-items-center gap-2">
                                <span class="sb-avatar" style="width:26px; height:26px; font-size:0.7rem;">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor">
                                        <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                                    </svg>
                                </span>
                                <span style="font-size:0.83rem;">
                                    Kasir Melayani: <strong id="displayActiveKasir" style="color:var(--sb-primary);"><?php echo htmlspecialchars(!empty($row['nama_kasir']) ? $row['nama_kasir'] : $active_kasir_nama); ?></strong>
                                </span>
                            </div>
                            <span class="text-muted" style="font-size:0.72rem;">(Ganti di slider header)</span>
                        </div>

                        <!-- Kontainer Daftar Baris Item Produk -->
                        <div id="orderItemsContainer">
                            <?php foreach ($existing_items as $idx => $item): ?>
                            <div class="sb-order-item-row">
                                <div class="sb-order-item-head">
                                    <span class="sb-order-item-badge">Produk #<?php echo $idx + 1; ?></span>
                                    <button type="button" class="sb-remove-item-btn" onclick="hapusBarisProduk(this)"
                                        style="<?php echo count($existing_items) > 1 ? 'display:inline-flex;' : 'display:none;'; ?>">
                                        &times; Hapus
                                    </button>
                                </div>

                                <div class="sb-form-group mb-3">
                                    <label class="sb-form-label">
                                        Pilih Menu Kopi / Minuman <span class="required">*</span>
                                    </label>
                                    <select name="items_id_produk[]" class="sb-form-control item-select" required
                                        onchange="hitungTransaksi()">
                                        <option value="" data-nama="" data-harga="0" data-gambar="">-- Silakan Pilih
                                            Minuman --</option>
                                        <?php foreach ($produk_list as $p):
                                            $is_selected = false;
                                            if ($item['id_produk'] !== '') {
                                                $is_selected = ((string)$p['id_produk'] === (string)$item['id_produk']);
                                            } else if ($item['nama_produk'] !== '') {
                                                $is_selected = (strcasecmp($p['nama_produk'], $item['nama_produk']) === 0);
                                            }
                                        ?>
                                            <option value="<?php echo htmlspecialchars($p['id_produk']); ?>"
                                                data-nama="<?php echo htmlspecialchars($p['nama_produk']); ?>"
                                                data-harga="<?php echo round((float) $p['harga']); ?>"
                                                data-gambar="<?php echo htmlspecialchars($p['gambar'] ?? ''); ?>"
                                                <?php echo $is_selected ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($p['nama_produk']); ?> &mdash; Rp
                                                <?php echo number_format(round((float) $p['harga']), 0, ',', '.'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="sb-form-label">Harga Satuan</label>
                                        <div class="sb-input-wrap">
                                            <span class="sb-input-prefix">Rp</span>
                                            <input type="number" name="items_harga[]"
                                                class="sb-form-control has-prefix item-harga"
                                                value="<?php echo round((float) $item['harga']); ?>" readonly>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="sb-form-label">Jumlah Beli (Cup) <span
                                                class="required">*</span></label>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="sb-qty-stepper">
                                                <button type="button" class="sb-qty-btn"
                                                    onclick="stepRowQty(this, -1)">&minus;</button>
                                                <input type="number" name="items_jumlah[]"
                                                    class="sb-qty-input item-jumlah" min="1"
                                                    value="<?php echo (int) $item['jumlah']; ?>" required
                                                    oninput="hitungTransaksi()">
                                                <button type="button" class="sb-qty-btn"
                                                    onclick="stepRowQty(this, 1)">&plus;</button>
                                            </div>
                                            <span class="text-muted" style="font-size:0.8rem;">Cup</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Tombol Tambah Baris Produk -->
                        <div class="mb-3">
                            <button type="button" class="sb-btn sb-btn-secondary w-100 justify-content-center py-2"
                                onclick="tambahBarisProduk()" style="border-style:dashed;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z" />
                                </svg>
                                Tambah Produk Lain ke Pesanan Ini
                            </button>
                        </div>

                        <!-- Tanggal & Jam Transaksi -->
                        <div class="row g-3 pt-3 border-top">
                            <div class="col-md-6 sb-form-group mb-0">
                                <label class="sb-form-label" for="tanggal_edit">
                                    Tanggal Transaksi <span class="required">*</span>
                                </label>
                                <input type="date" name="tanggal" id="tanggal_edit" class="sb-form-control" 
                                       value="<?php echo htmlspecialchars($row['tanggal'] ?? date('Y-m-d')); ?>" required>
                            </div>

                            <div class="col-md-6 sb-form-group mb-0">
                                <label class="sb-form-label" for="waktu_edit">
                                    Waktu Transaksi (WITA) <span class="required">*</span>
                                </label>
                                <input type="time" step="1" name="waktu" id="waktu_edit" class="sb-form-control" 
                                       value="<?php echo htmlspecialchars($row['waktu'] ?? date('H:i:s')); ?>" required>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <!-- KOLOM KANAN: DIGITAL THERMAL RECEIPT / STRUK LIVE PREVIEW -->
            <div class="col-lg-5">
                <div class="sb-receipt-card">
                    
                    <div class="sb-receipt-header">
                        <div class="sb-receipt-brand">STARBUCKS</div>
                        <div class="sb-receipt-sub">Coffeehouse POS Receipt Preview</div>
                        <div class="text-muted" style="font-size:0.75rem; margin-top:0.25rem;">
                            Kasir: <strong id="receiptKasirName" class="text-dark"><?php echo htmlspecialchars(!empty($row['nama_kasir']) ? $row['nama_kasir'] : $active_kasir_nama); ?></strong> &bull; #TRX-<?php echo str_pad($row['id_transaksi'], 3, '0', STR_PAD_LEFT); ?>
                        </div>
                    </div>

                    <!-- Dynamic Multi-Item Breakdown -->
                    <div class="sb-receipt-items-wrap" id="receiptItemsList">
                        <?php foreach ($existing_items as $item):
                            $it_sub = round((float)$item['harga'] * (int)$item['jumlah']);
                        ?>
                        <div class="sb-receipt-item-line">
                            <div>
                                <div class="fw-bold" style="color:var(--sb-dark-green); font-size:0.92rem;">
                                    <?php echo htmlspecialchars($item['nama_produk'] ?: 'Belum memilih menu'); ?>
                                </div>
                                <div class="text-muted" style="font-size:0.75rem;">
                                    <?php echo (int)$item['jumlah']; ?> cup &times; Rp <?php echo number_format(round((float)$item['harga']), 0, ',', '.'); ?>
                                </div>
                            </div>
                            <div class="fw-bold" style="color:var(--sb-primary); white-space:nowrap;">
                                Rp <?php echo number_format($it_sub, 0, ',', '.'); ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Perhitungan Otomatis -->
                    <div class="sb-receipt-row">
                        <span class="text-muted">Subtotal Belanja:</span>
                        <span class="fw-semibold" id="labelSubtotal">Rp <?php echo number_format(round((float)($row['subtotal'] ?? 0)), 0, ',', '.'); ?></span>
                        <input type="hidden" name="subtotal" id="subtotal" value="<?php echo htmlspecialchars(round((float)($row['subtotal'] ?? 0))); ?>">
                    </div>

                    <div class="sb-receipt-row">
                        <span class="text-muted">Pajak Restoran (PPN 10%):</span>
                        <span class="fw-semibold text-warning" id="labelPajak">Rp <?php echo number_format(round((float)($row['pajak'] ?? 0)), 0, ',', '.'); ?></span>
                        <input type="hidden" name="pajak" id="pajak" value="<?php echo htmlspecialchars(round((float)($row['pajak'] ?? 0))); ?>">
                    </div>

                    <!-- Grand Total -->
                    <div class="sb-receipt-row total-row">
                        <span>TOTAL AKHIR:</span>
                        <span id="labelTotal">Rp <?php echo number_format(round((float)($row['total'] ?? 0)), 0, ',', '.'); ?></span>
                        <input type="hidden" name="total" id="total" value="<?php echo htmlspecialchars(round((float)($row['total'] ?? 0))); ?>">
                    </div>

                    <!-- Action Buttons -->
                    <div class="mt-4 pt-2">
                        <button type="submit" class="sb-btn sb-btn-primary w-100 justify-content-center py-3" style="font-size:1rem;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M17.81 9.94l-3.75-3.75L3 17.25V21h3.75L17.81 9.94zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
                            </svg>
                            Perbarui &amp; Simpan Perubahan
                        </button>

                        <a href="list.php" class="sb-btn sb-btn-secondary w-100 justify-content-center mt-2">
                            Batal
                        </a>
                    </div>

                </div>
            </div>

        </div>
    </form>

</div>

<script>
    function formatRupiah(val) {
        return 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID');
    }

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str || ''));
        return div.innerHTML;
    }

    function perbaruiNomorBaris() {
        var container = document.getElementById('orderItemsContainer');
        var rows = container.querySelectorAll('.sb-order-item-row');
        rows.forEach(function (row, idx) {
            var badge = row.querySelector('.sb-order-item-badge');
            if (badge) badge.textContent = 'Produk #' + (idx + 1);
            var btnRemove = row.querySelector('.sb-remove-item-btn');
            if (btnRemove) {
                btnRemove.style.display = (rows.length > 1) ? 'inline-flex' : 'none';
            }
        });
    }

    function tambahBarisProduk() {
        var container = document.getElementById('orderItemsContainer');
        var firstRow = container.querySelector('.sb-order-item-row');
        if (!firstRow) return;

        var newRow = firstRow.cloneNode(true);
        var select = newRow.querySelector('.item-select');
        var hargaInp = newRow.querySelector('.item-harga');
        var qtyInp = newRow.querySelector('.item-jumlah');

        if (select) select.selectedIndex = 0;
        if (hargaInp) hargaInp.value = 0;
        if (qtyInp) qtyInp.value = 1;

        container.appendChild(newRow);
        perbaruiNomorBaris();
        if (select) select.focus();
        hitungTransaksi();
    }

    function hapusBarisProduk(btn) {
        var container = document.getElementById('orderItemsContainer');
        var rows = container.querySelectorAll('.sb-order-item-row');
        if (rows.length <= 1) return;

        var row = btn.closest('.sb-order-item-row');
        if (row) row.remove();
        perbaruiNomorBaris();
        hitungTransaksi();
    }

    function stepRowQty(btn, delta) {
        var row = btn.closest('.sb-order-item-row');
        if (!row) return;
        var qtyInput = row.querySelector('.item-jumlah');
        if (!qtyInput) return;
        var current = parseInt(qtyInput.value, 10) || 1;
        qtyInput.value = Math.max(1, current + delta);
        hitungTransaksi();
    }

    function hitungTransaksi() {
        var container = document.getElementById('orderItemsContainer');
        var rows = container.querySelectorAll('.sb-order-item-row');
        var receiptList = document.getElementById('receiptItemsList');

        var totalSubtotal = 0;
        var totalQtyAll = 0;
        var chosenItems = [];
        var summaryNames = [];

        rows.forEach(function (row) {
            var select = row.querySelector('.item-select');
            var hargaInp = row.querySelector('.item-harga');
            var qtyInp = row.querySelector('.item-jumlah');

            var opt = select ? select.options[select.selectedIndex] : null;
            var idProd = select ? select.value : '';
            var nama = opt ? (opt.getAttribute('data-nama') || '') : '';
            var harga = opt ? (parseFloat(opt.getAttribute('data-harga')) || 0) : 0;
            var qty = qtyInp ? (parseInt(qtyInp.value, 10) || 1) : 1;
            if (qty < 1) {
                qty = 1;
                if (qtyInp) qtyInp.value = 1;
            }

            if (hargaInp) hargaInp.value = harga;

            var itemSub = harga * qty;
            totalSubtotal += itemSub;
            totalQtyAll += qty;

            if (idProd && nama) {
                chosenItems.push({
                    id: idProd,
                    nama: nama,
                    harga: harga,
                    qty: qty,
                    sub: itemSub
                });
                summaryNames.push(qty > 1 ? (nama + ' (' + qty + ')') : nama);
            }
        });

        var pajak = Math.round(totalSubtotal * 0.10);
        var totalAkhir = totalSubtotal + pajak;

        // Update hidden inputs
        document.getElementById('subtotal').value = totalSubtotal;
        document.getElementById('pajak').value = pajak;
        document.getElementById('total').value = totalAkhir;
        document.getElementById('nama_produk').value = summaryNames.join(', ');
        document.getElementById('id_produk_legacy').value = chosenItems.length > 0 ? chosenItems[0].id : '';
        document.getElementById('harga_legacy').value = chosenItems.length > 0 ? chosenItems[0].harga : 0;
        document.getElementById('jumlah_legacy').value = totalQtyAll > 0 ? totalQtyAll : 1;

        // Render receipt item list
        if (receiptList) {
            if (chosenItems.length === 0) {
                receiptList.innerHTML =
                    '<div class="sb-receipt-item-line">' +
                    '<div>' +
                    '<div class="fw-bold" style="color:var(--sb-dark-green); font-size:0.92rem;">Belum memilih menu</div>' +
                    '<div class="text-muted" style="font-size:0.75rem;">1 cup &times; Rp 0</div>' +
                    '</div>' +
                    '<div class="fw-bold" style="color:var(--sb-primary); white-space:nowrap;">Rp 0</div>' +
                    '</div>';
            } else {
                var html = '';
                chosenItems.forEach(function (item) {
                    html +=
                        '<div class="sb-receipt-item-line">' +
                        '<div>' +
                        '<div class="fw-bold" style="color:var(--sb-dark-green); font-size:0.92rem;">' + escapeHtml(item.nama) + '</div>' +
                        '<div class="text-muted" style="font-size:0.75rem;">' + item.qty + ' cup &times; ' + formatRupiah(item.harga) + '</div>' +
                        '</div>' +
                        '<div class="fw-bold" style="color:var(--sb-primary); white-space:nowrap;">' + formatRupiah(item.sub) + '</div>' +
                        '</div>';
                });
                receiptList.innerHTML = html;
            }
        }

        document.getElementById('labelSubtotal').textContent = formatRupiah(totalSubtotal);
        document.getElementById('labelPajak').textContent = formatRupiah(pajak);
        document.getElementById('labelTotal').textContent = formatRupiah(totalAkhir);
    }

    // Pertahankan tanggal & waktu historis transaksi pada halaman edit
    function updateTransactionDateTime() {
        // Intentional no-op on edit page
    }

    document.addEventListener('DOMContentLoaded', function () {
        perbaruiNomorBaris();
        hitungTransaksi();
    });
</script>

<?php include ROOTPATH . '/include/footer.php'; ?>
