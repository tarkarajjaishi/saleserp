<?php

namespace Modules\Project\Http\Controllers;

use App\Traits\FileHandleTrait;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use App\Models\Employee;
use Illuminate\Validation\ValidationException;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests, FileHandleTrait;

    /** @return array<int> */
    protected function authorizedEmployeeIds(mixed $employeeIds): array
    {
        $ids = collect((array) $employeeIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $authorized = Employee::query()->where('is_active', true)->whereIn('id', $ids)->pluck('id');

        if ($authorized->count() !== $ids->count()) {
            throw ValidationException::withMessages([
                'employee_id' => __('One or more selected employees are outside your authorized warehouse scope.'),
            ]);
        }

        return $authorized->all();
    }

    public function setSuccessMessage($message)
	{
    	session()->flash('customMessage',$message);
    	session()->flash('type','success');
        return redirect()->back();
	}

	public function setErrorMessage($message)
	{
		session()->flash('customMessage',$message);
		session()->flash('type','danger');
        return redirect()->back();
	}
}
