<!doctype html>
<html lang="id">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <meta name="theme-color" content="#103d35" />
    <title><?= esc($title ?? 'BCR | CRM & Penjualan') ?></title>
    <link rel="icon" type="image/png" href="<?= base_url('img/favicon.png') ?>?v=<?= @filemtime(FCPATH . 'img/favicon.png') ?: 1 ?>" />
    <link rel="apple-touch-icon" href="<?= base_url('img/favicon.png') ?>?v=<?= @filemtime(FCPATH . 'img/favicon.png') ?: 1 ?>" />
    <?php foreach (['css/base-layout.css', 'css/components.css', 'css/modals-alerts.css', 'css/responsive-print.css'] as $cssFile): ?>
      <link rel="stylesheet" href="<?= base_url($cssFile) ?>?v=<?= @filemtime(FCPATH . $cssFile) ?: 1 ?>" />
    <?php endforeach; ?>
  </head>
  <body data-page="<?= (int) ($pageId ?? 0) ?>">
    <script>
      try {
        if (window.innerWidth > 1120 && localStorage.getItem('bcr-sidebar-collapsed') === '1') {
          document.body.classList.add('collapsed');
        }
      } catch (e) {}
    </script>
    <div id="veil" onclick="menu(false)"></div>
    <aside id="nav"></aside>
    <div class="shell">
      <header id="topbar"></header>
      <main id="app">
        <?= $this->renderSection('content') ?>
      </main>
      <footer id="foot"></footer>
    </div>
    <dialog id="modal"></dialog>
    <div id="toast" role="status"></div>
    <?php
      $uiRole = match (strtolower(trim((string) (session('user_role') ?? '')))) {
          'superadmin' => 'Superadmin',
          'admin'      => 'Admin',
          'manager'    => 'Manager',
          'approver'   => 'Approver',
          'sales'      => 'Sales',
          default      => '',
      };
      $uiStage = session('user_approver_stage') !== null ? (int) session('user_approver_stage') : null;
      $canEditSettings = $uiRole === 'Superadmin' || ($uiRole === 'Approver' && $uiStage === 3);
    ?>
    <script>
      window.BCR_CONFIG = {
        baseUrl: <?= json_encode(rtrim(base_url(), '/')) ?>,
        logoutUrl: <?= json_encode(base_url('logout')) ?>,
        csrfHeader: <?= json_encode(csrf_header()) ?>,
        csrfHash: <?= json_encode(csrf_hash()) ?>,
        flashError: <?= json_encode(session()->getFlashdata('error')) ?>,
        user: {
          id: <?= json_encode((int) (session('user_id') ?? 0)) ?>,
          name: <?= json_encode(session('user_name') ?? '') ?>,
          role: <?= json_encode($uiRole) ?>,
          approverStage: <?= json_encode($uiStage) ?>,
          managerId: <?= json_encode(session('user_manager_id') !== null ? (int) session('user_manager_id') : null) ?>,
          teamLabel: <?= json_encode(session('user_team_label') ?? '') ?>,
          isSuperadmin: <?= json_encode($uiRole === 'Superadmin') ?>,
          isAdmin: <?= json_encode($uiRole === 'Admin') ?>,
          isManager: <?= json_encode($uiRole === 'Manager') ?>,
          isApprover: <?= json_encode($uiRole === 'Approver') ?>,
          isSales: <?= json_encode($uiRole === 'Sales') ?>,
          canEditSettings: <?= json_encode($canEditSettings) ?>
        }
      };
    </script>
    <?php foreach (['js/core.js', 'js/ui.js', 'js/dashboard.js', 'js/leads.js', 'js/appointments.js', 'js/units.js', 'js/bookings.js', 'js/marketing.js', 'js/reports.js', 'js/team-users.js', 'js/settings.js', 'app.js'] as $jsFile): ?>
      <script src="<?= base_url($jsFile) ?>?v=<?= @filemtime(FCPATH . $jsFile) ?: 1 ?>"></script>
    <?php endforeach; ?>
  </body>
</html>
