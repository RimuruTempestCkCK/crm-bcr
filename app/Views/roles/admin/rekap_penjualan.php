<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-title">
  <h1>Rekap Data Penjualan</h1>
</div>

<div class="grid">
  <section class="col-12 card">
    <div class="bcr-card-toolbar">
      <div class="orders-toolbar">
        <div class="field bcr-search-field">
          <span class="ico-left"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
          <input type="search" id="rekap-search" class="input" placeholder="Cari unit, pembeli, sales..." oninput="BCR.onRekapSearch()" />
        </div>
        <select class="select" id="rekap-status-select" aria-label="Filter status" onchange="BCR.setRekapStatus(this.value)">
          <option value="all">Semua status</option>
          <option value="Pending">Diproses</option>
          <option value="Approved">Disetujui Final</option>
          <option value="Rejected">Ditolak</option>
        </select>
        <select class="select" id="rekap-year-select" aria-label="Pilih periode tahun" onchange="BCR.loadRekap()">
          <option value="all" selected>2026–2031 (Semua)</option>
          <?php for ($y = 2026; $y <= 2031; $y++): ?>
            <option value="<?= $y ?>"><?= $y ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="bcr-toolbar-actions">
        <a id="rekap-export-btn" href="<?= base_url('api/submissions/export?year=all') ?>" class="btn btn--primary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
          Export Excel
        </a>
      </div>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel Rekap Data Penjualan">
      <table class="table bcr-rekap-table">
        <thead id="rekap-thead">
          <tr><th scope="col">Memuat...</th></tr>
        </thead>
        <tbody id="rekap-tbody">
          <tr><td class="bcr-empty">Memuat data rekap penjualan...</td></tr>
        </tbody>
        <tfoot id="rekap-tfoot"></tfoot>
      </table>
    </div>
    <div class="data-foot bcr-foot" id="rekap-pagination"></div>
  </section>
</div>
<?= $this->endSection() ?>
