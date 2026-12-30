<?php
  use App\Libraries\Workflow;

  $uRole     = Workflow::normalizeRole((string) (session('user_role') ?? ''));
  $uName     = (string) (session('user_name') ?? '');
  $uUsername = (string) (session('user_username') ?? '');
  $uLabel    = Workflow::roleLabel($uRole);
  $active    = (string) ($active ?? 'dashboard');
  $isAdmin    = $uRole === Workflow::ROLE_ADMIN;
  $isSales    = $uRole === Workflow::ROLE_SALES;
  $isFinance  = $uRole === Workflow::ROLE_FINANCE;
  $isAndre    = strtolower(trim($uUsername)) === 'andre';
  $myStage    = Workflow::stageForRole($uRole);
  $rolePrefix = strtolower($uRole ?: 'sales');

  $pageCrumb = match ($active) {
      'dashboard'       => 'Dashboard',
      'pengajuan'       => 'Pengajuan & Approval',
      'stok-unit'       => 'Stok Rumah',
      'komisi'          => $isAdmin ? 'Rekap Komisi' : ($isFinance ? 'Pencairan Komisi' : 'Komisi Saya'),
      'komisi-sop'      => 'Komponen Komisi (SOP)',
      'rekap-penjualan' => 'Rekap Penjualan',
      'users'           => 'Kelola User',
      'logs'            => 'Log Sistem',
      'ganti-password'  => 'Ganti Password',
      default           => 'Dashboard',
  };
