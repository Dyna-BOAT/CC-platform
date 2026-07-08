<?php

namespace App\Services\Finance;

use App\Models\CashFlow;
use App\Services\Finance\Contracts\CashFlowItemProvider;

class ManualCashFlowItemProvider implements CashFlowItemProvider
{
    public function itemsFor(CashFlow $cashFlow): array
    {
        return $cashFlow->items()->get()->all();
    }
}
