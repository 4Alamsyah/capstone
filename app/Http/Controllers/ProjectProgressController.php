<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectProgress\StoreProjectProgressRequest;
use App\Models\BomItem;
use App\Models\CustomerOrder;
use App\Models\ProjectProgressLine;
use App\Models\ProjectProgressReport;
use App\Models\WorkOrder;
use App\Models\WorkOrderReportOperation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Project = every work order sharing a project_code. Progress is tracked per
 * BOM line (material or operation) of each work order, filled in from the
 * field through check-sheet submissions that can carry photos.
 */
class ProjectProgressController extends Controller
{
    public function index(): Response
    {
        $workOrders = WorkOrder::query()
            ->whereNotNull('project_code')
            ->where('project_code', '!=', '')
            ->where('status', '!=', 'cancelled')
            ->with(['bom.part', 'bom.items.operations', 'reportOperations'])
            ->get();

        $latest = $this->latestLines($workOrders);

        $customers = CustomerOrder::query()
            ->whereIn('project_code', $workOrders->pluck('project_code')->unique())
            ->with('customer:id,name,company_name')
            ->get()
            ->keyBy('project_code');

        $projects = $workOrders
            ->groupBy('project_code')
            ->map(function (Collection $group, string $code) use ($latest, $customers): array {
                $built = $group->map(fn (WorkOrder $wo): array => $this->buildWorkOrder($wo, $latest));
                $customer = $customers->get($code)?->customer;

                return [
                    'project_code' => $code,
                    'customer' => $customer?->company_name ?: $customer?->name,
                    'work_order_count' => $group->count(),
                    'progress_percent' => $this->average($built->pluck('progress_percent')),
                    'earliest_schedule' => $group->pluck('scheduled_date')->filter()->min()?->toDateString(),
                    'latest_schedule' => $group->pluck('scheduled_date')->filter()->max()?->toDateString(),
                    'is_late' => $built->contains('is_late', true),
                    'last_report_at' => ProjectProgressReport::where('project_code', $code)->max('reported_at'),
                ];
            })
            ->sortByDesc('last_report_at')
            ->values();

        return Inertia::render('projects/Index', [
            'projects' => $projects,
        ]);
    }

    public function show(string $projectCode): Response
    {
        $workOrders = WorkOrder::query()
            ->where('project_code', $projectCode)
            ->with(['bom.part', 'bom.items.componentPart', 'bom.items.uom', 'bom.items.operations.workCenter', 'reportOperations'])
            ->orderBy('id')
            ->get();

        abort_if($workOrders->isEmpty(), 404);

        $latest = $this->latestLines($workOrders);
        $built = $workOrders->map(fn (WorkOrder $wo): array => $this->buildWorkOrder($wo, $latest, withLines: true))->values();

        $customerOrder = CustomerOrder::with('customer:id,name,company_name')
            ->where('project_code', $projectCode)
            ->first();

        $reports = ProjectProgressReport::query()
            ->where('project_code', $projectCode)
            ->with(['reporter:id,name', 'photos', 'lines.workOrder:id,wo_number', 'lines.bomItem.componentPart:id,part_number,name', 'lines.bomItem.workCenter:id,name'])
            ->orderByDesc('reported_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (ProjectProgressReport $report): array => [
                'id' => $report->id,
                'reported_at' => $report->reported_at?->format('Y-m-d H:i'),
                'reporter' => $report->reporter?->name,
                'notes' => $report->notes,
                'photos' => $report->photos->map(fn ($photo): array => [
                    'id' => $photo->id,
                    'url' => $photo->url(),
                    'name' => $photo->original_name,
                ])->values(),
                'lines' => $report->lines->map(fn (ProjectProgressLine $line): array => [
                    'wo_number' => $line->workOrder?->wo_number,
                    'label' => $this->lineLabel($line->bomItem),
                    'progress_percent' => (float) $line->progress_percent,
                    'qty_done' => $line->qty_done !== null ? (float) $line->qty_done : null,
                    'notes' => $line->notes,
                ])->values(),
            ]);

