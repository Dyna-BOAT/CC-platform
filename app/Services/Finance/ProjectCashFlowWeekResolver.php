<?php

namespace App\Services\Finance;

use App\Models\CashFlowItem;
use Carbon\Carbon;

class ProjectCashFlowWeekResolver
{
    /**
     * @return 'overdue'|int|null
     */
    public function resolve(?Carbon $periodDate, CashFlowItem $item): string|int|null
    {
        if ($item->planned_week !== null) {
            return $this->normalizePlannedWeek((int) $item->planned_week);
        }

        if (!$periodDate || !$item->due_date) {
            return null;
        }

        $anchor = $periodDate->copy()->startOfWeek(Carbon::MONDAY);
        $due = $item->due_date->copy()->startOfDay();
        if ($due->lt($anchor) || $item->status === CashFlowItem::STATUS_DUE) {
            return 'overdue';
        }

        $weekDiff = (int) floor($anchor->diffInDays($due, false) / 7);
        if ($weekDiff < 0) {
            return 'overdue';
        }

        return $weekDiff <= 12 ? $weekDiff : null;
    }

    /**
     * @return 'overdue'|int|null
     */
    private function normalizePlannedWeek(int $plannedWeek): string|int|null
    {
        if ($plannedWeek < 0) {
            return 'overdue';
        }

        return $plannedWeek <= 12 ? $plannedWeek : null;
    }
}
