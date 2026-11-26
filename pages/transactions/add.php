<?php
date_default_timezone_set('Asia/Makassar');
if (!defined('ROOTPATH')) {
    define('ROOTPATH', $_SERVER['DOCUMENT_ROOT'] . '/starbuck');
}
include ROOTPATH . '/include/header.php';
include ROOTPATH . '/config/config.php';

// Ambil daftar produk
$produk_list = [];
$res_p = mysqli_query($koneksi, "SELECT id_produk, nama_produk, harga, gambar FROM produk ORDER BY nama_produk ASC");
if (!$res_p) {
    $res_p = mysqli_query($koneksi, "SELECT id AS id_produk, nama_produk, harga, gambar FROM produk ORDER BY nama_produk ASC");
}
if ($res_p) {
    while ($p = mysqli_fetch_assoc($res_p)) {
        $produk_list[] = $p;
    }
}
?>

<div class="container">

    <!-- BREADCRUMB & TITLE -->
    <div class="sb-page-header mb-4">
        <div>
            <div class="sb-breadcrumb">
                <a href="/starbuck/pages/dashboard.php">Dashboard</a> &bull;
                <a href="/starbuck/pages/transactions/list.php">Riwayat Transaksi</a> &bull;
                <span>Kasir Baru</span>
            </div>
            <h1 class="sb-page-title">
                POS Kasir - Order Baru
            </h1>
            <p class="sb-page-subtitle">Pilih satu atau beberapa menu sekaligus, tentukan jumlah cup, dan sistem
                mengalkulasi total otomatis</p>
        </div>
        <div>
            <a href="list.php" class="sb-btn sb-btn-secondary sb-btn-sm">
                &larr; Riwayat Transaksi
            </a>
        </div>
    </div>

    <!-- DUAL LAYOUT: FORM PESANAN (KIRI) + LIVE STRUK PREVIEW (KANAN) -->
    <form action="../../process/process_transactions.php" method="post" id="formTransaksi">
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="id_produk" id="id_produk_legacy" value="">
        <input type="hidden" name="nama_produk" id="nama_produk" value="">
        <input type="hidden" name="harga" id="harga_legacy" value="0">
        <input type="hidden" name="jumlah" id="jumlah_legacy" value="1">
        <input type="hidden" name="id_kasir" id="active_id_kasir"
            value="<?php echo htmlspecialchars($active_kasir_id); ?>">
        <input type="hidden" name="nama_kasir" id="active_nama_kasir"
            value="<?php echo htmlspecialchars($active_kasir_nama); ?>">

        <div class="row g-4">

            <!-- KOLOM KIRI: KONFIGURASI PESANAN MULTI-PRODUK -->
            <div class="col-lg-7">
                <div class="sb-card">
                    <div class="sb-card-header">
                        <h2 class="sb-card-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                                <path
                                    d="M20 3H4v10c0 2.21 1.79 4 4 4h6c2.21 0 4-1.79 4-4v-3h2c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 5h-2V5h2v3zM4 19h16v2H4z" />
                            </svg>
                            Item Pesanan Pelanggan
                        </h2>
                        <button type="button" class="sb-btn sb-btn-secondary sb-btn-sm" onclick="tambahBarisProduk()">
                            + Tambah Produk
                        </button>
                    </div>
                    <div class="sb-card-body">

                        <!-- Indikator Kasir Melayani -->
                        <div
                            class="d-flex align-items-center justify-content-between p-2 px-3 bg-light rounded-3 mb-3 border">
                            <div class="d-flex align-items-center gap-2">
                                <span class="sb-avatar" style="width:26px; height:26px; font-size:0.7rem;">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor">
                                        <path
                                            d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z" />
                                    </svg>
                                </span>
                                <span style="font-size:0.83rem;">
                                    Kasir Melayani: <strong id="displayActiveKasir"
                                        style="color:var(--sb-primary);"><?php echo htmlspecialchars($active_kasir_nama); ?></strong>
                                </span>
                            </div>
                            <span class="text-muted" style="font-size:0.72rem;">(Ganti di slider header)</span>
                        </div>

                        <!-- Kontainer Daftar Baris Item Produk -->
                        <div id="orderItemsContainer">
                            <div class="sb-order-item-row">
                                <div class="sb-order-item-head">
                                    <span class="sb-order-item-badge">Produk #1</span>
                                    <button type="button" class="sb-remove-item-btn" onclick="hapusBarisProduk(this)"
                                        style="display:none;">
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
                                        <?php foreach ($produk_list as $p): ?>
                                            <option value="<?php echo $p['id_produk']; ?>"
                                                data-nama="<?php echo htmlspecialchars($p['nama_produk']); ?>"
                                                data-harga="<?php echo round((float) $p['harga']); ?>"
                                                data-gambar="<?php echo htmlspecialchars($p['gambar'] ?? ''); ?>">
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
                                                class="sb-form-control has-prefix item-harga" value="0" readonly>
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
                                                    class="sb-qty-input item-jumlah" min="1" value="1" required
                                                    oninput="hitungTransaksi()">
                                                <button type="button" class="sb-qty-btn"
                                                    onclick="stepRowQty(this, 1)">&plus;</button>
                                            </div>
                                            <span class="text-muted" style="font-size:0.8rem;">Cup</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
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
                                <label class="sb-form-label" for="tanggal">
                                    Tanggal Transaksi <span class="required">*</span>
                                </label>
                                <input type="date" name="tanggal" id="tanggal" class="sb-form-control"
                                    value="<?php echo date('Y-m-d'); ?>" readonly required
                                    style="background-color: #F3F4F6; cursor: not-allowed;">
                            </div>

                            <div class="col-md-6 sb-form-group mb-0">
                                <label class="sb-form-label" for="waktu">
                                    Waktu Transaksi (WITA) <span class="required">*</span>
                                </label>
                                <input type="time" step="1" name="waktu" id="waktu" class="sb-form-control"
                                    value="<?php echo date('H:i:s'); ?>" readonly required
                                    style="background-color: #F3F4F6; cursor: not-allowed;">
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
                            Kasir: <strong id="receiptKasirName"
                                class="text-dark"><?php echo htmlspecialchars($active_kasir_nama); ?></strong> &bull;
                            <?php echo date('d M Y'); ?>
                        </div>
                    </div>

                    <!-- Dynamic Multi-Item Breakdown -->
                    <div class="sb-receipt-items-wrap" id="receiptItemsList">
                        <div class="sb-receipt-item-line">
                            <div>
                                <div class="fw-bold" style="color:var(--sb-dark-green); font-size:0.92rem;">
                                    Belum memilih menu
                                </div>
                                <div class="text-muted" style="font-size:0.75rem;">
                                    1 cup &times; Rp 0
                                </div>
                            </div>
                            <div class="fw-bold" style="color:var(--sb-primary); white-space:nowrap;">
                                Rp 0
                            </div>
                        </div>
                    </div>

                    <!-- Perhitungan Otomatis -->
                    <div class="sb-receipt-row">
                        <span class="text-muted">Subtotal Belanja:</span>
                        <span class="fw-semibold" id="labelSubtotal">Rp 0</span>
                        <input type="hidden" name="subtotal" id="subtotal" value="0">
                    </div>

                    <div class="sb-receipt-row">
                        <span class="text-muted">Pajak Restoran (PPN 10%):</span>
                        <span class="fw-semibold" id="labelPajak">Rp 0</span>
                        <input type="hidden" name="pajak" id="pajak" value="0">
                    </div>

                    <!-- Grand Total -->
                    <div class="sb-receipt-row total-row">
                        <span>TOTAL AKHIR:</span>
                        <span id="labelTotal">Rp 0</span>
                        <input type="hidden" name="total" id="total" value="0">
                    </div>

                    <!-- Action Buttons -->
                    <div class="mt-4 pt-2">
                        <button type="submit" class="sb-btn sb-btn-primary w-100 justify-content-center py-3"
                            style="font-size:1rem;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                                <path d="M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2z" />
                            </svg>
                            Selesaikan &amp; Simpan Transaksi
                        </button>

                        <a href="list.php" class="sb-btn sb-btn-secondary w-100 justify-content-center mt-2">
                            Batal
                        </a>
                    </div>

                    <div class="text-center mt-3 text-muted" style="font-size:0.72rem;">
                        Data transaksi otomatis tersinkronisasi ke laporan keuangan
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

    // Sinkronisasi tanggal & waktu transaksi real-time zona WITA (Asia/Makassar)
    function updateTransactionDateTime() {
        var now = new Date();
        var tanggalEl = document.getElementById('tanggal');
        var waktuEl = document.getElementById('waktu');

        if (tanggalEl) {
            var tglWita = new Intl.DateTimeFormat('en-CA', {
                timeZone: 'Asia/Makassar',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit'
            }).format(now);
            tanggalEl.value = tglWita;
        }

        if (waktuEl) {
            var waktuWita = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Makassar',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hourCycle: 'h23'
            }).format(now);
            waktuEl.value = waktuWita;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        perbaruiNomorBaris();
        hitungTransaksi();
        updateTransactionDateTime();
        window.setInterval(updateTransactionDateTime, 1000);
    });
</script>

<?php include ROOTPATH . '/include/footer.php'; ?>