// History Transaksi: filter, pencarian, dan pagination (data dipaginasi di server).
// apiFetch dan showToast dikirim dari main.js supaya file ini tidak perlu tahu soal login/token.
import { ref, computed } from 'vue';
import { fmtYmd } from './utils.js?v=42';

export function useHistoryPaging({ apiFetch, showToast }) {
  const historyList = ref([]);
  // Pagination History (di server)
  const historyPage = ref(1);
  const historyPageSize = ref(25);
  const historyTotal = ref(0);
  const historyLastPage = ref(1);
  const historyFilter = ref({ type: '', search: '', status_qc: '', plant: '', date_from: '', date_to: '' });

  let historyReqId = 0;
  let historySearchTimer = null;

  async function loadHistory() {
    const reqId = ++historyReqId; // abaikan respons lama kalau ada request yang lebih baru
    try {
      const params = new URLSearchParams();
      if (historyFilter.value.type) params.append('type', historyFilter.value.type);
      if (historyFilter.value.search) params.append('search', historyFilter.value.search);
      if (historyFilter.value.status_qc) params.append('status_qc', historyFilter.value.status_qc);
      if (historyFilter.value.plant) params.append('plant', historyFilter.value.plant);
      if (historyFilter.value.date_from) params.append('date_from', historyFilter.value.date_from);
      if (historyFilter.value.date_to) params.append('date_to', historyFilter.value.date_to);
      params.append('page', historyPage.value);
      params.append('per_page', historyPageSize.value);
      const res = await apiFetch('/transactions?' + params.toString());
      if (reqId !== historyReqId) return;

      if (Array.isArray(res)) {
        // Backend lama (belum paginasi): semua data datang sekaligus. Yang Before Check QC naik ke atas.
        const isPendingQc = (h) => h.type === 'masuk' && h.status_qc === 'Before Check QC';
        historyList.value = [...res].sort((a, b) => (isPendingQc(b) ? 1 : 0) - (isPendingQc(a) ? 1 : 0));
        historyTotal.value = res.length;
        historyLastPage.value = 1;
        historyPage.value = 1;
        return;
      }

      // Halaman aktif kelewat (misal habis hapus transaksi) -> mundur ke halaman terakhir
      if (res.last_page > 0 && historyPage.value > res.last_page) {
        historyPage.value = res.last_page;
        return loadHistory();
      }
      historyList.value = res.data;
      historyTotal.value = res.total;
      historyLastPage.value = res.last_page || 1;
    } catch (err) { showToast('Gagal load history: ' + err.message, 'error'); }
  }

  // Ketik di kolom cari: tunggu berhenti mengetik sebentar, lalu balik ke halaman 1
  function onHistorySearchInput() {
    clearTimeout(historySearchTimer);
    historySearchTimer = setTimeout(() => { historyPage.value = 1; loadHistory(); }, 300);
  }
  // Tombol cepat tanggal: today | 7d | month | lastmonth | all
  function setHistoryRange(kind) {
    const now = new Date();
    let from = '', to = '';
    if (kind === 'today') { from = to = fmtYmd(now); }
    else if (kind === '7d') { const d = new Date(now); d.setDate(d.getDate() - 6); from = fmtYmd(d); to = fmtYmd(now); }
    else if (kind === 'month') { from = fmtYmd(new Date(now.getFullYear(), now.getMonth(), 1)); to = fmtYmd(now); }
    else if (kind === 'lastmonth') { from = fmtYmd(new Date(now.getFullYear(), now.getMonth() - 1, 1)); to = fmtYmd(new Date(now.getFullYear(), now.getMonth(), 0)); }
    historyFilter.value.date_from = from;
    historyFilter.value.date_to = to;
    onHistoryFilterChange();
  }
  function resetHistoryFilter() {
    historyFilter.value = { type: '', search: '', status_qc: '', plant: '', date_from: '', date_to: '' };
    onHistoryFilterChange();
  }
  const historyFilterActive = computed(() => { const f = historyFilter.value; return !!(f.type || f.search || f.status_qc || f.plant || f.date_from || f.date_to); });
  function onHistoryFilterChange() { historyPage.value = 1; loadHistory(); }
  function onHistorySizeChange() { historyPage.value = 1; loadHistory(); }
  function goHistoryPage(n) {
    if (n < 1 || n > historyLastPage.value || n === historyPage.value) return;
    historyPage.value = n;
    loadHistory();
  }
  const historyFrom = computed(() => historyTotal.value ? (historyPage.value - 1) * historyPageSize.value + 1 : 0);
  const historyTo = computed(() => Math.min(historyPage.value * historyPageSize.value, historyTotal.value));
  const historyPageNumbers = computed(() => {
    const total = historyLastPage.value, cur = historyPage.value;
    const nums = [...new Set([1, total, cur - 1, cur, cur + 1])].filter(n => n >= 1 && n <= total).sort((a, b) => a - b);
    const out = [];
    nums.forEach((n, i) => { if (i > 0 && n - nums[i - 1] > 1) out.push('…'); out.push(n); });
    return out;
  });

  return { historyList, historyPage, historyPageSize, historyTotal, historyLastPage, historyFilter, loadHistory, onHistorySearchInput, setHistoryRange, resetHistoryFilter, historyFilterActive, onHistoryFilterChange, onHistorySizeChange, goHistoryPage, historyFrom, historyTo, historyPageNumbers };
}