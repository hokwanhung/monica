<?php

namespace App\Services\AiAssistant;

use Parsedown;

class AiMarkdown
{
    public function toHtml(string $markdown): string
    {
        $parsedown = new Parsedown();
        $parsedown->setSafeMode(true);
        $parsedown->setBreaksEnabled(true);

        return $parsedown->text($markdown);
    }
}
