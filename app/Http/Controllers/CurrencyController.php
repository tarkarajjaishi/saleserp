<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use App\Models\Currency;
use App\Services\DefaultCurrencyService;
use Illuminate\Validation\ValidationException;
use Auth;

class CurrencyController extends Controller
{
    public function __construct(private DefaultCurrencyService $defaults)
    {
    }

    public function index()
    {
        $role = Role::find(Auth::user()->role_id);
        if($role->hasPermissionTo('currency')) {
            $lims_currency_all = Currency::where('is_active', true)->get();
            $defaultCurrencyId = $this->defaults->defaultId();
            $defaultCurrency = $lims_currency_all->firstWhere('id', $defaultCurrencyId);
            return view('backend.currency.index', compact('lims_currency_all', 'defaultCurrencyId', 'defaultCurrency'));
        }
        else
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $makeDefault = (float) $data['exchange_rate'] == 1.0 && $this->defaults->missingDefault();
        if ((float) $data['exchange_rate'] == 1.0 && !$makeDefault) {
            throw ValidationException::withMessages(['exchange_rate' => __('db.currency_rate_one_reserved')]);
        }
        $currency = Currency::create($data);
        if ($makeDefault) {
            $this->defaults->setDefault($currency);
        }
        $this->forgetCurrencyCache();
        return redirect()->back()->with('message', __('db.Currency created successfully'));
    }

    public function update(Request $request, $id)
    {
        $currency = Currency::findOrFail($id);
        $data = $this->validated($request);
        if ((int) $currency->id === $this->defaults->defaultId()) {
            // The default currency's rate is always 1, whatever the form sent.
            $data['exchange_rate'] = 1;
        } elseif ((float) $data['exchange_rate'] == 1.0) {
            throw ValidationException::withMessages(['exchange_rate' => __('db.currency_rate_one_reserved')]);
        }
        $currency->update($data);
        $this->forgetCurrencyCache();
        return redirect()->back()->with('message', __('db.Currency updated successfully'));
    }

    public function setDefault($id)
    {
        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));
        $this->defaults->setDefault(Currency::findOrFail($id));
        return redirect()->back()->with('message', __('db.currency_default_set'));
    }

    public function destroy($id)
    {
        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));
        $currency = Currency::findOrFail($id);
        if ((int) $currency->id === $this->defaults->defaultId()) {
            return redirect()->back()->with('not_permitted', __('db.currency_default_cannot_delete'));
        }
        $currency->update(['is_active' => false]);
        $this->forgetCurrencyCache();
        return redirect()->back()->with('message', __('db.Currency deleted successfully'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:10'],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'minor_unit_digits' => ['required', 'integer', 'between:0,6'],
            // Optional as a pair: both blank uses the standard word for the code or precision.
            'minor_unit_singular' => ['nullable', 'string', 'max:50', 'required_with:minor_unit_plural'],
            'minor_unit_plural' => ['nullable', 'string', 'max:50', 'required_with:minor_unit_singular'],
        ], [
            'minor_unit_singular.required_with' => __('db.currency_minor_unit_pair'),
            'minor_unit_plural.required_with' => __('db.currency_minor_unit_pair'),
        ]);
        foreach (['minor_unit_singular', 'minor_unit_plural'] as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            $data[$field] = (int) $data['minor_unit_digits'] === 0 || $value === '' ? null : $value;
        }

        return $data;
    }

    private function forgetCurrencyCache(): void
    {
        cache()->forget('general_setting');
        cache()->forget('currency');
        cache()->forget('currency_list');
    }
}
