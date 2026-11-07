// Menyambungkan Surat Jalan (transaksi Keluar Non-PO) ke PO. Dua mode di satu dialog:
//  - delivery    : SJ dibuat sebelum PO customer terbit -> dihitung sebagai terkirim.
//  - replacement : terlanjur dicatat Non-PO padahal kiriman ulang (PO sudah closed) -> stok & progress PO tidak berubah.
// Alurnya: pilih mode & PO -> cek kecocokan (preview, belum mengubah data) -> eksekusi.
import { ref, computed } from 'vue';

export function usePoLink({ apiFetch, showToast, poList, poDetail, sjHistory, filteredSJHistory, loadSJHistory, loadPOList, loadOpenPOList, viewPODetail }) {
  // Filter "hanya SJ yang belum ada PO" + penghitung untuk badge
  const sjOnlyNoPo = ref(false);
  const sjNoPoCount = computed(() => sjHistory.value.filter(s => !(s.no_po || '').trim()).length);
  const sjRows = computed(() => sjOnlyNoPo.value ? filteredSJHistory.value.filter(s => !(s.no_po || '').trim()) : filteredSJHistory.value);

  const linkModal = ref({ show: false, loading: false, saving: false, sj: null, mode: 'delivery', po_id: '', keterangan: '', picked: [], preview: null });

  // Mode delivery: PO yang masih punya sisa. Mode replacement: PO yang sudah ada pengiriman (termasuk closed).
  const linkablePOs = computed(() => linkModal.value.mode === 'replacement'
    ? poList.value.filter(p => (p.items || []).some(it => it.qty_delivered > 0))
    : poList.value.filter(p => p.status !== 'closed'));

  const isReplMode = computed(() => linkModal.value.mode === 'replacement');

  // Tombol Tautkan aktif kalau: preview ada; delivery -> semua cocok; replacement -> minimal 1 part dipilih,
  // semua yang dipilih cocok, dan alasan terisi.
  const linkCanSubmit = computed(() => {
    const m = linkModal.value, p = m.preview;
    if (!p || m.saving) return false;
    if (m.mode === 'delivery') return p.can_link;
    const picked = p.lines.filter(l => m.picked.includes(l.part_id));
    return picked.length > 0 && picked.every(l => l.ok) && m.keterangan.trim().length > 0;
  });

  async function openLinkModal(sj) {
    const hasPo = (sj.no_po || '').trim() !== '';
    // SJ yang sudah punya No. PO hanya bisa dipakai untuk mode replacement
    linkModal.value = { show: true, loading: false, saving: false, sj, mode: hasPo ? 'replacement' : 'delivery', po_id: '', keterangan: '', picked: [], preview: null };
    await loadPOList(); // pastikan daftar PO terbaru
    if (hasPo) {
      const po = poList.value.find(p => p.po_number === sj.no_po);
      if (po) { linkModal.value.po_id = po.id; await onLinkPoChange(); }
    }
  }

  async function setLinkMode(mode) {
    const m = linkModal.value;
    if (m.mode === mode) return;
    m.mode = mode; m.po_id = ''; m.preview = null; m.picked = [];
  }

  async function onLinkPoChange() {
    const m = linkModal.value;
    m.preview = null; m.picked = [];
    if (!m.po_id) return;
    m.loading = true;
    try {
      const p = await apiFetch('/surat-jalan/' + m.sj.id + '/link-po-preview?po_id=' + encodeURIComponent(m.po_id) + '&mode=' + m.mode);
      m.preview = p;
      m.picked = p.lines.map(l => l.part_id); // default: semua part dicentang
    } catch (err) { showToast(err.message, 'error'); }
    finally { m.loading = false; }
  }

  function toggleLinkPart(partId) {
    const m = linkModal.value;
    m.picked = m.picked.includes(partId) ? m.picked.filter(x => x !== partId) : [...m.picked, partId];
  }

  async function submitLinkPO() {
    const m = linkModal.value;
    if (!linkCanSubmit.value) return;
    m.saving = true;
    try {
      const poId = m.po_id;
      const body = { po_id: poId, mode: m.mode };
      if (m.mode === 'replacement') { body.part_ids = m.picked; body.keterangan = m.keterangan.trim(); }
      const res = await apiFetch('/surat-jalan/' + m.sj.id + '/link-po', { method: 'POST', body: JSON.stringify(body) });
      showToast(res.message || 'Berhasil!');
      m.show = false;
      await Promise.all([loadSJHistory(), loadPOList(), loadOpenPOList()]);
      if (poDetail.value && String(poDetail.value.id) === String(poId)) viewPODetail(poDetail.value.id);
    } catch (err) {
      showToast(err.message, 'error');
      await onLinkPoChange(); // data bisa sudah berubah, cek ulang
    } finally { m.saving = false; }
  }

  return { sjOnlyNoPo, sjNoPoCount, sjRows, linkablePOs, isReplMode, linkCanSubmit, linkModal, openLinkModal, setLinkMode, onLinkPoChange, toggleLinkPart, submitLinkPO };
}