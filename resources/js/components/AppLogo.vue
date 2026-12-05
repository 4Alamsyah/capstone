<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
</script>

<template>
    <div
        class="flex aspect-square size-9 shrink-0 items-center justify-center rounded-xl bg-white shadow-sm ring-1 ring-sidebar-border/80 group-data-[collapsible=icon]:size-8 group-data-[collapsible=icon]:rounded-lg dark:ring-white/10"
    >
        <AppLogoIcon class="size-7 group-data-[collapsible=icon]:size-6" />
    </div>
    <div class="grid flex-1 text-left leading-tight">
        <span
            class="truncate font-[family-name:var(--font-display)] text-[15px] font-semibold tracking-tight text-sidebar-foreground"
        >
            Skatra
        </span>
        <span
            class="text-brand-gradient truncate text-[11px] font-semibold tracking-wide"
        >
            ERP System
        </span>
    </div>
</template>
