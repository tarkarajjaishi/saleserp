<?php

namespace Modules\AIAssistant\Services\Insights\Evaluators\Optional;

use App\Services\Read\PeopleReadService;
use Carbon\Carbon;
use Modules\AIAssistant\Contracts\InsightEvaluatorInterface;
use Modules\AIAssistant\DTO\InsightResult;
use Modules\AIAssistant\DTO\InsightSeverity;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;

class StaffAttendanceEvaluator implements InsightEvaluatorInterface
{
    public function __construct(
        private ?PeopleReadService $peopleReadService = null
    ) {
        $this->peopleReadService ??= app(PeopleReadService::class);
    }

    public function evaluate(AssistantAccessContext|WarehouseScope $context, array $parameters = []): ?InsightResult
    {
        if (!$this->peopleReadService->isAvailable()) {
            return null;
        }

        $headcount = $this->peopleReadService->headcountSummary($context);
        if (!($headcount['available'] ?? false)) {
            return null;
        }

        $activeStaff = (int) ($headcount['active_employees'] ?? 0);
        if ($activeStaff === 0) {
            return null;
        }

        $today = Carbon::today()->toDateString();
        $attendance = $this->peopleReadService->attendanceSummary($context, $today);

        $present = (int) ($attendance['total_present'] ?? 0);
        $late = (int) ($attendance['total_late'] ?? 0);
        $absent = max(0, $activeStaff - $present);

        $absentPct = $activeStaff > 0 ? round(($absent / $activeStaff) * 100, 1) : 0.0;

        $severity = InsightSeverity::INFO;
        if ($absentPct >= 30.0 && $absent >= 3) {
            $severity = InsightSeverity::WARNING;
        } elseif ($late >= 3 || $absent >= 2) {
            $severity = InsightSeverity::ATTENTION;
        }

        $summary = "Staff attendance today: {$present} of {$activeStaff} active employees present" .
            ($late > 0 ? " ({$late} late)" : '') .
            ($absent > 0 ? ", {$absent} absent." : '.');

        return new InsightResult(
            key: 'people.attendance_summary',
            title: 'Staff Attendance Attention',
            summary: $summary,
            severity: $severity,
            category: 'people',
            specialist: 'people',
            metrics: [
                'active_employees' => $activeStaff,
                'present_today' => $present,
                'late_today' => $late,
                'absent_today' => $absent,
            ],
            evidence: [],
            scope: [],
            recommendedQuestions: [
                'Show staff attendance for today',
                'Show payroll summary for this month',
            ],
            recommendedActions: [
                'Verify unexpected absences with departmental supervisors.',
            ],
            hasCondition: $severity !== InsightSeverity::INFO
        );
    }
}
