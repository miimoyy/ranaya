<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Models\User;
use App\Models\UserAddress;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DemandController extends Controller
{
    public function index(Request $request): View
    {
        DemandRequest::closeExpired();

        $user = $request->user();

        // Pembeli yang masuk melihat daftar permintaannya sendiri;
        // pengunjung lain melihat papan permintaan publik.
        if ($user !== null && $user->isCustomer()) {
            $status = $request->string('status')->toString();
            $search = trim($request->string('q')->toString());

            $demands = DemandRequest::query()
                ->with(['category'])
                ->withCount('offers')
                ->withMin('offers', 'price')
                ->where('user_id', $user->id)
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->when($search !== '', fn ($q) => $q->where('title', 'like', '%'.$search.'%'))
                ->latest()
                ->paginate(10)
                ->withQueryString();

            return view('demands.index', [
                'demands' => $demands,
                'status' => $status,
                'search' => $search,
                'marketStats' => $this->marketStats(),
            ]);
        }

        return $this->publicBoard($request);
    }

    /**
     * Papan permintaan publik: dapat dilihat tanpa login.
     * Tombol membuat permintaan tetap mengarah ke login.
     */
    private function publicBoard(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $city = trim($request->string('kota')->toString());
        $categorySlug = trim($request->string('kategori')->toString());

        $demands = DemandRequest::query()
            ->with(['category'])
            ->withCount('offers')
            ->withMin('offers', 'price')
            ->whereIn('status', [
                DemandRequest::STATUS_OPEN,
                DemandRequest::STATUS_SELECTED,
                DemandRequest::STATUS_COMPLETED,
            ])
            ->when($search !== '', fn ($q) => $q->where('title', 'like', '%'.$search.'%'))
            ->when($city !== '', fn ($q) => $q->whereRaw('LOWER(TRIM(city)) = ?', [mb_strtolower(normalize_city($city))]))
            ->when($categorySlug !== '', fn ($q) => $q->whereHas('category', fn ($c) => $c->where('slug', $categorySlug)))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('demands.board', [
            'demands' => $demands,
            'search' => $search,
            'selectedCity' => $city,
            'selectedCategory' => $categorySlug,
            'categories' => Category::query()->orderBy('name')->get(),
            'cities' => $this->demandCities(),
            'marketStats' => $this->marketStats(),
        ]);
    }

    /**
     * Daftar kota tujuan yang dapat dipilih: kota UMKM terverifikasi
     * ditambah kota-kota yang sudah dipakai permintaan publik.
     *
     * @return array<int, string>
     */
    private function demandCities(): array
    {
        $businessCities = BusinessProfile::query()
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->pluck('city')
            ->map(fn ($city): string => normalize_city($city));

        $demandCities = DemandRequest::query()
            ->whereIn('status', [DemandRequest::STATUS_OPEN, DemandRequest::STATUS_SELECTED])
            ->pluck('city')
            ->map(fn ($city): string => normalize_city($city));

        return $businessCities
            ->merge($demandCities)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    public function create(Request $request): View
    {
        $categoryUmkmCounts = BusinessProfile::query()
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->selectRaw('category_id, count(*) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        // Jumlah UMKM per kombinasi kategori + kota untuk umpan balik form.
        $cityCategoryCounts = BusinessProfile::query()
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->selectRaw('category_id, city, count(*) as total')
            ->groupBy('category_id', 'city')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                $row->category_id.'|'.mb_strtolower(normalize_city($row->city)) => (int) $row->total,
            ])
            ->all();

        // Kota awal = kota alamat utama pembeli (bila ada).
        $defaultAddress = $request->user()->addresses()
            ->orderByDesc('is_default')
            ->first();

        $defaultCity = $defaultAddress !== null
            ? normalize_city($defaultAddress->city)
            : 'Bogor';

        $cities = collect($this->demandCities())
            ->push($defaultCity)
            ->unique()
            ->sort()
            ->values()
            ->all();

        return view('demands.create', [
            'categories' => Category::query()->orderBy('name')->get(),
            'marketStats' => $this->marketStats(),
            'categoryUmkmCounts' => $categoryUmkmCounts,
            'cityCategoryCounts' => $cityCategoryCounts,
            'cities' => $cities,
            'defaultCity' => $defaultCity,
        ]);
    }

    /**
     * Compute real, auditable Demand-to-Production statistics directly from persisted database records.
     *
     * @return array{active_umkm_count: int, total_offers_count: int, accepted_count: int, avg_saved_rp: float, avg_saved_pct: float}
     */
    private function marketStats(): array
    {
        $acceptedOffers = DemandOffer::query()
            ->with('demandRequest:id,max_budget')
            ->where('status', DemandOffer::STATUS_ACCEPTED)
            ->get();

        $savingsRows = $acceptedOffers
            ->filter(fn (DemandOffer $offer): bool => $offer->demandRequest !== null && (float) $offer->demandRequest->max_budget > 0)
            ->map(function (DemandOffer $offer): array {
                $budget = (float) $offer->demandRequest->max_budget;
                $price = (float) $offer->price;
                $saved = max(0.0, $budget - $price);
                $pct = ($saved / $budget) * 100;

                return ['saved' => $saved, 'pct' => $pct];
            });

        $acceptedCount = $savingsRows->count();

        return [
            'active_umkm_count' => BusinessProfile::query()->where('status', BusinessProfile::STATUS_APPROVED)->count(),
            'total_offers_count' => DemandOffer::query()->count(),
            'accepted_count' => $acceptedCount,
            'avg_saved_rp' => $acceptedCount > 0 ? round((float) $savingsRows->avg('saved'), 0) : 0.0,
            'avg_saved_pct' => $acceptedCount > 0 ? round((float) $savingsRows->avg('pct'), 1) : 0.0,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_budget' => ['required', 'numeric', 'min:1000'],
            'deadline' => ['required', 'date', 'after:today'],
            'city' => ['required', 'string', 'max:60'],
            'city_custom' => ['nullable', 'string', 'max:60', 'required_if:city,__other'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.name' => ['required_with:items', 'string', 'max:120'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:100000'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.notes' => ['nullable', 'string', 'max:200'],
        ], [
            'deadline.after' => 'Deadline harus setelah hari ini.',
            'max_budget.min' => 'Budget minimal Rp 1.000.',
            'city_custom.required_if' => 'Isi nama kota tujuan Anda.',
        ], [
            'title' => 'judul permintaan',
            'category_id' => 'kategori',
            'quantity' => 'jumlah',
            'max_budget' => 'budget maksimal',
            'deadline' => 'deadline',
            'city' => 'kota',
        ]);

        $cleanItems = collect($validated['items'] ?? [])
            ->filter(fn (array $item) => filled(trim((string) ($item['name'] ?? ''))))
            ->map(fn (array $item): array => [
                'name' => trim((string) $item['name']),
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'unit' => trim((string) ($item['unit'] ?? 'pcs')) ?: 'pcs',
                'notes' => trim((string) ($item['notes'] ?? '')) ?: null,
            ])
            ->values()
            ->all();

        $totalQuantity = ! empty($cleanItems)
            ? array_sum(array_column($cleanItems, 'quantity'))
            : (int) ($validated['quantity'] ?? 0);

        if ($totalQuantity < 1) {
            return back()->withInput()->withErrors(['quantity' => 'Isi jumlah kebutuhan atau minimal 1 item produk.']);
        }

        // Kota tujuan adalah pilihan pembeli di form; pencocokan UMKM
        // memakai kota pilihan ini (bukan otomatis kota alamat pembeli).
        $chosenCity = $validated['city'] === '__other'
            ? trim((string) ($validated['city_custom'] ?? ''))
            : $validated['city'];
        $normalizedCity = normalize_city($chosenCity);

        $demand = DemandRequest::create([
            'title' => $validated['title'],
            'category_id' => $validated['category_id'],
            'description' => $validated['description'] ?? null,
            'items' => ! empty($cleanItems) ? $cleanItems : null,
            'quantity' => $totalQuantity,
            'max_budget' => $validated['max_budget'],
            'deadline' => $validated['deadline'],
            'city' => $normalizedCity,
            'user_id' => $request->user()->id,
            'status' => DemandRequest::STATUS_OPEN,
        ]);

        $demand->load('category');

        $matchingUmkm = User::query()
            ->where('role', User::ROLE_UMKM)
            ->whereHas('businessProfile', fn ($query) => $query
                ->where('category_id', $demand->category_id)
                ->where('status', BusinessProfile::STATUS_APPROVED))
            ->with('businessProfile')
            ->get()
            ->filter(fn (User $user): bool => normalize_city($user->businessProfile?->city) === $normalizedCity);

        foreach ($matchingUmkm as $umkm) {
            $umkm->notify(new SystemNotification(
                'Permintaan baru sesuai usaha Anda',
                $demand->category->name.' · '.$demand->title.' di '.$demand->city.'. Kirim penawaran sebelum deadline.',
                route('umkm.demands.show', $demand),
                'clipboard-list',
            ));
        }

        return redirect()
            ->route('demands.show', $demand)
            ->with('success', 'Permintaan dipublikasikan. UMKM yang sesuai akan mengirim penawaran.');
    }

    public function show(DemandRequest $demand): View|RedirectResponse
    {
        DemandRequest::closeExpired();
        $demand->refresh();

        $user = auth()->user();
        $isOwner = $user !== null && $demand->user_id === $user->id;

        if ($user !== null && ! $isOwner && ! $user->isAdmin() && $user->isUmkm()) {
            return redirect()->route('umkm.demands.show', $demand);
        }

        // Pemilik & admin melihat halaman pengelolaan lengkap; publik
        // (termasuk tamu) melihat ringkasan permintaan tanpa data pribadi.
        if (! $isOwner && ! ($user?->isAdmin() ?? false)) {
            abort_if($demand->status === DemandRequest::STATUS_CANCELLED, 404);

            $demand->load(['category']);
            $demand->loadCount('offers');

            return view('demands.public-show', [
                'demand' => $demand,
                'lowestOffer' => $demand->offers()->min('price'),
                'marketStats' => $this->marketStats(),
            ]);
        }

        Gate::authorize('view', $demand);

        $demand->load(['category', 'customer', 'offers.business.category']);
        $addresses = $isOwner ? $user->addresses()->get() : collect();
        $defaultAddress = $addresses->firstWhere('is_default', true) ?? $addresses->first();

        $offerShippingMap = [];
        if ($isOwner) {
            $orderService = app(OrderService::class);
            foreach ($demand->offers as $offer) {
                $perOffer = ['default' => [
                    'sandbox' => $orderService->shippingFeeFor('sandbox', 'delivery', $offer->business),
                    'cod' => $orderService->shippingFeeFor('cod', 'delivery', $offer->business),
                ]];
                foreach ($addresses as $addr) {
                    $perOffer[$addr->id] = [
                        'sandbox' => $orderService->shippingFeeFor('sandbox', 'delivery', $offer->business, $addr),
                        'cod' => $orderService->shippingFeeFor('cod', 'delivery', $offer->business, $addr),
                    ];
                }
                $offerShippingMap[$offer->id] = $perOffer;
            }
        }

        return view('demands.show', [
            'demand' => $demand,
            'offers' => $demand->offers->sortBy('price'),
            'isOwner' => $isOwner,
            'addresses' => $addresses,
            'defaultAddress' => $defaultAddress,
            'shippingFees' => config('payment.shipping_fee'),
            'offerShippingMap' => $offerShippingMap,
            'sandboxEnabled' => (bool) config('payment.sandbox_enabled', false),
        ]);
    }

    public function selectOffer(Request $request, DemandRequest $demand, DemandOffer $offer, OrderService $orders): RedirectResponse
    {
        abort_unless($demand->user_id === $request->user()->id, 403);
        abort_unless($offer->demand_request_id === $demand->id, 404);

        // FR-39: prabayar hanya via simulasi gateway; kiriman lama
        // "transfer" dinormalisasi ke simulasi.
        if ($request->input('payment_method') === 'transfer') {
            $request->merge(['payment_method' => 'sandbox']);
        }

        $allowedPaymentMethods = config('payment.sandbox_enabled', false)
            ? ['sandbox', 'cod']
            : ['cod'];

        $validated = $request->validate([
            'payment_method' => ['required', Rule::in($allowedPaymentMethods)],
            'delivery_method' => ['required', 'in:pickup,delivery'],
            'address_id' => ['nullable', 'integer'],
            'shipping_address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'payment_method.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_method.in' => 'Metode pembayaran tidak tersedia. Gunakan RANAYA Pay (Simulasi Gateway — Demo) atau COD.',
            'delivery_method.required' => 'Pilih metode pengiriman.',
        ]);

        $addressModel = null;
        if (! empty($validated['address_id'])) {
            $addressModel = UserAddress::query()
                ->where('user_id', $request->user()->id)
                ->findOrFail($validated['address_id']);
        }

        $resolvedAddress = trim((string) ($validated['shipping_address'] ?? ''));
        if ($resolvedAddress === '' && $addressModel) {
            $resolvedAddress = $addressModel->formattedFullAddress();
        }

        if ($validated['delivery_method'] === 'delivery' && $resolvedAddress === '') {
            return back()
                ->withInput()
                ->withErrors(['shipping_address' => 'Alamat pengiriman wajib diisi jika memilih diantar UMKM.']);
        }

        $validated['shipping_address'] = $resolvedAddress;

        $order = $orders->createFromOffer($request->user(), $demand, $offer, $validated, $addressModel);

        return redirect()
            ->route('orders.show', $order)
            ->with('success', 'Penawaran dipilih. Pesanan otomatis dibuat.');
    }

    public function cancel(Request $request, DemandRequest $demand): RedirectResponse
    {
        abort_unless($demand->user_id === $request->user()->id, 403);
        abort_unless($demand->status === DemandRequest::STATUS_OPEN, 422, 'Hanya permintaan berstatus terbuka yang dapat dibatalkan.');

        $demand->update(['status' => DemandRequest::STATUS_CANCELLED]);

        return redirect()
            ->route('demands.show', $demand)
            ->with('success', 'Permintaan berhasil dibatalkan.');
    }
}
