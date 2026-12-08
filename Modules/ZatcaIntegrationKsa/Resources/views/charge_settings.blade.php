<div class="card mb-4">
    <div class="card-header"><h4 class="mb-0">Charge tax mapping</h4></div>
    <div class="card-body">
        <p>Shipping and service charge amounts include VAT. Select the applicable tax explicitly; the application does not assume a rate. Changes apply to new invoices only.</p>
        <div class="alert alert-warning">Charge checkout is under verification and remains disabled for release. This version supports standard-rated charges only; zero-rated, exempt and out-of-scope charges need their own category/reason mapping. Ask your accountant which treatment applies.</div>
        @if(!$chargeSettingsInstalled)
            <p class="text-danger">Install the module charge-tax migration in this database before configuring mappings.</p>
        @else
        <form method="post" action="{{ route('zatca.ksa.settings.charge-taxes') }}">
            @csrf
            @method('PUT')
            <div class="row">
                @foreach(\Modules\ZatcaIntegrationKsa\Services\ZatcaChargePricingPlan::LABELS as $source => $label)
                <div class="col-md-6 form-group">
                    <label for="zatca-{{ $source }}">{{ $label }} — standard VAT</label>
                    <select class="form-control" id="zatca-{{ $source }}" name="{{ $source }}">
                        <option value="">Not configured — block this charge</option>
                        @foreach($chargeTaxOptions as $tax)
                        <option value="{{ $tax->id }}" @selected((string) old($source, $chargeTaxSelections[$source] ?? '') === (string) $tax->id)>{{ $tax->name }} ({{ $tax->rate }}%)</option>
                        @endforeach
                    </select>
                </div>
                @endforeach
            </div>
            <div class="form-group"><label><input type="checkbox" name="tax_mapping_confirmed" value="1" required> I have verified that the selected standard VAT treatment applies to these charges.</label></div>
            <button type="submit" class="btn btn-primary">Save charge tax mapping</button>
        </form>
        @endif
    </div>
</div>
