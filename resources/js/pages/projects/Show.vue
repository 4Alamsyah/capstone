<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatQty } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Line = {
    bom_item_id: number;
    type: 'part' | 'operation';
    label: string;
    parent_bom_item_id: number | null;
    required_qty: number | null;
    uom: string | null;
    qty_done: number | null;
    progress_percent: number;
    updated_at: string | null;
};

type WorkOrderData = {
    id: number;
    wo_number: string;
    status: string;
    status_label: string;
    product: string;
    quantity: number;
    scheduled_date: string | null;
    is_late: boolean;
    progress_percent: number;
    lines: Line[];
};

type ReportData = {
    id: number;
    reported_at: string | null;
    reporter: string | null;
    notes: string | null;
    photos: { id: number; url: string; name: string | null }[];
    lines: { wo_number: string | null; label: string; progress_percent: number; qty_done: number | null; notes: string | null }[];
};

const props = defineProps<{
    project: { project_code: string; customer: string | null; co_number: string | null; progress_percent: number };
    workOrders: WorkOrderData[];
    reports: ReportData[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Project Progress', href: '/projects' },
    { title: props.project.project_code, href: `/projects/${encodeURIComponent(props.project.project_code)}` },
];

const barColor = (pct: number, late = false): string => {
    if (pct >= 100) {
return 'bg-emerald-500';
}

    return late ? 'bg-red-500' : 'bg-blue-500';
};

// --- Check sheet -----------------------------------------------------------
// '' = field left empty (v-model.number yields '' for a cleared input).
type Edit = { percent: number | ''; qty: number | ''; notes: string };

const key = (woId: number, itemId: number): string => `${woId}-${itemId}`;

const edits = reactive<Record<string, Edit>>({});

for (const wo of props.workOrders) {
    for (const line of wo.lines) {
        edits[key(wo.id, line.bom_item_id)] = { percent: line.progress_percent, qty: '', notes: '' };
    }
}

const onQtyInput = (wo: WorkOrderData, line: Line): void => {
    const edit = edits[key(wo.id, line.bom_item_id)];

    if (edit.qty !== '' && line.required_qty) {
        edit.percent = Math.min(100, Math.round((edit.qty / line.required_qty) * 1000) / 10);
    }
};

const form = useForm<{
    notes: string;
    lines: { work_order_id: number; bom_item_id: number; progress_percent: number; qty_done: number | null; notes: string }[];
    photos: File[];
}>({ notes: '', lines: [], photos: [] });

const photoPreviews = ref<string[]>([]);

const onPhotos = (event: Event): void => {
    const files = Array.from((event.target as HTMLInputElement).files ?? []);
    form.photos = files;
    photoPreviews.value.forEach((url) => URL.revokeObjectURL(url));
    photoPreviews.value = files.map((file) => URL.createObjectURL(file));
};

const changedLines = computed(() => {
    const result: { work_order_id: number; bom_item_id: number; progress_percent: number; qty_done: number | null; notes: string }[] = [];

    for (const wo of props.workOrders) {
        for (const line of wo.lines) {
            const edit = edits[key(wo.id, line.bom_item_id)];

            if (edit.percent === '') {
continue;
}

            if (edit.percent !== line.progress_percent || edit.qty !== '' || edit.notes.trim() !== '') {
                result.push({
                    work_order_id: wo.id,
                    bom_item_id: line.bom_item_id,
                    progress_percent: edit.percent,
                    qty_done: edit.qty === '' ? null : edit.qty,
                    notes: edit.notes.trim(),
                });
            }
        }
    }

    return result;
});

const photoErrors = computed(() =>
    [...new Set(Object.entries(form.errors).filter(([field]) => field.startsWith('photos.')).map(([, message]) => message))],
);

const submit = (): void => {
    form.lines = changedLines.value;
    form.post(`/projects/${encodeURIComponent(props.project.project_code)}/progress`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.reset();
            photoPreviews.value = [];

            for (const wo of props.workOrders) {
                for (const line of wo.lines) {
                    const edit = edits[key(wo.id, line.bom_item_id)];
                    edit.qty = '';
                    edit.notes = '';
                }
            }
        },
    });
};
</script>