?>
<!doctype html>
<html lang="id" data-theme="light">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;display=swap" />
    <title><?= esc($title ?? 'Bumi Citra Regency') ?></title>
    <link rel="icon" type="image/png" href="<?= base_url('img/favicon.png') ?>?v=<?= @filemtime(FCPATH . 'img/favicon.png') ?: 1 ?>" />
    <script>
      (function () {
        var mode = 'light';
        try {
          var saved = localStorage.getItem('dash26-theme');
          if (saved === 'dark' || saved === 'light') mode = saved;
        } catch (e) {}
        document.documentElement.dataset.theme = mode;
        document.documentElement.dataset.font = 'inter';
        document.documentElement.dataset.sidebar = 'classic';
        document.documentElement.dataset.density = 'regular';
      })();
    </script>
    <link href="<?= base_url('theme/style.css') ?>?v=<?= @filemtime(FCPATH . 'theme/style.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('theme/basic-table.css') ?>?v=<?= @filemtime(FCPATH . 'theme/basic-table.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('theme/profile-form.css') ?>?v=<?= @filemtime(FCPATH . 'theme/profile-form.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/base.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/base.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/layout.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/layout.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/components.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/components.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/pages.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/pages.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/overrides.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/overrides.css') ?: 1 ?>" rel="stylesheet" />
  </head>
  <body data-active="<?= esc($active) ?>">
    <script>
      try {
        if (window.innerWidth > 1024 && localStorage.getItem('bcr-sidebar-collapsed') === '1') {
          document.body.classList.add('has-sidebar-collapsed');
        }
      } catch (e) {}
    </script>

    <div class="bcr-scrim" id="veil" onclick="BCR.menu(false)"></div>

    <div class="shell">
      <aside class="d-sidebar" id="sidebar" aria-label="Navigasi utama">
        <div class="brand bcr-brand-clean">
          <div class="brand-text">
            <div class="brand-name">Bumi Citra Regency</div>
          </div>
          <button type="button" class="hamburger" onclick="BCR.menu(false)" aria-label="Tutup navigasi">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6" /></svg>
          </button>
        </div>

        <nav class="nav-section" aria-label="Operasional">
          <div class="nav-label">Operasional</div>
          <a href="<?= base_url($rolePrefix . '/dashboard') ?>" title="Dashboard" class="nav-link<?= $active === 'dashboard' ? ' is-active' : '' ?>"<?= $active === 'dashboard' ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
            <span>Dashboard</span>
          </a>
          <?php if (! $isFinance): ?>
          <a href="<?= base_url($rolePrefix . '/pengajuan') ?>" title="Pengajuan & Approval" class="nav-link<?= $active === 'pengajuan' ? ' is-active' : '' ?>"<?= $active === 'pengajuan' ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
            <span>Pengajuan &amp; Approval</span>
          </a>
          <a href="<?= base_url($rolePrefix . '/stok-unit') ?>" title="Stok Rumah" class="nav-link<?= $active === 'stok-unit' ? ' is-active' : '' ?>"<?= $active === 'stok-unit' ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 9.5 12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z"/></svg>
            <span>Stok Rumah</span>
          </a>
          <?php endif; ?>
          <?php if ($isSales || $isFinance): ?>
            <a href="<?= base_url($rolePrefix . '/komisi') ?>" title="<?= $isFinance ? 'Pencairan Komisi' : 'Komisi Saya' ?>" class="nav-link<?= $active === 'komisi' ? ' is-active' : '' ?>"<?= $active === 'komisi' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
              <span><?= $isFinance ? 'Pencairan Komisi' : 'Komisi Saya' ?></span>
            </a>
          <?php endif; ?>
        </nav>

        <?php if (! $isSales || $isAndre): ?>
        <nav class="nav-section" aria-label="Manajemen">
          <div class="nav-label">Manajemen</div>
          <?php if (! $isSales): ?>
            <a href="<?= base_url($rolePrefix . '/rekap-penjualan') ?>" title="Rekap Penjualan" class="nav-link<?= $active === 'rekap-penjualan' ? ' is-active' : '' ?>"<?= $active === 'rekap-penjualan' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/></svg>
              <span>Rekap Penjualan</span>
            </a>
          <?php endif; ?>
          <?php if ($isAdmin): ?>
            <a href="<?= base_url('admin/komisi') ?>" title="Rekap Komisi" class="nav-link<?= $active === 'komisi' ? ' is-active' : '' ?>"<?= $active === 'komisi' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
              <span>Rekap Komisi</span>
            </a>
            <a href="<?= base_url('admin/komisi/sop') ?>" title="Komponen Komisi" class="nav-link<?= $active === 'komisi-sop' ? ' is-active' : '' ?>"<?= $active === 'komisi-sop' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h10M4 12h16M4 17h12"/><circle cx="17" cy="7" r="2"/><circle cx="19" cy="17" r="2"/></svg>
              <span>Komponen Komisi</span>
            </a>
            <a href="<?= base_url('admin/users') ?>" title="Kelola User" class="nav-link<?= $active === 'users' ? ' is-active' : '' ?>"<?= $active === 'users' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
              <span>Kelola User</span>
            </a>
          <?php endif; ?>
          <?php if ($isAndre): ?>
            <a href="<?= base_url($rolePrefix . '/logs') ?>" title="Log Sistem" class="nav-link<?= $active === 'logs' ? ' is-active' : '' ?>"<?= $active === 'logs' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h10"/><circle cx="19" cy="18" r="2"/></svg>
              <span>Log Sistem</span>
            </a>
          <?php endif; ?>
        </nav>
        <?php endif; ?>

        <nav class="nav-section" aria-label="Akun">
          <div class="nav-label">Akun</div>
          <a href="<?= base_url($rolePrefix . '/ganti-password') ?>" title="Ganti Password" class="nav-link<?= $active === 'ganti-password' ? ' is-active' : '' ?>"<?= $active === 'ganti-password' ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            <span>Ganti Password</span>
          </a>
        </nav>

        <?php if ($uName !== ''): ?>
          <div class="bcr-sidebar-user" aria-label="Pengguna aktif">
            <div class="bcr-sidebar-avatar" aria-hidden="true"><?= esc(strtoupper(substr($uName, 0, 1))) ?></div>
            <div class="bcr-sidebar-user-meta">
              <div class="bcr-sidebar-user-name"><?= esc($uName) ?></div>
              <div class="bcr-sidebar-user-role"><?= esc($uLabel) ?></div>
            </div>
          </div>
        <?php endif; ?>
      </aside>

      <div class="main">
        <header class="d-topbar">
          <div class="crumbs">
            <button type="button" class="hamburger" id="bcr-menu-btn" onclick="BCR.menu(true)" aria-label="Buka navigasi" aria-controls="sidebar" aria-expanded="false">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <button type="button" class="icon-btn bcr-collapse-btn" id="bcr-collapse-btn" onclick="BCR.toggleSidebar()" aria-label="Hide atau tampilkan sidebar" aria-controls="sidebar" aria-expanded="true" title="Hide / tampilkan sidebar">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="9" y1="4" x2="9" y2="20"/></svg>
            </button>
            <span class="current"><?= esc($pageCrumb) ?></span>
          </div>

          <div class="topbar-actions">
            <button type="button" class="icon-btn" onclick="BCR.toggleTheme()" aria-label="Ganti tema terang/gelap" title="Ganti tema">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            </button>
            <a href="<?= base_url('logout') ?>" class="icon-btn bcr-logout-btn" title="Keluar" aria-label="Keluar">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                <polyline points="16 17 21 12 16 7"/>
                <line x1="21" y1="12" x2="9" y2="12"/>
              </svg>
            </a>
          </div>
        </header>

        <main class="content">
          <?php if (session()->getFlashdata('error')): ?>
            <div class="alert danger" role="alert" style="margin-bottom:16px">
              <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></svg></span>
              <div class="body"><?= esc(session()->getFlashdata('error')) ?></div>
            </div>
          <?php endif; ?>
          <?php if (session()->getFlashdata('success')): ?>
            <div class="alert success" role="status" style="margin-bottom:16px">
              <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg></span>
              <div class="body"><?= esc(session()->getFlashdata('success')) ?></div>
            </div>
          <?php endif; ?>

          <?= $this->renderSection('content') ?>
        </main>

        <footer class="d-footer">
          <div>&copy; <?= date('Y') ?> Bumi Citra Regency</div>
        </footer>
      </div>
    </div>

    <dialog id="modal" class="bcr-dialog"></dialog>
    <div id="toast" class="bcr-toast" role="status" aria-live="polite"></div>

    <script>
      window.BCR_CONFIG = {
        baseUrl: <?= json_encode(rtrim(base_url(), '/')) ?>,
        csrfHeader: <?= json_encode(csrf_header()) ?>,
        csrfHash: <?= json_encode(csrf_hash()) ?>,
        activePage: <?= json_encode($active) ?>,
        flashToast: <?= json_encode((string) (session()->getFlashdata('toast') ?? '')) ?>,
        user: {
          id: <?= json_encode((int) (session('user_id') ?? 0)) ?>,
          name: <?= json_encode($uName) ?>,
          username: <?= json_encode($uUsername) ?>,
          role: <?= json_encode($uRole) ?>,
          roleLabel: <?= json_encode($uLabel) ?>,
          isAdmin: <?= json_encode($isAdmin) ?>,
          isSales: <?= json_encode($isSales) ?>,
          approvalStage: <?= json_encode($myStage) ?>
        }
      };
    </script>
    <script type="module" src="<?= base_url('js/bcr-app.js') ?>?v=<?= @filemtime(FCPATH . 'js/bcr-app.js') ?: 1 ?>"></script>
  </body>
</html>
