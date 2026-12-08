<?php

namespace Modules\Asset\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\SendNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Asset\Entities\Asset;
use Modules\Asset\Entities\AssetAllocation;
use Modules\Asset\Entities\AssetEvent;
use Modules\Asset\Entities\AssetMaintenance;
use Modules\Asset\Entities\AssetRevocation;

class AssetOperationsController extends Controller
{
    public function allocations(Request $request)
    {
        abort_unless($request->user()->canAny(['asset-view', 'asset-allocation-create', 'asset-allocation-revoke']), 403);
        $allocations = AssetAllocation::with(['asset', 'user', 'allocatedBy', 'revocations'])
            ->latest()->paginate(25);
        $assets = Asset::where('is_allocatable', true)->orderBy('name')->get();
        $users = User::where('is_active', true)->where('is_deleted', false)
            ->where('role_id', '<>', 5)->orderBy('name')->get();

        return view('asset::allocations', compact('allocations', 'assets', 'users'));
    }

    public function allocate(Request $request)
    {
        abort_unless($request->user()->can('asset-allocation-create'), 403);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'allocated_from' => ['required', 'date_format:Y-m-d'],
            'allocated_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:allocated_from'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($existing = AssetAllocation::where('request_key', $data['request_key'])->first()) {
            return redirect()->route('assets.allocations')->with('message', "Allocation {$existing->code} already exists.");
        }

        $allocation = DB::transaction(function () use ($data, $request) {
            $asset = Asset::whereKey($data['asset_id'])->lockForUpdate()->firstOrFail();
            if ($existing = AssetAllocation::where('request_key', $data['request_key'])->first()) return $existing;
            if (!$asset->is_allocatable || $asset->availableQuantity() < $data['quantity']) {
                throw ValidationException::withMessages(['quantity' => 'The requested quantity is not available for allocation.']);
            }
            $user = User::whereKey($data['user_id'])->where('is_active', true)
                ->where('is_deleted', false)->where('role_id', '<>', 5)->firstOrFail();
            if ($user->warehouse_id && (int) $user->warehouse_id !== (int) $asset->warehouse_id) {
                throw ValidationException::withMessages(['user_id' => 'The custodian belongs to another location.']);
            }
            $allocation = AssetAllocation::create($data + [
                'code' => 'TMP-' . Str::uuid(), 'warehouse_id' => $asset->warehouse_id,
                'allocated_by' => $request->user()->id,
            ]);
            $allocation->update(['code' => sprintf('ALC-%06d', $allocation->id)]);
            AssetEvent::create([
                'asset_id' => $asset->id, 'warehouse_id' => $asset->warehouse_id,
                'event_type' => 'allocated', 'quantity' => $allocation->quantity,
                'actor_id' => $request->user()->id,
                'reference_type' => AssetAllocation::class, 'reference_id' => $allocation->id,
                'details' => $user->name,
            ]);

            return $allocation;
        });

        return redirect()->route('assets.allocations')->with('message', "Allocation {$allocation->code} created.");
    }

    public function revoke(Request $request, AssetAllocation $allocation)
    {
        abort_unless($request->user()->can('asset-allocation-revoke'), 403);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'revoked_at' => ['required', 'date_format:Y-m-d', function ($attribute, $value, $fail) use ($allocation) {
                if ($value < $allocation->allocated_from->toDateString()) $fail('Revocation cannot precede allocation.');
            }],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        if ($existing = AssetRevocation::where('request_key', $data['request_key'])
            ->where('allocation_id', $allocation->id)->first()) {
            return redirect()->route('assets.allocations')->with('message', "Revocation {$existing->code} already recorded.");
        }

        $revocation = DB::transaction(function () use ($allocation, $data, $request) {
            $asset = Asset::whereKey($allocation->asset_id)->lockForUpdate()->firstOrFail();
            if ($existing = AssetRevocation::where('request_key', $data['request_key'])
                ->where('allocation_id', $allocation->id)->first()) return $existing;
            $locked = AssetAllocation::whereKey($allocation->id)->lockForUpdate()->firstOrFail();
            $underMaintenance = (int) $locked->maintenances()->whereIn('status', ['new', 'in_progress'])->sum('quantity');
            if ($data['quantity'] > $locked->remainingQuantity() - $underMaintenance) {
                throw ValidationException::withMessages(['quantity' => 'The requested quantity is no longer available to revoke.']);
            }
            $revocation = AssetRevocation::create($data + [
                'asset_id' => $asset->id, 'allocation_id' => $locked->id,
                'warehouse_id' => $asset->warehouse_id, 'code' => 'TMP-' . Str::uuid(),
                'revoked_by' => $request->user()->id,
            ]);
            $revocation->update(['code' => sprintf('REV-%06d', $revocation->id)]);
            AssetEvent::create([
                'asset_id' => $asset->id, 'warehouse_id' => $asset->warehouse_id,
                'event_type' => 'revoked', 'quantity' => $revocation->quantity,
                'actor_id' => $request->user()->id,
                'reference_type' => AssetRevocation::class, 'reference_id' => $revocation->id,
                'details' => $revocation->reason,
            ]);

            return $revocation;
        });

        return redirect()->route('assets.allocations')->with('message', "Revocation {$revocation->code} recorded.");
    }

