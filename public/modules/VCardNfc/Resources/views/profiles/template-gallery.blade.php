@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
    $templateNames = \Modules\VCardNfc\Support\TemplateCatalog::all();
    $currentDesignName = $templateNames[$profile->template_key] ?? 'Original SalePro';
    $currentDesignPreview = isset($templateNames[$profile->template_key])
        ? global_asset('vendor/vcardnfc/previews/' . $profile->template_key . '.png')
        : null;
@endphp
<div class="card mb-3" id="vcard-current-design">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between" style="gap:16px;">
        <div class="d-flex align-items-center" style="gap:14px;">
            @if($currentDesignPreview)
                <img src="{{ $currentDesignPreview }}" alt="{{ $currentDesignName }} current design preview"
                     style="width:64px;height:92px;object-fit:cover;object-position:top;border:1px solid #ddd;border-radius:6px;" width="64" height="92">
            @else
                <div class="d-flex align-items-center justify-content-center bg-light border rounded text-muted text-center" style="width:64px;height:92px;font-size:11px;">Original<br>SalePro</div>
            @endif
            <div>
                <span class="text-muted small">Current design</span>
                <h5 class="mb-1">{{ $currentDesignName }}</h5>
                @if(!$profile->template_key)<span class="badge badge-secondary">Legacy renderer</span>@endif
            </div>
        </div>
        <div>
            <a href="{{ route('vcardnfc.designs.index', ['profile' => $profile->id]) }}" class="btn btn-outline-primary vcard-change-design-link">Change Design</a>
            <small class="d-block text-muted mt-1">Unsaved profile edits will be protected.</small>
        </div>
    </div>
</div>
