<?php

namespace App\Services\AI\Contracts;

use App\Models\AiDocument;

interface DocumentSourceInterface
{
    public function toAiDocument(): AiDocument;
}
