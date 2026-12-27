<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiExceptionResponse
{
    public static function render(Throwable $exception, Request $request): ?JsonResponse
    {
        // Including unmatched routes and wrong methods; Blade errors stay unchanged.
        if (!$request->is('api', 'api/*')) {
            return null;
        }

        if ($exception instanceof ValidationException) {
            return response()->json(['error' => [
                'code' => 'validation_failed',
                'message' => 'The given data was invalid.',
                'details' => $exception->errors(),
            ]], $exception->status)->header('Cache-Control', 'no-store');
        }

        $status = match (true) {
            $exception instanceof AuthenticationException => 401,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };

        $code = match ($status) {
            400 => 'bad_request',
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            409 => 'conflict',
            419 => 'csrf_token_mismatch',
            422 => 'unprocessable_entity',
            429 => 'too_many_requests',
            default => $status >= 500 ? 'server_error' : 'http_error',
        };

        // Keep protocol headers (Allow, Retry-After, WWW-Authenticate, etc.).
        // Never expose exception/debug content or turn failure into HTTP 200.
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        $headers = array_filter($headers, fn ($name) => !in_array(strtolower($name), [
            'content-type', 'content-length',
        ], true), ARRAY_FILTER_USE_KEY);

        return response()->json(['error' => [
            'code' => $code,
            'message' => Response::$statusTexts[$status] ?? 'Request failed',
            'details' => (object) [],
        ]], $status, $headers)->header('Cache-Control', 'no-store');
    }
}
