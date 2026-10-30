<?php

namespace App\Services\PlanNabavka;

use App\Models\PlanNabavka;
use App\Models\PlanNabavkaNapomenaLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class PlanNabavkaNapomenaLogger
{
    public function logIfChanged(
        PlanNabavka $plan,
        ?string $old,
        ?string $new,
        string $source = 'plan_edit',
        ?int $listaPonudaId = null,
        ?int $userId = null
    ): bool {
        if (! Schema::hasTable('plan_nabavka_napomena_logs')) {
            return false;
        }

        $oldNorm = $this->normalize($old);
        $newNorm = $this->normalize($new);
        if ($oldNorm === $newNorm) {
            return false;
        }

        PlanNabavkaNapomenaLog::create([
            'plan_nabavka_id' => (int) $plan->id,
            'lista_ponuda_id' => $listaPonudaId,
            'user_id' => $userId ?? Auth::id(),
            'source' => $source,
            'napomena_old' => $oldNorm !== '' ? $oldNorm : null,
            'napomena_new' => $newNorm !== '' ? $newNorm : null,
        ]);

        return true;
    }

    private function normalize(?string $value): string
    {
        return trim((string) $value);
    }
}
