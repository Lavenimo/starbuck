            </main>

            <!-- FOOTER -->
            <footer class="sb-footer">
                <div class="container-fluid">
                    Starbucks POS System &copy; 2026 &bull; Zona Waktu WITA &bull; Versi 2.0
                </div>
            </footer>

        </div><!-- /.sb-main-panel -->
    </div><!-- /.sb-app-shell -->

    <script src="/starbuck/assets/js/bootsrap.js"></script>
    <script>
        // Jam real-time selalu menggunakan zona waktu Makassar (WITA).
        function updateLiveClock() {
            var now = new Date();
            var time = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Makassar',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hourCycle: 'h23'
            }).format(now).replace(/\./g, ':');

            var clockEl = document.getElementById('sbClockText');
            if (clockEl) {
                clockEl.textContent = time + ' WITA';
            }
            var dashClockEl = document.getElementById('sbDashboardClock');
            if (dashClockEl) {
                dashClockEl.textContent = time;
            }
        }
        updateLiveClock();
        window.setInterval(updateLiveClock, 1000);

    // Fitur Live Search Tabel Universal
    function setupTableSearch(inputId, tableId) {
        var input = document.getElementById(inputId);
        var table = document.getElementById(tableId);
        if (!input || !table) return;

        input.addEventListener('keyup', function () {
            var filter = input.value.toLowerCase();
            var rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            var visibleCount = 0;

            for (var i = 0; i < rows.length; i++) {
                var text = rows[i].textContent.toLowerCase();
                if (text.indexOf(filter) > -1) {
                    rows[i].style.display = '';
                    visibleCount++;
                } else {
                    rows[i].style.display = 'none';
                }
            }

            // Tampilkan info bila tidak ditemukan
            var emptyRow = document.getElementById('searchEmptyRow');
            if (emptyRow) {
                emptyRow.style.display = (visibleCount === 0) ? '' : 'none';
            }
        });
    }
