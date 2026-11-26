<?php
if (!defined('ROOTPATH')) {
    define('ROOTPATH', $_SERVER['DOCUMENT_ROOT'] . '/starbuck');
}
include ROOTPATH . '/include/header.php';
?>

<div class="container" style="max-width: 720px;">

    <!-- BREADCRUMB & TITLE -->
    <div class="sb-page-header mb-3">
        <div>
            <div class="sb-breadcrumb">
                <a href="/starbuck/pages/dashboard.php">Dashboard</a> &bull; 
                <a href="/starbuck/pages/products/list.php">Produk Menu</a> &bull; 
                <span>Tambah Menu</span>
            </div>
            <h1 class="sb-page-title">
                Tambah Menu Starbucks
            </h1>
            <p class="sb-page-subtitle">Daftarkan varian minuman atau produk baru ke dalam katalog sistem kasir</p>
        </div>
        <div>
            <a href="list.php" class="sb-btn sb-btn-secondary sb-btn-sm">
                &larr; Kembali ke Katalog
            </a>
        </div>
    </div>

    <!-- FORM CARD -->
    <div class="sb-card">
        <div class="sb-card-body p-4">
            <form action="../../process/process_products.php" method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add">

                <!-- Nama Produk -->
                <div class="sb-form-group mb-3">
                    <label class="sb-form-label" for="nama_produk">
                        Nama Minuman / Produk <span class="required">*</span>
                    </label>
                    <input type="text" name="nama_produk" id="nama_produk" class="sb-form-control" 
                           placeholder="Contoh: Caffe Latte / Caramel Macchiato" required autofocus>
                    <div class="sb-form-help">Nama menu resmi yang akan muncul di layar POS kasir dan struk</div>
                </div>

                <!-- Harga Satuan -->
                <div class="sb-form-group mb-3">
                    <label class="sb-form-label" for="harga">
                        Harga Jual Satuan <span class="required">*</span>
                    </label>
                    <div class="sb-input-wrap">
                        <span class="sb-input-prefix">Rp</span>
                        <input type="number" name="harga" id="harga" class="sb-form-control has-prefix" 
                               placeholder="57876" min="0" step="1" required>
                    </div>
                    <div class="sb-form-help">Harga standar dalam Rupiah (sebelum pajak)</div>
                </div>

                <!-- Upload Gambar Produk Secara Manual -->
                <div class="sb-form-group mb-4">
                    <label class="sb-form-label" for="gambarInput">
                        Foto / Gambar Menu Produk
                    </label>
                    <div class="sb-upload-container" id="uploadDropzone" onclick="document.getElementById('gambarInput').click();">
                        <input type="file" name="gambar" id="gambarInput" accept="image/png, image/jpeg, image/jpg, image/webp" style="display:none;" onchange="previewProductImage(this)">
                        
                        <!-- Area sebelum pilih gambar -->
                        <div id="uploadPlaceholder" class="text-center py-4">
                            <div class="sb-upload-icon mb-2">
                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                    <circle cx="8.5" cy="8.5" r="1.5"/>
                                    <polyline points="21 15 16 10 5 21"/>
                                </svg>
                            </div>
                            <div class="fw-semibold text-dark" style="font-size:0.9rem;">Tarik &amp; lepas foto produk ke sini, atau klik untuk memilih</div>
                            <div class="text-muted" style="font-size:0.75rem; margin-top:2px;">Mendukung Drag &amp; Drop, Paste (Ctrl+V) &bull; Format: JPG, PNG, WEBP (Maks. 5MB)</div>
                        </div>

                        <!-- Area preview setelah pilih gambar -->
                        <div id="uploadPreviewWrap" style="display:none; padding:1rem; align-items:center; justify-content:space-between; gap:1rem;">
                            <div class="d-flex align-items-center gap-3">
                                <img id="imagePreview" src="" alt="Preview Menu" style="width:72px; height:72px; object-fit:cover; border-radius:8px; border:1px solid #e2e8e5; background:#fff;">
                                <div>
                                    <div id="previewFileName" class="fw-bold text-dark" style="font-size:0.88rem;">nama_file.jpg</div>
                                    <div id="previewFileSize" class="text-muted" style="font-size:0.75rem;">0 KB</div>
                                    <div class="text-success fw-semibold" style="font-size:0.75rem; margin-top:2px;">Foto siap diunggah</div>
                                </div>
                            </div>
                            <button type="button" class="sb-btn sb-btn-secondary sb-btn-sm" onclick="event.stopPropagation(); resetImagePreview();">
                                Ganti
                            </button>
                        </div>
                    </div>
                    <div class="sb-form-help">Gambar akan ditampilkan pada katalog kasir, dashboard, dan riwayat pesanan</div>
                </div>

                <!-- Tombol Aksi -->
                <div class="pt-3 border-top d-flex gap-2 justify-content-end">
                    <a href="list.php" class="sb-btn sb-btn-secondary">Batal</a>
                    <button type="submit" class="sb-btn sb-btn-primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/>
                        </svg>
                        Simpan Menu Produk
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
function previewProductImage(input) {
    if (input.files && input.files[0]) {
        var file = input.files[0];
        var allowedTypes = ['image/png', 'image/jpeg', 'image/jpg', 'image/webp'];
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        var allowedExts = ['png', 'jpg', 'jpeg', 'webp'];

        if (allowedTypes.indexOf(file.type) === -1 && allowedExts.indexOf(ext) === -1) {
            alert('Format file harus berupa JPG, PNG, atau WEBP!');
            input.value = '';
            return;
        }
        
        // Validasi ukuran
        if (file.size > 5 * 1024 * 1024) {
            alert('Ukuran file maksimal adalah 5MB!');
            input.value = '';
            return;
        }

        var reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('imagePreview').src = e.target.result;
            document.getElementById('previewFileName').textContent = file.name;
            document.getElementById('previewFileSize').textContent = (file.size / 1024).toFixed(1) + ' KB';
            
            document.getElementById('uploadPlaceholder').style.display = 'none';
            document.getElementById('uploadPreviewWrap').style.display = 'flex';
        };
        reader.readAsDataURL(file);
    }
}

