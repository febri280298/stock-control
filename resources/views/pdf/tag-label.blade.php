{{--
  Tag Label per box — reproduksi form tag (TAG_LABEL.pdf), A4 portrait, 4 tag per lembar (2 x 2).
  Semua posisi dalam pt, diukur dari geometri asli TAG_LABEL.pdf (kotak tag: 279.9 x 388.9 pt).
  Jangan ubah angka koordinat tanpa mengukur ulang PDF-nya.

  Data dari SuratJalanController@label:
    $tags     = [['part_number','part_name','supplier','qty'], ...]  (1 elemen = 1 box = 1 tag)
    $project  = teks judul (mis. "737D") -> tampil "737D PROJECT"
    $event    = LOCALIZATION | IMPROVEMENT | PROJECT      (yang dilingkari)
    $activity = ENG TRY | LPE | 1A | MPT | SVP            (yang dilingkari)
    $date     = tanggal Surat Jalan (teks siap tampil)
--}}
@php
    // Titik 0,0 tiap tag = pojok kiri-atas bingkainya di PDF asli (x 9.5, y 27.4).
    $OX = 9.5;
    $OY = 27.4;

    // Posisi tag di halaman: [kiri, atas]
    $slots = [[9.5, 27.4], [299.3, 27.4], [9.5, 424.4], [299.3, 424.4]];

    // Garis / kotak hitam: [x0, y0, x1, y1] dalam koordinat PDF asli.
    $rects = [
        [9.5, 27.4, 289.4, 28.1],     // bingkai atas
        [9.5, 415.6, 289.4, 416.3],   // bingkai bawah
        [9.5, 27.4, 10.2, 416.3],     // bingkai kiri
        [288.6, 27.4, 289.4, 416.3],  // bingkai kanan
        [18.8, 88.9, 20.2, 407.9],    // sisi kiri dalam
        [278.8, 88.9, 280.1, 407.9],  // sisi kanan dalam
        [18.8, 88.9, 280.1, 90.2],    // garis bawah atap / atas judul
        [18.8, 124.4, 280.1, 125.8],  // garis bawah judul
        [18.8, 151.3, 280.1, 152.1],  // garis bawah EVENT
        [85.7, 125.8, 86.4, 152.1],   // sekat EVENT
        [154.1, 125.8, 154.8, 152.1],
        [222.5, 125.8, 223.2, 152.1],
        [18.8, 157.5, 280.1, 158.2],  // garis atas ACTIVITY
        [18.8, 184.1, 280.1, 184.8],  // garis bawah ACTIVITY
        [85.7, 158.2, 86.4, 184.1],   // sekat ACTIVITY
        [119.9, 158.2, 120.6, 184.1],
        [154.1, 158.2, 154.8, 184.1],
        [188.3, 158.2, 189.0, 184.1],
        [222.5, 158.2, 223.2, 184.1],
        [18.8, 310.0, 280.1, 310.7],  // garis atas SUPPLIER CONFIRMATION
        [18.8, 406.6, 280.1, 407.9],  // garis bawah
        // kotak konfirmasi (PCD/PPIC | QUALITY)
        [20.4, 320.0, 237.0, 320.7],
        [20.4, 337.2, 237.0, 337.9],
        [20.4, 398.2, 237.0, 398.9],
        [20.4, 320.0, 21.1, 398.9],
        [128.3, 320.0, 129.0, 398.9],
        [236.3, 320.0, 237.0, 398.9],
    ];

    // Teks pilihan: [x kiri sel, lebar sel, teks]
    $eventCells = [
        'LOCALIZATION' => [86.4, 67.7],
        'IMPROVEMENT'  => [154.8, 67.7],
        'PROJECT'      => [223.2, 55.6],
    ];
    $activityCells = [
        'ENG TRY' => [86.4, 33.5],
        'LPE'     => [120.6, 33.5],
        '1A'      => [154.8, 33.5],
        'MPT'     => [189.0, 33.5],
        'SVP'     => [223.2, 55.6],
    ];

    // Baris isian: label dan posisi atas (koordinat PDF asli)
    $fields = [
        ['PART NO.',       201.2],
        ['PART NAME',      216.7],
        ['TYPE',           232.1],
        ['ECI NO.',        247.6],
        ['SUPPLIER NAME',  263.1],
        ['DELIVERY DATE',  278.6],
        ['QTY',            294.1],
    ];

    // Ukuran huruf menyesuaikan panjang teks supaya tidak keluar kotak.
    $fit = function (string $text, float $width, float $max, float $min, float $k) {
        $len = max(1, mb_strlen($text));
        return round(max($min, min($max, $width / ($len * $k))), 2);
    };

    $titleText = mb_strtoupper(trim((string) $project)) . ' PROJECT';
    $titleSize = $fit($titleText, 236, 25.6, 12, 0.74);

    $chunks = array_chunk($tags, 4);
    if (empty($chunks)) {
        $chunks = [[]];
    }

    // Garis miring atap: dari (19.6,88.6) ke (132.6,40.7) dan (164.8,40.7) ke (277.8,88.6)
    $roofLen = sqrt(113 * 113 + 47.9 * 47.9);
    $roofAng = rad2deg(atan2(47.9, 113));
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  @page { margin: 0; }
  body { margin: 0; font-family: Helvetica, Arial, sans-serif; font-size: 7.1pt; color: #000; }
  .page { position: relative; width: 595pt; height: 838pt; overflow: hidden; }
  .page + .page { page-break-before: always; }
  .tag  { position: absolute; width: 280pt; height: 389pt; }
  .abs  { position: absolute; }
  .r    { position: absolute; background: #000; }
  .t    { position: absolute; white-space: nowrap; line-height: 8pt; font-size: 7.1pt; }
  .b    { font-weight: bold; }
  .c    { text-align: center; }
  .v    { position: absolute; width: 178pt; font-weight: bold; line-height: 8pt; }
  .ring { position: absolute; border: 1.3pt solid #1a1af0; border-radius: 50%; }
</style>
</head>
<body>

@foreach ($chunks as $chunk)
<div class="page">
  @foreach ($chunk as $i => $tag)
    @php
        $sx = $slots[$i][0];
        $sy = $slots[$i][1];
        $vals = [
            $tag['part_number'] ?? '',
            $tag['part_name'] ?? '',
            '',
            '',
            $tag['supplier'] ?? '',
            $date,
            ($tag['qty'] ?? '') . ' PCS',
        ];
    @endphp
    <div class="tag" style="left:{{ $sx }}pt; top:{{ $sy }}pt;">

      {{-- garis & kotak --}}
      @foreach ($rects as $q)
        <div class="r" style="left:{{ round($q[0] - $OX, 2) }}pt; top:{{ round($q[1] - $OY, 2) }}pt; width:{{ round($q[2] - $q[0], 2) }}pt; height:{{ round($q[3] - $q[1], 2) }}pt;"></div>
      @endforeach

      {{-- atap + lubang gantung --}}
      <div class="r" style="left:{{ round(19.6 - $OX, 2) }}pt; top:{{ round(88.6 - $OY - 0.45, 2) }}pt; width:{{ round($roofLen, 2) }}pt; height:0.9pt; transform-origin: 0 50%; transform: rotate(-{{ round($roofAng, 3) }}deg);"></div>
      <div class="r" style="left:{{ round(164.8 - $OX, 2) }}pt; top:{{ round(40.7 - $OY - 0.45, 2) }}pt; width:{{ round($roofLen, 2) }}pt; height:0.9pt; transform-origin: 0 50%; transform: rotate({{ round($roofAng, 3) }}deg);"></div>
      <div class="r" style="left:{{ round(132.6 - $OX, 2) }}pt; top:{{ round(40.7 - $OY - 0.45, 2) }}pt; width:32.2pt; height:0.9pt;"></div>
      <div class="abs" style="left:{{ round(145.0 - $OX, 2) }}pt; top:{{ round(47.3 - $OY, 2) }}pt; width:9.4pt; height:8pt; border:0.9pt solid #000; border-radius:50%;"></div>

      {{-- judul --}}
      <div class="abs c b" style="left:{{ round(20.2 - $OX, 2) }}pt; top:{{ round(95.2 - $OY, 2) }}pt; width:259.9pt; font-size:{{ $titleSize }}pt; line-height:{{ round($titleSize * 1.05, 2) }}pt; white-space:nowrap;">{{ $titleText }}</div>

      {{-- EVENT --}}
      <div class="t b" style="left:{{ round(21.1 - $OX, 2) }}pt; top:{{ round(133.6 - $OY, 2) }}pt; font-size:8.5pt;">EVENT</div>
      @foreach ($eventCells as $name => $cell)
        <div class="t c" style="left:{{ round($cell[0] - $OX, 2) }}pt; top:{{ round(134.2 - $OY, 2) }}pt; width:{{ $cell[1] }}pt;">{{ $name }}</div>
        @if ($event === $name)
          <div class="ring" style="left:{{ round($cell[0] + 2.2 - $OX, 2) }}pt; top:{{ round(124.6 - $OY, 2) }}pt; width:{{ round($cell[1] - 6.4, 2) }}pt; height:25.4pt;"></div>
        @endif
      @endforeach

      {{-- ACTIVITY --}}
      <div class="t b" style="left:{{ round(21.1 - $OX, 2) }}pt; top:{{ round(166.3 - $OY, 2) }}pt; font-size:8.5pt;">ACTIVITY</div>
      @foreach ($activityCells as $name => $cell)
        <div class="t c" style="left:{{ round($cell[0] - $OX, 2) }}pt; top:{{ round(167.0 - $OY, 2) }}pt; width:{{ $cell[1] }}pt;">{{ $name }}</div>
        @if ($activity === $name)
          <div class="ring" style="left:{{ round($cell[0] + 2.2 - $OX, 2) }}pt; top:{{ round(157.3 - $OY, 2) }}pt; width:{{ round($cell[1] - 6.4, 2) }}pt; height:25.4pt;"></div>
        @endif
      @endforeach

      {{-- isian --}}
      @foreach ($fields as $n => $f)
        <div class="t" style="left:{{ round(21.0 - $OX, 2) }}pt; top:{{ round($f[1] - 0.6 - $OY, 2) }}pt;">{{ $f[0] }}</div>
        <div class="t b" style="left:{{ round(87.6 - $OX, 2) }}pt; top:{{ round($f[1] - 0.6 - $OY, 2) }}pt;">:</div>
        @if ($vals[$n] !== '')
          <div class="v" style="left:{{ round(95.5 - $OX, 2) }}pt; top:{{ round($f[1] - 1.0 - $OY, 2) }}pt; font-size:{{ $fit((string) $vals[$n], 178, 7.6, 6.4, 0.66) }}pt;">{{ $vals[$n] }}</div>
        @endif
      @endforeach

      {{-- konfirmasi supplier --}}
      <div class="t" style="left:{{ round(21.0 - $OX, 2) }}pt; top:{{ round(311.0 - $OY, 2) }}pt;">SUPPLIER CONFIRMATION :</div>
      <div class="t c" style="left:{{ round(20.7 - $OX, 2) }}pt; top:{{ round(325.1 - $OY, 2) }}pt; width:107.9pt; font-size:7pt;">PCD/PPIC</div>
      <div class="t c" style="left:{{ round(128.6 - $OX, 2) }}pt; top:{{ round(325.1 - $OY, 2) }}pt; width:107.9pt; font-size:7pt;">QUALITY</div>

    </div>
  @endforeach
</div>
@endforeach

</body>
</html>
