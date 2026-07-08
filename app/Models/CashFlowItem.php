<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashFlowItem extends Model
{
    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';

    public const STATUS_PLANNED = 'planirano';
    public const STATUS_DUE = 'dospelo';
    public const STATUS_PAID = 'placeno';
    public const STATUS_LATE = 'kasni';

    /** @var list<string> */
    public const INCOME_KONTA = ['20'];

    /** @var list<string> */
    public const EXPENSE_KONTA = ['43', '44', '45', '46'];

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_INCOME,
        self::TYPE_EXPENSE,
    ];

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_PLANNED,
        self::STATUS_DUE,
        self::STATUS_PAID,
        self::STATUS_LATE,
    ];

    protected $fillable = [
        'cash_flow_id',
        'type',
        'konto',
        'description',
        'amount',
        'due_date',
        'planned_week',
        'status',
        'source_type',
        'source_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'due_date' => 'date',
        'planned_week' => 'integer',
    ];

    public function cashFlow(): BelongsTo
    {
        return $this->belongsTo(CashFlow::class);
    }

    /**
     * @return list<string>
     */
    public static function kontaForType(string $type): array
    {
        return $type === self::TYPE_INCOME ? self::INCOME_KONTA : self::EXPENSE_KONTA;
    }
}
