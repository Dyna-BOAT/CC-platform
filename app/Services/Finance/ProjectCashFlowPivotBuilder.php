<?php

namespace App\Services\Finance;

use App\Models\CashFlow;
use App\Models\CashFlowItem;

class ProjectCashFlowPivotBuilder
{
    public function __construct(
        private readonly ProjectCashFlowWeekResolver $weekResolver,
    ) {
    }

    /**
     * @return array{
     *   columns: array<int, string|int>,
     *   column_labels: array<int, string>,
     *   rows: array<string, array{label: string, type: string, amounts: array<int, float>}>,
     *   saldo: array<int, float>
     * }
     */
    public function build(CashFlow $cashFlow, iterable $items): array
    {
        $columns = array_merge(['overdue'], range(0, 12));
        $labels = ['Dospelo', 'Nedelja'];
        for ($i = 1; $i <= 12; $i++) {
            $labels[] = '+' . $i;
        }

        $rows = [
            'income_k20' => [
                'label' => 'Prilivi od naplate potraživanja (20)',
                'type' => CashFlowItem::TYPE_INCOME,
                'amounts' => $this->zeroed($columns),
            ],
            'expense_k43_46' => [
                'label' => 'Postojeće obaveze prema dobavljačima (43-46)',
                'type' => CashFlowItem::TYPE_EXPENSE,
                'amounts' => $this->zeroed($columns),
            ],
        ];

        foreach ($items as $item) {
            if ((string) $item->status === CashFlowItem::STATUS_PAID) {
                continue;
            }

            $bucket = $this->weekResolver->resolve($cashFlow->period_date, $item);
            if ($bucket === null) {
                continue;
            }

            $rowKey = (string) $item->type === CashFlowItem::TYPE_INCOME
                ? 'income_k20'
                : 'expense_k43_46';

            $rows[$rowKey]['amounts'][$this->columnIndex($bucket)] += round((float) $item->amount, 2);
        }

        $saldo = [];
        foreach ($columns as $idx => $column) {
            $income = (float) $rows['income_k20']['amounts'][$idx];
            $expense = (float) $rows['expense_k43_46']['amounts'][$idx];
            $saldo[$idx] = round($income - $expense, 2);
        }

        return [
            'columns' => $columns,
            'column_labels' => $labels,
            'rows' => $rows,
            'saldo' => $saldo,
        ];
    }

    /**
     * @param  array<int, string|int>  $columns
     * @return array<int, float>
     */
    private function zeroed(array $columns): array
    {
        $amounts = [];
        foreach ($columns as $idx => $column) {
            $amounts[$idx] = 0.0;
        }

        return $amounts;
    }

    private function columnIndex(string|int $bucket): int
    {
        return $bucket === 'overdue' ? 0 : ((int) $bucket + 1);
    }
}
