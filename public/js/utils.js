// Fungsi bantu murni (tidak menyimpan state, tidak tergantung Vue).
// Dipakai oleh main.js lewat: import { ... } from './utils.js'

export const today = () => new Date().toISOString().split('T')[0];

export function fmtYmd(d) {
  return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

export function formatDateTime(d) {
  if (!d) return '-';
  return new Date(d).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function formatRupiah(v) {
  const n = parseFloat(v);
  if (isNaN(n)) return '-';
  return 'Rp ' + n.toLocaleString('id-ID', { maximumFractionDigits: 0 });
}
export function formatDate(d) {
  if (!d) return '-';
  return new Date(d).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

export function excelDateToISO(v) {
  if (v === null || v === undefined || v === '') return null;
  if (typeof v === 'number') {
    const d = new Date(Math.round((v - 25569) * 86400 * 1000));
    return isNaN(d.getTime()) ? null : d.toISOString().split('T')[0];
  }
  const s = String(v).trim();
  let m = s.match(/^(\d{4})-(\d{1,2})-(\d{1,2})/);
  if (m) return `${m[1]}-${m[2].padStart(2,'0')}-${m[3].padStart(2,'0')}`;
  m = s.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
  if (m) return `${m[3]}-${m[2].padStart(2,'0')}-${m[1].padStart(2,'0')}`;
  const d = new Date(s);
  return isNaN(d.getTime()) ? null : d.toISOString().split('T')[0];
}

export function poStatusBadge(status) {
  if (status === 'closed') return { bg: 'var(--bg-success, #e1f5ee)', color: '#0f6e56', label: 'Closed' };
  if (status === 'partial') return { bg: 'var(--bg-warning, #faeeda)', color: '#854f0b', label: 'Partial' };
  return { bg: 'var(--bg-danger, #fcebeb)', color: '#a32d2d', label: 'Open' };
}

export function poApprovalBadge(stage) {
  const map = {
    delivery: { bg: 'var(--bg-danger, #fcebeb)', color: '#a32d2d', label: 'Belum Delivery' },
    mkt1:     { bg: 'var(--bg-warning, #faeeda)', color: '#854f0b', label: 'Menunggu MKT' },
    pcd:      { bg: 'var(--bg-warning, #faeeda)', color: '#854f0b', label: 'Menunggu PCD' },
    mkt2:     { bg: 'var(--bg-warning, #faeeda)', color: '#854f0b', label: 'Menunggu MKT (Final)' },
    completed:{ bg: 'var(--bg-success, #e1f5ee)', color: '#0f6e56', label: 'Selesai' },
  };
  return map[stage] || map.delivery;
}

