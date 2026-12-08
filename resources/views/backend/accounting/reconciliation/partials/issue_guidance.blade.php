@php
    $issueExplanation = __('db.' . $issue['explanation_key'], $issue['explanation_params'] ?? []);
    if ($issueExplanation === 'db.' . $issue['explanation_key']) {
        $issueExplanation = __('db.accounting_health_issue_generic_explanation');
    }
@endphp
<p class="health-muted mt-2 mb-0">{{ $issueExplanation }}</p>
<div class="health-next-step mt-3">
    <strong>{{ __('db.accounting_health_issue_recommended_resolution') }}</strong>
    <p class="mb-0 mt-1">
        @if($issue['key'] === 'inventory_close')
            {{ __('db.accounting_health_issue_next_inventory') }}
        @elseif($issue['key'] === 'orphan_journals')
            {{ __('db.accounting_health_issue_next_orphan') }}
        @elseif(in_array($issue['key'], ['failed_jobs', 'queue_processing'], true))
            {{ __('db.accounting_health_issue_next_queue') }}
        @elseif($issue['key'] === 'semantic_mappings')
            {{ __('db.accounting_health_issue_next_semantic') }}
        @else
            {{ __('db.accounting_health_issue_next_generic') }}
        @endif
    </p>
</div>
<p class="health-muted mt-2 mb-2">{{ __('db.accounting_health_issue_verify_text') }}</p>
<details class="mt-2">
    <summary class="text-primary">{{ __('db.accounting_health_action_view_details') }}</summary>
    <div class="mt-3">
        <h6>{{ __('db.accounting_health_issue_why_matters') }}</h6>
        <p class="health-muted">{{ __('db.accounting_health_issue_generic_why') }}</p>
        @if(($issue['explanation_params']['count'] ?? 0) > 0)
            <h6>{{ __('db.accounting_health_issue_affected_records') }}</h6>
            <p>{{ __('db.accounting_health_issue_affected_count', ['count' => $issue['explanation_params']['count']]) }}</p>
        @endif
        <h6>{{ __('db.accounting_health_issue_how_calculated') }}</h6>
        <p>{{ __('db.accounting_health_issue_calculation_guidance') }}</p>
        <h6>{{ __('db.accounting_health_issue_what_to_check') }}</h6>
        <ol class="mb-0"><li>{{ __('db.accounting_health_issue_check_source') }}</li><li>{{ __('db.accounting_health_issue_check_scope') }}</li><li>{{ __('db.accounting_health_issue_check_evidence') }}</li></ol>
    </div>
</details>