function resetImagePreview() {
    var input = document.getElementById('gambarInput');
    input.value = '';
    document.getElementById('uploadPlaceholder').style.display = 'block';
    document.getElementById('uploadPreviewWrap').style.display = 'none';
    document.getElementById('imagePreview').src = '';
}

function assignFileToInput(file) {
    var input = document.getElementById('gambarInput');
    if (!input || !file) return;
    try {
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        previewProductImage(input);
    } catch (err) {
        alert('Browser tidak mendukung penyisipan file secara otomatis. Silakan klik kotak upload untuk memilih file.');
    }
}

function initProductImageDropzone() {
    var dropzone = document.getElementById('uploadDropzone');
    if (!dropzone) return;

    var dragCounter = 0;

    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(function(evtName) {
        dropzone.addEventListener(evtName, function(e) {
            e.preventDefault();
            e.stopPropagation();
        });
    });

    dropzone.addEventListener('dragenter', function() {
        dragCounter++;
        dropzone.classList.add('drag-active');
    });

    dropzone.addEventListener('dragover', function(e) {
        if (e.dataTransfer) {
            e.dataTransfer.dropEffect = 'copy';
        }
        dropzone.classList.add('drag-active');
    });

    dropzone.addEventListener('dragleave', function() {
        dragCounter = Math.max(0, dragCounter - 1);
        if (dragCounter === 0) {
            dropzone.classList.remove('drag-active');
        }
    });

    dropzone.addEventListener('drop', function(e) {
        dragCounter = 0;
        dropzone.classList.remove('drag-active');
        var files = e.dataTransfer ? e.dataTransfer.files : null;
        if (files && files.length > 0) {
            assignFileToInput(files[0]);
        }
    });

    // Mendukung paste gambar dari clipboard (Ctrl+V)
    document.addEventListener('paste', function(e) {
        var clipboard = e.clipboardData || window.clipboardData;
        if (!clipboard || !clipboard.items) return;
        for (var i = 0; i < clipboard.items.length; i++) {
            var item = clipboard.items[i];
            if (item.kind === 'file' && item.type.indexOf('image/') === 0) {
                var pastedFile = item.getAsFile();
                if (pastedFile) {
                    assignFileToInput(pastedFile);
                    break;
                }
            }
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    initProductImageDropzone();
});
</script>

<?php include ROOTPATH . '/include/footer.php'; ?>
