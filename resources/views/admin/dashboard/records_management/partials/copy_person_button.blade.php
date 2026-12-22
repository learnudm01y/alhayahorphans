{{-- المتغيرات: copyBlocks (مصفوفة ['title' => string, 'rows' => ['الحقل' => القيمة]])، copyLabel، copyBtnClass، copyBtnExtraClass --}}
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
@endphp
@if(!empty($preparedCopyBlocks))
<button type="button"
        class="btn btn-sm {{ $copyBtnClass ?? 'btn-outline-secondary' }} record-copy-btn {{ $copyBtnExtraClass ?? '' }}"
        data-copy-payload='@json(['blocks' => $preparedCopyBlocks], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_TAG)'>
    <i class="bi bi-clipboard"></i> <span class="record-copy-label">{{ $copyLabel ?? 'نسخ البيانات' }}</span>
</button>
@endif
