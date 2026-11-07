{{--
  Surat Jalan — reproduksi form resmi FM-PCD-002 rev.00 (08-06-2020).
  Semua posisi dalam pt, diambil dari geometri asli surat-jalan-template.pdf
  (Letter 612x792). Jangan ubah angka koordinat tanpa mengukur ulang PDF-nya.

  Multi-halaman: item dipecah per halaman berdasarkan TOTAL TINGGI baris
  (bukan jumlah item), jadi 22 item satu-baris = 1 lembar penuh, dan kalau ada
  nama part yang turun jadi 2-3 baris, lembar itu otomatis memuat lebih sedikit.
  Kop, No SJ, DELIVERY/DATE, PROJECT/NO. PO, dan tanda tangan diulang persis
  sama di tiap lembar. Kolom NO lanjut (23, 24, ...) antar lembar.
--}}
@php
    use App\Support\PdfText;

    $BODY   = 448.4;   // tinggi area isi tabel (475.5 - 27.1 header)
    $LINE   = 9;       // tinggi satu baris teks
    $MINROW = 20;      // tinggi minimum satu item

    // Lebar pakai tiap kolom = lebar kolom dikurangi padding kiri-kanan (3+3).
    $W_NAMA = 152.9;
    $W_PNUM = 128.2;
    $W_KET  = 42.1;
    $W_UNIQ = 42.0;   // kolom UNIQ lebar 48pt dikurangi padding 3+3

    // Teks panjang dibiarkan turun ke baris berikutnya pada ukuran font penuh.
    // Tinggi tiap baris dihitung di sini supaya baris pengisi bisa menutup
    // sisanya dan batas bawah tabel tetap jatuh di 663.8pt seperti form asli.
    // Replacement (kirim ulang part NG untuk PO yang sudah close): kalau SEMUA item replacement,
    // lembar diberi cap "REPLACEMENT". Kalau campur, hanya baris replacement yang diberi tanda.
    $replCount = collect($items)->filter(fn ($i) => ($i->kategori_keluar ?? null) === 'replacement')->count();
    $allRepl   = $replCount > 0 && $replCount === collect($items)->count();
    $mixedRepl = $replCount > 0 && !$allRepl;

    $rows = [];
    foreach ($items as $item) {
        $ketRaw = ($item->type === 'masuk' ? $item->supplier : $item->tujuan) ?: '-';

        $namaRaw = $item->part->part_name ?? '-';
        if ($mixedRepl && ($item->kategori_keluar ?? null) === 'replacement') {
            $namaRaw .= ' [REPLACEMENT]';
        }

        [$nama, $szNama] = PdfText::fitWords($namaRaw, $W_NAMA);
        [$pnum, $szPnum] = PdfText::fitWords($item->part->part_number ?? '-', $W_PNUM);
        [$ket,  $szKet]  = PdfText::fitWords($ketRaw, $W_KET);

        // UNIQ diambil dari data part; yang belum diisi tampil "-"
        $uniqRaw = trim((string) ($item->part->uniq ?? '')) ?: '-';
        [$uniq, $szUniq] = PdfText::fitWords($uniqRaw, $W_UNIQ);

        $n = max(
            PdfText::lines($nama, $W_NAMA, $szNama),
            PdfText::lines($pnum, $W_PNUM, $szPnum),
            PdfText::lines($ket,  $W_KET,  $szKet),
            PdfText::lines($uniq, $W_UNIQ, $szUniq),
        );

        $rows[] = [
            'item' => $item, 'h' => max($MINROW, $n * $LINE),
            'nama' => $nama, 'szNama' => $szNama,
            'pnum' => $pnum, 'szPnum' => $szPnum,
            'ket'  => $ket,  'szKet'  => $szKet,
            'uniq' => $uniq, 'szUniq' => $szUniq,
        ];
    }

    // Pecah jadi halaman: tambah baris ke halaman berjalan selama total tinggi
    // masih <= $BODY; kalau tidak muat, mulai halaman baru.
    $pages   = [];
    $curRows = [];
    $curH    = 0;
    $seq     = 0; // nomor urut item global, lanjut antar halaman (JANGAN pakai $no: itu No. Surat Jalan dari controller)

    foreach ($rows as $r) {
        if (! empty($curRows) && $curH + $r['h'] > $BODY) {
            $pages[] = ['rows' => $curRows, 'fill' => max(0, $BODY - $curH)];
            $curRows = [];
            $curH    = 0;
        }
        $r['no']   = ++$seq;
        $curRows[] = $r;
        $curH     += $r['h'];
    }

    // Halaman terakhir (atau satu halaman kosong kalau tidak ada item).
    $pages[] = ['rows' => $curRows, 'fill' => max(0, $BODY - $curH)];
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  @page { margin: 0; }
  body {
    margin: 0;
    font-family: Helvetica, Arial, sans-serif;
    font-size: 8pt;
    color: #000;
  }
  .abs { position: absolute; }
  table { border-collapse: collapse; }
  .bx td, .bx th { border: 0.8pt solid #000; }

  /* ---------- satu lembar ---------- */
  /* Tinggi sedikit di bawah 792pt supaya dompdf tidak membuat halaman kosong
     ekstra karena pembulatan. Semua elemen .abs diposisikan relatif ke lembar. */
  .page { position: relative; width: 612pt; height: 788pt; overflow: hidden; }
  .page + .page { page-break-before: always; }

  /* ---------- kop ---------- */
  .company  { left: 40.9pt; top: 24pt;   font-size: 10.5pt; font-weight: bold; }
  .seccust  { left: 40.9pt; top: 39pt;   width: 124.1pt; font-size: 7pt; }
  .seccust td { padding: 1pt 3pt; }
  .norev    { left: 389.6pt; top: 23.5pt; width: 141.2pt; font-size: 7.5pt; }
  .norev td { padding: 1pt 4pt; }

  .title    { left: 205.6pt; top: 72pt;  width: 183.1pt; text-align: center;
              font-size: 21pt; font-weight: bold; text-decoration: underline; }
  .nobox    { left: 208.7pt; top: 108.8pt; width: 169.3pt; height: 22.9pt;
              border: 0.8pt solid #000; font-size: 9pt; font-weight: bold; }
  .nobox span { display: block; padding: 6pt 0 0 8pt; }
  /* cap REPLACEMENT: di kanan kotak NO, tidak menimpa kop maupun baris info */
  .replstamp { left: 400pt; top: 110.5pt; width: 130pt; height: 20pt; border: 1.6pt solid #000;
               font-size: 11pt; font-weight: bold; text-align: center; line-height: 20pt; letter-spacing: 1pt; }

  /* ---------- baris info ---------- */
  .info { font-size: 8.5pt; }
  .info td { padding: 1pt 0; }
  .info .lbl { width: 66pt; }
  .info .sep { width: 10pt; }
  .info-l { left: 76pt;  top: 160pt; }
  .info-r { left: 361pt; top: 160pt; }

  /* ---------- tabel item ---------- */
  /* Sengaja auto-layout: table-layout:fixed diabaikan dompdf (kolom jadi
     rata semua). Lebar dijaga lewat <th> + PdfText::fit() yang memastikan
     tidak ada kata melebihi lebar kolomnya. */
  .items { left: 28.2pt; top: 188.3pt; width: 516pt; }
  .items th {
    border: 0.8pt solid #000;
    height: 27.1pt;
    font-size: 8pt;
    font-weight: normal;
    text-align: center;
    vertical-align: middle;
  }
  .items td {
    border-left: 0.8pt solid #000;
    border-right: 0.8pt solid #000;
    border-top: none;
    border-bottom: none;
    font-size: 8.5pt;
    padding: 0 3pt;
    vertical-align: middle;
    word-wrap: break-word;
    overflow-wrap: break-word;
  }
  .items td.c { text-align: center; }
  /* tinggi baris pengisi dihitung per halaman, diisi inline di bawah */
  .items tr.fill td { border-bottom: 0.8pt solid #000; }

  /* ---------- blok tanda tangan ---------- */
  .sign { top: 676pt; width: 83pt; font-size: 7pt; }
  .sign .cap { text-align: center; padding-bottom: 1pt; border-bottom: 0.8pt solid #000; }
  .sign table { width: 83pt; margin-top: 3pt; }
  .sign td { border: 0.8pt solid #000; padding: 1pt 3pt; }
  .sign td.h { text-align: center; height: 12pt; }
  .sign td.kend  { height: 12pt; }
  .sign td.blank { height: 37pt; }
  .sign td.foot  { height: 12pt; }
</style>
</head>
<body>

@foreach ($pages as $pg)
<div class="page">

  {{-- ===== KOP KIRI ===== --}}
  <div class="abs company">PT. BONECOM TRICOM</div>

  <table class="abs seccust bx">
    <tr><td colspan="2" style="text-align:center; height:13pt;">SECURITY CUSTOMER</td></tr>
    <tr><td style="width:43pt; height:20pt;">DATE</td><td rowspan="2" style="width:81pt;">&nbsp;</td></tr>
    <tr><td style="height:20pt;">&nbsp;</td></tr>
    <tr><td style="height:20pt;">TIME</td><td rowspan="2">&nbsp;</td></tr>
    <tr><td style="height:21.6pt;">&nbsp;</td></tr>
  </table>

  {{-- ===== KOP KANAN ===== --}}
  <table class="abs norev bx">
    <tr><td style="width:61pt;">NO</td><td style="width:80pt;">: FM - PCD -002</td></tr>
    <tr><td>REVISI</td><td>: 00 / 08-06-2020</td></tr>
  </table>

  {{-- ===== JUDUL ===== --}}
  <div class="abs title">SURAT JALAN</div>
  <div class="abs nobox"><span>NO : {{ $no ?? '' }}</span></div>
  @if ($allRepl)
    <div class="abs replstamp">REPLACEMENT</div>
  @endif

  {{-- ===== INFO ===== --}}
  <table class="abs info info-l">
    <tr><td class="lbl">DELIVERY</td><td class="sep">:</td><td>{{ $delivery_to ?: '' }}</td></tr>
    <tr><td class="lbl">DATE</td><td class="sep">:</td><td>{{ $date }}</td></tr>
  </table>

  <table class="abs info info-r">
    <tr><td class="lbl">PROJECT</td><td class="sep">:</td><td>{{ $project ?? '' }}</td></tr>
    <tr><td class="lbl">NO. PO</td><td class="sep">:</td><td>{{ $no_po ?? '' }}</td></tr>
  </table>

  {{-- ===== TABEL ITEM ===== --}}
  <table class="abs items">
    <thead>
      <tr>
        <th style="width:30pt;">NO</th>
        <th style="width:158.9pt;">PART NAME</th>
        <th style="width:134.2pt;">PART NO</th>
        <th style="width:48pt;">UNIQ</th>
        <th style="width:48pt;">QTY</th>
        <th style="width:48pt;">SATUAN</th>
        <th style="width:48.1pt;">KET</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($pg['rows'] as $r)
        {{-- tinggi ditaruh di sel, bukan di <tr>: dompdf mengabaikan height pada baris --}}
        <tr>
          <td class="c" style="height:{{ $r['h'] }}pt;">{{ $r['no'] }}</td>
          <td style="font-size:{{ $r['szNama'] }}pt; line-height:{{ $LINE }}pt;">{{ $r['nama'] }}</td>
          <td style="font-size:{{ $r['szPnum'] }}pt; line-height:{{ $LINE }}pt;">{{ $r['pnum'] }}</td>
          <td class="c" style="font-size:{{ $r['szUniq'] }}pt; line-height:{{ $LINE }}pt;">{{ $r['uniq'] }}</td>
          <td class="c">{{ $r['item']->qty }}</td>
          <td class="c">PCS</td>
          <td style="font-size:{{ $r['szKet'] }}pt; line-height:{{ $LINE }}pt;">{{ $r['ket'] }}</td>
        </tr>
      @endforeach
      <tr class="fill">
        <td style="height:{{ $pg['fill'] }}pt;"></td><td></td><td></td><td></td><td></td><td></td><td></td>
      </tr>
    </tbody>
  </table>

  {{-- ===== TANDA TANGAN ===== --}}
  <div class="abs sign" style="left:40.9pt;">
    <div class="cap">CUSTOMER</div>
    <table><tr><td class="h">RECEIVING</td></tr><tr><td class="blank"></td></tr><tr><td class="foot"></td></tr></table>
  </div>

  <div class="abs sign" style="left:173.2pt;">
    <div class="cap">DELIVERY</div>
    <table><tr><td class="h">PREPARED</td></tr><tr><td class="kend">KEND. NO :</td></tr><tr><td class="blank" style="height:23pt;"></td></tr><tr><td class="foot"></td></tr></table>
  </div>

  <div class="abs sign" style="left:297.2pt;">
    <div class="cap">SUPPLIER</div>
    <table><tr><td class="h">SECURITY</td></tr><tr><td class="blank"></td></tr><tr><td class="foot"></td></tr></table>
  </div>

  <div class="abs sign" style="left:437.6pt;">
    <div class="cap">SUPPLIER</div>
    <table><tr><td class="h">PREPARED</td></tr><tr><td class="blank"></td></tr><tr><td class="foot"></td></tr></table>
  </div>

</div>
@endforeach

</body>
</html>