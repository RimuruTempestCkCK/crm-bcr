<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<div class="bcr-page-head">
  <div class="bcr-page-title">
    <h1>Kelola Data User</h1>
    <p class="bcr-page-sub">Atur akun login, role akses, dan kata sandi pengguna.</p>
  </div>
  <div class="bcr-toolbar-actions">
    <button type="button" class="btn btn--primary" onclick="BCR.openUserForm()">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
      Tambah User
    </button>
  </div>
</div>

<div class="grid">
  <section class="col-12 card">
    <div class="bcr-card-toolbar">
      <div class="orders-toolbar">
        <div class="field bcr-search-field">
          <span class="ico-left" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
          <input type="search" id="user-search" class="input" aria-label="Cari user" placeholder="Cari nama atau username..." oninput="BCR.onUserSearch()" />
        </div>
        <select class="select" id="user-role-select" aria-label="Filter role" onchange="BCR.setUserFilter(this.value)">
          <option value="all">Semua role</option>
          <option value="Sales">Sales</option>
          <option value="Admin">Admin</option>
          <option value="SM">Sales Manager (SM)</option>
          <option value="GM">General Manager (GM)</option>
          <option value="DM">Direktur Marketing (DM)</option>
          <option value="COO">Chief Operating Officer (COO)</option>
          <option value="Direksi">Direksi</option>
          <option value="Finance">Finance</option>
        </select>
        <button type="button" id="user-reset-btn" class="btn btn--ghost" onclick="BCR.resetUserFilter()" hidden>Reset</button>
      </div>
    </div>

    <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel user">
      <table class="table">
        <thead>
          <tr>
            <th scope="col">Nama Lengkap</th>
            <th scope="col">Username</th>
            <th scope="col">Role</th>
            <th scope="col">Password</th>
            <th scope="col" style="text-align:end">Aksi</th>
          </tr>
        </thead>
        <tbody id="user-tbody">
          <tr><td colspan="5" class="bcr-empty">Memuat data...</td></tr>
        </tbody>
      </table>
    </div>
    <div class="data-foot bcr-foot" id="user-pagination"></div>
  </section>
</div>
<?= $this->endSection() ?>
