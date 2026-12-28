<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-head">
  <div class="bcr-page-title">
    <h1>Rekap Data Penjualan</h1>
    <p class="bcr-page-sub">Jadwal pembayaran, cash in bulanan, dan export laporan penjualan.</p>
  </div>
  <div class="bcr-toolbar-actions">
    <div class="bcr-tabs" role="tablist" aria-label="Mode tampilan rekap">
      <button type="button" class="bcr-tab is-active" id="rk-tab-summary" role="tab" aria-selected="true" onclick="BCR.setRekapMode('summary')">Ringkasan</button>
      <button type="button" class="bcr-tab" id="rk-tab-matrix" role="tab" aria-selected="false" onclick="BCR.setRekapMode('matrix')">Cash In Bulanan</button>
    </div>
    <?php if (session('user_role') === 'Admin'): ?>
      <button type="button" class="btn btn--ghost" id="rekap-commission-btn" onclick="BCR.openCommissionModal()">
        Komisi <span id="rekap-commission-label">1,5%</span>
      </button>
    <?php endif; ?>
    <button type="button" class="btn btn--ghost" onclick="BCR.printRekap()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
      Cetak
    </button>
    <a id="rekap-export-btn" href="<?= base_url('api/submissions/export?scope=rekap&year=2026&mode=summary') ?>" class="btn btn--ghost">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/></svg>
      Export Excel
    </a>
  </div>
</div>

<div class="grid">
  <section class="col-12 card">
    <div class="bcr-card-toolbar">
      <div class="orders-toolbar bcr-rekap-toolbar">
        <div class="field bcr-search-field">
          <span class="ico-left" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
          <input type="search" id="rekap-search" class="input" aria-label="Cari rekap penjualan" placeholder="Cari unit, pembeli, sales, cara bayar..." oninput="BCR.onRekapSearch()" />
        </div>
        <select class="select" id="rekap-status-select" aria-label="Filter status" onchange="BCR.setRekapStatus(this.value)">
          <option value="all">Semua status</option>
          <option value="Lunas">Lunas</option>
          <option value="Approved">Berjalan</option>
          <option value="Pending">Diproses</option>
          <option value="Revisi">Revisi (Direksi)</option>
          <option value="Rejected">Ditolak</option>
        </select>
        <select class="select" id="rekap-year-select" aria-label="Pilih tahun" onchange="BCR.loadRekap()">
          <option value="all">Semua tahun</option>
          <?php for ($y = 2026; $y <= 2036; $y++): ?>
            <option value="<?= $y ?>" <?= $y === 2026 ? 'selected' : '' ?>>Tahun <?= $y ?></option>
          <?php endfor; ?>
        </select>
        <button type="button" class="btn btn--ghost" onclick="BCR.resetRekapFilter()">Reset</button>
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
