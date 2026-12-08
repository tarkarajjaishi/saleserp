<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\CustomField;
use DB;
use Spatie\Permission\Models\Role;
use Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomFieldController extends Controller
{
    public function index()
    {
        $role = Role::find(Auth::user()->role_id);
        if($role->hasPermissionTo('custom_field')) {
            $lims_custom_field_all = CustomField::orderBy('id', 'desc')->get();
            return view('backend.custom_field.index', compact('lims_custom_field_all'));
        }
        else
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
    }

    public function create()
    {
        $role = Role::find(Auth::user()->role_id);
        if($role->hasPermissionTo('custom_field')) {
            return view('backend.custom_field.create');
        }
        else
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
    }

    public function store(Request $request)
    {
        if(!config('app.user_verified'))
            return redirect()->back()->with('not_permitted', __('db.This feature is disable for demo!'));

        $data = $request->validate([
            'belongs_to' => ['required', Rule::in(['sale', 'purchase', 'product', 'customer'])],
            'name' => ['required', 'string', 'max:64'],
            'type' => ['required', Rule::in(['text', 'number', 'textarea', 'date_picker'])],
            'grid_value' => ['required', 'integer', 'min:1', 'max:12'],
            'default_value_1' => ['nullable', 'string', 'max:255'],
            'default_value_2' => ['nullable', 'string', 'max:255'],
            'option_value' => ['nullable', 'string'],
        ]);
        $table_name = $this->getTableName($data['belongs_to']);
        $column_name = $this->columnName($data['name']);
        if (Schema::hasColumn($table_name, $column_name)) {
            throw ValidationException::withMessages(['name' => __('A field with this column name already exists.')]);
        }
        $data['default_value'] = $data['default_value_1'] ?? $data['default_value_2'] ?? null;
        Schema::table($table_name, function (Blueprint $table) use ($column_name, $data) {
            $column = match ($data['type']) {
                'number' => $table->double($column_name),
                'textarea' => $table->text($column_name),
                'date_picker' => $table->date($column_name),
                default => $table->string($column_name),
            };
            $column->nullable();
            if ($data['default_value'] !== null && $data['type'] !== 'textarea') {
                $column->default($data['default_value']);
            }
        });
        //adding data to custom fields table
        foreach (['is_table', 'is_invoice', 'is_required', 'is_admin', 'is_disable'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        CustomField::create($data);
        return redirect()->route('custom-fields.index')->with('message', __('db.Custom Field created successfully'));
    }

    public function show($id)
    {
        //
    }

    public function edit($id)
    {
        $role = Role::find(Auth::user()->role_id);
        if($role->hasPermissionTo('custom_field')) {
            $custom_field_data = CustomField::findOrFail($id);
            return view('backend.custom_field.edit', compact('custom_field_data'));
        }
        else
            return redirect()->back()->with('not_permitted', __('db.Sorry! You are not allowed to access this module'));
    }


    public function update(Request $request, $id)
    {
        // Validate the request
        $request->validate([
            'belongs_to' => ['required', Rule::in(['sale', 'purchase', 'product', 'customer'])],
            'name' => 'required|string|max:64',
            'type' => ['required', Rule::in(['text', 'number', 'textarea', 'date_picker'])],
            'grid_value' => 'required|integer|min:1|max:12',
        ]);

        // Retrieve the custom field record
        $customField = CustomField::findOrFail($id);

        if ($request->belongs_to !== $customField->belongs_to) {
            throw ValidationException::withMessages(['belongs_to' => __('A custom field owner cannot be changed after creation.')]);
        }

        // Map the 'belongs_to' value to table names
        $tableName = $this->getTableName($customField->belongs_to);

        if (!$tableName || !Schema::hasTable($tableName)) {
            return back()->withErrors(['message' => __('The specified table does not exist.')]);
        }

        // Check if the column name has changed
        $oldColumn = $this->columnName($customField->name);
        $newColumn = $this->columnName($request->name);
        if ($oldColumn !== $newColumn) {
            if (!Schema::hasColumn($tableName, $oldColumn) || Schema::hasColumn($tableName, $newColumn)) {
                throw ValidationException::withMessages(['name' => __('The requested column rename is not safe.')]);
            }
            Schema::table($tableName, fn (Blueprint $table) => $table->renameColumn($oldColumn, $newColumn));
        }

        // Update column type if necessary
        Schema::table($tableName, function (Blueprint $table) use ($request, $newColumn) {
            $this->modifyColumnType($table, $newColumn, $request->type);
        });

        // $data = $request->all();
        // return $data;
        // Update custom field record in the database
        $customField->update([
            'belongs_to' => $request->belongs_to,
            'name' => $request->name,
            'type' => $request->type,
            'default_value' => $request->input('default_value_1') ?? $request->input('default_value_2'),
            'option_value' => $request->input('option_value'),
            'grid_value' => $request->grid_value,
            'is_table' => $request->has('is_table'),
            'is_invoice' => $request->has('is_invoice'),
            'is_required' => $request->has('is_required'),
            'is_admin' => $request->has('is_admin'),
            'is_disable' => $request->has('is_disable'),
        ]);

        return redirect()->route('custom-fields.index')->with('message', __('db.Custom Field updated successfully'));
    }

    private function getTableName($belongsTo)
    {
        return [
            'product' => 'products',
            'sale' => 'sales',
            'purchase' => 'purchases',
            'customer' => 'customers',
        ][$belongsTo] ?? null;
    }

    private function modifyColumnType(Blueprint $table, $columnName, $type)
    {
        if (Schema::hasColumn($table->getTable(), $columnName)) {
            switch ($type) {
                case 'text':
                    $table->string($columnName)->change();
                    break;
                case 'number':
                    $table->double($columnName)->nullable()->change();
                    break;
                case 'textarea':
                    $table->text($columnName)->change();
                    break;
                case 'date_picker':
                    $table->date($columnName)->change();
                    break;
                default:
                    $table->string($columnName)->change();
            }
        }
    }

    private function columnName(string $name): string
    {
        $column = Str::snake(Str::ascii(trim($name)));
        if ($column === '' || !preg_match('/^[a-z][a-z0-9_]{0,62}$/', $column)) {
            throw ValidationException::withMessages(['name' => __('The custom field name cannot be converted to a safe column name.')]);
        }

        return $column;
    }





    public function destroy($id)
    {
        if (!config('app.user_verified')) {
            return redirect()->back()->with('not_permitted', __('db.This feature is disabled for demo!'));
        }

        $custom_field_data = CustomField::find($id);

        if (!$custom_field_data) {
            return redirect()->back()->with('not_permitted', __('db.Custom Field not found!'));
        }

        // Determine the table name based on 'belongs_to' field
        $table_name = $this->getTableName($custom_field_data->belongs_to);

        if (!$table_name) {
            return redirect()->back()->with('not_permitted', __('db.Invalid custom field table!'));
        }

        // Convert the custom field name to a column name (lowercase, spaces replaced by underscores)
        $column_name = $this->columnName($custom_field_data->name);

        // Check if the column exists and drop it
        if (Schema::hasColumn($table_name, $column_name)) {
            // Drop the column from the table
            Schema::table($table_name, function (Blueprint $table) use ($column_name) {
                $table->dropColumn($column_name);
            });
        }

        // Delete the custom field data from the database
        $custom_field_data->delete();

        return redirect()->back()->with('not_permitted', __('db.Custom Field deleted successfully!'));
    }
}
