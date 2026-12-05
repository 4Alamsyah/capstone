<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type ProjectItem = {
    project_code: string;
    customer: string | null;
    work_order_count: number;
    progress_percent: number;
    earliest_schedule: string | null;
    latest_schedule: string | null;
    is_late: boolean;
    last_report_at: string | null;
};

defineProps<{ projects: ProjectItem[] }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Project Progress', href: '/projects' }];

const barColor = (pct: number, late: boolean): string => {
    if (pct >= 100) {
return 'bg-emerald-500';
}

    return late ? 'bg-red-500' : 'bg-blue-500';
};
</script>

<template>
    <Head title="Project Progress" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4">
            <Heading title="Project Progress" description="Pantau progress project per material dan operasi berdasarkan check sheet lapangan." />

            <div class="rounded-lg border border-sidebar-border/70 p-4">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-sidebar-border/70 text-left text-xs text-muted-foreground">
                                <th class="py-2 pr-3">Project Code</th>
                                <th class="py-2 pr-3">Customer</th>
                                <th class="py-2 pr-3">MO</th>
                                <th class="py-2 pr-3">Schedule</th>
                                <th class="w-56 py-2 pr-3">Progress</th>
                                <th class="py-2 pr-3">Update Terakhir</th>
                                <th class="py-2 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="projects.length === 0">
                                <td colspan="7" class="py-8 text-center text-muted-foreground">
                                    Belum ada project. Project muncul otomatis dari MO yang memiliki Project Code.
                                </td>
                            </tr>
                            <tr v-for="project in projects" :key="project.project_code" class="border-b border-sidebar-border/40 last:border-0">
                                <td class="py-2 pr-3 font-mono font-medium">{{ project.project_code }}</td>
                                <td class="py-2 pr-3">{{ project.customer ?? '-' }}</td>
                                <td class="py-2 pr-3">{{ project.work_order_count }}</td>
                                <td class="py-2 pr-3 text-xs">
                                    <template v-if="project.latest_schedule">
                                        {{ project.earliest_schedule }} → {{ project.latest_schedule }}
                                    </template>
                                    <template v-else>-</template>
                                    <span v-if="project.is_late" class="ml-1 rounded-full bg-red-100 px-2 py-0.5 font-medium text-red-600">Terlambat</span>
                                </td>
                                <td class="py-2 pr-3">
                                    <div class="flex items-center gap-2">
                                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                                            <div
                                                class="h-full rounded-full"
                                                :class="barColor(project.progress_percent, project.is_late)"
                                                :style="{ width: `${Math.min(100, project.progress_percent)}%` }"
                                            />
                                        </div>
                                        <span class="w-12 text-right text-xs font-semibold">{{ project.progress_percent }}%</span>
                                    </div>
                                </td>
                                <td class="py-2 pr-3 text-xs text-muted-foreground">{{ project.last_report_at ?? '-' }}</td>
                                <td class="py-2 text-right">
                                    <Button size="sm" variant="outline" as-child>
                                        <Link :href="`/projects/${encodeURIComponent(project.project_code)}`">Buka</Link>
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
