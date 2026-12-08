<script>
window.SaleProLocalization = {!! \Illuminate\Support\Js::from(\App\Localization\WidgetTranslations::data()) !!};
(function ($) {
    if (!$) return;
    const data = window.SaleProLocalization;
    window.SaleProApplyDataTableLocale = function () {
        if ($.fn.dataTable) $.extend(true, $.fn.dataTable.defaults, { language: data.datatable });
    };
    window.SaleProApplyDataTableLocale();
    if ($.validator) $.extend($.validator.messages, data.validation);
    if ($.fn.datepicker) {
        // Keep the plugin's formatter tokens (including titleFormat), then
        // overlay the existing locale and the editable translated labels.
        $.fn.datepicker.dates[data.locale] = $.extend({},
            $.fn.datepicker.dates.en, $.fn.datepicker.dates[data.locale], data.datepicker);
        $.fn.datepicker.defaults.language = data.locale;
        $.fn.datepicker.defaults.rtl = data.datepicker.rtl;
    }
})(window.jQuery);
</script>
