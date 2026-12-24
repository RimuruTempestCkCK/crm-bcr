<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-title">
  <h1>Rekap Data Penjualan</h1>
</div>

<div class="bcr-stat-strip" role="region" aria-label="Ringkasan penjualan" style="margin-bottom:16px">
  <div class="bcr-stat-item">
    <span>Total Kontrak</span>
    <strong id="rk-cnt-total">0</strong>
  </div>
  <div class="bcr-stat-item">
    <span>Total Nilai Jual</span>
    <strong id="rk-sum-price" style="font-size:1.15rem">Rp 0</strong>
  </div>
  <div class="bcr-stat-item">
    <span>Total Terbayar</span>
    <strong id="rk-sum-paid" style="color:#113b31;font-size:1.15rem">Rp 0</strong>
  </div>
  <div class="bcr-stat-item">
    <span>Sisa Piutang</span>
    <strong id="rk-sum-rem" style="color:#92400e;font-size:1.15rem">Rp 0</strong>
  </div>
</div>

<div class="grid">
  <section class="col-12 card">
    <div class="bcr-rekap-head">
      <div class="bcr-tabs" role="tablist" aria-label="Mode tampilan rekap">
        <button type="button" class="bcr-tab is-active" id="rk-tab-summary" onclick="BCR.setRekapMode('summary')">Ringkasan</button>
        <button type="button" class="bcr-tab" id="rk-tab-matrix" onclick="BCR.setRekapMode('matrix')">Cash In Bulanan</button>
      </div>
      <div class="bcr-toolbar-actions">
        <a id="rekap-export-btn" href="<?= base_url('api/submissions/export?year=all') ?>" class="btn btn--primary">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
          Export Excel
        </a>
      </div>
    </div>

    <div class="bcr-card-toolbar" style="border-top:1px solid var(--border-soft)">
      <div class="orders-toolbar">
        <div class="field bcr-search-field">
          <span class="ico-left"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
          <input type="search" id="rekap-search" class="input" placeholder="Cari unit, pembeli, sales, cara bayar..." oninput="BCR.onRekapSearch()" />
        </div>
        <select class="select" id="rekap-status-select" aria-label="Filter status" onchange="BCR.setRekapStatus(this.value)">
          <option value="all">Semua status</option>
          <option value="Lunas">Lunas</option>
          <option value="Approved">Berjalan</option>
          <option value="Pending">Diproses</option>
        </select>
        <select class="select" id="rekap-year-select" aria-label="Pilih tahun" onchange="BCR.loadRekap()">
          <?php for ($y = 2026; $y <= 2036; $y++): ?>
            <option value="<?= $y ?>" <?= $y === 2026 ? 'selected' : '' ?>>Tahun <?= $y ?></option>
          <?php endfor; ?>
        </select>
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
