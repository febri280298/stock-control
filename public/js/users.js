// Kelola User (khusus admin): daftar, tambah, edit, reset password, aktif/nonaktif.
import { ref, computed } from 'vue';
import { formatDateTime } from './utils.js?v=42';

export function useUsers({ apiFetch, showToast, currentUser }) {
  const users = ref([]);
  const loadingUsers = ref(false);
  const userSearch = ref('');

  const ROLE_OPTIONS = [
    { value: 'admin', label: 'Admin' },
    { value: 'pcd', label: 'PCD' },
    { value: 'marketing', label: 'Marketing' },
    { value: 'user', label: 'User' },
  ];
  const roleLabel = (r) => (ROLE_OPTIONS.find(o => o.value === r) || { label: r || '-' }).label;
  const isSelf = (u) => u.id === currentUser.value?.id;

  const filteredUsers = computed(() => {
    const q = userSearch.value.trim().toLowerCase();
    if (!q) return users.value;
    return users.value.filter(u =>
      (u.name || '').toLowerCase().includes(q) ||
      (u.email || '').toLowerCase().includes(q) ||
      roleLabel(u.role).toLowerCase().includes(q)
    );
  });
  const activeUserCount = computed(() => users.value.filter(u => u.is_active).length);

  async function loadUsers() {
    loadingUsers.value = true;
    try { users.value = await apiFetch('/users'); }
    catch (err) { showToast('Gagal load user: ' + err.message, 'error'); }
    finally { loadingUsers.value = false; }
  }

  // ----- Tambah / edit -----
  const userModal = ref({ show: false, loading: false, id: null, form: { name: '', email: '', role: 'user', password: '' } });
  function openAddUser() {
    userModal.value = { show: true, loading: false, id: null, form: { name: '', email: '', role: 'user', password: '' } };
  }
  function openEditUser(u) {
    userModal.value = { show: true, loading: false, id: u.id, form: { name: u.name, email: u.email, role: u.role, password: '' } };
  }
  async function submitUser() {
    const m = userModal.value, f = m.form;
    if (!f.name.trim() || !f.email.trim()) { showToast('Username dan email wajib diisi!', 'error'); return; }
    if (!m.id && f.password.length < 6) { showToast('Password minimal 6 karakter!', 'error'); return; }
    m.loading = true;
    try {
      if (m.id) {
        await apiFetch('/users/' + m.id, { method: 'PUT', body: JSON.stringify({ name: f.name, email: f.email, role: f.role }) });
        showToast('User berhasil diupdate!');
      } else {
        await apiFetch('/users', { method: 'POST', body: JSON.stringify({ name: f.name, email: f.email, role: f.role, password: f.password }) });
        showToast('User berhasil ditambahkan!');
      }
      m.show = false;
      await loadUsers();
    } catch (err) { showToast(err.message, 'error'); }
    finally { m.loading = false; }
  }

  // ----- Reset password -----
  const resetModal = ref({ show: false, loading: false, user: null, password: '' });
  function openResetPassword(u) { resetModal.value = { show: true, loading: false, user: u, password: '' }; }
  async function submitResetPassword() {
    const m = resetModal.value;
    if (m.password.length < 6) { showToast('Password minimal 6 karakter!', 'error'); return; }
    m.loading = true;
    try {
      const res = await apiFetch('/users/' + m.user.id + '/reset-password', { method: 'POST', body: JSON.stringify({ password: m.password }) });
      showToast(res.message || 'Password berhasil direset!');
      m.show = false;
    } catch (err) { showToast(err.message, 'error'); }
    finally { m.loading = false; }
  }

  // ----- Aktif / nonaktif -----
  async function toggleUserActive(u) {
    const aksi = u.is_active ? 'nonaktifkan' : 'aktifkan';
    const info = u.is_active ? '\n\nUser ini langsung keluar dari semua sesi dan tidak bisa login. Riwayat transaksinya tetap aman.' : '';
    if (!confirm(`Yakin ${aksi} user ${u.name}?${info}`)) return;
    try {
      await apiFetch('/users/' + u.id + '/toggle-active', { method: 'POST' });
      showToast(`User ${u.name} di${aksi}.`);
      await loadUsers();
    } catch (err) { showToast(err.message, 'error'); }
  }

  return {
    users, loadingUsers, userSearch, ROLE_OPTIONS, roleLabel, isSelf, filteredUsers, activeUserCount,
    loadUsers, userModal, openAddUser, openEditUser, submitUser,
    resetModal, openResetPassword, submitResetPassword, toggleUserActive, formatDateTime,
  };
}
