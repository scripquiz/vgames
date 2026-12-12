<?php

namespace App\Http\Controllers;

use App\Models\MessageRecipient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The signed-in approved user's inbox of admin messages. Opening a message records the read receipt. */
class InboxController extends Controller
{
    public function index(Request $request): View
    {
        $receipts = $request->user()->messageReceipts()
            ->whereHas('message')
            ->with('message')
            ->latest('id')
            ->paginate(15);

        return view('inbox.index', ['receipts' => $receipts]);
    }

    public function show(Request $request, MessageRecipient $receipt): View
    {
        $this->authorizeReceipt($request, $receipt);

        $receipt->markRead();

        return view('inbox.show', ['receipt' => $receipt, 'message' => $receipt->message]);
    }

    public function acknowledge(Request $request, MessageRecipient $receipt): RedirectResponse
    {
        $this->authorizeReceipt($request, $receipt);

        $receipt->acknowledge();

        return redirect()->route('inbox.show', $receipt)->with('status', 'Thanks, we have recorded that you read this.');
    }

    private function authorizeReceipt(Request $request, MessageRecipient $receipt): void
    {
        abort_unless(
            $receipt->user_id === $request->user()->id
                && $request->user()->isApproved()
                && $receipt->message !== null,
            404,
        );
    }
}
