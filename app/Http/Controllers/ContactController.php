<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactRequest;
use App\Models\Feedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function create(): View
    {
        return view('pages.contact');
    }

    public function store(StoreContactRequest $request): RedirectResponse
    {
        if (! $request->isSpam()) {
            Feedback::create([
                ...$request->validated(),
                'user_id' => $request->user()?->getKey(),
                'category' => Feedback::CONTACT,
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            ]);
        }

        $replyPlace = $request->user()?->isApproved() ? 'in your Inbox' : 'by email';

        return to_route('contact.create')
            ->with('status', "Thanks, your message has been sent. If it needs an answer, we will reply {$replyPlace}.");
    }
}
