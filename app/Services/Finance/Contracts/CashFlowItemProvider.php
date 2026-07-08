<?php

namespace App\Services\Finance\Contracts;

use App\Models\CashFlow;

interface CashFlowItemProvider
{
    /**
     * @return list<array<string, mixed>>
     */
    public function itemsFor(CashFlow $cashFlow): array;
}
