<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Courier;

class CourierController extends Controller
{

    public function index()
    {
        $lims_courier_all = Courier::where('is_active', true)->orderBy('id', 'desc')->get();
        return view('backend.courier.index', compact('lims_courier_all'));
    }

    public function store(Request $request)
    {
        $data = $this->validatedCourierData($request);
        $data['is_active'] = true;
        Courier::create($data);

        return redirect()->back()->with('message', __('db.Courier created successfully'));
    }

    public function update(Request $request, $id)
    {
        $courier = Courier::where('is_active', true)->findOrFail($id);
        $data = $this->validatedCourierData($request);
        // A blank password field on edit keeps the saved one.
        if (blank($data['password']) && $courier->type === $data['type']) {
            unset($data['password']);
        }
        $courier->update($data);

        return redirect()->back()->with('message', __('db.Courier updated successfully'));
    }

    private function validatedCourierData(Request $request): array
    {
        $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'type' => ['required', 'in:steadfast,pathao,redx,paperfly,other'],
            'phone_number' => ['nullable', 'string', 'max:191'],
            'address' => ['nullable', 'string', 'max:2000'],
            'api_key' => ['nullable', 'string', 'max:191'],
            'secret_key' => ['nullable', 'string', 'max:191'],
            'client_id' => ['nullable', 'string', 'max:191'],
            'client_secret' => ['nullable', 'string', 'max:191'],
            'base_url' => ['nullable', 'string', 'max:191'],
            'api_token' => ['nullable', 'string', 'max:2000'],
            'pathao_username' => ['nullable', 'string', 'max:191'],
            'pathao_password' => ['nullable', 'string', 'max:191'],
            'paperfly_username' => ['nullable', 'string', 'max:191'],
            'paperfly_password' => ['nullable', 'string', 'max:191'],
        ]);

        $type = $request->input('type');
        $username = null;
        $password = null;
        if ($type === 'pathao') {
            $username = $request->input('pathao_username');
            $password = $request->input('pathao_password');
        } elseif ($type === 'paperfly') {
            $username = $request->input('paperfly_username');
            $password = $request->input('paperfly_password');
        }

        return [
            'name' => $request->input('name'),
            'type' => $type,
            'phone_number' => $request->input('phone_number'),
            'address' => $request->input('address'),
            // Steadfast
            'api_key' => $request->input('api_key'),
            'secret_key' => $request->input('secret_key'),
            // Pathao
            'client_id' => $request->input('client_id'),
            'client_secret' => $request->input('client_secret'),
            'base_url' => $request->input('base_url'),
            // Redx
            'api_token' => $request->input('api_token'),
            // Pathao / Paperfly
            'username' => $username,
            'password' => $password,
        ];
    }

    public function destroy($id)
    {
        Courier::find($id)->update(['is_active' => false]);
        return redirect()->back()->with('not_permitted', __('db.Courier deleted successfully'));
    }
}
