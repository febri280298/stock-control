// Dipecah dari main.js (Tahap 3). Isi fungsi tidak diubah, hanya dipindah.
import { ref } from 'vue';
import { formatDate, poStatusBadge, poItemRemark } from './utils.js?v=50';

export function useExports({ apiFetch, canSeePrice, partsList, poDetail, showToast }) {
  async function exportCSV() {
    try {
      const hist = await apiFetch('/transactions');
      if (!hist.length) { showToast('Data history kosong!', 'error'); return; }
      const data = hist.map(h => ({
        'Tanggal': h.date,
        'Tipe': h.type === 'masuk' ? 'Masuk' : 'Keluar',
        'Part Number': h.part_number,
        'Part Name': h.part_name,
        'Qty': h.qty_ok,
        'Status QC': h.status_qc || '-',
        'Supplier/Customer': h.type === 'masuk' ? (h.supplier || '-') : (h.tujuan || '-'),
        'Keterangan': h.keterangan || '-'
      }));
      const ws = XLSX.utils.json_to_sheet(data);
      ws['!cols'] = [{ wch: 12 }, { wch: 10 }, { wch: 20 }, { wch: 40 }, { wch: 8 }, { wch: 14 }, { wch: 22 }];
      ws['!cols'] = [{ wch: 12 }, { wch: 10 }, { wch: 20 }, { wch: 40 }, { wch: 8 }, { wch: 14 }, { wch: 22 }, { wch: 28 }];
      const range = XLSX.utils.decode_range(ws['!ref']);
      for (let c = range.s.c; c <= range.e.c; c++) {
        const addr = XLSX.utils.encode_cell({ r: 0, c });
        if (ws[addr]) ws[addr].s = { font: { bold: true, color: { rgb: 'FFFFFF' } }, fill: { fgColor: { rgb: '5F6FFF' } }, alignment: { horizontal: 'center' } };
      }
      ws['!autofilter'] = { ref: ws['!ref'] };
      const wb = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(wb, ws, 'History Transaksi');
      XLSX.writeFile(wb, `history-transaksi-${new Date().toISOString().split('T')[0]}.xlsx`, { cellStyles: true });
      showToast('Excel berhasil didownload!');
    } catch (err) { showToast('Gagal export: ' + err.message, 'error'); }
  }

  const loadingExportPO = ref(false);
  function exportSinglePODetail() {
    const po = poDetail.value;
    if (!po) return;

    const rows = [
      ['No. PO', po.po_number],
      ['Tanggal PO', po.po_date],
      ['Customer ID', po.customer_id || '-'],
      ['Project', po.project || '-'],
      ['Status', poStatusBadge(po.status).label],
      [],
      ['Part Number', 'Part Name', 'Stok Saat Ini', 'Qty Order', 'Qty Terkirim', 'Sisa', 'Status', 'Remark'],
    ];

    po.items.forEach(it => {
      const rm = poItemRemark(it);
      rows.push([it.part_number, it.part_name, it.stok ?? 0, it.qty_order, it.qty_delivered, it.qty_order - it.qty_delivered, poStatusBadge(it.status).label, rm.label + (rm.note ? ` (${rm.note})` : '')]);
      if (it.batches && it.batches.length > 1) {
        it.batches.forEach(b => {
          const label = poStatusBadge(b.status).label + (b.target_date ? ` (target ${b.target_date})` : '');
          rows.push(['', `   ↳ Batch ${b.batch_number}`, '', b.qty, b.qty_delivered, b.qty - b.qty_delivered, label, '']);
        });
      }
    });

    const ws = XLSX.utils.aoa_to_sheet(rows);
    ws['!cols'] = [{ wch: 18 }, { wch: 32 }, { wch: 14 }, { wch: 12 }, { wch: 13 }, { wch: 10 }, { wch: 22 }, { wch: 26 }];

    const headerRowIdx = 6;
    for (let c = 0; c < 8; c++) {
      const addr = XLSX.utils.encode_cell({ r: headerRowIdx, c });
      if (ws[addr]) ws[addr].s = { font: { bold: true, color: { rgb: 'FFFFFF' } }, fill: { fgColor: { rgb: '5F6FFF' } }, alignment: { horizontal: 'center' } };
    }
    ws['!autofilter'] = { ref: XLSX.utils.encode_range({ s: { r: headerRowIdx, c: 0 }, e: { r: rows.length - 1, c: 7 } }) };

    const sheetName = ('PO ' + po.po_number).replace(/[\[\]\*\/\\\?:]/g, '-').substring(0, 31);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, sheetName);
    const safeFilename = po.po_number.replace(/[\/\\]/g, '-');
    XLSX.writeFile(wb, `po-${safeFilename}-${new Date().toISOString().split('T')[0]}.xlsx`, { cellStyles: true });
    showToast('Excel PO berhasil didownload!');
  }

  async function exportPORekap() {
    loadingExportPO.value = true;
    try {
      const all = await apiFetch('/po');
      const done = all.filter(po => po.status === 'closed' && po.approval_stage === 'completed');
      if (!done.length) { showToast('Belum ada PO yang Closed & Selesai approval-nya.', 'error'); return; }
      const data = done.map(po => ({
        'No. PO': po.po_number,
        'Tanggal PO': po.po_date,
        'Customer ID': po.customer_id || '-',
        'Jumlah Item': po.item_count,
        'Approval MKT (1)': po.approval_mkt1_by ? (po.approval_mkt1_by + ' • ' + po.approval_mkt1_at) : '-',
        'Approval PCD': po.approval_pcd_by ? (po.approval_pcd_by + ' • ' + po.approval_pcd_at) : '-',
        'Approval MKT (Final)': po.approval_mkt2_by ? (po.approval_mkt2_by + ' • ' + po.approval_mkt2_at) : '-',
      }));
      const ws = XLSX.utils.json_to_sheet(data);
      ws['!cols'] = [{ wch: 18 }, { wch: 12 }, { wch: 16 }, { wch: 12 }, { wch: 28 }, { wch: 28 }, { wch: 28 }];
      const range = XLSX.utils.decode_range(ws['!ref']);
      for (let c = range.s.c; c <= range.e.c; c++) {
        const addr = XLSX.utils.encode_cell({ r: 0, c });
        if (ws[addr]) ws[addr].s = { font: { bold: true, color: { rgb: 'FFFFFF' } }, fill: { fgColor: { rgb: '5F6FFF' } }, alignment: { horizontal: 'center' } };
      }
      ws['!autofilter'] = { ref: ws['!ref'] };
      const wb = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(wb, ws, 'Rekap PO Selesai');
      XLSX.writeFile(wb, `rekap-po-selesai-${new Date().toISOString().split('T')[0]}.xlsx`, { cellStyles: true });
      showToast('Excel berhasil didownload!');
    } catch (err) {
      showToast('Gagal export: ' + err.message, 'error');
    } finally {
      loadingExportPO.value = false;
    }
  }


  function exportExcelStok() {
    try {
      if (!partsList.value.length) { showToast('Data part kosong!', 'error'); return; }
      const withPrice = canSeePrice.value; // cuma admin & marketing
      const data = partsList.value.map(p => {
        const row = {
          'Model': p.model || '-',
          'Commodity': p.commodity,
          'Part Name': p.part_name,
          'UNIQ': p.uniq || '-',
          'Part Number': p.part_number,
          'Supplier': p.supplier || '-',
          'Customer': p.plant || '-',
          'Sisa Stok': p.stock,
          'Minimal Stok': p.min_stock,
          'Reject': p.total_reject || 0,
          'Status': p.stock === 0 ? 'HABIS' : p.stock <= p.min_stock ? 'KRITIS' : 'OK',
          'Qty/Kanban': p.qty_per_box || '-',
        };
        if (withPrice) {
          row['Price Part'] = p.price ? parseFloat(p.price) : '-';
          row['Periode Price'] = (p.price_valid_from && p.price_valid_until) ? formatDate(p.price_valid_from) + ' - ' + formatDate(p.price_valid_until) : '-';
          row['Tarikan Sales'] = p.tarikan_sales ? parseFloat(p.tarikan_sales) : '-';
        }
        return row;
      });
      const ws = XLSX.utils.json_to_sheet(data);
      const cols = [{ wch:10 },{ wch:20 },{ wch:45 },{ wch:12 },{ wch:20 },{ wch:20 },{ wch:10 },{ wch:12 },{ wch:8 },{ wch:10 },{ wch:12 }];
      if (withPrice) cols.push({ wch:14 }, { wch:26 }, { wch:14 });
      ws['!cols'] = cols;
      const wb = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(wb, ws, 'Stok Part');
      XLSX.writeFile(wb, `rekap-stok-${new Date().toISOString().split('T')[0]}.xlsx`);
      showToast('Excel berhasil didownload!');
    } catch (err) { showToast('Gagal export: ' + err.message, 'error'); }
  }

  return { exportCSV, loadingExportPO, exportSinglePODetail, exportPORekap, exportExcelStok };
}