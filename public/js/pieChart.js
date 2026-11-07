// Diagram donat dashboard: sebaran stok per Model / per Commodity.
// Perlu Chart.js (dimuat lewat <script> di app.php) dan data partsList dari main.js.
import { ref, computed, watch, nextTick } from 'vue';

export function usePieChart({ partsList, page }) {
  // ===== Diagram donat: sebaran per Model / per Commodity =====
  const pieDim = ref('model');       // 'model' | 'commodity'
  const pieMetric = ref('stock');    // 'stock' (total pcs) | 'parts' (jumlah part)
  const pieHover = ref(null);
  const PIE_COLORS = ['#06b6d4', '#8b5cf6', '#22c55e', '#f59e0b', '#ef4444', '#3b82f6', '#ec4899', '#14b8a6'];
  const PIE_OTHER = '#94a3b8';
  let pieChart = null; // sengaja bukan ref(), biar instance Chart.js gak dibungkus reactive Vue
  const fmtPieNum = (n) => Number(n || 0).toLocaleString('id-ID');

  // Semua grup (belum dipotong), urut dari terbesar. Part tanpa model/commodity masuk grup "Tanpa ...".
  const pieGroups = computed(() => {
    const dim = pieDim.value, metric = pieMetric.value;
    const emptyLabel = dim === 'model' ? 'Tanpa Model' : 'Tanpa Commodity';
    const map = new Map();
    partsList.value.forEach(p => {
      const key = String(p[dim] || '').trim() || emptyLabel;
      const add = metric === 'parts' ? 1 : (parseInt(p.stock) || 0);
      map.set(key, (map.get(key) || 0) + add);
    });
    return [...map.entries()].map(([label, value]) => ({ label, value })).filter(r => r.value > 0).sort((a, b) => b.value - a.value);
  });
  const pieTotal = computed(() => pieGroups.value.reduce((sum, r) => sum + r.value, 0));
  // Yang ditampilin: 8 terbesar, sisanya digabung jadi "Lainnya".
  const pieData = computed(() => {
    let rows = pieGroups.value;
    const MAX = 8;
    if (rows.length > MAX + 1) {
      const rest = rows.slice(MAX);
      rows = [...rows.slice(0, MAX), { label: `Lainnya (${rest.length})`, value: rest.reduce((sum, r) => sum + r.value, 0), other: true }];
    }
    const total = pieTotal.value;
    return rows.map((r, i) => ({ ...r, pct: total ? (r.value / total) * 100 : 0, color: r.other ? PIE_OTHER : PIE_COLORS[i % PIE_COLORS.length] }));
  });
  const pieCenter = computed(() => {
    const r = pieHover.value !== null ? pieData.value[pieHover.value] : null;
    if (r) return { value: fmtPieNum(r.value), label: r.label, sub: (r.pct < 1 ? '<1' : Math.round(r.pct)) + '% DARI TOTAL', color: r.color };
    return { value: fmtPieNum(pieTotal.value), label: pieMetric.value === 'stock' ? 'TOTAL STOK (PCS)' : 'TOTAL PART', sub: '', color: null };
  });
  const pieStats = computed(() => {
    const g = pieGroups.value, total = pieTotal.value;
    if (!g.length) return { tracked: 0, topShare: '0%', largest: '-', avg: '0' };
    return { tracked: g.length, topShare: Math.round((g[0].value / total) * 100) + '%', largest: g[0].label, avg: fmtPieNum(Math.round(total / g.length)) };
  });

  async function renderPie() {
    await nextTick();
    const canvas = document.getElementById('pieChart');
    if (pieChart) { pieChart.destroy(); pieChart = null; }
    if (!canvas || !pieData.value.length) return;
    pieChart = new Chart(canvas, {
      type: 'doughnut',
      data: {
        labels: pieData.value.map(r => r.label),
        datasets: [{ data: pieData.value.map(r => r.value), backgroundColor: pieData.value.map(r => r.color), borderWidth: 0, spacing: 3, borderRadius: 4, hoverOffset: 8 }],
      },
      options: {
        cutout: '68%', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: { enabled: false } },
        onHover: (evt, els) => { pieHover.value = els.length ? els[0].index : null; },
      },
    });
  }
  function pieHighlight(i) {
    pieHover.value = i;
    if (!pieChart) return;
    pieChart.setActiveElements(i === null ? [] : [{ datasetIndex: 0, index: i }]);
    pieChart.update('none');
  }
  watch([pieData, page], () => { pieHover.value = null; if (page.value === 'dashboard') renderPie(); });

  return { pieDim, pieMetric, pieHover, fmtPieNum, pieGroups, pieTotal, pieData, pieCenter, pieStats, renderPie, pieHighlight };
}