<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ComponentReportNode, {
    type ComponentInput,
    type ComponentRequirement,
    type WarehouseOption,
} from '@/components/work-orders/ComponentReportNode.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatQty } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type OperationItem = {
    bom_item_id: number;
    work_center: string;
    notes: string | null;
    sort_order: number;
    is_completed: boolean;
    completed_at: string | null;
    completed_by: string | null;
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
    components: ComponentRequirement[];
    operations: OperationItem[];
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

const seedComponents = (nodes: ComponentRequirement[], acc: Record<number, ComponentInput>) => {
    nodes.forEach((node) => {
        acc[node.bom_item_id] = node.is_sub_assembly
            ? {
                  warehouse_id: node.default_warehouse_id ?? null,
                  quantity: '0',
                  good_quantity: node.recommended_quantity > 0 ? String(node.recommended_quantity) : '0',
                  reject_quantity: '0',
              }
            : {
                  warehouse_id:
                      node.stocks.find((stock) => stock.warehouse_id === node.default_warehouse_id)?.warehouse_id ??
                      node.stocks[0]?.warehouse_id ??
                      null,
                  quantity: node.recommended_quantity > 0 ? String(node.recommended_quantity) : '0',
                  good_quantity: '0',
                  reject_quantity: '0',
              };
        seedComponents(node.children, acc);
    });
};

const initialComponents: Record<number, ComponentInput> = {};
seedComponents(props.components, initialComponents);

const form = useForm({
    good_quantity: formatQty(props.workOrder.quantity) || '0',
    reject_quantity: '0',
    reject_reason: '',
    warehouse_id: props.workOrder.warehouse_id ?? props.workOrder.bom.part.default_warehouse_id ?? (null as number | null),
    notes: '',
    components: initialComponents,
    operations: [] as number[],
});

const pendingOperations = computed(() => props.operations.filter((operation) => !operation.is_completed));
const completedOperations = computed(() => props.operations.filter((operation) => operation.is_completed));

const toggleOperation = (bomItemId: number, checked: boolean) => {
    if (checked) {
        if (!form.operations.includes(bomItemId)) {
            form.operations.push(bomItemId);
        }
    } else {
        form.operations = form.operations.filter((id) => id !== bomItemId);
    }
};

const formErrors = computed(() => form.errors as unknown as Partial<Record<string, string>>);

// Keep material (and sub-assembly production) quantities proportional to the
// reported Good Quantity of the part, using each component's BOM ratio.
const syncComponentQuantities = (nodes: ComponentRequirement[], parentQuantity: number) => {
    nodes.forEach((node) => {
        const ratio = parseFloat(node.bom_quantity) || 0;
        const quantity = Math.max(0, Math.round(parentQuantity * ratio));
        const input = form.components[node.bom_item_id];

        if (input) {
            if (node.is_sub_assembly) {
                input.good_quantity = String(quantity);
            } else {
                input.quantity = String(quantity);
            }
        }

        syncComponentQuantities(node.children, quantity);
    });
};

watch(
    () => form.good_quantity,
    (value) => {
        const parsed = parseFloat(value);
        syncComponentQuantities(props.components, Number.isFinite(parsed) ? parsed : 0);
    },
);

watch(
    () => form.reject_quantity,
    (value) => {
        if (!(parseFloat(value) > 0)) {
            form.reject_reason = '';
        }
    },
);

