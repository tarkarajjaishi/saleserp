<?php

namespace Modules\AIAssistant\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class EvaluateInsightsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'ai-assistant:evaluate-insights' .
                            ' {--user= : User ID or email to evaluate insights context as}' .
                            ' {--specialist= : Optional specialist key (supply, sales, finance, business)}' .
                            ' {--warehouse= : Optional warehouse ID filter}' .
                            ' {--json : Output results as JSON}';

    /**
     * The console command description.
     */
    protected $description = 'Evaluate deterministic business insights across specialists without requiring LLM dependencies.';

    public function handle(InsightEvaluationService $evaluationService): int
    {
        $userOption = $this->option('user');
        $specialist = $this->option('specialist');
        $warehouseId = $this->option('warehouse');
        $asJson = (bool) $this->option('json');

        $user = null;
        if ($userOption !== null) {
            $user = is_numeric($userOption)
                ? User::find((int) $userOption)
                : User::where('email', $userOption)->first();

            if (!$user) {
                $this->error("User not found for identifier: {$userOption}");
                return self::FAILURE;
            }
        } else {
            $user = auth()->user();
        }

        // Build authenticated context or fail-closed unauthenticated context (no fake identities)
        $accessContext = AssistantAccessContext::fromUser($user);

        if ($warehouseId !== null) {
            $accessContext = new AssistantAccessContext(
                user: $user,
                tenantId: $accessContext->tenantId,
                warehouseClassification: $accessContext->warehouseClassification,
                isGlobalWarehouseAccess: false,
                isRestrictedWarehouseAccess: true,
                allowedWarehouseIds: [(int) $warehouseId],
                isPortalUser: $accessContext->isPortalUser,
                portalCustomerId: $accessContext->portalCustomerId,
                ownUserId: $accessContext->ownUserId,
                pageContext: $accessContext->pageContext
            );
        }

        $results = $evaluationService->evaluateAll(
            $accessContext,
            $specialist,
            true
        );

        if ($asJson) {
            $this->line(json_encode(array_map(fn($r) => $r->toArray(), $results), JSON_PRETTY_PRINT));
            return self::SUCCESS;
        }

        $this->info('--- SalePro Deterministic Business Insights ---');
        $this->info('Context User: ' . ($user ? "{$user->name} (#{$user->id})" : 'Unauthenticated (fail-closed)'));
        $this->info('Generated at: ' . now()->toIso8601String());
        $this->newLine();

        if (empty($results)) {
            $this->info('No active conditions requiring attention.');
            return self::SUCCESS;
        }

        $rows = [];
        foreach ($results as $r) {
            $rows[] = [
                strtoupper($r->severity),
                $r->specialist,
                $r->title,
                $r->summary,
            ];
        }

        $this->table(['Severity', 'Specialist', 'Insight', 'Summary'], $rows);

        return self::SUCCESS;
    }
}
