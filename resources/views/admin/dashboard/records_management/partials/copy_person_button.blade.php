{{-- المتغيرات: copyBlocks، copyLabel، copyBtnClass، copyBtnExtraClass، واختياري copyTsv (صفوف من 8 خلايا جاهزة للصق في إكسل)، tsvLabel، tsvBtnExtraClass --}}
@php
    $preparedCopyBlocks = [];
    foreach (($copyBlocks ?? []) as $blk) {
        $cleanRows = [];
        foreach (($blk['rows'] ?? []) as $lbl => $val) {
            if (is_array($val) || is_object($val)) {
                continue;
            }
            $str = trim((string) ($val ?? ''));
            if ($str !== '' && $str !== '-') {
                $cleanRows[$lbl] = $str;
            }
        }
        $blkTitle = trim((string) ($blk['title'] ?? ''));
        if ($blkTitle !== '' || !empty($cleanRows)) {
            $preparedCopyBlocks[] = ['title' => $blkTitle, 'rows' => $cleanRows];
        }
    }

    $preparedTsvRows = [];
    foreach (($copyTsv ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $cells = [];
        for ($i = 0; $i < 8; $i++) {
            $val = $row[$i] ?? '';
            if (is_array($val) || is_object($val)) {
                $val = '';
            }
            $cells[] = trim(preg_replace('/[\t\r\n]+/u', ' ', (string) $val));
        }
        if (implode('', $cells) !== '') {
            $preparedTsvRows[] = $cells;
        }
    }
@endphp
@if(!empty($preparedCopyBlocks) || !empty($preparedTsvRows))
<span class="record-copy-group d-inline-flex flex-wrap gap-1 align-items-center">
    @if(!empty($preparedCopyBlocks))
    <button type="button"
            class="btn btn-sm {{ $copyBtnClass ?? 'btn-outline-secondary' }} record-copy-btn {{ $copyBtnExtraClass ?? '' }}"
            data-copy-payload='@json(['blocks' => $preparedCopyBlocks], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_TAG)'>
        <i class="bi bi-clipboard"></i> <span class="record-copy-label">{{ $copyLabel ?? 'نسخ البيانات' }}</span>
    </button>
    @endif
    @if(!empty($preparedTsvRows))
    <button type="button"
            title="نسخ بصيغة أعمدة تُلصق مباشرة في إكسل: اسم الفرد، هوية الفرد، اسم المعيل، هوية المعيل، رقم الجوال، الجوال البديل، المدينة، العنوان"
            class="btn btn-sm btn-outline-success record-tsv-btn {{ $tsvBtnExtraClass ?? '' }}"
            data-copy-tsv='@json($preparedTsvRows, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_TAG)'>
        <i class="bi bi-file-earmark-excel"></i> <span class="record-tsv-label">{{ $tsvLabel ?? 'نسخ لإكسل' }}</span>
    </button>
    @endif
</span>
@endif
