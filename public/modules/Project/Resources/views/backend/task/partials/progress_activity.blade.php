<div class="border rounded p-3 mb-2">
    <div class="d-flex justify-content-between flex-wrap">
        <strong>{{ $activity->user->name ?? __('Unknown user') }}</strong>
        <small class="text-muted">{{ $activity->created_at->format(getDateFormat() . ' H:i') }}</small>
    </div>
    <div class="mt-1">
        {{ __('Progress') }}: {{ $activity->task_progress ?? 0 }}%
        &middot; {{ __('Status') }}: {{ ucfirst(str_replace('_', ' ', $activity->task_status ?? '')) }}
        &middot; {{ __('Estimated Hour') }}: {{ $activity->task_hour }}
    </div>
</div>
