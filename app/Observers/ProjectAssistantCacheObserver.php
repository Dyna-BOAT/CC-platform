<?php

namespace App\Observers;

use App\Models\PlanUgovaranja;
use App\Models\ProjectCommAttachment;
use App\Models\UgovorPodizvodjac;
use App\Services\ProjectAssistant\ProjectAssistantContextSessionStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProjectAssistantCacheObserver
{
    public function saved(object $model): void
    {
        $this->bump($model);
    }

    public function deleted(object $model): void
    {
        $this->bump($model);
    }

    private function bump(object $model): void
    {
        $projectId = $this->resolveProjectId($model);
        if ($projectId > 0) {
            app(ProjectAssistantContextSessionStore::class)->bumpVersion($projectId);
        }
    }

    private function resolveProjectId(object $model): int
    {
        if (isset($model->project_id) && (int) $model->project_id > 0) {
            return (int) $model->project_id;
        }

        if ($model instanceof UgovorPodizvodjac) {
            $planId = (int) ($model->plan_ugovaranja_id ?? 0);
            if ($planId > 0) {
                return (int) (PlanUgovaranja::query()->whereKey($planId)->value('project_id') ?? 0);
            }
        }

        if ($model instanceof ProjectCommAttachment) {
            $table = (string) ($model->message_table ?? '');
            $messageId = (int) ($model->message_id ?? 0);
            if ($table !== '' && $messageId > 0 && Schema::hasTable($table)) {
                return (int) (DB::table($table)->where('id', $messageId)->value('project_id') ?? 0);
            }
        }

        return 0;
    }
}
