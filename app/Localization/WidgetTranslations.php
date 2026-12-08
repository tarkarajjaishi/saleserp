<?php
namespace App\Localization;

class WidgetTranslations
{
    public static function label(string $key): string
    {
        $value = __('db.'.$key);
        if (is_string($value) && $value !== 'db.'.$key) return $value;
        foreach (app(PackCatalog::class)->pack('en')['entries'] as $entry) {
            if ($entry['kind'] === 'group' && $entry['group'] === 'db' && $entry['namespace'] === '*' && (strcasecmp($entry['key'], $key) === 0 || strcasecmp($entry['source'], $key) === 0)) return __('db.'.$entry['key']);
        }
        return __($key);
    }

    public static function data(): array
    {
        $t = fn ($key) => self::label($key);
        $days = array_map($t, ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday']);
        $months = array_map($t, ['January','February','March','April','May','June','July','August','September','October','November','December']);
        return [
            'locale' => app()->getLocale(), 'direction' => config('localization.direction', 'ltr'),
            'datatable' => [
                'emptyTable' => $t('No data available in table'), 'zeroRecords' => $t('No matching records found'),
                'search' => $t('Search').':', 'processing' => $t('Processing').'…', 'loadingRecords' => $t('Loading').'…',
                'lengthMenu' => $t('show').' _MENU_ '.$t('entries'),
                'info' => $t('Showing').' _START_ '.$t('To').' _END_ '.$t('of').' _TOTAL_ '.$t('entries'),
                'infoEmpty' => $t('No data available in table'), 'infoFiltered' => '(_MAX_ '.$t('Total').')',
                'paginate' => ['first' => $t('First'), 'last' => $t('Last'), 'next' => $t('Next'), 'previous' => $t('Previous')],
            ],
            'datepicker' => ['days' => $days, 'daysShort' => $days, 'daysMin' => array_map(fn ($day) => mb_substr($day, 0, 2), $days),
                'months' => $months, 'monthsShort' => $months, 'today' => $t('Today'), 'clear' => $t('Clear'), 'rtl' => config('localization.direction') === 'rtl'],
            'validation' => ['required' => $t('Required'), 'email' => $t('Please enter a valid email address.')],
            'calendar' => ['today' => $t('Today'), 'month' => $t('Month'), 'week' => $t('Week'), 'day' => $t('Day'), 'list' => $t('List')],
            'notifications' => ['success' => $t('Success'), 'error' => $t('Error'), 'confirm' => $t('Confirm'), 'cancel' => $t('Cancel')],
        ];
    }
}