</script>
<script>
    // Pengaman POS Multi-Produk independen (aktif jika #orderItemsContainer tersedia di halaman)
    (function() {
        var container = document.getElementById('orderItemsContainer');
        if (!container) return;

        function posFormatRupiah(val) {
            return 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID');
        }

        function posEscapeHtml(str) {
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(str || ''));
            return div.innerHTML;
        }

        function posPerbaruiNomorBaris() {
            var rows = container.querySelectorAll('.sb-order-item-row');
            rows.forEach(function(row, idx) {
                var badge = row.querySelector('.sb-order-item-badge');
                if (badge) badge.textContent = 'Produk #' + (idx + 1);
                var btnRemove = row.querySelector('.sb-remove-item-btn');
                if (btnRemove) {
                    btnRemove.style.display = (rows.length > 1) ? 'inline-flex' : 'none';
                }
            });
        }

        function posHitungTransaksi() {
            var rows = container.querySelectorAll('.sb-order-item-row');
            var receiptList = document.getElementById('receiptItemsList');

            var totalSubtotal = 0;
            var totalQtyAll = 0;
            var chosenItems = [];
            var summaryNames = [];

            rows.forEach(function(row) {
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

            var subtotalEl = document.getElementById('subtotal');
            var pajakEl = document.getElementById('pajak');
            var totalEl = document.getElementById('total');
            var namaProdukEl = document.getElementById('nama_produk');
            var idLegacyEl = document.getElementById('id_produk_legacy');
            var hargaLegacyEl = document.getElementById('harga_legacy');
            var jumlahLegacyEl = document.getElementById('jumlah_legacy');

            if (subtotalEl) subtotalEl.value = totalSubtotal;
            if (pajakEl) pajakEl.value = pajak;
            if (totalEl) totalEl.value = totalAkhir;
            if (namaProdukEl) namaProdukEl.value = summaryNames.join(', ');
            if (idLegacyEl) idLegacyEl.value = chosenItems.length > 0 ? chosenItems[0].id : '';
            if (hargaLegacyEl) hargaLegacyEl.value = chosenItems.length > 0 ? chosenItems[0].harga : 0;
            if (jumlahLegacyEl) jumlahLegacyEl.value = totalQtyAll > 0 ? totalQtyAll : 1;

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
                    chosenItems.forEach(function(item) {
                        html +=
                            '<div class="sb-receipt-item-line">' +
                            '<div>' +
                            '<div class="fw-bold" style="color:var(--sb-dark-green); font-size:0.92rem;">' + posEscapeHtml(item.nama) + '</div>' +
                            '<div class="text-muted" style="font-size:0.75rem;">' + item.qty + ' cup &times; ' + posFormatRupiah(item.harga) + '</div>' +
                            '</div>' +
                            '<div class="fw-bold" style="color:var(--sb-primary); white-space:nowrap;">' + posFormatRupiah(item.sub) + '</div>' +
                            '</div>';
                    });
                    receiptList.innerHTML = html;
                }
            }

            var lblSub = document.getElementById('labelSubtotal');
            var lblPjk = document.getElementById('labelPajak');
            var lblTot = document.getElementById('labelTotal');
            if (lblSub) lblSub.textContent = posFormatRupiah(totalSubtotal);
            if (lblPjk) lblPjk.textContent = posFormatRupiah(pajak);
            if (lblTot) lblTot.textContent = posFormatRupiah(totalAkhir);
        }

        function posTambahBarisProduk() {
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
            posPerbaruiNomorBaris();
            if (select) select.focus();
            posHitungTransaksi();
        }

        function posHapusBarisProduk(btn) {
            var rows = container.querySelectorAll('.sb-order-item-row');
            if (rows.length <= 1) return;

            var row = btn.closest('.sb-order-item-row');
            if (row) row.remove();
            posPerbaruiNomorBaris();
            posHitungTransaksi();
        }

        function posStepRowQty(btn, delta) {
            var row = btn.closest('.sb-order-item-row');
            if (!row) return;
            var qtyInput = row.querySelector('.item-jumlah');
            if (!qtyInput) return;
            var current = parseInt(qtyInput.value, 10) || 1;
            qtyInput.value = Math.max(1, current + delta);
            posHitungTransaksi();
        }

        function posUpdateDateTime() {
            var now = new Date();
            var tanggalEl = document.getElementById('tanggal');
            var waktuEl = document.getElementById('waktu');

            if (tanggalEl) {
                tanggalEl.value = new Intl.DateTimeFormat('en-CA', {
                    timeZone: 'Asia/Makassar',
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit'
                }).format(now);
            }

            if (waktuEl) {
                waktuEl.value = new Intl.DateTimeFormat('en-GB', {
                    timeZone: 'Asia/Makassar',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hourCycle: 'h23'
                }).format(now);
            }
        }

        if (typeof window.formatRupiah !== 'function') window.formatRupiah = posFormatRupiah;
        if (typeof window.escapeHtml !== 'function') window.escapeHtml = posEscapeHtml;
        if (typeof window.perbaruiNomorBaris !== 'function') window.perbaruiNomorBaris = posPerbaruiNomorBaris;
        if (typeof window.tambahBarisProduk !== 'function') window.tambahBarisProduk = posTambahBarisProduk;
        if (typeof window.hapusBarisProduk !== 'function') window.hapusBarisProduk = posHapusBarisProduk;
        if (typeof window.stepRowQty !== 'function') window.stepRowQty = posStepRowQty;
        if (typeof window.hitungTransaksi !== 'function') window.hitungTransaksi = posHitungTransaksi;
        if (typeof window.updateTransactionDateTime !== 'function') window.updateTransactionDateTime = posUpdateDateTime;

        // Event delegation sebagai cadangan jika inline handler gagal terikat
        container.addEventListener('change', function(e) {
            if (e.target && e.target.classList.contains('item-select')) {
                window.hitungTransaksi();
            }
        });
        container.addEventListener('input', function(e) {
            if (e.target && e.target.classList.contains('item-jumlah')) {
                window.hitungTransaksi();
            }
        });

        posPerbaruiNomorBaris();
        posHitungTransaksi();
        posUpdateDateTime();
        if (!window.__sbPosClockStarted) {
            window.__sbPosClockStarted = true;
            window.setInterval(function() {
                if (typeof window.updateTransactionDateTime === 'function') {
                    window.updateTransactionDateTime();
                }
            }, 1000);
        }
    })();
</script>
</body>

</html>
