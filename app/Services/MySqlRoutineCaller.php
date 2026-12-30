<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MySqlRoutineCaller
{
    public function supportsStoredProcedures(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /**
     * @param  array<int, int|string|null>  $bindings
     */
    public function call(string $statement, array $bindings, string $errorField): void
    {
        try {
            DB::statement($statement, $bindings);
        } catch (QueryException $exception) {
            if (preg_match('/DWI:([^\r\n]+?)(?:\s+\(Connection:|\z)/', $exception->getMessage(), $matches) === 1) {
                throw ValidationException::withMessages([$errorField => trim($matches[1])]);
            }

            throw $exception;
        }
    }
}
