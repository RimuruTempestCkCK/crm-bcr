<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php $isAdminView = session('user_role') === 'Admin'; ?>
<div class="bcr-page-head">
  <div class="bcr-page-title">
    <h1><?= $isAdminView ? 'Rekap Komisi' : 'Pencairan Komisi Sales' ?></h1>
    <p class="bcr-page-sub" id="fin-komisi-sub"><?= $isAdminView ? 'Daftar komisi seluruh sales dan pengaturan persentase komisi.' : 'Proses pencairan komisi untuk pengajuan yang sudah disetujui Direksi.' ?></p>
  </div>
  <?php if ($isAdminView): ?>
    <div class="bcr-toolbar-actions">
      <button type="button" class="btn btn--primary" id="rekap-commission-btn" onclick="BCR.openCommissionModal()">
        Atur Komisi (<span id="rekap-commission-label">1,5%</span>)
      </button>
    </div>
  <?php endif; ?>
</div>

<div class="grid bcr-dash-grid">
  <section class="bcr-stat-strip col-12" id="fin-komisi-kpis" aria-label="Ringkasan pencairan komisi">
    <div class="bcr-stat-item is-primary"><span>Menunggu Pencairan</span><strong>-</strong></div>
    <div class="bcr-stat-item"><span>Sudah Dicairkan</span><strong>-</strong></div>
    <div class="bcr-stat-item"><span>Unit Belum Cair</span><strong>-</strong></div>
    <div class="bcr-stat-item"><span>Unit Sudah Cair</span><strong>-</strong></div>
  </section>

  <section class="col-12 card">
    <div class="bcr-card-toolbar">
      <div class="orders-toolbar">
        <div class="field bcr-search-field">
          <span class="ico-left" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
          <input type="search" id="fin-komisi-search" class="input" aria-label="Cari pencairan komisi" placeholder="Cari kode, unit, sales, pembeli..." oninput="BCR.onFinKomisiSearch()" />
        </div>
        <select class="select" id="fin-komisi-status" aria-label="Filter status pencairan" onchange="BCR.setFinKomisiStatus(this.value)">
          <option value="all">Semua status</option>
          <option value="unpaid">Menunggu pencairan</option>
          <option value="paid">Sudah dicairkan</option>
        </select>
        <button type="button" class="btn btn--ghost" onclick="BCR.resetFinKomisiFilter()">Reset</button>
      </div>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel komisi sales">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Kode &amp; Tanggal</th>
            <th scope="col">Sales</th>
            <th scope="col">Unit &amp; Pembeli</th>
            <th scope="col">Skema</th>
            <th scope="col" style="text-align:end">Harga</th>
            <th scope="col" style="text-align:end" id="fin-komisi-th">Komisi</th>
            <th scope="col">Status Cair</th>
            <th scope="col" style="text-align:end"><?= $isAdminView ? 'Keterangan' : 'Aksi' ?></th>
          </tr>
        </thead>
        <tbody id="fin-komisi-tbody">
          <tr><td colspan="8" class="bcr-empty">Memuat data komisi...</td></tr>
        </tbody>
        <tfoot id="fin-komisi-tfoot"></tfoot>
      </table>
    </div>
    <div class="data-foot bcr-foot" id="fin-komisi-pagination"></div>
  </section>
</div>
<?= $this->endSection() ?>
