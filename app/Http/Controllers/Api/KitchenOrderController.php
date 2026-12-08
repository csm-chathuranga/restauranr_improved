<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\KitchenOrder;
use App\Models\KitchenOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KitchenOrderController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $kots = KitchenOrder::with(['items.product:id,name', 'sale:id,invoice_number,table_number,order_type,guest_count'])
            ->when(!$user->isAdmin(), fn($q) => $q->where('branch_id', $user->branch_id))
            ->when($request->filled('station'), fn($q) => $q->where('station', $request->input('station')))
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('sale_id'), fn($q) => $q->where('sale_id', $request->input('sale_id')))
            ->when($request->filled('priority'), fn($q) => $q->where('priority', (bool) $request->input('priority')))
            ->orderByDesc('priority')
            ->orderBy('created_at')
            ->paginate($request->integer('per_page', 50));

        return response()->json($kots);
    }

    public function show(Request $request, KitchenOrder $kitchenOrder)
    {
        $this->checkBranchAccess($kitchenOrder);
        return response()->json($kitchenOrder->load(['items.product:id,name', 'sale:id,invoice_number,table_number,order_type']));
    }

    public function updateStatus(Request $request, KitchenOrder $kitchenOrder)
    {
        $this->checkBranchAccess($kitchenOrder);

        $data = $request->validate([
            'status' => 'required|in:new,preparing,ready,served',
        ]);

        $kitchenOrder->update(['status' => $data['status']]);
        AuditLog::record('kot_status_updated', "KOT {$kitchenOrder->kot_number} → {$data['status']}", $kitchenOrder);

        return response()->json($kitchenOrder);
    }

    public function togglePriority(Request $request, KitchenOrder $kitchenOrder)
    {
        $this->checkBranchAccess($kitchenOrder);

        if (!$request->user()->isAdmin() && !in_array($request->user()->role, ['manager', 'cashier'], true)) {
            abort(403, 'Not authorized to set priority.');
        }

        $kitchenOrder->update(['priority' => !$kitchenOrder->priority]);

        return response()->json(['priority' => $kitchenOrder->priority]);
    }

    public function reprint(Request $request, KitchenOrder $kitchenOrder)
    {
        $this->checkBranchAccess($kitchenOrder);

        if (!$request->user()->isAdmin() && !in_array($request->user()->role, ['manager', 'cashier'], true)) {
            abort(403, 'Reprint requires manager or cashier role.');
        }

        $kitchenOrder->update(['printed_at' => now()]);
        AuditLog::record('kot_reprinted', "KOT {$kitchenOrder->kot_number} reprinted", $kitchenOrder);

        return response()->json($kitchenOrder->load(['items.product:id,name', 'sale:id,invoice_number,table_number,order_type']));
    }

    public function voidItem(Request $request, KitchenOrder $kitchenOrder, KitchenOrderItem $item)
    {
        $this->checkBranchAccess($kitchenOrder);

        if ($item->kitchen_order_id !== $kitchenOrder->id) {
            abort(404);
        }

        if (!$request->user()->isAdmin() && $request->user()->role !== 'manager') {
            abort(403, 'Manager approval required to void KOT items.');
        }

        if ($item->voided_at) {
            return response()->json(['message' => 'Item already voided.'], 422);
        }

        $data = $request->validate([
            'void_reason' => 'required|string|max:500',
        ]);

        $item->update([
            'void_reason' => $data['void_reason'],
            'voided_by'   => $request->user()->id,
            'voided_at'   => now(),
        ]);

        AuditLog::record('kot_item_voided', "KOT {$kitchenOrder->kot_number} item voided: {$data['void_reason']}", $kitchenOrder);

        return response()->json($item->load('voidedBy:id,name'));
    }

    // Called from SaleController or the send-to-kitchen endpoint.
    // Only sends items not yet sent to kitchen (kot_sent = false), then marks them sent.
    public static function createForSale(Sale $sale): array
    {
        $items = SaleItem::where('sale_id', $sale->id)
            ->where('kot_sent', false)
            ->with('product.category')
            ->get();

        if ($items->isEmpty()) return ['count' => 0, 'kots' => []];

        $validStations = ['kitchen', 'bar', 'dessert', 'cold'];
        $byStation = $items->groupBy(function (SaleItem $item) use ($validStations) {
            $station = $item->product?->category?->kitchen_station ?? '';
            return in_array($station, $validStations) ? $station : '__none__';
        })->filter(fn($group, $station) => $station !== '__none__');

        $kots = [];
        foreach ($byStation as $station => $stationItems) {
            $prefix  = 'KOT-' . now()->format('Ymd') . '-';
            $lastKot = KitchenOrder::where('branch_id', $sale->branch_id)
                ->whereDate('created_at', today())
                ->where('kot_number', 'like', $prefix . '%')
                ->max('kot_number');
            $next      = $lastKot ? ((int) substr($lastKot, -3)) + 1 : 1;
            $kotNumber = $prefix . str_pad($next, 3, '0', STR_PAD_LEFT);

            $kot = KitchenOrder::create([
                'branch_id'  => $sale->branch_id,
                'sale_id'    => $sale->id,
                'kot_number' => $kotNumber,
                'station'    => $station,
                'status'     => 'new',
                'priority'   => false,
                'printed_at' => now(),
            ]);

            $kotItems = [];
            foreach ($stationItems as $saleItem) {
                KitchenOrderItem::create([
                    'kitchen_order_id'     => $kot->id,
                    'sale_item_id'         => $saleItem->id,
                    'product_id'           => $saleItem->product_id,
                    'quantity'             => $saleItem->quantity,
                    'special_instructions' => $saleItem->note ?: null,
                ]);
                $saleItem->update(['kot_sent' => true]);
                $kotItems[] = [
                    'name'                 => $saleItem->product?->name ?? 'Unknown',
                    'quantity'             => $saleItem->quantity,
                    'special_instructions' => $saleItem->note ?: null,
                ];
            }

            $kots[] = [
                'kot_number' => $kotNumber,
                'station'    => $station,
                'items'      => $kotItems,
            ];
        }

        // Items with no valid kitchen station are still marked sent so they don't get re-sent
        $items->filter(fn($i) => !in_array($i->product?->category?->kitchen_station ?? '', $validStations))
            ->each(fn($i) => $i->update(['kot_sent' => true]));

        return ['count' => count($kots), 'kots' => $kots];
    }

    // POST /api/sales/{sale}/send-to-kitchen
    public function sendToKitchen(Request $request, Sale $sale)
    {
        if (!$request->user()->isAdmin() && $request->user()->branch_id !== $sale->branch_id) {
            abort(403);
        }
        if ($sale->status !== 'draft') {
            return response()->json(['message' => 'Only draft orders can be sent to kitchen.'], 422);
        }

        $result = self::createForSale($sale);

        return response()->json([
            'message'   => $result['count'] > 0 ? "{$result['count']} KOT(s) sent to kitchen." : 'No new items to send.',
            'kot_count' => $result['count'],
            'kots'      => $result['kots'],
            'table'     => $sale->table_number,
            'invoice'   => $sale->invoice_number,
            'sent_at'   => now()->format('H:i'),
        ]);
    }

    private function checkBranchAccess(KitchenOrder $kot): void
    {
        $user = request()->user();
        if (!$user->isAdmin() && $user->branch_id !== $kot->branch_id) {
            abort(403, 'Forbidden for this branch.');
        }
    }
}
