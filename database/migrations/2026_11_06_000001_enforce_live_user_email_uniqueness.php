<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMN = 'active_email';
    private const INDEX = 'users_active_email_unique';
    private const EXPRESSION = 'CASE WHEN COALESCE(is_deleted, 0) = 0 THEN email ELSE NULL END';

    public function up(): void
    {
        $definition = $this->emailDefinition();
        $this->assertNoLiveDuplicates();
        $this->assertCompatibleExistingKey($definition);

        if (!Schema::hasColumn('users', self::COLUMN)) {
            Schema::table('users', function (Blueprint $table) use ($definition): void {
                $column = $table->string(self::COLUMN, $definition['length'])
                    ->nullable()->virtualAs(self::EXPRESSION);
                if ($definition['collation']) {
                    $column->collation($definition['collation']);
                }
                if ($definition['charset']) {
                    $column->charset($definition['charset']);
                }
            });
        }

        if (!Schema::hasIndex('users', self::INDEX)) {
            try {
                Schema::table('users', fn (Blueprint $table) => $table->unique(self::COLUMN, self::INDEX));
            } catch (QueryException $exception) {
                // MySQL DDL may leave the generated column after an index failure.
                // Report racing duplicates without exposing emails; a retry checks
                // that column's definition before completing the missing index.
                $this->assertNoLiveDuplicates();
                throw $exception;
            }
        }

        $this->assertCompatibleExistingKey($definition);
        if (!Schema::hasIndex('users', self::INDEX, 'unique')) {
            throw new RuntimeException('Live user email uniqueness was not installed. Do not continue the upgrade without the required unique index.');
        }
    }

    public function down(): void
    {
        $definition = $this->emailDefinition();
        $this->assertCompatibleExistingKey($definition);
        if (Schema::hasIndex('users', self::INDEX)) {
            Schema::table('users', fn (Blueprint $table) => $table->dropUnique(self::INDEX));
        }
        if (Schema::hasColumn('users', self::COLUMN)) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn(self::COLUMN));
        }
    }

    private function emailDefinition(): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        if (!in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException('Live user email uniqueness requires a supported MySQL/MariaDB or SQLite generated-column implementation; enforcement was not skipped.');
        }
        $columns = collect(Schema::getColumns('users'))->keyBy('name');
        if (!$columns->has('email') || !$columns->has('is_deleted')) {
            throw new RuntimeException('Cannot enforce live user email uniqueness: users.email and users.is_deleted must exist.');
        }
        $email = $columns['email'];
        $charset = null;
        $length = 255; // SQLite's VARCHAR affinity does not enforce a length.
        if ($driver !== 'sqlite') {
            if (!preg_match('/^varchar\((\d+)\)$/i', $email['type'], $matches) || !$email['collation']) {
                throw new RuntimeException('Cannot safely copy the customized users.email type/collation. Review the schema before migrating.');
            }
            $length = (int) $matches[1];
            $metadata = $connection->selectOne(
                'SELECT CHARACTER_SET_NAME AS charset FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$connection->getDatabaseName(), $connection->getTablePrefix().'users', 'email']
            );
            $charset = $metadata->charset ?? null;
            if (!$charset) {
                throw new RuntimeException('Cannot determine the users.email character set; uniqueness enforcement was not skipped.');
            }
        }

        return ['length' => $length, 'type' => $email['type'], 'collation' => $email['collation'], 'charset' => $charset];
    }

    private function assertNoLiveDuplicates(): void
    {
        // GROUP BY and equality both use the existing email column's collation.
        // Inactive/unverified and legacy NULL-is_deleted users are still live.
        $duplicate = DB::table('users')->whereRaw('COALESCE(is_deleted, 0) = 0')
            ->whereNotNull('email')->select('email')->groupBy('email')
            ->havingRaw('COUNT(*) > 1')->orderByRaw('MIN(id)')->first();
        if ($duplicate) {
            $ids = DB::table('users')->whereRaw('COALESCE(is_deleted, 0) = 0')
                ->where('email', $duplicate->email)->orderBy('id')->limit(25)->pluck('id');
            throw new RuntimeException(
                'Cannot enforce live user email uniqueness. Conflicting nondeleted user IDs (first group, up to 25): '
                .$ids->implode(', ').'. Review the account identities and rerun the migration; no users, emails or history were changed.'
            );
        }
    }

    private function assertCompatibleExistingKey(array $definition): void
    {
        $column = collect(Schema::getColumns('users'))->firstWhere('name', self::COLUMN);
        if ($column) {
            $normalize = static fn (string $value): string => strtolower(preg_replace('/[\s`"()]+/', '', $value));
            if (($column['generation']['type'] ?? null) !== 'virtual'
                || $normalize($column['generation']['expression'] ?? '') !== $normalize(self::EXPRESSION)
                || strtolower($column['type']) !== strtolower($definition['type'])
                || strtolower($column['collation'] ?? '') !== strtolower($definition['collation'] ?? '')
                || !$column['nullable']) {
                throw new RuntimeException('Existing users.active_email has an incompatible definition. Review the partial/customized migration; no identity data was changed.');
            }
        }
        $index = collect(Schema::getIndexes('users'))->firstWhere('name', self::INDEX);
        if ($index && (!$index['unique'] || $index['columns'] !== [self::COLUMN])) {
            throw new RuntimeException('Existing users_active_email_unique has an incompatible definition. Uniqueness enforcement was not skipped.');
        }
    }
};
