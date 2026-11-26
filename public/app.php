<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Control Stock — Inventory System</title>

  <!-- Cegah flash konten mentah {{ }} sebelum Vue selesai mounting -->
  <style>[v-cloak] { display: none !important; } .only-mobile { display: none; } @media (max-width: 768px) { .only-mobile { display: flex; } } .dash-split { display: grid; grid-template-columns: minmax(0,1fr) minmax(0,1fr); gap: 16px; margin-bottom: 16px; align-items: stretch; } @media (max-width: 900px) { .dash-split { grid-template-columns: minmax(0,1fr); } }</style>

  <!-- Favicon -->
  <link rel="icon" type="image/x-icon" href="favicon.ico">
  <link rel="icon" type="image/png" href="bti.png">

  <!-- Tabler CSS -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/tabler/1.0.0-beta20/css/tabler.min.css">
  <!-- Tabler Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@2.47.0/tabler-icons.min.css">
  <!-- Google Fonts -->
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <!-- App CSS (dulu inline <style>, sekarang file terpisah) -->
  <link rel="stylesheet" href="css/app.css?v=3">
  <!-- Chart.js -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
  <!-- SheetJS -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
  <!-- Vue 3 (ESM build, biar main.js bisa pake import/export) -->
  <script type="importmap">
  {
    "imports": {
      "vue": "https://cdn.jsdelivr.net/npm/vue@3.4.21/dist/vue.esm-browser.prod.js"
    }
  }
  </script>
</head>
<body>

