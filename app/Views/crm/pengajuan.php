<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-head">
  <div class="bcr-page-title">
    <h1>Pengajuan &amp; Approval</h1>
    <p class="bcr-page-sub">Pantau proses pengajuan unit dan riwayat persetujuan berjenjang.</p>
  </div>
  <div class="bcr-toolbar-actions">
    <button type="button" class="btn btn--ghost" onclick="BCR.printSubmissionsList()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
      Cetak
    </button>
    <a id="sub-export-btn" class="btn btn--ghost" href="<?= base_url('api/submissions/export?scope=submissions') ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/></svg>
      Export Excel
    </a>
    <?php if (session('user_role') === 'Sales'): ?>
      <button type="button" class="btn btn--primary" onclick="BCR.openNewSubmission()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        Buat Pengajuan
      </button>
    <?php endif; ?>
  </div>
</div>

<div class="grid">
  <section class="col-12 card">
    <div class="bcr-card-toolbar">
      <div class="orders-toolbar">
        <div class="field bcr-search-field">
          <span class="ico-left" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
          <input type="search" id="sub-search" class="input" aria-label="Cari pengajuan" placeholder="Cari kode, unit, pembeli, sales..." oninput="BCR.onSubSearch()" />
        </div>
        <select class="select" id="sub-status-select" aria-label="Filter status" onchange="BCR.setSubFilter(this.value)">
          <option value="all">Semua status</option>
          <?php if (session('user_role') !== 'Sales' && session('user_role') !== 'Admin'): ?>
            <option value="mine">Menunggu saya</option>
          <?php endif; ?>
          <option value="Pending">Diproses</option>
          <option value="Revisi">Revisi / Kadaluarsa</option>
          <option value="Approved">Disetujui</option>
          <option value="Rejected">Ditolak</option>
        </select>
        <button type="button" id="sub-reset-btn" class="btn btn--ghost" onclick="BCR.resetSubFilter()" hidden>Reset</button>
      </div>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel pengajuan">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Kode &amp; Tanggal</th>
            <th scope="col">Unit</th>
            <th scope="col">Pembeli</th>
            <th scope="col">Sales</th>
            <th scope="col">Harga &amp; Skema</th>
            <th scope="col">Progres</th>
            <th scope="col">Status</th>
            <th scope="col" style="text-align:end">Aksi</th>
          </tr>
        </thead>
        <tbody id="sub-tbody">
          <tr><td colspan="8" class="bcr-empty">Memuat data...</td></tr>
        </tbody>
      </table>
    </div>
    <div class="data-foot bcr-foot" id="sub-pagination"></div>
  </section>
</div>
<?= $this->endSection() ?>
