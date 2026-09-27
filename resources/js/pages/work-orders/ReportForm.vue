<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatQty } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type OperationItem = {
    bom_item_id: number;
    work_center: string;
    notes: string | null;
    is_completed: boolean;
    completed_at: string | null;
    completed_by: string | null;
};

type StockOption = {
    warehouse_id: number;
    warehouse_code: string | null;
    warehouse_name: string | null;
    quantity: number;
};

type WarehouseOption = {
    id: number;
    code: string;
    name: string;
};

type ReportTreeNode = {
    bom_item_id: number | null;
    part_id: number;
    part_number: string;
    part_name: string;
    is_root?: boolean;
    is_sub_assembly: boolean;
    bom_quantity?: string;
    recommended_quantity?: number;
    bom_id?: number | null;
    bom_name?: string | null;
    planning_strategy?: 'order_oriented' | 'stock_driven' | null;
    default_warehouse_id?: number | null;
    stocks?: StockOption[];
    safety_stock?: number;
    total_stock?: number;
    operations: OperationItem[];
    status: 'done' | 'partial' | 'pending' | null;
    can_undo: boolean;
    children: ReportTreeNode[];
};

type RecentReport = {
    id: number;
    previous_status: string | null;
    new_status: string;
    good_quantity: string;
    reject_quantity: string;
    reject_reason: string | null;
    notes: string | null;
    reported_by: string | null;
    created_at: string;
};

type Props = {
    workOrder: {
        id: number;
        wo_number: string;
        status: string;
        quantity: string;
        scheduled_date: string | null;
        warehouse_id: number | null;
        bom: {
            id: number;
            name: string;
            part: {
                part_number: string;
                name: string;
                default_warehouse_id: number | null;
            };
        };
    };
    tree: ReportTreeNode;
    warehouses: WarehouseOption[];
    reportedGoodQuantity: string;
    recentReports: RecentReport[];
    statusLabels: Record<string, string>;
    rejectReasons: Record<string, string>;
};

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Report MO', href: '/work-orders/report' },
    { title: props.workOrder.wo_number, href: `/work-orders/${props.workOrder.id}/report` },
];

// ── Tree navigation (left panel) ────────────────────────────────────────────
type TreeRow = {
    key: string;
    depth: number;
    bomItemId: number | null;
    label: string;
    status: 'done' | 'partial' | 'pending' | 'root';
};

const flattenTree = (node: ReportTreeNode, depth: number, rows: TreeRow[]): void => {
    rows.push({
        key: node.bom_item_id === null ? 'root' : `node-${node.bom_item_id}`,
        depth,
        bomItemId: node.bom_item_id,
        label: `${node.part_number} - ${node.part_name}`,
        status: node.is_root ? 'root' : (node.status ?? 'pending'),
    });
    node.children.forEach((child) => flattenTree(child, depth + 1, rows));
};

const treeRows = computed<TreeRow[]>(() => {
    const rows: TreeRow[] = [];
    flattenTree(props.tree, 0, rows);
    return rows;
});

const findNodeById = (node: ReportTreeNode, bomItemId: number): ReportTreeNode | null => {
    for (const child of node.children) {
        if (child.bom_item_id === bomItemId) {
            return child;
        }
        const found = findNodeById(child, bomItemId);
        if (found) {
            return found;
        }
    }
    return null;
};

// Every operation anywhere in the tree, used to gate the root's Report Result.
const collectAllOperations = (node: ReportTreeNode): OperationItem[] => [
    ...node.operations,
    ...node.children.flatMap((child) => collectAllOperations(child)),
];

const allOperationsCompletedGlobally = computed(() => collectAllOperations(props.tree).every((op) => op.is_completed));

const selectedBomItemId = ref<number | null>(null);

const selectedNode = computed<ReportTreeNode>(
    () => (selectedBomItemId.value === null ? props.tree : (findNodeById(props.tree, selectedBomItemId.value) ?? props.tree)),
);

