@php
    $asset_prefix = $asset_prefix ?? (!config('database.connections.saleprosaas_landlord') ? '' : '../../');
@endphp
@if(isset($sliders))
<!-- Home Banner starts -->
<section class="banner-area v3 pt-0">
    <div class="container-fluid">
        <div class="single-banner-item">
            <div class="row">
                <div class="{{ !empty($fullWidthSlider) ? 'col-12' : 'col-md-9 offset-md-3' }}">
                    <div id="hero-slider" class="carousel slide" data-ride="carousel">
                        <div class="carousel-inner">
                            @foreach($sliders as $key => $slider)
                            <a class="carousel-item @if($key == 0) active @endif" href="{{ $slider->link }}">
                                <div class="single-carousel-item">
                                    <img loading="lazy" data-src-m="@if(!empty($slider->image3)){{ asset($asset_prefix . 'frontend/images/slider/mobile/' . $slider->image3) }}@endif" src="{{ asset($asset_prefix . 'frontend/images/slider/desktop/' . $slider->image1) }}" alt="" />
                                </div>
                            </a>
                            @endforeach
                        </div>
                        @if(count($sliders) > 1)
                        <button class="carousel-control-prev" type="button" data-target="#hero-slider" data-slide="prev">
                            <span aria-hidden="true"><i class="material-symbols-outlined">chevron_left</i></span>
                        </button>
                        <button class="carousel-control-next" type="button" data-target="#hero-slider" data-slide="next">
                            <span aria-hidden="true"><i class="material-symbols-outlined">chevron_right</i></span>
                        </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
<!-- Home Banner Area ends -->
@endif

@if(isset($widgets))
    @foreach($widgets as $widget)
        @if(View::exists('ecommerce::frontend.includes.' . $widget->name))
            @include('ecommerce::frontend.includes.' . $widget->name, ['settings' => $widget->settings])
        @endif
    @endforeach
@endif

@if(isset($recently_viewed) && count($recently_viewed) > 0)
    @include('ecommerce::frontend.includes.recently-viewed-products')
@endif
