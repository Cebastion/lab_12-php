<?php

namespace App\Jobs;

use App\Models\Task;
use BackedEnum;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendTelegramNotification implements ShouldQueue
{
    use Queueable;

    /** Кількість спроб виконання */
    public int $tries = 3;

    /** Паузи між повторними спробами, секунди */
    public array $backoff = [10, 30];

    /** Якщо завдання видалили до запуску воркера, job тихо видаляється */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Task $task)
    {
    }

    public function handle(): void
    {
        $token = config('services.telegram.bot_token');
        $chatId = config('services.telegram.chat_id');

        if (empty($token) || empty($chatId)) {
            Log::error('Telegram: не задано токен або chat_id', ['task_id' => $this->task->id]);
            $this->fail(new RuntimeException('Telegram не налаштовано.'));

            return;
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $this->message(),
                    'parse_mode' => 'HTML',
                ]);
        } catch (ConnectionException) {
            // Оригінальний текст помилки містить URL із токеном, тому не передаємо його далі
            Log::error('Telegram: помилка з\'єднання', ['task_id' => $this->task->id]);

            throw new RuntimeException('Не вдалося з\'єднатися з Telegram API.');
        }

        if ($response->successful() && $response->json('ok')) {
            Log::info('Telegram: сповіщення надіслано', [
                'task_id' => $this->task->id,
                'message_id' => $response->json('result.message_id'),
            ]);

            return;
        }

        $error = $response->json('description', 'невідома помилка');

        Log::error('Telegram: помилка API', [
            'task_id' => $this->task->id,
            'status' => $response->status(),
            'error' => $error,
        ]);

        // Перевищено ліміт запитів: повертаємо job у чергу на вказаний Telegram час
        if ($response->status() === 429) {
            $this->release((int) $response->json('parameters.retry_after', 30));

            return;
        }

        // Інші помилки 4xx (невірний токен, chat_id, права) повтором не виправити
        if ($response->clientError()) {
            $this->fail(new RuntimeException("Telegram API: {$error}"));

            return;
        }

        throw new RuntimeException("Telegram API: {$error}");
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Telegram: сповіщення не доставлено', [
            'task_id' => $this->task->id,
            'error' => $exception?->getMessage(),
        ]);
    }

    private function message(): string
    {
        $status = $this->task->status;
        $status = $status instanceof BackedEnum ? $status->value : $status;
        $deadline = $this->task->deadline;

        return implode("\n", [
            '🆕 <b>Нове завдання</b>',
            '',
            '<b>Назва:</b> '.e($this->task->title),
            '<b>Статус:</b> '.e($status ?? 'не вказано'),
            '<b>Виконавець:</b> '.e($this->task->assignee?->name ?? 'не призначено'),
            '<b>Дедлайн:</b> '.($deadline ? Carbon::parse($deadline)->format('d.m.Y') : 'не вказано'),
        ]);
    }
}
