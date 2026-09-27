<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerOrder\StoreCustomerOrderRequest;
use App\Http\Requests\CustomerOrder\UpdateCustomerOrderRequest;
use App\Http\Requests\CustomerOrder\UpdateCustomerOrderStatusRequest;
use App\Models\AppSetting;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\CustomerOrderItem;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Part;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseVoucher;
use App\Models\PurchaseVoucherItem;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Models\WorkOrderReport;
use App\Models\WorkOrderReportProduction;
use App\Support\NotificationDispatcher;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CustomerOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $statusFilter = $request->integer('status');
        $deliveryFrom = $request->string('delivery_from')->toString();
        $deliveryTo = $request->string('delivery_to')->toString();

        $query = CustomerOrder::query()
            ->with(['customer', 'items.part'])
            ->where('status', '!=', CustomerOrder::STATUS_QUOTATION)
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($inner) use ($search): void {
                    $inner->where('co_number', 'like', "%{$search}%")
                        ->orWhere('po_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($customerQuery) use ($search): void {
                            $customerQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('items.part', function ($partQuery) use ($search): void {
                            $partQuery->where('part_number', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($statusFilter > 0, function ($builder) use ($statusFilter): void {
                $builder->where('status', $statusFilter);
            })
            ->when($deliveryFrom !== '', function ($builder) use ($deliveryFrom): void {
                $builder->whereDate('delivery_date', '>=', $deliveryFrom);
            })
            ->when($deliveryTo !== '', function ($builder) use ($deliveryTo): void {
                $builder->whereDate('delivery_date', '<=', $deliveryTo);
            });

        $orders = (clone $query)
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $invoiceByOrderId = Invoice::query()
            ->whereIn('customer_order_id', collect($orders->items())->pluck('id')->all())
            ->get(['id', 'customer_order_id', 'invoice_number'])
            ->keyBy('customer_order_id');

        $planningOrders = (clone $query)
            ->whereNotNull('delivery_date')
            ->where('status', '!=', CustomerOrder::STATUS_HISTORICAL)
            ->with('items')
            ->orderBy('delivery_date')
            ->get(['id', 'delivery_date', 'status']);

        // Stock levels move after an order is placed (other orders, purchases, etc.), so
        // `needs_mo_suggestion` stored on the order is only a snapshot from the last save.
        // Recompute availability live from current stock instead of trusting that snapshot.
        $partIds = collect($orders->items())
            ->flatMap(fn (CustomerOrder $order): Collection => $order->items->pluck('part_id'))
            ->merge($planningOrders->flatMap(fn (CustomerOrder $order): Collection => $order->items->pluck('part_id')))
            ->unique()
            ->values();

        $stockByPartId = Part::query()
            ->whereIn('id', $partIds)
            ->withSum('stocks as total_stock', 'quantity')
            ->get(['id'])
            ->keyBy('id')
            ->map(fn (Part $part): int => (int) ($part->total_stock ?? 0));

        $resolveAvailability = function (CustomerOrder $order) use ($stockByPartId): array {
            $allocatedByPart = [];
            $needsMo = false;
            $itemAvailability = [];

            foreach ($order->items->sortBy('id') as $item) {
                $stockOnHand = (float) ($stockByPartId->get($item->part_id) ?? 0);
                $alreadyAllocated = (float) ($allocatedByPart[$item->part_id] ?? 0.0);
                $remainingStock = max(0.0, $stockOnHand - $alreadyAllocated);
                $requiresMo = $remainingStock < (float) $item->quantity;

                $allocatedByPart[$item->part_id] = $alreadyAllocated + (float) $item->quantity;
                $needsMo = $needsMo || $requiresMo;

                $itemAvailability[$item->id] = [
                    'stock_on_hand' => (int) $remainingStock,
                    'requires_mo' => $requiresMo,
                ];
            }

            return ['needs_mo' => $needsMo, 'items' => $itemAvailability];
        };

        $orderAvailability = collect($orders->items())
            ->keyBy('id')
            ->map($resolveAvailability);

        $planningAvailability = $planningOrders
            ->keyBy('id')
            ->map($resolveAvailability);

        $planningRows = $planningOrders
            ->groupBy(fn (CustomerOrder $order): string => (string) $order->delivery_date?->format('Y-m-d'))
            ->map(function ($group, $date) use ($planningAvailability): array {
                $delayed = $group->filter(fn (CustomerOrder $order): bool =>
                    $order->delivery_date !== null
                    && $order->delivery_date->isPast()
                    && $order->status !== CustomerOrder::STATUS_DELIVERED
                )->count();

                $needsMoCount = $group
                    ->filter(fn (CustomerOrder $order): bool => $planningAvailability->get($order->id)['needs_mo'] ?? false)
                    ->count();

                return [
                    'delivery_date' => $date,
                    'orders_count' => $group->count(),
                    'needs_mo_count' => $needsMoCount,
                    'delayed_count' => $delayed,
                ];
            })
            ->values();

        return Inertia::render('sales/customer-orders/Index', [
            'orders' => collect($orders->items())->map(fn (CustomerOrder $order): array => [
                'id' => $order->id,
                'co_number' => $order->co_number,
                'quotation_number' => $order->quotation_number,
                'status' => $order->status,
                'order_date' => $order->order_date?->format('Y-m-d'),
                'delivery_date' => $order->delivery_date?->format('Y-m-d'),
                'po_number' => $order->po_number,
                'po_date' => $order->po_date?->format('Y-m-d'),
                'project_code' => $order->project_code,
                'delivery_type' => $order->delivery_type,
                'currency_code' => $order->currency_code,
                'subtotal' => (string) $order->subtotal,
                'needs_mo_suggestion' => $orderAvailability->get($order->id)['needs_mo'] ?? $order->needs_mo_suggestion,
                'customer' => [
                    'id' => $order->customer?->id,
                    'name' => $order->customer?->name,
                ],
                'invoice' => [
                    'id' => $invoiceByOrderId->get($order->id)?->id,
                    'invoice_number' => $invoiceByOrderId->get($order->id)?->invoice_number,
                ],
                'items' => $order->items->map(fn (CustomerOrderItem $item): array => [
                    'id' => $item->id,
                    'part_number' => $item->part?->part_number,
                    'part_name' => $item->part?->name,
                    'quantity' => (string) $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => (string) $item->unit_price,
                    'line_total' => (string) $item->line_total,
                    'stock_on_hand' => $orderAvailability->get($order->id)['items'][$item->id]['stock_on_hand'] ?? (int) $item->stock_on_hand,
                    'requires_mo' => $orderAvailability->get($order->id)['items'][$item->id]['requires_mo'] ?? $item->requires_mo,
                    'remarks' => $item->remarks,
                ])->values(),
            ])->values(),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter > 0 ? (string) $statusFilter : '',
                'delivery_from' => $deliveryFrom,
                'delivery_to' => $deliveryTo,
            ],
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
                'prev_page_url' => $orders->previousPageUrl(),
                'next_page_url' => $orders->nextPageUrl(),
            ],
            'planning' => $planningRows,
            'statusLabels' => CustomerOrder::statusLabels(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('sales/customer-orders/Create', [
            'nextCoNumber' => CustomerOrder::generateNumber(),
            'nextProjectCode' => CustomerOrder::generateProjectCode(),
            'defaultCurrency' => (string) AppSetting::get('default_currency_code', 'IDR'),
            'paymentTermsOptions' => collect(json_decode((string) AppSetting::get('payment_terms_options', '[]'), true))
                ->filter(fn ($term): bool => is_string($term) && trim($term) !== '')
                ->map(fn ($term): string => trim((string) $term))
                ->unique(fn (string $term): string => mb_strtolower($term))
                ->values(),
            'currencies' => Currency::query()
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'name'])
                ->map(fn (Currency $currency): array => [
                    'code' => $currency->code,
                    'name' => $currency->name,
                ])
                ->values(),
            'customers' => Customer::query()
                ->orderBy('name')
                ->get(['id', 'name', 'shipping_address', 'payment_terms', 'currency_code'])
                ->map(fn (Customer $customer): array => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'shipping_address' => $customer->shipping_address,
                    'payment_terms' => $customer->payment_terms,
                    'currency_code' => $customer->currency_code,
                ]),
            'parts' => Part::query()
                ->withSum('stocks as total_stock', 'quantity')
                ->orderBy('part_number')
                ->get(['id', 'part_number', 'name', 'category', 'selling_price'])
                ->map(fn (Part $part): array => [
                    'id' => $part->id,
                    'part_number' => $part->part_number,
                    'name' => $part->name,
                    'category' => $part->category,
                    'selling_price' => (float) $part->selling_price,
                    'stock_on_hand' => (int) ($part->total_stock ?? 0),
                ]),
        ]);
    }

    public function edit(CustomerOrder $customerOrder): Response|RedirectResponse
    {
        if ($customerOrder->status !== CustomerOrder::STATUS_REGISTERED) {
            return to_route('sales.customer-orders.index')
                ->with('error', 'Order hanya bisa diedit selama status masih Registered.');
        }

        $customerOrder->loadMissing(['items.part']);

        return Inertia::render('sales/customer-orders/Edit', [
            'order' => [
                'id' => $customerOrder->id,
                'co_number' => $customerOrder->co_number,
                'customer_id' => $customerOrder->customer_id,
                'order_date' => $customerOrder->order_date?->format('Y-m-d'),
                'delivery_date' => $customerOrder->delivery_date?->format('Y-m-d'),
                'shipping_address' => $customerOrder->shipping_address,
                'payment_terms' => $customerOrder->payment_terms,
                'project_code' => $customerOrder->project_code,
                'delivery_type' => $customerOrder->delivery_type,
                'po_number' => $customerOrder->po_number,
                'po_date' => $customerOrder->po_date?->format('Y-m-d'),
                'currency_code' => $customerOrder->currency_code,
                'notes' => $customerOrder->notes,
                'lines' => $customerOrder->items->map(fn (CustomerOrderItem $item): array => [
                    'part_id' => $item->part_id,
                    'quantity' => (string) $item->quantity,
                    'unit' => $item->unit,
                    'unit_price' => (string) $item->unit_price,
                    'remarks' => $item->remarks,
                ])->values(),
            ],
            'defaultCurrency' => (string) AppSetting::get('default_currency_code', 'IDR'),
            'paymentTermsOptions' => collect(json_decode((string) AppSetting::get('payment_terms_options', '[]'), true))
                ->filter(fn ($term): bool => is_string($term) && trim($term) !== '')
                ->map(fn ($term): string => trim((string) $term))
                ->unique(fn (string $term): string => mb_strtolower($term))
                ->values(),
            'currencies' => Currency::query()
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'name'])
                ->map(fn (Currency $currency): array => [
                    'code' => $currency->code,
                    'name' => $currency->name,
                ])
                ->values(),
            'customers' => Customer::query()
                ->orderBy('name')
                ->get(['id', 'name', 'shipping_address', 'payment_terms', 'currency_code'])
                ->map(fn (Customer $customer): array => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'shipping_address' => $customer->shipping_address,
                    'payment_terms' => $customer->payment_terms,
                    'currency_code' => $customer->currency_code,
                ]),
            'parts' => Part::query()
                ->withSum('stocks as total_stock', 'quantity')
                ->orderBy('part_number')
                ->get(['id', 'part_number', 'name', 'category', 'selling_price'])
                ->map(fn (Part $part): array => [
                    'id' => $part->id,
                    'part_number' => $part->part_number,
                    'name' => $part->name,
                    'category' => $part->category,
                    'selling_price' => (float) $part->selling_price,
                    'stock_on_hand' => (int) ($part->total_stock ?? 0),
                ]),
        ]);
    }

    public function store(StoreCustomerOrderRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated): void {
            $partIds = collect($validated['lines'])->pluck('part_id')->all();

            $parts = Part::query()
                ->whereIn('id', $partIds)
                ->withSum('stocks as total_stock', 'quantity')
                ->get(['id', 'selling_price'])
                ->keyBy('id');

            $order = CustomerOrder::query()->create([
                'co_number' => CustomerOrder::generateNumber(),
                'customer_id' => $validated['customer_id'],
                'status' => CustomerOrder::STATUS_REGISTERED,
                'order_date' => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'] ?? null,
                'shipping_address' => $validated['shipping_address'] ?? null,
                'payment_terms' => $validated['payment_terms'] ?? null,
                'project_code' => CustomerOrder::generateProjectCode(),
                'delivery_type' => $validated['delivery_type'] ?? null,
                'po_number' => $validated['po_number'] ?? null,
                'po_date' => $validated['po_date'] ?? null,
                'currency_code' => strtoupper((string) ($validated['currency_code'] ?? AppSetting::get('default_currency_code', 'IDR'))),
                'subtotal' => 0,
                'needs_mo_suggestion' => false,
                'notes' => $validated['notes'] ?? null,
            ]);

            $subtotal = 0.0;
            $needMo = false;
            $allocatedByPart = [];

            foreach ($validated['lines'] as $line) {
                $part = $parts->get($line['part_id']);

                if (! $part instanceof Part) {
                    continue;
                }

                $quantity = (float) $line['quantity'];
                $unitPrice = (float) $line['unit_price'];
                $lineTotal = $quantity * $unitPrice;

                $stockOnHand = (int) ($part->total_stock ?? 0);
                $alreadyAllocated = (float) ($allocatedByPart[$part->id] ?? 0.0);
                $remainingStock = max(0.0, (float) $stockOnHand - $alreadyAllocated);
                $requiresMo = $remainingStock < $quantity;

                $allocatedByPart[$part->id] = $alreadyAllocated + $quantity;
                $subtotal += $lineTotal;
                $needMo = $needMo || $requiresMo;

                CustomerOrderItem::query()->create([
                    'customer_order_id' => $order->id,
                    'part_id' => $part->id,
                    'quantity' => $quantity,
                    'unit' => strtoupper((string) ($line['unit'] ?? 'PCS')),
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'remarks' => $line['remarks'] ?? null,
                    'stock_on_hand' => (int) $remainingStock,
                    'requires_mo' => $requiresMo,
                ]);
            }

            $order->update([
                'subtotal' => $subtotal,
                'needs_mo_suggestion' => $needMo,
            ]);
        });

        return redirect('/sales/customer-orders');
    }

    public function update(UpdateCustomerOrderRequest $request, CustomerOrder $customerOrder): RedirectResponse
    {
        if ($customerOrder->status !== CustomerOrder::STATUS_REGISTERED) {
            return redirect('/sales/customer-orders')
                ->with('error', 'Order hanya bisa diedit selama status masih Registered.');
        }

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $customerOrder): void {
            $partIds = collect($validated['lines'])->pluck('part_id')->all();

            $parts = Part::query()
                ->whereIn('id', $partIds)
                ->withSum('stocks as total_stock', 'quantity')
                ->get(['id', 'selling_price'])
                ->keyBy('id');

            $customerOrder->update([
                'customer_id' => $validated['customer_id'],
                'order_date' => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'] ?? null,
                'shipping_address' => $validated['shipping_address'] ?? null,
                'payment_terms' => $validated['payment_terms'] ?? null,
                'delivery_type' => $validated['delivery_type'] ?? null,
                'po_number' => $validated['po_number'] ?? null,
                'po_date' => $validated['po_date'] ?? null,
                'currency_code' => strtoupper((string) ($validated['currency_code'] ?? AppSetting::get('default_currency_code', 'IDR'))),
                'notes' => $validated['notes'] ?? null,
            ]);

            $customerOrder->items()->delete();

            $subtotal = 0.0;
            $needMo = false;
            $allocatedByPart = [];

            foreach ($validated['lines'] as $line) {
                $part = $parts->get($line['part_id']);

                if (! $part instanceof Part) {
                    continue;
                }

                $quantity = (float) $line['quantity'];
                $unitPrice = (float) $line['unit_price'];
                $lineTotal = $quantity * $unitPrice;

                $stockOnHand = (int) ($part->total_stock ?? 0);
                $alreadyAllocated = (float) ($allocatedByPart[$part->id] ?? 0.0);
                $remainingStock = max(0.0, (float) $stockOnHand - $alreadyAllocated);
                $requiresMo = $remainingStock < $quantity;

                $allocatedByPart[$part->id] = $alreadyAllocated + $quantity;
                $subtotal += $lineTotal;
                $needMo = $needMo || $requiresMo;

                CustomerOrderItem::query()->create([
                    'customer_order_id' => $customerOrder->id,
                    'part_id' => $part->id,
                    'quantity' => $quantity,
                    'unit' => strtoupper((string) ($line['unit'] ?? 'PCS')),
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'remarks' => $line['remarks'] ?? null,
                    'stock_on_hand' => (int) $remainingStock,
                    'requires_mo' => $requiresMo,
                ]);
            }

            $customerOrder->update([
                'subtotal' => $subtotal,
                'needs_mo_suggestion' => $needMo,
            ]);
        });

        return redirect('/sales/customer-orders')->with('success', 'Customer order berhasil diperbarui.');
    }

    public function destroy(CustomerOrder $customerOrder): RedirectResponse
    {
        if ($customerOrder->status !== CustomerOrder::STATUS_REGISTERED) {
            return redirect('/sales/customer-orders')
                ->with('error', 'Order hanya bisa dihapus selama status masih Registered.');
        }

        $blockedReason = $this->blockedByLinkedPurchaseVoucher($customerOrder);

        if ($blockedReason !== null) {
            return redirect('/sales/customer-orders')->with('error', $blockedReason);
        }

        DB::transaction(function () use ($customerOrder): void {
            PurchaseVoucher::query()
                ->where('customer_order_id', $customerOrder->id)
                ->get()
                ->each(fn (PurchaseVoucher $voucher) => $voucher->delete());

            $customerOrder->delete();
        });

        return redirect('/sales/customer-orders')->with('success', 'Customer order berhasil dihapus beserta Purchase Voucher terkait.');
    }

    /**
     * Null if every Purchase Voucher this CO auto-generated at confirm-time is
     * still safely removable (Draft/Rejected/Cancelled, not yet converted into a
     * real PO); otherwise an error message naming the voucher that has progressed
     * too far to auto-delete - deleting the CO out from under an approved/converted
     * voucher would leave a live purchasing commitment with no originating order.
     */
    private function blockedByLinkedPurchaseVoucher(CustomerOrder $customerOrder): ?string
    {
        $vouchers = PurchaseVoucher::query()
            ->where('customer_order_id', $customerOrder->id)
            ->with('items:id,purchase_voucher_id')
            ->get(['id', 'pv_number', 'status']);

        foreach ($vouchers as $voucher) {
            $isSafeStatus = in_array($voucher->status, [
                PurchaseVoucher::STATUS_DRAFT,
                PurchaseVoucher::STATUS_REJECTED,
                PurchaseVoucher::STATUS_CANCELLED,
            ], true);

            $hasLinkedPoItems = PurchaseOrderItem::query()
                ->whereIn('purchase_voucher_item_id', $voucher->items->pluck('id'))
                ->exists();

            if (! $isSafeStatus || $hasLinkedPoItems) {
                $statusLabel = PurchaseVoucher::statusLabels()[$voucher->status] ?? (string) $voucher->status;

                return "Purchase Voucher {$voucher->pv_number} sudah berstatus {$statusLabel} dan tidak bisa ikut terhapus otomatis. Selesaikan atau batalkan voucher tersebut dulu.";
            }
        }

        return null;
    }

    public function confirm(CustomerOrder $customerOrder): RedirectResponse
    {
        if ($customerOrder->status !== CustomerOrder::STATUS_REGISTERED) {
            return redirect('/sales/customer-orders')->with('error', 'Order hanya bisa dikonfirmasi dari status Registered.');
        }

        $customerOrder->loadMissing('items.part');

        $orderedPartIds = $customerOrder->items
            ->pluck('part_id')
            ->filter()
            ->unique()
            ->values();

        $activeBomsByPartId = Bom::query()
            ->where('is_active', true)
            ->whereIn('part_id', $orderedPartIds)
            ->get(['id', 'part_id'])
            ->keyBy('part_id');

        $missingBomParts = $customerOrder->items
            ->map(fn (CustomerOrderItem $item): ?Part => $item->part)
            ->filter(fn (?Part $part): bool => $part instanceof Part && ! $activeBomsByPartId->has($part->id))
            ->unique('id')
            ->values();

        if ($missingBomParts->isNotEmpty()) {
            $firstMissingPart = $missingBomParts->first();
            $missingPartList = $missingBomParts
                ->map(fn (Part $part): string => trim(($part->part_number ?? '-') . ' - ' . ($part->name ?? '-')))
                ->implode(', ');

            return to_route('bom.create', ['part_id' => $firstMissingPart?->id])
                ->with('error', 'CO tidak bisa di-confirm. Part berikut belum memiliki BOM aktif: '.$missingPartList);
        }

        $pv = null;
        $createdWorkOrders = [];

        DB::transaction(function () use ($customerOrder, $activeBomsByPartId, &$pv, &$createdWorkOrders): void {
            $customerOrder->update([
                'status' => CustomerOrder::STATUS_CONFIRMED,
            ]);

            $itemsGroupedByPart = $customerOrder->items->groupBy('part_id');

            foreach ($itemsGroupedByPart as $partId => $items) {
                $partIdInt = (int) $partId;

                if ($partIdInt <= 0) {
                    continue;
                }

                $bom = $activeBomsByPartId->get($partIdInt);

                if (! $bom instanceof Bom) {
                    continue;
                }

                $quantity = (float) $items->sum(fn (CustomerOrderItem $item): float => (float) $item->quantity);
                $autoGeneratedNote = sprintf('Auto generated from %s for part #%d', $customerOrder->co_number, $partIdInt);

                $alreadyExists = WorkOrder::query()
                    ->where('notes', $autoGeneratedNote)
                    ->exists();

                if ($alreadyExists) {
                    continue;
                }

                $workOrder = WorkOrder::query()->create([
                    'wo_number' => WorkOrder::generateNumber(),
                    'project_code' => $customerOrder->project_code,
                    'bom_id' => $bom->id,
                    'quantity' => $quantity,
                    'status' => 'draft',
                    'scheduled_date' => $customerOrder->delivery_date,
                    'notes' => $autoGeneratedNote,
                ]);

                $createdWorkOrders[] = $workOrder;

                WorkOrderLog::query()->create([
                    'work_order_id' => $workOrder->id,
                    'user_id' => request()->user()?->id,
                    'log_type' => 'created',
                    'title' => 'Manufacture order auto-created',
                    'description' => 'Manufacture order dibuat otomatis saat konfirmasi customer order '.$customerOrder->co_number.'.',
                    'metadata' => [
                        'source' => 'customer_order_confirm',
                        'customer_order_id' => $customerOrder->id,
                        'customer_order_number' => $customerOrder->co_number,
                        'status' => $workOrder->status,
                        'quantity' => (string) $workOrder->quantity,
                    ],
                ]);
            }

            // Auto-create a Purchase Voucher for the raw materials needed to produce the
            // items that are short on stock. The main (finished) part is manufactured -
            // it never belongs on a Purchase Voucher itself. Instead, explode each short
            // part's BOM down to its purchase-type components (parts with no active BOM
            // of their own); manufactured sub-assemblies are descended into rather than
            // purchased directly, since making them is a Work Order's job, not a PV's.
            $deficitByPart = [];

            foreach ($customerOrder->items as $item) {
                $deficit = max(0.0, (float) $item->quantity - (int) $item->stock_on_hand);

                if ($deficit <= 0.0 || (int) $item->part_id <= 0) {
                    continue;
                }

                $deficitByPart[$item->part_id] = ($deficitByPart[$item->part_id] ?? 0.0) + $deficit;
            }

            $materialRequirements = [];

            foreach ($deficitByPart as $partId => $deficitQuantity) {
                $bom = $activeBomsByPartId->get((int) $partId);

                if (! $bom instanceof Bom) {
                    continue;
                }

                $bom->loadMissing('items.componentPart.defaultUom', 'items.uom');

                $this->collectPurchasableMaterialRequirements(
                    $bom->items,
                    $deficitQuantity,
                    $materialRequirements,
                    [(int) $partId],
                );
            }

            if (! empty($materialRequirements)) {
                $stockByPart = Stock::query()
                    ->selectRaw('part_id, SUM(quantity) as total_stock')
                    ->whereIn('part_id', array_keys($materialRequirements))
                    ->groupBy('part_id')
                    ->pluck('total_stock', 'part_id');

                $purchaseLines = collect($materialRequirements)
                    ->map(function (array $requirement) use ($stockByPart): array {
                        $stockOnHand = (int) ($stockByPart[$requirement['part_id']] ?? 0);
                        $requirement['stock_on_hand'] = $stockOnHand;
                        $requirement['quantity'] = max(0.0, $requirement['quantity'] - $stockOnHand);

                        return $requirement;
                    })
                    ->filter(fn (array $requirement): bool => $requirement['quantity'] > 0.0)
                    ->values();

                if ($purchaseLines->isNotEmpty()) {
                    $alreadyExists = PurchaseVoucher::query()
                        ->where('customer_order_id', $customerOrder->id)
                        ->exists();

                    if (! $alreadyExists) {
                        $pv = PurchaseVoucher::query()->create([
                            'pv_number' => PurchaseVoucher::generateNumber(),
                            'project_code' => $customerOrder->project_code,
                            'status' => PurchaseVoucher::STATUS_DRAFT,
                            'source' => PurchaseVoucher::SOURCE_CO_CONFIRMATION,
                            'customer_order_id' => $customerOrder->id,
                            'created_by' => request()->user()?->id,
                            'notes' => 'Auto-generated from CO '.$customerOrder->co_number,
                        ]);

                        foreach ($purchaseLines as $line) {
                            PurchaseVoucherItem::query()->create([
                                'purchase_voucher_id' => $pv->id,
                                'part_id' => $line['part_id'],
                                'quantity' => $line['quantity'],
                                'unit' => $line['unit'],
                                'stock_on_hand' => $line['stock_on_hand'],
                                'remarks' => 'Material for CO '.$customerOrder->co_number,
                            ]);
                        }
                    }
                }
            }
        });

        $message = 'Customer order berhasil di-confirm dan manufacture order otomatis dibuat.';
        if (isset($pv)) {
            $message .= ' Purchase Voucher otomatis dibuat untuk material yang kurang untuk produksi.';
        }

        foreach ($createdWorkOrders as $workOrder) {
            NotificationDispatcher::notifyModule(
                User::PERMISSION_MODULE_MANUFACTURING_WORK_ORDERS,
                'wo_generated',
                'Manufacture Order Otomatis Dibuat',
                "MO {$workOrder->wo_number} otomatis dibuat dari CO {$customerOrder->co_number}.",
                route('work-orders.show', $workOrder),
                request()->user()?->id,
            );
        }

        if ($pv) {
            NotificationDispatcher::notifyModule(
                User::PERMISSION_MODULE_PURCHASE_VOUCHERS,
                'pv_generated',
                'Purchase Voucher Otomatis Dibuat',
                "PV {$pv->pv_number} otomatis dibuat dari CO {$customerOrder->co_number} untuk material yang kurang.",
                route('purchase.voucher.show', $pv),
                request()->user()?->id,
            );
        }

        return redirect('/sales/customer-orders')->with('success', $message);
    }

    /**
     * Recursively explode a BOM to accumulate quantities of purchase-type components
     * (parts with no active BOM of their own) needed to produce $parentQuantity of the
     * parent part. A component that itself has an active BOM is a manufactured
     * sub-assembly, not a purchasable material - it is descended into instead of being
     * added to $requirements, since a Purchase Voucher must never carry a part that is
     * made rather than bought.
     *
     * @param  Collection<int, BomItem>  $bomItems
     * @param  array<int, array{part_id: int, quantity: float, unit: string}>  $requirements
     * @param  list<int>  $visited
     */
    private function collectPurchasableMaterialRequirements(
        Collection $bomItems,
        float $parentQuantity,
        array &$requirements,
        array $visited = [],
    ): void {
        foreach ($bomItems as $bomItem) {
            if ($bomItem->line_type !== 'part' || ! $bomItem->componentPart) {
                continue;
            }

            $part = $bomItem->componentPart;
            $requiredQuantity = $parentQuantity * (float) $bomItem->quantity;

            if ($requiredQuantity <= 0.0) {
                continue;
            }

            $subBom = in_array($part->id, $visited, true) ? null : $part->activeBom();

            if ($subBom instanceof Bom) {
                $subBom->loadMissing('items.componentPart.defaultUom', 'items.uom');

                $this->collectPurchasableMaterialRequirements(
                    $subBom->items,
                    $requiredQuantity,
                    $requirements,
                    [...$visited, $part->id],
                );

                continue;
            }

            if (! isset($requirements[$part->id])) {
                $requirements[$part->id] = [
                    'part_id' => $part->id,
                    'quantity' => 0.0,
                    'unit' => strtoupper((string) ($bomItem->uom?->code ?? $part->defaultUom?->code ?? 'PCS')),
                ];
            }

            $requirements[$part->id]['quantity'] += $requiredQuantity;
        }
    }

    public function updateStatus(UpdateCustomerOrderStatusRequest $request, CustomerOrder $customerOrder): RedirectResponse
    {
        $newStatus = (int) $request->validated()['status'];

        if ($customerOrder->status < CustomerOrder::STATUS_CONFIRMED && $newStatus >= CustomerOrder::STATUS_DELIVERED) {
            return redirect('/sales/customer-orders')->with('error', 'Order harus dikonfirmasi dulu sebelum masuk Delivered.');
        }

        if ($newStatus <= $customerOrder->status) {
            return redirect('/sales/customer-orders')->with('error', 'Perubahan status harus lebih maju dari status saat ini.');
        }

        $generatedInvoiceNumber = null;

        DB::transaction(function () use ($customerOrder, $newStatus, &$generatedInvoiceNumber): void {
            $customerOrder->update([
                'status' => $newStatus,
            ]);

            if ($newStatus !== CustomerOrder::STATUS_DELIVERED) {
                return;
            }

            $existingInvoice = Invoice::query()
                ->where('customer_order_id', $customerOrder->id)
                ->first();

            if ($existingInvoice instanceof Invoice) {
                return;
            }

            $customerOrder->loadMissing(['items.part']);

            $invoice = Invoice::query()->create([
                'invoice_number' => Invoice::generateNumber(),
                'customer_id' => $customerOrder->customer_id,
                'customer_order_id' => $customerOrder->id,
                'status' => Invoice::STATUS_DRAFT,
                'invoice_date' => $customerOrder->delivery_date ?? now()->toDateString(),
                'due_date' => $customerOrder->delivery_date,
                'currency_code' => strtoupper((string) ($customerOrder->currency_code ?: AppSetting::get('default_currency_code', 'IDR'))),
                'subtotal' => 0,
                'tax_amount' => 0,
                'total_amount' => 0,
                'notes' => 'Auto-generated from customer order ' . $customerOrder->co_number,
            ]);

            $subtotal = 0.0;

            foreach ($customerOrder->items as $item) {
                $lineTotal = (float) $item->line_total;
                $subtotal += $lineTotal;

                $description = trim((string) (
                    $item->part?->part_number && $item->part?->name
                        ? ($item->part->part_number . ' - ' . $item->part->name)
                        : ($item->part?->name ?? $item->part?->part_number ?? 'Item')
                ));

                InvoiceItem::query()->create([
                    'invoice_id' => $invoice->id,
                    'part_id' => $item->part_id,
                    'description' => $description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_total' => $lineTotal,
                ]);
            }

            $taxAmount = round($subtotal * (float) AppSetting::get('tax_rate', 0) / 100, 2);

            $invoice->update([
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total_amount' => $subtotal + $taxAmount,
            ]);

            $generatedInvoiceNumber = $invoice->invoice_number;
        });

        if ($generatedInvoiceNumber !== null) {
            return redirect('/sales/customer-orders')
                ->with('success', 'Status order berhasil diubah dan invoice otomatis dibuat: ' . $generatedInvoiceNumber . '.');
        }

        return redirect('/sales/customer-orders');
    }

    public function undoReport(CustomerOrder $customerOrder): RedirectResponse
    {
        if ($customerOrder->status === CustomerOrder::STATUS_REGISTERED) {
            return redirect('/sales/customer-orders')->with('error', 'Order masih di status Registered, tidak perlu undo.');
        }

        $blockedReason = $this->blockedByLinkedPurchaseVoucher($customerOrder);

        if ($blockedReason !== null) {
            return redirect('/sales/customer-orders')->with('error', $blockedReason);
        }

        $workOrders = $this->manufactureOrdersForCustomerOrder($customerOrder)->load('reports');

        $stockBlockedReason = $this->blockedByUnsafeWorkOrderRevert($workOrders);

        if ($stockBlockedReason !== null) {
            return redirect('/sales/customer-orders')->with('error', $stockBlockedReason);
        }

        $stockWasAdjusted = $workOrders->contains(fn (WorkOrder $workOrder) => $workOrder->reports->isNotEmpty());

        DB::transaction(function () use ($customerOrder, $workOrders): void {
            $invoiceIds = Invoice::query()
                ->where('customer_order_id', $customerOrder->id)
                ->pluck('id');

            if ($invoiceIds->isNotEmpty()) {
                InvoiceItem::query()
                    ->whereIn('invoice_id', $invoiceIds)
                    ->delete();

                Invoice::query()
                    ->whereIn('id', $invoiceIds)
                    ->delete();
            }

            PurchaseVoucher::query()
                ->where('customer_order_id', $customerOrder->id)
                ->get()
                ->each(fn (PurchaseVoucher $voucher) => $voucher->delete());

            foreach ($workOrders as $workOrder) {
                $this->revertWorkOrderReports($workOrder);
            }

            $customerOrder->update([
                'status' => CustomerOrder::STATUS_REGISTERED,
            ]);
        });

        $message = 'Status order berhasil di-undo ke Registered. Invoice dan Purchase Voucher terkait juga berhasil dihapus.';

        if ($stockWasAdjusted) {
            $message .= ' Production report pada manufacture order terkait juga di-undo dan stok disesuaikan kembali.';
        }

        return redirect('/sales/customer-orders')->with('success', $message);
    }

    /**
     * Manufacture orders auto-created for this CO at confirm-time - matched by the
     * note stamp `confirm()` writes, since work_orders has no customer_order_id column.
     *
     * @return Collection<int, WorkOrder>
     */
    private function manufactureOrdersForCustomerOrder(CustomerOrder $customerOrder): Collection
    {
        $notePrefix = addcslashes('Auto generated from '.$customerOrder->co_number.' for part #', '\\%_');

        return WorkOrder::query()
            ->where('notes', 'like', $notePrefix.'%')
            ->get();
    }

    /**
     * Null if reversing every report on these work orders would leave every touched
     * part/warehouse's stock at zero or above; otherwise an error naming the first part
     * whose stock has since moved (e.g. consumed elsewhere or shipped out) too far for
     * the reversal to apply safely.
     *
     * @param  Collection<int, WorkOrder>  $workOrders
     */
    private function blockedByUnsafeWorkOrderRevert(Collection $workOrders): ?string
    {
        $reportIds = $workOrders->flatMap(fn (WorkOrder $workOrder) => $workOrder->reports->pluck('id'));

        if ($reportIds->isEmpty()) {
            return null;
        }

        $netChanges = StockMovement::query()
            ->whereIn('work_order_report_id', $reportIds)
            ->selectRaw('part_id, warehouse_id, SUM(quantity_change) as total_change')
            ->groupBy('part_id', 'warehouse_id')
            ->get();

        foreach ($netChanges as $netChange) {
            $reversalDelta = -1 * (float) $netChange->total_change;

            if ($reversalDelta >= 0) {
                continue;
            }

            $currentQuantity = (float) (Stock::query()
                ->where('part_id', $netChange->part_id)
                ->where('warehouse_id', $netChange->warehouse_id)
                ->value('quantity') ?? 0);

            if ($currentQuantity + $reversalDelta < 0) {
                $part = Part::find($netChange->part_id);

                return sprintf(
                    'Stock %s sudah berubah sejak di-report (kemungkinan sudah dipakai/dikirim) sehingga tidak bisa di-undo secara aman.',
                    $part?->part_number ?? "#{$netChange->part_id}",
                );
            }
        }

        return null;
    }

    /**
     * Reverse every production report on a work order - restoring each report's stock
     * movements (consumed materials back in, produced goods back out), deleting the
     * report trail, and resetting the work order to the status it had before its first
     * report (normally 'draft').
     */
    private function revertWorkOrderReports(WorkOrder $workOrder): void
    {
        if ($workOrder->reports->isEmpty()) {
            return;
        }

        $reportIds = $workOrder->reports->pluck('id');

        $movements = StockMovement::query()
            ->whereIn('work_order_report_id', $reportIds)
            ->get();

        foreach ($movements as $movement) {
            Stock::query()
                ->firstOrCreate(
                    ['part_id' => $movement->part_id, 'warehouse_id' => $movement->warehouse_id],
                    ['quantity' => 0],
                )
                ->decrement('quantity', $movement->quantity_change);
        }

        $originalStatus = $workOrder->reports->sortBy('id')->first()->previous_status;

        StockMovement::query()->whereIn('work_order_report_id', $reportIds)->delete();
        WorkOrderReportProduction::query()->whereIn('work_order_report_id', $reportIds)->delete();
        WorkOrderReport::query()->whereIn('id', $reportIds)->delete();

        $workOrder->update(['status' => $originalStatus]);

        WorkOrderLog::create([
            'work_order_id' => $workOrder->id,
            'user_id' => request()->user()?->id,
            'log_type' => 'report_undone',
            'title' => 'Manufacture order report di-undo',
            'description' => 'Semua production report di-undo karena customer order terkait di-undo ke Registered. Stok dikembalikan seperti sebelum direport.',
            'metadata' => [
                'reverted_report_ids' => $reportIds->values()->all(),
                'status' => $originalStatus,
            ],
        ]);
    }

    public function deliveryOrder(CustomerOrder $customerOrder): \Symfony\Component\HttpFoundation\Response|RedirectResponse
    {
        if ($customerOrder->status < CustomerOrder::STATUS_DELIVERED) {
            return redirect('/sales/customer-orders')
                ->with('error', 'Delivery Order hanya tersedia jika status order sudah Delivered.');
        }

        $customerOrder->loadMissing(['customer', 'items.part']);

        $prefix = (string) AppSetting::get('do_prefix', 'DO');
        $yearMonth = $customerOrder->delivery_date?->format('Ym')
            ?? $customerOrder->order_date?->format('Ym')
            ?? now()->format('Ym');
        $seq = str_pad((string) $customerOrder->id, 5, '0', STR_PAD_LEFT);

        $documentNumber = sprintf('%s-%s-%s', strtoupper($prefix), $yearMonth, $seq);

        $pdf = Pdf::loadView('documents.delivery-order', [
            'order' => $customerOrder,
            'documentNumber' => $documentNumber,
            'logoDataUri' => $this->companyLogoDataUri(),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("Delivery-Order-{$documentNumber}.pdf");
    }

    /**
     * Inline the company logo as a base64 data URI so dompdf can render it
     * without needing remote/local file access enabled.
     */
    private function companyLogoDataUri(): ?string
    {
        $path = public_path('denki.png');

        if (! is_file($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode((string) file_get_contents($path));
    }
}
