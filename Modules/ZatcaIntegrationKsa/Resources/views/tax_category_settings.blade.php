<div class="card mb-4" id="zatca-tax-categories">
    <div class="card-header"><h4 class="mb-0">VAT category and reason mapping</h4></div>
    <div class="card-body">
        <p>A 0% rate alone does not identify the VAT treatment. Use a separate tax record for each category and reason, then assign the correct tax to each product.</p>
        <div class="alert alert-warning">Configuration only: zero-rated, exempt and outside-scope checkout is still under verification and remains blocked. Saving a mapping does not enable it or change historical invoices. Have your accountant confirm the applicable treatment; the software does not determine eligibility.</div>
        @if(!$taxCategoriesInstalled)
            <p class="text-danger">Install the module tax-category migration in this database before configuring mappings.</p>
        @else
            @forelse($taxCategoryOptions as $tax)
                @php
                    $mapping = $taxCategorySelections[$tax->id] ?? null;
                    $editing = (string) old('tax_id', '') === (string) $tax->id;
                    $category = $editing ? old('category') : ($mapping->category ?? '');
                    $reasonCode = $editing ? old('reason_code') : ($mapping->reason_code ?? '');
                    $reasonText = $editing ? old('reason_text') : ($mapping->reason_text ?? '');
                @endphp
                <details class="border rounded p-3 mb-3" @if($editing) open @endif>
                    <summary>{{ $tax->name }} ({{ $tax->rate }}%) — {{ $mapping ? $mapping->category.' / '.($mapping->reason_code ?? 'Standard VAT') : 'Not configured' }}</summary>
                    <form class="mt-3" method="post" action="{{ route('zatca.ksa.settings.tax-categories') }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="tax_id" value="{{ $tax->id }}">
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="zatca-category-{{ $tax->id }}">VAT category *</label>
                                <select class="form-control" id="zatca-category-{{ $tax->id }}" name="category" required>
                                    <option value="">Choose explicitly</option>
                                    @foreach(['S' => 'S — Standard (positive rate)', 'Z' => 'Z — Zero-rated', 'E' => 'E — Exempt', 'O' => 'O — Outside scope'] as $value => $label)
                                        <option value="{{ $value }}" @selected($category === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8 form-group">
                                <label for="zatca-reason-code-{{ $tax->id }}">Reason code (required for Z / E / O)</label>
                                <select class="form-control" id="zatca-reason-code-{{ $tax->id }}" name="reason_code">
                                    <option value="">No reason — Standard VAT only</option>
                                    @foreach(\Modules\ZatcaIntegrationKsa\Services\ZatcaTaxCategory::REASONS as $code => $reason)
                                        <option value="{{ $code }}" @selected($reasonCode === $code)>{{ $reason['category'] }} / {{ $code }} — {{ $reason['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="zatca-reason-text-{{ $tax->id }}">Reason explanation (required for Z / E / O; leave empty for S)</label>
                            <textarea class="form-control" id="zatca-reason-text-{{ $tax->id }}" name="reason_text" maxlength="500" rows="2">{{ $reasonText }}</textarea>
                            <small class="text-muted">Explain the actual supply. Education and healthcare citizen reasons also need the applicable buyer identity; a mapping alone is not sufficient.</small>
                        </div>
                        <div class="form-group"><label><input type="checkbox" name="tax_category_confirmed" value="1" required> I have verified the category and reason for this tax record.</label></div>
                        <button type="submit" class="btn btn-primary">Save VAT category mapping</button>
                    </form>
                </details>
            @empty
                <p class="text-muted">No active taxes found. Create the required tax records first.</p>
            @endforelse
        @endif
    </div>
</div>
