<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkOrder\ReportWorkOrderRequest;
use App\Http\Requests\WorkOrder\StoreWorkOrderRequest;
use App\Http\Requests\WorkOrder\UpdateWorkOrderRequest;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Part;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Models\WorkOrderReport;
use App\Models\WorkOrderReportOperation;
use App\Models\WorkOrderReportProduction;
use App\Support\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkOrderController extends Controller
{
    public function leadTimeTimeline(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $statusFilter = $request->string('status')->toString();

        $workOrders = WorkOrder::query()
            ->with([
                'bom.part',
                'purchaseOrder',
                'logs' => fn ($query) => $query->with('user')->oldest(),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('wo_number', 'like', "%{$search}%")
                        ->orWhereHas('bom.part', function ($partQuery) use ($search): void {
                            $partQuery->where('part_number', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($statusFilter !== '', function ($query) use ($statusFilter): void {
                $query->where('status', $statusFilter);
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('work-orders/LeadTime', [
            'workOrders' => collect($workOrders->items())->map(function (WorkOrder $workOrder): array {
                $startAt = $workOrder->created_at;
                $lastLogAt = $workOrder->logs->last()?->created_at;

                $endAt = in_array($workOrder->status, ['completed', 'cancelled'], true)
                    ? ($lastLogAt ?? $workOrder->updated_at)
                    : now();

                $leadTimeHours = max(0, round($startAt->diffInMinutes($endAt) / 60, 2));

                $targetAt = $workOrder->scheduled_date?->copy()->endOfDay();
                $targetHours = $targetAt ? max(0, round($startAt->diffInMinutes($targetAt) / 60, 2)) : null;
                $leadTimePercentage = $targetHours && $targetHours > 0
                    ? round(($leadTimeHours / $targetHours) * 100, 1)
                    : null;

                return [
                    'id' => $workOrder->id,
                    'wo_number' => $workOrder->wo_number,
                    'status' => $workOrder->status,
                    'status_label' => WorkOrder::statusLabels()[$workOrder->status] ?? $workOrder->status,
                    'product' => [
                        'part_number' => $workOrder->bom->part->part_number,
                        'name' => $workOrder->bom->part->name,
                        'bom_name' => $workOrder->bom->name,
                    ],
                    'source_po' => $workOrder->purchaseOrder?->po_number,
                    'created_at' => $startAt->format('Y-m-d H:i'),
                    'ended_at' => $endAt->format('Y-m-d H:i'),
                    'lead_time_hours' => $leadTimeHours,
                    'target_hours' => $targetHours,
                    'lead_time_percentage' => $leadTimePercentage,
                    'timeline' => $workOrder->logs->map(function (WorkOrderLog $log) use ($startAt): array {
                        $hoursFromStart = max(0, round($startAt->diffInMinutes($log->created_at) / 60, 2));

                        return [
                            'id' => $log->id,
                            'log_type' => $log->log_type,
                            'title' => $log->title,
                            'description' => $log->description,
                            'user_name' => $log->user?->name,
                            'created_at' => $log->created_at->format('Y-m-d H:i'),
                            'hours_from_start' => $hoursFromStart,
                        ];
                    })->values(),
                ];
            })->values(),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
            'pagination' => [
                'current_page' => $workOrders->currentPage(),
                'last_page' => $workOrders->lastPage(),
                'per_page' => $workOrders->perPage(),
                'total' => $workOrders->total(),
                'from' => $workOrders->firstItem(),
                'to' => $workOrders->lastItem(),
                'prev_page_url' => $workOrders->previousPageUrl(),
                'next_page_url' => $workOrders->nextPageUrl(),
            ],
            'statusLabels' => WorkOrder::statusLabels(),
        ]);
    }

    /**
     * List work orders with search + pagination.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $statusFilter = $request->string('status')->toString();

        $workOrders = WorkOrder::query()
            ->with(['bom.part', 'purchaseOrder'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($inner) use ($search): void {
                    $inner->where('wo_number', 'like', "%{$search}%")
                          ->orWhereHas('bom.part', function ($p) use ($search): void {
                              $p->where('name', 'like', "%{$search}%")
                                ->orWhere('part_number', 'like', "%{$search}%");
                          });
                });
            })
            ->when($statusFilter !== '', function ($q) use ($statusFilter): void {
                $q->where('status', $statusFilter);
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('work-orders/Index', [
            'workOrders' => collect($workOrders->items())->map(fn (WorkOrder $wo): array => [
                'id'             => $wo->id,
                'wo_number'      => $wo->wo_number,
                'project_code'   => $wo->project_code,
                'status'         => $wo->status,
                'quantity'       => (string) $wo->quantity,
                'scheduled_date' => $wo->scheduled_date?->format('Y-m-d'),
                'notes'          => $wo->notes,
                'created_at'     => $wo->created_at->format('Y-m-d'),
                'purchase_order' => [
                    'id' => $wo->purchaseOrder?->id,
                    'po_number' => $wo->purchaseOrder?->po_number,
                ],
                'bom'            => [
                    'id'   => $wo->bom->id,
                    'name' => $wo->bom->name,
                    'part' => [
                        'id'          => $wo->bom->part->id,
                        'part_number' => $wo->bom->part->part_number,
                        'name'        => $wo->bom->part->name,
                    ],
                ],
            ])->values(),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
            'pagination' => [
                'current_page'  => $workOrders->currentPage(),
                'last_page'     => $workOrders->lastPage(),
                'per_page'      => $workOrders->perPage(),
                'total'         => $workOrders->total(),
                'from'          => $workOrders->firstItem(),
                'to'            => $workOrders->lastItem(),
                'prev_page_url' => $workOrders->previousPageUrl(),
                'next_page_url' => $workOrders->nextPageUrl(),
            ],
            'statusLabels' => WorkOrder::statusLabels(),
        ]);
    }

    /**
     * List work orders that can be reported.
     */
    public function reportIndex(Request $request): Response
    {
        $search = trim((string) $request->string('search'));
        $statusFilter = $request->string('status')->toString();

        $workOrders = WorkOrder::query()
            ->with('bom.part')
            ->withCount('reports')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('wo_number', 'like', "%{$search}%")
                        ->orWhereHas('bom.part', function ($partQuery) use ($search): void {
                            $partQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('part_number', 'like', "%{$search}%");
                        });
                });
            })
            ->when($statusFilter !== '', function ($query) use ($statusFilter): void {
                $query->where('status', $statusFilter);
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('work-orders/Report', [
            'workOrders' => collect($workOrders->items())->map(fn (WorkOrder $workOrder): array => [
                'id' => $workOrder->id,
                'wo_number' => $workOrder->wo_number,
                'status' => $workOrder->status,
                'quantity' => (string) $workOrder->quantity,
                'reports_count' => (int) $workOrder->reports_count,
                'bom' => [
                    'id' => $workOrder->bom->id,
                    'name' => $workOrder->bom->name,
                    'part' => [
                        'part_number' => $workOrder->bom->part->part_number,
                        'name' => $workOrder->bom->part->name,
                    ],
                ],
            ])->values(),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
            'pagination' => [
                'current_page' => $workOrders->currentPage(),
                'last_page' => $workOrders->lastPage(),
                'per_page' => $workOrders->perPage(),
                'total' => $workOrders->total(),
                'from' => $workOrders->firstItem(),
                'to' => $workOrders->lastItem(),
                'prev_page_url' => $workOrders->previousPageUrl(),
                'next_page_url' => $workOrders->nextPageUrl(),
            ],
            'statusLabels' => WorkOrder::statusLabels(),
        ]);
    }

    /**
     * Show create form.
     */
    public function create(): Response
    {
        return Inertia::render('work-orders/Create', [
            'boms'          => Bom::query()->where('is_active', true)->with('part')->get()->map(fn (Bom $bom): array => [
                'id'   => $bom->id,
                'name' => $bom->name,
                'part' => [
                    'id'                   => $bom->part->id,
                    'part_number'          => $bom->part->part_number,
                    'name'                 => $bom->part->name,
                    'default_warehouse_id' => $bom->part->default_warehouse_id,
                ],
            ]),
            'warehouses'    => Warehouse::query()->orderBy('code')->get(['id', 'code', 'name']),
            'nextWoNumber'  => WorkOrder::generateNumber(),
        ]);
    }

    /**
     * Store a new work order.
     */
    public function store(StoreWorkOrderRequest $request): RedirectResponse
    {
        $wo = WorkOrder::create([
            'wo_number'      => WorkOrder::generateNumber(),
            'bom_id'         => $request->validated()['bom_id'],
            'warehouse_id'   => $request->validated()['warehouse_id'] ?? null,
            'quantity'       => $request->validated()['quantity'],
            'status'         => 'draft',
            'scheduled_date' => $request->validated()['scheduled_date'] ?? null,
            'notes'          => $request->validated()['notes'] ?? null,
        ]);

        $this->logWorkOrder(
            $wo,
            'created',
            'Manufacture order created',
            'Manufacture order created from selected BOM.',
            [
                'status' => $wo->status,
                'quantity' => $wo->quantity,
            ],
            $request->user()?->id,
        );

        return to_route('work-orders.show', $wo->id);
    }

    /**
     * Show work order reporting page.
     */
    public function report(WorkOrder $workOrder): Response
    {
        $workOrder->load([
            'bom.part',
            'bom.items.componentPart.stocks.warehouse',
            'bom.items.operations.workCenter',
            'reports.reporter',
            'reportOperations.reporter',
        ]);

        $warehouses = Warehouse::query()->orderBy('code')->get(['id', 'code', 'name']);
        $completedOperations = $workOrder->reportOperations->keyBy('bom_item_id');

        // Each node's reports are independent of every other node's (a material's
        // consumption/operations don't feed into another material's numbers), so
        // any node with a report of its own can undo it - not just whichever
        // report happens to be the work order's single most recent one overall.
        // Root reports are the exception: they're cumulative against each other
        // (Good Quantity vs planned Qty), so undoLastReport() always targets the
        // *latest* root report specifically when undoing the root.
        $reportedBomItemIds = $workOrder->reports->pluck('bom_item_id');
        $hasRootReport = $reportedBomItemIds->contains(null, true);

        $componentTree = $this->buildComponentRequirements(
            $workOrder->bom->items,
            (float) $workOrder->quantity,
            [],
            $warehouses,
            $completedOperations,
            $reportedBomItemIds,
        );

        // The root of the hierarchy is the finished part this MO produces. It has
        // no operations of its own (only material lines do) - its "process" is
        // reporting Good/Reject Quantity once every descendant material's own
        // operations are done.
        $tree = [
            'bom_item_id' => null,
            'part_id' => $workOrder->bom->part_id,
            'part_number' => $workOrder->bom->part->part_number,
            'part_name' => $workOrder->bom->part->name,
            'is_root' => true,
            'is_sub_assembly' => false,
            'operations' => [],
            'status' => null,
            'can_undo' => $hasRootReport,
            'children' => $componentTree,
        ];

        return Inertia::render('work-orders/ReportForm', [
            'workOrder' => [
                'id' => $workOrder->id,
                'wo_number' => $workOrder->wo_number,
                'status' => $workOrder->status,
                'quantity' => (string) $workOrder->quantity,
                'scheduled_date' => $workOrder->scheduled_date?->format('Y-m-d'),
                'warehouse_id' => $workOrder->warehouse_id,
                'bom' => [
                    'id' => $workOrder->bom->id,
                    'name' => $workOrder->bom->name,
                    'part' => [
                        'part_number' => $workOrder->bom->part->part_number,
                        'name' => $workOrder->bom->part->name,
                        'default_warehouse_id' => $workOrder->bom->part->default_warehouse_id,
                    ],
                ],
            ],
            'tree' => $tree,
            'warehouses' => Warehouse::query()->orderBy('code')->get(['id', 'code', 'name']),
            'reportedGoodQuantity' => (string) $workOrder->reports->sum('good_quantity'),
            'recentReports' => $workOrder->reports->take(10)->map(fn (WorkOrderReport $report): array => [
                'id' => $report->id,
                'previous_status' => $report->previous_status,
                'new_status' => $report->new_status,
                'good_quantity' => (string) $report->good_quantity,
                'reject_quantity' => (string) $report->reject_quantity,
                'reject_reason' => $report->reject_reason,
                'notes' => $report->notes,
                'reported_by' => $report->reporter?->name,
                'created_at' => $report->created_at->format('Y-m-d H:i'),
            ])->values(),
            'statusLabels' => WorkOrder::statusLabels(),
            'rejectReasons' => WorkOrder::qcRejectReasons(),
        ]);
    }

    /**
     * Submit work order report and consume stock.
     */
    public function submitReport(ReportWorkOrderRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $validated = $request->validated();

        $workOrder->loadMissing('bom.items.componentPart', 'bom.items.workCenter');

        $shortfalls = $this->findStockDrivenShortfalls(
            $workOrder->bom->items,
            $validated['components'] ?? [],
            $request->user()?->id,
        );

        if ($shortfalls !== []) {
            $summary = collect($shortfalls)
                ->map(fn (array $s): string => "{$s['part']->part_number} (MO {$s['work_order']->wo_number})")
                ->implode(', ');

            throw ValidationException::withMessages([
                'components' => "Stock tidak cukup untuk: {$summary}. MO replenishment sudah dibuat/tersedia - selesaikan MO tersebut dulu sebelum melanjutkan report ini.",
            ]);
        }

        DB::transaction(function () use ($request, $validated, $workOrder): void {
            $previousStatus = $workOrder->status;
            $reportedGoodQuantity = (float) $workOrder->reports()->sum('good_quantity');
            $totalGoodQuantity = $reportedGoodQuantity + (float) $validated['good_quantity'];
            $plannedQuantity = (float) $workOrder->quantity;

            $newStatus = match (true) {
                $plannedQuantity > 0 && $totalGoodQuantity >= $plannedQuantity => 'qc',
                $totalGoodQuantity > 0 => 'in_progress',
                default => $previousStatus,
            };

            $report = WorkOrderReport::create([
                'work_order_id' => $workOrder->id,
                'bom_item_id' => $validated['bom_item_id'] ?? null,
                'reported_by' => $request->user()?->id,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'good_quantity' => $validated['good_quantity'],
                'reject_quantity' => $validated['reject_quantity'] ?? 0,
                'reject_reason' => $validated['reject_reason'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            $goodQuantity = (int) round((float) $validated['good_quantity']);

            if ($goodQuantity > 0) {
                if (empty($validated['warehouse_id'])) {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'Warehouse wajib dipilih untuk menyimpan hasil produksi.',
                    ]);
                }

                $warehouseId = (int) $validated['warehouse_id'];
                $finishedPartId = $workOrder->bom->part_id;

                $finishedStock = Stock::query()->firstOrCreate(
                    ['part_id' => $finishedPartId, 'warehouse_id' => $warehouseId],
                    ['quantity' => 0],
                );

                $finishedStock->increment('quantity', $goodQuantity);

                StockMovement::create([
                    'part_id' => $finishedPartId,
                    'warehouse_id' => $warehouseId,
                    'work_order_id' => $workOrder->id,
                    'work_order_report_id' => $report->id,
                    'movement_type' => 'produce',
                    'quantity_change' => $goodQuantity,
                    'notes' => 'Produced by '.$workOrder->wo_number,
                ]);

                WorkOrderReportProduction::create([
                    'work_order_report_id' => $report->id,
                    'work_order_id' => $workOrder->id,
                    'bom_item_id' => null,
                    'part_id' => $finishedPartId,
                    'bom_id' => $workOrder->bom_id,
                    'warehouse_id' => $warehouseId,
                    'good_quantity' => $goodQuantity,
                    'reject_quantity' => (int) round((float) ($validated['reject_quantity'] ?? 0)),
                ]);
            }

            $this->processComponentTree(
                $workOrder->bom->items,
                $validated['components'] ?? [],
                $workOrder,
                $report,
                $request->user()?->id,
            );

            $this->processOperationCompletions(
                $workOrder->bom->items,
                $validated['operations'] ?? [],
                $workOrder,
                $report,
                $request->user()?->id,
            );

            $workOrder->update([
                'status' => $newStatus,
                'notes' => $validated['notes'] ?? $workOrder->notes,
            ]);

            $this->logWorkOrder(
                $workOrder,
                'reported',
                'Manufacture order reported',
                sprintf(
                    'Status changed from %s to %s. Good qty: %s, reject qty: %s.%s',
                    WorkOrder::statusLabels()[$report->previous_status] ?? $report->previous_status,
                    WorkOrder::statusLabels()[$report->new_status] ?? $report->new_status,
                    $report->good_quantity,
                    $report->reject_quantity,
                    $report->reject_reason ? ' Reject reason: '.(WorkOrder::qcRejectReasons()[$report->reject_reason] ?? $report->reject_reason).'.' : '',
                ),
                [
                    'report_id' => $report->id,
                    'previous_status' => $report->previous_status,
                    'new_status' => $report->new_status,
                    'reject_reason' => $report->reject_reason,
                ],
                $request->user()?->id,
            );
        });

        return to_route('work-orders.report.form', $workOrder->id);
    }

    /**
     * Undo the most recent report submitted for one node (a material,
     * sub-assembly, or the root/FG report itself - null bom_item_id) of this
     * work order: reverses every stock movement it caused, unlocks any
     * operations it completed, deletes the report itself, and restores the
     * work order's previous status.
     *
     * A node's reports never affect another node's numbers, so any node can
     * always undo its own latest report regardless of what else happened on
     * other nodes since. The one exception is the root: its Good/Reject
     * Quantity reports accumulate against each other (vs planned Qty), so only
     * the *latest root report specifically* is ever targeted when undoing the
     * root - never an earlier one, which would leave later root reports'
     * status transitions wrong.
     */
    public function undoLastReport(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $bomItemId = $request->filled('bom_item_id') ? (int) $request->input('bom_item_id') : null;

        $report = $workOrder->reports()
            ->when($bomItemId !== null, fn ($query) => $query->where('bom_item_id', $bomItemId))
            ->when($bomItemId === null, fn ($query) => $query->whereNull('bom_item_id'))
            ->latest()
            ->first();

        if (! $report) {
            throw ValidationException::withMessages([
                'report' => 'Belum ada report untuk di-undo.',
            ]);
        }

        DB::transaction(function () use ($request, $workOrder, $report): void {
            $movements = StockMovement::where('work_order_report_id', $report->id)->get();

            foreach ($movements as $movement) {
                if ($movement->warehouse_id === null) {
                    continue;
                }

                $stock = Stock::query()
                    ->where('part_id', $movement->part_id)
                    ->where('warehouse_id', $movement->warehouse_id)
                    ->lockForUpdate()
                    ->first();

                $stock?->decrement('quantity', $movement->quantity_change);
            }

            $movements->each->delete();

            $previousStatus = $report->previous_status;
            $reportId = $report->id;

            // Cascades to work_order_report_operations (unlocks their checkboxes)
            // and work_order_report_productions.
            $report->delete();

            if ($previousStatus !== null) {
                $workOrder->update(['status' => $previousStatus]);
            }

            $this->logWorkOrder(
                $workOrder,
                'report_undone',
                'Report di-undo',
                sprintf('Report #%d dibatalkan, status dikembalikan ke %s.', $reportId, WorkOrder::statusLabels()[$previousStatus] ?? $previousStatus),
                ['report_id' => $reportId, 'restored_status' => $previousStatus],
                $request->user()?->id,
            );
        });

        return to_route('work-orders.report.form', $workOrder->id);
    }

    /**
     * Pass QC on a fully-produced work order. This is a direct pass/reject
     * decision by QC staff and does not require management/BOD approval.
     */
    public function qcPass(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        if ($workOrder->status !== 'qc') {
            throw ValidationException::withMessages([
                'work_order' => 'MO tidak dalam status menunggu QC.',
            ]);
        }

        $workOrder->update(['status' => 'completed']);

        $this->logWorkOrder(
            $workOrder,
            'qc_passed',
            'QC passed',
            'Barang jadi lolos QC dan MO ditandai selesai.',
            null,
            $request->user()?->id,
        );

        return back()->with('success', 'QC lolos, MO ditandai selesai.');
    }

    /**
     * Reject QC on a fully-produced work order, sending it back for rework.
     */
    public function qcReject(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        if ($workOrder->status !== 'qc') {
            throw ValidationException::withMessages([
                'work_order' => 'MO tidak dalam status menunggu QC.',
            ]);
        }

        $validated = $request->validate([
            'reject_reason' => ['required', 'string', 'in:'.implode(',', array_keys(WorkOrder::qcRejectReasons()))],
            'notes' => ['nullable', 'string'],
        ]);

        $workOrder->update(['status' => 'in_progress']);

        $this->logWorkOrder(
            $workOrder,
            'qc_rejected',
            'QC rejected',
            sprintf(
                'Barang jadi tidak lolos QC (%s). MO dikembalikan ke in progress untuk rework.%s',
                WorkOrder::qcRejectReasons()[$validated['reject_reason']],
                $validated['notes'] ? ' Catatan: '.$validated['notes'] : '',
            ),
            [
                'reject_reason' => $validated['reject_reason'],
                'notes' => $validated['notes'] ?? null,
            ],
            $request->user()?->id,
        );

        return back()->with('success', 'QC ditolak, MO dikembalikan untuk rework.');
    }

    /**
     * Show a single work order.
     */
    public function show(WorkOrder $workOrder): Response
    {
        $workOrder->load(['bom.part', 'bom.items.componentPart', 'bom.items.workCenter', 'purchaseOrder', 'warehouse', 'reports']);

        return Inertia::render('work-orders/Show', [
            'workOrder' => [
                'id'             => $workOrder->id,
                'wo_number'      => $workOrder->wo_number,
                'project_code'   => $workOrder->project_code,
                'status'         => $workOrder->status,
                'quantity'       => (string) $workOrder->quantity,
                'scheduled_date' => $workOrder->scheduled_date?->format('Y-m-d'),
                'notes'          => $workOrder->notes,
                'created_at'     => $workOrder->created_at->format('Y-m-d H:i'),
                'purchase_order' => [
                    'id' => $workOrder->purchaseOrder?->id,
                    'po_number' => $workOrder->purchaseOrder?->po_number,
                ],
                'warehouse' => [
                    'id' => $workOrder->warehouse?->id,
                    'code' => $workOrder->warehouse?->code,
                    'name' => $workOrder->warehouse?->name,
                ],
                'reports_count' => $workOrder->reports->count(),
                'bom'            => [
                    'id'   => $workOrder->bom->id,
                    'name' => $workOrder->bom->name,
                    'part' => [
                        'id'          => $workOrder->bom->part->id,
                        'part_number' => $workOrder->bom->part->part_number,
                        'name'        => $workOrder->bom->part->name,
                    ],
                    'items' => $workOrder->bom->items->map(fn ($item): array => [
                        'id'        => $item->id,
                        'line_type' => $item->line_type,
                        'quantity'  => (string) $item->quantity,
                        'notes'     => $item->notes,
                        'label'     => $item->line_type === 'part'
                            ? ($item->componentPart?->part_number . ' – ' . $item->componentPart?->name)
                            : $item->workCenter?->name,
                    ])->values(),
                ],
            ],
            'statusLabels' => WorkOrder::statusLabels(),
            'qcRejectReasons' => WorkOrder::qcRejectReasons(),
            'warehouses' => Warehouse::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Update status / editable fields.
     */
    public function update(UpdateWorkOrderRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $before = $workOrder->only(['status', 'warehouse_id', 'quantity', 'scheduled_date', 'notes']);

        $workOrder->update($request->validated());

        $changes = array_keys($workOrder->getChanges());

        if ($changes !== []) {
            $this->logWorkOrder(
                $workOrder,
                'updated',
                'Manufacture order updated',
                'Updated fields: '.implode(', ', $changes),
                [
                    'before' => $before,
                    'after' => $workOrder->only(['status', 'warehouse_id', 'quantity', 'scheduled_date', 'notes']),
                ],
                $request->user()?->id,
            );
        }

        return to_route('work-orders.show', $workOrder->id);
    }

    /**
     * Show work order log page.
     */
    public function logs(Request $request): Response
    {
        $dateFrom = trim((string) $request->string('date_from'));
        $dateTo = trim((string) $request->string('date_to'));
        $woNumber = trim((string) $request->string('wo_number'));
        $part = trim((string) $request->string('part'));
        $title = trim((string) $request->string('title'));
        $description = trim((string) $request->string('description'));
        $userName = trim((string) $request->string('user'));

        $logs = WorkOrderLog::query()
            ->with(['workOrder.bom.part', 'user'])
            ->when($dateFrom !== '', fn ($query) => $query->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($query) => $query->whereDate('created_at', '<=', $dateTo))
            ->when($woNumber !== '', function ($query) use ($woNumber): void {
                $query->whereHas('workOrder', function ($workOrderQuery) use ($woNumber): void {
                    $workOrderQuery->where('wo_number', 'like', "%{$woNumber}%");
                });
            })
            ->when($part !== '', function ($query) use ($part): void {
                $query->whereHas('workOrder.bom.part', function ($partQuery) use ($part): void {
                    $partQuery->where('part_number', 'like', "%{$part}%")
                        ->orWhere('name', 'like', "%{$part}%");
                });
            })
            ->when($title !== '', fn ($query) => $query->where('title', 'like', "%{$title}%"))
            ->when($description !== '', fn ($query) => $query->where('description', 'like', "%{$description}%"))
            ->when($userName !== '', function ($query) use ($userName): void {
                $query->whereHas('user', function ($userQuery) use ($userName): void {
                    $userQuery->where('name', 'like', "%{$userName}%");
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('work-orders/Log', [
            'logs' => collect($logs->items())->map(fn (WorkOrderLog $log): array => [
                'id' => $log->id,
                'log_type' => $log->log_type,
                'title' => $log->title,
                'description' => $log->description,
                'created_at' => $log->created_at->format('Y-m-d H:i'),
                'user_name' => $log->user?->name,
                'work_order' => [
                    'id' => $log->workOrder?->id,
                    'wo_number' => $log->workOrder?->wo_number,
                    'part_number' => $log->workOrder?->bom?->part?->part_number,
                    'part_name' => $log->workOrder?->bom?->part?->name,
                ],
            ])->values(),
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'wo_number' => $woNumber,
                'part' => $part,
                'title' => $title,
                'description' => $description,
                'user' => $userName,
            ],
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
                'from' => $logs->firstItem(),
                'to' => $logs->lastItem(),
                'prev_page_url' => $logs->previousPageUrl(),
                'next_page_url' => $logs->nextPageUrl(),
            ],
        ]);
    }

    /**
     * History of QC pass/reject decisions across all work orders.
     */
    public function qcHistory(Request $request): Response
    {
        $search = trim((string) $request->string('search'));

        $logs = WorkOrderLog::query()
            ->whereIn('log_type', ['qc_passed', 'qc_rejected'])
            ->with(['workOrder.bom.part', 'user'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('description', 'like', "%{$search}%")
                        ->orWhereHas('workOrder', function ($workOrderQuery) use ($search): void {
                            $workOrderQuery->where('wo_number', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('work-orders/QcHistory', [
            'logs' => collect($logs->items())->map(fn (WorkOrderLog $log): array => [
                'id' => $log->id,
                'log_type' => $log->log_type,
                'title' => $log->title,
                'description' => $log->description,
                'reject_reason' => $log->metadata['reject_reason'] ?? null,
                'notes' => $log->metadata['notes'] ?? null,
                'created_at' => $log->created_at->format('Y-m-d H:i'),
                'user_name' => $log->user?->name,
                'work_order' => [
                    'id' => $log->workOrder?->id,
                    'wo_number' => $log->workOrder?->wo_number,
                    'part_number' => $log->workOrder?->bom?->part?->part_number,
                    'part_name' => $log->workOrder?->bom?->part?->name,
                ],
            ])->values(),
            'filters' => [
                'search' => $search,
            ],
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
                'from' => $logs->firstItem(),
                'to' => $logs->lastItem(),
                'prev_page_url' => $logs->previousPageUrl(),
                'next_page_url' => $logs->nextPageUrl(),
            ],
            'qcRejectReasons' => WorkOrder::qcRejectReasons(),
        ]);
    }

    /**
     * Delete a work order.
     */
    public function destroy(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $workOrder->delete();

        return to_route('work-orders.index', $request->only('search', 'status', 'page'));
    }

    private function logWorkOrder(
        WorkOrder $workOrder,
        string $logType,
        string $title,
        ?string $description = null,
        ?array $metadata = null,
        ?int $userId = null,
    ): void {
        WorkOrderLog::create([
            'work_order_id' => $workOrder->id,
            'user_id' => $userId,
            'log_type' => $logType,
            'title' => $title,
            'description' => $description,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Record process/operation steps marked complete in this report submission.
     * Operations can be reported in any order; once completed, an operation is
     * skipped on later submissions (enforced by a unique constraint too).
     *
     * @param  Collection<int, BomItem>  $bomItems
     * @param  list<int>  $operationIds
     */
    private function processOperationCompletions(
        Collection $bomItems,
        array $operationIds,
        WorkOrder $workOrder,
        WorkOrderReport $report,
        ?int $userId,
    ): void {
        if ($operationIds === []) {
            return;
        }

        $alreadyCompleted = $workOrder->reportOperations()->pluck('bom_item_id')->all();

        $operations = $bomItems
            ->filter(fn (BomItem $item): bool => $item->line_type === 'operation')
            ->whereIn('id', $operationIds)
            ->whereNotIn('id', $alreadyCompleted);

        foreach ($operations as $bomItem) {
            WorkOrderReportOperation::create([
                'work_order_report_id' => $report->id,
                'work_order_id' => $workOrder->id,
                'bom_item_id' => $bomItem->id,
                'work_center_id' => $bomItem->work_center_id,
                'reported_by' => $userId,
            ]);

            $this->logWorkOrder(
                $workOrder,
                'operation_completed',
                'Proses selesai: '.($bomItem->workCenter?->name ?? 'Operation'),
                $bomItem->notes,
                [
                    'bom_item_id' => $bomItem->id,
                    'work_center_id' => $bomItem->work_center_id,
                ],
                $userId,
            );
        }
    }

    /**
     * Recursively produce (for sub-assemblies) and consume (for raw materials)
     * a BOM's part items for a report submission. Walks the authoritative BOM
     * structure server-side — client input only supplies quantities, keyed by
     * bom_item_id, so the structure itself can't be tampered with.
     *
     * @param  Collection<int, BomItem>  $bomItems
     * @param  array<int|string, array<string, mixed>>  $inputs
     * @param  list<int>  $visited
     */
    private function processComponentTree(
        Collection $bomItems,
        array $inputs,
        WorkOrder $workOrder,
        WorkOrderReport $report,
        ?int $userId,
        array $visited = [],
    ): void {
        foreach ($bomItems as $bomItem) {
            if ($bomItem->line_type !== 'part' || ! $bomItem->componentPart) {
                continue;
            }

            $part = $bomItem->componentPart;
            $input = $inputs[$bomItem->id] ?? [];
            $subBom = in_array($part->id, $visited, true) ? null : $part->activeBom();
            $isOrderOriented = $subBom !== null && $subBom->planning_strategy === Bom::PLANNING_STRATEGY_ORDER_ORIENTED;

            if ($isOrderOriented) {
                $goodQty = (int) round((float) ($input['good_quantity'] ?? 0));
                $rejectQty = (int) round((float) ($input['reject_quantity'] ?? 0));

                if ($goodQty <= 0 && $rejectQty <= 0) {
                    continue;
                }

                if (empty($input['warehouse_id'])) {
                    throw ValidationException::withMessages([
                        "components.{$bomItem->id}.warehouse_id" => "Warehouse wajib dipilih untuk produksi {$part->part_number}.",
                    ]);
                }

                $warehouseId = (int) $input['warehouse_id'];

                // Produce this sub-assembly's own components first.
                $this->processComponentTree(
                    $subBom->loadMissing('items.componentPart')->items,
                    $inputs,
                    $workOrder,
                    $report,
                    $userId,
                    [...$visited, $part->id],
                );

                $stock = Stock::query()->firstOrCreate(
                    ['part_id' => $part->id, 'warehouse_id' => $warehouseId],
                    ['quantity' => 0],
                );

                $stock->increment('quantity', $goodQty);

                StockMovement::create([
                    'part_id' => $part->id,
                    'warehouse_id' => $warehouseId,
                    'work_order_id' => $workOrder->id,
                    'work_order_report_id' => $report->id,
                    'movement_type' => 'produce',
                    'quantity_change' => $goodQty,
                    'notes' => 'Produced for '.$workOrder->wo_number,
                ]);

                WorkOrderReportProduction::create([
                    'work_order_report_id' => $report->id,
                    'work_order_id' => $workOrder->id,
                    'bom_item_id' => $bomItem->id,
                    'part_id' => $part->id,
                    'bom_id' => $subBom->id,
                    'warehouse_id' => $warehouseId,
                    'good_quantity' => $goodQty,
                    'reject_quantity' => $rejectQty,
                ]);

                // Immediately consumed into the parent ("produce lalu consume").
                $stock->decrement('quantity', $goodQty);

                StockMovement::create([
                    'part_id' => $part->id,
                    'warehouse_id' => $warehouseId,
                    'work_order_id' => $workOrder->id,
                    'work_order_report_id' => $report->id,
                    'movement_type' => 'consume',
                    'quantity_change' => -$goodQty,
                    'notes' => 'Consumed by '.$workOrder->wo_number,
                ]);

                $this->logWorkOrder(
                    $workOrder,
                    'sub_assembly_produced',
                    'Sub-assembly produced',
                    sprintf(
                        'Produced %d (reject %d) of %s - %s using BOM "%s", then consumed into parent.',
                        $goodQty,
                        $rejectQty,
                        $part->part_number,
                        $part->name,
                        $subBom->name,
                    ),
                    [
                        'part_id' => $part->id,
                        'warehouse_id' => $warehouseId,
                        'good_quantity' => $goodQty,
                        'reject_quantity' => $rejectQty,
                    ],
                    $userId,
                );

                continue;
            }

            $quantity = (int) ($input['quantity'] ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            if (empty($input['warehouse_id'])) {
                throw ValidationException::withMessages([
                    "components.{$bomItem->id}.warehouse_id" => 'Warehouse wajib dipilih untuk konsumsi stock.',
                ]);
            }

            $stock = Stock::query()
                ->with('part:id,inventory_type')
                ->where('part_id', $part->id)
                ->where('warehouse_id', $input['warehouse_id'])
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                throw ValidationException::withMessages([
                    "components.{$bomItem->id}.warehouse_id" => 'Stock part pada warehouse tersebut tidak ditemukan.',
                ]);
            }

            if ($stock->quantity < $quantity) {
                throw ValidationException::withMessages([
                    "components.{$bomItem->id}.quantity" => 'Stock tidak cukup untuk dikonsumsi dari warehouse tersebut.',
                ]);
            }

            if ($stock->part?->inventory_type === Part::INVENTORY_TYPE_TOOL) {
                throw ValidationException::withMessages([
                    "components.{$bomItem->id}.quantity" => 'Part dengan tipe tool tidak boleh dikonsumsi. Gunakan alur peminjaman tools.',
                ]);
            }

            $stock->decrement('quantity', $quantity);

            StockMovement::create([
                'part_id' => $stock->part_id,
                'warehouse_id' => $stock->warehouse_id,
                'work_order_id' => $workOrder->id,
                'work_order_report_id' => $report->id,
                'movement_type' => 'consume',
                'quantity_change' => -$quantity,
                'notes' => 'Consumed by '.$workOrder->wo_number,
            ]);

            $this->logWorkOrder(
                $workOrder,
                'stock_consumed',
                'Stock consumed',
                sprintf(
                    'Consumed %d of %s - %s from warehouse #%d.',
                    $quantity,
                    $part->part_number,
                    $part->name,
                    $stock->warehouse_id,
                ),
                [
                    'part_id' => $stock->part_id,
                    'warehouse_id' => $stock->warehouse_id,
                    'quantity' => $quantity,
                ],
                $userId,
            );
        }
    }

    /**
     * Walk the BOM tree looking for components that won't have enough stock
     * for what's being reported. Order-oriented sub-assemblies are descended
     * into (their materials are handled inline within this same report
     * submission), everything else — raw materials and stock-driven
     * sub-assemblies alike — is checked directly against current stock. A
     * shortfall on a stock-driven part auto-generates (or reuses) a
     * replenishment work order for it.
     *
     * @param  Collection<int, BomItem>  $bomItems
     * @param  array<int|string, array<string, mixed>>  $inputs
     * @param  list<int>  $visited
     * @return list<array{part: Part, work_order: WorkOrder}>
     */
    private function findStockDrivenShortfalls(Collection $bomItems, array $inputs, ?int $userId, array $visited = []): array
    {
        $shortfalls = [];

        foreach ($bomItems as $bomItem) {
            if ($bomItem->line_type !== 'part' || ! $bomItem->componentPart) {
                continue;
            }

            $part = $bomItem->componentPart;
            $input = $inputs[$bomItem->id] ?? [];
            $subBom = in_array($part->id, $visited, true) ? null : $part->activeBom();
            $isOrderOriented = $subBom !== null && $subBom->planning_strategy === Bom::PLANNING_STRATEGY_ORDER_ORIENTED;

            if ($isOrderOriented) {
                $goodQty = (int) round((float) ($input['good_quantity'] ?? 0));
                $rejectQty = (int) round((float) ($input['reject_quantity'] ?? 0));

                if ($goodQty <= 0 && $rejectQty <= 0) {
                    continue;
                }

                $shortfalls = [
                    ...$shortfalls,
                    ...$this->findStockDrivenShortfalls(
                        $subBom->loadMissing('items.componentPart')->items,
                        $inputs,
                        $userId,
                        [...$visited, $part->id],
                    ),
                ];

                continue;
            }

            $requestedQty = (int) ($input['quantity'] ?? 0);

            if ($requestedQty <= 0 || empty($input['warehouse_id']) || ! $subBom || $subBom->planning_strategy !== Bom::PLANNING_STRATEGY_STOCK_DRIVEN) {
                continue;
            }

            $availableQty = (int) (Stock::query()
                ->where('part_id', $part->id)
                ->where('warehouse_id', $input['warehouse_id'])
                ->value('quantity') ?? 0);

            if ($availableQty >= $requestedQty) {
                continue;
            }

            $shortfalls[] = [
                'part' => $part,
                'work_order' => $this->maybeGenerateReplenishmentWorkOrder($part, $subBom, $requestedQty - $availableQty, $userId),
            ];
        }

        return $shortfalls;
    }

    /**
     * Get (or auto-create) an open replenishment work order for a stock-driven
     * part that's come up short. Reuses an already-open replenishment WO
     * instead of spawning duplicates. The generated quantity covers at least
     * the immediate shortfall, and the part's safety stock if that's larger.
     */
    private function maybeGenerateReplenishmentWorkOrder(Part $part, Bom $bom, int $shortfallQty, ?int $userId): WorkOrder
    {
        $notesMarker = 'Auto generated (stock driven replenishment)';

        $existing = WorkOrder::query()
            ->where('bom_id', $bom->id)
            ->whereIn('status', ['draft', 'released', 'in_progress'])
            ->where('notes', 'like', $notesMarker.'%')
            ->first();

        if ($existing) {
            return $existing;
        }

        $quantity = max($shortfallQty, (int) $part->safety_stock, 1);

        $workOrder = WorkOrder::create([
            'wo_number' => WorkOrder::generateNumber(),
            'bom_id' => $bom->id,
            'warehouse_id' => $part->default_warehouse_id,
            'quantity' => $quantity,
            'status' => 'draft',
            'notes' => $notesMarker.' - stock '.$part->part_number.' tidak cukup.',
        ]);

        $this->logWorkOrder(
            $workOrder,
            'created',
            'Replenishment MO auto-created',
            sprintf(
                'MO dibuat otomatis karena stock %s - %s tidak cukup (kurang %d).',
                $part->part_number,
                $part->name,
                $shortfallQty,
            ),
            [
                'source' => 'stock_driven_replenishment',
                'part_id' => $part->id,
                'shortfall_quantity' => $shortfallQty,
                'quantity' => $quantity,
            ],
            $userId,
        );

        NotificationDispatcher::notifyModule(
            User::PERMISSION_MODULE_MANUFACTURING_WORK_ORDERS,
            'wo_generated',
            'Replenishment MO Otomatis Dibuat',
            "MO {$workOrder->wo_number} otomatis dibuat karena stock {$part->part_number} tidak cukup.",
            route('work-orders.show', $workOrder),
            $userId,
        );

        return $workOrder;
    }

    /**
     * Recursively build the component requirement tree for a BOM's part items.
     * When a component part is itself a sub-assembly with an *order oriented*
     * active BOM, its own components are expanded underneath it so they can be
     * produced and reported inline within the same work order. Sub-assemblies
     * whose BOM is *stock driven* are treated as leaves here — their materials
     * are that other (separately reported) work order's concern.
     *
     * @param  Collection<int, BomItem>  $bomItems
     * @param  list<int>  $visited
     * @return list<array<string, mixed>>
     */
    private function buildComponentRequirements(Collection $bomItems, float $parentQuantity, array $visited = [], ?Collection $warehouses = null, ?Collection $completedOperations = null, ?Collection $reportedBomItemIds = null): array
    {
        $warehouses ??= Warehouse::query()->orderBy('code')->get(['id', 'code', 'name']);
        $completedOperations ??= collect();
        $reportedBomItemIds ??= collect();

        return $bomItems
            ->filter(fn (BomItem $item): bool => $item->line_type === 'part' && $item->componentPart !== null)
            ->map(function (BomItem $item) use ($parentQuantity, $visited, $warehouses, $completedOperations, $reportedBomItemIds): array {
                $part = $item->componentPart;
                $recommendedQuantity = (int) max(0, round($parentQuantity * (float) $item->quantity));
                $subBom = in_array($part->id, $visited, true) ? null : $part->activeBom();
                $isOrderOriented = $subBom !== null && $subBom->planning_strategy === Bom::PLANNING_STRATEGY_ORDER_ORIENTED;

                if ($isOrderOriented) {
                    $subBom->load(['items.componentPart.stocks.warehouse', 'items.operations.workCenter']);
                }

                $stocksByWarehouse = $part->stocks->keyBy('warehouse_id');

                $operations = $item->operations->map(function (BomItem $op) use ($completedOperations): array {
                    $completed = $completedOperations->get($op->id);

                    return [
                        'bom_item_id' => $op->id,
                        'work_center' => $op->workCenter?->name ?? '-',
                        'notes' => $op->notes,
                        'is_completed' => $completed !== null,
                        'completed_at' => $completed?->created_at?->format('Y-m-d H:i'),
                        'completed_by' => $completed?->reporter?->name,
                    ];
                })->values();

                $completedCount = $operations->where('is_completed', true)->count();
                $status = match (true) {
                    $operations->isEmpty() => 'pending',
                    $completedCount === $operations->count() => 'done',
                    $completedCount > 0 => 'partial',
                    default => 'pending',
                };

                $node = [
                    'bom_item_id' => $item->id,
                    'part_id' => $part->id,
                    'part_number' => $part->part_number,
                    'part_name' => $part->name,
                    'bom_quantity' => (string) $item->quantity,
                    'recommended_quantity' => $recommendedQuantity,
                    'is_sub_assembly' => $isOrderOriented,
                    'bom_id' => $subBom?->id,
                    'bom_name' => $subBom?->name,
                    'planning_strategy' => $subBom?->planning_strategy,
                    'default_warehouse_id' => $part->default_warehouse_id,
                    // List every warehouse (not just ones with an existing Stock row) so
                    // materials that have never had a recorded movement are still selectable.
                    'stocks' => $warehouses
                        ->map(fn (Warehouse $warehouse): array => [
                            'warehouse_id' => $warehouse->id,
                            'warehouse_code' => $warehouse->code,
                            'warehouse_name' => $warehouse->name,
                            'quantity' => (int) ($stocksByWarehouse->get($warehouse->id)?->quantity ?? 0),
                        ])
                        ->values(),
                    'operations' => $operations,
                    'status' => $status,
                    'can_undo' => $reportedBomItemIds->contains($item->id),
                    'children' => $isOrderOriented
                        ? $this->buildComponentRequirements($subBom->items, $recommendedQuantity, [...$visited, $part->id], $warehouses, $completedOperations, $reportedBomItemIds)
                        : [],
                ];

                if ($subBom && $subBom->planning_strategy === Bom::PLANNING_STRATEGY_STOCK_DRIVEN) {
                    $node['safety_stock'] = (int) $part->safety_stock;
                    $node['total_stock'] = (int) $part->stocks->sum('quantity');
                }

                return $node;
            })
            ->values()
            ->all();
    }
}
