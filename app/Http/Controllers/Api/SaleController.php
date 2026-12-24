<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\KitchenOrderController;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BottleDeposit;
use App\Models\Customer;
use App\Models\GoldRate;
use App\Models\OpenBottle;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Table;
use App\Support\AccountingService;
use App\Support\RecipeStock;
use App\Support\StockLedger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SaleController extends Controller
{
    private const DEFAULT_BOTTLE_DEPOSIT = 100.0;

    public function index(Request $request)
    {
        $user = $request->user();

        $activeShift = null;
        if ($user->role === 'cashier') {
            $activeShift = \App\Models\CashierShift::where('user_id', $user->id)
                ->where('branch_id', $user->branch_id)
                ->where('status', 'open')
                ->latest('opened_at')
                ->first();

            if (!$activeShift) {
                return response()->json([
                    'data' => [], 'total' => 0, 'per_page' => 20,
                    'current_page' => 1, 'last_page' => 1, 'from' => null, 'to' => null,
                    'summary' => [], 'active_shift' => null, 'no_shift' => true,
                ]);
            }
        }

        $base = Sale::when(!$user->isAdmin(), fn($q) => $q->where('branch_id', $user->branch_id))
            ->when($activeShift, fn($q) => $q->where('sold_at', '>=', $activeShift->opened_at))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search')->toString();
                $q->where(function ($sub) use ($term) {
                    $sub->where('invoice_number', 'like', "%{$term}%")
                        ->orWhereHas('items.product', fn($p) => $p->where('item_number', 'like', "%{$term}%"));
                });
            })
            ->when($request->filled('customer_id'), fn($q) => $q->where('customer_id', $request->input('customer_id')))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('order_type'), fn($q) => $q->where('order_type', $request->input('order_type')))
            ->when($request->filled('payment_status'), fn($q) => $q->where('payment_status', $request->input('payment_status')))
            ->when($request->filled('payment_method'), fn($q) => $q->where('payment_method', $request->input('payment_method')))
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('sold_at', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('sold_at', '<=', $request->input('date_to')));

        $summary = (clone $base)
            ->selectRaw('payment_status, COUNT(*) as count, SUM(total) as total')
            ->groupBy('payment_status')
            ->get()
            ->keyBy('payment_status');

        // Cash / card breakdown — use bill totals grouped by payment_method (not cash tendered)
        $paymentBreakdown = (clone $base)
            ->where('status', 'completed')
            ->where('payment_status', 'paid')
            ->selectRaw('payment_method, SUM(total) as total')
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method');

        $sales = (clone $base)
            ->with(['customer:id,name', 'user:id,name', 'payments:id,sale_id,payment_method,amount'])
            ->withCount('items')
            ->latest('sold_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json(array_merge($sales->toArray(), [
            'summary'          => $summary,
            'payment_breakdown'=> $paymentBreakdown,
            'active_shift'     => $activeShift ? ['opened_at' => $activeShift->opened_at] : null,
        ]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id'              => 'nullable|exists:customers,id',
            'items'                    => 'required|array|min:1',
            'items.*.product_id'       => 'required|exists:products,id',
            'items.*.quantity'         => 'required|numeric|min:0.001',
            'items.*.unit_price'       => 'required|numeric|min:0',
            'items.*.discount'         => 'nullable|numeric|min:0',
            'items.*.empty_bottle_returned' => 'nullable|boolean',
            'items.*.bottle_deposit_amount' => 'nullable|numeric|min:0',
            'items.*.serving_ml'       => 'nullable|numeric|min:0',
            'items.*.open_bottle_id'   => 'nullable|exists:open_bottles,id',
            'discount'                 => 'nullable|numeric|min:0',
            'tax'                      => 'nullable|numeric|min:0',
            'tax_rate'                 => 'nullable|numeric|min:0|max:100',
            'payment_method'           => 'required_without:payments|in:cash,card,bank_transfer,cheque,other',
            'payment_status'           => 'nullable|in:pending,paid,partial,refunded',
            'amount_paid'              => 'nullable|numeric|min:0',
            'cash_given'               => 'nullable|numeric|min:0',
            'payments'                 => 'nullable|array|min:1',
            'payments.*.payment_method'=> 'required_with:payments|in:cash,card,bank_transfer,cheque,other',
            'payments.*.amount'        => 'required_with:payments|numeric|min:0.01',
            'payments.*.notes'         => 'nullable|string|max:255',
            'status'                   => 'nullable|in:draft,completed',
            'table_number'             => 'nullable|string|max:50',
            'card_reference'           => 'nullable|string|max:100',
            'notes'                    => 'nullable|string',
            'sold_at'                  => 'nullable|date',
            'order_type'               => 'nullable|in:dine_in,takeaway,pickup,delivery',
            'waiter_id'                => 'nullable|exists:users,id',
            'guest_count'              => 'nullable|integer|min:1',
            'service_charge'           => 'nullable|numeric|min:0',
            'pickup_time'              => 'nullable|date',
            'delivery_phone'           => 'nullable|string|max:30',
            'delivery_address'         => 'nullable|string',
            'delivery_fee'             => 'nullable|numeric|min:0',
        ]);

        $data['items'] = array_map(fn($item) => [
            ...$item,
            'quantity' => (float) $item['quantity'],
        ], $data['items']);

        $isDraft = ($data['status'] ?? 'completed') === 'draft';

        DB::beginTransaction();
        try {
            $goldRate  = GoldRate::today();
            $subtotal  = 0;
            $goldTotal = 0; $gemTotal = 0; $mcTotal = 0; $wasteTotal = 0;

            // Pre-validate items
            $itemData = [];
            foreach ($data['items'] as $item) {
                $product = Product::with('category')->findOrFail($item['product_id']);
                $isOpenBottleSell = !empty($item['open_bottle_id']);
                $isPourSale = !empty($item['serving_ml']) && $item['serving_ml'] > 0;
                if (!$isOpenBottleSell && !$isPourSale && $product->isStockTracked() && $product->stock_quantity < $item['quantity']) {
                    throw new \Exception("Insufficient stock for: {$product->name}");
                }

                $qty         = (float) $item['quantity'];
                $unitPrice   = $item['unit_price'];
                $itemDisc    = $item['discount'] ?? 0;

                // Making charge
                $mc = $item['making_charge'] ?? 0;
                if ($mc == 0 && $product->making_charge > 0) {
                    $mc = match($product->making_charge_type) {
                        'per_gram'   => $product->making_charge * ($product->weight ?? 0) * $qty,
                        'per_piece'  => $product->making_charge * $qty,
                        'percentage' => ($unitPrice * $qty) * ($product->making_charge / 100),
                        default      => 0,
                    };
                }

                // Wastage
                $wastage = $item['wastage_amount'] ?? 0;
                if ($wastage == 0 && $product->wastage_percent > 0 && $product->weight) {
                    $wastage = $goldRate
                        ? $goldRate->rate_per_gram * ($product->weight * $product->wastage_percent / 100)
                              * (GoldRate::$karatPurity[strtolower($product->karat ?? '24k')] ?? 1)
                              * $qty
                        : 0;
                }

                // Gold value from rate
                $goldV = $item['gold_value'] ?? 0;
                if ($goldV == 0 && $goldRate && $product->weight && $product->karat) {
                    $purity = GoldRate::$karatPurity[strtolower($product->karat)] ?? 1;
                    $goldV  = round($goldRate->rate_per_gram * $product->weight * $purity, 2) * $qty;
                }

                // Gemstone value
                $gemV = $item['gemstone_value'] ?? ($product->gemstone_value * $qty);

                $lineTotal = ($unitPrice * $qty) - $itemDisc;

                $depositCollected = 0;
                if ($product->bottle_deposit_required) {
                    $returned = (bool) ($item['empty_bottle_returned'] ?? false);
                    $depositAmount = (float) ($item['bottle_deposit_amount'] ?? self::DEFAULT_BOTTLE_DEPOSIT);
                    if (!$returned && $depositAmount > 0) {
                        $depositCollected = $depositAmount * $qty;
                        $lineTotal += $depositCollected;
                    }
                }

                $subtotal   += $lineTotal;
                $goldTotal  += $goldV;
                $gemTotal   += $gemV;
                $mcTotal    += $mc;
                $wasteTotal += $wastage;

                $itemData[] = compact('product', 'qty', 'unitPrice', 'itemDisc', 'lineTotal', 'goldV', 'gemV', 'mc', 'wastage', 'depositCollected', 'item');
            }

            $discount      = $data['discount'] ?? 0;
            $tax           = $data['tax'] ?? 0;
            $serviceCharge = $data['service_charge'] ?? 0;
            $deliveryFee   = $data['delivery_fee'] ?? 0;
            $total         = $subtotal - $discount + $tax + $serviceCharge + $deliveryFee;
            $payments = $this->normalizePayments($data, $isDraft);
            $amountPaid = $isDraft ? 0 : round((float) $payments->sum('amount'), 2);
            $paymentStatus = $isDraft
                ? 'pending'
                : $this->resolvePaymentStatus($amountPaid, $total, $data['payment_status'] ?? null);
            $paymentMethod = $this->resolvePaymentMethod($payments, $data['payment_method'] ?? 'cash');

            if (!$request->user()->isAdmin() && !empty($data['customer_id'])) {
                $customer = Customer::findOrFail($data['customer_id']);
                if ($customer->branch_id !== $request->user()->branch_id) {
                    throw new \Exception('Selected customer does not belong to your branch.');
                }
            }

            $invPrefix  = 'INV-' . now()->format('Ymd') . '-';
            $lastInv    = Sale::withTrashed()
                ->whereDate('created_at', today())
                ->where('invoice_number', 'like', $invPrefix . '%')
                ->max('invoice_number');
            $invNext    = $lastInv ? ((int) substr($lastInv, -4)) + 1 : 1;
            $invoiceNumber = $invPrefix . str_pad($invNext, 4, '0', STR_PAD_LEFT);

            // Auto sequence for takeaway / pickup
            $orderType = $data['order_type'] ?? 'takeaway';
            $sequenceNumber = null;
            if (in_array($orderType, ['takeaway', 'pickup'], true)) {
                $seqPrefix = strtoupper(substr($orderType, 0, 2)) . '-' . now()->format('Ymd') . '-';
                $lastSeq   = Sale::whereDate('created_at', today())
                    ->where('sequence_number', 'like', $seqPrefix . '%')
                    ->max('sequence_number');
                $seqNext       = $lastSeq ? ((int) substr($lastSeq, -3)) + 1 : 1;
                $sequenceNumber = $seqPrefix . str_pad($seqNext, 3, '0', STR_PAD_LEFT);
            }

            $sale = Sale::create([
                'branch_id'             => $request->user()->branch_id,
                'invoice_number'        => $invoiceNumber,
                'customer_id'           => $data['customer_id'] ?? null,
                'user_id'               => $request->user()->id,
                'subtotal'              => $subtotal,
                'discount'              => $discount,
                'tax'                   => $tax,
                'tax_rate'              => $data['tax_rate'] ?? 0,
                'service_charge'        => $serviceCharge,
                'total'                 => $total,
                'payment_method'        => $paymentMethod,
                'card_reference'        => ($paymentMethod === 'card') ? ($data['card_reference'] ?? null) : null,
                'payment_status'        => $paymentStatus,
                'amount_paid'           => $amountPaid,
                'cash_given'            => $isDraft ? ($data['cash_given'] ?? null) : null,
                'status'                => $isDraft ? 'draft' : 'completed',
                'table_number'          => $data['table_number'] ?? null,
                'notes'                 => $data['notes'] ?? null,
                'sold_at'               => !empty($data['sold_at']) ? Carbon::parse($data['sold_at']) : now(),
                'order_type'            => $orderType,
                'waiter_id'             => $data['waiter_id'] ?? ($request->user()->role === 'waiter' ? $request->user()->id : null),
                'guest_count'           => $data['guest_count'] ?? null,
                'sequence_number'       => $sequenceNumber,
                'pickup_time'           => isset($data['pickup_time']) ? Carbon::parse($data['pickup_time']) : null,
                'delivery_phone'        => $data['delivery_phone'] ?? null,
                'delivery_address'      => $data['delivery_address'] ?? null,
                'delivery_fee'          => $deliveryFee,
                'delivery_status'       => $orderType === 'delivery' ? 'pending' : null,
            ]);

            $this->syncPayments($sale, $payments);

            foreach ($itemData as $i) {
                SaleItem::create([
                    'sale_id'         => $sale->id,
                    'product_id'      => $i['product']->id,
                    'quantity'        => (float) $i['qty'],
                    'unit_price'      => $i['unitPrice'],
                    'discount'        => $i['itemDisc'],
                    'serving_ml'      => (float) ($i['item']['serving_ml'] ?? 0),
                    'open_bottle_id'  => $i['item']['open_bottle_id'] ?? null,
                    'total'           => $i['lineTotal'],
                ]);

                // Only process stock/deposits for completed sales, not drafts
                if (!$isDraft) {
                    $openBottleId = $i['item']['open_bottle_id'] ?? null;
                    $servingMl = (float) ($i['item']['serving_ml'] ?? 0);

                    if ($openBottleId) {
                        $this->handleOpenBottleSell($request, $sale, (int) $openBottleId);
                    } elseif ($servingMl > 0) {
                        $this->handleOpenBottlePour($request, $sale, $i['product'], $servingMl * $i['qty']);
                    } elseif ($i['product']->isStockTracked()) {
                        $i['product']->decrement('stock_quantity', $i['qty']);
                        $i['product']->refresh();
                        StockLedger::record(
                            $i['product'],
                            'OUT',
                            (float) $i['qty'],
                            $request->user()->id,
                            $request->user()->branch_id,
                            'SALE',
                            $sale->id,
                            'Stock reduced from sale',
                            ['invoice_number' => $sale->invoice_number]
                        );
                    }

                    if (($i['depositCollected'] ?? 0) > 0) {
                        BottleDeposit::create([
                            'branch_id' => $request->user()->branch_id,
                            'sale_id' => $sale->id,
                            'customer_id' => $sale->customer_id,
                            'product_id' => $i['product']->id,
                            'user_id' => $request->user()->id,
                            'type' => 'collect',
                            'status' => 'collected',
                            'quantity' => $i['qty'],
                            'amount_per_bottle' => (float) ($i['item']['bottle_deposit_amount'] ?? self::DEFAULT_BOTTLE_DEPOSIT),
                            'total_amount' => $i['depositCollected'],
                            'notes' => 'Auto-collected during sale',
                            'processed_at' => now(),
                        ]);
                    }
                }
            }

            if (!$isDraft) {
                AccountingService::postSale($sale->loadMissing('items.product'));
                KitchenOrderController::createForSale($sale);
                RecipeStock::deductForSale($sale, $request->user()->id, $request->user()->branch_id);
            }
            $this->syncTableStatus($sale, !$isDraft);

            AuditLog::record('sale_created', "Sale {$sale->invoice_number} — LKR {$total}", $sale);

            DB::commit();
            return response()->json($sale->load(['items.product', 'customer', 'user', 'payments']), 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function handleOpenBottlePour(Request $request, Sale $sale, Product $product, float $servingMl): void
    {
        $remaining = $servingMl;

        while ($remaining > 0.001) {
            $openBottle = OpenBottle::where('product_id', $product->id)
                ->where('branch_id', $request->user()->branch_id)
                ->where('status', 'open')
                ->where('remaining_volume_ml', '>', 0)
                ->orderBy('opened_at')
                ->first();

            if (!$openBottle) {
                if ($product->stock_quantity < 1) {
                    throw new \Exception("Insufficient stock for open bottle tracking: {$product->name}");
                }

                $openingVolume = $this->extractMlFromUnit($product->base_unit) ?: 750;
                $product->decrement('stock_quantity', 1);
                $product->refresh();

                $openBottle = OpenBottle::create([
                    'branch_id'          => $request->user()->branch_id,
                    'product_id'         => $product->id,
                    'sale_id'            => $sale->id,
                    'opened_by'          => $request->user()->id,
                    'opening_volume_ml'  => $openingVolume,
                    'remaining_volume_ml'=> $openingVolume,
                    'status'             => 'open',
                    'opened_at'          => now(),
                    'notes'              => 'Auto-opened from sale',
                ]);

                StockLedger::record(
                    $product,
                    'OPEN_BOTTLE',
                    1,
                    $request->user()->id,
                    $request->user()->branch_id,
                    'OPEN_BOTTLE',
                    $openBottle->id,
                    'Bottle opened from sale',
                    ['invoice_number' => $sale->invoice_number]
                );
            }

            $pour = min($remaining, $openBottle->remaining_volume_ml);
            $openBottle->remaining_volume_ml -= $pour;

            if ($openBottle->remaining_volume_ml <= 0) {
                $openBottle->remaining_volume_ml = 0;
                $openBottle->status = 'empty';
                $openBottle->closed_at = now();
            }

            $openBottle->save();
            $remaining -= $pour;
        }
    }

    private function handleOpenBottleSell(Request $request, Sale $sale, int $openBottleId): void
    {
        $openBottle = OpenBottle::where('id', $openBottleId)
            ->where('branch_id', $request->user()->branch_id)
            ->where('status', 'open')
            ->firstOrFail();

        $openBottle->status = 'closed';
        $openBottle->closed_at = now();
        $openBottle->notes = trim(($openBottle->notes ? $openBottle->notes . ' | ' : '') . "Sold via {$sale->invoice_number}");
        $openBottle->save();

        AuditLog::record('open_bottle_sold', "Open bottle #{$openBottle->id} ({$openBottle->remaining_volume_ml}ml) sold via {$sale->invoice_number}", $openBottle);
    }

    private function extractMlFromUnit(?string $value): float
    {
        if (!$value) {
            return 0;
        }

        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*ml/i', $value, $matches)) {
            return (float) $matches[1];
        }

        return 0;
    }

    public function show(Sale $sale)
    {
        $this->authorizeBranch($sale->branch_id);
        return response()->json($sale->load(['items.product', 'customer', 'user', 'payments']));
    }

    private function normalizePayments(array $data, bool $isDraft): Collection
    {
        if ($isDraft) {
            return collect();
        }

        if (!empty($data['payments'])) {
            return collect($data['payments'])
                ->map(fn(array $payment) => [
                    'payment_method' => $payment['payment_method'],
                    'amount' => round((float) $payment['amount'], 2),
                    'notes' => $payment['notes'] ?? null,
                ])
                ->filter(fn(array $payment) => $payment['amount'] > 0)
                ->values();
        }

        $amountPaid = round((float) ($data['amount_paid'] ?? 0), 2);
        if ($amountPaid <= 0) {
            return collect();
        }

        return collect([[
            'payment_method' => $data['payment_method'] ?? 'cash',
            'amount' => $amountPaid,
            'notes' => null,
        ]]);
    }

    private function resolvePaymentStatus(float $amountPaid, float $total, ?string $requestedStatus): string
    {
        if ($requestedStatus === 'refunded') {
            return 'refunded';
        }

        if ($amountPaid <= 0) {
            return 'pending';
        }

        if ($amountPaid + 0.009 < $total) {
            return 'partial';
        }

        return 'paid';
    }

    private function resolvePaymentMethod(Collection $payments, string $fallbackMethod): string
    {
        if ($payments->isEmpty()) {
            return $fallbackMethod;
        }

        $methods = $payments->pluck('payment_method')->unique()->values();

        return $methods->count() === 1 ? $methods->first() : 'other';
    }

    private function syncPayments(Sale $sale, Collection $payments): void
    {
        $sale->payments()->delete();

        if ($payments->isEmpty()) {
            return;
        }

        $sale->payments()->createMany(
            $payments->map(fn(array $payment) => [
                'payment_method' => $payment['payment_method'],
                'amount' => $payment['amount'],
                'notes' => $payment['notes'] ?? null,
            ])->all()
        );
    }

    public function update(Request $request, Sale $sale)
    {
        $this->authorizeBranch($sale->branch_id);

        if ($sale->status !== 'draft') {
            return response()->json(['message' => 'Only draft bills can be edited'], 422);
        }

        $data = $request->validate([
            'customer_id'              => 'nullable|exists:customers,id',
            'items'                    => 'required|array|min:1',
            'items.*.product_id'       => 'required|exists:products,id',
            'items.*.quantity'         => 'required|numeric|min:0.001',
            'items.*.unit_price'       => 'required|numeric|min:0',
            'items.*.discount'         => 'nullable|numeric|min:0',
            'items.*.empty_bottle_returned' => 'nullable|boolean',
            'items.*.bottle_deposit_amount' => 'nullable|numeric|min:0',
            'items.*.serving_ml'       => 'nullable|numeric|min:0',
            'items.*.open_bottle_id'   => 'nullable|exists:open_bottles,id',
            'items.*.kot_sent'         => 'nullable|boolean',
            'items.*.note'             => 'nullable|string|max:500',
            'discount'                 => 'nullable|numeric|min:0',
            'tax'                      => 'nullable|numeric|min:0',
            'tax_rate'                 => 'nullable|numeric|min:0|max:100',
            'table_number'             => 'nullable|string|max:50',
            'card_reference'           => 'nullable|string|max:100',
            'notes'                    => 'nullable|string',
            'status'                   => 'nullable|in:draft,completed',
            'payment_method'           => 'nullable|in:cash,card,bank_transfer,cheque,other',
            'payment_status'           => 'nullable|in:pending,paid,partial,refunded',
            'amount_paid'              => 'nullable|numeric|min:0',
            'cash_given'               => 'nullable|numeric|min:0',
            'payments'                 => 'nullable|array|min:1',
            'payments.*.payment_method'=> 'required_with:payments|in:cash,card,bank_transfer,cheque,other',
            'payments.*.amount'        => 'required_with:payments|numeric|min:0.01',
            'payments.*.notes'         => 'nullable|string|max:255',
            'order_type'               => 'nullable|in:dine_in,takeaway,pickup,delivery',
            'waiter_id'                => 'nullable|exists:users,id',
            'guest_count'              => 'nullable|integer|min:1',
            'service_charge'           => 'nullable|numeric|min:0',
            'pickup_time'              => 'nullable|date',
            'delivery_phone'           => 'nullable|string|max:30',
            'delivery_address'         => 'nullable|string',
            'delivery_fee'             => 'nullable|numeric|min:0',
        ]);

        $data['items'] = array_map(fn($item) => [
            ...$item,
            'quantity' => (float) $item['quantity'],
        ], $data['items']);

        $isCompleting = ($data['status'] ?? 'draft') === 'completed';

        DB::beginTransaction();
        try {
            $discount      = $data['discount'] ?? 0;
            $tax           = $data['tax'] ?? 0;
            $serviceCharge = $data['service_charge'] ?? $sale->service_charge ?? 0;
            $deliveryFee   = $data['delivery_fee'] ?? $sale->delivery_fee ?? 0;
            $subtotal = 0;

            $itemData = [];
            foreach ($data['items'] as $item) {
                $product = Product::with('category')->findOrFail($item['product_id']);
                $isOpenBottleSell = !empty($item['open_bottle_id']);
                $isPourSale = !empty($item['serving_ml']) && $item['serving_ml'] > 0;
                if ($isCompleting && !$isOpenBottleSell && !$isPourSale && $product->isStockTracked() && $product->stock_quantity < $item['quantity']) {
                    throw new \Exception("Insufficient stock for: {$product->name}");
                }

                $qty       = (float) $item['quantity'];
                $unitPrice = $item['unit_price'];
                $itemDisc  = $item['discount'] ?? 0;
                $lineTotal = ($unitPrice * $qty) - $itemDisc;

                $depositCollected = 0;
                if ($product->bottle_deposit_required) {
                    $returned      = (bool) ($item['empty_bottle_returned'] ?? false);
                    $depositAmount = (float) ($item['bottle_deposit_amount'] ?? self::DEFAULT_BOTTLE_DEPOSIT);
                    if (!$returned && $depositAmount > 0) {
                        $depositCollected = $depositAmount * $qty;
                        $lineTotal       += $depositCollected;
                    }
                }

                $subtotal  += $lineTotal;
                $itemData[] = compact('product', 'qty', 'unitPrice', 'itemDisc', 'lineTotal', 'depositCollected', 'item');
            }

            $total         = $subtotal - $discount + $tax + $serviceCharge + $deliveryFee;
            $payments      = $this->normalizePayments($data, !$isCompleting);
            $amountPaid    = $isCompleting ? round((float) $payments->sum('amount'), 2) : 0;
            $paymentStatus = $isCompleting
                ? $this->resolvePaymentStatus($amountPaid, $total, $data['payment_status'] ?? null)
                : 'pending';
            $paymentMethod = $this->resolvePaymentMethod($payments, $data['payment_method'] ?? 'cash');

            if (!$request->user()->isAdmin() && !empty($data['customer_id'])) {
                $customer = Customer::findOrFail($data['customer_id']);
                if ($customer->branch_id !== $request->user()->branch_id) {
                    throw new \Exception('Selected customer does not belong to your branch.');
                }
            }

            $sale->update([
                'customer_id'     => $data['customer_id'] ?? null,
                'subtotal'        => $subtotal,
                'discount'        => $discount,
                'tax'             => $tax,
                'tax_rate'        => $data['tax_rate'] ?? 0,
                'service_charge'  => $serviceCharge,
                'total'           => $total,
                'table_number'    => $data['table_number'] ?? null,
                'card_reference'  => ($paymentMethod === 'card') ? ($data['card_reference'] ?? null) : null,
                'notes'           => $data['notes'] ?? null,
                'status'          => $isCompleting ? 'completed' : 'draft',
                'payment_method'  => $paymentMethod,
                'payment_status'  => $paymentStatus,
                'amount_paid'     => $amountPaid,
                'cash_given'      => $isCompleting
                    ? null
                    : (array_key_exists('cash_given', $data) ? $data['cash_given'] : $sale->cash_given),
                'sold_at'         => $isCompleting ? now() : $sale->sold_at,
                'order_type'      => $data['order_type'] ?? $sale->order_type,
                'waiter_id'       => ($data['waiter_id'] ?? $sale->waiter_id) ?: ($request->user()->role === 'waiter' ? $request->user()->id : null),
                'guest_count'     => array_key_exists('guest_count', $data) ? $data['guest_count'] : $sale->guest_count,
                'pickup_time'     => isset($data['pickup_time']) ? Carbon::parse($data['pickup_time']) : $sale->pickup_time,
                'delivery_phone'  => $data['delivery_phone'] ?? $sale->delivery_phone,
                'delivery_address'=> $data['delivery_address'] ?? $sale->delivery_address,
                'delivery_fee'    => $deliveryFee,
            ]);

            $this->syncPayments($sale, $payments);

            $sale->items()->delete();
            foreach ($itemData as $i) {
                SaleItem::create([
                    'sale_id'        => $sale->id,
                    'product_id'     => $i['product']->id,
                    'quantity'       => (float) $i['qty'],
                    'unit_price'     => $i['unitPrice'],
                    'discount'       => $i['itemDisc'],
                    'serving_ml'     => (float) ($i['item']['serving_ml'] ?? 0),
                    'open_bottle_id' => $i['item']['open_bottle_id'] ?? null,
                    'total'          => $i['lineTotal'],
                    'kot_sent'       => (bool) ($i['item']['kot_sent'] ?? false),
                    'note'           => $i['item']['note'] ?? null,
                ]);

                if ($isCompleting) {
                    $openBottleId = $i['item']['open_bottle_id'] ?? null;
                    $servingMl = (float) ($i['item']['serving_ml'] ?? 0);

                    if ($openBottleId) {
                        $this->handleOpenBottleSell($request, $sale, (int) $openBottleId);
                    } elseif ($servingMl > 0) {
                        $this->handleOpenBottlePour($request, $sale, $i['product'], $servingMl * $i['qty']);
                    } elseif ($i['product']->isStockTracked()) {
                        $i['product']->decrement('stock_quantity', $i['qty']);
                        $i['product']->refresh();
                        StockLedger::record(
                            $i['product'], 'OUT', (float) $i['qty'],
                            $request->user()->id, $request->user()->branch_id,
                            'SALE', $sale->id, 'Stock reduced from sale',
                            ['invoice_number' => $sale->invoice_number]
                        );
                    }

                    if (($i['depositCollected'] ?? 0) > 0) {
                        BottleDeposit::create([
                            'branch_id'          => $request->user()->branch_id,
                            'sale_id'            => $sale->id,
                            'customer_id'        => $sale->customer_id,
                            'product_id'         => $i['product']->id,
                            'user_id'            => $request->user()->id,
                            'type'               => 'collect',
                            'status'             => 'collected',
                            'quantity'           => $i['qty'],
                            'amount_per_bottle'  => (float) ($i['item']['bottle_deposit_amount'] ?? self::DEFAULT_BOTTLE_DEPOSIT),
                            'total_amount'       => $i['depositCollected'],
                            'notes'              => 'Auto-collected during sale',
                            'processed_at'       => now(),
                        ]);
                    }
                }
            }

            if ($isCompleting) {
                AccountingService::postSale($sale->loadMissing('items.product'));
                KitchenOrderController::createForSale($sale);
                RecipeStock::deductForSale($sale, $request->user()->id, $request->user()->branch_id);
            }
            $this->syncTableStatus($sale, $isCompleting);

            AuditLog::record(
                $isCompleting ? 'sale_completed' : 'draft_updated',
                ($isCompleting ? "Draft completed: " : "Draft updated: ") . "{$sale->invoice_number} — LKR {$total}",
                $sale
            );

            DB::commit();
            return response()->json($sale->load(['items.product', 'customer', 'user', 'payments']), 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // A held (draft) bill occupies its table; paying the bill frees it again
    private function syncTableStatus(Sale $sale, bool $completed): void
    {
        if (!$sale->table_number) return;

        $table = Table::where('branch_id', $sale->branch_id)
            ->where('table_number', $sale->table_number);

        if ($completed) {
            $stillHeld = Sale::where('status', 'draft')
                ->where('branch_id', $sale->branch_id)
                ->where('table_number', $sale->table_number)
                ->where('id', '!=', $sale->id)
                ->exists();
            $table->where('status', 'occupied')->update(['status' => $stillHeld ? 'occupied' : 'available']);
        } else {
            $table->where('status', 'available')->update(['status' => 'occupied']);
        }
    }

    public function destroy(Sale $sale)
    {
        $this->authorizeBranch($sale->branch_id);
        if (request()->user()->role === 'cashier' || !request()->user()->canDeleteTransactions()) {
            abort(403, 'You do not have permission to delete transactions.');
        }
        DB::beginTransaction();
        try {
            foreach ($sale->items as $item) {
                if ($item->product->isStockTracked()) {
                    $item->product->increment('stock_quantity', $item->quantity);
                }
            }
            RecipeStock::restoreForSale($sale, request()->user()->id, request()->user()->branch_id);
            AuditLog::record('sale_deleted', "Sale {$sale->invoice_number} deleted, stock restored", $sale,
                ['invoice' => $sale->invoice_number, 'total' => $sale->total]);

            // Free the table if this was a dine-in sale
            if ($sale->table_number) {
                $stillHeld = Sale::where('status', 'draft')
                    ->where('branch_id', $sale->branch_id)
                    ->where('table_number', $sale->table_number)
                    ->where('id', '!=', $sale->id)
                    ->exists();
                if (!$stillHeld) {
                    Table::where('branch_id', $sale->branch_id)
                        ->where('table_number', $sale->table_number)
                        ->update(['status' => 'available']);
                }
            }

            $sale->delete();
            DB::commit();
            return response()->json(['message' => 'Sale deleted and stock restored']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function updatePayment(Request $request, Sale $sale)
    {
        $this->authorizeBranch($sale->branch_id);

        if ($sale->status !== 'completed') {
            return response()->json(['message' => 'Only completed bills can have their payment method changed.'], 422);
        }

        $data = $request->validate([
            'payment_method'            => 'required_without:payments|in:cash,card,bank_transfer,cheque,other',
            'card_reference'            => 'nullable|string|max:100',
            'amount_paid'               => 'nullable|numeric|min:0',
            'payments'                  => 'nullable|array|min:1',
            'payments.*.payment_method' => 'required_with:payments|in:cash,card,bank_transfer,cheque,other',
            'payments.*.amount'         => 'required_with:payments|numeric|min:0.01',
            'payments.*.notes'          => 'nullable|string|max:255',
        ]);

        $newMethod  = $data['payment_method'] ?? 'cash';
        $amountPaid = round((float) ($data['amount_paid'] ?? $sale->amount_paid), 2);

        if (!empty($data['payments'])) {
            // Explicit split-payment array provided — rebuild records fully
            $payments      = $this->normalizePayments($data, false);
            $newMethod     = $this->resolvePaymentMethod($payments, $newMethod);
            $amountPaid    = round((float) $payments->sum('amount'), 2);
            $this->syncPayments($sale, $payments);
        } else {
            // Just a method change — update existing payment records in-place
            $sale->payments()->update(['payment_method' => $newMethod]);
        }

        $sale->update([
            'payment_method' => $newMethod,
            'card_reference' => ($newMethod === 'card') ? ($data['card_reference'] ?? $sale->card_reference) : null,
            'amount_paid'    => $amountPaid,
            'payment_status' => $this->resolvePaymentStatus($amountPaid, $sale->total, null),
        ]);

        AuditLog::record('payment_method_changed', "Payment method updated to {$newMethod} on {$sale->invoice_number}", $sale);

        return response()->json($sale->load(['items.product', 'customer', 'user', 'payments']));
    }

    public function transfer(Request $request, Sale $sale)
    {
        $this->authorizeBranch($sale->branch_id);

        if ($sale->status !== 'draft') {
            return response()->json(['message' => 'Only draft orders can be transferred.'], 422);
        }

        $data = $request->validate([
            'to_table_number' => 'required|string|max:50|exists:tables,table_number',
        ]);

        $toTable = Table::where('table_number', $data['to_table_number'])
            ->where('branch_id', $sale->branch_id)
            ->first();

        if (!$toTable) {
            return response()->json(['message' => 'Target table not found in this branch.'], 422);
        }

        $activeSaleOnTarget = Sale::where('branch_id', $sale->branch_id)
            ->where('table_number', $data['to_table_number'])
            ->where('status', 'draft')
            ->exists();

        if ($activeSaleOnTarget) {
            return response()->json(['message' => 'Target table already has an active order. Use merge instead.'], 422);
        }

        DB::transaction(function () use ($sale, $data, $toTable) {
            $fromTable = $sale->table_number;

            $sale->update(['table_number' => $data['to_table_number']]);

            // Free the source table if no other draft orders remain
            if ($fromTable) {
                $remaining = Sale::where('branch_id', $sale->branch_id)
                    ->where('table_number', $fromTable)
                    ->where('status', 'draft')
                    ->count();
                if ($remaining === 0) {
                    Table::where('branch_id', $sale->branch_id)
                        ->where('table_number', $fromTable)
                        ->update(['status' => 'available']);
                }
            }

            $toTable->update(['status' => 'occupied']);

            AuditLog::record('sale_transferred', "Order {$sale->invoice_number} transferred from {$fromTable} to {$data['to_table_number']}", $sale);
        });

        return response()->json($sale->fresh()->load(['items.product', 'customer', 'waiter:id,name']));
    }

    public function merge(Request $request, Sale $sale)
    {
        $this->authorizeBranch($sale->branch_id);

        if ($sale->status !== 'draft') {
            return response()->json(['message' => 'Only draft orders can be merged.'], 422);
        }

        $data = $request->validate([
            'merge_sale_id' => 'required|integer|exists:sales,id',
        ]);

        if ((int) $data['merge_sale_id'] === $sale->id) {
            return response()->json(['message' => 'Cannot merge a sale into itself.'], 422);
        }

        $childSale = Sale::find($data['merge_sale_id']);
        $this->authorizeBranch($childSale->branch_id);

        if ($childSale->status !== 'draft') {
            return response()->json(['message' => 'The order being merged must also be a draft.'], 422);
        }

        DB::transaction(function () use ($sale, $childSale) {
            // Move items from child to parent
            SaleItem::where('sale_id', $childSale->id)->update(['sale_id' => $sale->id]);

            // Recalculate parent totals
            $sale->refresh();
            $newSubtotal = SaleItem::where('sale_id', $sale->id)->sum('total');
            $sale->update([
                'subtotal'       => $newSubtotal,
                'total'          => $newSubtotal - $sale->discount + $sale->tax + $sale->service_charge + $sale->delivery_fee,
                'parent_sale_id' => null,
            ]);

            // Mark child as merged (soft-delete with audit)
            $childSale->update(['parent_sale_id' => $sale->id, 'status' => 'merged']);

            // Free child's table if applicable
            if ($childSale->table_number) {
                Table::where('branch_id', $childSale->branch_id)
                    ->where('table_number', $childSale->table_number)
                    ->update(['status' => 'available']);
            }

            AuditLog::record('sale_merged', "Order {$childSale->invoice_number} merged into {$sale->invoice_number}", $sale);
        });

        return response()->json($sale->fresh()->load(['items.product', 'customer', 'waiter:id,name']));
    }

    public function split(Request $request, Sale $sale)
    {
        $this->authorizeBranch($sale->branch_id);

        if ($sale->status !== 'draft') {
            return response()->json(['message' => 'Only draft orders can be split.'], 422);
        }

        $data = $request->validate([
            'items'              => 'required|array|min:1',
            'items.*.sale_item_id' => 'required|integer|exists:sale_items,id',
            'items.*.quantity'   => 'required|numeric|min:0.001',
        ]);

        DB::transaction(function () use ($sale, $data, $request) {
            // Generate a new invoice number for the split sale
            $invPrefix = 'INV-' . now()->format('Ymd') . '-';
            $lastInv   = Sale::withTrashed()
                ->whereDate('created_at', today())
                ->where('invoice_number', 'like', $invPrefix . '%')
                ->max('invoice_number');
            $invNext   = $lastInv ? ((int) substr($lastInv, -4)) + 1 : 1;
            $newInvoice = $invPrefix . str_pad($invNext, 4, '0', STR_PAD_LEFT);

            $newSale = Sale::create([
                'branch_id'      => $sale->branch_id,
                'invoice_number' => $newInvoice,
                'user_id'        => $request->user()->id,
                'waiter_id'      => $sale->waiter_id,
                'table_number'   => $sale->table_number,
                'order_type'     => $sale->order_type,
                'guest_count'    => null,
                'status'         => 'draft',
                'payment_status' => 'pending',
                'subtotal'       => 0,
                'discount'       => 0,
                'tax'            => 0,
                'service_charge' => 0,
                'delivery_fee'   => 0,
                'total'          => 0,
                'amount_paid'    => 0,
                'sold_at'        => now(),
            ]);

            $movedTotal = 0;
            foreach ($data['items'] as $splitItem) {
                $originalItem = SaleItem::where('id', $splitItem['sale_item_id'])
                    ->where('sale_id', $sale->id)
                    ->first();

                if (!$originalItem) continue;

                $splitQty     = (float) $splitItem['quantity'];
                $remainingQty = $originalItem->quantity - $splitQty;

                $splitLineTotal = ($originalItem->unit_price * $splitQty);

                SaleItem::create([
                    'sale_id'    => $newSale->id,
                    'product_id' => $originalItem->product_id,
                    'quantity'   => $splitQty,
                    'unit_price' => $originalItem->unit_price,
                    'discount'   => 0,
                    'serving_ml' => $originalItem->serving_ml,
                    'total'      => $splitLineTotal,
                ]);

                $movedTotal += $splitLineTotal;

                if ($remainingQty <= 0) {
                    $originalItem->delete();
                } else {
                    $originalItem->update([
                        'quantity' => $remainingQty,
                        'total'    => $originalItem->unit_price * $remainingQty,
                    ]);
                }
            }

            // Recalculate both sales
            $newSale->update(['subtotal' => $movedTotal, 'total' => $movedTotal]);

            $remainingSubtotal = SaleItem::where('sale_id', $sale->id)->sum('total');
            $sale->update([
                'subtotal' => $remainingSubtotal,
                'total'    => $remainingSubtotal - $sale->discount + $sale->tax + $sale->service_charge,
            ]);

            AuditLog::record('sale_split', "Order {$sale->invoice_number} split → new order {$newInvoice}", $sale);
        });

        return response()->json([
            'original' => $sale->fresh()->load(['items.product']),
            'new_sale' => Sale::where('branch_id', $sale->branch_id)
                ->latest()->first()->load(['items.product']),
        ]);
    }

    public function updateDeliveryStatus(Request $request, Sale $sale)
    {
        $this->authorizeBranch($sale->branch_id);

        if ($sale->order_type !== 'delivery') {
            return response()->json(['message' => 'This order is not a delivery order.'], 422);
        }

        $data = $request->validate([
            'delivery_status' => 'required|in:pending,assigned,on_the_way,delivered',
        ]);

        $sale->update(['delivery_status' => $data['delivery_status']]);
        AuditLog::record('delivery_status_updated', "Delivery status → {$data['delivery_status']} on {$sale->invoice_number}", $sale);

        return response()->json($sale->only(['id', 'invoice_number', 'delivery_status']));
    }

    private function authorizeBranch(?int $branchId): void
    {
        $user = request()->user();
        if (!$user->isAdmin() && (int) $user->branch_id !== (int) $branchId) {
            abort(403, 'Forbidden for this branch.');
        }
    }
}