// Status is derived automatically from cumulative Good Quantity vs the planned
// quantity, mirroring the backend's own calculation on submit.
const previewStatus = computed(() => {
    const previousGoodQuantity = parseFloat(props.reportedGoodQuantity) || 0;
    const currentGoodQuantity = parseFloat(form.good_quantity) || 0;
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

const submit = () => {
    form.post(`/work-orders/${props.workOrder.id}/report`);
};
</script>

<template>
    <Head :title="`Report MO - ${workOrder.wo_number}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4">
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

            <div class="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
                <form class="space-y-6 rounded-lg border border-sidebar-border/70 p-4" @submit.prevent="submit">
                    <div>
                        <h3 class="text-sm font-semibold">Report Result</h3>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Update status MO dan catat hasil produksi beserta konsumsi material.
                        </p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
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
                            <Input id="good_quantity" v-model="form.good_quantity" type="number" min="0" step="any" />
                            <InputError :message="form.errors.good_quantity" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="reject_quantity">Reject Quantity</Label>
                            <Input id="reject_quantity" v-model="form.reject_quantity" type="number" min="0" step="any" />
                            <InputError :message="form.errors.reject_quantity" />
                        </div>

                        <div v-if="parseFloat(form.reject_quantity) > 0" class="grid gap-2 sm:col-span-2">
                            <Label for="reject_reason">Alasan Reject</Label>
                            <select
                                id="reject_reason"
                                v-model="form.reject_reason"
                                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none ring-offset-background focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                            >
                                <option value="" disabled>Pilih alasan...</option>
                                <option v-for="(label, key) in rejectReasons" :key="key" :value="key">{{ label }}</option>
                            </select>
                            <InputError :message="form.errors.reject_reason" />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="warehouse_id">Warehouse Hasil Produksi</Label>
                            <select
                                id="warehouse_id"
                                v-model="form.warehouse_id"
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
                            <InputError :message="form.errors.warehouse_id" />
                        </div>

                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="notes">Report Notes</Label>
                            <textarea
                                id="notes"
                                v-model="form.notes"
                                rows="3"
                                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none ring-offset-background placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                                placeholder="Catatan hasil produksi, kendala, atau remark"
                            />
                            <InputError :message="form.errors.notes" />
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <h4 class="text-sm font-semibold">Material Consumption</h4>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Isi warehouse dan qty konsumsi untuk tiap komponen. Kalau komponen adalah sub-assembly (punya BOM sendiri),
                                isi Good/Reject Quantity untuk memproduksinya juga dalam MO ini — komponennya sendiri ikut di-cascade di bawahnya.
                            </p>
                        </div>

                        <div v-if="components.length === 0" class="rounded-md border border-dashed border-sidebar-border/70 px-4 py-6 text-sm text-muted-foreground">
                            BOM ini tidak memiliki komponen part untuk dikonsumsi.
                        </div>

                        <div v-else class="space-y-3">
                            <ComponentReportNode
                                v-for="node in components"
                                :key="node.bom_item_id"
                                :node="node"
                                :inputs="form.components"
                                :warehouses="warehouses"
                                :errors="formErrors"
                            />
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <h4 class="text-sm font-semibold">Proses / Operations</h4>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Centang proses yang sudah selesai dikerjakan. Urutan bebas, dan proses yang sudah ditandai selesai tidak bisa diubah lagi.
                            </p>
                        </div>

                        <div v-if="props.operations.length === 0" class="rounded-md border border-dashed border-sidebar-border/70 px-4 py-6 text-sm text-muted-foreground">
                            BOM ini tidak memiliki proses/operation.
                        </div>

                        <div v-else class="space-y-2">
                            <label
                                v-for="operation in pendingOperations"
                                :key="operation.bom_item_id"
                                class="flex items-start gap-3 rounded-md border border-sidebar-border/50 p-3 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    class="mt-0.5"
                                    :checked="form.operations.includes(operation.bom_item_id)"
                                    @change="toggleOperation(operation.bom_item_id, ($event.target as HTMLInputElement).checked)"
                                />
                                <span>
                                    <span class="font-medium">{{ operation.work_center }}</span>
                                    <span v-if="operation.notes" class="block text-xs text-muted-foreground">{{ operation.notes }}</span>
                                </span>
                            </label>

                            <div
                                v-for="operation in completedOperations"
                                :key="`done-${operation.bom_item_id}`"
                                class="flex items-start gap-3 rounded-md border border-sidebar-border/40 bg-muted/30 p-3 text-sm text-muted-foreground"
                            >
                                <span class="mt-0.5">✓</span>
                                <span>
                                    <span class="font-medium line-through">{{ operation.work_center }}</span>
                                    <span class="block text-xs">Selesai {{ operation.completed_at }}<span v-if="operation.completed_by"> oleh {{ operation.completed_by }}</span></span>
                                </span>
                            </div>
                        </div>
                        <InputError :message="form.errors.operations" />
                    </div>

                    <div class="flex justify-end gap-3">
                        <Button type="button" variant="outline" as-child>
                            <Link href="/work-orders/report">Cancel</Link>
                        </Button>
                        <Button type="submit" :disabled="form.processing">Submit Report</Button>
                    </div>
                </form>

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
