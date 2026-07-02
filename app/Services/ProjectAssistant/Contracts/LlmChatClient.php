<?php

namespace App\Services\ProjectAssistant\Contracts;

interface LlmChatClient
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    public function chat(array $messages): string;
}
