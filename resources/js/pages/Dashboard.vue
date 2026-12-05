<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
	AlertTriangle,
	ArrowUpRight,
	Factory,
	Layers,
	Package,
	RefreshCw,
	Truck,
	Users,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type DashboardAnalytics = {
	summary: {
		totalSuppliers: number;
		totalParts: number;
		totalWorkCenters: number;
		totalCustomers: number;
		totalBoms: number;
		lowStockItems: number;
	};
	workOrders: {
		byStatus: {
			pending: number;
			inProgress: number;
			completed: number;
			cancelled: number;
		};
		total: number;
		recentWorkOrders: Array<{
			id: number;
			wo_number: string;
			status: string;
			bom_name: string;
		}>;
	};
	customerOrders: {
		byStatus: {
			registered: number;
			confirmed: number;
			picking: number;
			delivered: number;
		};
		total: number;
		monthlyTrend: {
			labels: string[];
			data: number[];
		};
		topCustomers: Array<{
			customer_name: string;
			orders_count: number;
		}>;
	};
	inventory: {
		total: number;
		lowStock: number;
		overstock: number;
		materialTotal: number;
		toolTotal: number;
		activeToolLoans: number;
		topStockItems: Array<{
			part_name: string;
			inventory_type: 'material' | 'tool' | null;
			quantity: number;
			warehouse: string;
		}>;
	};
	suppliers: {
		total: number;
		topSuppliers: Array<{
			supplier_name: string;
			parts_count: number;
		}>;
	};
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

const analytics = ref<DashboardAnalytics | null>(null);
const loading = ref(true);
const errorMessage = ref('');

const statusLabel: Record<string, string> = {
	pending: 'Pending',
	in_progress: 'In Progress',
	completed: 'Completed',
	cancelled: 'Cancelled',
};

const statusBadgeClass: Record<string, string> = {
	pending: 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
	in_progress: 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
	completed: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
	cancelled: 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
};

const page = usePage<{ auth?: { user?: { name?: string } | null } }>();
const firstName = computed(() => page.props.auth?.user?.name?.split(' ')[0] ?? '');

const greeting = computed(() => {
	const hour = new Date().getHours();

	if (hour < 11) {
		return 'Selamat pagi';
	}

	if (hour < 15) {
		return 'Selamat siang';
	}

	if (hour < 19) {
		return 'Selamat sore';
	}

	return 'Selamat malam';
});

const todayLabel = new Intl.DateTimeFormat('id-ID', {
	weekday: 'long',
	day: 'numeric',
	month: 'long',
	year: 'numeric',
}).format(new Date());

/** Icon-chip tints cycle through the three logo colors. */
const tone = {
	teal: 'bg-brand-teal/12 text-brand-teal',
	slate: 'bg-brand-slate/12 text-brand-slate',
	indigo: 'bg-brand-indigo/12 text-brand-indigo',
	warn: 'bg-amber-500/12 text-amber-600 dark:text-amber-400',
} as const;

const woStatusRows = computed(() => {
	if (!analytics.value) {
		return [];
	}

	const { byStatus, total } = analytics.value.workOrders;
	const safeTotal = Math.max(total, 1);

	return [
		{ label: 'Pending', value: byStatus.pending, bar: 'bg-amber-400' },
		{ label: 'In Progress', value: byStatus.inProgress, bar: 'bg-brand-slate' },
		{ label: 'Completed', value: byStatus.completed, bar: 'bg-brand-teal' },
		{ label: 'Cancelled', value: byStatus.cancelled, bar: 'bg-rose-400' },
	].map((row) => ({ ...row, pct: (row.value / safeTotal) * 100 }));
});

const panelClass = 'rounded-2xl border bg-card p-5 shadow-sm';

const formatNumber = (value: number) => new Intl.NumberFormat('id-ID').format(value ?? 0);

const summaryCards = computed(() => {
	if (!analytics.value) {
		return [];
	}

	const { summary } = analytics.value;

	const cards: Array<{ label: string; value: number; href: string; icon: Component; tone: string }> = [
		{ label: 'Total Supplier', value: summary.totalSuppliers, href: '/suppliers', icon: Truck, tone: tone.teal },
		{ label: 'Total Part', value: summary.totalParts, href: '/parts', icon: Package, tone: tone.slate },
		{ label: 'Work Center', value: summary.totalWorkCenters, href: '/work-centers', icon: Factory, tone: tone.indigo },
		{ label: 'Customer', value: summary.totalCustomers, href: '/sales/customers', icon: Users, tone: tone.teal },
		{ label: 'BOM Aktif', value: summary.totalBoms, href: '/bom', icon: Layers, tone: tone.slate },
		{ label: 'Part Low Stock', value: summary.lowStockItems, href: '/parts/stock', icon: AlertTriangle, tone: tone.warn },
	];

	return cards;
});

const maxMonthlyOrder = computed(() => {
	if (!analytics.value) {
		return 1;
	}

	return Math.max(...analytics.value.customerOrders.monthlyTrend.data, 1);
});

const refreshAnalytics = async () => {
	loading.value = true;
	errorMessage.value = '';

	try {
		const response = await fetch('/api/dashboard/analytics', {
			headers: {
				Accept: 'application/json',
			},
		});

		if (!response.ok) {
			throw new Error('Tidak bisa memuat analytics dashboard.');
		}

		analytics.value = (await response.json()) as DashboardAnalytics;
	} catch (error) {
		errorMessage.value = error instanceof Error ? error.message : 'Terjadi kesalahan saat mengambil data.';
	} finally {
		loading.value = false;
	}
};

onMounted(() => {
	refreshAnalytics();
});
</script>

<template>
	<Head title="Dashboard" />

	<AppLayout :breadcrumbs="breadcrumbs">
		<div class="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-6">
			<!-- Hero -->
			<section class="bg-brand-gradient relative overflow-hidden rounded-2xl p-6 text-white shadow-lg shadow-brand-slate/20 md:p-8">
				<div class="bg-hex-pattern absolute inset-0 opacity-80" aria-hidden="true" />
				<div class="absolute -top-16 -right-10 size-64 rounded-full bg-white/10 blur-3xl" aria-hidden="true" />

				<div class="relative flex flex-wrap items-end justify-between gap-6">
					<div class="max-w-2xl">
						<p class="text-sm font-medium text-white/75">{{ todayLabel }}</p>
						<h1 class="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">
							{{ greeting }}<template v-if="firstName">, {{ firstName }}</template> 👋
						</h1>
						<p class="mt-2 text-sm text-white/80 md:text-base">
							Ringkasan performa modul Procurement, Inventory, Sales, dan Produksi.
						</p>
					</div>

					<Button
						variant="secondary"
						class="border-0 bg-white/15 text-white shadow-none backdrop-blur hover:bg-white/25"
						:disabled="loading"
						@click="refreshAnalytics"
					>
						<RefreshCw :class="{ 'animate-spin': loading }" />
						{{ loading ? 'Memuat...' : 'Refresh Data' }}
					</Button>
				</div>
			</section>

			<div
				v-if="errorMessage"
				class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
			>
				{{ errorMessage }}
			</div>

			<div v-if="loading" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
				<div
					v-for="index in 6"
					:key="index"
					class="h-28 animate-pulse rounded-2xl border bg-muted/50"
				/>
			</div>

			<template v-else-if="analytics">
				<!-- KPI cards -->
				<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
					<Link
						v-for="card in summaryCards"
						:key="card.label"
						:href="card.href"
						class="group relative flex items-center gap-4 overflow-hidden rounded-2xl border bg-card p-5 shadow-sm transition-all hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md"
					>
						<span class="flex size-12 shrink-0 items-center justify-center rounded-xl" :class="card.tone">
							<component :is="card.icon" class="size-6" />
						</span>
						<div class="min-w-0 flex-1">
							<p class="text-xs font-medium tracking-wide text-muted-foreground uppercase">{{ card.label }}</p>
							<p class="mt-1 font-[family-name:var(--font-display)] text-3xl font-semibold tracking-tight">
								{{ formatNumber(card.value) }}
							</p>
						</div>
						<ArrowUpRight
							class="size-4 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100"
						/>
					</Link>
				</div>

				<div class="grid gap-4 lg:grid-cols-2">
					<div :class="panelClass">
						<div class="mb-4 flex items-center justify-between">
							<h3 class="font-semibold">Status Manufacture Order</h3>
							<Link href="/work-orders" class="text-xs font-medium text-primary hover:underline">Lihat Modul</Link>
						</div>

						<div class="grid gap-3 sm:grid-cols-2">
							<div class="rounded-xl bg-brand-teal/8 p-4">
								<p class="text-xs font-medium text-muted-foreground">Total MO</p>
								<p class="mt-1 font-[family-name:var(--font-display)] text-2xl font-semibold text-brand-teal">
									{{ formatNumber(analytics.workOrders.total) }}
								</p>
							</div>
							<div class="rounded-xl bg-brand-indigo/8 p-4">
								<p class="text-xs font-medium text-muted-foreground">Total Sales Order</p>
								<p class="mt-1 font-[family-name:var(--font-display)] text-2xl font-semibold text-brand-indigo">
									{{ formatNumber(analytics.customerOrders.total) }}
								</p>
							</div>
						</div>

						<div class="mt-5 space-y-3.5">
							<div v-for="row in woStatusRows" :key="row.label">
								<div class="mb-1.5 flex items-center justify-between text-sm">
									<span class="text-muted-foreground">{{ row.label }}</span>
									<strong class="font-semibold">{{ formatNumber(row.value) }}</strong>
								</div>
								<div class="h-1.5 overflow-hidden rounded-full bg-muted">
									<div class="h-full rounded-full transition-all" :class="row.bar" :style="{ width: `${row.pct}%` }" />
								</div>
							</div>
						</div>
					</div>

					<div :class="panelClass">
						<div class="mb-4 flex items-center justify-between">
							<h3 class="font-semibold">Tren Customer Order (6 Bulan)</h3>
							<Link href="/sales/customer-orders" class="text-xs font-medium text-primary hover:underline">Lihat Modul</Link>
						</div>

						<div class="flex h-56 items-end gap-3 pt-6">
							<div
								v-for="(value, index) in analytics.customerOrders.monthlyTrend.data"
								:key="analytics.customerOrders.monthlyTrend.labels[index]"
								class="group flex h-full flex-1 flex-col items-center justify-end gap-2"
							>
								<span class="text-xs font-semibold">{{ value }}</span>
								<div
									class="w-full max-w-12 rounded-t-lg bg-gradient-to-t from-brand-teal to-brand-indigo opacity-85 transition-opacity group-hover:opacity-100"
									:style="{ height: `${Math.max((value / maxMonthlyOrder) * 100, 3)}%` }"
								/>
								<span class="text-[11px] whitespace-nowrap text-muted-foreground">
									{{ analytics.customerOrders.monthlyTrend.labels[index] }}
								</span>
							</div>
						</div>
					</div>
				</div>

				<div class="grid gap-4 lg:grid-cols-3">
					<div :class="[panelClass, 'lg:col-span-2']">
						<div class="mb-4 flex items-center justify-between">
							<h3 class="font-semibold">Manufacture Order Terbaru</h3>
							<Link href="/work-orders" class="text-xs font-medium text-primary hover:underline">Lihat Semua</Link>
						</div>

						<div class="-mx-5 overflow-x-auto">
							<table class="w-full text-sm">
								<thead>
									<tr class="border-y bg-muted/50 text-left text-xs font-medium text-muted-foreground">
										<th class="px-5 py-2.5">MO Number</th>
										<th class="px-5 py-2.5">BOM</th>
										<th class="px-5 py-2.5">Status</th>
									</tr>
								</thead>
								<tbody>
									<tr v-if="analytics.workOrders.recentWorkOrders.length === 0">
										<td colspan="3" class="px-5 py-8 text-center text-muted-foreground">Belum ada manufacture order.</td>
									</tr>
									<tr
										v-for="item in analytics.workOrders.recentWorkOrders"
										:key="item.id"
										class="border-b transition-colors last:border-0 hover:bg-muted/40"
									>
										<td class="px-5 py-3 font-mono text-xs font-medium">{{ item.wo_number }}</td>
										<td class="px-5 py-3 text-muted-foreground">{{ item.bom_name }}</td>
										<td class="px-5 py-3">
											<span
												class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
												:class="statusBadgeClass[item.status] ?? 'bg-muted text-foreground'"
											>
												{{ statusLabel[item.status] ?? item.status }}
											</span>
										</td>
									</tr>
								</tbody>
							</table>
						</div>
					</div>

					<div :class="panelClass">
						<h3 class="mb-4 font-semibold">Kondisi Inventory</h3>

						<div class="space-y-2 text-sm">
							<div class="flex items-center justify-between rounded-lg bg-muted/60 px-3 py-2.5">
								<span>Total Item Stok</span>
								<strong>{{ formatNumber(analytics.inventory.total) }}</strong>
							</div>
							<div class="flex items-center justify-between rounded-lg bg-brand-teal/10 px-3 py-2.5 text-brand-teal">
								<span>Material Item</span>
								<strong>{{ formatNumber(analytics.inventory.materialTotal) }}</strong>
							</div>
							<div class="flex items-center justify-between rounded-lg bg-brand-indigo/10 px-3 py-2.5 text-brand-indigo">
								<span>Tool Item</span>
								<strong>{{ formatNumber(analytics.inventory.toolTotal) }}</strong>
							</div>
							<div class="flex items-center justify-between rounded-lg bg-amber-500/10 px-3 py-2.5 text-amber-700 dark:text-amber-400">
								<span>Low Stock</span>
								<strong>{{ formatNumber(analytics.inventory.lowStock) }}</strong>
							</div>
							<div class="flex items-center justify-between rounded-lg bg-brand-slate/10 px-3 py-2.5 text-brand-slate">
								<span>Overstock</span>
								<strong>{{ formatNumber(analytics.inventory.overstock) }}</strong>
							</div>
							<div class="flex items-center justify-between rounded-lg bg-orange-500/10 px-3 py-2.5 text-orange-700 dark:text-orange-400">
								<span>Tool Dipinjam</span>
								<strong>{{ formatNumber(analytics.inventory.activeToolLoans) }}</strong>
							</div>
						</div>

						<Link href="/parts/stock" class="mt-4 inline-flex text-xs font-medium text-primary hover:underline">
							Buka Modul Stock
						</Link>
					</div>
				</div>

				<div class="grid gap-4 lg:grid-cols-3">
					<div :class="panelClass">
						<div class="mb-3 flex items-center justify-between">
							<h3 class="font-semibold">Top Supplier</h3>
							<Link href="/suppliers" class="text-xs font-medium text-primary hover:underline">Lihat Modul</Link>
						</div>

						<ul class="divide-y text-sm">
							<li
								v-for="(supplier, index) in analytics.suppliers.topSuppliers"
								:key="supplier.supplier_name"
								class="flex items-center gap-3 py-2.5"
							>
								<span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-brand-teal/10 text-xs font-semibold text-brand-teal">{{ index + 1 }}</span>
								<span class="min-w-0 flex-1 truncate">{{ supplier.supplier_name }}</span>
								<span class="text-xs text-muted-foreground">{{ supplier.parts_count }} part</span>
							</li>
							<li v-if="analytics.suppliers.topSuppliers.length === 0" class="py-2.5 text-muted-foreground">
								Data supplier belum tersedia.
							</li>
						</ul>
					</div>

					<div :class="panelClass">
						<div class="mb-3 flex items-center justify-between">
							<h3 class="font-semibold">Top Customer</h3>
							<Link href="/sales/customers" class="text-xs font-medium text-primary hover:underline">Lihat Modul</Link>
						</div>

						<ul class="divide-y text-sm">
							<li
								v-for="(customer, index) in analytics.customerOrders.topCustomers"
								:key="customer.customer_name"
								class="flex items-center gap-3 py-2.5"
							>
								<span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-brand-indigo/10 text-xs font-semibold text-brand-indigo">{{ index + 1 }}</span>
								<span class="min-w-0 flex-1 truncate">{{ customer.customer_name }}</span>
								<span class="text-xs text-muted-foreground">{{ customer.orders_count }} order</span>
							</li>
							<li v-if="analytics.customerOrders.topCustomers.length === 0" class="py-2.5 text-muted-foreground">
								Data customer belum tersedia.
							</li>
						</ul>
					</div>

					<div :class="panelClass">
						<div class="mb-3 flex items-center justify-between">
							<h3 class="font-semibold">Top Stock Item</h3>
							<Link href="/parts/stock" class="text-xs font-medium text-primary hover:underline">Lihat Modul</Link>
						</div>

						<ul class="divide-y text-sm">
							<li
								v-for="stock in analytics.inventory.topStockItems"
								:key="`${stock.part_name}-${stock.warehouse}-${stock.inventory_type ?? 'unknown'}`"
								class="py-2.5"
							>
								<div class="flex items-center justify-between gap-3">
									<span class="truncate font-medium">{{ stock.part_name }}</span>
									<span class="font-semibold">{{ formatNumber(stock.quantity) }}</span>
								</div>
								<p class="mt-0.5 text-xs text-muted-foreground">
									{{ stock.warehouse }} • {{ stock.inventory_type === 'tool' ? 'Tool' : 'Material' }}
								</p>
							</li>
							<li v-if="analytics.inventory.topStockItems.length === 0" class="py-2.5 text-muted-foreground">
								Data stock belum tersedia.
							</li>
						</ul>
					</div>
				</div>
			</template>
		</div>
	</AppLayout>
</template>
