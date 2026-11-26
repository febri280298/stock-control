import { createApp, ref, computed, watch, onMounted, nextTick } from 'vue';
import { API_URL } from './config.js?v=42';
import { usePieChart } from './pieChart.js?v=42';
import { usePartsPaging } from './partsPaging.js?v=55';
import { useHistoryPaging } from './historyPaging.js?v=55';
import { useExports } from './exportsXls.js?v=60';
import { useSuratJalan } from './suratJalan.js?v=56';
import { usePO } from './po.js?v=47';
import { usePoLink } from './poLink.js?v=46';
import { useUsers } from './users.js?v=48';
import { usePoLabel } from './poLabel.js?v=59';
import { usePoOut } from './poOut.js?v=57';
import {
  today, fmtYmd, formatDateTime, formatRupiah, formatDate, excelDateToISO,
  poStatusBadge, poApprovalBadge, poItemRemark,
} from './utils.js?v=50';

createApp({
  setup() {
    // Cek auth — kalau tidak ada token, redirect ke login
    const token = ref(localStorage.getItem('token') || null);
    const currentUser = ref(JSON.parse(localStorage.getItem('currentUser') || 'null'));
    const SESSION_TIMEOUT_MS = 30 * 60 * 1000; // 30 menit

    function clearSession() {
      localStorage.removeItem('token');
      localStorage.removeItem('currentUser');
      localStorage.removeItem('lastActivity');
    }

    const lastActivityStored = parseInt(localStorage.getItem('lastActivity') || '0', 10);
    if (lastActivityStored && (Date.now() - lastActivityStored > SESSION_TIMEOUT_MS)) {
      clearSession();
      window.location.href = 'login.php';
      return {};
    }

    if (!token.value || !currentUser.value) {
      window.location.href = 'login.html';
      return {};
    }

    localStorage.setItem('lastActivity', Date.now().toString());

    const isDark = ref(localStorage.getItem('theme') === 'dark');
    const page = ref('dashboard');
    const inputTab = ref('masuk'); // khusus mobile: toggle form Masuk/Keluar di halaman Input Transaksi
    const partsList = ref([]);
    // History: filter + pagination (lihat js/historyPaging.js). apiFetch & showToast di bawah adalah function declaration, jadi aman dipanggil dari sini.
    const {
      historyList, historyPage, historyPageSize, historyTotal, historyLastPage, historyFilter, loadHistory, onHistorySearchInput, setHistoryRange, resetHistoryFilter, historyFilterActive, onHistoryFilterChange, onHistorySizeChange, goHistoryPage, historyFrom, historyTo, historyPageNumbers
    } = useHistoryPaging({ apiFetch, showToast });
    const selectedIds = ref([]);
    const sjModal = ref({ show: false, delivery_to: '', date: '', no_surat_jalan: '', project: '', no_po: '', loading: false });
    const sjPreview = ref({ show: false, url: '', loading: false });
    // "Pilih semua" = semua baris di halaman yang tampil. Pilihan dari halaman lain tetap tersimpan di selectedIds.
    const allSelected = computed(() => historyList.value.length > 0 && historyList.value.every(h => selectedIds.value.includes(h.id)));
    const importFileInput = ref(null);
    const loadingImport = ref(false);
    const importPriceFileInput = ref(null);
    const loadingImportPrice = ref(false);
    const importPOFileInput = ref(null);
    const loadingImportPO = ref(false);
    const chartInstance = ref(null);
    const toast = ref({ show: false, msg: '', type: 'success' });
    let toastTimer = null;

    function showToast(msg, type = 'success') {
      if (toastTimer) clearTimeout(toastTimer);
      toast.value = { show: true, msg, type };
      toastTimer = setTimeout(() => toast.value.show = false, 3000);
    }


    const masuk = ref({ pn: '', model: '', commodity: '', part_name: '', qty: '', date: today(), status_qc: '', keterangan: '', supplier: '' });
    const keluar = ref({ pn: '', model: '', commodity: '', part_name: '', qty: '', date: today(), status_qc: '', keterangan: '', tujuan: '', kategori_keluar: 'po', po_id: '', po_item_id: '', keterangan_non_po: '' });
    const qcModal = ref({ show: false, id: null, part_number: '', maxQty: 0, qty_ok: 0, keterangan_reject: '', loading: false });
    const suggests = ref({ masuk: [], keluar: [] });
    const loadingMasuk = ref(false);
    const loadingKeluar = ref(false);
    const newPart = ref({ model: '', commodity: '', part_name: '', part_number: '', supplier: '', plant: '', uniq: '', stock: 0, min_stock: 1, qty_per_box: '' });
    const openPOList = ref([]);
    const poList = ref([]);
    const poDetail = ref(null);
    // Progres PO (flat): qty terkirim / qty order seluruh part. Replacement tidak dihitung. 100% hanya kalau benar-benar semua terkirim.
    const poProgress = computed(() => {
      const items = poDetail.value?.items || [];
      const order = items.reduce((n, it) => n + (Number(it.qty_order) || 0), 0);
      const done = items.reduce((n, it) => n + Math.min(Number(it.qty_delivered) || 0, Number(it.qty_order) || 0), 0);
      const pct = order <= 0 ? 0 : (done >= order ? 100 : Math.floor(done / order * 100));
      return { pct, done, order };
    });
    const loadingPO = ref(false);
    const newPO = ref({ po_number: '', po_date: today(), customer_id: '', target_delivery: '', project: '', items: [{ part_number: '', part_name: '', qty_order: '', batches: [] }] });
    // Replacement: PO yang sudah ada pengiriman (termasuk yang closed). Keluar biasa: hanya PO yang belum closed.
    const isReplacement = computed(() => keluar.value.kategori_keluar === 'replacement');
    const keluarPoSource = computed(() => isReplacement.value
      ? poList.value.filter(po => po.items.some(it => it.qty_delivered > 0))
      : openPOList.value);
    const poItemsForSelectedPO = computed(() => {
      const po = keluarPoSource.value.find(p => p.id == keluar.value.po_id);
      if (!po) return [];
      return isReplacement.value ? po.items.filter(it => it.qty_delivered > 0) : po.items.filter(it => it.status !== 'closed');
    });
    // Sisa yang boleh dikirim: keluar biasa = sisa order; replacement = terkirim dikurangi yang sudah di-replace
    function poItemRemain(it) {
      return isReplacement.value ? (it.qty_delivered - (it.replacement_qty || 0)) : (it.qty_order - it.qty_delivered);
    }
    const keluarPoItemQuery = ref('');
    const poItemSuggests = ref([]);
    const selectedPOItem = computed(() => poItemsForSelectedPO.value.find(it => it.id == keluar.value.po_item_id) || null);
    function searchPOItemSuggest() {
      if (selectedPOItem.value && keluarPoItemQuery.value !== selectedPOItem.value.part_number) {
        keluar.value.po_item_id = '';
      }
      const q = (keluarPoItemQuery.value || '').toLowerCase();
      poItemSuggests.value = poItemsForSelectedPO.value.filter(it =>
        it.part_number.toLowerCase().includes(q) || it.part_name.toLowerCase().includes(q)
      );
    }
    function selectPOItem(it) {
      keluar.value.po_item_id = it.id;
      keluarPoItemQuery.value = it.part_number;
      poItemSuggests.value = [];
    }
    const loadingNewPart = ref(false);
    const partSearch = ref('');
    const partModelFilter = ref('');
    const partCommodityFilter = ref('');
    const partPlantFilter = ref('');
    const timeStr = ref('');
    const dateStr = ref('');
    const statBeforeQC = ref(0);
    const showArchivedParts = ref(false); // Daftar Part: tampilkan part yang diarsipkan
    const archivedParts = ref([]);
    const pendingQcCount = ref(0); // jumlah transaksi Masuk yang masih Before Check QC (nunggu di-approve)
    const statAfterQC = computed(() => partsList.value.reduce((sum, p) => sum + (p.stock || 0), 0));

    function updateTime() {
      const now = new Date();
      timeStr.value = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
      dateStr.value = now.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' });
    }
    setInterval(updateTime, 1000);
    updateTime();

    const isAdmin = computed(() => currentUser.value?.role === 'admin');
    const isPcd = computed(() => currentUser.value?.role === 'pcd');
    const canManage = computed(() => isAdmin.value || isPcd.value);
    const showAddPart = ref(false); // form Tambah Part Baru disembunyiin dulu, muncul pas tombol diklik
    const isMarketing = computed(() => currentUser.value?.role === 'marketing');
    const canApproveQc = computed(() => isAdmin.value || isMarketing.value || isPcd.value);
    const canSeePrice = computed(() => isAdmin.value || isMarketing.value);
    const canAddPart = computed(() => canManage.value || isMarketing.value);
    const canViewSJ = computed(() => isAdmin.value || isPcd.value || isMarketing.value);
    const poBelumClose = computed(() => poList.value.filter(po => po.status !== 'closed'));
    const poBelumCloseCount = computed(() => poBelumClose.value.length);
    const poClosedCount = computed(() => poList.value.filter(po => po.status === 'closed').length);
    const statOk = computed(() => partsList.value.filter(p => p.stock > p.min_stock).length);
    const statCrit = computed(() => partsList.value.filter(p => p.stock <= p.min_stock && p.stock > 0).length);
    const statEmpty = computed(() => partsList.value.filter(p => p.stock === 0).length);
    const statTotalReject = computed(() => partsList.value.reduce((sum, p) => sum + (p.total_reject || 0), 0));
    const kritisItems = computed(() => partsList.value.filter(p => p.stock <= p.min_stock && p.stock > 0));
    const habisItems = computed(() => partsList.value.filter(p => p.stock === 0));
    const partPlants = computed(() => [...new Set(partsList.value.map(p => p.plant).filter(Boolean))].sort());
    const partModels = computed(() => [...new Set(partsList.value.map(p => p.model).filter(Boolean))].sort());
    const partCommodities = computed(() => [...new Set(partsList.value.map(p => p.commodity).filter(Boolean))].sort());

    // Diagram donat dashboard (lihat js/pieChart.js)
    const { pieDim, pieMetric, pieHover, fmtPieNum, pieGroups, pieTotal, pieData, pieCenter, pieStats, renderPie, pieHighlight } = usePieChart({ partsList, page });

    // Filter + pagination Daftar Part (lihat js/partsPaging.js)
    const { applyPartFilters, filteredParts, tableParts, partPage, partPageSize, partTotal, partPageCount, pagedParts, partFrom, partTo, partPageNumbers } = usePartsPaging({ partsList, archivedParts, showArchivedParts, partSearch, partModelFilter, partCommodityFilter, partPlantFilter });

    const pageTitle = computed(() => ({ dashboard: 'Dashboard', input: 'Input Stock', po: 'Input PO', porekap: 'Rekap PO', partlist: 'Daftar Part', history: 'History Transaksi', sjhistory: 'History Surat Jalan', auditlog: 'Audit Trail', users: 'Kelola User' })[page.value] || '');
    const greeting = computed(() => {
      const h = new Date().getHours();
      return h < 11 ? 'Selamat Pagi' : h < 15 ? 'Selamat Siang' : h < 19 ? 'Selamat Sore' : 'Selamat Malam';
    });

    function applyTheme() { document.documentElement.setAttribute('data-theme', isDark.value ? 'dark' : ''); }
    function toggleTheme() { isDark.value = !isDark.value; localStorage.setItem('theme', isDark.value ? 'dark' : ''); applyTheme(); }
    applyTheme();

    async function apiFetch(endpoint, options = {}) {
      const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
      if (token.value) headers['Authorization'] = 'Bearer ' + token.value;
      const res = await fetch(API_URL + endpoint, { ...options, headers });
      if (res.status === 401) { logout(); return; }
      const data = await res.json();
      if (!res.ok) throw new Error(data.message || 'Error ' + res.status);
      return data;
    }

    function logout(reason) {
      if (token.value) apiFetch('/auth/logout', { method: 'POST' }).catch(() => {});
      clearSession();
      if (idleCheckTimer) clearInterval(idleCheckTimer);
      ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'].forEach(evt => {
        window.removeEventListener(evt, markActivity);
      });
      window.location.href = 'login.php' + (reason === 'idle' ? '?expired=1' : '');
    }
    let idleCheckTimer = null;

    function markActivity() {
      localStorage.setItem('lastActivity', Date.now().toString());
    }

    function checkIdle() {
      const last = parseInt(localStorage.getItem('lastActivity') || '0', 10);
      if (last && (Date.now() - last > SESSION_TIMEOUT_MS)) {
        showToast('Sesi Anda berakhir karena 30 menit tidak ada aktivitas.', 'error');
        logout('idle');
      }   
    }

    ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'].forEach(evt => {
      window.addEventListener(evt, markActivity, { passive: true });
    });
    idleCheckTimer = setInterval(checkIdle, 30 * 1000);


    async function loadAll() { await loadParts(); await loadDashboard(); }

    async function loadParts() {
      try { partsList.value = await apiFetch('/parts'); }
      catch (err) { showToast('Gagal load parts: ' + err.message, 'error'); }
    }

    async function loadDashboard() {
      try {
        const s = await apiFetch('/transactions/summary');
        statBeforeQC.value = s.before_qc_qty;
        pendingQcCount.value = s.before_qc_count;
      } catch {
        // Cadangan kalau backend belum punya /transactions/summary: hitung dari semua transaksi
        try {
          const hist = await apiFetch('/transactions');
          let bqc = 0, pendingRows = 0;
          hist.forEach(h => {
            if (h.type === 'masuk' && h.status_qc === 'Before Check QC') { bqc += h.qty_ok; pendingRows++; }
          });
          statBeforeQC.value = bqc;
          pendingQcCount.value = pendingRows;
        } catch {}
      }
      await loadChart();
    }

    async function loadChart() {
      try {
        const chartData = await apiFetch('/transactions/chart');
        await nextTick();
        const canvas = document.getElementById('myChart');
        if (!canvas) return;
        if (chartInstance.value) chartInstance.value.destroy();
        const labels = chartData.map(d => new Date(d.date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }));
        chartInstance.value = new Chart(canvas, {
          type: 'bar',
          data: {
            labels,
            datasets: [
              { label: 'Masuk', data: chartData.map(d => d.masuk), backgroundColor: 'rgba(47,179,68,0.8)', borderRadius: 6, borderSkipped: false },
              { label: 'Keluar', data: chartData.map(d => d.keluar), backgroundColor: 'rgba(214,57,57,0.8)', borderRadius: 6, borderSkipped: false }
            ]
          },
          options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { grid: { display: false }, ticks: { color: '#8892a4', font: { size: 11 } } }, y: { grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#8892a4', font: { size: 11 } } } } }
        });
      } catch {}
    }

    const auditFilter = ref({ action: '' });
    const activityLogs = ref([]);
    const loadingAuditLogs = ref(false);
    async function loadActivityLogs() {
      loadingAuditLogs.value = true;
      try {
        const params = new URLSearchParams();
        if (auditFilter.value.action) params.append('action', auditFilter.value.action);
        const res = await apiFetch('/activity-logs?' + params.toString());
        activityLogs.value = res.data || res; // jaga-jaga kalau backend return paginator (.data) atau array polos
      } catch (err) { showToast('Gagal load audit trail: ' + err.message, 'error'); }
      finally { loadingAuditLogs.value = false; }
    }

    const loadingExportAudit = ref(false);
    async function exportAuditExcel() {
      loadingExportAudit.value = true;
      try {
        const params = new URLSearchParams();
        if (auditFilter.value.action) params.append('action', auditFilter.value.action);
        const logs = await apiFetch('/activity-logs/export?' + params.toString());
        if (!logs.length) { showToast('Ga ada data untuk di-export!', 'error'); return; }

        const data = logs.map(l => ({
          'Waktu': formatDateTime(l.created_at),
          'User': l.user_name || '-',
          'Role': l.role || '-',
          'Aksi': l.action,
          'Deskripsi': l.description,
        }));
        const ws = XLSX.utils.json_to_sheet(data);
        ws['!cols'] = [{ wch: 20 }, { wch: 20 }, { wch: 14 }, { wch: 16 }, { wch: 60 }];
        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Audit Trail');
        XLSX.writeFile(wb, `audit-trail-${new Date().toISOString().split('T')[0]}.xlsx`);
        showToast('Excel berhasil didownload!');
      } catch (err) { showToast('Gagal export: ' + err.message, 'error'); }
      finally { loadingExportAudit.value = false; }
    }
    function goPage(p) {
      if (p === 'input' && !canManage.value) { showToast('Hanya admin yang bisa input transaksi!', 'error'); return; }
      if (p === 'po' && !isAdmin.value && !isMarketing.value && !isPcd.value) { showToast('Hanya admin/marketing/pcd yang bisa input PO!', 'error'); return; }
      if (p === 'auditlog' && !isAdmin.value) { showToast('Hanya admin yang bisa lihat audit trail!', 'error'); return; }
      if (p === 'users' && !isAdmin.value) { showToast('Hanya admin yang bisa kelola user!', 'error'); return; }
      if (p === 'sjhistory' && !canViewSJ.value) { showToast('Kamu tidak punya akses ke history surat jalan!', 'error'); return; }
      page.value = p;
      window.scrollTo(0, 0);
      document.querySelector('.main')?.scrollTo(0, 0);
      if (p === 'history') loadHistory();
      if (p === 'dashboard') nextTick(() => loadChart());
      if (p === 'porekap') loadPOList();
      if (p === 'auditlog') loadActivityLogs();
      if (p === 'sjhistory') loadSJHistory();
      if (p === 'users') loadUsers();
    }
    
    const poSuggests = ref({});
    function searchPOSuggest(idx) {
      const q = (newPO.value.items[idx].part_number || '').toLowerCase();
      if (!q) { poSuggests.value[idx] = []; return; }
      poSuggests.value[idx] = partsList.value.filter(p =>
        p.part_number.toLowerCase().includes(q) || p.part_name.toLowerCase().includes(q)
      ).slice(0, 10);
    }
    function selectPOPart(idx, part) {
      newPO.value.items[idx].part_number = part.part_number;
      newPO.value.items[idx].part_name = part.part_name;
      poSuggests.value[idx] = [];
    }

    function searchSuggest(type) {
      const q = (type === 'masuk' ? masuk.value.pn : keluar.value.pn).toLowerCase();
      if (!q) { suggests.value[type] = []; return; }
      suggests.value[type] = partsList.value.filter(p => p.part_number.toLowerCase().includes(q) || p.part_name.toLowerCase().includes(q)).slice(0, 10);
    }

    function selectPart(type, part) {
      if (type === 'masuk') { masuk.value.pn = part.part_number; masuk.value.model = part.model || ''; masuk.value.commodity = part.commodity; masuk.value.part_name = part.part_name; masuk.value.supplier = part.supplier || ''; suggests.value.masuk = []; }
      else { keluar.value.pn = part.part_number; keluar.value.model = part.model || ''; keluar.value.commodity = part.commodity; keluar.value.part_name = part.part_name; suggests.value.keluar = []; }
    }

    async function submitMasuk() {
      loadingMasuk.value = true;
      try {
        await apiFetch('/transactions', { method: 'POST', body: JSON.stringify({ part_number: masuk.value.pn, type: 'masuk', qty: parseInt(masuk.value.qty), date: masuk.value.date, status_qc: masuk.value.status_qc, keterangan: masuk.value.keterangan || null, supplier: masuk.value.supplier || null }) });
        showToast('Transaksi masuk berhasil disimpan!');
        masuk.value = { pn: '', model: '', commodity: '', part_name: '', qty: '', date: today(), status_qc: '', keterangan: '', supplier: '' };
        await loadParts(); loadDashboard();
      } catch (err) { showToast(err.message, 'error'); }
      finally { loadingMasuk.value = false; }
    }

    async function submitKeluar() {
      const viaPO = keluar.value.kategori_keluar === 'po' || isReplacement.value;
      if (viaPO) {
        if (!keluar.value.po_id || !keluar.value.po_item_id) { showToast('Pilih No. PO dan item part-nya dulu!', 'error'); return; }
        const item = poItemsForSelectedPO.value.find(it => it.id == keluar.value.po_item_id);
        const sisa = item ? poItemRemain(item) : 0;
        if (item && parseInt(keluar.value.qty) > sisa) {
          showToast(isReplacement.value ? 'Qty replacement melebihi batas (bisa di-replace: ' + sisa + ')!' : 'Qty keluar melebihi sisa PO (sisa: ' + sisa + ')!', 'error');
          return;
        }
        if (isReplacement.value && !(keluar.value.keterangan || '').trim()) { showToast('Alasan replacement wajib diisi di kolom Keterangan!', 'error'); return; }
      } else if (!keluar.value.keterangan_non_po) {
        showToast('Keterangan wajib diisi untuk keluar non-PO!', 'error'); return;
      }
      loadingKeluar.value = true;
      try {
        await apiFetch('/transactions', { method: 'POST', body: JSON.stringify({ part_number: keluar.value.pn, type: 'keluar', qty: parseInt(keluar.value.qty), date: keluar.value.date, status_qc: keluar.value.status_qc, keterangan: keluar.value.keterangan || null, tujuan: keluar.value.tujuan || null, kategori_keluar: keluar.value.kategori_keluar, po_item_id: viaPO ? keluar.value.po_item_id : null, keterangan_non_po: keluar.value.kategori_keluar === 'non_po' ? keluar.value.keterangan_non_po : null }) });
        showToast('Transaksi keluar berhasil disimpan!');
        keluar.value = { pn: '', model: '', commodity: '', part_name: '', qty: '', date: today(), status_qc: '', keterangan: '', tujuan: '', kategori_keluar: 'po', po_id: '', po_item_id: '', keterangan_non_po: '' };
        keluarPoItemQuery.value = ''; poItemSuggests.value = [];
        await loadParts(); loadDashboard(); loadOpenPOList(); loadPOList();
      } catch (err) { showToast(err.message, 'error'); }
      finally { loadingKeluar.value = false; }
    }

    async function submitTambahPart() {
      loadingNewPart.value = true;
      try {
        await apiFetch('/parts', { method: 'POST', body: JSON.stringify({ model: newPart.value.model || null, commodity: newPart.value.commodity, part_name: newPart.value.part_name, part_number: newPart.value.part_number, supplier: newPart.value.supplier || null, plant: (newPart.value.plant || '').trim() || null, uniq: (newPart.value.uniq || '').trim() || null, stock: parseInt(newPart.value.stock) || 0, min_stock: parseInt(newPart.value.min_stock) || 1, qty_per_box: parseInt(newPart.value.qty_per_box) || null }) });
        showToast('Part berhasil ditambahkan!');
        newPart.value = { model: '', commodity: '', part_name: '', part_number: '', supplier: '', plant: '', uniq: '', stock: 0, min_stock: 1, qty_per_box: '' };
        await loadParts(); loadDashboard();
      } catch (err) { showToast(err.message, 'error'); }
      finally { loadingNewPart.value = false; }
    }

    const partsColspan = computed(() => 12 + (canSeePrice.value ? 3 : 0) + ((canManage.value || canSeePrice.value) ? 1 : 0));

    const priceModal = ref({ show: false, loading: false, part: null, form: { price: '', price_valid_from: '', price_valid_until: '', tarikan_sales: '' } });
    function openPriceModal(p) {
      priceModal.value = {
        show: true, loading: false, part: p,
        form: {
          price: p.price ?? '',
          price_valid_from: p.price_valid_from ?? '',
          price_valid_until: p.price_valid_until ?? '',
          tarikan_sales: p.tarikan_sales ?? '',
        },
      };
    }
    async function submitPriceUpdate() {
      const f = priceModal.value.form;
      if (!f.price || !f.price_valid_from || !f.price_valid_until) { showToast('Price dan periode wajib diisi!', 'error'); return; }
      priceModal.value.loading = true;
      try {
        await apiFetch('/parts/' + priceModal.value.part.id + '/price', {
          method: 'PUT',
          body: JSON.stringify({
            price: parseFloat(f.price),
            price_valid_from: f.price_valid_from,
            price_valid_until: f.price_valid_until,
            tarikan_sales: f.tarikan_sales !== '' ? parseFloat(f.tarikan_sales) : null,
          }),
        });
        showToast('Price berhasil diupdate!');
        priceModal.value.show = false;
        await loadParts();
      } catch (err) { showToast(err.message, 'error'); }
      finally { priceModal.value.loading = false; }
    }

    const editPartModal = ref({ show: false, loading: false, part: null, form: { part_number: '', part_name: '', model: '', commodity: '', supplier: '', plant: '', uniq: '', min_stock: 1, qty_per_box: '' } });
    function openEditPartModal(p) {
      editPartModal.value = {
        show: true, loading: false, part: p,
        form: {
          part_number: p.part_number, part_name: p.part_name, model: p.model || '',
          commodity: p.commodity, supplier: p.supplier || '', plant: p.plant || '', uniq: p.uniq || '', min_stock: p.min_stock, qty_per_box: p.qty_per_box ?? '',
        },
      };
    }
    async function submitEditPart() {
      const f = editPartModal.value.form;
      if (!f.part_number || !f.part_name || !f.commodity) { showToast('Part Number, Part Name, dan Commodity wajib diisi!', 'error'); return; }
      editPartModal.value.loading = true;
      try {
        await apiFetch('/parts/' + editPartModal.value.part.id, {
          method: 'PUT',
          body: JSON.stringify({
            part_number: f.part_number, part_name: f.part_name, model: f.model || null,
            commodity: f.commodity, supplier: f.supplier || null, min_stock: parseInt(f.min_stock) || 1,
            qty_per_box: parseInt(f.qty_per_box) || null,
            uniq: (f.uniq || '').trim() || null,
            plant: (f.plant || '').trim() || null,
          }),
        });
        showToast('Part berhasil diupdate!');
        editPartModal.value.show = false;
        await loadParts();
      } catch (err) { showToast(err.message, 'error'); }
      finally { editPartModal.value.loading = false; }
    }
    function downloadPriceTemplate() {
      const wb = XLSX.utils.book_new();
      const data = [
        ['PART NUMBER', 'PRICE', 'BERLAKU DARI', 'BERLAKU SAMPAI', 'TARIKAN SALES'],
        ['71173-X7V30', 15000, '2026-08-07', '2026-11-09', 5000],
      ];
      const ws = XLSX.utils.aoa_to_sheet(data);
      ws['!cols'] = [{ wch: 20 }, { wch: 12 }, { wch: 14 }, { wch: 14 }, { wch: 14 }];
      XLSX.utils.book_append_sheet(wb, ws, 'Template Price');
      XLSX.writeFile(wb, 'template-update-harga-part.xlsx');
    }

    async function handleImportPriceExcel(e) {
      const file = e.target.files[0];
      if (!file) return;
      loadingImportPrice.value = true;
      try {
        const buf = await file.arrayBuffer();
        const wb = XLSX.read(buf, { type: 'array' });
        const ws = wb.Sheets[wb.SheetNames[0]];
        const rows = XLSX.utils.sheet_to_json(ws, { header: 1, raw: false, defval: '' });

        let headerRowIdx = -1;
        const col = {};
        for (let r = 0; r < rows.length; r++) {
          const cells = rows[r].map(c => String(c).trim().toUpperCase());
          const pnIdx = cells.indexOf('PART NUMBER');
          if (pnIdx !== -1) {
            headerRowIdx = r;
            col.pn = pnIdx;
            col.price = cells.indexOf('PRICE');
            col.from = cells.indexOf('BERLAKU DARI');
            col.until = cells.indexOf('BERLAKU SAMPAI');
            col.tarikan = cells.indexOf('TARIKAN SALES');
            break;
          }
        }
        if (headerRowIdx === -1) { showToast('Format Excel tidak dikenali. Pastikan ada kolom "PART NUMBER". Pakai tombol Template Price biar pas.', 'error'); return; }

        const items = [];
        const invalidRows = [];
        for (let r = headerRowIdx + 1; r < rows.length; r++) {
          const row = rows[r];
          const pn = row[col.pn] ? String(row[col.pn]).trim() : '';
          if (!pn) continue;

          const priceRaw = col.price !== -1 ? row[col.price] : '';
          const fromRaw = col.from !== -1 ? row[col.from] : '';
          const untilRaw = col.until !== -1 ? row[col.until] : '';
          const tarikanRaw = col.tarikan !== -1 ? row[col.tarikan] : '';

          const price = parseFloat(String(priceRaw).replace(/[^0-9.]/g, ''));
          const from = excelDateToISO(fromRaw);
          const until = excelDateToISO(untilRaw);
          const tarikan = tarikanRaw !== '' ? parseFloat(String(tarikanRaw).replace(/[^0-9.]/g, '')) : null;

          if (!price || isNaN(price) || !from || !until) { invalidRows.push(pn); continue; }
          items.push({ part_number: pn, price, price_valid_from: from, price_valid_until: until, tarikan_sales: (tarikan !== null && !isNaN(tarikan)) ? tarikan : null });
        }

        if (!items.length) { showToast('Tidak ada baris valid yang bisa diimport. Cek lagi kolom Price/Tanggal-nya.', 'error'); return; }

        const data = await apiFetch('/parts/import-price', { method: 'POST', body: JSON.stringify({ items }) });
        let msg = data.message;
        if (invalidRows.length) msg += ' | ' + invalidRows.length + ' baris dilewati (data tidak lengkap/format salah): ' + invalidRows.slice(0, 10).join(', ');
        showToast(msg);
        await loadParts();
      } catch (err) {
        showToast('Gagal import: ' + err.message, 'error');
      } finally {
        loadingImportPrice.value = false;
        e.target.value = '';
      }
    }

    // po -> js/po.js
    const { addPOItemRow, removePOItemRow, recalcItemQty, batchDateTemplate, addBatchDateTemplateRow, removeBatchDateTemplateRow, applyBatchDatesToAllItems, addBatchToItem, removeBatchFromItem, handleImportPOItems, submitPO, loadOpenPOList, loadPOList, poVisibleCount, poSearch, pendingApprovalCount, filteredPOList, visiblePOList, loadMorePO, onPOSearchInput, poDetailSearch, filteredPoDetailItems, viewPODetail, addPoItemForm, addPoItemSuggests, loadingAddPoItem, searchAddPoItemSuggest, selectAddPoItemPart, submitAddPoItem, removePOItem, loadingImportAddQty, handleImportAddQty, addQtyModal, openAddQtyModal, submitAddQty, reviseQtyModal, openReviseQtyModal, submitReviseQty, canApprovePO, loadingApprovePO, approvePO } = usePO({ apiFetch, isAdmin, isMarketing, isPcd, loadingImportPO, loadingPO, newPO, openPOList, partsList, poDetail, poList, showToast });
    async function handleImportFile(e) {
      const file = e.target.files[0];
      if (!file) return;

      loadingImport.value = true;
      const formData = new FormData();
      formData.append('file', file);

      try {
        const headers = {};
        if (token.value) headers['Authorization'] = 'Bearer ' + token.value;
        const res = await fetch(API_URL + '/parts/import', { method: 'POST', headers, body: formData });
        const data = await res.json();
        if (!res.ok) throw new Error(data.message || 'Import gagal');
        showToast(data.message || 'Import berhasil!');
        await loadParts(); loadDashboard();
      } catch (err) {
        showToast(err.message, 'error');
      } finally {
        loadingImport.value = false;
        e.target.value = '';
      }
    }

    async function deletePart(id) {
      if (!confirm('Hapus part ini?\n\nKalau part sudah pernah dipakai di PO atau History, part akan DIARSIPKAN (disembunyikan), bukan dihapus, supaya riwayatnya tetap utuh.')) return;
      try {
        const res = await apiFetch('/parts/' + id, { method: 'DELETE' });
        showToast(res.message || 'Part dihapus');
        await loadParts(); loadDashboard();
      } catch (err) { showToast(err.message, 'error'); }
    }

    async function loadArchivedParts() {
      try { archivedParts.value = await apiFetch('/parts?archived=1'); }
      catch (err) { showToast('Gagal load arsip: ' + err.message, 'error'); }
    }
    async function toggleArchivedParts() {
      showArchivedParts.value = !showArchivedParts.value;
      if (showArchivedParts.value) await loadArchivedParts();
    }
    async function restorePart(p) {
      if (!confirm(`Pulihkan part ${p.part_number}?\n\nPart akan muncul lagi di Daftar Part dan bisa dipakai di Input Stock / Input PO.`)) return;
      try {
        const res = await apiFetch('/parts/' + p.id + '/restore', { method: 'POST' });
        showToast(res.message || 'Part dipulihkan');
        await loadParts(); await loadArchivedParts(); loadDashboard();
      } catch (err) { showToast(err.message, 'error'); }
    }

    async function deleteHistory(id) {
      if (!confirm('Hapus transaksi ini?')) return;
      try { await apiFetch('/transactions/' + id, { method: 'DELETE' }); showToast('Transaksi dihapus'); selectedIds.value = selectedIds.value.filter(x => x !== id); await loadParts(); loadHistory(); loadDashboard(); }
      catch (err) { showToast(err.message, 'error'); }
    }

    function toggleSelectAll(e) {
      const pageIds = historyList.value.map(h => h.id);
      if (e.target.checked) selectedIds.value = [...new Set([...selectedIds.value, ...pageIds])];
      else selectedIds.value = selectedIds.value.filter(id => !pageIds.includes(id));
    }

    function openQcModal(h) {
      qcModal.value = { show: true, id: h.id, part_number: h.part_number, maxQty: h.qty, qty_ok: h.qty, keterangan_reject: '', loading: false };
    }

    async function submitQcModal() {
      qcModal.value.loading = true;
      try {
        await apiFetch('/transactions/' + qcModal.value.id + '/approve-qc', {
          method: 'POST',
          body: JSON.stringify({
            qty_ok: parseInt(qcModal.value.qty_ok) || 0,
            keterangan_reject: qcModal.value.keterangan_reject || null,
          })
        });
        showToast('QC berhasil di-approve!');
        qcModal.value.show = false;
        await loadHistory(); loadParts(); loadDashboard();
      } catch (err) {
        showToast(err.message, 'error');
      } finally {
        qcModal.value.loading = false;
      }
    }

    // suratJalan -> js/suratJalan.js
    const { sjHistory, sjHistorySearch, qcBadgeCount, sjBelumKembaliCount, filteredSJHistory, loadingSJHistory, loadSJHistory, downloadSJAgain, deleteSJ, previewSJ, sjEditModal, openSJEdit, submitSJEdit, returnModal, openReturnModal, submitReturn, cancelReturn, closeSJPreview, loadingPendingSJ, createSJForPO, openSJModal, downloadSJ, submitSJModal, quickDownloadSJ, sjPlantInfo, sjPlantSingle, sjPlantMixed, pickSjPlant } = useSuratJalan({ apiFetch, canApproveQc, isAdmin, isPcd, loadPOList, pendingQcCount, poList, selectedIds, showToast, sjModal, sjPreview, token });
    // Tautkan Surat Jalan ke PO (SJ dibuat sebelum PO customer terbit) -> js/poLink.js
    const { sjOnlyNoPo, sjNoPoCount, sjRows, linkablePOs, isReplMode, linkCanSubmit, linkModal, openLinkModal, setLinkMode, onLinkPoChange, toggleLinkPart, submitLinkPO } = usePoLink({ apiFetch, showToast, poList, poDetail, sjHistory, filteredSJHistory, loadSJHistory, loadPOList, loadOpenPOList, viewPODetail });
    // Label per PO (Rekap PO) -> js/poLabel.js
    const { poLabelModal, poLabelBadge, openPoLabelModal, setPoLabelMode, submitPoLabel, poLabelTotalTags, poLabelTotalPages, poLabelUnfilled, poLabelAllChecked, togglePoLabelRow, togglePoLabelAll } = usePoLabel({ apiFetch, showToast, token, poDetail, loadPOList, viewPODetail });
    // Out beberapa part dari Detail PO -> js/poOut.js
    const { poOutChecked, poOutModal, canPoOut, isReadyRow, poOutCount, allReadyChecked, togglePoOutRow, togglePoOutAll, openPoOutModal, submitPoOut } = usePoOut({ apiFetch, showToast, canManage, poDetail, filteredPoDetailItems, viewPODetail, loadPOList, loadOpenPOList, loadParts, loadDashboard });
    // Kelola User (admin) -> js/users.js
    const { users, loadingUsers, userSearch, ROLE_OPTIONS, roleLabel, isSelf, filteredUsers, activeUserCount, loadUsers, userModal, openAddUser, openEditUser, submitUser, resetModal, openResetPassword, submitResetPassword, toggleUserActive } = useUsers({ apiFetch, showToast, currentUser });
    // exportsXls -> js/exportsXls.js
    const { exportCSV, loadingExportPO, exportSinglePODetail, exportPORekap, exportExcelStok } = useExports({ apiFetch, canSeePrice, partsList, poDetail, showToast });
    function shareWA(h) {
      const tipe = h.type === 'masuk' ? '📥 *BARANG MASUK*' : '📤 *BARANG KELUAR*';
      const ket = h.type === 'masuk' ? (h.supplier ? '🏭 Supplier : ' + h.supplier : '') : (h.tujuan ? '🎯 Tujuan   : ' + h.tujuan : '');
      const qc = h.status_qc ? '\n✅ QC      : ' + h.status_qc : '';
      const note = h.keterangan ? '\n📌 Ket     : ' + h.keterangan : '';
      const by = h.input_by ? '\n👤 By      : ' + h.input_by : '';
      const time = h.time ? ' ' + h.time : '';
      const msg = tipe + '\n' + '━━━━━━━━━━━━━━━━━━\n' + '🔢 PN      : ' + h.part_number + '\n' + '📝 Nama    : ' + h.part_name + '\n' + '📦 Qty     : ' + h.qty_ok + ' pcs\n' + '📅 Tgl     : ' + h.date + time + (ket ? '\n' + ket : '') + qc + note + by + '\n' + '━━━━━━━━━━━━━━━━━━\n' + '_Control Stock App_';
      window.open('https://wa.me/?text=' + encodeURIComponent(msg), '_blank');
    }

    onMounted(() => { masuk.value.date = today(); keluar.value.date = today(); loadAll(); loadOpenPOList(); loadPOList(); if (token.value && (isAdmin.value || isPcd.value)) loadSJHistory(); });

    return {
      poOutChecked, poOutModal, canPoOut, isReadyRow, poOutCount, allReadyChecked, togglePoOutRow, togglePoOutAll, openPoOutModal, submitPoOut,
      poLabelModal, poLabelBadge, openPoLabelModal, setPoLabelMode, submitPoLabel, poLabelTotalTags, poLabelTotalPages, poLabelUnfilled, poLabelAllChecked, togglePoLabelRow, togglePoLabelAll,
      users, loadingUsers, userSearch, ROLE_OPTIONS, roleLabel, isSelf, filteredUsers, activeUserCount, userModal, openAddUser, openEditUser, submitUser, resetModal, openResetPassword, submitResetPassword, toggleUserActive,
      token, currentUser, isDark, page, inputTab, partsList, historyList, toast,
      setHistoryRange, resetHistoryFilter, historyFilterActive,
      historyPage, historyPageSize, historyTotal, historyLastPage, historyFrom, historyTo, historyPageNumbers, onHistorySearchInput, onHistoryFilterChange, onHistorySizeChange, goHistoryPage,
      masuk, keluar, suggests, loadingMasuk, loadingKeluar,
      newPart, loadingNewPart, partSearch, partModelFilter, partCommodityFilter, partPlantFilter, partPlants, sjPlantInfo, sjPlantSingle, sjPlantMixed, pickSjPlant, historyFilter, partsColspan,
      auditFilter, activityLogs, loadingAuditLogs, loadActivityLogs, formatDateTime,
      sjHistory, sjHistorySearch, filteredSJHistory, sjBelumKembaliCount, loadingSJHistory, loadSJHistory, downloadSJAgain, deleteSJ, sjPreview, previewSJ, closeSJPreview, returnModal, openReturnModal, submitReturn, cancelReturn, sjEditModal, openSJEdit, submitSJEdit,
      loadingExportAudit, exportAuditExcel,
      priceModal, openPriceModal, submitPriceUpdate, editPartModal, openEditPartModal, submitEditPart, formatRupiah, formatDate,
      importPriceFileInput, loadingImportPrice, handleImportPriceExcel, downloadPriceTemplate,
      timeStr, dateStr, statBeforeQC, statAfterQC, pendingQcCount, qcBadgeCount,
      isAdmin, isMarketing, isPcd, canApproveQc, canManage, showAddPart, pieDim, pieMetric, pieData, pieHover, pieCenter, pieStats, pieHighlight, canSeePrice, canAddPart, canViewSJ, statOk, statCrit, statEmpty, statTotalReject, kritisItems, habisItems,
      poBelumClose, poBelumCloseCount, poClosedCount,
      partModels, partCommodities, filteredParts, tableParts, pagedParts, partPage, partPageSize, partTotal, partPageCount, partFrom, partTo, partPageNumbers, showArchivedParts, archivedParts, toggleArchivedParts, restorePart, pageTitle, greeting,
      openPOList, poList, pendingApprovalCount, filteredPOList, visiblePOList, poVisibleCount, poSearch, onPOSearchInput, loadMorePO, poDetail, poDetailSearch, filteredPoDetailItems, loadingPO, newPO, poItemsForSelectedPO,
      keluarPoItemQuery, poItemSuggests, selectedPOItem, searchPOItemSuggest, selectPOItem, keluarPoSource, isReplacement, poItemRemain,
      logout, toggleTheme, goPage, searchSuggest, selectPart, poSuggests, searchPOSuggest, selectPOPart,
      submitMasuk, submitKeluar, submitTambahPart,
      addPOItemRow, removePOItemRow, recalcItemQty, addBatchToItem, removeBatchFromItem, batchDateTemplate, addBatchDateTemplateRow, removeBatchDateTemplateRow, applyBatchDatesToAllItems, submitPO, loadOpenPOList, loadPOList, viewPODetail, poProgress, poStatusBadge, poItemRemark,
      addPoItemForm, addPoItemSuggests, loadingAddPoItem, searchAddPoItemSuggest, selectAddPoItemPart, submitAddPoItem, removePOItem, addQtyModal, openAddQtyModal, submitAddQty, reviseQtyModal, openReviseQtyModal, submitReviseQty, loadingImportAddQty, handleImportAddQty,
      poApprovalBadge, canApprovePO, approvePO, loadingApprovePO,
      deletePart, deleteHistory, exportCSV, exportExcelStok, loadHistory, shareWA,
      exportPORekap, exportSinglePODetail, loadingExportPO,
      importFileInput, loadingImport, handleImportFile,
      importPOFileInput, loadingImportPO, handleImportPOItems,
      selectedIds, sjModal, allSelected, toggleSelectAll, openSJModal, submitSJModal, quickDownloadSJ,
      loadingPendingSJ, createSJForPO,
      qcModal, openQcModal, submitQcModal,
      sjOnlyNoPo, sjNoPoCount, sjRows, linkablePOs, isReplMode, linkCanSubmit, linkModal, openLinkModal, setLinkMode, onLinkPoChange, toggleLinkPart, submitLinkPO,
    };
  }
}).mount('#app');