<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DamageReport;
use App\Models\Product;
use App\Support\AccountingService;
use App\Support\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IngredientWastageController extends Controller
{
    public const TYPES = ['damage', 'wastage'];

    public function index(Request $request)
    {
        $user = $request->user();
        $this->authorizeAccess($user);

        $query = DamageReport::with(['product:id,name,unit_type', 'user:id,name'])
            ->whereHas('product', fn($q) => $q->where('product_type', Product::INGREDIENT_TYPE))
            ->when(!$user->isAdmin(), fn($q) => $q->where('branch_id', $user->branch_id))
            ->when($request->filled('type'), fn($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->input('search');
                $q->where(function ($inner) use ($s) {
                    $inner->where('reference_number', 'like', "%{$s}%")
                        ->orWhere('reason', 'like', "%{$s}%")
                        ->orWhereHas('product', fn($p) => $p->where('name', 'like', "%{$s}%"));
                });
            })
            ->latest('occurred_at');

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $this->authorizeAccess($user);

        $data = $request->validate([
            'type'        => 'required|in:' . implode(',', self::TYPES),
            'ingredient_id' => 'required|integer|exists:products,id',
            'quantity'    => 'required|numeric|min:0.001',
            'reason'      => 'required|string|max:120',
            'staff_name'  => 'nullable|string|max:120',
            'notes'       => 'nullable|string|max:500',
            'occurred_at' => 'nullable|date',
        ]);

        $report = DB::transaction(function () use ($data, $user) {
            $ingredient = Product::where('id', $data['ingredient_id'])
                ->where('product_type', Product::INGREDIENT_TYPE)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$user->isAdmin() && $ingredient->branch_id !== $user->branch_id) {
                abort(403, 'Forbidden for this branch.');
            }

            $qty = (float) $data['quantity'];
            if ((float) $ingredient->stock_quantity < $qty) {
                abort(422, "Insufficient stock. Only {$ingredient->stock_quantity} {$ingredient->unit_type} available.");
            }

            $ingredient->decrement('stock_quantity', $qty);
            $ingredient->refresh();

            $prefix = 'KWS-' . now()->format('Ymd') . '-';
            $max = DamageReport::where('reference_number', 'like', $prefix . '%')
                ->max(DB::raw("CAST(SUBSTRING_INDEX(reference_number, '-', -1) AS UNSIGNED)")) ?? 0;

            $report = DamageReport::create([
                'branch_id'        => $user->branch_id,
                'reference_number' => $prefix . str_pad((int) $max + 1, 4, '0', STR_PAD_LEFT),
                'type'             => $data['type'],
                'product_id'       => $ingredient->id,
                'quantity'         => $qty,
                'reason'           => $data['reason'],
                'staff_name'       => $data['staff_name'] ?? null,
                'notes'            => $data['notes'] ?? null,
                'estimated_loss'   => round($qty * (float) $ingredient->purchase_price, 2),
                'status'           => 'written_off',
                'user_id'          => $user->id,
                'occurred_at'      => $data['occurred_at'] ?? now(),
            ]);

            StockLedger::record(
                $ingredient, 'DAMAGE', $qty, $user->id, $user->branch_id,
                'DAMAGE', $report->id,
                ucfirst($data['type']) . ': ' . $data['reason'],
                ['type' => $data['type'], 'reason' => $data['reason']]
            );

            AccountingService::postDamage($report);

            AuditLog::record(
                'ingredient_' . $data['type'],
                "{$ingredient->name} {$data['type']} {$qty} {$ingredient->unit_type} ({$data['reason']})",
                $report
            );

            return $report;
        });

        return response()->json($report->load('product:id,name,unit_type', 'user:id,name'), 201);
    }

    private function authorizeAccess($user): void
    {
        if (!$user->isAdmin() && !in_array($user->role, ['manager', 'store_keeper'], true)) {
            abort(403, 'Not allowed.');
        }
    }
}
