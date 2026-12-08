@extends('backend.layout.main')

@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp

@push('css')
<style>
    .vcard-gallery-toolbar { display:flex; align-items:flex-end; justify-content:space-between; gap:16px; }
    .vcard-gallery-profile { width:min(100%,420px); }
    .vcard-design-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr)); gap:20px; }
    .vcard-design-card { position:relative; display:flex; flex-direction:column; overflow:hidden; border:2px solid #e3e6e8; border-radius:12px; background:#fff; box-shadow:0 2px 8px rgba(0,0,0,.04); }
    .vcard-design-card.is-active { border-color:#218838; box-shadow:0 0 0 2px rgba(33,136,56,.12); }
    .vcard-design-preview { position:relative; display:block; width:100%; padding:0; border:0; border-bottom:1px solid #e8eaec; background:#f6f7f8; cursor:pointer; }
    .vcard-design-preview img { display:block; width:100%; height:340px; object-fit:cover; object-position:top; }
    .vcard-design-preview-label { position:absolute; inset-inline-end:10px; bottom:10px; padding:5px 9px; border-radius:5px; background:rgba(20,24,28,.82); color:#fff; font-size:12px; }
    .vcard-design-body { display:flex; flex:1; flex-direction:column; padding:16px; }
    .vcard-design-active { position:absolute; z-index:2; inset-inline-start:10px; top:10px; }
    .vcard-current-summary { display:flex; align-items:center; gap:16px; }
    .vcard-current-summary img { width:72px; height:108px; object-fit:cover; object-position:top; border:1px solid #ddd; border-radius:6px; }
    .vcard-preview-modal-image { display:block; width:100%; max-width:460px; max-height:72vh; margin:auto; object-fit:contain; object-position:top; }
    @media (max-width:767.98px) {
        .vcard-gallery-toolbar { align-items:stretch; flex-direction:column; }
        .vcard-gallery-profile { width:100%; }
        .vcard-design-preview img { height:300px; }
    }
</style>
@endpush

@section('content')
<section>
    <div class="container-fluid">
        <div class="vcard-gallery-toolbar mb-4">
            <div>
                <h3 class="mb-1">{{ __('vcardnfc::vcardnfc.design_gallery') }}</h3>
                <p class="text-muted mb-0">Preview all 20 designs and apply one to a specific vCard profile.</p>
            </div>
            <form method="GET" action="{{ route('vcardnfc.designs.index') }}" class="vcard-gallery-profile" id="vcard-gallery-profile-form">
                <label for="vcard-gallery-profile" class="font-weight-bold">Profile</label>
                <select class="form-control" id="vcard-gallery-profile" name="profile" onchange="this.form.submit()">
                    @if($profiles->count() !== 1)<option value="">Choose a profile…</option>@endif
                    @foreach($profiles as $profile)
                        <option value="{{ $profile->id }}" @selected($selectedProfile && $selectedProfile->is($profile))>
                            {{ $profile->name }} — {{ $profile->slug }}
                        </option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-outline-primary btn-sm mt-2" type="submit">Show designs</button></noscript>
            </form>
        </div>

        @if(session('message'))<div class="alert alert-success">{{ session('message') }}</div>@endif

        @if($profiles->isEmpty())
            <div class="card"><div class="card-body text-center py-5">
                <h4>No vCard profiles yet</h4>
                <p class="text-muted">Create a profile before choosing its design.</p>
                <a class="btn btn-primary" href="{{ route('vcardnfc.profiles.create') }}">Add Profile</a>
            </div></div>
        @elseif(!$selectedProfile)
            <div class="card"><div class="card-body text-center py-5">
                <h4>Choose the profile you want to style</h4>
                <p class="text-muted mb-0">Each profile keeps its own design, public URL, QR code and NFC destination.</p>
            </div></div>
        @else
            @php
                $activeName = $templates[$selectedProfile->template_key] ?? 'Original SalePro';
                $activePreview = isset($templates[$selectedProfile->template_key])
                    ? global_asset('vendor/vcardnfc/previews/' . $selectedProfile->template_key . '.png')
                    : null;
            @endphp
            <div class="card mb-4"><div class="card-body vcard-current-summary">
                @if($activePreview)
                    <img src="{{ $activePreview }}" alt="{{ $activeName }} current design preview" width="72" height="108">
                @else
                    <div class="d-flex align-items-center justify-content-center bg-light border rounded text-muted text-center" style="width:72px;height:108px;font-size:12px;">Original<br>SalePro</div>
                @endif
                <div>
                    <span class="text-muted small">Design for {{ $selectedProfile->name }}</span>
                    <h4 class="mb-1">{{ $activeName }}</h4>
                    @if(!$selectedProfile->template_key)
                        <p class="text-muted mb-0">This profile still uses the original legacy renderer.</p>
                    @else
                        <a href="{{ route('vcardnfc.public.show', $selectedProfile->slug) }}" target="_blank" rel="noopener">Open public profile</a>
                    @endif
                </div>
            </div></div>

            <div class="vcard-design-grid" aria-label="20 vCard designs">
                @foreach($templates as $key => $name)
                    @php($isActive = $selectedProfile->template_key === $key)
                    <article class="vcard-design-card {{ $isActive ? 'is-active' : '' }}">
                        @if($isActive)<span class="badge badge-success vcard-design-active">Active design</span>@endif
                        <button type="button" class="vcard-design-preview" data-toggle="modal" data-target="#vcard-design-preview-modal"
                                data-preview-url="{{ global_asset('vendor/vcardnfc/previews/' . $key . '.png') }}" data-preview-name="{{ $name }}"
                                aria-label="Preview {{ $name }}">
                            <img src="{{ global_asset('vendor/vcardnfc/previews/' . $key . '.png') }}" alt="{{ $name }} design preview with sample data" loading="lazy" width="375" height="600">
                            <span class="vcard-design-preview-label">Preview</span>
                        </button>
                        <div class="vcard-design-body">
                            <h4 class="h5 mb-3">{{ $name }}</h4>
                            <form method="POST" action="{{ route('vcardnfc.profiles.template', $selectedProfile) }}" class="mt-auto">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="template_key" value="{{ $key }}">
                                <input type="hidden" name="return_to" value="gallery">
                                <button type="submit" class="btn {{ $isActive ? 'btn-success' : 'btn-outline-primary' }} btn-block" @disabled($isActive)>
                                    {{ $isActive ? 'Current design' : 'Apply to ' . $selectedProfile->name }}
                                </button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>

<div class="modal fade" id="vcard-design-preview-modal" tabindex="-1" role="dialog" aria-labelledby="vcard-design-preview-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vcard-design-preview-title">Design preview</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body bg-light">
                <img class="vcard-preview-modal-image" src="" alt="">
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    $('#vcard-design-preview-modal').on('show.bs.modal', function (event) {
        const button = $(event.relatedTarget);
        const name = button.data('preview-name');
        $(this).find('.modal-title').text(name + ' preview');
        $(this).find('.vcard-preview-modal-image').attr('src', button.data('preview-url')).attr('alt', name + ' design preview');
    });
})();
</script>
@endpush
