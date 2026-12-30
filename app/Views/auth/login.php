<!doctype html>
<html lang="id" data-theme="light">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;display=swap" />
    <title><?= esc($title ?? 'Masuk · Bumi Citra Regency') ?></title>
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
    <link href="<?= base_url('theme/auth-forms.css') ?>?v=<?= @filemtime(FCPATH . 'theme/auth-forms.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/base.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/base.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/layout.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/layout.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/components.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/components.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/pages.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/pages.css') ?: 1 ?>" rel="stylesheet" />
    <link href="<?= base_url('css/modules/overrides.css') ?>?v=<?= @filemtime(FCPATH . 'css/modules/overrides.css') ?: 1 ?>" rel="stylesheet" />
  </head>
  <body data-auth-page="signin">
    <div class="auth-shell">
      <aside class="auth-aside bcr-auth-aside-clean" aria-label="CRM">
        <div></div>
        <div class="bcr-auth-hero">
          <img
            src="<?= base_url('img/logo-bcr.png') ?>?v=<?= @filemtime(FCPATH . 'img/logo-bcr.png') ?: 1 ?>"
            alt="Logo Bumi Citra Regency"
            class="bcr-auth-logo-lg"
            width="1280"
            height="1280"
            fetchpriority="high"
          />
          <div class="bcr-auth-crm-title">CRM</div>
          <p class="bcr-auth-crm-sub">Customer Relationship Management</p>
        </div>
        <div class="auth-aside-footer">&copy; <?= date('Y') ?> Bumi Citra Regency</div>
      </aside>

      <main class="auth-main">
        <div class="auth-card">
          <h1>Masuk ke CRM</h1>
          <p class="sub">Masukkan username dan kata sandi Anda.</p>

          <?php if (session()->getFlashdata('error')): ?>
            <div class="alert danger" role="alert" style="margin-bottom:14px">
              <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></svg></span>
              <div class="body"><?= esc(session()->getFlashdata('error')) ?></div>
            </div>
          <?php endif; ?>

          <?php if (session()->getFlashdata('success')): ?>
            <div class="alert success" role="status" style="margin-bottom:14px">
              <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg></span>
              <div class="body"><?= esc(session()->getFlashdata('success')) ?></div>
            </div>
          <?php endif; ?>

          <?php if (session()->getFlashdata('errors')): ?>
            <div class="alert danger" role="alert" style="margin-bottom:14px">
              <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></svg></span>
              <div class="body">
                <?php foreach ((array) session()->getFlashdata('errors') as $err): ?>
                  <div><?= esc($err) ?></div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>

          <form action="<?= base_url('login') ?>" method="post" class="auth-form">
            <?= csrf_field() ?>
            <fieldset class="auth-fields">
              <div class="field">
                <label class="field-label" for="username">Username</label>
                <input
                  class="input"
                  type="text"
                  id="username"
                  name="username"
                  value="<?= esc(old('username') ?? '') ?>"
                  autocomplete="username"
                  autocapitalize="none"
                  spellcheck="false"
                  placeholder="Masukkan username"
                  maxlength="60"
                  required
                />
              </div>

              <div class="field">
                <label class="field-label" for="password">Kata Sandi</label>
                <div class="auth-password">
                  <input
                    class="input"
                    type="password"
                    id="password"
                    name="password"
                    autocomplete="current-password"
                    placeholder="Masukkan kata sandi"
                    maxlength="128"
                    required
                  />
                  <button
                    type="button"
                    class="auth-reveal bcr-eye-btn"
                    onclick="togglePassword(this)"
                    aria-label="Tampilkan kata sandi"
                    aria-controls="password"
                    title="Tampilkan kata sandi"
                  >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" width="18" height="18" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                  </button>
                </div>
              </div>

              <button class="btn btn--primary auth-submit" type="submit">
                <span>Masuk</span>
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14M13 5l7 7-7 7" /></svg>
              </button>
            </fieldset>
          </form>
        </div>
      </main>
    </div>

    <div id="toast" class="bcr-toast" role="status" aria-live="polite"></div>

    <script>
      var _eyeOpen = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" width="18" height="18" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
      var _eyeOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" width="18" height="18" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
      function togglePassword(btn) {
        var input = document.getElementById('password');
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.innerHTML = show ? _eyeOff : _eyeOpen;
        btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
        btn.setAttribute('title', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
      }

      (function () {
        var params = new URLSearchParams(window.location.search);
        var loggedOut = params.get('logged_out') === '1';
        var flashMsg = loggedOut
          ? 'Anda telah keluar dari sistem.'
          : <?= json_encode((string) (session()->getFlashdata('toast') ?? session()->getFlashdata('success') ?? session()->getFlashdata('error') ?? '')) ?>;
        var isErr = !loggedOut && <?= json_encode((bool) session()->getFlashdata('error') && !session()->getFlashdata('toast') && !session()->getFlashdata('success')) ?>;
        if (loggedOut && window.history && window.history.replaceState) {
          params.delete('logged_out');
          var cleanUrl = window.location.pathname + (params.toString() ? '?' + params.toString() : '') + window.location.hash;
          window.history.replaceState({}, '', cleanUrl);
        }
        if (!flashMsg) return;
        var el = document.getElementById('toast');
        if (!el) return;
        el.textContent = flashMsg;
        el.className = 'bcr-toast show' + (isErr ? ' err' : '');
        setTimeout(function () {
          el.className = 'bcr-toast';
        }, 3200);
      })();
    </script>
  </body>
</html>