        return Inertia::render('projects/Show', [
            'project' => [
                'project_code' => $projectCode,
                'customer' => $customerOrder?->customer?->company_name ?: $customerOrder?->customer?->name,
                'co_number' => $customerOrder?->co_number,
                'progress_percent' => $this->average($built->pluck('progress_percent')),
            ],
            'workOrders' => $built,
            'reports' => $reports,
        ]);
    }

    public function store(StoreProjectProgressRequest $request, string $projectCode): RedirectResponse
    {
        $validated = $request->validated();

        $workOrders = WorkOrder::query()
            ->where('project_code', $projectCode)
            ->with('bom.items.operations')
            ->get()
            ->keyBy('id');

        abort_if($workOrders->isEmpty(), 404);

        // Every submitted line must be a root material/operation of a work order
        // that really belongs to this project.
        foreach ($validated['lines'] as $index => $line) {
            $workOrder = $workOrders->get((int) $line['work_order_id']);
            $allowedIds = $workOrder ? $this->lineItems($workOrder)->pluck('id') : collect();

            abort_unless(
                $workOrder && $allowedIds->contains((int) $line['bom_item_id']),
                422,
                "Baris #{$index} bukan bagian dari project {$projectCode}.",
            );
        }

        DB::transaction(function () use ($request, $validated, $projectCode): void {
            $report = ProjectProgressReport::create([
                'project_code' => $projectCode,
                'reported_by' => $request->user()->id,
                'notes' => $validated['notes'] ?? null,
                'reported_at' => now(),
            ]);

            foreach ($validated['lines'] as $line) {
                $report->lines()->create([
                    'work_order_id' => $line['work_order_id'],
                    'bom_item_id' => $line['bom_item_id'],
                    'progress_percent' => $line['progress_percent'],
                    'qty_done' => $line['qty_done'] ?? null,
                    'notes' => $line['notes'] ?? null,
                ]);
            }

            foreach ($request->file('photos', []) as $photo) {
                $report->photos()->create([
                    'path' => $photo->store("project-progress/{$report->id}", 'public'),
                    'original_name' => $photo->getClientOriginalName(),
                ]);
            }
        });

        return back()->with('success', 'Progress project berhasil disimpan.');
    }

    /**
     * Root material lines plus the operations performed under them.
     *
     * @return Collection<int, BomItem>
     */
    private function lineItems(WorkOrder $workOrder): Collection
    {
        return $workOrder->bom->items
            ->whereNull('parent_bom_item_id')
            ->flatMap(fn (BomItem $item): Collection => collect([$item])->merge($item->operations))
            ->values();
    }

    /**
     * Latest submitted line per [work order, bom item].
     *
     * @param  Collection<int, WorkOrder>  $workOrders
     * @return Collection<string, ProjectProgressLine>
     */
    private function latestLines(Collection $workOrders): Collection
    {
        return ProjectProgressLine::query()
            ->whereIn('work_order_id', $workOrders->pluck('id'))
            ->with('report:id,reported_at')
            ->orderBy('id')
            ->get()
            ->keyBy(fn (ProjectProgressLine $line): string => $line->work_order_id.'-'.$line->bom_item_id);
    }

    /**
     * @param  Collection<string, ProjectProgressLine>  $latest
     * @return array<string, mixed>
     */
    private function buildWorkOrder(WorkOrder $workOrder, Collection $latest, bool $withLines = false): array
    {
        $completedOperations = $workOrder->reportOperations->pluck('bom_item_id');
        $isDone = $workOrder->status === 'completed';

        $lines = $this->lineItems($workOrder)->map(function (BomItem $item) use ($workOrder, $latest, $completedOperations, $isDone): array {
            $entry = $latest->get($workOrder->id.'-'.$item->id);
            $percent = $entry ? (float) $entry->progress_percent : 0.0;

            // Operations already ticked off in the WO report, and finished WOs,
            // count as 100% even if nobody filled a check sheet for them.
            if ($isDone || ($item->line_type === 'operation' && $completedOperations->contains($item->id))) {
                $percent = 100.0;
            }

            $required = $item->line_type === 'part' ? round((float) $item->quantity * (float) $workOrder->quantity, 4) : null;

            return [
                'bom_item_id' => $item->id,
                'type' => $item->line_type,
                'label' => $this->lineLabel($item),
                'parent_bom_item_id' => $item->parent_bom_item_id,
                'required_qty' => $required,
                'uom' => $item->uom?->code,
                'qty_done' => $entry?->qty_done !== null ? (float) $entry->qty_done : null,
                'progress_percent' => $percent,
                'updated_at' => $entry?->report?->reported_at?->format('Y-m-d H:i'),
            ];
        });

        $progress = $this->average($lines->pluck('progress_percent'));
        if ($lines->isEmpty()) {
            $progress = $isDone ? 100.0 : 0.0;
        }

        $isLate = ! $isDone
            && $workOrder->scheduled_date !== null
            && $workOrder->scheduled_date->endOfDay()->isPast();

        $data = [
            'id' => $workOrder->id,
            'wo_number' => $workOrder->wo_number,
            'status' => $workOrder->status,
            'status_label' => WorkOrder::statusLabels()[$workOrder->status] ?? $workOrder->status,
            'product' => $workOrder->bom->part->name,
            'quantity' => (float) $workOrder->quantity,
            'scheduled_date' => $workOrder->scheduled_date?->toDateString(),
            'is_late' => $isLate,
            'progress_percent' => $progress,
        ];

        if ($withLines) {
            $data['lines'] = $lines->values();
        }

        return $data;
    }

    private function lineLabel(?BomItem $item): string
    {
        if (! $item) {
            return '-';
        }

        if ($item->line_type === 'operation') {
            return 'Operasi: '.($item->workCenter?->name ?? 'Operation');
        }

        $part = $item->componentPart;

        return $part ? trim("{$part->part_number} - {$part->name}") : 'Material';
    }

    /**
     * @param  Collection<int, float|int>  $values
     */
    private function average(Collection $values): float
    {
        return $values->isEmpty() ? 0.0 : round((float) $values->avg(), 1);
    }
}