<div id="app" v-cloak>

  <!-- TOAST -->
  <div class="toast-wrap" v-if="toast.show">
    <div class="toast" :class="'toast-' + toast.type">
      <i :class="toast.type === 'success' ? 'ti ti-circle-check' : 'ti ti-alert-circle'"></i>
      {{ toast.msg }}
    </div>
  </div>

  <div class="app-layout">

    <!-- SIDEBAR -->
    <nav class="sidebar">
      <div class="sidebar-brand">
        <img src="bti.png" alt="Logo" onerror="this.style.display='none'">
        <small>New Project Inventory System</small>
      </div>
      <div class="nav-section">
        <div class="nav-section-label">Menu Utama</div>
        <button class="nav-link" :class="{active: page==='dashboard'}" @click="goPage('dashboard')">
          <i class="ti ti-layout-dashboard"></i> Dashboard
        </button>
        <button class="nav-link" :class="{active: page==='input'}" @click="goPage('input')" v-if="canManage">
          <i class="ti ti-circle-plus"></i> Input Stock
        </button>
        <button class="nav-link" :class="{active: page==='po'}" @click="goPage('po')" v-if="isAdmin || isMarketing || isPcd">
          <i class="ti ti-file-invoice"></i> Input PO
        </button>
        <button class="nav-link" :class="{active: page==='porekap'}" @click="goPage('porekap')">
          <i class="ti ti-list-details"></i> Rekap PO
          <span v-if="pendingApprovalCount > 0" style="background:#ef4444;color:#fff;border-radius:999px;padding:1px 7px;font-size:11px;margin-left:6px;font-weight:700;">{{ pendingApprovalCount }}</span>
        </button>
        <button class="nav-link" :class="{active: page==='partlist'}" @click="goPage('partlist')">
          <i class="ti ti-box"></i> Daftar Part
        </button>
        <button class="nav-link" :class="{active: page==='history'}" @click="goPage('history')">
          <i class="ti ti-history"></i> History
          <span v-if="qcBadgeCount > 0" style="background:#ef4444;color:#fff;border-radius:999px;padding:1px 7px;font-size:11px;margin-left:6px;font-weight:700;" title="Barang masuk yang menunggu Check QC">{{ qcBadgeCount }}</span>
        </button>
        <button class="nav-link" :class="{active: page==='sjhistory'}" @click="goPage('sjhistory')" v-if="canViewSJ">
          <i class="ti ti-truck-delivery"></i> History Surat Jalan
          <span v-if="sjBelumKembaliCount > 0" style="background:#ef4444;color:#fff;border-radius:999px;padding:1px 7px;font-size:11px;margin-left:6px;font-weight:700;" title="Surat Jalan yang belum kembali">{{ sjBelumKembaliCount }}</span>
        </button>
        <button class="nav-link" :class="{active: page==='auditlog'}" @click="goPage('auditlog')" v-if="isAdmin">
          <i class="ti ti-shield-lock"></i> Audit Trail
        </button>
        <button class="nav-link" :class="{active: page==='users'}" @click="goPage('users')" v-if="isAdmin">
          <i class="ti ti-users"></i> Kelola User
        </button>
      </div>
      <div class="nav-section" style="margin-top:8px;">
        <div class="nav-section-label">Tools</div>
        <button class="nav-link" @click="exportCSV">
          <i class="ti ti-file-spreadsheet"></i> Export History Excel
        </button>
        <button class="nav-link" @click="exportExcelStok">
          <i class="ti ti-file-spreadsheet"></i> Export Stok Excel
        </button>
      </div>
      <div class="sidebar-footer">
        <button class="nav-link" style="color:var(--danger);" @click="logout">
          <i class="ti ti-logout"></i> Logout
        </button>
      </div>
    </nav>

    <!-- MAIN -->
    <div class="main">

      <!-- TOPBAR -->
      <div class="topbar">
        <div>
          <div class="topbar-title">{{ pageTitle }}</div>
          <div class="greeting">{{ greeting }}, {{ currentUser?.name || '' }}! 👋</div>
        </div>
        <div class="topbar-right">
          <div class="datetime-pill">
            <div class="time">{{ timeStr }}</div>
            <div class="date">{{ dateStr }}</div>
          </div>
          <span class="role-badge">{{ currentUser?.role || 'user' }}</span>
          <button class="icon-btn" @click="toggleTheme" :title="isDark ? 'Light Mode' : 'Dark Mode'">
            <i :class="isDark ? 'ti ti-sun' : 'ti ti-moon'"></i>
          </button>
          <button class="icon-btn" @click="logout" title="Logout" style="color:var(--danger);">
            <i class="ti ti-logout"></i>
          </button>
        </div>
      </div>

      <!-- DASHBOARD -->
      <div class="page" v-if="page==='dashboard'">
        <div class="stats-grid">
          <div class="stat-card"><div class="stat-icon blue"><i class="ti ti-box"></i></div><div class="stat-body"><div class="label">Total Part</div><div class="value">{{ partsList.length }}</div></div></div>
          <div class="stat-card"><div class="stat-icon green"><i class="ti ti-circle-check"></i></div><div class="stat-body"><div class="label">Stok OK</div><div class="value">{{ statOk }}</div></div></div>
          <div class="stat-card"><div class="stat-icon orange"><i class="ti ti-alert-triangle"></i></div><div class="stat-body"><div class="label">Kritis</div><div class="value">{{ statCrit }}</div></div></div>
          <div class="stat-card"><div class="stat-icon red"><i class="ti ti-alert-circle"></i></div><div class="stat-body"><div class="label">Habis</div><div class="value">{{ statEmpty }}</div></div></div>
          <div class="stat-card"><div class="stat-icon cyan"><i class="ti ti-clock"></i></div><div class="stat-body"><div class="label">Before QC</div><div class="value">{{ statBeforeQC }}</div></div></div>
          <div class="stat-card"><div class="stat-icon purple"><i class="ti ti-check"></i></div><div class="stat-body"><div class="label">After QC</div><div class="value">{{ statAfterQC }}</div></div></div>
          <div class="stat-card" style="cursor:pointer;" @click="goPage('porekap')"><div class="stat-icon orange"><i class="ti ti-file-alert"></i></div><div class="stat-body"><div class="label">PO Remind</div><div class="value">{{ poBelumCloseCount }}</div></div></div>
          <div class="stat-card" style="cursor:pointer;" @click="goPage('porekap')"><div class="stat-icon green"><i class="ti ti-file-check"></i></div><div class="stat-body"><div class="label">PO Closed</div><div class="value">{{ poClosedCount }}</div></div></div>
          <div class="stat-card"><div class="stat-icon red"><i class="ti ti-x"></i></div><div class="stat-body"><div class="label">Total Reject</div><div class="value">{{ statTotalReject }}</div></div></div>
        </div>
        <div class="dash-split">
        <div class="card" style="margin:0;display:flex;flex-direction:column;">
          <div class="card-header">
            <span class="card-title"><i class="ti ti-chart-bar" style="color:var(--primary);margin-right:6px;"></i>Grafik Stok 7 Hari Terakhir</span>
            <div style="display:flex;gap:12px;font-size:11px;font-weight:700;">
              <span style="color:var(--success);"><span style="display:inline-block;width:10px;height:10px;background:var(--success);border-radius:2px;margin-right:4px;"></span>Masuk</span>
              <span style="color:var(--danger);"><span style="display:inline-block;width:10px;height:10px;background:var(--danger);border-radius:2px;margin-right:4px;"></span>Keluar</span>
            </div>
          </div>
          <div class="card-body" style="flex:1;display:flex;flex-direction:column;">
            <div style="position:relative;flex:1;min-height:280px;">
              <div style="position:absolute;top:0;right:0;bottom:0;left:0;"><canvas id="myChart"></canvas></div>
            </div>
          </div>
        </div>
        <div class="card" style="margin:0;">
          <div class="card-header" style="flex-wrap:wrap;gap:8px;">
            <span class="card-title"><i class="ti ti-chart-donut" style="color:var(--primary);margin-right:6px;"></i>Sebaran per {{ pieDim === 'model' ? 'Model' : 'Commodity' }}</span>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <span style="display:inline-flex;gap:4px;">
                <button class="btn btn-sm" :class="pieDim === 'model' ? 'btn-primary' : 'btn-outline'" @click="pieDim = 'model'">Model</button>
                <button class="btn btn-sm" :class="pieDim === 'commodity' ? 'btn-primary' : 'btn-outline'" @click="pieDim = 'commodity'">Commodity</button>
              </span>
              <span style="display:inline-flex;gap:4px;">
                <button class="btn btn-sm" :class="pieMetric === 'stock' ? 'btn-primary' : 'btn-outline'" @click="pieMetric = 'stock'">Stok (pcs)</button>
                <button class="btn btn-sm" :class="pieMetric === 'parts' ? 'btn-primary' : 'btn-outline'" @click="pieMetric = 'parts'">Jumlah Part</button>
              </span>
            </div>
          </div>
          <div class="card-body">
            <div v-if="pieData.length === 0" style="text-align:center;color:var(--text-muted);padding:40px 0;font-size:13px;">Belum ada data</div>
            <template v-else>
              <div style="position:relative;height:210px;">
                <canvas id="pieChart"></canvas>
                <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;pointer-events:none;text-align:center;">
                  <div :style="{fontSize:'26px',fontWeight:800,color: pieCenter.color || 'var(--text)'}">{{ pieCenter.value }}</div>
                  <div style="font-size:12px;font-weight:700;max-width:120px;line-height:1.2;">{{ pieCenter.label }}</div>
                  <div style="font-size:10px;color:var(--text-muted);letter-spacing:1px;margin-top:2px;">{{ pieCenter.sub }}</div>
                </div>
              </div>
              <div style="margin-top:12px;max-height:250px;overflow-y:auto;">
                <div v-for="(r, i) in pieData" :key="r.label" @mouseenter="pieHighlight(i)" @mouseleave="pieHighlight(null)"
                     :style="{display:'flex',alignItems:'center',gap:'8px',padding:'6px 8px',borderRadius:'8px',background: pieHover === i ? 'var(--surface-soft, rgba(148,163,184,0.15))' : 'transparent'}">
                  <span :style="{width:'10px',height:'10px',borderRadius:'50%',background:r.color,flex:'0 0 auto'}"></span>
                  <span style="flex:0 0 34%;font-size:13px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" :title="r.label">{{ r.label }}</span>
                  <span style="flex:1;height:6px;background:rgba(148,163,184,0.2);border-radius:3px;overflow:hidden;">
                    <span :style="{display:'block',height:'100%',width: (r.pct / pieData[0].pct * 100) + '%',background:r.color,borderRadius:'3px'}"></span>
                  </span>
                  <span style="flex:0 0 auto;font-size:13px;font-weight:700;min-width:44px;text-align:right;">{{ r.value.toLocaleString('id-ID') }}</span>
                  <span style="flex:0 0 auto;font-size:12px;color:var(--text-muted);min-width:34px;text-align:right;">{{ r.pct < 1 ? '<1' : Math.round(r.pct) }}%</span>
                </div>
              </div>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:14px;padding-top:12px;border-top:1px solid var(--border);">
                <div><div style="font-size:10px;color:var(--text-muted);letter-spacing:1px;">{{ pieDim === 'model' ? 'MODEL' : 'COMMODITY' }} TERDATA</div><div style="font-size:16px;font-weight:800;">{{ pieStats.tracked }}</div></div>
                <div><div style="font-size:10px;color:var(--text-muted);letter-spacing:1px;">PORSI TERBESAR</div><div style="font-size:16px;font-weight:800;">{{ pieStats.topShare }}</div></div>
                <div><div style="font-size:10px;color:var(--text-muted);letter-spacing:1px;">GRUP TERBESAR</div><div style="font-size:16px;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" :title="pieStats.largest">{{ pieStats.largest }}</div></div>
                <div><div style="font-size:10px;color:var(--text-muted);letter-spacing:1px;">RATA-RATA / GRUP</div><div style="font-size:16px;font-weight:800;">{{ pieStats.avg }}</div></div>
              </div>
            </template>
          </div>
        </div>
        </div>
        <div class="card" v-if="poBelumClose.length > 0" style="border-left:3px solid var(--warning);">
          <div class="card-header">
            <span class="card-title" style="color:var(--warning);"><i class="ti ti-file-alert"></i> PO Remind</span>
            <span style="font-size:12px;color:var(--text-muted);cursor:pointer;" @click="goPage('porekap')">Lihat semua &rarr;</span>
          </div>
          <div class="card-body" style="padding-bottom:8px;">
            <div class="alert-strip warning" v-for="po in poBelumClose" :key="po.id" style="cursor:pointer;" @click="viewPODetail(po.id); goPage('porekap');">
              <div><div class="pn">{{ po.po_number }}</div><div class="name">{{ po.item_count }} part &middot; {{ po.po_date }}</div></div>
              <div class="stok" :style="{color: poStatusBadge(po.status).color}">{{ poStatusBadge(po.status).label }}</div>
            </div>
          </div>
        </div>
        <div class="card" v-if="kritisItems.length > 0" style="border-left:3px solid var(--warning);">
          <div class="card-header"><span class="card-title" style="color:var(--warning);"><i class="ti ti-alert-triangle"></i> Stok Kritis — Perlu Restock</span></div>
          <div class="card-body" style="padding-bottom:8px;">
            <div class="alert-strip warning" v-for="p in kritisItems" :key="p.id">
              <div><div class="pn">{{ p.part_number }}</div><div class="name">{{ p.part_name }} <span class="model-tag" v-if="p.model">{{ p.model }}</span></div></div>
              <div class="stok" style="color:var(--warning);">{{ p.stock }}/{{ p.min_stock }}</div>
            </div>
          </div>
        </div>
        <div class="card" v-if="habisItems.length > 0" style="border-left:3px solid var(--danger);">
          <div class="card-header"><span class="card-title" style="color:var(--danger);"><i class="ti ti-alert-circle"></i> Stok Habis — Urgent!</span></div>
          <div class="card-body" style="padding-bottom:8px;">
            <div class="alert-strip danger" v-for="p in habisItems" :key="p.id">
              <div><div class="pn">{{ p.part_number }}</div><div class="name">{{ p.part_name }} <span class="model-tag" v-if="p.model">{{ p.model }}</span></div></div>
              <div class="stok" style="color:var(--danger);">HABIS</div>
            </div>
          </div>
        </div>
      </div>

      <!-- INPUT -->
      <div class="page" v-if="page==='input'">
        <div class="input-tab-toggle">
          <button class="input-tab-btn" :class="{active: inputTab==='masuk'}" @click="inputTab='masuk'">
            <i class="ti ti-circle-plus"></i> Masuk
          </button>
          <button class="input-tab-btn" :class="{active: inputTab==='keluar'}" @click="inputTab='keluar'">
            <i class="ti ti-circle-minus"></i> Keluar
          </button>
        </div>
        <div class="input-forms-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
          <div class="card" :class="{'mobile-hide': inputTab!=='masuk'}">
            <div class="card-header"><span class="card-title" style="color:var(--success);"><i class="ti ti-arrow-down-circle"></i> Input Masuk</span></div>
            <div class="card-body">
              <div class="form-section-bar bar-green"></div>
              <div class="form-group suggest-wrap">
                <label class="form-label">Part Number</label>
                <input class="form-ctrl" type="text" v-model="masuk.pn" @input="searchSuggest('masuk')" placeholder="Ketik PN..." autocomplete="off">
                <div class="suggestions" v-if="suggests.masuk.length">
                  <div class="suggest-item" v-for="s in suggests.masuk" :key="s.part_number" @click="selectPart('masuk', s)">
                    <div class="pn">{{ s.part_number }}</div><div class="nm">{{ s.part_name }}</div>
                  </div>
                </div>
              </div>
              <div class="form-group"><label class="form-label">Model</label><input class="form-ctrl" :value="masuk.model" disabled placeholder="Auto"></div>
              <div class="form-group"><label class="form-label">Commodity</label><input class="form-ctrl" :value="masuk.commodity" disabled placeholder="Auto"></div>
              <div class="form-group"><label class="form-label">Part Name</label><input class="form-ctrl" :value="masuk.part_name" disabled placeholder="Auto"></div>
              <div class="input-row">
                <div class="form-group"><label class="form-label">Qty Masuk</label><input class="form-ctrl" type="number" v-model="masuk.qty" placeholder="0" min="1"></div>
                <div class="form-group"><label class="form-label">Tanggal</label><input class="form-ctrl" type="date" v-model="masuk.date"></div>
              </div>
              <div class="form-group">
                <label class="form-label">Status QC</label>
                <select class="form-ctrl" v-model="masuk.status_qc">
                  <option value="">-- Pilih Status --</option>
                  <option value="After Check QC">After Check QC</option>
                  <option value="Before Check QC">Before Check QC</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label">Keterangan</label><input class="form-ctrl" type="text" v-model="masuk.keterangan" placeholder="Optional"></div>
              <div class="form-group"><label class="form-label">Supplier</label><input class="form-ctrl" :value="masuk.supplier" disabled placeholder="Auto"></div>
              <button class="btn btn-success btn-full" @click="submitMasuk" :disabled="loadingMasuk">
                <i class="ti ti-device-floppy"></i> {{ loadingMasuk ? 'Menyimpan...' : 'Simpan Masuk' }}
              </button>
            </div>
          </div>
          <div class="card" :class="{'mobile-hide': inputTab!=='keluar'}">
            <div class="card-header"><span class="card-title" style="color:var(--danger);"><i class="ti ti-arrow-up-circle"></i> Input Keluar</span></div>
            <div class="card-body">
              <div class="form-section-bar bar-red"></div>
              <div class="form-group suggest-wrap">
                <label class="form-label">Part Number</label>
                <input class="form-ctrl" type="text" v-model="keluar.pn" @input="searchSuggest('keluar')" placeholder="Ketik PN..." autocomplete="off">
                <div class="suggestions" v-if="suggests.keluar.length">
                  <div class="suggest-item" v-for="s in suggests.keluar" :key="s.part_number" @click="selectPart('keluar', s)">
                    <div class="pn">{{ s.part_number }}</div><div class="nm">{{ s.part_name }}</div>
                  </div>
                </div>
              </div>
              <div class="form-group"><label class="form-label">Model</label><input class="form-ctrl" :value="keluar.model" disabled placeholder="Auto"></div>
              <div class="form-group"><label class="form-label">Commodity</label><input class="form-ctrl" :value="keluar.commodity" disabled placeholder="Auto"></div>
              <div class="form-group"><label class="form-label">Part Name</label><input class="form-ctrl" :value="keluar.part_name" disabled placeholder="Auto"></div>
              <div class="input-row">
                <div class="form-group"><label class="form-label">Qty Keluar</label><input class="form-ctrl" type="number" v-model="keluar.qty" placeholder="0" min="1"></div>
                <div class="form-group"><label class="form-label">Tanggal</label><input class="form-ctrl" type="date" v-model="keluar.date"></div>
              </div>
              <div class="form-group">
                <label class="form-label">Status QC</label>
                <select class="form-ctrl" v-model="keluar.status_qc">
                  <option value="">-- Pilih Status --</option>
                  <option value="After Check QC">After Check QC</option>
                  <option value="Before Check QC">Before Check QC</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label">{{ isReplacement ? 'Keterangan * (alasan replacement)' : 'Keterangan' }}</label><input class="form-ctrl" type="text" v-model="keluar.keterangan" :placeholder="isReplacement ? 'Contoh: 10 pcs NG judgment customer, kirim ulang' : 'Optional'"></div>
              <div class="form-group"><label class="form-label">Tujuan</label>
                <input class="form-ctrl" type="text" v-model="keluar.tujuan" list="tujuanOptions" placeholder="Pilih atau ketik manual" autocomplete="off">
                <datalist id="tujuanOptions">
                  <option value="TBINA BP"></option>
                  <option value="TBINA KP"></option>
                  <option value="PT ITSP"></option>
                  <option value="PT AHTI"></option>
                  <option value="PT MMKI"></option>
                  <option value="PT ADM"></option>
                  <option value="ENG BTI"></option>
                  <option value="QE BTI"></option>
                </datalist>
              </div>
              <div class="form-group">
                <label class="form-label">Kategori Keluar</label>
                <select class="form-ctrl" v-model="keluar.kategori_keluar" @change="keluar.po_id=''; keluar.po_item_id=''; keluar.keterangan_non_po=''; keluarPoItemQuery=''; poItemSuggests=[]; if (keluar.kategori_keluar === 'replacement') loadPOList();">
                  <option value="po">Keluar untuk PO</option>
                  <option value="non_po">Keluar Non-PO / Internal Use</option>
                  <option value="replacement" v-if="canManage">Replacement (kirim ulang part NG, PO sudah close)</option>
                </select>
              </div>
              <div v-if="isReplacement" style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;margin-bottom:12px;">
                <i class="ti ti-info-circle"></i> <b>Replacement</b>: stok berkurang, tapi progress PO <b>tidak berubah</b> (PO tetap Closed). Pilih PO dan part yang sebelumnya sudah terkirim, lalu isi alasan di kolom <b>Keterangan</b>. Part NG yang dikembalikan customer tidak dimasukkan ke stok.
              </div>
              <template v-if="keluar.kategori_keluar === 'po' || keluar.kategori_keluar === 'replacement'">
                <div class="form-group">
                  <label class="form-label">No. PO</label>
                  <select class="form-ctrl" v-model="keluar.po_id" @change="keluar.po_item_id=''; keluarPoItemQuery=''; searchPOItemSuggest();">
                    <option value="">-- Pilih No. PO --</option>
                    <option v-for="po in keluarPoSource" :key="po.id" :value="po.id">{{ po.po_number }}{{ po.status === 'closed' ? ' (Closed)' : '' }}</option>
                  </select>
                </div>
                <div class="form-group suggest-wrap" v-if="keluar.po_id" style="position:relative;">
                  <label class="form-label">{{ isReplacement ? 'Item Part (bisa di-replace)' : 'Item Part (sisa)' }}</label>
                  <input class="form-ctrl" type="text" v-model="keluarPoItemQuery" @input="searchPOItemSuggest" @focus="searchPOItemSuggest" placeholder="Ketik part number..." autocomplete="off">
                  <div v-if="poItemSuggests.length" style="position:absolute;top:100%;left:0;right:0;background:var(--surface);border:1px solid var(--border);border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,0.15);z-index:50;max-height:220px;overflow-y:auto;">
                    <div v-for="it in poItemSuggests" :key="it.id" @click="selectPOItem(it)" style="padding:8px 12px;cursor:pointer;border-bottom:1px solid var(--border);">
                      <b>{{ it.part_number }}</b> - {{ isReplacement ? ('terkirim ' + it.qty_delivered + ' · bisa di-replace ' + poItemRemain(it)) : ('sisa ' + poItemRemain(it)) }}
                      <div style="font-size:12px;color:var(--text-muted);">{{ it.part_name }}</div>
                    </div>
                  </div>
                  <div v-if="keluar.po_item_id" style="margin-top:6px;font-size:12px;color:var(--success);">
                    <i class="ti ti-check"></i> Terpilih: {{ selectedPOItem?.part_number }} - {{ isReplacement ? 'bisa di-replace' : 'sisa' }} {{ selectedPOItem ? poItemRemain(selectedPOItem) : 0 }}
                  </div>
                </div>
              </template>
              <div class="form-group" v-else>
                <label class="form-label">Keterangan Non-PO *</label>
                <input class="form-ctrl" type="text" v-model="keluar.keterangan_non_po" placeholder="Contoh: Sample customer, testing internal">
              </div>
              <button class="btn btn-full" @click="submitKeluar" :disabled="loadingKeluar" style="background:var(--danger);color:#fff;">
                <i class="ti ti-device-floppy"></i> {{ loadingKeluar ? 'Menyimpan...' : 'Simpan Keluar' }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- INPUT PO -->
      <div class="page" v-if="page==='po'">
        <div class="card">
          <div class="card-header">
            <span class="card-title"><i class="ti ti-file-invoice" style="color:var(--primary);"></i> Input PO Baru</span>
            <div style="display:flex;gap:8px;">
              <input type="file" ref="importPOFileInput" accept=".xlsx,.xls" style="display:none" @change="handleImportPOItems">
              <button class="btn btn-outline btn-sm" @click="importPOFileInput.click()" :disabled="loadingImportPO">
                <i class="ti ti-upload"></i> {{ loadingImportPO ? 'Membaca...' : 'Import Item dari Excel' }}
              </button>
            </div>
          </div>
          <div class="card-body">
            <div class="input-row">
              <div class="form-group"><label class="form-label">No. PO *</label><input class="form-ctrl" type="text" v-model="newPO.po_number" placeholder="Contoh: 16.08.2026-01"></div>
              <div class="form-group"><label class="form-label">Tanggal PO *</label><input class="form-ctrl" type="date" v-model="newPO.po_date"></div>
            </div>
            <div class="input-row-3">
              <div class="form-group"><label class="form-label">Target Delivery</label><input class="form-ctrl" type="date" v-model="newPO.target_delivery"></div>
              <div class="form-group"><label class="form-label">Customer ID</label><input class="form-ctrl" type="text" v-model="newPO.customer_id" placeholder="Contoh: XXX"></div>
              <div class="form-group"><label class="form-label">Project</label>
                <input class="form-ctrl" type="text" v-model="newPO.project" list="poProjectOptions" placeholder="Pilih atau ketik manual" autocomplete="off">
                <datalist id="poProjectOptions">
                  <option value="737D"></option>
                  <option value="5P45"></option>
                  <option value="5P45V"></option>
                  <option value="D40L"></option>
                </datalist>
              </div>
            </div>
            <div style="border-top:1px solid var(--border, #e5e7eb);margin:16px 0;padding-top:12px;">
              <div style="background:var(--surface-soft, #f8f9fb);border:1px solid var(--border);border-radius:8px;padding:12px 14px;margin-bottom:16px;">
                <div style="font-weight:700;font-size:13px;margin-bottom:4px;">Template Tanggal per Batch <span style="font-weight:400;color:var(--text-muted);">(berlaku buat semua item, isi sekali aja)</span></div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:8px;">
                  <div v-for="(d, i) in batchDateTemplate" :key="i" style="display:flex;align-items:center;gap:4px;">
                    <span style="font-size:12px;color:var(--text-muted);min-width:56px;">Batch {{ i + 1 }}</span>
                    <input class="form-ctrl" type="date" v-model="batchDateTemplate[i]" style="max-width:170px;">
                    <button v-if="batchDateTemplate.length > 1" class="btn btn-danger-soft btn-sm" @click="removeBatchDateTemplateRow(i)"><i class="ti ti-x"></i></button>
                  </div>
                  <button class="btn btn-sm" @click="addBatchDateTemplateRow"><i class="ti ti-plus"></i> Tambah Batch</button>
                </div>
                <button class="btn btn-primary btn-sm" @click="applyBatchDatesToAllItems" style="margin-top:10px;">
                  <i class="ti ti-check"></i> Terapkan ke Semua Item
                </button>
              </div>

              <div style="font-weight:700;margin-bottom:8px;">Item Part</div>
              <template v-for="(it, idx) in newPO.items" :key="idx">
              <div class="po-item-row">
                <div class="form-group pn" style="position:relative;"><label class="form-label">Part Number</label><input class="form-ctrl" type="text" v-model="it.part_number" @input="searchPOSuggest(idx)" placeholder="Contoh: 67796-X7A12" autocomplete="off">
                  <div v-if="poSuggests[idx] && poSuggests[idx].length" style="position:absolute;top:100%;left:0;right:0;background:var(--surface);border:1px solid var(--border);border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,0.15);z-index:50;max-height:200px;overflow-y:auto;">
                    <div v-for="s in poSuggests[idx]" :key="s.part_number" @click="selectPOPart(idx, s)" style="padding:8px 12px;cursor:pointer;border-bottom:1px solid var(--border);">
                      <b>{{ s.part_number }}</b><div style="font-size:12px;color:var(--text-soft);">{{ s.part_name }}</div>
                    </div>
                  </div>
                </div>
                <div class="form-group name"><label class="form-label">Part Name</label><input class="form-ctrl" type="text" :value="it.part_name" disabled placeholder="Auto"></div>
                <div class="form-group qty"><label class="form-label">Qty Order</label><input class="form-ctrl" type="number" v-model="it.qty_order" min="1" :disabled="it.batches && it.batches.length > 0" :title="it.batches && it.batches.length ? 'Otomatis dari total batch di bawah' : ''"></div>
                <button class="btn btn-danger-soft btn-sm btn-remove-item" @click="removePOItemRow(idx)"><i class="ti ti-x"></i></button>
              </div>
              <div v-if="!it.batches || !it.batches.length" style="margin:-6px 0 14px 2px;">
                <span @click="addBatchToItem(idx)" style="cursor:pointer;color:var(--primary);font-size:12px;text-decoration:underline;">+ Pecah jadi beberapa batch pengiriman</span>
              </div>
              <div v-else style="margin:-6px 0 14px 2px;padding:10px 12px;background:var(--surface-soft, #f8f9fb);border:1px solid var(--border);border-radius:8px;">
                <div style="font-size:12px;font-weight:600;margin-bottom:8px;color:var(--text-soft);">Breakdown batch &middot; total {{ it.qty_order || 0 }} pcs</div>
                <div v-for="(b, bIdx) in it.batches" :key="bIdx" style="display:flex;gap:8px;align-items:center;margin-bottom:6px;">
                  <span style="font-size:12px;min-width:52px;color:var(--text-soft);">Batch {{ bIdx + 1 }}</span>
                  <input class="form-ctrl" type="number" v-model="b.qty" @input="recalcItemQty(it)" placeholder="Qty" min="1" style="max-width:100px;">
                  <input class="form-ctrl" type="date" v-model="b.target_date" title="Estimasi tanggal delivery (opsional)" style="max-width:170px;">
                  <button class="btn btn-danger-soft btn-sm" @click="removeBatchFromItem(idx, bIdx)"><i class="ti ti-x"></i></button>
                </div>
                <button class="btn btn-sm" @click="addBatchToItem(idx)"><i class="ti ti-plus"></i> Tambah Batch</button>
              </div>
              </template>
              <button class="btn" @click="addPOItemRow"><i class="ti ti-plus"></i> Tambah Item</button>
            </div>
            <button class="btn btn-full" @click="submitPO" :disabled="loadingPO" style="margin-top:16px;background:var(--success);color:#fff;">
              <i class="ti ti-device-floppy"></i> {{ loadingPO ? 'Menyimpan...' : 'Simpan PO' }}
            </button>
          </div>
        </div>
      </div>

      <!-- REKAP PO -->
      <div class="page" v-if="page==='porekap'">
        <div class="card">
          <div class="card-header">
            <span class="card-title"><i class="ti ti-list-details" style="color:var(--primary);"></i> Rekap PO</span>
            <button class="btn btn-outline btn-sm" @click="exportPORekap" :disabled="loadingExportPO">
              <i class="ti ti-file-spreadsheet"></i> {{ loadingExportPO ? 'Membuat...' : 'Export Excel (PO Selesai)' }}
            </button>
          </div>
          <div class="card-body" style="padding-bottom:0;">
            <input class="form-ctrl" type="text" v-model="poSearch" @input="onPOSearchInput" placeholder="Cari No. PO..." style="margin-bottom:14px;max-width:280px;">
          </div>
          <div class="card-body" style="overflow-x:auto;padding-top:0;">
            <table class="tbl">
              <thead><tr><th>No. PO</th><th>Tanggal</th><th class="hide-mobile">Target Delivery</th><th class="hide-mobile">Customer ID</th><th class="hide-mobile">Project</th><th class="hide-mobile">Item</th><th>Status Delivery</th><th class="hide-mobile">Approval</th><th></th></tr></thead>
              <tbody>
                <tr v-if="filteredPOList.length === 0"><td colspan="9" class="no-data">Tidak ada data</td></tr>
                <tr v-for="po in visiblePOList" :key="po.id" @click="viewPODetail(po.id)" style="cursor:pointer;">
                  <td style="font-weight:700;">{{ po.po_number }}<span v-if="po.replacement_total > 0" style="background:#fef3c7;color:#92400e;padding:2px 8px;border-radius:6px;font-size:11px;font-weight:600;margin-left:6px;white-space:nowrap;" title="Total pcs yang dikirim ulang (replacement)">Replacement {{ po.replacement_total }}</span></td>
                  <td>{{ po.po_date }}</td>
                  <td class="hide-mobile">{{ po.target_delivery || '-' }}</td>
                  <td class="hide-mobile">{{ po.customer_id || '-' }}</td>
                  <td class="hide-mobile">{{ po.project || '-' }}</td>
                  <td class="hide-mobile">{{ po.item_count }} part</td>
                  <td><span :style="{background: poStatusBadge(po.status).bg, color: poStatusBadge(po.status).color, padding:'3px 10px', borderRadius:'6px', fontSize:'12px'}">{{ poStatusBadge(po.status).label }}</span></td>
                  <td class="hide-mobile"><span :style="{background: poApprovalBadge(po.approval_stage).bg, color: poApprovalBadge(po.approval_stage).color, padding:'3px 10px', borderRadius:'6px', fontSize:'12px'}">{{ poApprovalBadge(po.approval_stage).label }}</span></td>
                  <td style="white-space:nowrap;">
                    <button v-if="canManage && po.label_total > 0" class="btn btn-outline btn-sm" @click.stop="openPoLabelModal(po)" title="Cetak Tag Label per box"><i class="ti ti-tag"></i></button>
                    <i class="ti ti-chevron-right"></i>
                  </td>
                </tr>
              </tbody>
            </table>
            <div v-if="poVisibleCount < filteredPOList.length" style="text-align:center;padding-top:14px;">
              <div style="color:var(--text-muted);font-size:13px;margin-bottom:8px;">Menampilkan {{ visiblePOList.length }} dari {{ filteredPOList.length }} PO</div>
              <button class="btn btn-outline btn-sm" @click="loadMorePO">Muat 10 Lagi</button>
            </div>
          </div>
        </div>
        <div class="card" id="po-detail-section" v-if="poDetail" style="margin-top:16px;">
          <div class="card-header">
            <span class="card-title">Detail PO {{ poDetail.po_number }} <span v-if="poDetail.customer_id" style="font-weight:400;color:var(--text-muted);font-size:13px;">&middot; {{ poDetail.customer_id }}</span><span v-if="poDetail.project" style="font-weight:400;color:var(--text-muted);font-size:13px;">&middot; {{ poDetail.project }}</span>
              <span style="display:inline-flex;align-items:center;gap:8px;margin-left:12px;font-weight:400;vertical-align:middle;" :title="'Terkirim ' + poProgress.done + ' dari ' + poProgress.order + ' pcs'">
                <span style="display:inline-block;width:110px;height:8px;background:var(--surface2, #e5e7eb);border-radius:99px;overflow:hidden;"><span :style="{display:'block',height:'100%',width:poProgress.pct + '%',background: poProgress.pct >= 100 ? '#16a34a' : '#3b82f6',borderRadius:'99px'}"></span></span>
                <b style="font-size:13px;">{{ poProgress.pct }}%</b>
              </span></span>
            <div style="display:flex;align-items:center;gap:8px;">
              <button class="btn btn-outline btn-sm" @click="exportSinglePODetail">
                <i class="ti ti-file-spreadsheet"></i> Export Excel
              </button>
              <button class="btn btn-outline btn-sm" @click="$refs.importAddQtyInput.click()" :disabled="loadingImportAddQty" title="Excel: kolom PART NUMBER & QTY">
                <i class="ti ti-upload"></i> {{ loadingImportAddQty ? 'Memproses...' : 'Import Tambah Qty' }}
              </button>
              <input type="file" ref="importAddQtyInput" accept=".xlsx,.xls" style="display:none" @change="handleImportAddQty">
              <button v-if="canManage" class="btn btn-outline btn-sm" @click="openPoLabelModal(poDetail)" :disabled="!poDetail.label_total" :title="poLabelBadge(poDetail).title">
                <i class="ti ti-tag"></i> Cetak Label
                <span :style="{background: poLabelBadge(poDetail).bg, color: poLabelBadge(poDetail).color, padding:'1px 8px', borderRadius:'6px', fontSize:'11px', marginLeft:'4px', whiteSpace:'nowrap'}">{{ poLabelBadge(poDetail).label }}</span>
              </button>
              <button class="btn btn-outline btn-sm" @click="createSJForPO(poDetail)" :disabled="loadingPendingSJ">
                <i class="ti ti-file-invoice"></i> {{ loadingPendingSJ ? 'Mengecek...' : 'Buat Surat Jalan' }}
              </button>
              <span :style="{background: poStatusBadge(poDetail.status).bg, color: poStatusBadge(poDetail.status).color, padding:'3px 10px', borderRadius:'6px', fontSize:'12px'}">{{ poStatusBadge(poDetail.status).label }}</span>
            </div>
          </div>
          <div class="card-body" style="padding-bottom:0;">
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
              <input class="form-ctrl" type="text" v-model="poDetailSearch" placeholder="Cari Part Number..." style="max-width:280px;">
              <button v-if="canPoOut && poOutCount > 0" class="btn btn-primary btn-sm" @click="openPoOutModal">
                <i class="ti ti-truck-delivery"></i> Out yang dipilih ({{ poOutCount }})
              </button>
              <span v-else-if="canPoOut" style="font-size:12px;color:var(--text-muted);">Centang part yang <b>Ready delivery</b> untuk di-out sekaligus.</span>
            </div>
          </div>
          <div class="card-body" style="overflow-x:auto;padding-top:12px;">
            <table class="tbl">
              <thead><tr><th v-if="canPoOut" style="width:34px;"><input type="checkbox" :checked="allReadyChecked" @change="togglePoOutAll" title="Pilih semua yang Ready delivery"></th><th>Part</th><th>Nama Part</th><th>Stok Saat Ini</th><th>Order</th><th>Terkirim</th><th>Sisa</th><th>Status</th><th>Remark</th><th>Surat Jalan</th><th>Label</th><th>Tambah Qty</th><th v-if="poDetail.approval_stage==='delivery'">Aksi</th></tr></thead>
              <tbody>
                <tr v-if="filteredPoDetailItems.length === 0"><td :colspan="poDetail.approval_stage==='delivery' ? (canPoOut ? 13 : 12) : (canPoOut ? 12 : 11)" class="no-data">Part tidak ditemukan</td></tr>
                <template v-for="it in filteredPoDetailItems" :key="it.id">
                <tr>
                  <td v-if="canPoOut"><input v-if="isReadyRow(it)" type="checkbox" :checked="!!poOutChecked[it.id]" @change="togglePoOutRow(it)"></td>
                  <td>{{ it.part_number }}</td>
                        <td>{{ it.part_name }}</td>
                  <td style="font-weight:700;" title="Stok After QC dari Daftar Part">{{ it.stok }}</td>
                  <td>{{ it.qty_order }}</td>
                  <td>{{ it.qty_delivered }}<span v-if="it.replacement_qty > 0" style="color:#92400e;font-size:11px;margin-left:4px;" title="Dikirim ulang (replacement), tidak dihitung ke qty terkirim">(+{{ it.replacement_qty }} repl.)</span></td>
                  <td>{{ it.qty_order - it.qty_delivered }}</td>
                  <td><span :style="{background: poStatusBadge(it.status).bg, color: poStatusBadge(it.status).color, padding:'3px 10px', borderRadius:'6px', fontSize:'12px'}">{{ poStatusBadge(it.status).label }}</span></td>
                  <td>
                    <span :style="{background: poItemRemark(it).bg, color: poItemRemark(it).color, padding:'3px 10px', borderRadius:'6px', fontSize:'12px', whiteSpace:'nowrap', fontWeight:600}">{{ poItemRemark(it).label }}</span>
                    <div v-if="poItemRemark(it).note" style="font-size:11px;color:var(--text-muted);margin-top:2px;">{{ poItemRemark(it).note }}</div>
                  </td>
                  <td>
                    <div style="display:flex;flex-direction:column;gap:4px;align-items:flex-start;">
                      <span v-if="it.sj_qty > 0" style="background:#dcfce7;color:#166534;padding:2px 8px;border-radius:6px;font-size:11px;white-space:nowrap;" title="Qty yang sudah dibuatkan Surat Jalan">SJ: {{ it.sj_qty }} pcs</span>
                      <span v-if="it.belum_sj_qty > 0" style="background:#fef3c7;color:#92400e;padding:2px 8px;border-radius:6px;font-size:11px;white-space:nowrap;" title="Sudah input Keluar tapi belum dibuatkan Surat Jalan">Belum SJ: {{ it.belum_sj_qty }} pcs</span>
                      <span v-if="!(it.sj_qty > 0) && !(it.belum_sj_qty > 0)" style="color:var(--text-muted);">-</span>
                    </div>
                  </td>
                  <td>
                    <div style="display:flex;flex-direction:column;gap:4px;align-items:flex-start;">
                      <span v-if="it.label_qty > 0" style="background:#dcfce7;color:#166534;padding:2px 8px;border-radius:6px;font-size:11px;white-space:nowrap;" title="Qty order yang sudah dibuatkan label">Label: {{ it.label_qty }} pcs</span>
                      <span v-if="it.belum_label_qty > 0" style="background:#fee2e2;color:#b91c1c;padding:2px 8px;border-radius:6px;font-size:11px;white-space:nowrap;" title="Qty order yang belum dibuatkan label">Belum label: {{ it.belum_label_qty }} pcs</span>
                      <span v-if="!(it.label_qty > 0) && !(it.belum_label_qty > 0)" style="color:var(--text-muted);">-</span>
                      <button v-if="canManage" class="btn btn-outline btn-sm" style="padding:2px 8px;font-size:11px;" @click="openPoLabelModal(poDetail, it)" title="Cetak label part ini saja"><i class="ti ti-tag"></i> Cetak</button>
                    </div>
                  </td>
                  <td>
                    <div style="display:flex;gap:6px;">
                      <button class="btn btn-outline btn-sm" @click="openAddQtyModal(it)" title="Tambah qty part ini (bisa meski PO sudah Closed)">
                        <i class="ti ti-plus"></i>
                      </button>
                      <button v-if="canManage && it.qty_order > it.qty_delivered && it.qty_order > 1" class="btn btn-outline btn-sm" @click="openReviseQtyModal(it)" title="Revisi qty (kurangi) karena PO direvisi customer">
                        <i class="ti ti-minus"></i>
                      </button>
                    </div>
                  </td>
                  <td v-if="poDetail.approval_stage==='delivery'">
                    <button v-if="it.qty_delivered === 0" class="btn btn-danger-soft btn-sm" @click="removePOItem(it)" title="Hapus part ini">
                      <i class="ti ti-trash"></i>
                    </button>
                    <span v-else style="color:var(--text-muted);font-size:11px;" title="Sudah ada pengiriman, tidak bisa dihapus">-</span>
                  </td>
                </tr>
                <tr v-if="it.batches && it.batches.length > 1">
                  <td :colspan="poDetail.approval_stage==='delivery' ? (canPoOut ? 13 : 12) : (canPoOut ? 12 : 11)" style="background:var(--surface-soft, #f8f9fb);padding:8px 12px;">
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                      <span v-for="b in it.batches" :key="b.id" :style="{background: poStatusBadge(b.status).bg, color: poStatusBadge(b.status).color, padding:'3px 10px', borderRadius:'6px', fontSize:'11px'}">
                        Batch {{ b.batch_number }}: {{ b.qty_delivered }}/{{ b.qty }} pcs{{ b.target_date ? ' · target ' + b.target_date : '' }}
                      </span>
                    </div>
                  </td>
                </tr>
                </template>
              </tbody>
            </table>

            <div v-if="poDetail.replacements && poDetail.replacements.length" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border);">
              <div style="font-weight:700;margin-bottom:8px;font-size:13px;"><i class="ti ti-refresh" style="color:#92400e;"></i> Riwayat Replacement <span style="font-weight:400;color:var(--text-muted);">(tidak dihitung ke qty terkirim)</span></div>
              <div style="overflow-x:auto;">
                <table class="tbl">
                  <thead><tr><th>Tanggal</th><th>Part</th><th>Qty</th><th>Alasan</th><th>No. SJ</th><th>Input oleh</th></tr></thead>
                  <tbody>
                    <tr v-for="r in poDetail.replacements" :key="r.id">
                      <td style="white-space:nowrap;">{{ r.date }}</td>
                      <td>{{ r.part_number }}<div style="font-size:11px;color:var(--text-muted);">{{ r.part_name }}</div></td>
                      <td>{{ r.qty }}</td>
                      <td>{{ r.keterangan || '-' }}</td>
                      <td>{{ r.no_sj || 'Belum ada SJ' }}</td>
                      <td>{{ r.input_by }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border);">
              <div style="font-weight:700;margin-bottom:8px;font-size:13px;">+ Tambah Part yang terlewat</div>
              <div v-if="poDetail.status === 'closed'" style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;margin-bottom:10px;">
                <i class="ti ti-alert-triangle"></i> PO ini sudah <b>Closed</b>. Nambah part di sini akan membuka lagi status delivery-nya dan <b>me-reset approval dari awal</b> (mulai lagi dari Approval Marketing).
              </div>
              <div style="display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap;">
                <div style="position:relative;flex:2;min-width:180px;">
                  <input class="form-ctrl" type="text" v-model="addPoItemForm.part_number" @input="searchAddPoItemSuggest" placeholder="Ketik Part Number..." autocomplete="off">
                  <div v-if="addPoItemSuggests.length" style="position:absolute;top:100%;left:0;right:0;background:var(--surface);border:1px solid var(--border);border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,0.15);z-index:50;max-height:200px;overflow-y:auto;">
                    <div v-for="s in addPoItemSuggests" :key="s.part_number" @click="selectAddPoItemPart(s)" style="padding:8px 12px;cursor:pointer;border-bottom:1px solid var(--border);">
                      <b>{{ s.part_number }}</b><div style="font-size:12px;color:var(--text-muted);">{{ s.part_name }}</div>
                    </div>
                  </div>
                </div>
                <input class="form-ctrl" type="number" v-model="addPoItemForm.qty_order" min="1" placeholder="Qty" style="flex:1;min-width:90px;">
                <button class="btn btn-primary" @click="submitAddPoItem" :disabled="loadingAddPoItem" style="flex:0 0 auto;">
                  <i class="ti ti-plus"></i> {{ loadingAddPoItem ? 'Menambah...' : 'Tambah' }}
                </button>
              </div>
            </div>
          </div>
          <div class="card-body" style="border-top:1px solid var(--border, #e5e7eb);">
            <div style="font-weight:700;margin-bottom:12px;">Alur Approval</div>
            <div style="display:flex;flex-direction:column;gap:10px;">
              <div style="display:flex;align-items:center;gap:10px;">
                <i class="ti" :class="poDetail.approval_mkt1_at ? 'ti-circle-check-filled' : 'ti-circle-dashed'" :style="{color: poDetail.approval_mkt1_at ? 'var(--success)' : 'var(--text-muted)', fontSize:'20px'}"></i>
                <div>
                  <div style="font-weight:600;font-size:13px;">1. Approval Marketing</div>
                  <div style="font-size:12px;color:var(--text-muted);">{{ poDetail.approval_mkt1_at ? ('Disetujui oleh ' + poDetail.approval_mkt1_by + ' • ' + poDetail.approval_mkt1_at) : 'Menunggu' }}</div>
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:10px;">
                <i class="ti" :class="poDetail.approval_pcd_at ? 'ti-circle-check-filled' : 'ti-circle-dashed'" :style="{color: poDetail.approval_pcd_at ? 'var(--success)' : 'var(--text-muted)', fontSize:'20px'}"></i>
                <div>
                  <div style="font-weight:600;font-size:13px;">2. Approval PCD Project</div>
                  <div style="font-size:12px;color:var(--text-muted);">{{ poDetail.approval_pcd_at ? ('Disetujui oleh ' + poDetail.approval_pcd_by + ' • ' + poDetail.approval_pcd_at) : 'Menunggu' }}</div>
                </div>
              </div>
              <div style="display:flex;align-items:center;gap:10px;">
                <i class="ti" :class="poDetail.approval_mkt2_at ? 'ti-circle-check-filled' : 'ti-circle-dashed'" :style="{color: poDetail.approval_mkt2_at ? 'var(--success)' : 'var(--text-muted)', fontSize:'20px'}"></i>
                <div>
                  <div style="font-weight:600;font-size:13px;">3. Approval Marketing (Final)</div>
                  <div style="font-size:12px;color:var(--text-muted);">{{ poDetail.approval_mkt2_at ? ('Disetujui oleh ' + poDetail.approval_mkt2_by + ' • ' + poDetail.approval_mkt2_at) : 'Menunggu' }}</div>
                </div>
              </div>
            </div>
            <button v-if="canApprovePO(poDetail)" class="btn btn-full" @click="approvePO(poDetail.id)" :disabled="loadingApprovePO" style="margin-top:16px;background:var(--success);color:#fff;">
              <i class="ti ti-circle-check"></i> {{ loadingApprovePO ? 'Memproses...' : 'Approve Tahap Ini' }}
            </button>
            <div v-else-if="poDetail.approval_stage === 'delivery'" style="margin-top:16px;font-size:13px;color:var(--text-muted);"><i class="ti ti-info-circle"></i> Approval baru bisa mulai setelah Status Delivery jadi Closed.</div>
            <div v-else-if="poDetail.approval_stage === 'completed'" style="margin-top:16px;font-size:13px;color:var(--success);font-weight:600;"><i class="ti ti-circle-check"></i> PO ini sudah selesai sepenuhnya.</div>
          </div>
        </div>
      </div>

      <!-- MODAL TAMBAH QTY -->
      <div v-if="addQtyModal.show" class="modal-backdrop" @click.self="addQtyModal.show=false">
        <div class="modal-box">
          <div class="modal-header">
            <span><i class="ti ti-plus" style="color:var(--primary);"></i> Tambah Qty — {{ addQtyModal.item?.part_number }}</span>
            <button class="modal-close" @click="addQtyModal.show=false"><i class="ti ti-x"></i></button>
          </div>
          <div class="modal-body">
            <div style="font-size:13px;color:var(--text-muted);margin-bottom:12px;">
              Qty Order saat ini: <b>{{ addQtyModal.item?.qty_order }}</b> pcs
            </div>
            <div class="form-group"><label class="form-label">Tambah Qty</label>
              <input class="form-ctrl" type="number" min="1" v-model="addQtyModal.qty" placeholder="Contoh: 10" @keyup.enter="submitAddQty">
            </div>
            <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;margin:10px 0;">
              <input type="checkbox" v-model="addQtyModal.asNewBatch">
              Jadikan Batch baru (tampil terpisah, bisa dikasih target tanggal)
            </label>
            <div v-if="addQtyModal.asNewBatch" class="form-group"><label class="form-label">Target Tanggal Batch Baru (opsional)</label>
              <input class="form-ctrl" type="date" v-model="addQtyModal.targetDate">
            </div>
            <div v-if="poDetail.status === 'closed'" style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;margin-top:4px;">
              <i class="ti ti-alert-triangle"></i> PO ini sudah <b>Closed</b>. Nambah qty akan membuka lagi status delivery-nya dan <b>me-reset approval dari awal</b>.
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-outline" @click="addQtyModal.show=false">Batal</button>
            <button class="btn btn-primary" @click="submitAddQty" :disabled="addQtyModal.loading">
              <i class="ti ti-device-floppy"></i> {{ addQtyModal.loading ? 'Menyimpan...' : 'Tambah Qty' }}
            </button>
          </div>
        </div>
      </div>

      <!-- MODAL REVISI QTY (KURANGI) -->
      <div v-if="reviseQtyModal.show" class="modal-backdrop" @click.self="reviseQtyModal.show=false">
        <div class="modal-box">
          <div class="modal-header">
            <span><i class="ti ti-minus" style="color:var(--primary);"></i> Revisi Qty (kurangi) — {{ reviseQtyModal.item?.part_number }}</span>
            <button class="modal-close" @click="reviseQtyModal.show=false"><i class="ti ti-x"></i></button>
          </div>
          <div class="modal-body">
            <div style="font-size:13px;color:var(--text-muted);margin-bottom:12px;">
              Qty Order saat ini: <b>{{ reviseQtyModal.item?.qty_order }}</b> pcs · Sudah terkirim: <b>{{ reviseQtyModal.item?.qty_delivered }}</b> pcs
            </div>
            <div class="form-group"><label class="form-label">Qty baru (hasil revisi PO customer) *</label>
              <input class="form-ctrl" type="number" :min="Math.max(1, reviseQtyModal.item?.qty_delivered || 1)" :max="(reviseQtyModal.item?.qty_order || 2) - 1" v-model="reviseQtyModal.qty" placeholder="Contoh: 10">
            </div>
            <div class="form-group"><label class="form-label">Alasan revisi *</label>
              <input class="form-ctrl" type="text" v-model="reviseQtyModal.keterangan" maxlength="255" placeholder="Contoh: Revisi PO customer rev.1, qty jadi 10" @keyup.enter="submitReviseQty">
            </div>
            <div style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;margin-top:4px;">
              <i class="ti ti-info-circle"></i> Ini hanya mengubah data PO. <b>Stok tidak berubah.</b> Qty baru tidak boleh kurang dari yang sudah terkirim. Kalau setelah revisi semua part sudah terpenuhi, PO otomatis <b>Closed</b> dan masuk tahap approval.
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-outline" @click="reviseQtyModal.show=false">Batal</button>
            <button class="btn btn-primary" @click="submitReviseQty" :disabled="reviseQtyModal.loading">
              <i class="ti ti-device-floppy"></i> {{ reviseQtyModal.loading ? 'Menyimpan...' : 'Simpan Revisi' }}
            </button>
          </div>
        </div>
      </div>

      <!-- PART LIST -->
      <div class="page" v-if="page==='partlist'">
        <div class="card" v-if="canAddPart" style="border-left:3px solid var(--primary);">
          <div class="card-header">
            <span class="card-title"><i class="ti ti-circle-plus" style="color:var(--primary);"></i> Tambah Part Baru</span>
            <button class="btn btn-outline btn-sm" @click="showAddPart = !showAddPart">
              <i :class="showAddPart ? 'ti ti-chevron-up' : 'ti ti-plus'"></i> {{ showAddPart ? 'Tutup' : 'Tambah Part' }}
            </button>
          </div>
          <div class="card-body" v-if="showAddPart">
            <div class="input-row">
              <div class="form-group"><label class="form-label">Model</label><input class="form-ctrl" type="text" v-model="newPart.model" placeholder="Contoh: 737D"></div>
              <div class="form-group"><label class="form-label">Commodity *</label><input class="form-ctrl" type="text" v-model="newPart.commodity" placeholder="Contoh: INJECTION PART"></div>
            </div>
            <div class="input-row-3">
              <div class="form-group"><label class="form-label">Part Name *</label><input class="form-ctrl" type="text" v-model="newPart.part_name" placeholder="Nama part lengkap"></div>
              <div class="form-group"><label class="form-label">UNIQ</label><input class="form-ctrl" type="text" v-model="newPart.uniq" maxlength="50" placeholder="Opsional"></div>
              <div class="form-group"><label class="form-label">Part Number *</label><input class="form-ctrl" type="text" v-model="newPart.part_number" placeholder="Contoh: 71173-X7V30"></div>
            </div>
            <div class="input-row-3">
              <div class="form-group"><label class="form-label">Supplier</label><input class="form-ctrl" type="text" v-model="newPart.supplier" placeholder="Contoh: PT Sinar Jaya"></div>
              <div class="form-group"><label class="form-label">Stok Awal</label><input class="form-ctrl" type="number" v-model="newPart.stock" min="0"></div>
              <div class="form-group"><label class="form-label">Minimal Stok</label><input class="form-ctrl" type="number" v-model="newPart.min_stock" min="1"></div>
            </div>
            <div class="input-row-3">
              <div class="form-group"><label class="form-label">Qty/Kanban (pcs)</label><input class="form-ctrl" type="number" v-model="newPart.qty_per_box" min="1" placeholder="Opsional"></div>
              <div class="form-group"><label class="form-label">Customer tujuan</label><input class="form-ctrl" type="text" v-model="newPart.plant" maxlength="60" list="plantListNew" placeholder="Contoh: TBINA Karawang"><datalist id="plantListNew"><option v-for="pl in partPlants" :key="pl" :value="pl"></option></datalist></div>
            </div>
            <button class="btn btn-primary" @click="submitTambahPart" :disabled="loadingNewPart">
              <i class="ti ti-device-floppy"></i> {{ loadingNewPart ? 'Menyimpan...' : 'Simpan Part' }}
            </button>
          </div>
        </div>
        <div class="card">
          <div class="card-header">
            <span class="card-title"><i class="ti ti-box"></i> Daftar Part</span>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
              <input type="file" ref="importFileInput" accept=".xlsx,.xls,.csv" style="display:none" @change="handleImportFile">
              <button class="btn btn-outline btn-sm" @click="importFileInput.click()" :disabled="loadingImport">
                <i class="ti ti-upload"></i> {{ loadingImport ? 'Mengimport...' : 'Import Excel' }}
              </button>
              <button class="btn btn-success btn-sm" @click="exportExcelStok"><i class="ti ti-file-spreadsheet"></i> Export Excel</button>
              <button v-if="canManage" class="btn btn-outline btn-sm" @click="toggleArchivedParts" :title="showArchivedParts ? 'Kembali ke daftar part aktif' : 'Lihat part yang diarsipkan'">
                <i class="ti ti-archive"></i> {{ showArchivedParts ? 'Kembali ke daftar aktif' : 'Tampilkan arsip' }}
              </button>
              <template v-if="canSeePrice">
                <input type="file" ref="importPriceFileInput" accept=".xlsx,.xls,.csv" style="display:none" @change="handleImportPriceExcel">
                <button class="btn btn-outline btn-sm" @click="downloadPriceTemplate"><i class="ti ti-download"></i> Template Price</button>
                <button class="btn btn-outline btn-sm" @click="importPriceFileInput.click()" :disabled="loadingImportPrice">
                  <i class="ti ti-upload"></i> {{ loadingImportPrice ? 'Mengimport...' : 'Import Price Excel' }}
                </button>
              </template>
            </div>
          </div>
          <div class="card-body" style="padding-bottom:8px;">
            <div v-if="showArchivedParts" style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;margin-bottom:10px;">
              <i class="ti ti-archive"></i> Menampilkan part yang <b>diarsipkan</b>. Part ini tidak muncul di Input Stock dan Input PO, tapi riwayatnya tetap ada. Klik <b>Pulihkan</b> untuk mengaktifkan lagi.
            </div>
            <div class="filter-row">
              <input class="form-ctrl" type="text" v-model="partSearch" placeholder="Cari PN, nama, atau commodity...">
              <select class="form-ctrl" v-model="partCommodityFilter">
                <option value="">Semua Commodity</option>
                <option v-for="c in partCommodities" :key="c" :value="c">{{ c }}</option>
              </select>
              <select class="form-ctrl" v-model="partModelFilter">
                <option value="">Semua Model</option>
                <option v-for="m in partModels" :key="m" :value="m">{{ m }}</option>
              </select>
              <select class="form-ctrl" v-model="partPlantFilter">
                <option value="">Semua Customer</option>
                <option v-for="pl in partPlants" :key="pl" :value="pl">{{ pl }}</option>
                <option value="__none__">Tanpa customer</option>
              </select>
            </div>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th class="hide-mobile">Commodity</th><th>Part Name</th><th class="hide-mobile">UNIQ</th><th>PN</th>
                  <th class="hide-mobile">Model</th><th class="hide-mobile">Supplier</th><th class="hide-mobile">Customer</th><th>Stok (pcs)</th><th class="hide-mobile">Min</th>
                  <th class="hide-mobile">Reject</th>
                  <th>Status</th>
                  <th class="hide-mobile">Qty/Kanban</th>
                  <th v-if="canSeePrice" class="hide-mobile">Price Part</th>
                  <th v-if="canSeePrice" class="hide-mobile">Periode Price</th>
                  <th v-if="canSeePrice" class="hide-mobile">Tarikan Sales</th>
                  <th v-if="canManage || canSeePrice" class="hide-mobile">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="tableParts.length === 0"><td :colspan="partsColspan" class="no-data">{{ showArchivedParts ? 'Tidak ada part yang diarsipkan' : 'Tidak ada data' }}</td></tr>
                <tr v-for="p in pagedParts" :key="p.id">
                  <td class="hide-mobile td-name">{{ p.commodity }}</td>
                  <td class="td-name">{{ p.part_name }}</td>
                  <td class="hide-mobile" style="font-weight:600;white-space:nowrap;">{{ p.uniq || '-' }}</td>
                  <td style="font-weight:700;color:var(--primary);white-space:nowrap;">{{ p.part_number }}</td>
                  <td class="hide-mobile"><span class="model-tag" v-if="p.model">{{ p.model }}</span><span v-else>-</span></td>
                  <td class="hide-mobile">{{ p.supplier || '-' }}</td>
                  <td class="hide-mobile" style="white-space:nowrap;">{{ p.plant || '-' }}</td>
                  <td style="font-weight:800;text-align:center;">{{ p.stock }}</td>
                  <td class="hide-mobile">{{ p.min_stock }}</td>
                  <td class="hide-mobile" style="text-align:center;color:var(--danger);font-weight:700;">{{ p.total_reject || 0 }}</td>
                  <td><span class="badge" :class="p.stock === 0 ? 'badge-danger' : p.stock <= p.min_stock ? 'badge-warning' : 'badge-ok'">{{ p.stock === 0 ? 'HABIS' : p.stock <= p.min_stock ? 'KRITIS' : 'OK' }}</span></td>
                  <td class="hide-mobile" style="text-align:center;">{{ p.qty_per_box ? p.qty_per_box + ' pcs' : '-' }}</td>
                  <td v-if="canSeePrice" class="hide-mobile">{{ p.price ? formatRupiah(p.price) : '-' }}</td>
                  <td v-if="canSeePrice" class="hide-mobile">{{ p.price_valid_from && p.price_valid_until ? formatDate(p.price_valid_from) + ' - ' + formatDate(p.price_valid_until) : '-' }}</td>
                  <td v-if="canSeePrice" class="hide-mobile">{{ p.tarikan_sales ? formatRupiah(p.tarikan_sales) : '-' }}</td>
                  <td v-if="canManage || canSeePrice" class="hide-mobile" style="white-space:nowrap;">
                    <template v-if="showArchivedParts">
                      <button v-if="canManage" class="btn btn-outline btn-sm" @click="restorePart(p)" title="Pulihkan part"><i class="ti ti-arrow-back-up"></i> Pulihkan</button>
                    </template>
                    <template v-else>
                      <button v-if="canManage" class="btn btn-outline btn-sm" @click="openEditPartModal(p)" title="Edit Part"><i class="ti ti-edit"></i></button>
                      <button v-if="canSeePrice" class="btn btn-outline btn-sm" @click="openPriceModal(p)" title="Update Price"><i class="ti ti-currency-dollar"></i></button>
                      <button v-if="canManage" class="btn btn-danger-soft btn-sm" @click="deletePart(p.id)" title="Hapus / arsipkan part"><i class="ti ti-trash"></i></button>
                    </template>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="partTotal > 0" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--border);">
            <div style="font-size:12px;color:var(--text-muted);">Menampilkan {{ partFrom }}-{{ partTo }} dari {{ partTotal }} part</div>
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
              <select class="form-ctrl" v-model.number="partPageSize" style="width:auto;padding:4px 8px;font-size:12px;" title="Jumlah baris per halaman">
                <option :value="25">25 / halaman</option>
                <option :value="50">50 / halaman</option>
                <option :value="100">100 / halaman</option>
              </select>
              <button class="btn btn-outline btn-sm" :disabled="partPage <= 1" @click="partPage--" title="Sebelumnya"><i class="ti ti-chevron-left"></i></button>
              <template v-for="(n, i) in partPageNumbers" :key="i">
                <span v-if="n === '…'" style="padding:0 4px;color:var(--text-muted);">…</span>
                <button v-else class="btn btn-sm" :class="n === partPage ? 'btn-primary' : 'btn-outline'" @click="partPage = n">{{ n }}</button>
              </template>
              <button class="btn btn-outline btn-sm" :disabled="partPage >= partPageCount" @click="partPage++" title="Berikutnya"><i class="ti ti-chevron-right"></i></button>
            </div>
          </div>
        </div>

        <!-- MODAL UPDATE PRICE -->
        <div v-if="priceModal.show" class="modal-backdrop" @click.self="priceModal.show=false">
          <div class="modal-box">
            <div class="modal-header">
              <span><i class="ti ti-currency-dollar" style="color:var(--primary);"></i> Update Price - {{ priceModal.part?.part_number }}</span>
              <button class="modal-close" @click="priceModal.show=false"><i class="ti ti-x"></i></button>
            </div>
            <div class="modal-body">
              <div class="form-group"><label class="form-label">Price Part (Rp) *</label><input class="form-ctrl" type="number" min="0" v-model="priceModal.form.price" placeholder="Contoh: 15000"></div>
              <div class="input-row">
                <div class="form-group"><label class="form-label">Berlaku Dari *</label><input class="form-ctrl" type="date" v-model="priceModal.form.price_valid_from"></div>
                <div class="form-group"><label class="form-label">Berlaku Sampai *</label><input class="form-ctrl" type="date" v-model="priceModal.form.price_valid_until"></div>
              </div>
              <div class="form-group"><label class="form-label">Tarikan Sales (Rp)</label><input class="form-ctrl" type="number" min="0" v-model="priceModal.form.tarikan_sales" placeholder="Contoh: 5000"></div>
            </div>
            <div class="modal-footer">
              <button class="btn btn-outline" @click="priceModal.show=false">Batal</button>
              <button class="btn btn-primary" @click="submitPriceUpdate" :disabled="priceModal.loading">
                <i class="ti ti-device-floppy"></i> {{ priceModal.loading ? 'Menyimpan...' : 'Simpan Price' }}
              </button>
            </div>
          </div>
        </div>

        <!-- MODAL EDIT PART -->
        <div v-if="editPartModal.show" class="modal-backdrop" @click.self="editPartModal.show=false">
          <div class="modal-box">
            <div class="modal-header">
              <span><i class="ti ti-edit" style="color:var(--primary);"></i> Edit Part - {{ editPartModal.part?.part_number }}</span>
              <button class="modal-close" @click="editPartModal.show=false"><i class="ti ti-x"></i></button>
            </div>
            <div class="modal-body">
              <div class="input-row">
                <div class="form-group"><label class="form-label">Model</label><input class="form-ctrl" type="text" v-model="editPartModal.form.model" placeholder="Contoh: 737D"></div>
                <div class="form-group"><label class="form-label">Commodity *</label><input class="form-ctrl" type="text" v-model="editPartModal.form.commodity" placeholder="Contoh: INJECTION PART"></div>
              </div>
              <div class="form-group"><label class="form-label">Part Name *</label><input class="form-ctrl" type="text" v-model="editPartModal.form.part_name" placeholder="Nama part lengkap"></div>
              <div class="input-row">
                <div class="form-group"><label class="form-label">Part Number *</label><input class="form-ctrl" type="text" v-model="editPartModal.form.part_number" placeholder="Contoh: 71173-X7V30"></div>
                <div class="form-group"><label class="form-label">UNIQ</label><input class="form-ctrl" type="text" v-model="editPartModal.form.uniq" maxlength="50" placeholder="Opsional"></div>
              </div>
              <div class="form-group"><label class="form-label">Supplier</label><input class="form-ctrl" type="text" v-model="editPartModal.form.supplier" placeholder="Contoh: PT Sinar Jaya"></div>
              <div class="form-group"><label class="form-label">Customer tujuan <span style="font-weight:400;color:var(--text-muted);">(nama ini yang tampil di Delivery To Surat Jalan)</span></label><input class="form-ctrl" type="text" v-model="editPartModal.form.plant" maxlength="60" list="plantListEdit" placeholder="Contoh: TBINA Karawang"><datalist id="plantListEdit"><option v-for="pl in partPlants" :key="pl" :value="pl"></option></datalist></div>
              <div class="input-row">
                <div class="form-group"><label class="form-label">Minimal Stok</label><input class="form-ctrl" type="number" min="1" v-model="editPartModal.form.min_stock"></div>
                <div class="form-group"><label class="form-label">Qty/Kanban (pcs)</label><input class="form-ctrl" type="number" min="1" v-model="editPartModal.form.qty_per_box" placeholder="Contoh: 4"></div>
              </div>
              <div style="font-size:12px;color:var(--text-muted);margin-top:-4px;">Ganti Part Number/Part Name di sini aman — histori PO dan transaksi part ini tetap nyambung.</div>
            </div>
            <div class="modal-footer">
              <button class="btn btn-outline" @click="editPartModal.show=false">Batal</button>
              <button class="btn btn-primary" @click="submitEditPart" :disabled="editPartModal.loading">
                <i class="ti ti-device-floppy"></i> {{ editPartModal.loading ? 'Menyimpan...' : 'Simpan Perubahan' }}
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- HISTORY -->
      <div class="page" v-if="page==='history'">
        <div class="only-mobile" v-if="canViewSJ" style="gap:8px;margin-bottom:12px;">
          <button class="btn btn-primary btn-sm" style="flex:1;justify-content:center;">Transaksi
            <span v-if="qcBadgeCount > 0" style="background:#ef4444;color:#fff;border-radius:999px;padding:0 6px;font-size:10px;margin-left:4px;font-weight:700;">{{ qcBadgeCount }}</span>
          </button>
          <button class="btn btn-outline btn-sm" style="flex:1;justify-content:center;" @click="goPage('sjhistory')">Surat Jalan
            <span v-if="sjBelumKembaliCount > 0" style="background:#ef4444;color:#fff;border-radius:999px;padding:0 6px;font-size:10px;margin-left:4px;font-weight:700;">{{ sjBelumKembaliCount }}</span>
          </button>
        </div>
        <div class="card">
          <div class="card-header"><span class="card-title"><i class="ti ti-history"></i> History Transaksi</span></div>
          <div class="card-body" style="padding-bottom:8px;">
            <div class="filter-row">
              <select class="form-ctrl" v-model="historyFilter.type" @change="onHistoryFilterChange" style="max-width:130px;">
                <option value="">Semua Tipe</option><option value="masuk">Masuk</option><option value="keluar">Keluar</option>
              </select>
              <select class="form-ctrl" v-model="historyFilter.status_qc" @change="onHistoryFilterChange" style="max-width:160px;">
                <option value="">Semua Status QC</option><option value="Before Check QC">Before Check QC</option><option value="After Check QC">After Check QC</option>
              </select>
              <select class="form-ctrl" v-model="historyFilter.plant" @change="onHistoryFilterChange" style="max-width:170px;">
                <option value="">Semua Customer</option>
                <option v-for="pl in partPlants" :key="pl" :value="pl">{{ pl }}</option>
                <option value="__none__">Tanpa customer</option>
              </select>
              <input class="form-ctrl" type="text" v-model="historyFilter.search" @input="onHistorySearchInput" placeholder="Cari PN / nama...">
              <button class="btn btn-primary" style="white-space:nowrap;" @click="openSJModal" :disabled="selectedIds.length===0">
                <i class="ti ti-file-type-pdf"></i> Surat Jalan ({{ selectedIds.length }})
              </button>
            </div>
            <div class="filter-row" style="margin-top:8px;align-items:center;">
              <span style="font-size:12px;color:var(--text-muted);">Tanggal</span>
              <input class="form-ctrl" type="date" v-model="historyFilter.date_from" @change="onHistoryFilterChange" style="max-width:150px;" title="Dari tanggal">
              <span style="font-size:12px;color:var(--text-muted);">s/d</span>
              <input class="form-ctrl" type="date" v-model="historyFilter.date_to" @change="onHistoryFilterChange" style="max-width:150px;" title="Sampai tanggal">
              <button class="btn btn-outline btn-sm" @click="setHistoryRange('today')">Hari ini</button>
              <button class="btn btn-outline btn-sm" @click="setHistoryRange('7d')">7 hari</button>
              <button class="btn btn-outline btn-sm" @click="setHistoryRange('month')">Bulan ini</button>
              <button class="btn btn-outline btn-sm" @click="setHistoryRange('lastmonth')">Bulan lalu</button>
              <button v-if="historyFilterActive" class="btn btn-outline btn-sm" @click="resetHistoryFilter"><i class="ti ti-x"></i> Reset</button>
            </div>
          </div>

          <!-- MODAL APPROVE QC -->
          <div v-if="qcModal.show" style="position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:999;display:flex;align-items:center;justify-content:center;">
            <div class="card" style="width:360px;margin:0;">
              <div class="card-header"><span class="card-title">Approve QC</span></div>
              <div class="card-body">
                <p style="font-size:13px;color:var(--text-muted);margin-bottom:10px;">
                  PN: <b>{{ qcModal.part_number }}</b> — Qty Masuk: <b>{{ qcModal.maxQty }}</b>
                </p>
                <label style="font-size:12px;font-weight:600;">Qty OK (lolos QC)</label>
                <input class="form-ctrl" style="margin:6px 0 12px;" type="number" v-model="qcModal.qty_ok" :max="qcModal.maxQty" min="0">
                <label style="font-size:12px;font-weight:600;">Keterangan Reject (opsional)</label>
                <input class="form-ctrl" style="margin:6px 0 16px;" type="text" v-model="qcModal.keterangan_reject" placeholder="Alasan reject, kalau ada">
                <div style="display:flex;gap:8px;">
                  <button class="btn" style="flex:1;background:var(--surface2);color:var(--text);" @click="qcModal.show=false">Batal</button>
                  <button class="btn btn-primary" style="flex:1;" @click="submitQcModal" :disabled="qcModal.loading">
                    {{ qcModal.loading ? 'Menyimpan...' : 'Approve' }}
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th><input type="checkbox" @change="toggleSelectAll($event)" :checked="allSelected" title="Pilih semua di halaman ini"></th>
                  <th>Tanggal</th><th>Tipe</th><th>PN</th><th>Part Name</th><th>Qty</th><th class="hide-mobile" style="text-align:center;">No. PO</th>
                  <th class="hide-mobile">QC</th><th class="hide-mobile">Supplier/Customer</th><th class="hide-mobile">Keterangan</th><th class="hide-mobile">Oleh</th>
                  <th v-if="canManage" class="hide-mobile">Aksi</th><th>QC</th><th>Share</th><th>PDF</th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="historyList.length === 0"><td :colspan="canManage ? 15 : 14" class="no-data">Tidak ada data</td>
                <tr v-for="h in historyList" :key="h.id">
                  <td><input type="checkbox" :value="h.id" v-model="selectedIds"></td>
                  <td class="td-date">{{ h.date }}<br><span style="color:var(--text-muted);font-size:10px;">{{ h.time || '' }}</span></td>
                  <td><span class="badge" :class="h.type === 'masuk' ? 'badge-masuk' : 'badge-keluar'">{{ h.type }}</span><span v-if="h.kategori_keluar === 'replacement'" class="badge" style="background:#fef3c7;color:#92400e;margin-left:4px;" :title="'Replacement PO ' + (h.po_number || '-')">REPLACEMENT</span></td>
                  <td style="font-weight:700;color:var(--primary);white-space:nowrap;">{{ h.part_number }}</td>
                  <td class="td-name">{{ h.part_name }}<div v-if="h.plant" style="font-size:10px;color:var(--text-muted);font-weight:400;"><i class="ti ti-building-factory-2"></i> {{ h.plant }}</div></td>
                  <td style="font-weight:800;text-align:center;">{{ h.qty_ok }}</td>
                  <td class="hide-mobile" style="font-size:12px;white-space:nowrap;text-align:center;">{{ h.type === 'keluar' && h.po_number ? h.po_number : '-' }}</td>
                  <td class="hide-mobile" style="font-size:11px;">
                    <span
                      v-if="canApproveQc && h.type === 'masuk' && h.status_qc === 'Before Check QC'"
                      @click="openQcModal(h)"
                      style="cursor:pointer;color:var(--primary);font-weight:600;text-decoration:underline;"
                      title="Klik untuk approve QC">
                      {{ h.status_qc }}
                    </span>
                    <span v-else>{{ h.status_qc || '-' }}</span>
                  </td>
                  <td class="hide-mobile" style="font-size:11px;">{{ h.type === 'masuk' ? (h.supplier || '-') : (h.tujuan || '-') }}</td>
                  <td class="hide-mobile" style="font-size:11px;max-width:160px;white-space:normal;">{{ h.keterangan || '-' }}</td>
                  <td class="hide-mobile" style="font-size:11px;color:var(--primary);font-weight:600;">{{ h.input_by || '-' }}</td>
                  <td v-if="canManage" class="hide-mobile"><button class="btn btn-danger-soft btn-sm" @click="deleteHistory(h.id)"><i class="ti ti-trash"></i></button></td>
                  <td>
                    <button v-if="canApproveQc && h.type === 'masuk' && h.status_qc === 'Before Check QC'" class="btn btn-outline btn-sm" @click="openQcModal(h)" title="Approve QC">
                      <i class="ti ti-clipboard-check"></i>
                    </button>
                    <span v-else style="color:var(--text-muted);">—</span>
                  </td>
                  <td><button class="btn btn-wa btn-sm" @click="shareWA(h)" title="Share ke WhatsApp"><i class="ti ti-brand-whatsapp"></i></button></td>
                  <td><button class="btn btn-pdf btn-sm" @click="quickDownloadSJ(h)" title="Download Surat Jalan"><i class="ti ti-file-type-pdf"></i></button></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="historyTotal > 0" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--border);">
            <div style="font-size:12px;color:var(--text-muted);">
              Menampilkan {{ historyFrom }}-{{ historyTo }} dari {{ historyTotal }} transaksi
              <span v-if="selectedIds.length > 0"> &middot; {{ selectedIds.length }} dipilih (tetap tersimpan saat pindah halaman)</span>
            </div>
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
              <select class="form-ctrl" v-model.number="historyPageSize" @change="onHistorySizeChange" style="width:auto;padding:4px 8px;font-size:12px;" title="Jumlah baris per halaman">
                <option :value="25">25 / halaman</option>
                <option :value="50">50 / halaman</option>
                <option :value="100">100 / halaman</option>
              </select>
              <button class="btn btn-outline btn-sm" :disabled="historyPage <= 1" @click="goHistoryPage(historyPage - 1)" title="Sebelumnya"><i class="ti ti-chevron-left"></i></button>
              <template v-for="(n, i) in historyPageNumbers" :key="i">
                <span v-if="n === '…'" style="padding:0 4px;color:var(--text-muted);">…</span>
                <button v-else class="btn btn-sm" :class="n === historyPage ? 'btn-primary' : 'btn-outline'" @click="goHistoryPage(n)">{{ n }}</button>
              </template>
              <button class="btn btn-outline btn-sm" :disabled="historyPage >= historyLastPage" @click="goHistoryPage(historyPage + 1)" title="Berikutnya"><i class="ti ti-chevron-right"></i></button>
            </div>
          </div>
        </div>
      </div>

      <!-- HISTORY SURAT JALAN -->
      <div class="page" v-if="page==='sjhistory'">
        <div class="only-mobile" style="gap:8px;margin-bottom:12px;">
          <button class="btn btn-outline btn-sm" style="flex:1;justify-content:center;" @click="goPage('history')">Transaksi
            <span v-if="qcBadgeCount > 0" style="background:#ef4444;color:#fff;border-radius:999px;padding:0 6px;font-size:10px;margin-left:4px;font-weight:700;">{{ qcBadgeCount }}</span>
          </button>
          <button class="btn btn-primary btn-sm" style="flex:1;justify-content:center;">Surat Jalan
            <span v-if="sjBelumKembaliCount > 0" style="background:#ef4444;color:#fff;border-radius:999px;padding:0 6px;font-size:10px;margin-left:4px;font-weight:700;">{{ sjBelumKembaliCount }}</span>
          </button>
        </div>
        <div class="card">
          <div class="card-header"><span class="card-title"><i class="ti ti-truck-delivery"></i> History Surat Jalan</span></div>
          <div class="card-body" style="padding-bottom:0;">
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
              <input class="form-ctrl" type="text" v-model="sjHistorySearch" placeholder="Cari No. Surat Jalan atau No. PO..." style="max-width:320px;">
              <label v-if="canManage" style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer;white-space:nowrap;">
                <input type="checkbox" v-model="sjOnlyNoPo"> Belum ada PO
                <span v-if="sjNoPoCount > 0" style="background:#fef3c7;color:#92400e;border-radius:999px;padding:0 7px;font-size:11px;font-weight:700;">{{ sjNoPoCount }}</span>
              </label>
            </div>
          </div>
          <div class="table-wrap" style="padding-top:12px;">
            <table class="table">
              <thead>
                <tr><th>No. SJ</th><th>Delivery To</th><th>Tanggal</th><th class="hide-mobile">Project</th><th class="hide-mobile">No. PO</th><th>Item</th><th class="hide-mobile">Dibuat Oleh</th><th>Kembali</th><th style="text-align:center;">Aksi</th></tr>
              </thead>
              <tbody>
                <tr v-if="!loadingSJHistory && sjRows.length === 0"><td colspan="9" class="no-data">{{ (sjHistorySearch || sjOnlyNoPo) ? 'Tidak ditemukan' : 'Belum ada surat jalan yang pernah dibuat' }}</td></tr>
                <tr v-for="sj in sjRows" :key="sj.id">
                  <td style="font-weight:700;color:var(--primary);cursor:pointer;" @click="previewSJ(sj.id)" title="Lihat preview">{{ sj.no_surat_jalan || '-' }}</td>
                  <td>{{ sj.delivery_to || '-' }}</td>
                  <td style="white-space:nowrap;">{{ formatDate(sj.date) }}</td>
                  <td class="hide-mobile">{{ sj.project || '-' }}</td>
                  <td class="hide-mobile">
                    <span v-if="sj.no_po">{{ sj.no_po }}</span>
                    <span v-else style="background:#fef3c7;color:#92400e;padding:2px 8px;border-radius:6px;font-size:11px;white-space:nowrap;" title="Surat Jalan ini dibuat sebelum PO customer terbit">Belum ada PO</span>
                  </td>
                  <td style="text-align:center;">{{ sj.item_count }}</td>
                  <td class="hide-mobile">{{ sj.created_by }}</td>
                  <td>
                    <div v-if="sj.returned_at" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                      <span style="background:#dcfce7;color:#166534;padding:3px 10px;border-radius:6px;font-size:12px;white-space:nowrap;" :title="'Ditandai oleh ' + (sj.returned_by || '-')">Kembali {{ formatDate(sj.returned_at) }}</span>
                      <button v-if="canManage" class="btn btn-outline btn-sm" @click="cancelReturn(sj)" title="Batalkan penandaan kembali"><i class="ti ti-x"></i></button>
                    </div>
                    <div v-else style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                      <span style="background:#fef3c7;color:#92400e;padding:3px 10px;border-radius:6px;font-size:12px;white-space:nowrap;">Belum kembali</span>
                      <button v-if="canManage" class="btn btn-outline btn-sm" @click="openReturnModal(sj)" style="white-space:nowrap;"><i class="ti ti-check"></i> SJ Sudah Kembali</button>
                    </div>
                  </td>
                  <td>
                    <div style="display:flex;gap:6px;justify-content:center;">
                      <button v-if="canManage" class="btn btn-outline btn-sm" @click="openSJEdit(sj)" title="Edit data Surat Jalan">
                        <i class="ti ti-edit"></i>
                      </button>
                      <button v-if="canManage" class="btn btn-outline btn-sm" @click="openLinkModal(sj)" title="Tautkan ke PO / tandai Replacement">
                        <i class="ti ti-link"></i>
                      </button>
                      <button class="btn btn-outline btn-sm" @click="downloadSJAgain(sj.id)" title="Download ulang">
                        <i class="ti ti-download"></i>
                      </button>
                      <button v-if="canManage" class="btn btn-danger-soft btn-sm" @click="deleteSJ(sj)" title="Hapus Surat Jalan">
                        <i class="ti ti-trash"></i>
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- MODAL TAUTKAN SURAT JALAN KE PO / TANDAI REPLACEMENT -->
      <div v-if="linkModal.show" class="modal-backdrop" @click.self="linkModal.show=false">
        <div class="modal-box" style="max-width:660px;">
          <div class="modal-header">
            <span><i class="ti ti-link" style="color:var(--primary);"></i> Tautkan ke PO - {{ linkModal.sj?.no_surat_jalan || '-' }}</span>
            <button class="modal-close" @click="linkModal.show=false"><i class="ti ti-x"></i></button>
          </div>
          <div class="modal-body">
            <div style="display:flex;gap:8px;margin-bottom:12px;">
              <button class="btn btn-sm" :class="linkModal.mode==='delivery' ? 'btn-primary' : 'btn-outline'" style="flex:1;justify-content:center;" :disabled="(linkModal.sj?.no_po || '').trim() !== ''" @click="setLinkMode('delivery')" :title="(linkModal.sj?.no_po || '').trim() !== '' ? 'SJ ini sudah punya No. PO' : ''">Pengiriman biasa (PO baru terbit)</button>
              <button class="btn btn-sm" :class="linkModal.mode==='replacement' ? 'btn-primary' : 'btn-outline'" style="flex:1;justify-content:center;" @click="setLinkMode('replacement')">Replacement (kirim ulang part NG)</button>
            </div>
            <div v-if="!isReplMode" style="font-size:12px;color:var(--text-muted);margin-bottom:12px;">Untuk Surat Jalan yang dibuat sebelum PO customer terbit. Barang di SJ ini akan dihitung sebagai <b>terkirim</b> di PO yang dipilih.</div>
            <div v-else style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;margin-bottom:12px;">
              <i class="ti ti-info-circle"></i> Untuk barang yang <b>terlanjur dicatat Non-PO</b> padahal kiriman ulang (replacement). Stok <b>tidak berubah</b> dan progress PO <b>tidak berubah</b>; transaksinya hanya ditandai REPLACEMENT dan dikaitkan ke PO.
            </div>
            <div class="form-group">
              <label class="form-label">Pilih No. PO</label>
              <select class="form-ctrl" v-model="linkModal.po_id" @change="onLinkPoChange">
                <option value="">-- Pilih No. PO --</option>
                <option v-for="po in linkablePOs" :key="po.id" :value="po.id">{{ po.po_number }}{{ po.status === 'closed' ? ' (Closed)' : '' }}{{ po.project ? ' · ' + po.project : '' }}</option>
              </select>
            </div>
            <div v-if="linkModal.loading" style="padding:14px;text-align:center;color:var(--text-muted);">Memeriksa kecocokan...</div>
            <template v-else-if="linkModal.preview">
              <div style="overflow-x:auto;">
                <table class="tbl">
                  <thead><tr><th v-if="isReplMode" style="width:28px;"></th><th>Part</th><th>Qty SJ</th><th>{{ isReplMode ? 'Bisa di-replace' : 'Sisa PO' }}</th><th>Hasil</th></tr></thead>
                  <tbody>
                    <tr v-for="l in linkModal.preview.lines" :key="l.part_id">
                      <td v-if="isReplMode"><input type="checkbox" :checked="linkModal.picked.includes(l.part_id)" @change="toggleLinkPart(l.part_id)"></td>
                      <td>{{ l.part_number }}<div style="font-size:11px;color:var(--text-muted);">{{ l.part_name }}</div></td>
                      <td>{{ l.qty }}</td>
                      <td>{{ l.sisa === null ? '-' : l.sisa }}</td>
                      <td>
                        <span v-if="l.ok" style="color:var(--success);"><i class="ti ti-check"></i> Cocok</span>
                        <span v-else style="color:var(--danger);font-size:12px;"><i class="ti ti-alert-triangle"></i> {{ l.reason }}</span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <div v-if="linkModal.preview.skipped_count > 0" style="font-size:12px;color:var(--text-muted);margin-top:8px;">{{ linkModal.preview.skipped_count }} transaksi lain di SJ ini dilewati (bukan Keluar Non-PO).</div>
              <div v-if="isReplMode" class="form-group" style="margin-top:12px;">
                <label class="form-label">Alasan replacement *</label>
                <input class="form-ctrl" type="text" v-model="linkModal.keterangan" maxlength="255" placeholder="Contoh: 10 pcs NG judgment customer, kirim ulang">
              </div>
              <div v-if="linkModal.preview.message && !linkModal.preview.can_link" style="margin-top:10px;font-size:12px;color:var(--danger);">{{ linkModal.preview.message }}</div>
              <div style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;margin-top:12px;">
                <i class="ti ti-alert-triangle"></i> Yang berubah cuma data di sistem. <b>File PDF yang sudah pernah dicetak tidak ikut berubah.</b>
              </div>
            </template>
            <div v-else-if="linkModal.preview === null && linkModal.po_id === '' && (linkModal.sj?.no_po || '').trim() !== '' && isReplMode" style="font-size:12px;color:var(--text-muted);">SJ ini sudah mencantumkan PO {{ linkModal.sj.no_po }}. Kalau PO itu tidak muncul di daftar, berarti belum ada pengiriman yang tercatat di PO tersebut.</div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-outline" @click="linkModal.show=false">Batal</button>
            <button class="btn btn-primary" @click="submitLinkPO" :disabled="!linkCanSubmit">
              <i class="ti ti-link"></i> {{ linkModal.saving ? 'Menyimpan...' : (isReplMode ? 'Tandai Replacement' : 'Tautkan ke PO') }}
            </button>
          </div>
        </div>
      </div>

      <!-- MODAL OUT BARANG DARI DETAIL PO -->
      <div v-if="poOutModal.show" class="modal-backdrop" @click.self="!poOutModal.saving && (poOutModal.show=false)">
        <div class="modal-box" style="max-width:760px;">
          <div class="modal-header">
            <span><i class="ti ti-truck-delivery" style="color:var(--primary);"></i> Out Barang - PO {{ poDetail?.po_number }}</span>
            <button class="modal-close" @click="poOutModal.show=false"><i class="ti ti-x"></i></button>
          </div>
          <div class="modal-body">
            <div class="input-row">
              <div class="form-group"><label class="form-label">Tanggal</label><input class="form-ctrl" type="date" v-model="poOutModal.date"></div>
              <div class="form-group"><label class="form-label">Tujuan umum</label>
                <input class="form-ctrl" type="text" v-model="poOutModal.tujuan" list="poOutTujuanOptions" placeholder="Cadangan jika Tujuan part kosong" title="Dipakai untuk part yang kolom Tujuan-nya kosong" autocomplete="off">
                <datalist id="poOutTujuanOptions">
                  <option value="TBINA BP"></option><option value="TBINA KP"></option><option value="PT ITSP"></option><option value="PT AHTI"></option>
                  <option value="PT MMKI"></option><option value="PT ADM"></option><option value="ENG BTI"></option><option value="QE BTI"></option>
                </datalist>
              </div>
            </div>
            <div class="form-group"><label class="form-label">Keterangan (untuk semua part)</label>
              <input class="form-ctrl" type="text" v-model="poOutModal.keterangan" maxlength="255" placeholder="Opsional. Tampil di History. Bisa dibedakan per part di kolom Keterangan.">
            </div>
            <div class="table-wrap" style="max-height:300px;overflow:auto;border:1px solid var(--border);border-radius:8px;">
              <table>
                <thead><tr><th>Part</th><th style="text-align:center;">Sisa PO</th><th style="text-align:center;">Stok</th><th style="text-align:center;width:110px;">Qty Out</th><th style="min-width:150px;">Tujuan</th><th style="min-width:170px;">Keterangan</th></tr></thead>
                <tbody>
                  <tr v-for="r in poOutModal.rows" :key="r.po_item_id">
                    <td style="font-size:12px;"><b>{{ r.part_number }}</b><div style="color:var(--text-muted);">{{ r.part_name }}</div></td>
                    <td style="text-align:center;">{{ r.sisa }}</td>
                    <td style="text-align:center;">{{ r.stok }}</td>
                    <td style="text-align:center;"><input class="form-ctrl" type="number" min="1" :max="Math.min(r.sisa, r.stok)" v-model="r.qty" style="width:90px;text-align:center;"></td>
                    <td><input class="form-ctrl" type="text" v-model="r.tujuan" maxlength="100" list="poOutTujuanOptions" autocomplete="off" :placeholder="poOutModal.tujuan || 'Isi tujuan'"></td>
                    <td><input class="form-ctrl" type="text" v-model="r.keterangan" maxlength="255" :placeholder="poOutModal.keterangan || 'Opsional'"></td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div style="font-size:12px;color:var(--text-muted);margin-top:8px;">
              Qty bisa dikurangi kalau yang keluar hanya sebagian. Semua part diproses bersamaan; kalau ada yang gagal, tidak ada barang yang keluar. Keterangan yang diisi ikut tampil di History. Kolom per part menimpa keterangan untuk semua part. Tujuan per part otomatis terisi dari Customer di Daftar Part; part yang customer-nya kosong memakai Tujuan umum.
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-outline" :disabled="poOutModal.saving" @click="poOutModal.show=false">Batal</button>
            <button class="btn btn-primary" @click="submitPoOut" :disabled="poOutModal.saving">
              <i class="ti ti-check"></i> {{ poOutModal.saving ? 'Memproses...' : 'Konfirmasi Out (' + poOutModal.rows.length + ' part)' }}
            </button>
          </div>
        </div>
      </div>

      <!-- MODAL CETAK TAG LABEL (per PO, dari Rekap PO) -->
      <div v-if="poLabelModal.show" class="modal-backdrop" @click.self="poLabelModal.show=false">
        <div class="modal-box" style="max-width:640px;">
          <div class="modal-header">
            <span><i class="ti ti-tag" style="color:var(--primary);"></i> Cetak Tag Label - PO {{ poLabelModal.po?.po_number || '-' }}</span>
            <button class="modal-close" @click="poLabelModal.show=false"><i class="ti ti-x"></i></button>
          </div>
          <div class="modal-body">
            <div v-if="poLabelModal.loading && !poLabelModal.info" style="padding:20px;text-align:center;color:var(--text-muted);">Memuat data...</div>
            <template v-else-if="poLabelModal.info">
              <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;">
                <button class="btn btn-sm" :class="poLabelModal.mode==='belum' ? 'btn-primary' : 'btn-outline'" @click="setPoLabelMode('belum')">Belum dibuatkan label ({{ poLabelModal.info.count_belum }} part)</button>
                <button class="btn btn-sm" :class="poLabelModal.mode==='semua' ? 'btn-primary' : 'btn-outline'" @click="setPoLabelMode('semua')" title="Untuk cetak ulang kalau label rusak atau hilang">Cetak ulang / semua part ({{ poLabelModal.info.count_semua }})</button>
              </div>
              <div class="form-group"><label class="form-label">Project (judul label)</label>
                <select class="form-ctrl" v-model="poLabelModal.form.project">
                  <option value="">-- Pilih project --</option>
                  <option v-for="m in poLabelModal.info.models" :key="m" :value="m">{{ m }}</option>
                </select>
              </div>
              <div class="input-row">
                <div class="form-group"><label class="form-label">Event</label>
                  <select class="form-ctrl" v-model="poLabelModal.form.event">
                    <option v-for="ev in poLabelModal.info.events" :key="ev" :value="ev">{{ ev }}</option>
                  </select>
                </div>
                <div class="form-group"><label class="form-label">Activity</label>
                  <select class="form-ctrl" v-model="poLabelModal.form.activity">
                    <option v-for="ac in poLabelModal.info.activities" :key="ac" :value="ac">{{ ac }}</option>
                  </select>
                </div>
              </div>

              <div class="form-group"><label class="form-label">Delivery Date (tanggal di label)</label>
                <input class="form-ctrl" type="date" v-model="poLabelModal.form.date" style="max-width:200px;">
              </div>

              <div class="table-wrap" style="max-height:240px;overflow:auto;border:1px solid var(--border);border-radius:8px;">
                <table>
                  <thead><tr><th style="width:34px;"><input type="checkbox" :checked="poLabelAllChecked" @change="togglePoLabelAll" title="Pilih semua part"></th><th>Part</th><th style="text-align:center;">{{ poLabelModal.mode==='belum' ? 'Qty belum label' : 'Qty order' }}</th><th style="text-align:center;">Qty/Kanban</th><th style="text-align:center;">Label</th><th>Pembagian</th></tr></thead>
                  <tbody>
                    <tr v-if="!poLabelModal.info.parts.length"><td colspan="6" class="no-data">{{ poLabelModal.mode==='belum' ? 'Semua part di PO ini sudah dibuatkan label' : 'PO ini belum punya part' }}</td></tr>
                    <tr v-for="p in poLabelModal.info.parts" :key="p.item_id">
                      <td><input type="checkbox" :checked="poLabelModal.selected[p.item_id]" @change="togglePoLabelRow(p)"></td>
                      <td style="font-size:12px;"><b>{{ p.part_number }}</b><div style="color:var(--text-muted);">{{ p.part_name }}</div></td>
                      <td style="text-align:center;">{{ p.qty }}</td>
                      <td style="text-align:center;">
                        <span v-if="p.qty_per_box">{{ p.qty_per_box }}</span>
                        <span v-else style="background:#fff7ed;color:#c2410c;padding:2px 6px;border-radius:6px;font-size:11px;white-space:nowrap;">belum diisi</span>
                      </td>
                      <td style="text-align:center;font-weight:700;">{{ p.box_count }}</td>
                      <td style="font-size:12px;">{{ p.breakdown }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <div style="margin-top:10px;font-weight:700;">
                Total {{ poLabelTotalTags }} label ({{ poLabelTotalPages }} lembar A4) dari {{ Object.keys(poLabelModal.selected).length }} part
              </div>
              <div v-if="poLabelUnfilled > 0" style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;margin-top:8px;">
                <i class="ti ti-alert-triangle"></i> {{ poLabelUnfilled }} part belum punya Qty/Kanban, jadi seluruh qty-nya dicetak dalam 1 label. Isi dulu lewat Edit Part di Daftar Part kalau mau dibagi per box.
              </div>
              <div v-if="poLabelTotalTags > poLabelModal.info.max_tags" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;border-radius:8px;padding:8px 12px;font-size:12px;margin-top:8px;">
                <i class="ti ti-alert-circle"></i> Jumlah label melebihi batas {{ poLabelModal.info.max_tags }}. Cek Qty/Kanban part-nya.
              </div>
              <div v-if="poLabelTotalTags > 0" style="font-size:12px;color:var(--text-muted);margin-top:8px;">
                Setelah Download, part yang dicentang ditandai <b>sudah dibuatkan label</b>.
              </div>
            </template>
          </div>
          <div class="modal-footer">
            <button class="btn btn-outline" @click="poLabelModal.show=false">Batal</button>
            <button class="btn btn-primary" @click="submitPoLabel" :disabled="poLabelModal.loading || poLabelModal.generating || !poLabelModal.info || !poLabelTotalTags || poLabelTotalTags > poLabelModal.info.max_tags">
              <i class="ti ti-download"></i> {{ poLabelModal.generating ? 'Membuat PDF...' : 'Download (' + poLabelTotalTags + ' label)' }}
            </button>
          </div>
        </div>
      </div>

      <!-- MODAL EDIT SURAT JALAN -->
      <div v-if="sjEditModal.show" class="modal-backdrop" @click.self="sjEditModal.show=false">
        <div class="modal-box">
          <div class="modal-header">
            <span><i class="ti ti-edit" style="color:var(--primary);"></i> Edit Surat Jalan</span>
            <button class="modal-close" @click="sjEditModal.show=false"><i class="ti ti-x"></i></button>
          </div>
          <div class="modal-body">
            <div class="form-group"><label class="form-label">No. Surat Jalan</label>
              <input class="form-ctrl" type="text" v-model="sjEditModal.form.no_surat_jalan" placeholder="Contoh: 010/BTI/SJ/X/2026">
            </div>
            <div class="form-group"><label class="form-label">Delivery To</label>
              <input class="form-ctrl" type="text" v-model="sjEditModal.form.delivery_to" placeholder="Nama tujuan / customer">
            </div>
            <div class="form-group"><label class="form-label">Tanggal</label>
              <input class="form-ctrl" type="date" v-model="sjEditModal.form.date">
            </div>
            <div class="form-group"><label class="form-label">Project</label>
              <input class="form-ctrl" type="text" v-model="sjEditModal.form.project" placeholder="Nama project (opsional)">
            </div>
            <div style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;border-radius:8px;padding:8px 12px;font-size:12px;">
              <i class="ti ti-alert-triangle"></i> Yang berubah cuma data di sistem. <b>File PDF yang sudah pernah dicetak tidak ikut berubah</b>, jadi tetap menampilkan isi saat pertama dibuat.
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-outline" @click="sjEditModal.show=false">Batal</button>
            <button class="btn btn-primary" @click="submitSJEdit" :disabled="sjEditModal.loading">
              <i class="ti ti-device-floppy"></i> {{ sjEditModal.loading ? 'Menyimpan...' : 'Simpan' }}
            </button>
          </div>
        </div>
      </div>

      <!-- MODAL SJ SUDAH KEMBALI -->
      <div v-if="returnModal.show" class="modal-backdrop" @click.self="returnModal.show=false">
        <div class="modal-box">
          <div class="modal-header">
            <span><i class="ti ti-check" style="color:var(--primary);"></i> SJ Sudah Kembali — {{ returnModal.sj?.no_surat_jalan || '-' }}</span>
            <button class="modal-close" @click="returnModal.show=false"><i class="ti ti-x"></i></button>
          </div>
          <div class="modal-body">
            <div class="form-group"><label class="form-label">Tanggal Kembali *</label>
              <input class="form-ctrl" type="date" v-model="returnModal.date">
            </div>
            <div style="font-size:12px;color:var(--text-muted);">Pilih tanggal Surat Jalan ini kembali (bisa tanggal kapan saja).</div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-outline" @click="returnModal.show=false">Batal</button>
            <button class="btn btn-primary" @click="submitReturn" :disabled="returnModal.loading">
              <i class="ti ti-device-floppy"></i> {{ returnModal.loading ? 'Menyimpan...' : 'Simpan' }}
            </button>
          </div>
        </div>
      </div>

      <!-- MODAL PREVIEW SURAT JALAN -->
      <div v-if="sjPreview.show" class="modal-backdrop" @click.self="closeSJPreview">
        <div class="modal-box" style="width:min(820px, 92vw);height:min(880px, 90vh);display:flex;flex-direction:column;">
          <div class="modal-header">
            <span>Preview Surat Jalan</span>
            <button class="modal-close" @click="closeSJPreview"><i class="ti ti-x"></i></button>
          </div>
          <div class="modal-body" style="flex:1;padding:0;overflow:hidden;">
            <div v-if="sjPreview.loading" style="display:flex;align-items:center;justify-content:center;height:100%;color:var(--text-muted);">Memuat preview...</div>
            <iframe v-else :src="sjPreview.url" style="width:100%;height:100%;border:none;"></iframe>
          </div>
          <div class="modal-footer">
            <button class="btn btn-outline btn-sm" @click="closeSJPreview">Tutup</button>
            <a :href="sjPreview.url" download="surat-jalan.pdf" class="btn btn-sm" style="text-decoration:none;">
              <i class="ti ti-download"></i> Download
            </a>
          </div>
        </div>
      </div>

      <!-- AUDIT TRAIL -->
      <div class="page" v-if="page==='auditlog'">
        <div class="card">
          <div class="card-header"><span class="card-title"><i class="ti ti-shield-lock"></i> Audit Trail</span></div>
          <div class="card-body" style="padding-bottom:8px;">
            <div class="filter-row">
              <select class="form-ctrl" v-model="auditFilter.action" @change="loadActivityLogs" style="max-width:160px;">
                <option value="">Semua Aksi</option>
                <option value="create">Create</option>
                <option value="update_price">Update Price</option>
                <option value="import_price">Import Price</option>
                <option value="import">Import</option>
                <option value="delete">Delete</option>
                <option value="approve">Approve</option>
                <option value="user_create">Tambah User</option>
                <option value="user_update">Edit User</option>
                <option value="user_reset_password">Reset Password</option>
                <option value="user_deactivate">Nonaktifkan User</option>
                <option value="user_activate">Aktifkan User</option>
              </select>
              <button class="btn btn-outline btn-sm" @click="loadActivityLogs" :disabled="loadingAuditLogs">
                <i class="ti ti-refresh"></i> Refresh
              </button>
              <button class="btn btn-success btn-sm" @click="exportAuditExcel" :disabled="loadingExportAudit">
                <i class="ti ti-file-spreadsheet"></i> {{ loadingExportAudit ? 'Menyiapkan...' : 'Export Excel' }}
              </button>
            </div>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr><th>Waktu</th><th>User</th><th>Role</th><th>Aksi</th><th>Deskripsi</th></tr>
              </thead>
              <tbody>
                <tr v-if="!loadingAuditLogs && activityLogs.length === 0"><td colspan="5" class="no-data">Belum ada aktivitas tercatat</td></tr>
                <tr v-for="log in activityLogs" :key="log.id">
                  <td style="white-space:nowrap;">{{ formatDateTime(log.created_at) }}</td>
                  <td>{{ log.user_name || '-' }}</td>
                  <td><span class="badge badge-ok" style="text-transform:capitalize;">{{ log.role || '-' }}</span></td>
                  <td><span class="badge" style="text-transform:capitalize;">{{ log.action }}</span></td>
                  <td>{{ log.description }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- KELOLA USER (khusus admin) -->
      <div class="page" v-if="page==='users' && isAdmin">
        <div class="card">
          <div class="card-header">
            <span class="card-title"><i class="ti ti-users"></i> Kelola User</span>
            <span style="font-size:12px;color:var(--text-muted);">{{ activeUserCount }} aktif dari {{ users.length }} user</span>
          </div>
          <div class="card-body" style="padding-bottom:8px;">
            <div class="filter-row">
              <input class="form-ctrl" type="text" v-model="userSearch" placeholder="Cari username / email / role...">
              <button class="btn btn-outline btn-sm" @click="loadUsers" :disabled="loadingUsers"><i class="ti ti-refresh"></i> Refresh</button>
              <button class="btn btn-primary" style="white-space:nowrap;" @click="openAddUser"><i class="ti ti-user-plus"></i> Tambah User</button>
            </div>
          </div>
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Login Terakhir</th><th>Aksi</th></tr>
              </thead>
              <tbody>
                <tr v-if="!loadingUsers && filteredUsers.length === 0"><td colspan="6" class="no-data">Tidak ada user</td></tr>
                <tr v-for="u in filteredUsers" :key="u.id" :style="u.is_active ? '' : 'opacity:.6;'">
                  <td><strong>{{ u.name }}</strong><span v-if="isSelf(u)" style="font-size:11px;color:var(--text-muted);margin-left:6px;">(kamu)</span></td>
                  <td>{{ u.email }}</td>
                  <td><span class="badge badge-ok">{{ roleLabel(u.role) }}</span></td>
                  <td><span class="badge" :class="u.is_active ? 'badge-ok' : 'badge-danger'">{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                  <td style="white-space:nowrap;">{{ u.last_login_at ? formatDateTime(u.last_login_at) : 'Belum pernah' }}</td>
                  <td style="white-space:nowrap;">
                    <button class="btn btn-outline btn-sm" @click="openEditUser(u)" title="Edit user"><i class="ti ti-edit"></i></button>
                    <button class="btn btn-outline btn-sm" @click="openResetPassword(u)" title="Reset password"><i class="ti ti-key"></i></button>
                    <button class="btn btn-outline btn-sm" @click="toggleUserActive(u)" :disabled="isSelf(u)" :title="isSelf(u) ? 'Tidak bisa menonaktifkan akun sendiri' : (u.is_active ? 'Nonaktifkan' : 'Aktifkan')">
                      <i class="ti" :class="u.is_active ? 'ti-user-off' : 'ti-user-check'"></i>
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- MODAL TAMBAH / EDIT USER -->
        <div v-if="userModal.show" class="modal-backdrop" @click.self="userModal.show=false">
          <div class="modal-box">
            <div class="modal-header">
              <span><i class="ti ti-user" style="color:var(--primary);"></i> {{ userModal.id ? 'Edit User' : 'Tambah User' }}</span>
              <button class="modal-close" @click="userModal.show=false"><i class="ti ti-x"></i></button>
            </div>
            <div class="modal-body">
              <div class="form-group"><label class="form-label">Username *</label><input class="form-ctrl" type="text" v-model="userModal.form.name" maxlength="100" placeholder="Dipakai untuk login"></div>
              <div class="form-group"><label class="form-label">Email *</label><input class="form-ctrl" type="email" v-model="userModal.form.email" maxlength="255" placeholder="nama@stockcontrol.com"></div>
              <div class="form-group">
                <label class="form-label">Role *</label>
                <select class="form-ctrl" v-model="userModal.form.role" :disabled="userModal.id && isSelf({id: userModal.id})">
                  <option v-for="r in ROLE_OPTIONS" :key="r.value" :value="r.value">{{ r.label }}</option>
                </select>
                <div v-if="userModal.id && isSelf({id: userModal.id})" style="font-size:12px;color:var(--text-muted);margin-top:4px;">Role akun sendiri tidak bisa diubah.</div>
              </div>
              <div v-if="!userModal.id" class="form-group"><label class="form-label">Password awal * <span style="font-weight:400;color:var(--text-muted);">(min. 6 karakter)</span></label><input class="form-ctrl" type="text" v-model="userModal.form.password" autocomplete="new-password" placeholder="Kasih tahu user-nya langsung"></div>
              <div v-if="userModal.id" style="font-size:12px;color:var(--text-muted);">Kalau role diubah, user itu otomatis keluar dan harus login ulang. Untuk ganti password pakai tombol kunci di tabel.</div>
            </div>
            <div class="modal-footer">
              <button class="btn btn-outline" @click="userModal.show=false">Batal</button>
              <button class="btn btn-primary" @click="submitUser" :disabled="userModal.loading">
                <i class="ti ti-device-floppy"></i> {{ userModal.loading ? 'Menyimpan...' : 'Simpan' }}
              </button>
            </div>
          </div>
        </div>

        <!-- MODAL RESET PASSWORD -->
        <div v-if="resetModal.show" class="modal-backdrop" @click.self="resetModal.show=false">
          <div class="modal-box">
            <div class="modal-header">
              <span><i class="ti ti-key" style="color:var(--primary);"></i> Reset Password - {{ resetModal.user?.name }}</span>
              <button class="modal-close" @click="resetModal.show=false"><i class="ti ti-x"></i></button>
            </div>
            <div class="modal-body">
              <div class="form-group"><label class="form-label">Password baru * <span style="font-weight:400;color:var(--text-muted);">(min. 6 karakter)</span></label><input class="form-ctrl" type="text" v-model="resetModal.password" autocomplete="new-password" placeholder="Kasih tahu user-nya langsung"></div>
              <div style="font-size:12px;color:var(--text-muted);">Sesi login lama user ini akan ditutup, jadi dia harus login lagi pakai password baru.</div>
            </div>
            <div class="modal-footer">
              <button class="btn btn-outline" @click="resetModal.show=false">Batal</button>
              <button class="btn btn-primary" @click="submitResetPassword" :disabled="resetModal.loading">
                <i class="ti ti-key"></i> {{ resetModal.loading ? 'Menyimpan...' : 'Reset Password' }}
              </button>
            </div>
          </div>
        </div>
      </div>

    </div><!-- end .main -->

    <!-- MODAL SURAT JALAN (global, dipakai dari halaman History maupun Rekap PO) -->
    <div v-if="sjModal.show" style="position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:999;display:flex;align-items:center;justify-content:center;">
      <div class="card" style="width:380px;margin:0;max-height:90vh;overflow-y:auto;">
        <div class="card-header"><span class="card-title">Detail Surat Jalan</span></div>
        <div class="card-body">
          <div v-if="sjPlantMixed" style="background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;padding:10px 12px;margin-bottom:12px;font-size:12px;color:#9a3412;">
            <b><i class="ti ti-alert-triangle"></i> Barang yang dipilih untuk lebih dari 1 customer.</b><br>Satu Surat Jalan hanya untuk satu customer. Pilih customer untuk Surat Jalan ini:
            <div style="display:flex;flex-direction:column;gap:6px;margin-top:8px;">
              <button v-for="g in sjPlantInfo.groups" :key="g.plant" class="btn btn-outline btn-sm" style="justify-content:flex-start;" @click="pickSjPlant(g.plant)">
                {{ g.plant }} — {{ g.count }} transaksi<span v-if="sjPlantInfo.noneIds.length"> + {{ sjPlantInfo.noneIds.length }} tanpa customer</span>
              </button>
            </div>
          </div>
          <div v-else-if="sjPlantSingle" style="font-size:12px;color:var(--text-muted);margin-bottom:10px;"><i class="ti ti-building-factory-2"></i> Customer: <b>{{ sjPlantSingle }}</b></div>
          <label style="font-size:12px;font-weight:600;">No. Surat Jalan</label>
          <input class="form-ctrl" style="margin:6px 0 12px;" v-model="sjModal.no_surat_jalan" placeholder="Contoh: SJ-001/VIII/2026">
          <label style="font-size:12px;font-weight:600;">Delivery To</label>
          <input class="form-ctrl" style="margin:6px 0 12px;" v-model="sjModal.delivery_to" placeholder="Nama tujuan / customer">
          <label style="font-size:12px;font-weight:600;">Tanggal <span style="font-weight:400;color:var(--text-muted);">(opsional, default hari ini)</span></label>
          <input class="form-ctrl" style="margin:6px 0 12px;" type="date" v-model="sjModal.date">
          <label style="font-size:12px;font-weight:600;">Project</label>
          <input class="form-ctrl" style="margin:6px 0 12px;" v-model="sjModal.project" placeholder="Nama project (opsional)">
          <label style="font-size:12px;font-weight:600;">No. PO</label>
          <select class="form-ctrl" style="margin:6px 0 16px;" v-model="sjModal.no_po" @focus="loadPOList">
            <option value="">-- Ga terikat PO --</option>
            <option v-for="po in poList.filter(p => p.status !== 'closed')" :key="po.id" :value="po.po_number">{{ po.po_number }}</option>
            <optgroup label="PO Closed (pilih ini untuk SJ replacement)">
              <option v-for="po in poList.filter(p => p.status === 'closed')" :key="'c' + po.id" :value="po.po_number">{{ po.po_number }}</option>
            </optgroup>
          </select>
          <div style="display:flex;gap:8px;">
            <button class="btn" style="flex:1;background:var(--surface2);color:var(--text);" @click="sjModal.show=false">Batal</button>
            <button class="btn btn-primary" style="flex:1;" @click="submitSJModal" :disabled="sjModal.loading || sjPlantInfo.loading || sjPlantMixed">
              {{ sjModal.loading ? 'Membuat...' : 'Download' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- MOBILE NAV -->
    <nav class="mobile-nav">
      <div class="mobile-nav-inner">
        <div class="nav-tab" :class="{active: page==='dashboard'}" @click="goPage('dashboard')"><i class="ti ti-layout-dashboard"></i><span>Dashboard</span></div>
        <div class="nav-tab" :class="{active: page==='input'}" @click="goPage('input')" v-if="canManage"><i class="ti ti-circle-plus"></i><span>Input</span></div>
        <div class="nav-tab" :class="{active: page==='porekap'}" @click="goPage('porekap')" style="position:relative;">
          <i class="ti ti-list-details"></i><span>PO</span>
          <span v-if="pendingApprovalCount > 0" style="position:absolute;top:0;right:22%;background:#ef4444;color:#fff;border-radius:999px;min-width:16px;height:16px;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;padding:0 3px;">{{ pendingApprovalCount }}</span>
        </div>
        <div class="nav-tab" :class="{active: page==='partlist'}" @click="goPage('partlist')"><i class="ti ti-box"></i><span>Part</span></div>
        <div class="nav-tab" :class="{active: page==='history' || page==='sjhistory'}" @click="goPage('history')" style="position:relative;">
          <i class="ti ti-history"></i><span>History</span>
          <span v-if="(sjBelumKembaliCount + qcBadgeCount) > 0" style="position:absolute;top:0;right:22%;background:#ef4444;color:#fff;border-radius:999px;min-width:16px;height:16px;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;padding:0 3px;">{{ sjBelumKembaliCount + qcBadgeCount }}</span>
        </div>
      </div>
    </nav>

  </div>
</div>

<script type="module" src="js/main.js?v=64"></script>
</body>
</html>