{{-- المتغيرات: copyBlocks، copyLabel، copyBtnExtraClass، واختياري copyTsv (صفوف من 8 خلايا جاهزة للصق في إكسل)، tsvLabel، tsvBtnExtraClass، opsLabel --}}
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
@if(!empty($preparedCopyBlocks) || !empty($preparedTsvRows) || !empty($extraMenuItemsView))
<div class="btn-group record-ops-group">
    <button type="button"
            class="btn btn-sm btn-outline-primary dropdown-toggle record-ops-toggle"
            data-bs-toggle="dropdown"
            data-bs-auto-close="outside"
            aria-expanded="false">
        <i class="bi bi-sliders me-1"></i><span class="record-ops-label">{{ $opsLabel ?? 'عمليات' }}</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width: 240px;">
        @if(!empty($preparedCopyBlocks))
        <li>
            <button type="button"
                    class="dropdown-item record-copy-btn {{ $copyBtnExtraClass ?? '' }}"
                    data-copy-payload='@json(['blocks' => $preparedCopyBlocks], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_TAG)'>
                <i class="bi bi-clipboard me-2"></i><span class="record-copy-label">{{ $copyLabel ?? 'نسخ البيانات' }}</span>
            </button>
        </li>
        @endif
        @if(!empty($preparedTsvRows))
        <li>
            <button type="button"
                    title="نسخ بصيغة أعمدة تُلصق مباشرة في إكسل: اسم الفرد، هوية الفرد، اسم المعيل، هوية المعيل، رقم الجوال، الجوال البديل، المدينة، العنوان"
                    class="dropdown-item record-tsv-btn {{ $tsvBtnExtraClass ?? '' }}"
                    data-copy-tsv='@json($preparedTsvRows, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_TAG)'>
                <i class="bi bi-file-earmark-excel me-2 text-success"></i><span class="record-tsv-label">{{ $tsvLabel ?? 'نسخ لإكسل' }}</span>
            </button>
        </li>
        @endif
        @if(!empty($extraMenuItemsView))
            @if(!empty($preparedCopyBlocks) || !empty($preparedTsvRows))
            <li><hr class="dropdown-divider"></li>
            @endif
            @include($extraMenuItemsView, $extraMenuItemsData ?? [])
        @endif
    </ul>
</div>
@endif