// ── Per-node report form. Re-seeded every time the selected node changes, and
// transformed into the right payload shape for the shared submitReport endpoint
// (which only acts on whatever bom_item_id keys/operation ids are present -
// so a single-node payload reports just that node without touching the rest). ──
const nodeForm = useForm({
    good_quantity: '0',
    reject_quantity: '0',
    reject_reason: '',
    warehouse_id: null as number | null,
    notes: '',
    quantity: '0',
    operations: [] as number[],
});

const seedNodeForm = (node: ReportTreeNode) => {
    nodeForm.clearErrors();
    nodeForm.reject_quantity = '0';
    nodeForm.reject_reason = '';
    nodeForm.operations = node.operations.filter((op) => op.is_completed).map((op) => op.bom_item_id);

    if (node.is_root) {
        nodeForm.good_quantity = allOperationsCompletedGlobally.value ? formatQty(props.workOrder.quantity) || '0' : '0';
        nodeForm.warehouse_id = props.workOrder.warehouse_id ?? props.workOrder.bom.part.default_warehouse_id ?? null;
        nodeForm.notes = '';
        return;
    }

    if (node.is_sub_assembly) {
        nodeForm.warehouse_id = node.default_warehouse_id ?? null;
        nodeForm.good_quantity = node.recommended_quantity && node.recommended_quantity > 0 ? String(node.recommended_quantity) : '0';
        return;
    }

    nodeForm.warehouse_id =
        node.stocks?.find((stock) => stock.warehouse_id === node.default_warehouse_id)?.warehouse_id ?? node.stocks?.[0]?.warehouse_id ?? null;
    nodeForm.quantity = node.recommended_quantity && node.recommended_quantity > 0 ? String(node.recommended_quantity) : '0';
};

seedNodeForm(selectedNode.value);

const selectNode = (bomItemId: number | null) => {
    selectedBomItemId.value = bomItemId;
    seedNodeForm(selectedNode.value);
};

nodeForm.transform((data) => {
    const node = selectedNode.value;

    if (node.is_root) {
        return {
            bom_item_id: null,
            good_quantity: data.good_quantity,
            reject_quantity: data.reject_quantity,
            reject_reason: data.reject_reason,
            warehouse_id: data.warehouse_id,
            notes: data.notes,
            components: {},
            operations: [],
        };
    }

    if (node.is_sub_assembly) {
        return {
            bom_item_id: node.bom_item_id,
            good_quantity: '0',
            reject_quantity: '0',
            components: {
                [node.bom_item_id as number]: {
                    warehouse_id: data.warehouse_id,
                    good_quantity: data.good_quantity,
                    reject_quantity: data.reject_quantity,
                },
            },
            operations: data.operations,
        };
    }

    return {
        bom_item_id: node.bom_item_id,
        good_quantity: '0',
        reject_quantity: '0',
        components: {
            [node.bom_item_id as number]: {
                warehouse_id: data.warehouse_id,
                quantity: data.quantity,
            },
        },
        operations: data.operations,
    };
});

const toggleOperation = (bomItemId: number, checked: boolean) => {
    if (checked) {
        if (!nodeForm.operations.includes(bomItemId)) {
            nodeForm.operations.push(bomItemId);
        }
    } else {
        nodeForm.operations = nodeForm.operations.filter((id) => id !== bomItemId);
    }
};

const submitNode = () => {
    nodeForm.post(`/work-orders/${props.workOrder.id}/report`, {
        preserveScroll: true,
        onSuccess: () => seedNodeForm(selectedNode.value),
    });
};

// Only the most recent report can be undone - reversing an older one out of
// order would leave the numbers on every report after it wrong.
const undoingReport = ref(false);

const undoLastReport = () => {
    if (!window.confirm('Undo report terakhir untuk material/node ini? Stock yang sudah bergerak akan dikembalikan dan proses yang ditandai selesai lewat report ini akan terbuka lagi.')) {
        return;
    }

    undoingReport.value = true;
    router.delete(`/work-orders/${props.workOrder.id}/report/last`, {
        data: { bom_item_id: selectedNode.value.bom_item_id },
        preserveScroll: true,
        onFinish: () => {
            undoingReport.value = false;
        },
    });
};

