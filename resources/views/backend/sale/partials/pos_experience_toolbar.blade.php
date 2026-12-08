@php
    $isArabic = app()->getLocale() === 'ar';
    $experienceNames = $isArabic ? [
        'classic' => 'التقليدية', 'fast_retail' => 'البيع السريع', 'restaurant' => 'المطعم',
    ] : [
        'classic' => 'Classic', 'fast_retail' => 'Fast Retail', 'restaurant' => 'Restaurant',
    ];
    $workflowForExperience = function (string $experience) use ($activeWorkflow) {
        return $experience === 'restaurant' ? 'restaurant' : ($experience === 'fast_retail' ? 'retail' : $activeWorkflow);
    };
@endphp
@if($posExperience->switchingAllowed)
    <nav class="pos-uat-experience-switcher" aria-label="{{ $isArabic ? 'تبديل واجهة نقطة البيع' : 'Switch POS view' }}">
        <span class="pos-uat-current-view">{{ $isArabic ? 'واجهة نقطة البيع:' : 'POS view:' }} <strong>{{ $experienceNames[$posExperience->experience] ?? $posExperience->experience }}</strong></span>
        <div class="dropdown">
            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" id="posUatViewMenu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="{{ $isArabic ? 'إعدادات واجهة نقطة البيع' : 'POS view settings' }}">
                <i class="dripicons-gear" aria-hidden="true"></i> {{ $isArabic ? 'تغيير الواجهة' : 'Change view' }}
            </button>
            <div class="dropdown-menu dropdown-menu-right" aria-labelledby="posUatViewMenu">
                @foreach($posExperience->availableExperiences as $experience)
                    <a class="dropdown-item {{ $posExperience->experience === $experience ? 'active' : '' }}"
                        href="{{ request()->fullUrlWithQuery(['experience' => $experience, 'workflow' => $workflowForExperience($experience)]) }}"
                        @if($posExperience->experience === $experience) aria-current="page" @endif>
                        {{ $experienceNames[$experience] ?? $experience }}
                    </a>
                @endforeach
                <div class="dropdown-divider"></div>
                <a class="dropdown-item" href="{{ route('setting.pos') }}"><i class="dripicons-gear" aria-hidden="true"></i> {{ $isArabic ? 'إعدادات نقطة البيع' : 'POS Settings' }}</a>
            </div>
        </div>
    </nav>
@endif
<style>
    #pos-layout .pos-uat-experience-switcher{display:flex;gap:10px;justify-content:flex-end;align-items:center;padding:5px 16px;background:transparent;min-height:38px}
    #pos-layout .pos-uat-current-view{font-size:.8rem;color:#64748b}
    #pos-layout .pos-uat-experience-switcher .btn{padding:4px 9px;border-radius:7px}
    #pos-layout .pos-uat-experience-switcher .dropdown-menu{z-index:1002;max-height:60vh;overflow-y:auto}
    @media(max-width:575px){#pos-layout .pos-uat-experience-switcher{justify-content:space-between;padding:5px 10px}}
</style>