<template>
    <Head :title="`Project ${project.project_code}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <Heading
                    :title="`Project ${project.project_code}`"
                    :description="[project.customer, project.co_number].filter(Boolean).join(' · ') || 'Progress per material dan operasi.'"
                />
                <Button variant="outline" as-child><Link href="/projects">Kembali</Link></Button>
            </div>

            <!-- Overall -->
            <div class="rounded-lg border border-sidebar-border/70 p-4">
                <div class="mb-1 flex items-center justify-between text-sm">
                    <span class="font-semibold">Progress Keseluruhan</span>
                    <span class="font-semibold">{{ project.progress_percent }}%</span>
                </div>
                <div class="h-3 overflow-hidden rounded-full bg-muted">
                    <div class="h-full rounded-full" :class="barColor(project.progress_percent)" :style="{ width: `${Math.min(100, project.progress_percent)}%` }" />
                </div>
            </div>

            <!-- Schedule + progress per MO -->
            <div class="rounded-lg border border-sidebar-border/70 p-4">
                <h3 class="mb-3 text-sm font-semibold">Schedule & Progress per MO</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-sidebar-border/70 text-left text-xs text-muted-foreground">
                                <th class="py-2 pr-3">MO</th>
                                <th class="py-2 pr-3">Produk</th>
                                <th class="py-2 pr-3">Qty</th>
                                <th class="py-2 pr-3">Target Selesai</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="w-48 py-2">Progress</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="wo in workOrders" :key="wo.id" class="border-b border-sidebar-border/40 last:border-0">
                                <td class="py-2 pr-3 font-mono font-medium">{{ wo.wo_number }}</td>
                                <td class="py-2 pr-3">{{ wo.product }}</td>
                                <td class="py-2 pr-3">{{ formatQty(wo.quantity) }}</td>
                                <td class="py-2 pr-3">
                                    {{ wo.scheduled_date ?? '-' }}
                                    <span v-if="wo.is_late" class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-600">Terlambat</span>
                                </td>
                                <td class="py-2 pr-3">{{ wo.status_label }}</td>
                                <td class="py-2">
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                                            <div class="h-full rounded-full" :class="barColor(wo.progress_percent, wo.is_late)" :style="{ width: `${Math.min(100, wo.progress_percent)}%` }" />
                                        </div>
                                        <span class="w-12 text-right text-xs font-semibold">{{ wo.progress_percent }}%</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Check sheet -->
            <form class="flex flex-col gap-4 rounded-lg border border-sidebar-border/70 p-4" @submit.prevent="submit">
                <div>
                    <h3 class="text-sm font-semibold">Check Sheet Lapangan</h3>
                    <p class="text-xs text-muted-foreground">
                        Isi progress per material (qty terpasang/terkirim, persen terhitung otomatis) dan per operasi (persen). Hanya baris yang diubah yang disimpan.
                    </p>
                </div>

                <div v-for="wo in workOrders" :key="wo.id" class="rounded-md border border-sidebar-border/50">
                    <div class="flex items-center justify-between bg-muted/40 px-3 py-2 text-sm">
                        <span><span class="font-mono font-semibold">{{ wo.wo_number }}</span> · {{ wo.product }}</span>
                        <span class="text-xs text-muted-foreground">{{ wo.progress_percent }}%</span>
                    </div>
                    <p v-if="wo.lines.length === 0" class="px-3 py-3 text-xs text-muted-foreground">BOM tidak punya baris material/operasi.</p>
                    <div
                        v-for="line in wo.lines"
                        :key="line.bom_item_id"
                        class="grid grid-cols-1 gap-2 border-t border-sidebar-border/40 px-3 py-2 sm:grid-cols-12 sm:items-center"
                        :class="line.type === 'operation' ? 'sm:pl-8' : ''"
                    >
                        <div class="sm:col-span-4">
                            <div class="text-sm" :class="line.type === 'part' ? 'font-medium' : 'text-muted-foreground'">{{ line.label }}</div>
                            <div v-if="line.required_qty !== null" class="text-xs text-muted-foreground">
                                Target {{ formatQty(line.required_qty) }} {{ line.uom }}
                            </div>
                            <div v-if="line.updated_at" class="text-[11px] text-muted-foreground">Update {{ line.updated_at }}</div>
                        </div>
                        <div class="sm:col-span-2">
                            <Input
                                v-if="line.type === 'part'"
                                v-model.number="edits[key(wo.id, line.bom_item_id)].qty"
                                type="number"
                                min="0"
                                step="any"
                                inputmode="decimal"
                                placeholder="Qty selesai"
                                @input="onQtyInput(wo, line)"
                            />
                        </div>
                        <div class="flex items-center gap-1 sm:col-span-2">
                            <Input
                                v-model.number="edits[key(wo.id, line.bom_item_id)].percent"
                                type="number"
                                min="0"
                                max="100"
                                step="any"
                                inputmode="decimal"
                            />
                            <span class="text-sm">%</span>
                        </div>
                        <div class="sm:col-span-4">
                            <Input v-model="edits[key(wo.id, line.bom_item_id)].notes" placeholder="Catatan (opsional)" maxlength="500" />
                        </div>
                    </div>
                </div>

                <div class="flex flex-col gap-2">
                    <label class="text-sm font-medium" for="progress-notes">Catatan umum</label>
                    <Input id="progress-notes" v-model="form.notes" placeholder="Kondisi lapangan, kendala, dll." maxlength="1000" />
                    <InputError :message="form.errors.notes" />
                </div>

                <div class="flex flex-col gap-2">
                    <label class="text-sm font-medium" for="progress-photos">Foto (hanya gambar, maks 10 foto @ 5 MB)</label>
                    <input
                        id="progress-photos"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        capture="environment"
                        multiple
                        class="text-sm file:mr-3 file:rounded-md file:border file:border-input file:bg-transparent file:px-3 file:py-1.5 file:text-sm"
                        @change="onPhotos"
                    />
                    <div v-if="photoPreviews.length" class="flex flex-wrap gap-2">
                        <img v-for="(src, i) in photoPreviews" :key="i" :src="src" class="h-20 w-20 rounded-md border object-cover" alt="Preview foto" />
                    </div>
                    <InputError :message="form.errors.photos" />
                    <InputError v-for="message in photoErrors" :key="message" :message="message" />
                    <InputError :message="form.errors.lines" />
                </div>

                <div class="flex items-center gap-3">
                    <Button type="submit" :disabled="form.processing || changedLines.length === 0">
                        Simpan Progress ({{ changedLines.length }} baris)
                    </Button>
                </div>
            </form>

            <!-- Timeline -->
            <div class="rounded-lg border border-sidebar-border/70 p-4">
                <h3 class="mb-3 text-sm font-semibold">Timeline Progress</h3>
                <p v-if="reports.length === 0" class="text-sm text-muted-foreground">Belum ada check sheet yang masuk.</p>
                <ol class="flex flex-col gap-4 border-l border-sidebar-border/70 pl-4">
                    <li v-for="report in reports" :key="report.id" class="relative">
                        <span class="absolute -left-[21px] top-1.5 h-2.5 w-2.5 rounded-full bg-blue-500" />
                        <div class="text-xs text-muted-foreground">{{ report.reported_at }} · {{ report.reporter ?? '-' }}</div>
                        <p v-if="report.notes" class="text-sm">{{ report.notes }}</p>
                        <ul class="mt-1 text-xs">
                            <li v-for="(line, i) in report.lines" :key="i">
                                <span class="font-mono">{{ line.wo_number }}</span> · {{ line.label }} →
                                <span class="font-semibold">{{ line.progress_percent }}%</span>
                                <span v-if="line.qty_done !== null"> ({{ formatQty(line.qty_done) }} qty)</span>
                                <span v-if="line.notes" class="text-muted-foreground"> — {{ line.notes }}</span>
                            </li>
                        </ul>
                        <div v-if="report.photos.length" class="mt-2 flex flex-wrap gap-2">
                            <a v-for="photo in report.photos" :key="photo.id" :href="photo.url" target="_blank" rel="noopener">
                                <img :src="photo.url" :alt="photo.name ?? 'Foto progress'" class="h-20 w-20 rounded-md border object-cover" loading="lazy" />
                            </a>
                        </div>
                    </li>
                </ol>
            </div>
        </div>
    </AppLayout>
</template>
