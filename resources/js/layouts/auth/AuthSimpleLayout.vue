<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { BarChart3, Boxes, Factory, ShieldCheck } from 'lucide-vue-next';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const highlights = [
    { icon: Factory, label: 'Produksi & Manufacture Order' },
    { icon: Boxes, label: 'Inventory & Gudang' },
    { icon: BarChart3, label: 'Sales, Purchase & Akuntansi' },
    { icon: ShieldCheck, label: 'Hak akses per modul' },
];
</script>

<template>
    <div class="grid min-h-svh bg-background lg:grid-cols-[1.05fr_1fr]">
        <!-- Brand panel -->
        <aside
            class="bg-brand-gradient-dark relative hidden overflow-hidden p-10 text-white lg:flex lg:flex-col xl:p-14"
        >
            <div class="bg-hex-pattern absolute inset-0" aria-hidden="true" />
            <div
                class="absolute -top-24 -left-24 size-80 rounded-full bg-brand-teal/30 blur-3xl"
                aria-hidden="true"
            />
            <div
                class="absolute -right-20 -bottom-28 size-96 rounded-full bg-brand-indigo/35 blur-3xl"
                aria-hidden="true"
            />

            <Link :href="home()" class="relative z-10 flex items-center gap-3">
                <span
                    class="flex size-12 items-center justify-center rounded-2xl bg-white shadow-lg shadow-black/20"
                >
                    <AppLogoIcon class="size-9" />
                </span>
                <span class="leading-tight">
                    <span
                        class="block font-[family-name:var(--font-display)] text-xl font-semibold tracking-tight"
                    >
                        Skatra ERP
                    </span>
                    <span class="block text-xs text-white/60">
                        Enterprise Resource Planning
                    </span>
                </span>
            </Link>

            <div class="relative z-10 my-auto max-w-md py-12">
                <h2
                    class="text-4xl leading-[1.15] font-semibold tracking-tight xl:text-[2.75rem]"
                >
                    Semua proses bisnis,
                    <span
                        class="bg-gradient-to-r from-[hsl(178_75%_60%)] to-[hsl(230_60%_78%)] bg-clip-text text-transparent"
                    >
                        satu sistem terpadu.
                    </span>
                </h2>
                <p class="mt-4 text-base leading-relaxed text-white/65">
                    Pantau produksi, stok, pembelian, penjualan, dan keuangan
                    secara real-time dari satu dashboard.
                </p>

                <ul class="mt-10 grid gap-3 sm:grid-cols-2">
                    <li
                        v-for="item in highlights"
                        :key="item.label"
                        class="flex items-center gap-3 rounded-xl border border-white/10 bg-white/[0.06] px-4 py-3 text-sm text-white/85 backdrop-blur-sm"
                    >
                        <component
                            :is="item.icon"
                            class="size-4 shrink-0 text-[hsl(178_75%_60%)]"
                        />
                        {{ item.label }}
                    </li>
                </ul>
            </div>

            <p class="relative z-10 text-xs text-white/40">
                &copy; {{ new Date().getFullYear() }} Skatra ERP
            </p>
        </aside>

        <!-- Form panel -->
        <main
            class="relative flex flex-col items-center justify-center p-6 md:p-10"
        >
            <div
                class="bg-brand-gradient absolute inset-x-0 top-0 h-1 lg:hidden"
                aria-hidden="true"
            />

            <div class="w-full max-w-sm">
                <div class="flex flex-col gap-8">
                    <div class="flex flex-col gap-5">
                        <Link
                            :href="home()"
                            class="flex items-center gap-3 lg:hidden"
                        >
                            <span
                                class="flex size-11 items-center justify-center rounded-xl bg-white shadow-sm ring-1 ring-border"
                            >
                                <AppLogoIcon class="size-8" />
                            </span>
                            <span
                                class="font-[family-name:var(--font-display)] text-lg font-semibold tracking-tight"
                            >
                                Skatra ERP
                            </span>
                            <span class="sr-only">{{ title }}</span>
                        </Link>

                        <div class="space-y-2">
                            <h1 class="text-2xl font-semibold tracking-tight">
                                {{ title }}
                            </h1>
                            <p
                                v-if="description"
                                class="text-sm text-muted-foreground"
                            >
                                {{ description }}
                            </p>
                        </div>
                    </div>

                    <slot />
                </div>
            </div>
        </main>
    </div>
</template>
