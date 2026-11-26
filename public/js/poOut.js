// Out beberapa part sekaligus dari Detail PO (khusus baris Ready delivery).
// Server: POST /po/{id}/bulk-out (semua-atau-tidak-sama-sekali). Isinya sama dengan Input Keluar kategori PO.
import { ref, computed, watch } from 'vue';
import { poItemRemark, today } from './utils.js?v=50';

export function usePoOut({ apiFetch, showToast, canManage, poDetail, filteredPoDetailItems, viewPODetail, loadPOList, loadOpenPOList, loadParts, loadDashboard }) {
  const poOutChecked = ref({});
  const poOutModal = ref({ show: false, saving: false, date: today(), tujuan: '', keterangan: '', rows: [] });

  // Tombol dan centang hanya ada kalau PO sudah di tahap delivery dan user admin/pcd
  const canPoOut = computed(() => canManage.value && poDetail.value?.approval_stage === 'delivery');
  const isReadyRow = (it) => poItemRemark(it).label === 'Ready delivery';
  const readyRows = computed(() => (filteredPoDetailItems.value || []).filter(isReadyRow));
  const poOutCount = computed(() => readyRows.value.filter(it => poOutChecked.value[it.id]).length);
  const allReadyChecked = computed(() => readyRows.value.length > 0 && readyRows.value.every(it => poOutChecked.value[it.id]));

  function togglePoOutRow(it) {
    const m = { ...poOutChecked.value };
    if (m[it.id]) delete m[it.id]; else m[it.id] = true;
    poOutChecked.value = m;
  }
  function togglePoOutAll() {
    const on = !allReadyChecked.value;
    const m = { ...poOutChecked.value };
    readyRows.value.forEach(it => { if (on) m[it.id] = true; else delete m[it.id]; });
    poOutChecked.value = m;
  }
  // Ganti PO yang dibuka -> centang dikosongkan
  watch(() => poDetail.value?.id, () => { poOutChecked.value = {}; });

  function openPoOutModal() {
    const rows = readyRows.value.filter(it => poOutChecked.value[it.id]).map(it => {
      const sisa = Math.max(0, (Number(it.qty_order) || 0) - (Number(it.qty_delivered) || 0));
      return { po_item_id: it.id, part_number: it.part_number, part_name: it.part_name, sisa, stok: Number(it.stok) || 0, qty: sisa, keterangan: '', tujuan: it.plant || '' };
    });
    if (!rows.length) { showToast('Centang dulu part yang mau di-out!', 'error'); return; }
    poOutModal.value = { show: true, saving: false, date: today(), tujuan: '', keterangan: '', rows };
  }

  async function submitPoOut() {
    const m = poOutModal.value;
    for (const r of m.rows) {
      const q = parseInt(r.qty);
      const maks = Math.min(r.sisa, r.stok);
      if (!Number.isInteger(q) || q < 1) { showToast(r.part_number + ': qty minimal 1', 'error'); return; }
      if (q > maks) { showToast(r.part_number + ': qty maksimal ' + maks + ' (sisa PO / stok)', 'error'); return; }
    }
    if (!m.date) { showToast('Tanggal wajib diisi!', 'error'); return; }
    if (m.rows.some(r => (r.tujuan || '').length > 100) || (m.tujuan || '').length > 100) { showToast('Tujuan maksimal 100 karakter', 'error'); return; }
    if (m.rows.some(r => (r.keterangan || '').length > 255) || (m.keterangan || '').length > 255) { showToast('Keterangan maksimal 255 karakter', 'error'); return; }
    m.saving = true;
    try {
      const poId = poDetail.value.id;
      const res = await apiFetch('/po/' + poId + '/bulk-out', {
        method: 'POST',
        body: JSON.stringify({ date: m.date, tujuan: m.tujuan || null, items: m.rows.map(r => ({ po_item_id: r.po_item_id, qty: parseInt(r.qty), keterangan: (r.keterangan || m.keterangan || '').trim() || null, tujuan: (r.tujuan || '').trim() || null })) }),
      });
      showToast(res.message || 'Barang berhasil di-out!');
      m.show = false;
      poOutChecked.value = {};
      await viewPODetail(poId); // balik ke Detail PO yang sama, remark & stok langsung ikut berubah
      loadPOList(); loadOpenPOList(); loadParts(); loadDashboard();
    } catch (err) { showToast(err.message, 'error'); }
    finally { m.saving = false; }
  }

  return { poOutChecked, poOutModal, canPoOut, isReadyRow, poOutCount, allReadyChecked, togglePoOutRow, togglePoOutAll, openPoOutModal, submitPoOut };
}