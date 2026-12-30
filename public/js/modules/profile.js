/* Self-service password change */
import { esc, toast, api } from './core.js';

  // ------------------------------------------------------------------
  // GANTI PASSWORD
  // ------------------------------------------------------------------
  async function submitChangePassword(e) {
    e.preventDefault();
    const f = e.target;
    const msgBox = document.getElementById('change-pass-msg');
    const btn = document.getElementById('change-pass-btn');
    msgBox.style.display = 'none';
    btn.disabled = true;

    try {
      const data = await api('/api/profile/password', {
        method: 'POST',
        body: JSON.stringify({
          current_password: f.current_password.value,
          new_password: f.new_password.value,
          confirm_password: f.confirm_password.value,
        }),
      });
      f.reset();
      msgBox.className = 'alert success';
      msgBox.setAttribute('role', 'status');
      msgBox.innerHTML = `<span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg></span><div class="body">${esc(data.message || 'Password berhasil diperbarui.')}</div>`;
      msgBox.style.display = 'flex';
      toast('Password berhasil diperbarui.');
    } catch (err) {
      msgBox.className = 'alert danger';
      msgBox.setAttribute('role', 'alert');
      msgBox.innerHTML = `<span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v5M12 16h.01"/></svg></span><div class="body">${esc(err.message)}</div>`;
      msgBox.style.display = 'flex';
    } finally {
      btn.disabled = false;
    }
  }

export { submitChangePassword };
