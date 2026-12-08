<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final class CustomerEmailConflict
{
    public static function rethrow(UniqueConstraintViolationException $exception, string $field): never
    {
        $message = $exception->getPrevious()?->getMessage() ?? '';
        if (preg_match("/for key ['`](?:[^'`]*\\.)?users_active_email_unique['`]/i", $message)
            || preg_match('/UNIQUE constraint failed:\s*\w*users\.active_email\s*$/i', $message)) {
            throw ValidationException::withMessages([
                $field => __('This email is already in use. Sign in with the existing account or use another email.'),
            ]);
        }

        // An unrelated unique key, foreign key or query failure must not be
        // disguised as an email validation error.
        throw $exception;
    }
}
