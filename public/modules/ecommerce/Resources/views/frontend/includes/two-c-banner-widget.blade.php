@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp
<section class="mb-3">
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-6">
                <a href="{{$widget->two_c_banner_link1}}"><img loading="lazy" class="banner-img" data-src="{{ asset($asset_prefix . 'frontend/images/banners/' . $widget->two_c_banner_image1) }}" alt="banner" /></a>
            </div>
            <div class="col-md-6">
                <a href="{{$widget->two_c_banner_link2}}"><img loading="lazy" class="banner-img" data-src="{{ asset($asset_prefix . 'frontend/images/banners/' . $widget->two_c_banner_image2) }}" alt="banner" /></a>
            </div>
        </div>
    </div>
</section>
