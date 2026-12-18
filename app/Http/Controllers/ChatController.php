<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Conversation;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChatController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $conversations = $user->isUmkm() && $user->businessProfile
            ? Conversation::query()
                ->with(['customer', 'business'])
                ->where('business_id', $user->businessProfile->id)
                ->orderByDesc('last_message_at')
                ->paginate(20)
            : Conversation::query()
                ->with(['customer', 'business'])
                ->where('user_id', $user->id)
                ->orderByDesc('last_message_at')
                ->paginate(20);

        return view('chat.index', [
            'conversations' => $conversations,
            'isUmkm' => $user->isUmkm(),
        ]);
    }

    public function start(Request $request, BusinessProfile $business): RedirectResponse
    {
        abort_unless($request->user()->isCustomer(), 403);
        abort_unless($business->isApproved() || $business->isSuspended(), 404);

        $conversation = Conversation::query()->firstOrCreate(
            [
                'user_id' => $request->user()->id,
                'business_id' => $business->id,
            ],
            [
                'last_message_at' => now(),
            ],
        );

        return redirect()->route('chat.show', $conversation);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $this->authorizeConversation($request->user(), $conversation);

        $conversation->messages()
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $conversation->load(['customer', 'business.user', 'messages.sender']);

        return view('chat.show', [
            'conversation' => $conversation,
            'isUmkm' => $request->user()->isUmkm(),
        ]);
    }

    public function store(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversation($request->user(), $conversation);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ], [], ['body' => 'pesan']);

        $conversation->messages()->create([
            'sender_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);

        $conversation->update(['last_message_at' => now()]);

        $recipient = $request->user()->id === $conversation->user_id
            ? $conversation->business?->user
            : $conversation->customer;

        $recipient?->notify(new SystemNotification(
            'Pesan baru dari '.$request->user()->name,
            str($validated['body'])->limit(80)->toString(),
            route('chat.show', $conversation),
            'message-square',
        ));

        return redirect()->route('chat.show', $conversation);
    }

    private function authorizeConversation($user, Conversation $conversation): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $isCustomer = $conversation->user_id === $user->id;
        $isSeller = $user->isUmkm() && $user->businessProfile?->id === $conversation->business_id;

        abort_unless($isCustomer || $isSeller, 403);
    }
}
