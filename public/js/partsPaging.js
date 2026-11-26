// Filter + pagination Daftar Part (dikerjakan di tampilan; semua part diunduh sekali).
import { ref, computed, watch } from 'vue';

export function usePartsPaging({ partsList, archivedParts, showArchivedParts, partSearch, partModelFilter, partCommodityFilter, partPlantFilter }) {
  function applyPartFilters(list) {
    const s = partSearch.value.toLowerCase();
    const m = partModelFilter.value.toLowerCase();
    const c = partCommodityFilter.value.toLowerCase();
    const pl = partPlantFilter.value;
    return list.filter(p =>
      (!s || p.part_number.toLowerCase().includes(s) || p.part_name.toLowerCase().includes(s) || (p.uniq || '').toLowerCase().includes(s) || (p.commodity || '').toLowerCase().includes(s)) &&
      (!m || (p.model || '').toLowerCase() === m) &&
      (!c || (p.commodity || '').toLowerCase() === c) &&
      (!pl || (pl === '__none__' ? !p.plant : p.plant === pl))
    );
  }
  const filteredParts = computed(() => applyPartFilters(partsList.value));
  // Isi tabel Daftar Part: part aktif, atau part yang diarsipkan kalau toggle arsip dinyalakan
  const tableParts = computed(() => showArchivedParts.value ? applyPartFilters(archivedParts.value) : filteredParts.value);

  // ---------- Pagination Daftar Part (di tampilan; semua data tetap diunduh sekali) ----------
  const partPage = ref(1);
  const partPageSize = ref(25);
  const partTotal = computed(() => tableParts.value.length);
  const partPageCount = computed(() => Math.max(1, Math.ceil(partTotal.value / partPageSize.value)));
  const pagedParts = computed(() => {
    const start = (partPage.value - 1) * partPageSize.value;
    return tableParts.value.slice(start, start + partPageSize.value);
  });
  const partFrom = computed(() => partTotal.value ? (partPage.value - 1) * partPageSize.value + 1 : 0);
  const partTo = computed(() => Math.min(partPage.value * partPageSize.value, partTotal.value));
  // Nomor halaman yang ditampilkan: pertama, terakhir, dan sekitar halaman aktif (sisanya "...")
  const partPageNumbers = computed(() => {
    const total = partPageCount.value, cur = partPage.value;
    const nums = [...new Set([1, total, cur - 1, cur, cur + 1])].filter(n => n >= 1 && n <= total).sort((a, b) => a - b);
    const out = [];
    nums.forEach((n, i) => { if (i > 0 && n - nums[i - 1] > 1) out.push('…'); out.push(n); });
    return out;
  });
  // Cari/filter/ganti ukuran halaman/toggle arsip -> balik ke halaman 1
  watch([partSearch, partModelFilter, partCommodityFilter, partPlantFilter, partPageSize, showArchivedParts], () => { partPage.value = 1; });
  // Kalau data menyusut (misal habis hapus/arsip) dan halaman aktif kelewat, mundur ke halaman terakhir
  watch(partPageCount, (c) => { if (partPage.value > c) partPage.value = c; });

  return { applyPartFilters, filteredParts, tableParts, partPage, partPageSize, partTotal, partPageCount, pagedParts, partFrom, partTo, partPageNumbers };
}