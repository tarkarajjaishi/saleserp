<?php

namespace Modules\AIAssistant\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\AIAssistant\DTO\WarehouseScope;
use Modules\AIAssistant\Security\AssistantAccessContext;
use Modules\AIAssistant\Services\Insights\InsightEvaluationService;

class InsightController extends Controller
{
    public function __construct(
        private InsightEvaluationService $evaluationService
    ) {}

    /**
     * Get proactive insights feed for the current user's authorized scope.
     */
    public function index(Request $request): JsonResponse
    {
        $accessContext = AssistantAccessContext::fromUser($request->user());
        $specialist = $request->query('specialist');
        $onlyActive = filter_var($request->query('only_active', true), FILTER_VALIDATE_BOOLEAN);

        $results = $this->evaluationService->evaluateAll(
            $accessContext,
            is_string($specialist) && $specialist !== '' ? $specialist : null,
            $onlyActive
        );

        return response()->json([
            'status' => 'success',
            'data' => array_map(fn($r) => $r->toArray(), $results),
        ]);
    }

    /**
     * Get a specific insight evaluation by key.
     */
    public function show(string $key, Request $request): JsonResponse
    {
        $accessContext = AssistantAccessContext::fromUser($request->user());
        $result = $this->evaluationService->evaluate($key, $accessContext);

        if (!$result) {
            return response()->json([
                'status' => 'error',
                'message' => 'Insight not found or unauthorized for current access scope.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $result->toArray(),
        ]);
    }
}
