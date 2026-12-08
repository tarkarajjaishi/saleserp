<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ProductCostChange extends Model
{
    public const SOURCES = [
        'product_edit',
        'product_import',
        'purchase',
        'purchase_import',
        'system',
    ];

    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'product_name',
        'product_code',
        'previous_cost',
        'new_cost',
        'user_id',
        'user_name',
        'source',
        'source_document_type',
        'source_document_id',
        'source_reference',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Product cost history is append-only.');
        });
        static::deleting(static function (): never {
            throw new LogicException('Product cost history is append-only.');
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
