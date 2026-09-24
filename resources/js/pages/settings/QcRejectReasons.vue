<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import type { BreadcrumbItem } from '@/types';

type QcRejectReason = {
    key: string;
    reason: string;
    is_active: boolean;
};

type Props = {
    qcRejectReasons: QcRejectReason[];
    status?: string;
};

const props = defineProps<Props>();

const breadcrumbItems: BreadcrumbItem[] = [
    { title: 'QC Reject Reasons', href: '/settings/general/qc-reject-reasons' },
];

const createForm = useForm({
    reason: '',
});

// Keyed (not index-based) so a row added via the same-page POST above always
// gets a form the next time it renders, instead of relying on a fixed-length
// array computed once at setup that would go stale as the list grows/shrinks.
const editForms = reactive<Record<string, ReturnType<typeof useForm<{ reason: string; is_active: boolean }>>>>({});

const getEditForm = (item: QcRejectReason) => {
    if (!editForms[item.key]) {
        editForms[item.key] = useForm({
            reason: item.reason,
            is_active: item.is_active,
        });
    }

    return editForms[item.key];
};

const addReason = () => {
    createForm.post('/settings/general/qc-reject-reasons', {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset();
        },
    });
};

const updateReason = (index: number, key: string) => {
    editForms[key].patch(`/settings/general/qc-reject-reasons/${index}`, {
        preserveScroll: true,
    });
};

const deleteReason = (index: number, reason: string) => {
    const confirmed = window.confirm(`Hapus reject reason "${reason}"?`);

    if (!confirmed) {
        return;
    }

    useForm({}).delete(`/settings/general/qc-reject-reasons/${index}`, {
        preserveScroll: true,
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="QC Reject Reasons" />

        <SettingsLayout>
            <div class="flex flex-col space-y-6">
                <Heading
                    variant="small"
                    title="QC Reject Reasons"
                    description="Kelola daftar alasan reject yang dipakai QC saat menolak barang jadi sebelum pengiriman."
                />

                <form class="space-y-4 rounded-lg border border-sidebar-border/70 p-4" @submit.prevent="addReason">
                    <h3 class="text-sm font-semibold">Tambah Reject Reason</h3>

                    <div class="grid gap-2">
                        <Label for="new-reason">Alasan</Label>
                        <Input id="new-reason" v-model="createForm.reason" placeholder="Contoh: Salah ukuran" maxlength="150" />
                        <InputError :message="createForm.errors.reason" />
                    </div>

                    <div class="flex">
                        <Button type="submit" :disabled="createForm.processing">Add Reject Reason</Button>
                    </div>
                </form>

                <div class="rounded-lg border border-sidebar-border/70 p-4">
                    <h3 class="mb-4 text-sm font-semibold">Daftar Reject Reasons</h3>

                    <div
                        v-if="!qcRejectReasons.length"
                        class="rounded-md border border-dashed border-sidebar-border/70 px-3 py-6 text-center text-sm text-muted-foreground"
                    >
                        Belum ada reject reasons.
                    </div>

                    <div v-else class="space-y-3">
                        <form
                            v-for="(item, index) in qcRejectReasons"
                            :key="item.key"
                            class="grid gap-3 rounded-md border border-sidebar-border/50 p-3 md:grid-cols-[1fr_auto_auto_auto]"
                            @submit.prevent="updateReason(index, item.key)"
                        >
                            <div class="grid gap-2">
                                <Label :for="`reason-${index}`">Alasan</Label>
                                <Input :id="`reason-${index}`" v-model="getEditForm(item).reason" maxlength="150" />
                                <InputError :message="getEditForm(item).errors.reason" />
                            </div>

                            <div class="flex items-end gap-2">
                                <input
                                    :id="`active-${index}`"
                                    v-model="getEditForm(item).is_active"
                                    type="checkbox"
                                    class="size-4 rounded border-input"
                                />
                                <Label :for="`active-${index}`" class="text-sm font-normal">Aktif</Label>
                            </div>

                            <div class="flex items-end">
                                <Button type="submit" variant="outline" :disabled="getEditForm(item).processing">Save</Button>
                            </div>

                            <div class="flex items-end">
                                <Button type="button" variant="destructive" @click="deleteReason(index, item.reason)">Delete</Button>
                            </div>
                        </form>
                    </div>
                </div>

                <div v-if="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-700">
                    Perubahan reject reasons berhasil disimpan.
                </div>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
