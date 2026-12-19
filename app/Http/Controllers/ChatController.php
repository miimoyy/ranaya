<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\Product;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChatController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $base = $user->isUmkm() && $user->businessProfile
            ? Conversation::query()->where('business_id', $user->businessProfile->id)
            : Conversation::query()->where('user_id', $user->id);

        $conversations = $base
            ->with(['customer', 'business', 'latestMessage'])
            ->withCount([
                'messages as unread_count' => fn ($q) => $q
                    ->whereNull('read_at')
                    ->where('sender_id', '!=', $user->id),
            ])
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

        $productId = null;
        if ($request->filled('product_id')) {
            $productId = Product::query()
                ->where('business_id', $business->id)
                ->whereKey($request->integer('product_id'))
                ->value('id');
        }

        $orderId = null;
        if ($request->filled('order_id')) {
            $orderId = Order::query()
                ->where('user_id', $request->user()->id)
                ->whereHas('orderBusinesses', fn ($q) => $q->where('business_id', $business->id))
                ->whereKey($request->integer('order_id'))
                ->value('id');
        }

        $conversation = Conversation::query()->firstOrCreate(
            [
                'user_id' => $request->user()->id,
                'business_id' => $business->id,
            ],
            [
                'order_id' => $orderId,
                'last_message_at' => now(),
            ],
        );

        if ($orderId && ! $conversation->order_id) {
            $conversation->update(['order_id' => $orderId]);
        }

        $params = array_filter([
            'conversation' => $conversation,
            'product_id' => $productId,
            'order_id' => $orderId,
        ]);

        return redirect()->route('chat.show', $params);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $this->authorizeConversation($request->user(), $conversation);

        $user = $request->user();

        $conversation->messages()
            ->where('sender_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $conversation->load([
            'customer',
            'business.user',
            'messages.sender',
            'messages.product.primaryImage',
            // FR-41: items pesanan agar kartu produk menampilkan harga
            // varian yang dipesan, bukan harga dasar katalog.
            'messages.order.items',
        ]);

        $contextProduct = null;
        if ($request->filled('product_id')) {
            $contextProduct = Product::query()
                ->with('primaryImage')
                ->where('business_id', $conversation->business_id)
                ->find($request->integer('product_id'));
        }

        $contextOrder = null;
        if ($request->filled('order_id')) {
            $contextOrder = Order::query()
                ->with('items')
                ->where('user_id', $conversation->user_id)
                ->whereHas('orderBusinesses', fn ($q) => $q->where('business_id', $conversation->business_id))
                ->find($request->integer('order_id'));
        }

        $sidebarConversations = ($user->isUmkm() && $user->businessProfile
            ? Conversation::query()->where('business_id', $user->businessProfile->id)
            : Conversation::query()->where('user_id', $user->id))
            ->with(['customer', 'business', 'latestMessage'])
            ->withCount([
                'messages as unread_count' => fn ($q) => $q
                    ->whereNull('read_at')
                    ->where('sender_id', '!=', $user->id),
            ])
            ->orderByDesc('last_message_at')
            ->take(20)
            ->get();

        return view('chat.show', [
            'conversation' => $conversation,
            'conversations' => $sidebarConversations,
            'isUmkm' => $user->isUmkm(),
            'contextProduct' => $contextProduct,
            'contextOrder' => $contextOrder,
        ]);
    }

    public function store(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorizeConversation($request->user(), $conversation);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'product_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer'],
        ], [], ['body' => 'pesan']);

        $productId = ! empty($validated['product_id'])
            ? Product::query()->where('business_id', $conversation->business_id)->whereKey((int) $validated['product_id'])->value('id')
            : null;

        $orderId = ! empty($validated['order_id'])
            ? Order::query()
                ->where('user_id', $conversation->user_id)
                ->whereHas('orderBusinesses', fn ($q) => $q->where('business_id', $conversation->business_id))
                ->whereKey((int) $validated['order_id'])
                ->value('id')
            : null;

        $conversation->messages()->create([
            'sender_id' => $request->user()->id,
            'product_id' => $productId,
            'order_id' => $orderId,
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
