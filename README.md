# Лабораторна робота № 12

**Тема:** Laravel. Асинхронні черги (Queues).

**Мета:** навчитися налаштовувати черги завдань у Laravel, створювати чергові обробники (Jobs) та асинхронно надсилати сповіщення в Telegram через Telegram Bot API і фасад `Http`.

**Виконав(ла):** ІКМ-224Д Косенко Дмитро Романович

## Завдання

Розширити систему сповіщень Task Tracker: зберегти логування подій у файл і додати асинхронне надсилання повідомлення в Telegram при створенні нового завдання.

## Схема роботи

```
API / CLI -> подія TaskCreated -> слухач NotifyAssignee
                                   |- запис у storage/logs/laravel.log (одразу)
                                   |- SendTelegramNotification::dispatch() -> таблиця jobs
                                                  queue:work -> Telegram Bot API -> канал
```

## Хід роботи

### 1. Бот і канал

1. У `@BotFather` виконано `/newbot` та отримано токен.
2. Створено канал, бота додано адміністратором із правом публікації.
3. Для публічного каналу Chat ID має вигляд `@channel_name`. Для приватного: опублікувати повідомлення в каналі, відкрити `https://api.telegram.org/bot<ТОКЕН>/getUpdates` і взяти `channel_post.chat.id` (число виду `-100...`).

### 2. Налаштування

Файл `.env`:

```env
QUEUE_CONNECTION=database
TELEGRAM_BOT_TOKEN=ваш_токен
TELEGRAM_CHAT_ID=ваш_chat_id
```

У масив файлу `config/services.php` додано:

```php
'telegram' => [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'chat_id' => env('TELEGRAM_CHAT_ID'),
],
```

Значення читаються через `config()`, бо після `php artisan config:cache` виклик `env()` поза конфігами повертає `null`. Файл `.env` з токеном не додається в Git.

### 3. Таблиця черг

```bash
php artisan queue:table
php artisan migrate
```

У Laravel 11 і новіших міграція таблиці `jobs` зазвичай уже є в проєкті. Якщо `queue:table` повідомляє, що міграція існує, достатньо виконати `php artisan migrate`.

### 4. Job

```bash
php artisan make:job SendTelegramNotification
```

Повний код: [`app/Jobs/SendTelegramNotification.php`](app/Jobs/SendTelegramNotification.php).

- `ShouldQueue` ставить виконання в чергу.
- У конструктор передається модель `Task`; у черзі зберігається її ідентифікатор, а воркер заново читає запис із БД.
- Повідомлення містить назву, статус, виконавця та дедлайн у режимі HTML; дані екрануються функцією `e()`.
- Успіх і помилки записуються в лог. При збоях мережі та помилках 5xx робиться до 3 спроб, при 429 job відкладається, інші помилки 4xx одразу позначають його як невдалий.
- Токен не потрапляє в лог разом із текстом помилки з'єднання.

### 5. Слухач

У наявному `app/Listeners/NotifyAssignee.php` залишено логування та додано виклик job:

```php
use App\Events\TaskCreated;
use App\Jobs\SendTelegramNotification;

public function handle(TaskCreated $event): void
{
    // тут залишається наявний код логування (Log::info(...))

    SendTelegramNotification::dispatch($event->task)->afterCommit();
}
```

`afterCommit()` не дає воркеру взяти job до завершення транзакції. У Laravel 11+ слухачі виявляються автоматично, тому повторно реєструвати їх вручну не треба, інакше повідомлення дублюватимуться.

## Запуск і перевірка

Термінал 1:

```bash
php artisan config:clear
php artisan serve
```

Термінал 2:

```bash
php artisan queue:work
```

Після зміни коду воркер треба перезапустити.

Створення завдання (Postman): `POST http://127.0.0.1:8000/api/tasks`, заголовок `Accept: application/json`, тіло з полями, яких вимагає API проєкту, наприклад:

```json
{
  "title": "Підготувати звіт",
  "status": "new",
  "assignee_id": 1,
  "deadline": "2026-12-20"
}
```

| Перевірка | Очікуваний результат |
|---|---|
| Відповідь API | Повертається без очікування Telegram |
| Термінал воркера | `App\Jobs\SendTelegramNotification ... DONE` (у старих версіях `Processed`) |
| `storage/logs/laravel.log` | Попередній запис слухача та `Telegram: сповіщення надіслано` |
| Канал Telegram | Повідомлення про нове завдання |
| Воркер зупинений | Job чекає в таблиці `jobs` і виконується після запуску воркера |
| Невірний Chat ID | Помилка в лозі, запис у `failed_jobs` (`php artisan queue:failed`) |

## Скриншоти результатів

_Скріншоти:_

1. Запит і відповідь у Postman (з часом відповіді).
<img src="./images/img.png">
2. Термінал `queue:work`.
<img src="./images/img_1.png">
3. Повідомлення в Telegram-каналі.
<img src="./images/img_2.png">
4. Фрагмент `laravel.log`.
<img src="./images/img_3.png">

## Висновок

У роботі розглянуто черги Laravel із драйвером `database`. Надсилання в Telegram винесено в окремий job, тому HTTP-запит користувача не залежить від швидкості та доступності Telegram. Наявне логування збережено, а для збоїв передбачено повторні спроби й запис помилок.
