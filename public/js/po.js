// Dipecah dari main.js (Tahap 3). Isi fungsi tidak diubah, hanya dipindah.
import { computed, nextTick, ref } from 'vue';
import { today } from './utils.js?v=42';

export function usePO({ apiFetch, isAdmin, isMarketing, isPcd, loadingImportPO, loadingPO, newPO, openPOList, partsList, poDetail, poList, showToast }) {
  function addPOItemRow() { newPO.value.items.push({ part_number: '', part_name: '', qty_order: '', batches: [] }); }
  function removePOItemRow(idx) { newPO.value.items.splice(idx, 1); }

  function recalcItemQty(item) {
    if (item.batches && item.batches.length) {
      item.qty_order = item.batches.reduce((sum, b) => sum + (parseInt(b.qty) || 0), 0);
    }
  }

  // Template tanggal per Batch, berlaku buat SEMUA item sekaligus — biar gak isi manual tiap part.
  const batchDateTemplate = ref(['', '']);
  function addBatchDateTemplateRow() { batchDateTemplate.value.push(''); }
  function removeBatchDateTemplateRow(i) { batchDateTemplate.value.splice(i, 1); }
  function applyBatchDatesToAllItems() {
    let touched = 0;
    newPO.value.items.forEach(item => {
      if (!item.batches || !item.batches.length) return;
      item.batches.forEach((b, i) => {
        if (batchDateTemplate.value[i]) { b.target_date = batchDateTemplate.value[i]; touched++; }
      });
    });
    showToast(touched ? `Tanggal diterapkan ke ${touched} batch di semua item.` : 'Belum ada batch di item manapun untuk diisi tanggalnya.', touched ? 'success' : 'error');
  }

  function addBatchToItem(idx) {
    const item = newPO.value.items[idx];
    if (!item.batches) item.batches = [];
    const newBatchIdx = item.batches.length;
    item.batches.push({ qty: '', target_date: batchDateTemplate.value[newBatchIdx] || '' });
    recalcItemQty(item);
  }
  function removeBatchFromItem(idx, bIdx) {
    const item = newPO.value.items[idx];
    item.batches.splice(bIdx, 1);
    recalcItemQty(item);
  }

  async function handleImportPOItems(e) {
    const file = e.target.files[0];
    if (!file) return;
    loadingImportPO.value = true;
    try {
      const buf = await file.arrayBuffer();
      const wb = XLSX.read(buf, { type: 'array' });
      const ws = wb.Sheets[wb.SheetNames[0]];
      const rows = XLSX.utils.sheet_to_json(ws, { header: 1, raw: false, defval: '' });

      let headerRowIdx = -1, pnCol = -1, batchCols = [];
      for (let r = 0; r < rows.length; r++) {
        const cells = rows[r].map(c => String(c).trim().toUpperCase());
        const pi = cells.indexOf('PART NUMBER');
        const ni = cells.indexOf('N');
        if (pi !== -1 && ni !== -1) {
          headerRowIdx = r;
          pnCol = pi;
          // Kumpulin semua kolom batch: "N", "N+1", "N+2", dst — berhenti begitu polanya putus
          let c = ni, batchNum = 1;
          while (c < cells.length && (cells[c] === 'N' || cells[c] === 'N+' + (batchNum - 1))) {
            batchCols.push(c);
            c++; batchNum++;
          }
          break;
        }
      }
      if (headerRowIdx === -1) { showToast('Format Excel tidak dikenali. Pastikan ada kolom "PART NUMBER" dan "N".', 'error'); return; }

      const imported = [];
      let notFound = 0;
      const partsMap = new Map(partsList.value.map(p => [p.part_number.toLowerCase(), p]));
      for (let r = headerRowIdx + 1; r < rows.length; r++) {
        const row = rows[r];
        const pn = row[pnCol] ? String(row[pnCol]).trim() : '';
        if (!pn) continue;

        const batches = [];
        batchCols.forEach(col => {
          const q = parseInt(row[col]);
          if (q && !isNaN(q) && q > 0) batches.push({ qty: q, target_date: '' });
        });
        const totalQty = batches.reduce((sum, b) => sum + b.qty, 0);
        if (!totalQty) continue;

        const match = partsMap.get(pn.toLowerCase());
        if (!match) notFound++;
        imported.push({
          part_number: pn,
          part_name: match ? match.part_name : '',
          qty_order: totalQty,
          batches: batches.length > 1 ? batches : null,
        });
      }

      if (!imported.length) { showToast('Tidak ada baris valid yang bisa diimport.', 'error'); return; }

      const isEmpty = newPO.value.items.length === 1 && !newPO.value.items[0].part_number;
      newPO.value.items = isEmpty ? imported : [...newPO.value.items, ...imported];

      let msg = imported.length + ' item berhasil diimport!';
      if (notFound) msg += ' (' + notFound + ' part number tidak ditemukan di Daftar Part, cek manual ya)';
      showToast(msg);
    } catch (err) {
      showToast('Gagal baca file: ' + err.message, 'error');
    } finally {
      loadingImportPO.value = false;
      e.target.value = '';
    }
  }


  async function submitPO() {
    if (!newPO.value.po_number || !newPO.value.po_date) { showToast('No. PO dan tanggal wajib diisi!', 'error'); return; }
    const items = newPO.value.items.filter(it => it.part_number && it.qty_order);
    if (items.length === 0) { showToast('Minimal 1 item part wajib diisi!', 'error'); return; }
    loadingPO.value = true;
    try {
      await apiFetch('/po', { method: 'POST', body: JSON.stringify({ po_number: newPO.value.po_number, po_date: newPO.value.po_date, customer_id: newPO.value.customer_id || null, target_delivery: newPO.value.target_delivery || null, project: newPO.value.project || null, items: items.map(it => ({
        part_number: it.part_number,
        qty_order: parseInt(it.qty_order),
        batches: (it.batches && it.batches.length > 1) ? it.batches.map(b => ({ qty: parseInt(b.qty), target_date: b.target_date || null })) : null,
      })) }) });
      showToast('PO berhasil disimpan!');
      newPO.value = { po_number: '', po_date: today(), customer_id: '', target_delivery: '', project: '', items: [{ part_number: '', part_name: '', qty_order: '', batches: [] }] };
      batchDateTemplate.value = ['', ''];
      await loadOpenPOList();
    } catch (err) { showToast(err.message, 'error'); }
    finally { loadingPO.value = false; }
  }

  async function loadOpenPOList() {
    try { openPOList.value = await apiFetch('/po?status=open,partial'); } catch (err) { console.error(err); }
  }

  async function loadPOList() {
    loadingPO.value = true;
    try { poList.value = await apiFetch('/po'); poVisibleCount.value = 10; poSearch.value = ''; } catch (err) { showToast(err.message, 'error'); }
    finally { loadingPO.value = false; }
  }

  const poVisibleCount = ref(10);
  const poSearch = ref('');
  // Badge notif di menu Rekap PO: hitung PO yang approval_stage-nya lagi nunggu giliran role user yang login.
  const pendingApprovalCount = computed(() => {
    if (!poList.value || !poList.value.length) return 0;
    return poList.value.filter(po => {
      const stage = po.approval_stage;
      if (stage !== 'mkt1' && stage !== 'pcd' && stage !== 'mkt2') return false;
      if (isAdmin.value) return true;
      if (isMarketing.value) return stage === 'mkt1' || stage === 'mkt2';
      if (isPcd.value) return stage === 'pcd';
      return false;
    }).length;
  });

  const filteredPOList = computed(() => {
    const q = poSearch.value.trim().toLowerCase();
    const base = q ? poList.value.filter(po => (po.po_number || '').toLowerCase().includes(q)) : poList.value;
    // Belum Closed (Open/Partial) naik ke atas, yang udah Closed turun ke bawah.
    // Dalam masing-masing grup, tetap urut dari yang paling baru (sesuai urutan asli dari backend).
    return [...base].sort((a, b) => (a.status === 'closed' ? 1 : 0) - (b.status === 'closed' ? 1 : 0));
  });
  const visiblePOList = computed(() => filteredPOList.value.slice(0, poVisibleCount.value));
  function loadMorePO() { poVisibleCount.value += 10; }
  function onPOSearchInput() { poVisibleCount.value = 10; }

  const poDetailSearch = ref('');
  const filteredPoDetailItems = computed(() => {
    if (!poDetail.value || !poDetail.value.items) return [];
    const q = poDetailSearch.value.trim().toLowerCase();
    if (!q) return poDetail.value.items;
    return poDetail.value.items.filter(it => (it.part_number || '').toLowerCase().includes(q));
  });

  async function viewPODetail(id) {
    try {
      poDetail.value = await apiFetch('/po/' + id);
      poDetailSearch.value = '';
      await nextTick();
      document.getElementById('po-detail-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (err) { showToast(err.message, 'error'); }
  }

  const addPoItemForm = ref({ part_number: '', part_name: '', qty_order: 1 });
  const addPoItemSuggests = ref([]);
  const loadingAddPoItem = ref(false);
  function searchAddPoItemSuggest() {
    const q = (addPoItemForm.value.part_number || '').toLowerCase();
    if (!q) { addPoItemSuggests.value = []; return; }
    addPoItemSuggests.value = partsList.value.filter(p =>
      p.part_number.toLowerCase().includes(q) || p.part_name.toLowerCase().includes(q)
    );
  }
  function selectAddPoItemPart(s) {
    addPoItemForm.value.part_number = s.part_number;
    addPoItemForm.value.part_name = s.part_name;
    addPoItemSuggests.value = [];
  }
  async function submitAddPoItem() {
    if (!addPoItemForm.value.part_number || !addPoItemForm.value.qty_order) {
      showToast('Part number dan qty wajib diisi!', 'error'); return;
    }
    loadingAddPoItem.value = true;
    try {
      await apiFetch('/po/' + poDetail.value.id + '/items', {
        method: 'POST',
        body: JSON.stringify({ part_number: addPoItemForm.value.part_number, qty_order: parseInt(addPoItemForm.value.qty_order) }),
      });
      showToast('Part berhasil ditambahkan!');
      addPoItemForm.value = { part_number: '', part_name: '', qty_order: 1 };
      addPoItemSuggests.value = [];
      await viewPODetail(poDetail.value.id);
      loadPOList();
    } catch (err) { showToast(err.message, 'error'); }
    finally { loadingAddPoItem.value = false; }
  }
  async function removePOItem(item) {
    if (!confirm(`Yakin mau hapus part ${item.part_number} dari PO ini?`)) return;
    try {
      await apiFetch('/po/' + poDetail.value.id + '/items/' + item.id, { method: 'DELETE' });
      showToast('Part berhasil dihapus!');
      await viewPODetail(poDetail.value.id);
      loadPOList();
    } catch (err) { showToast(err.message, 'error'); }
  }

  const loadingImportAddQty = ref(false);
  async function handleImportAddQty(e) {
    const file = e.target.files[0];
    if (!file) return;
    if (!poDetail.value) { showToast('Buka Detail PO dulu sebelum import!', 'error'); e.target.value = ''; return; }

    try {
      const buf = await file.arrayBuffer();
      const wb = XLSX.read(buf, { type: 'array' });
      const ws = wb.Sheets[wb.SheetNames[0]];
      const rows = XLSX.utils.sheet_to_json(ws, { header: 1, raw: false, defval: '' });

      let headerRowIdx = -1, pnCol = -1, qtyCol = -1;
      for (let r = 0; r < rows.length; r++) {
        const cells = rows[r].map(c => String(c).trim().toUpperCase());
        const pi = cells.indexOf('PART NUMBER');
        const qi = cells.indexOf('QTY');
        if (pi !== -1 && qi !== -1) { headerRowIdx = r; pnCol = pi; qtyCol = qi; break; }
      }
      if (headerRowIdx === -1) { showToast('Format Excel tidak dikenali. Pastikan ada kolom "PART NUMBER" dan "QTY".', 'error'); e.target.value = ''; return; }

      const itemsByPn = new Map(poDetail.value.items.map(it => [it.part_number.toLowerCase(), it]));
      const matched = [];
      const notFound = [];
      for (let r = headerRowIdx + 1; r < rows.length; r++) {
        const row = rows[r];
        const pn = row[pnCol] ? String(row[pnCol]).trim() : '';
        const qty = parseInt(row[qtyCol]);
        if (!pn || !qty || qty < 1) continue;
        const item = itemsByPn.get(pn.toLowerCase());
        if (item) matched.push({ item, qty }); else notFound.push(pn);
      }

      if (!matched.length) { showToast('Tidak ada Part Number yang cocok dengan item di PO ini.', 'error'); e.target.value = ''; return; }
      if (!confirm(`Ditemukan ${matched.length} part cocok di PO ini${notFound.length ? `, ${notFound.length} tidak ditemukan` : ''}. Lanjut proses tambah qty?`)) { e.target.value = ''; return; }

      loadingImportAddQty.value = true;
      let success = 0, failed = [];
      for (const { item, qty } of matched) {
        try {
          await apiFetch('/po/' + poDetail.value.id + '/items/' + item.id + '/add-qty', {
            method: 'PUT', body: JSON.stringify({ qty, as_new_batch: false }),
          });
          success++;
        } catch (err) { failed.push(`${item.part_number} (${err.message})`); }
      }

      let msg = `${success} part berhasil ditambah qty-nya.`;
      if (notFound.length) msg += ` ${notFound.length} PN tidak ditemukan di PO ini: ${notFound.slice(0, 5).join(', ')}${notFound.length > 5 ? ', ...' : ''}.`;
      if (failed.length) msg += ` ${failed.length} gagal: ${failed.slice(0, 5).join(', ')}.`;
      showToast(msg, failed.length ? 'error' : 'success');

      await viewPODetail(poDetail.value.id);
      loadPOList();
    } catch (err) {
      showToast('Gagal membaca file: ' + err.message, 'error');
    } finally {
      loadingImportAddQty.value = false;
      e.target.value = '';
    }
  }

  const addQtyModal = ref({ show: false, loading: false, item: null, qty: '', asNewBatch: false, targetDate: '' });
  function openAddQtyModal(item) {
    addQtyModal.value = { show: true, loading: false, item, qty: '', asNewBatch: false, targetDate: '' };
  }
  // Revisi qty (kurangi) karena PO direvisi customer. Hanya admin & pcd (dicek juga di server).
  const reviseQtyModal = ref({ show: false, loading: false, item: null, qty: '', keterangan: '' });
  function openReviseQtyModal(item) {
    reviseQtyModal.value = { show: true, loading: false, item, qty: item.qty_delivered > 0 ? item.qty_delivered : '', keterangan: '' };
  }
  async function submitReviseQty() {
    const m = reviseQtyModal.value;
    const qty = parseInt(m.qty);
    if (!qty || qty < 1) { showToast('Qty baru harus diisi angka lebih dari 0!', 'error'); return; }
    if (qty >= m.item.qty_order) { showToast('Qty baru harus lebih kecil dari qty order sekarang (' + m.item.qty_order + ').', 'error'); return; }
    if (qty < m.item.qty_delivered) { showToast('Qty baru tidak boleh kurang dari yang sudah terkirim (' + m.item.qty_delivered + ').', 'error'); return; }
    if (!m.keterangan.trim()) { showToast('Alasan revisi wajib diisi!', 'error'); return; }
    m.loading = true;
    try {
      const res = await apiFetch('/po/' + poDetail.value.id + '/items/' + m.item.id + '/revise-qty', {
        method: 'PUT', body: JSON.stringify({ qty, keterangan: m.keterangan.trim() }),
      });
      showToast(res.message);
      m.show = false;
      await viewPODetail(poDetail.value.id);
      loadPOList(); loadOpenPOList();
    } catch (err) { showToast(err.message, 'error'); }
    finally { m.loading = false; }
  }

  async function submitAddQty() {
    const qty = parseInt(addQtyModal.value.qty);
    if (!qty || qty < 1) { showToast('Qty harus diisi angka lebih dari 0!', 'error'); return; }
    addQtyModal.value.loading = true;
    try {
      const item = addQtyModal.value.item;
      const res = await apiFetch('/po/' + poDetail.value.id + '/items/' + item.id + '/add-qty', {
        method: 'PUT', body: JSON.stringify({ qty, as_new_batch: addQtyModal.value.asNewBatch, target_date: addQtyModal.value.targetDate || null }),
      });
      showToast(res.message);
      addQtyModal.value.show = false;
      await viewPODetail(poDetail.value.id);
      loadPOList();
    } catch (err) { showToast(err.message, 'error'); }
    finally { addQtyModal.value.loading = false; }
  }

  function canApprovePO(po) {
    if (!po) return false;
    const stageRole = { mkt1: isMarketing.value, pcd: isPcd.value, mkt2: isMarketing.value };
    return isAdmin.value ? (po.approval_stage in stageRole) : !!stageRole[po.approval_stage];
  }

  const loadingApprovePO = ref(false);
  async function approvePO(id) {
    loadingApprovePO.value = true;
    try {
      const res = await apiFetch('/po/' + id + '/approve', { method: 'POST' });
      showToast(res.message);
      await viewPODetail(id);
      await loadPOList();
    } catch (err) {
      showToast('Gagal approve: ' + err.message, 'error');
    } finally {
      loadingApprovePO.value = false;
    }
  }

  return { addPOItemRow, removePOItemRow, recalcItemQty, batchDateTemplate, addBatchDateTemplateRow, removeBatchDateTemplateRow, applyBatchDatesToAllItems, addBatchToItem, removeBatchFromItem, handleImportPOItems, submitPO, loadOpenPOList, loadPOList, poVisibleCount, poSearch, pendingApprovalCount, filteredPOList, visiblePOList, loadMorePO, onPOSearchInput, poDetailSearch, filteredPoDetailItems, viewPODetail, addPoItemForm, addPoItemSuggests, loadingAddPoItem, searchAddPoItemSuggest, selectAddPoItemPart, submitAddPoItem, removePOItem, loadingImportAddQty, handleImportAddQty, addQtyModal, openAddQtyModal, submitAddQty, reviseQtyModal, openReviseQtyModal, submitReviseQty, canApprovePO, loadingApprovePO, approvePO };
}