// Component field errors are keyed dynamically (e.g. "components.5.warehouse_id"),
// which don't exist as literal keys on nodeForm's own data shape.
const nodeErrors = computed(() => nodeForm.errors as unknown as Partial<Record<string, string>>);

// Status is derived automatically from cumulative Good Quantity vs the planned
// quantity, mirroring the backend's own calculation on submit. Only meaningful
// while the root node is selected.
const previewStatus = computed(() => {
    const previousGoodQuantity = parseFloat(props.reportedGoodQuantity) || 0;
    const currentGoodQuantity = parseFloat(nodeForm.good_quantity) || 0;
    const totalGoodQuantity = previousGoodQuantity + currentGoodQuantity;
    const plannedQuantity = parseFloat(props.workOrder.quantity) || 0;

    if (plannedQuantity > 0 && totalGoodQuantity >= plannedQuantity) {
        return 'qc';
    }

    if (totalGoodQuantity > 0) {
        return 'in_progress';
    }

    return props.workOrder.status;
});

const statusBadgeClass = (status: TreeRow['status']) => {
    if (status === 'done') return 'bg-green-100 text-green-700';
    if (status === 'partial') return 'bg-amber-100 text-amber-700';
    if (status === 'root') return 'bg-slate-200 text-slate-700';
    return 'bg-gray-100 text-gray-500';
};

const statusBadgeIcon = (status: TreeRow['status']) => {
    if (status === 'done') return '✓';
    if (status === 'partial') return '🕐';
    return null;
};
</script>

