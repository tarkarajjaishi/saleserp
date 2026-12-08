<div class="border rounded p-3 mb-4" role="search" aria-label="{{ __('Find a setting') }}">
    <label for="settings-task-search" class="font-weight-bold">{{ __('What would you like to change?') }}</label>
    <div class="input-group">
        <input id="settings-task-search" type="search" class="form-control" placeholder="{{ __('Try money, date format, or stock') }}" autocomplete="off" aria-controls="settings-task-results" aria-describedby="settings-task-status">
        <div class="input-group-append"><button id="settings-task-clear" class="btn btn-outline-secondary" type="button">{{ __('Clear') }}</button></div>
    </div>
    <p id="settings-task-status" class="small text-muted mt-2 mb-1" aria-live="polite"></p>
    <div id="settings-task-results" class="list-group"></div>
</div>
@push('css')
<style>.settings-discovery-target { outline: 3px solid #7952b3; outline-offset: 5px; scroll-margin-top: 100px; } #settings-task-results { max-height: 20rem; overflow-y: auto; }</style>
@endpush
@push('scripts')
<script src="{{ global_asset('js/settings-discovery.js') }}?v=1"></script>
<script>
SaleProSettingsDiscovery({form:'#general-settings-form', input:'#settings-task-search', results:'#settings-task-results', status:'#settings-task-status', clear:'#settings-task-clear',
 hint:@json(__('Search visible settings, then choose a result to jump to its control.')), found:@json(__(':count matching settings')), empty:@json(__('No matching settings. Try another word.')), other:@json(__('General')),
 tasks: {
  currency: {group:@json(__('Money and formatting')), synonyms:@json(__('money currency dollar taka euro symbol'))},
  currency_position: {group:@json(__('Money and formatting')), synonyms:@json(__('money prefix suffix symbol'))},
  decimal: {group:@json(__('Money and formatting')), synonyms:@json(__('rounding precision decimal digits'))},
  date_format: {group:@json(__('Money and formatting')), synonyms:@json(__('calendar date day month year'))},
  timezone: {group:@json(__('Money and formatting')), synonyms:@json(__('clock time zone'))},
  without_stock: {group:@json(__('Stock and sales')), synonyms:@json(__('inventory negative oversell stock shortage'))},
  expiry_alert_days: {group:@json(__('Stock and sales')), synonyms:@json(__('expiry expiration shelf life warning'))},
  invoice_format: {group:@json(__('Stock and sales')), synonyms:@json(__('receipt print invoice format'))},
  is_rtl: {group:@json(__('Appearance')), synonyms:@json(__('arabic direction right left rtl'))},
  site_title: {group:@json(__('Appearance')), synonyms:@json(__('business name branding title'))},
  disable_signup: {group:@json(__('Access')), synonyms:@json(__('registration signup account'))},
  disable_forgot_password: {group:@json(__('Access')), synonyms:@json(__('login password reset recovery'))}
 }});
</script>
@endpush
