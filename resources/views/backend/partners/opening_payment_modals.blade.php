<div class="modal fade" id="opening-payment-edit-modal" tabindex="-1" role="dialog" aria-labelledby="opening-payment-edit-title" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="opening-payment-edit-form" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="opening-payment-edit-title">{{ $tr('db.Edit Payment', 'Edit payment') }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ $tr('db.Close', 'Close') }}"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted mb-3">{{ $tr('db.Opening balance', 'Opening balance') }} — <span id="opening-payment-edit-reference"></span></p>
                    <div class="form-group">
                        <label for="opening-payment-amount">{{ __('db.Amount') }}</label>
                        <input id="opening-payment-amount" name="amount" type="number" min="0.0001" step="0.0001" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="opening-payment-date">{{ $tr('db.payment_at', 'Payment date') }}</label>
                        <input id="opening-payment-date" name="payment_date" type="text" class="form-control opening-payment-date" placeholder="YYYY-MM-DD" autocomplete="off" required>
                    </div>
                    <div class="form-group mb-0">
                        <label for="opening-payment-note">{{ $tr('db.Note', 'Note') }}</label>
                        <textarea id="opening-payment-note" name="payment_note" class="form-control" rows="3" maxlength="500"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-dismiss="modal">{{ $tr('db.Cancel', 'Cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ $tr('db.Save', 'Save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="opening-payment-reverse-modal" tabindex="-1" role="dialog" aria-labelledby="opening-payment-reverse-title" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="opening-payment-reverse-form" method="POST">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h5 class="modal-title" id="opening-payment-reverse-title">{{ $tr('db.Reverse Payment', 'Reverse payment') }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ $tr('db.Close', 'Close') }}"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <p>{{ $tr('db.Opening balance', 'Opening balance') }} — <strong id="opening-payment-reverse-reference"></strong></p>
                    <p class="mb-0">Reversing this payment restores the outstanding balance.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-dismiss="modal">{{ $tr('db.Cancel', 'Cancel') }}</button>
                    <button type="submit" class="btn btn-danger">{{ $tr('db.Reverse Payment', 'Reverse payment') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