    public function revocations(Request $request)
    {
        abort_unless($request->user()->canAny(['asset-view', 'asset-allocation-revoke']), 403);
        $revocations = AssetRevocation::with(['asset', 'allocation.user', 'revokedBy'])
            ->latest()->paginate(25);

        return view('asset::revocations', compact('revocations'));
    }

    public function maintenance(Request $request)
    {
        abort_unless($request->user()->canAny(['asset-view', 'asset-maintenance-create', 'asset-maintenance-manage']), 403);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['new', 'in_progress', 'completed', 'cancelled'])],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high'])],
        ]);
        $manager = $request->user()->canAny(['asset-view', 'asset-maintenance-manage']);
        $maintenances = AssetMaintenance::with(['asset', 'assignee', 'requester', 'allocation.user'])
            ->when(!$manager, fn ($query) => $query->where(fn ($scope) =>
                $scope->where('requested_by', $request->user()->id)->orWhere('assigned_to', $request->user()->id)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['priority'] ?? null, fn ($query, $priority) => $query->where('priority', $priority))
            ->latest()->paginate(25)->withQueryString();
        $allocations = AssetAllocation::with('asset')
            ->when(!$request->user()->can('asset-maintenance-manage'), fn ($query) =>
                $query->where('user_id', $request->user()->id))
            ->latest()->get();
        $assets = Asset::when(!$request->user()->can('asset-maintenance-manage'), fn ($query) =>
            $query->whereIn('id', $allocations->pluck('asset_id')))->orderBy('name')->get();
        $users = User::where('is_active', true)->where('is_deleted', false)
            ->where('role_id', '<>', 5)->orderBy('name')->get();

        return view('asset::maintenance', compact('maintenances', 'assets', 'allocations', 'users', 'filters'));
    }

    public function attachment(Request $request, AssetMaintenance $maintenance)
    {
        abort_unless($request->user()->canAny(['asset-view', 'asset-maintenance-manage'])
            || (int) $maintenance->requested_by === (int) $request->user()->id
            || (int) $maintenance->assigned_to === (int) $request->user()->id, 403);
        abort_unless($maintenance->attachment && Storage::disk('local')->exists($maintenance->attachment), 404);

        return Storage::disk('local')->download($maintenance->attachment);
    }

    public function storeMaintenance(Request $request)
    {
        abort_unless($request->user()->can('asset-maintenance-create'), 403);
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'asset_id' => ['required', 'integer', 'exists:assets,id'],
            'allocation_id' => ['nullable', 'integer', 'exists:asset_allocations,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
            'details' => ['required', 'string', 'max:5000'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        if ($existing = AssetMaintenance::where('request_key', $data['request_key'])->first()) {
            return redirect()->route('assets.maintenance')->with('message', "Maintenance {$existing->code} already exists.");
        }
        $attachment = $request->file('attachment')?->store('asset-maintenance', 'local');

        try {
            $maintenance = DB::transaction(function () use ($data, $attachment, $request) {
                $asset = Asset::whereKey($data['asset_id'])->lockForUpdate()->firstOrFail();
                if ($existing = AssetMaintenance::where('request_key', $data['request_key'])->first()) return $existing;
                $allocation = null;
                if (!empty($data['allocation_id'])) {
                    $allocation = AssetAllocation::whereKey($data['allocation_id'])->lockForUpdate()->firstOrFail();
                    if ((int) $allocation->asset_id !== (int) $asset->id) {
                        throw ValidationException::withMessages(['allocation_id' => 'The allocation does not belong to this asset.']);
                    }
                    if (!$request->user()->can('asset-maintenance-manage') && (int) $allocation->user_id !== (int) $request->user()->id) {
                        abort(403);
                    }
                    $open = (int) $allocation->maintenances()->whereIn('status', ['new', 'in_progress'])->sum('quantity');
                    if ($data['quantity'] > $allocation->remainingQuantity() - $open) {
                        throw ValidationException::withMessages(['quantity' => 'Allocated units are unavailable for maintenance.']);
                    }
                } else {
                    abort_unless($request->user()->can('asset-maintenance-manage'), 403);
                    if ($data['quantity'] > $asset->availableQuantity()) {
                        throw ValidationException::withMessages(['quantity' => 'Unallocated units are unavailable for maintenance.']);
                    }
                }
                $assignee = null;
                if (!empty($data['assigned_to'])) {
                    $assignee = User::whereKey($data['assigned_to'])->where('is_active', true)
                        ->where('is_deleted', false)->where('role_id', '<>', 5)->firstOrFail();
                    if ($assignee->warehouse_id && (int) $assignee->warehouse_id !== (int) $asset->warehouse_id) {
                        throw ValidationException::withMessages(['assigned_to' => 'The assignee belongs to another location.']);
                    }
                }
                unset($data['attachment']);
                $maintenance = AssetMaintenance::create($data + [
                    'warehouse_id' => $asset->warehouse_id, 'code' => 'TMP-' . Str::uuid(),
                    'status' => 'new', 'requested_by' => $request->user()->id,
                    'attachment' => $attachment,
                ]);
                $maintenance->update(['code' => sprintf('MNT-%06d', $maintenance->id)]);
                AssetEvent::create([
                    'asset_id' => $asset->id, 'warehouse_id' => $asset->warehouse_id,
                    'event_type' => 'maintenance_new', 'quantity' => $maintenance->quantity,
                    'actor_id' => $request->user()->id,
                    'reference_type' => AssetMaintenance::class, 'reference_id' => $maintenance->id,
                    'details' => $maintenance->details,
                ]);
                if ($assignee && $assignee->id !== $request->user()->id) {
                    $assignee->notify(new SendNotification("Asset {$asset->code} was assigned to you for maintenance ({$maintenance->code})."));
                }

                return $maintenance;
            });
        } catch (\Throwable $exception) {
            if ($attachment) Storage::disk('local')->delete($attachment);
            throw $exception;
        }
        if ($attachment && $maintenance->attachment !== $attachment) {
            Storage::disk('local')->delete($attachment);
        }

        return redirect()->route('assets.maintenance')->with('message', "Maintenance {$maintenance->code} created.");
    }

    public function updateMaintenance(Request $request, AssetMaintenance $maintenance)
    {
        abort_unless($request->user()->can('asset-maintenance-manage'), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['new', 'in_progress', 'completed', 'cancelled'])],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'resolution' => ['nullable', 'string', 'max:5000', 'required_if:status,completed'],
        ]);

        DB::transaction(function () use ($maintenance, $data, $request) {
            Asset::whereKey($maintenance->asset_id)->lockForUpdate()->firstOrFail();
            $locked = AssetMaintenance::whereKey($maintenance->id)->lockForUpdate()->firstOrFail();
            $nextAssignee = array_key_exists('assigned_to', $data) ? $data['assigned_to'] : $locked->assigned_to;
            $nextResolution = array_key_exists('resolution', $data) ? $data['resolution'] : $locked->resolution;
            if (in_array($locked->status, ['completed', 'cancelled'], true)) {
                if ($data['status'] !== $locked->status || (string) $nextAssignee !== (string) $locked->assigned_to
                    || (string) $nextResolution !== (string) $locked->resolution) {
                    throw ValidationException::withMessages(['status' => 'Completed or cancelled maintenance cannot be changed.']);
                }

                return;
            }
            if ($locked->status === 'in_progress' && $data['status'] === 'new') {
                throw ValidationException::withMessages(['status' => 'Maintenance cannot return to New.']);
            }
            $assignee = null;
            if ($nextAssignee) {
                $assignee = User::whereKey($nextAssignee)->where('is_active', true)
                    ->where('is_deleted', false)->where('role_id', '<>', 5)->firstOrFail();
                if ($assignee->warehouse_id && (int) $assignee->warehouse_id !== (int) $locked->warehouse_id) {
                    throw ValidationException::withMessages(['assigned_to' => 'The assignee belongs to another location.']);
                }
            }
            $previous = $locked->status;
            $previousAssignee = $locked->assigned_to;
            $locked->update([
                'status' => $data['status'],
                'assigned_to' => $nextAssignee,
                'resolution' => $nextResolution,
                'completed_at' => in_array($data['status'], ['completed', 'cancelled'], true)
                    ? ($locked->completed_at ?? now()) : null,
            ]);
            if ($previous !== $locked->status || $previousAssignee !== $locked->assigned_to) {
                AssetEvent::create([
                    'asset_id' => $locked->asset_id, 'warehouse_id' => $locked->warehouse_id,
                    'event_type' => 'maintenance_' . $locked->status, 'quantity' => $locked->quantity,
                    'actor_id' => $request->user()->id,
                    'reference_type' => AssetMaintenance::class, 'reference_id' => $locked->id,
                    'details' => $locked->resolution,
                ]);
                if ($assignee && $assignee->id !== $previousAssignee) {
                    $assignee->notify(new SendNotification("Maintenance {$locked->code} was assigned to you."));
                }
                if ($previous !== $locked->status && $locked->requested_by !== $request->user()->id) {
                    $locked->requester?->notify(new SendNotification("Maintenance {$locked->code} is now {$locked->status}."));
                }
            }
        });

        return back()->with('message', 'Maintenance updated.');
    }
}
