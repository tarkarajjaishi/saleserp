<?php

namespace App\Http\Middleware;

use App\Exceptions\{IdempotencyConflictException, SaleValidationException};
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class SupportedApi
{
    public function handle(Request $request, Closure $next)
    {
        $correlation = (string) Str::uuid();
        $request->headers->set('Accept','application/json');
        try {
            // In SaaS the domain tenancy middleware MUST have initialized a tenant.
            // Never authenticate a bearer token against the landlord database.
            if (config('database.connections.saleprosaas_landlord')) {
                abort_unless(function_exists('tenant') && tenant(), 404);
            }
            $user = Auth::guard('sanctum')->user();
            if (!$request->bearerToken() || !$user || !($user->currentAccessToken() instanceof PersonalAccessToken)) throw new AuthenticationException();
            abort_unless($user->is_active && !$user->is_deleted,403);
            Auth::shouldUse('sanctum');
            $request->setUserResolver(fn () => $user);
            $response = $next($request);
            // Laravel's routing pipeline may render controller exceptions before returning here.
            if (isset($response->exception)) throw $response->exception;
        } catch (\Throwable $e) {
            [$status,$code,$message,$fields,$retry] = match (true) {
                $e instanceof AuthenticationException => [401,'unauthenticated','A valid bearer token is required.',[],false],
                $e instanceof IdempotencyConflictException => [409,'command_conflict','Command identity already has different intent.',[],false],
                $e instanceof ValidationException => [422,'validation_failed','Command validation failed.',$e->errors(),false],
                $e instanceof SaleValidationException => [422,'sale_rejected','The sale could not be accepted.',[],false],
                $e instanceof QueryException && in_array((int)($e->errorInfo[1]??0),[1205,1213],true) => [503,'temporarily_unavailable','Retry the same command identity.',[],true],
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(),'http_'.$e->getStatusCode(),$e->getStatusCode()===404?'Not found.':'Request is not allowed.',[],false],
                default => [500,'internal_error','The command could not be completed.',[],false],
            };
            if ($status === 500) report($e);
            $response = response()->json(['error'=>['code'=>$code,'message'=>$message,'fields'=>$fields,'retryable'=>$retry],'correlation_id'=>$correlation],$status);
        }
        return $response->header('X-Correlation-ID',$correlation);
    }
}
