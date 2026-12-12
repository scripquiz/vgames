<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFeedbackRequest;
use App\Models\Feedback;
use Illuminate\Http\JsonResponse;

class FeedbackController extends Controller
{
    public function store(StoreFeedbackRequest $request): JsonResponse
    {
        $data = $request->validated();

        Feedback::create([
            'user_id' => $request->user()?->getKey(),
            'email' => $request->user() ? null : ($data['email'] ?? null),
            'category' => $data['category'] ?? 'other',
            'message' => $data['message'],
            'page_url' => $data['page_url'] ?? null,
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
        ]);

        return response()->json(['ok' => true], 201);
    }
}
