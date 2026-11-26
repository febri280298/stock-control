// Cetak Tag Label per PO (dari Rekap PO / Detail PO) + status "sudah / belum dibuatkan label".
// Label dibuat dari QTY ORDER tiap part (tidak perlu nunggu barang di-out). Part yang dicetak ditandai di server.
// Bisa cetak semua sekaligus (1 PDF), atau pilih sebagian part (termasuk 1 per 1 lewat tombol di baris part).
import { ref, computed } from 'vue';
import { API_URL } from './config.js?v=42';
import { today } from './utils.js?v=50';

export function usePoLabel({ apiFetch, showToast, token, poDetail, loadPOList, viewPODetail }) {
  const blank = () => ({ show: false, loading: false, generating: false, po: null, info: null, mode: 'belum', selected: {}, form: { project: '', event: 'PROJECT', activity: 'MPT', date: today() } });
  const poLabelModal = ref(blank());

  // Badge status di tabel Rekap PO & header detail PO (hitungan pcs dari qty order)
  function poLabelBadge(po) {
    const total = po?.label_total || 0, done = po?.label_done || 0;
    if (!total) return { label: 'Belum ada part', bg: '#f1f5f9', color: '#64748b', title: 'PO ini belum punya part' };
    if (done >= total) return { label: 'Sudah dibuatkan label', bg: '#dcfce7', color: '#166534', title: done + ' dari ' + total + ' pcs sudah dibuatkan label' };
    if (done === 0) return { label: 'Belum dibuatkan label', bg: '#fee2e2', color: '#b91c1c', title: total + ' pcs belum dibuatkan label' };
    return { label: 'Sebagian (' + done + '/' + total + ')', bg: '#fef3c7', color: '#92400e', title: done + ' dari ' + total + ' pcs sudah dibuatkan label' };
  }

  const parts = computed(() => poLabelModal.value.info?.parts || []);
  const selectedParts = computed(() => parts.value.filter(p => poLabelModal.value.selected[p.item_id]));
  const poLabelTotalTags = computed(() => selectedParts.value.reduce((n, p) => n + p.box_count, 0));
  const poLabelTotalPages = computed(() => Math.ceil(poLabelTotalTags.value / 4));
  const poLabelUnfilled = computed(() => selectedParts.value.filter(p => p.unfilled).length);
  const poLabelAllChecked = computed(() => parts.value.length > 0 && parts.value.every(p => poLabelModal.value.selected[p.item_id]));
  function togglePoLabelRow(p) {
    const m = { ...poLabelModal.value.selected };
    if (m[p.item_id]) delete m[p.item_id]; else m[p.item_id] = true;
    poLabelModal.value.selected = m;
  }
  function togglePoLabelAll() {
    const on = !poLabelAllChecked.value;
    const m = {};
    if (on) parts.value.forEach(p => { m[p.item_id] = true; });
    poLabelModal.value.selected = m;
  }

  // presetItemId: dari tombol label di baris part -> hanya part itu yang tercentang
  async function loadInfo(keepForm, presetItemId) {
    const m = poLabelModal.value;
    m.loading = true;
    try {
      const info = await apiFetch('/po/' + m.po.id + '/label-info?mode=' + m.mode);
      m.info = info;
      if (!keepForm) m.form = { project: info.default_project || '', event: info.default_event, activity: info.default_activity, date: m.form.date || today() };
      const sel = {};
      info.parts.forEach(p => { if (!presetItemId || p.item_id === presetItemId) sel[p.item_id] = true; });
      m.selected = sel;
    } catch (err) {
      m.show = false;
      showToast(err.message, 'error');
    } finally { m.loading = false; }
  }

  async function openPoLabelModal(po, item) {
    poLabelModal.value = { ...blank(), show: true, loading: true, po };
    // Part yang sudah berlabel tidak muncul di mode "belum": kalau dipilih dari baris part, langsung mode cetak ulang
    if (item && (item.belum_label_qty || 0) <= 0) poLabelModal.value.mode = 'semua';
    await loadInfo(false, item ? item.id : null);
  }
  async function setPoLabelMode(mode) {
    if (poLabelModal.value.mode === mode) return;
    poLabelModal.value.mode = mode;
    await loadInfo(true, null);
  }

  async function submitPoLabel() {
    const m = poLabelModal.value;
    if (!m.form.project) { showToast('Pilih project dulu!', 'error'); return; }
    if (!m.form.date) { showToast('Tanggal Delivery Date wajib diisi!', 'error'); return; }
    if (!selectedParts.value.length) { showToast('Centang minimal 1 part!', 'error'); return; }
    m.generating = true;
    try {
      const res = await fetch(API_URL + '/po/' + m.po.id + '/label', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/pdf', 'Authorization': 'Bearer ' + token.value },
        body: JSON.stringify({ ...m.form, mode: m.mode, item_ids: selectedParts.value.map(p => p.item_id) }),
      });
      if (!res.ok) { const e = await res.json().catch(() => ({})); throw new Error(e.message || 'Gagal membuat label'); }
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = 'tag-label-PO-' + String(m.po.po_number || m.po.id).replace(/[^A-Za-z0-9_-]+/g, '-') + '.pdf'; a.click();
      URL.revokeObjectURL(url);
      showToast('Tag label berhasil didownload! Part-nya ditandai sudah dibuatkan label.');
      const poId = m.po.id;
      m.show = false;
      await loadPOList(); // status label di Rekap PO langsung ikut berubah
      if (poDetail.value && String(poDetail.value.id) === String(poId)) viewPODetail(poId);
    } catch (err) { showToast(err.message, 'error'); }
    finally { m.generating = false; }
  }

  return { poLabelModal, poLabelBadge, openPoLabelModal, setPoLabelMode, submitPoLabel, poLabelTotalTags, poLabelTotalPages, poLabelUnfilled, poLabelAllChecked, togglePoLabelRow, togglePoLabelAll };
}