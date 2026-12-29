<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-head">
  <div class="bcr-page-title">
    <h1>Komponen Komisi (SOP)</h1>
    <p class="bcr-page-sub">Perubahan berlaku untuk pengajuan baru. Transaksi yang sudah Disetujui Direksi atau dicairkan tetap menyimpan nominal historisnya.</p>
  </div>
  <div class="bcr-toolbar-actions">
    <button type="button" class="btn btn--primary" onclick="BCR.openKomisiSopForm()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
      Tambah Komponen
    </button>
  </div>
</div>

<div class="grid">
  <section class="col-12 card bcr-comm-card" aria-labelledby="komisi-sop-list-title">
    <div class="bcr-comm-card-head">
      <h2 class="bcr-comm-title" id="komisi-sop-list-title">Daftar Komponen Aktif</h2>
      <span class="bcr-comm-count" id="komisi-sop-count">Memuat...</span>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel komponen komisi SOP">
      <table class="table bcr-comm-table">
        <thead>
          <tr>
            <th scope="col">Komponen</th>
            <th scope="col">Penerima</th>
            <th scope="col" style="text-align:end">Nilai</th>
            <th scope="col" style="text-align:end">Aksi</th>
          </tr>
        </thead>
        <tbody id="komisi-sop-tbody">
          <tr><td colspan="4" class="bcr-empty">Memuat daftar komponen komisi...</td></tr>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?= $this->endSection() ?>
