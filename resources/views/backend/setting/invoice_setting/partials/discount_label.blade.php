@if ($receiptBilingual ?? false)
    <x-bilingual-label :en="__($receiptLabelKey, [], 'en')" :ar="__($receiptLabelKey, [], 'ar')" />
@else
    {{ __($receiptLabelKey) }}
@endif
