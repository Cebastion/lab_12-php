<?php

namespace App\Listeners;

use App\Events\TaskCreated;
use App\Jobs\SendTelegramNotification;
use Illuminate\Support\Facades\Log;

class NotifyAssignee
{
    public function handle(TaskCreated $event): void
    {
        Log::info('Створено нове завдання', [
            'task_id' => $event->task->id,
            'title' => $event->task->title,
        ]);

        SendTelegramNotification::dispatch($event->task)->afterCommit();
    }
}
