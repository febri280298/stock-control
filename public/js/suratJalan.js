// Dipecah dari main.js (Tahap 3). Isi fungsi tidak diubah, hanya dipindah.
import { computed, ref } from 'vue';
import { API_URL } from './config.js?v=42';

export function useSuratJalan({ apiFetch, canApproveQc, isAdmin, isPcd, loadPOList, pendingQcCount, poList, selectedIds, showToast, sjModal, sjPreview, token }) {
  const sjHistory = ref([]);
  const sjHistorySearch = ref('');
  // Badge notif History Surat Jalan: jumlah SJ yang belum ditandai kembali (cuma admin/pcd yang bisa lihat daftar SJ).
  // Badge notif di menu History: transaksi Masuk yang nunggu Check QC. Cuma tampil buat role yang bisa approve QC.
  const qcBadgeCount = computed(() => canApproveQc.value ? pendingQcCount.value : 0);
  const sjBelumKembaliCount = computed(() => (isAdmin.value || isPcd.value) ? sjHistory.value.filter(sj => !sj.returned_at).length : 0);
  const filteredSJHistory = computed(() => {
    const q = sjHistorySearch.value.trim().toLowerCase();
    if (!q) return sjHistory.value;
    return sjHistory.value.filter(sj =>
      (sj.no_surat_jalan || '').toLowerCase().includes(q) ||
      (sj.no_po || '').toLowerCase().includes(q)
    );
  });
  const loadingSJHistory = ref(false);
  async function loadSJHistory() {
    loadingSJHistory.value = true;
    try { sjHistory.value = await apiFetch('/surat-jalan'); }
    catch (err) { showToast('Gagal load history surat jalan: ' + err.message, 'error'); }
    finally { loadingSJHistory.value = false; }
  }
  async function downloadSJAgain(id) {
    try {
      const res = await fetch(API_URL + '/surat-jalan/' + id + '/download', {
        headers: { 'Authorization': 'Bearer ' + token.value }
      });
      if (!res.ok) { const e = await res.json().catch(() => ({})); throw new Error(e.message || 'Gagal download PDF'); }
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = 'surat-jalan-' + id + '.pdf'; a.click();
      URL.revokeObjectURL(url);
    } catch (err) { showToast(err.message, 'error'); }
  }

  // Cetak Tag Label sekarang ada di Rekap PO -> js/poLabel.js

  async function deleteSJ(sj) {
    const label = sj.no_surat_jalan || ('#' + sj.id);
    if (!confirm(`Hapus Surat Jalan ${label}?\n\nTransaksi barangnya TIDAK ikut terhapus, cuma catatan Surat Jalan-nya.`)) return;
    try {
    const res = await apiFetch('/surat-jalan/' + sj.id, { method: 'DELETE' });
    showToast(res.message);
    await loadSJHistory();
    } catch (err) { showToast(err.message, 'error'); }
  }

  async function previewSJ(id) {
    sjPreview.value = { show: true, url: '', loading: true };
    try {
      const res = await fetch(API_URL + '/surat-jalan/' + id + '/download', {
        headers: { 'Authorization': 'Bearer ' + token.value }
      });
      if (!res.ok) { const e = await res.json().catch(() => ({})); throw new Error(e.message || 'Gagal memuat preview'); }
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      sjPreview.value = { show: true, url, loading: false };
    } catch (err) {
      showToast(err.message, 'error');
      sjPreview.value = { show: false, url: '', loading: false };
    }
  }

  const sjEditModal = ref({ show: false, loading: false, sj: null, form: { no_surat_jalan: '', delivery_to: '', date: '', project: '' } });
  function openSJEdit(sj) {
    sjEditModal.value = {
      show: true, loading: false, sj,
      form: {
        no_surat_jalan: sj.no_surat_jalan || '',
        delivery_to: sj.delivery_to || '',
        date: sj.date ? String(sj.date).slice(0, 10) : '',
        project: sj.project || '',
      },
    };
  }
  async function submitSJEdit() {
    const f = sjEditModal.value.form;
    sjEditModal.value.loading = true;
    try {
      await apiFetch('/surat-jalan/' + sjEditModal.value.sj.id, {
        method: 'PUT',
        body: JSON.stringify({
          no_surat_jalan: f.no_surat_jalan.trim() || null,
          delivery_to: f.delivery_to.trim() || null,
          date: f.date || null,
          project: f.project.trim() || null,
        }),
      });
      showToast('Data Surat Jalan berhasil diupdate!');
      sjEditModal.value.show = false;
      await loadSJHistory();
    } catch (err) { showToast(err.message, 'error'); }
    finally { sjEditModal.value.loading = false; }
  }

  const returnModal = ref({ show: false, loading: false, sj: null, date: '' });
  function openReturnModal(sj) {
    returnModal.value = { show: true, loading: false, sj, date: '' };
  }
  async function submitReturn() {
    if (!returnModal.value.date) { showToast('Tanggal kembali wajib diisi!', 'error'); return; }
    returnModal.value.loading = true;
    try {
      await apiFetch('/surat-jalan/' + returnModal.value.sj.id + '/returned', {
        method: 'PUT', body: JSON.stringify({ returned_at: returnModal.value.date }),
      });
      showToast('Surat Jalan ditandai sudah kembali!');
      returnModal.value.show = false;
      await loadSJHistory();
    } catch (err) { showToast(err.message, 'error'); }
    finally { returnModal.value.loading = false; }
  }
  async function cancelReturn(sj) {
    if (!confirm(`Batalkan penandaan "sudah kembali" untuk SJ ${sj.no_surat_jalan || ''}?`)) return;
    try {
      await apiFetch('/surat-jalan/' + sj.id + '/returned', { method: 'DELETE' });
      showToast('Penandaan kembali dibatalkan');
      await loadSJHistory();
    } catch (err) { showToast(err.message, 'error'); }
  }

  function closeSJPreview() {
    if (sjPreview.value.url) URL.revokeObjectURL(sjPreview.value.url);
    sjPreview.value = { show: false, url: '', loading: false };
  }

  // ---------- Plant: satu Surat Jalan hanya untuk satu plant ----------
  // groups: [{plant, count}] ; noneIds: transaksi tanpa plant (boleh ikut plant mana saja) ; idsByPlant: {plant:[id]}
  const sjPlantInfo = ref({ loading: false, groups: [], noneIds: [], idsByPlant: {} });
  const sjPlantSingle = computed(() => sjPlantInfo.value.groups.length === 1 ? sjPlantInfo.value.groups[0].plant : '');
  const sjPlantMixed = computed(() => sjPlantInfo.value.groups.length > 1);
  let sjLeftoverIds = [];
  let sjFromPO = false;
  async function loadSjPlants() {
    sjPlantInfo.value = { loading: true, groups: [], noneIds: [], idsByPlant: {} };
    sjLeftoverIds = [];
    try {
      const ids = [...selectedIds.value];
      const map = await apiFetch('/transactions/plants', { method: 'POST', body: JSON.stringify({ ids }) });
      const idsByPlant = {}; const noneIds = [];
      ids.forEach(id => { const pl = map[id]; if (pl) (idsByPlant[pl] = idsByPlant[pl] || []).push(id); else noneIds.push(id); });
      const groups = Object.keys(idsByPlant).sort().map(plant => ({ plant, count: idsByPlant[plant].length }));
      sjPlantInfo.value = { loading: false, groups, noneIds, idsByPlant };
      if (groups.length === 1 && !sjModal.value.delivery_to) sjModal.value.delivery_to = groups[0].plant;
    } catch (e) {
      // Gagal ambil info plant -> lanjut seperti biasa (tanpa pemisahan)
      sjPlantInfo.value = { loading: false, groups: [], noneIds: [], idsByPlant: {} };
    }
  }
  function pickSjPlant(plant) {
    const info = sjPlantInfo.value;
    const keep = [...(info.idsByPlant[plant] || []), ...info.noneIds];
    sjLeftoverIds = info.groups.filter(g => g.plant !== plant).flatMap(g => info.idsByPlant[g.plant]);
    selectedIds.value = keep;
    sjModal.value.delivery_to = plant;
    sjPlantInfo.value = { ...info, groups: [{ plant, count: (info.idsByPlant[plant] || []).length }], idsByPlant: { [plant]: info.idsByPlant[plant] || [] } };
  }

  const loadingPendingSJ = ref(false);
  async function createSJForPO(po) {
    loadingPendingSJ.value = true;
    try {
      const res = await apiFetch('/po/' + po.id + '/pending-surat-jalan');
      if (res.count === 0) {
        showToast('Semua pengiriman PO ini sudah pernah dibuatkan surat jalan.', 'error');
        return;
      }
      selectedIds.value = res.transaction_ids;
      sjModal.value = { show: true, delivery_to: '', date: '', no_surat_jalan: '', project: '', no_po: res.po_number, loading: false };
      sjFromPO = true;
      loadSjPlants();
    } catch (err) { showToast(err.message, 'error'); }
    finally { loadingPendingSJ.value = false; }
  }

  function openSJModal() {
    sjModal.value = { show: true, delivery_to: '', date: '', no_surat_jalan: '', project: '', no_po: '', loading: false };
    sjFromPO = false;
    loadSjPlants();
    if (!poList.value.length) loadPOList();
  }

  async function downloadSJ(ids, delivery_to, date, extra = {}) {
    try {
      const res = await fetch(API_URL + '/surat-jalan', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'Authorization': 'Bearer ' + token.value },
        body: JSON.stringify({ ids, delivery_to, date, ...extra })
      });
      if (!res.ok) { const e = await res.json().catch(() => ({})); throw new Error(e.message || 'Gagal generate PDF'); }
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = 'surat-jalan-' + Date.now() + '.pdf'; a.click();
      URL.revokeObjectURL(url);
      if (isAdmin.value || isPcd.value) loadSJHistory();
    } catch (err) { showToast(err.message, 'error'); }
  }

  async function submitSJModal() {
    if (sjPlantMixed.value) { showToast('Pilih customer dulu: satu Surat Jalan hanya untuk satu customer.', 'error'); return; }
    sjModal.value.loading = true;
    await downloadSJ(selectedIds.value, sjModal.value.delivery_to, sjModal.value.date, {
      no_surat_jalan: sjModal.value.no_surat_jalan,
      project: sjModal.value.project,
      no_po: sjModal.value.no_po,
    });
    sjModal.value.loading = false;
    sjModal.value.show = false;
    // Dari Rekap PO: sisa plant lain dibuat SJ-nya lewat tombol lagi (otomatis muncul lagi di 'pending'). Dari History: sisa tetap tercentang.
    selectedIds.value = sjFromPO ? [] : sjLeftoverIds;
    sjLeftoverIds = [];
  }

  async function quickDownloadSJ(h) {
    await downloadSJ([h.id], '', h.date);
  }

  return { sjHistory, sjHistorySearch, qcBadgeCount, sjBelumKembaliCount, filteredSJHistory, loadingSJHistory, loadSJHistory, downloadSJAgain, deleteSJ, previewSJ, sjEditModal, openSJEdit, submitSJEdit, returnModal, openReturnModal, submitReturn, cancelReturn, closeSJPreview, loadingPendingSJ, createSJForPO, openSJModal, downloadSJ, submitSJModal, quickDownloadSJ, sjPlantInfo, sjPlantSingle, sjPlantMixed, pickSjPlant };
}