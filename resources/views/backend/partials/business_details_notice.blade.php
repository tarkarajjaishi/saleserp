{{-- Phase 0 (6.3.x): fresh installs no longer seed placeholder business details.
     Remind users who can edit billers to add them while the default biller has
     no address or no phone. A setup wizard is planned for 6.4. --}}
@php
    $businessNoticeBiller = null;
    $canEditBillers = isset($role_has_permissions_list)
        && $role_has_permissions_list->where('name', 'billers-edit')->first();
    if ($canEditBillers) {
        $defaultBillerId = \Illuminate\Support\Facades\DB::table('pos_setting')->value('biller_id');
        $businessNoticeBiller = \App\Models\Biller::query()
            ->where('is_active', true)
            ->when(
                $defaultBillerId,
                fn ($query) => $query->whereKey($defaultBillerId),
                fn ($query) => $query->orderBy('id')
            )
            ->first(['id', 'address', 'phone_number']);
        if ($businessNoticeBiller && filled($businessNoticeBiller->address) && filled($businessNoticeBiller->phone_number)) {
            $businessNoticeBiller = null;
        }
    }
@endphp
@if ($businessNoticeBiller)
    <div class="col-12">
        <div class="alert alert-info alert-dismissible fade show mt-3 mb-0" role="alert" data-business-details-notice>
            {{ __('Add your business details so they appear on receipts.') }}
            <a href="{{ route('biller.edit', $businessNoticeBiller->id) }}" class="alert-link">{{ __('Edit biller') }}</a>
            <button type="button" class="close" data-dismiss="alert" aria-label="{{ __('Close') }}">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    </div>
@endif
