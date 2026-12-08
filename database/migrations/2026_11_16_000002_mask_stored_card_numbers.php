<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('payment_with_credit_card')
            ->whereNotNull('data')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $masked = preg_replace_callback(
                        '/(?<!\d)(?:\d[ -]?){12,18}\d(?!\d)/',
                        static function (array $match): string {
                            $digits = preg_replace('/\D/', '', $match[0]);

                            return '****' . substr($digits, -4);
                        },
                        $row->data
                    );

                    if ($masked !== $row->data) {
                        DB::table('payment_with_credit_card')->where('id', $row->id)->update(['data' => $masked]);
                    }
                }
            });
    }

    public function down(): void
    {
        throw new RuntimeException('Masked card numbers cannot be restored.');
    }
};
