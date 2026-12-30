/* Admin user management CRUD and password reveal */
import {
  cfg,
  PAGE_SIZE,
  state,
  esc,
  toast,
  api,
  openModal,
  closeModal,
  EYE_OPEN_SVG,
  EYE_OFF_SVG,
  paginate,
  renderPagination,
  toggleResetBtn,
} from './core.js';

  // ------------------------------------------------------------------
  // KELOLA DATA USER (ADMIN)
  // ------------------------------------------------------------------
  async function loadUsers() {
    try {
      const data = await api('/api/users');
      state.users = data.users || [];
      renderUsers();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function onUserSearch() {
    state.userPage = 1;
    renderUsers();
  }

  function setUserFilter(filter) {
    state.userFilter = filter;
    state.userPage = 1;
    renderUsers();
  }

  function setUserPage(p) {
    state.userPage = p;
    renderUsers();
  }

  function resetUserFilter() {
    state.userFilter = 'all';
    state.userPage = 1;
    const sel = document.getElementById('user-role-select');
    const q = document.getElementById('user-search');
    if (sel) sel.value = 'all';
    if (q) q.value = '';
    renderUsers();
  }

  function renderUsers() {
    const tbody = document.getElementById('user-tbody');
    if (!tbody) return;
    const q = (document.getElementById('user-search')?.value || '').trim().toLowerCase();
    const isFiltered = q !== '' || state.userFilter !== 'all';
    toggleResetBtn('user-reset-btn', isFiltered);
    const list = state.users.filter((u) => {
      if (state.userFilter !== 'all' && u.role !== state.userFilter) return false;
      if (q) {
        const hay = `${u.name} ${u.username} ${u.role} ${u.role_label}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });

    const pg = paginate(list, state.userPage, PAGE_SIZE);
    state.userPage = pg.page;
    renderPagination('user-pagination', pg, 'setUserPage');

    if (pg.rows.length === 0) {
      tbody.innerHTML = `<tr><td colspan="5" class="bcr-empty">${isFiltered ? 'Tidak ada user yang cocok dengan pencarian atau filter role. Klik Reset untuk melihat semua user.' : 'Belum ada data user.'}</td></tr>`;
      return;
    }

    tbody.innerHTML = pg.rows
      .map((u) => {
        const shown = state.revealedPw[u.id];
        const isSelf = Number(u.id) === Number(cfg.user.id);
        return `
          <tr>
            <td class="cell-name">${esc(u.name)}</td>
            <td><span class="bcr-mono">${esc(u.username)}</span></td>
            <td>${esc(u.role_label)}</td>
            <td>
              <div class="bcr-pw-cell">
                ${
                  u.has_password
                    ? `<span class="bcr-mono">${shown ? esc(shown) : '••••••••'}</span>
                       <button type="button" class="bcr-eye-btn" onclick="BCR.toggleRevealUserPw(${u.id})" aria-label="${shown ? 'Sembunyikan password' : 'Lihat password'}" title="${shown ? 'Sembunyikan password' : 'Lihat password'}">${shown ? EYE_OFF_SVG : EYE_OPEN_SVG}</button>`
                    : `<span style="font-size:12px;color:var(--t-muted)">Belum tersimpan</span>
                       <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.openUserForm(${u.id})">Atur</button>`
                }
              </div>
            </td>
            <td style="text-align:end">
              <div class="bcr-row-actions">
                <button type="button" class="btn btn--ghost btn--sm" onclick="BCR.openUserForm(${u.id})">Edit</button>
                ${
                  isSelf
                    ? ''
                    : `<button type="button" class="btn btn--soft-danger btn--sm" onclick="BCR.deleteUser(${u.id})">Hapus</button>`
                }
              </div>
            </td>
          </tr>`;
      })
      .join('');
  }

  async function toggleRevealUserPw(id) {
    if (state.revealedPw[id]) {
      delete state.revealedPw[id];
      renderUsers();
      return;
    }
    try {
      const data = await api(`/api/users/${id}/password`);
      state.revealedPw[id] = data.password;
      renderUsers();
    } catch (e) {
      toast(e.message, true);
    }
  }

  function openUserForm(id = null) {
    const u = id ? state.users.find((x) => Number(x.id) === Number(id)) : null;
    const isSelf = u && Number(u.id) === Number(cfg.user.id);
    openModal(
      u ? `Edit User @${u.username}` : 'Tambah User',
      `
      <form id="user-form" onsubmit="BCR.submitUserForm(event, ${u ? u.id : 'null'})">
        <div class="bcr-req-note">* Wajib diisi</div>
        <div class="form-grid">
          <div class="field span-2">
            <label class="field-label" for="usr_name">Nama Lengkap<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="usr_name" name="name" class="input" value="${esc(u?.name || '')}" placeholder="Nama lengkap" required />
          </div>
          <div class="field">
            <label class="field-label" for="usr_username">Username<span class="bcr-req" aria-hidden="true">*</span></label>
            <input id="usr_username" name="username" class="input" value="${esc(u?.username || '')}" placeholder="huruf kecil tanpa spasi" autocapitalize="none" required />
          </div>
          <div class="field">
            <label class="field-label" for="usr_role">Role<span class="bcr-req" aria-hidden="true">*</span></label>
            <select id="usr_role" name="role" class="select" ${isSelf ? 'disabled' : ''}>
              <option value="Sales" ${u?.role === 'Sales' ? 'selected' : ''}>Sales</option>
              <option value="Admin" ${u?.role === 'Admin' ? 'selected' : ''}>Admin</option>
              <option value="SM" ${u?.role === 'SM' ? 'selected' : ''}>Sales Manager (SM)</option>
              <option value="GM" ${u?.role === 'GM' ? 'selected' : ''}>General Manager (GM)</option>
              <option value="DM" ${u?.role === 'DM' ? 'selected' : ''}>Direktur Marketing (DM)</option>
              <option value="COO" ${u?.role === 'COO' ? 'selected' : ''}>Chief Operating Officer (COO)</option>
              <option value="Direksi" ${u?.role === 'Direksi' ? 'selected' : ''}>Direksi</option>
              <option value="Finance" ${u?.role === 'Finance' ? 'selected' : ''}>Finance</option>
            </select>
          </div>
          <div class="field">
            <label class="field-label" for="usr_password">${u ? 'Password Baru (opsional)' : 'Password<span class="bcr-req" aria-hidden="true">*</span>'}</label>
            <div class="bcr-pw-wrap">
              <input id="usr_password" name="password" class="input" type="password" placeholder="${u ? 'Kosongkan jika tetap' : 'Minimal 4 karakter'}" ${u ? '' : 'required minlength="4"'} />
              <button type="button" class="bcr-eye-btn bcr-pw-btn" onclick="BCR.toggleFieldPw('usr_password', this)" aria-label="Tampilkan password" title="Tampilkan password">${EYE_OPEN_SVG}</button>
            </div>
          </div>
          <div class="field">
            <label class="field-label" for="usr_active">Status</label>
            <select id="usr_active" name="is_active" class="select" ${isSelf ? 'disabled' : ''}>
              <option value="1" ${(u?.is_active ?? 1) === 1 ? 'selected' : ''}>Aktif</option>
              <option value="0" ${u?.is_active === 0 ? 'selected' : ''}>Nonaktif</option>
            </select>
          </div>
        </div>
      </form>`,
      `
      <button type="button" class="btn btn--ghost" onclick="BCR.closeModal()">Batal</button>
      <button type="submit" form="user-form" class="btn btn--primary">${u ? 'Simpan' : 'Tambah'}</button>`
    );
  }

  async function submitUserForm(e, id) {
    e.preventDefault();
    const f = e.target;
    const payload = {
      name: f.name.value.trim(),
      username: f.username.value.trim().toLowerCase(),
      role: f.role.value,
      is_active: Number(f.is_active.value),
    };
    const pw = f.password.value;
    if (pw !== '' || !id) payload.password = pw;
    try {
      const data = await api(id ? `/api/users/${id}` : '/api/users', {
        method: id ? 'PUT' : 'POST',
        body: JSON.stringify(payload),
      });
      if (id && pw !== '') delete state.revealedPw[id];
      closeModal();
      toast(data.message || 'Data user berhasil disimpan.');
      loadUsers();
    } catch (err) {
      toast(err.message, true);
    }
  }

  async function deleteUser(id, username) {
    const user = state.users.find((x) => Number(x.id) === Number(id));
    const label = username || user?.username || `#${id}`;
    if (!confirm(`Hapus user @${label}?`)) return;
    try {
      const data = await api(`/api/users/${id}`, { method: 'DELETE' });
      delete state.revealedPw[id];
      toast(data.message || 'User berhasil dihapus.');
      loadUsers();
    } catch (err) {
      toast(err.message, true);
    }
  }

export {
  loadUsers,
  onUserSearch,
  setUserFilter,
  setUserPage,
  resetUserFilter,
  renderUsers,
  toggleRevealUserPw,
  openUserForm,
  submitUserForm,
  deleteUser,
};
