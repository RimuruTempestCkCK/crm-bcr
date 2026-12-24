<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-title">
  <h1>Log Sistem</h1>
</div>

<div class="bcr-stat-strip" role="region" aria-label="Ringkasan log harian" style="margin-bottom:16px">
  <div class="bcr-stat-item">
    <span>Total Log</span>
    <strong id="log-cnt-total">0</strong>
  </div>
  <div class="bcr-stat-item">
    <span>Error</span>
    <strong id="log-cnt-error" style="color:#991b1b">0</strong>
  </div>
  <div class="bcr-stat-item">
    <span>Warning</span>
    <strong id="log-cnt-warning" style="color:#92400e">0</strong>
  </div>
  <div class="bcr-stat-item">
    <span>Info</span>
    <strong id="log-cnt-info" style="color:#113b31">0</strong>
  </div>
</div>

<div class="grid">
  <section class="col-12 card">
    <div class="bcr-log-toolbar">
      <div class="field bcr-search-field bcr-log-search">
        <span class="ico-left"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
        <input type="search" id="log-search" class="input" placeholder="Cari pesan, aksi, user..." oninput="BCR.onLogSearch()" />
      </div>
      <input type="date" class="input" id="log-date-select" value="<?= date('Y-m-d') ?>" aria-label="Pilih tanggal log" onchange="BCR.loadLogs()" />
      <select class="select" id="log-level-select" aria-label="Filter level" onchange="BCR.loadLogs()">
        <option value="ALL">Semua level</option>
        <option value="ERROR">Error</option>
        <option value="WARNING">Warning</option>
        <option value="INFO">Info</option>
        <option value="DEBUG">Debug</option>
      </select>
      <select class="select" id="log-cat-select" aria-label="Filter kategori" onchange="BCR.loadLogs()">
        <option value="ALL">Semua kategori</option>
        <option value="AUTH">Auth (Login/Logout)</option>
        <option value="USER">User</option>
        <option value="UNIT">Stok Unit</option>
        <option value="SUBMISSION">Pengajuan &amp; Approval</option>
        <option value="PROFILE">Profil / Password</option>
        <option value="DATABASE">Database</option>
        <option value="SYSTEM">System / Error</option>
      </select>
      <button type="button" class="btn btn--ghost" onclick="BCR.loadLogs()">Refresh</button>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel log sistem harian">
      <table class="table bcr-log-table">
        <thead>
          <tr>
            <th scope="col" style="white-space:nowrap">Waktu</th>
            <th scope="col">Level</th>
            <th scope="col">Kategori</th>
            <th scope="col">User</th>
            <th scope="col">Aktivitas / Pesan</th>
          </tr>
        </thead>
        <tbody id="log-tbody">
          <tr><td colspan="5" class="bcr-empty">Memuat log sistem...</td></tr>
        </tbody>
      </table>
    </div>
    <div class="data-foot bcr-foot" id="log-pagination"></div>
  </section>
</div>
<?= $this->endSection() ?>
