<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\IngredientPurchase;
use App\Models\IngredientPurchaseItem;
use App\Models\Product;
use App\Support\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IngredientPurchaseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $this->authorizeAccess($user);

        $purchases = IngredientPurchase::with(['items.ingredient', 'user'])
            ->when(!$user->isAdmin(), fn($q) => $q->where('branch_id', $user->branch_id))
            ->orderByDesc('purchased_at')
            ->paginate(20);

        return response()->json($purchases);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $this->authorizeAccess($user);

        $data = $request->validate([
            'supplier_name'  => 'nullable|string|max:200',
            'invoice_number' => 'nullable|string|max:100',
            'notes'          => 'nullable|string|max:500',
            'purchased_at'   => 'nullable|date',
            'items'          => 'required|array|min:1',
            'items.*.ingredient_id' => 'required|integer|exists:products,id',
            'items.*.quantity'      => 'required|numeric|min:0.001',
            'items.*.unit_price'    => 'nullable|numeric|min:0',
        ]);

        $purchase = DB::transaction(function () use ($data, $user) {
            $ref = 'INGP-' . date('Ymd') . '-' . str_pad(
                IngredientPurchase::whereDate('created_at', today())->count() + 1, 4, '0', STR_PAD_LEFT
            );

            $totalCost = 0;
            $lines = [];

            foreach ($data['items'] as $line) {
                $ingredient = Product::where('id', $line['ingredient_id'])
                    ->where('product_type', Product::INGREDIENT_TYPE)
                    ->firstOrFail();

                $qty       = (float) $line['quantity'];
                $unitPrice = (float) ($line['unit_price'] ?? $ingredient->purchase_price ?? 0);
                $lineTotal = round($qty * $unitPrice, 2);
                $totalCost += $lineTotal;

                $lines[] = [
                    'ingredient' => $ingredient,
                    'qty'        => $qty,
                    'unit_price' => $unitPrice,
                    'total'      => $lineTotal,
                ];
            }

            $purchase = IngredientPurchase::create([
                'branch_id'      => $user->branch_id,
                'user_id'        => $user->id,
                'reference_number' => $ref,
                'supplier_name'  => $data['supplier_name'] ?? null,
                'invoice_number' => $data['invoice_number'] ?? null,
                'notes'          => $data['notes'] ?? null,
                'total_cost'     => $totalCost,
                'purchased_at'   => $data['purchased_at'] ?? now(),
            ]);

            foreach ($lines as $line) {
                IngredientPurchaseItem::create([
                    'purchase_id'   => $purchase->id,
                    'ingredient_id' => $line['ingredient']->id,
                    'quantity'      => $line['qty'],
                    'unit_price'    => $line['unit_price'],
                    'total'         => $line['total'],
                ]);

                // Update stock and purchase_price
                $line['ingredient']->increment('stock_quantity', $line['qty']);
                if ($line['unit_price'] > 0) {
                    $line['ingredient']->update(['purchase_price' => $line['unit_price']]);
                }

                StockLedger::record(
                    $line['ingredient'], 'IN', $line['qty'],
                    $user->id, $user->branch_id,
                    'PURCHASE', $purchase->id,
                    "Purchase {$ref}" . ($data['supplier_name'] ? " from {$data['supplier_name']}" : '')
                );
            }

            AuditLog::record('ingredient_purchase', "Ingredient purchase {$ref} created, total LKR {$totalCost}", $purchase);

            return $purchase->load('items.ingredient');
        });

        return response()->json($purchase, 201);
    }

    public function show(Request $request, IngredientPurchase $ingredientPurchase)
    {
        $user = $request->user();
        $this->authorizeAccess($user);
        if (!$user->isAdmin() && $user->branch_id !== $ingredientPurchase->branch_id) abort(403);

        return response()->json($ingredientPurchase->load('items.ingredient', 'user'));
    }

    private function authorizeAccess($user): void
    {
        if (!$user->isAdmin() && !in_array($user->role, ['manager', 'store_keeper'], true)) {
            abort(403, 'Not allowed.');
        }
    }
}
