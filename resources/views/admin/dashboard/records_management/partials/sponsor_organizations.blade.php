{{-- خانة المؤسسة الكافلة: $items مجموعة عناصر ['display' => ..., 'isCancelled' => bool] من مصدر sponsor_id الأساسي --}}
@php $orgItems = $items ?? collect(); @endphp
<div class="sponsor-orgs-block">
    <div class="info-label mb-1">
        المؤسسة الكافلة:
        @if($orgItems->isEmpty())
            <span class="info-value">-</span>
        @endif
    </div>
    @if($orgItems->isNotEmpty())
        <div class="d-flex flex-wrap gap-1 mb-1 sponsor-orgs-badges" style="direction: rtl;">
            @foreach($orgItems as $org)
                <span class="badge sponsor-org-badge {{ !empty($org['isCancelled']) ? 'sponsor-org-cancelled' : '' }}">{{ $org['display'] }}</span>
            @endforeach
        </div>
    @endif
</div>
