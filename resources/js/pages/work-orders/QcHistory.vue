<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type QcLogItem = {
    id: number;
    log_type: string;
    title: string;
    description: string | null;
    reject_reason: string | null;
    notes: string | null;
    created_at: string;
    user_name: string | null;
    work_order: {
        id: number | null;
        wo_number: string | null;
        part_number: string | null;
        part_name: string | null;
    };
};

type PaginationMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    logs: QcLogItem[];
    filters: { search: string };
    pagination: PaginationMeta;
    qcRejectReasons: Record<string, string>;
};

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Manufacture Order', href: '/work-orders' },
    { title: 'QC History', href: '/work-orders/qc-history' },
];

const searchForm = useForm({
    search: props.filters.search ?? '',
});

const submitSearch = () => {
    searchForm.get('/work-orders/qc-history', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearSearch = () => {
    searchForm.search = '';
    submitSearch();
};

const paginationText = computed(() => {
    if (props.pagination.total === 0) {
        return 'No QC history found';
    }

    return `Showing ${props.pagination.from}-${props.pagination.to} of ${props.pagination.total} QC entries`;
});

const rejectReasonLabel = (key: string | null): string | null => {
    if (!key) return null;

    return props.qcRejectReasons[key] ?? key;
};
</script>

<template>
    <Head title="QC History MO" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4">
            <Heading
                title="QC History"
                description="Histori keputusan QC (lolos/reject) untuk setiap manufacture order."
            />

            <div class="rounded-lg border border-sidebar-border/70 p-4">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-sm font-semibold">QC Decision History</h3>
                    <form class="flex w-full flex-wrap items-center gap-2 sm:w-auto" @submit.prevent="submitSearch">
                        <Input v-model="searchForm.search" placeholder="Search MO number or description..." class="w-full sm:w-80" />
                        <Button type="submit" variant="outline">Search</Button>
                        <Button v-if="searchForm.search" type="button" variant="ghost" @click="clearSearch">Clear</Button>
                    </form>
                </div>

                <div class="space-y-3">
                    <div
                        v-if="logs.length === 0"
                        class="rounded-md border border-dashed border-sidebar-border/70 px-4 py-8 text-center text-sm text-muted-foreground"
                    >
                        Belum ada histori QC.
                    </div>

                    <div v-for="log in logs" :key="log.id" class="rounded-md border border-sidebar-border/50 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span
                                        class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="log.log_type === 'qc_passed' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'"
                                    >
                                        {{ log.log_type === 'qc_passed' ? 'Lolos QC' : 'Reject QC' }}
                                    </span>
                                    <span
                                        v-if="log.reject_reason"
                                        class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700"
                                    >
                                        {{ rejectReasonLabel(log.reject_reason) }}
                                    </span>
                                </div>
                                <div class="mt-1 text-xs text-muted-foreground">
                                    {{ log.work_order.wo_number }}
                                    <span v-if="log.work_order.part_number">
                                        | {{ log.work_order.part_number }} - {{ log.work_order.part_name }}
                                    </span>
                                    <span v-if="log.user_name"> | by {{ log.user_name }}</span>
                                </div>
                            </div>
                            <div class="text-xs text-muted-foreground">{{ log.created_at }}</div>
                        </div>

                        <div v-if="log.description" class="mt-3 text-sm">
                            {{ log.description }}
                        </div>

                        <div class="mt-3 flex justify-end">
                            <Button v-if="log.work_order.id" size="sm" variant="outline" as-child>
                                <Link :href="`/work-orders/${log.work_order.id}`">Open MO</Link>
                            </Button>
                        </div>
                    </div>
                </div>

                <div class="mt-4 flex items-center justify-between gap-3 text-sm text-muted-foreground">
                    <span>{{ paginationText }}</span>
                    <div class="flex gap-2">
                        <Button v-if="pagination.prev_page_url" size="sm" variant="outline" as-child>
                            <Link :href="pagination.prev_page_url">Prev</Link>
                        </Button>
                        <Button v-if="pagination.next_page_url" size="sm" variant="outline" as-child>
                            <Link :href="pagination.next_page_url">Next</Link>
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
