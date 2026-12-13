<?php

namespace App\Http\Controllers;

use App\Events\TaskCreated;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'max:50'],
            'assignee_id' => ['nullable', 'exists:users,id'],
            'deadline' => ['nullable', 'date'],
        ]);

        $task = Task::create($data);
        TaskCreated::dispatch($task);

        return response()->json($task, 201);
    }
}
