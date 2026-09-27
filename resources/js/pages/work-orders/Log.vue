<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type LogItem = {
    id: number;
    log_type: string;
    title: string;
    description: string | null;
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

type Filters = {
    date_from: string;
    date_to: string;
    wo_number: string;
    part: string;
    title: string;
    description: string;
    user: string;
};

type Props = {
    logs: LogItem[];
    filters: Filters;
    pagination: PaginationMeta;
};

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Log MO', href: '/work-orders/logs' },
];

const filterForm = useForm<Filters>({
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    wo_number: props.filters.wo_number ?? '',
    part: props.filters.part ?? '',
    title: props.filters.title ?? '',
    description: props.filters.description ?? '',
    user: props.filters.user ?? '',
});

const hasActiveFilters = computed(() => Object.values(filterForm.data()).some((value) => value !== ''));

let lastSubmitted = JSON.stringify(filterForm.data());

const submitFilters = () => {
    const current = JSON.stringify(filterForm.data());
    if (current === lastSubmitted) {
        return;
    }
    lastSubmitted = current;

    filterForm.get('/work-orders/logs', {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => ({ ...filterForm.data() }),
    () => {
        if (debounceTimer) {
            clearTimeout(debounceTimer);
        }
        debounceTimer = setTimeout(submitFilters, 350);
    },
    { deep: true },
);

const clearFilters = () => {
    filterForm.date_from = '';
    filterForm.date_to = '';
    filterForm.wo_number = '';
    filterForm.part = '';
    filterForm.title = '';
    filterForm.description = '';
    filterForm.user = '';

    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
    submitFilters();
};

const paginationText = computed(() => {
    if (props.pagination.total === 0) {
        return 'No MO logs found';
    }

    return `Showing ${props.pagination.from}-${props.pagination.to} of ${props.pagination.total} log entries`;
});
</script>

<template>
    <Head title="Log MO" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4">
            <Heading
                title="Log MO"
                description="Lihat histori perubahan status, report hasil, dan konsumsi stock untuk setiap MO."
            />

            <div class="rounded-lg border border-sidebar-border/70 p-4">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-sm font-semibold">MO Activity History</h3>
                    <Button v-if="hasActiveFilters" type="button" variant="ghost" size="sm" @click="clearFilters">Clear filters</Button>
                </div>

                <div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-sidebar-border/70 text-left text-xs text-muted-foreground">
                                    <th class="py-2 pr-3 font-medium">Tanggal</th>
                                    <th class="py-2 pr-3 font-medium">MO Number</th>
                                    <th class="py-2 pr-3 font-medium">Part</th>
                                    <th class="py-2 pr-3 font-medium">Aktivitas</th>
                                    <th class="py-2 pr-3 font-medium">Deskripsi</th>
                                    <th class="py-2 pr-3 font-medium">User</th>
                                    <th class="py-2 text-right font-medium">Aksi</th>
                                </tr>
                                <tr class="border-b border-sidebar-border/70">
                                    <th class="py-2 pr-3">
                                        <div class="flex flex-col gap-1">
                                            <Input v-model="filterForm.date_from" type="date" class="h-8 text-xs" />
                                            <Input v-model="filterForm.date_to" type="date" class="h-8 text-xs" />
                                        </div>
                                    </th>
                                    <th class="py-2 pr-3">
                                        <Input v-model="filterForm.wo_number" placeholder="Cari MO..." class="h-8 w-36 text-xs" />
                                    </th>
                                    <th class="py-2 pr-3">
                                        <Input v-model="filterForm.part" placeholder="Cari part..." class="h-8 w-36 text-xs" />
                                    </th>
                                    <th class="py-2 pr-3">
                                        <Input v-model="filterForm.title" placeholder="Cari aktivitas..." class="h-8 w-36 text-xs" />
                                    </th>
                                    <th class="py-2 pr-3">
                                        <Input v-model="filterForm.description" placeholder="Cari deskripsi..." class="h-8 w-36 text-xs" />
                                    </th>
                                    <th class="py-2 pr-3">
                                        <Input v-model="filterForm.user" placeholder="Cari user..." class="h-8 w-32 text-xs" />
                                    </th>
                                    <th class="py-2"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="logs.length === 0">
                                    <td colspan="7" class="py-8 text-center text-muted-foreground">Belum ada histori MO.</td>
                                </tr>
                                <tr
                                    v-for="log in logs"
                                    :key="log.id"
                                    class="border-b border-sidebar-border/40 last:border-0 align-top"
                                >
                                    <td class="py-2 pr-3 whitespace-nowrap text-xs text-muted-foreground">{{ log.created_at }}</td>
                                    <td class="py-2 pr-3 font-mono font-medium">{{ log.work_order.wo_number ?? '-' }}</td>
                                    <td class="py-2 pr-3">
                                        <template v-if="log.work_order.part_number">
                                            <span class="text-xs text-muted-foreground">{{ log.work_order.part_number }}</span><br />
                                            {{ log.work_order.part_name }}
                                        </template>
                                        <span v-else>-</span>
                                    </td>
                                    <td class="py-2 pr-3 font-medium">{{ log.title }}</td>
                                    <td class="py-2 pr-3 text-muted-foreground">{{ log.description ?? '-' }}</td>
                                    <td class="py-2 pr-3 text-muted-foreground">{{ log.user_name ?? '-' }}</td>
                                    <td class="py-2 text-right">
                                        <Button v-if="log.work_order.id" size="sm" variant="outline" as-child>
                                            <Link :href="`/work-orders/${log.work_order.id}`">Open MO</Link>
                                        </Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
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