<template>
    <Head :title="`Report MO - ${workOrder.wo_number}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <Heading
                    :title="`Report ${workOrder.wo_number}`"
                    :description="`${workOrder.bom.part.part_number} - ${workOrder.bom.part.name} | BOM: ${workOrder.bom.name}`"
                />
                <div class="flex gap-2">
                    <Button variant="outline" as-child>
                        <Link :href="`/work-orders/${workOrder.id}`">Detail MO</Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <Link href="/work-orders/report">Back</Link>
                    </Button>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-[280px_1fr_320px]">
                <!-- ── BOM hierarchy panel ── -->
                <div class="rounded-lg border border-sidebar-border/70 p-3">
                    <h3 class="mb-3 px-1 text-sm font-semibold">Hirarki BOM</h3>
                    <div class="max-h-[70vh] space-y-0.5 overflow-y-auto">
                        <button
                            v-for="row in treeRows"
                            :key="row.key"
                            type="button"
                            class="flex w-full items-center gap-2 rounded px-2 py-1.5 text-left text-sm hover:bg-sidebar-accent"
                            :class="row.bomItemId === selectedBomItemId ? 'bg-sidebar-accent font-medium' : ''"
                            :style="{ paddingLeft: `${row.depth * 14 + 8}px` }"
                            @click="selectNode(row.bomItemId)"
                        >
                            <span
                                v-if="row.status !== 'root'"
                                class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold"
                                :class="statusBadgeClass(row.status)"
                            >
                                {{ statusBadgeIcon(row.status) ?? '' }}
                            </span>
                            <span class="truncate">{{ row.label }}</span>
                        </button>
                    </div>
                    <div class="mt-3 space-y-1 border-t border-sidebar-border/50 px-1 pt-3 text-xs text-muted-foreground">
                        <div class="flex items-center gap-2"><span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-green-100 text-[9px] text-green-700">✓</span> Selesai</div>
                        <div class="flex items-center gap-2"><span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-amber-100 text-[9px] text-amber-700">🕐</span> Partial</div>
                        <div class="flex items-center gap-2"><span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-gray-100"></span> Belum diproses</div>
                    </div>
                </div>

                <!-- ── Detail panel (selected node) ── -->
                <form class="space-y-6 rounded-lg border border-sidebar-border/70 p-4" @submit.prevent="submitNode">
                    <!-- Root: overall MO Report Result -->
                    <template v-if="selectedNode.is_root">
                        <div>
                            <h3 class="text-sm font-semibold">Report Result</h3>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Hasil produksi {{ workOrder.bom.part.part_number }} secara keseluruhan untuk MO ini.
                            </p>
                        </div>

                        <div
                            v-if="!allOperationsCompletedGlobally"
                            class="rounded-md border border-dashed border-sidebar-border/70 px-4 py-6 text-sm text-muted-foreground"
                        >
                            Selesaikan semua proses/operation di setiap material (lihat panel hirarki di kiri) terlebih dahulu untuk mengisi hasil produksi.
                        </div>

                        <div v-else class="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label>New Status</Label>
                                <div class="flex h-9 items-center rounded-md border border-input bg-muted/50 px-3 text-sm">
                                    {{ statusLabels[previewStatus] ?? previewStatus }}
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    Status mengikuti akumulasi Good Quantity terhadap Planned Qty secara otomatis.
                                </p>
                            </div>

                            <div class="grid gap-2">
                                <Label for="good_quantity">Good Quantity</Label>
                                <Input id="good_quantity" v-model="nodeForm.good_quantity" type="number" min="0" step="any" />
                                <InputError :message="nodeForm.errors.good_quantity" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="reject_quantity">Reject Quantity</Label>
                                <Input id="reject_quantity" v-model="nodeForm.reject_quantity" type="number" min="0" step="any" />
                                <InputError :message="nodeForm.errors.reject_quantity" />
                            </div>

                            <div v-if="parseFloat(nodeForm.reject_quantity) > 0" class="grid gap-2 sm:col-span-2">
                                <Label for="reject_reason">Alasan Reject</Label>
                                <select
                                    id="reject_reason"
                                    v-model="nodeForm.reject_reason"
                                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none ring-offset-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                >
                                    <option value="" disabled>Pilih alasan...</option>
                                    <option v-for="(label, key) in rejectReasons" :key="key" :value="key">{{ label }}</option>
                                </select>
                                <InputError :message="nodeForm.errors.reject_reason" />
                            </div>

                            <div class="grid gap-2 sm:col-span-2">
                                <Label for="warehouse_id">Warehouse Hasil Produksi</Label>
                                <select
                                    id="warehouse_id"
                                    v-model="nodeForm.warehouse_id"
                                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none ring-offset-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                >
                                    <option :value="null">- pilih warehouse -</option>
                                    <option v-for="warehouse in warehouses" :key="warehouse.id" :value="warehouse.id">
                                        {{ warehouse.code }} - {{ warehouse.name }}
                                    </option>
                                </select>
                                <p class="text-xs text-muted-foreground">
                                    Stok {{ workOrder.bom.part.part_number }} akan bertambah di warehouse ini sesuai Good Quantity.
                                </p>
                                <InputError :message="nodeForm.errors.warehouse_id" />
                            </div>

                            <div class="grid gap-2 sm:col-span-2">
                                <Label for="notes">Report Notes</Label>
                                <textarea
                                    id="notes"
                                    v-model="nodeForm.notes"
                                    rows="3"
                                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none ring-offset-background placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                    placeholder="Catatan hasil produksi, kendala, atau remark"
                                />
                                <InputError :message="nodeForm.errors.notes" />
                            </div>
                        </div>

                        <div v-if="allOperationsCompletedGlobally" class="flex justify-end gap-2">
                            <Button
                                v-if="selectedNode.can_undo"
                                type="button"
                                variant="outline"
                                class="text-destructive hover:text-destructive"
                                :disabled="undoingReport"
                                @click="undoLastReport"
                            >
                                Undo Report Ini
                            </Button>
                            <Button type="submit" :disabled="nodeForm.processing">Submit Report</Button>
                        </div>
                    </template>

                    <!-- Material / sub-assembly node -->
                    <template v-else>
                        <div>
                            <div class="mb-1 flex flex-wrap items-center gap-2">
                                <span
                                    v-if="selectedNode.is_sub_assembly"
                                    class="inline-flex rounded px-2 py-0.5 text-xs font-semibold bg-amber-100 text-amber-700"
                                >
                                    Sub-assembly
                                </span>
                                <span
                                    v-else-if="selectedNode.planning_strategy === 'stock_driven'"
                                    class="inline-flex rounded px-2 py-0.5 text-xs font-semibold bg-sky-100 text-sky-700"
                                >
                                    Stock Driven
                                </span>
                                <h3 class="text-sm font-semibold">{{ selectedNode.part_number }} - {{ selectedNode.part_name }}</h3>
                            </div>
                            <p class="text-xs text-muted-foreground">
                                Qty per BOM: {{ formatQty(selectedNode.bom_quantity ?? '0') }} | Recommended: {{ selectedNode.recommended_quantity }}
                                <span v-if="selectedNode.is_sub_assembly"> | BOM: {{ selectedNode.bom_name }}</span>
                                <span v-else-if="selectedNode.planning_strategy === 'stock_driven'">
                                    | Stock saat ini: {{ selectedNode.total_stock }} / Safety stock: {{ selectedNode.safety_stock }}
                                    — kalau kurang, MO replenishment akan dibuat otomatis
                                </span>
                            </p>
                        </div>

                        <!-- Sub-assembly: produced (good/reject) -->
                        <div v-if="selectedNode.is_sub_assembly" class="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-2 sm:col-span-2">
                                <Label for="node-warehouse">Warehouse Produksi</Label>
                                <select
                                    id="node-warehouse"
                                    v-model="nodeForm.warehouse_id"
                                    :disabled="selectedNode.status === 'done'"
                                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none ring-offset-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <option :value="null">- pilih warehouse -</option>
                                    <option v-for="warehouse in warehouses" :key="warehouse.id" :value="warehouse.id">
                                        {{ warehouse.code }} - {{ warehouse.name }}
                                    </option>
                                </select>
                                <InputError :message="nodeErrors[`components.${selectedNode.bom_item_id}.warehouse_id`]" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="node-good">Good Quantity</Label>
                                <Input id="node-good" v-model="nodeForm.good_quantity" type="number" min="0" step="1" :disabled="selectedNode.status === 'done'" />
                                <InputError :message="nodeErrors[`components.${selectedNode.bom_item_id}.good_quantity`]" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="node-reject">Reject Quantity</Label>
                                <Input id="node-reject" v-model="nodeForm.reject_quantity" type="number" min="0" step="1" :disabled="selectedNode.status === 'done'" />
                                <InputError :message="nodeErrors[`components.${selectedNode.bom_item_id}.reject_quantity`]" />
                            </div>
                        </div>

                        <!-- Raw material: consumed from stock -->
                        <div v-else class="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="node-warehouse">Warehouse</Label>
                                <select
                                    id="node-warehouse"
                                    v-model="nodeForm.warehouse_id"
                                    :disabled="selectedNode.status === 'done'"
                                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none ring-offset-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <option :value="null">- pilih warehouse -</option>
                                    <option v-for="stock in selectedNode.stocks" :key="stock.warehouse_id" :value="stock.warehouse_id">
                                        {{ stock.warehouse_code }} - {{ stock.warehouse_name }} (stok: {{ stock.quantity }})
                                    </option>
                                </select>
                                <InputError :message="nodeErrors[`components.${selectedNode.bom_item_id}.warehouse_id`]" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="node-qty">Consumed Qty</Label>
                                <Input id="node-qty" v-model="nodeForm.quantity" type="number" min="0" step="1" :disabled="selectedNode.status === 'done'" />
                                <InputError :message="nodeErrors[`components.${selectedNode.bom_item_id}.quantity`]" />
                            </div>
                        </div>

                        <!-- Operations for this material -->
                        <div class="space-y-3">
                            <div>
                                <h4 class="text-sm font-semibold">Proses / Operations</h4>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    Centang proses yang sudah selesai dikerjakan untuk material ini. Proses yang sudah ditandai selesai tidak bisa diubah lagi.
                                </p>
                            </div>

                            <div v-if="selectedNode.operations.length === 0" class="rounded-md border border-dashed border-sidebar-border/70 px-4 py-4 text-sm text-muted-foreground">
                                Material ini tidak memiliki proses/operation.
                            </div>

                            <div v-else class="space-y-2">
                                <template v-for="operation in selectedNode.operations" :key="operation.bom_item_id">
                                    <div
                                        v-if="operation.is_completed"
                                        class="flex items-start gap-3 rounded-md border border-sidebar-border/40 bg-muted/30 p-3 text-sm text-muted-foreground"
                                    >
                                        <span class="mt-0.5">✓</span>
                                        <span>
                                            <span class="font-medium line-through">{{ operation.work_center }}</span>
                                            <span class="block text-xs">Selesai {{ operation.completed_at }}<span v-if="operation.completed_by"> oleh {{ operation.completed_by }}</span></span>
                                        </span>
                                    </div>
                                    <label
                                        v-else
                                        class="flex items-start gap-3 rounded-md border border-sidebar-border/50 p-3 text-sm"
                                    >
                                        <input
                                            type="checkbox"
                                            class="mt-0.5"
                                            :checked="nodeForm.operations.includes(operation.bom_item_id)"
                                            @change="toggleOperation(operation.bom_item_id, ($event.target as HTMLInputElement).checked)"
                                        />
                                        <span>
                                            <span class="font-medium">{{ operation.work_center }}</span>
                                            <span v-if="operation.notes" class="block text-xs text-muted-foreground">{{ operation.notes }}</span>
                                        </span>
                                    </label>
                                </template>
                            </div>
                            <InputError :message="nodeForm.errors.operations" />
                        </div>

                        <div v-if="selectedNode.status === 'done'" class="space-y-2">
                            <div class="rounded-md border border-dashed border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
                                ✓ Material ini sudah selesai diproses.
                            </div>
                            <div v-if="selectedNode.can_undo" class="flex justify-end">
                                <Button type="button" variant="outline" class="text-destructive hover:text-destructive" :disabled="undoingReport" @click="undoLastReport">
                                    Undo Report Ini
                                </Button>
                            </div>
                        </div>
                        <div v-else class="flex justify-end gap-2">
                            <Button
                                v-if="selectedNode.can_undo"
                                type="button"
                                variant="outline"
                                class="text-destructive hover:text-destructive"
                                :disabled="undoingReport"
                                @click="undoLastReport"
                            >
                                Undo Report Ini
                            </Button>
                            <Button type="submit" :disabled="nodeForm.processing">Simpan Proses Material</Button>
                        </div>
                    </template>
                </form>

                <!-- ── Summary / history ── -->
                <div class="space-y-6">
                    <div class="rounded-lg border border-sidebar-border/70 p-4">
                        <h3 class="text-sm font-semibold">MO Summary</h3>
                        <dl class="mt-3 grid gap-3 text-sm">
                            <div>
                                <dt class="text-xs text-muted-foreground">MO Number</dt>
                                <dd class="font-mono font-semibold">{{ workOrder.wo_number }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Current Status</dt>
                                <dd>{{ statusLabels[workOrder.status] ?? workOrder.status }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Planned Qty</dt>
                                <dd>{{ formatQty(workOrder.quantity) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">Scheduled Date</dt>
                                <dd>{{ workOrder.scheduled_date ?? '-' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="rounded-lg border border-sidebar-border/70 p-4">
                        <h3 class="text-sm font-semibold">Recent Reports</h3>
                        <div v-if="recentReports.length === 0" class="mt-3 text-sm text-muted-foreground">
                            Belum ada report sebelumnya.
                        </div>
                        <div v-else class="mt-3 space-y-3">
                            <div v-for="report in recentReports" :key="report.id" class="rounded-md border border-sidebar-border/50 p-3">
                                <div class="flex items-center justify-between gap-3 text-sm">
                                    <div class="font-medium">
                                        {{ statusLabels[report.previous_status ?? ''] ?? report.previous_status ?? '-' }} →
                                        {{ statusLabels[report.new_status] ?? report.new_status }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">{{ report.created_at }}</div>
                                </div>
                                <div class="mt-2 text-xs text-muted-foreground">
                                    Good: {{ formatQty(report.good_quantity) }} | Reject: {{ formatQty(report.reject_quantity) }}
                                    <span v-if="report.reject_reason">({{ rejectReasons[report.reject_reason] ?? report.reject_reason }})</span>
                                    <span v-if="report.reported_by">| By: {{ report.reported_by }}</span>
                                </div>
                                <div v-if="report.notes" class="mt-2 text-sm">{{ report.notes }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
