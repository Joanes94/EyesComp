<template>
    <AppLayout
        pageTitle="Historique & Suivi des Caisses"
        pageSubtitle="Consultez les sessions ouvertes et clôturées : recettes, ventes, dépenses et écarts de caisse"
    >
        <template #header-actions>
            <div class="flex items-center gap-2">
                <button
                    @click="fetchHistory"
                    class="px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-bold text-xs shadow-xs transition cursor-pointer"
                >
                    ↻ Actualiser
                </button>
                <router-link
                    to="/pos"
                    class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:scale-95 text-white font-bold text-xs shadow-md transition flex items-center gap-1.5"
                >
                    <span>🛒 Ouvrir la Caisse POS</span>
                </router-link>
            </div>
        </template>

        <div class="space-y-6 max-w-7xl mx-auto">
            <!-- ONGLETS PRINCIPAUX : SESSIONS DE CAISSE VS JOURNAL DES TICKETS (VENTES & RETOURS) -->
            <div class="flex items-center gap-2 border-b border-slate-200 pb-3 flex-wrap">
                <button
                    @click="mainTab = 'sessions'"
                    class="px-5 py-2.5 rounded-xl text-sm font-bold transition cursor-pointer flex items-center gap-2"
                    :class="mainTab === 'sessions' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                >
                    <span>🗄️ Sessions de Caisse</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-mono" :class="mainTab === 'sessions' ? 'bg-sky-500 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ pagination.total }}
                    </span>
                </button>
                <button
                    @click="mainTab = 'sales'; fetchSales(1)"
                    class="px-5 py-2.5 rounded-xl text-sm font-bold transition cursor-pointer flex items-center gap-2"
                    :class="mainTab === 'sales' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                >
                    <span>🧾 Journal des Tickets (Ventes & Annulations)</span>
                </button>
            </div>

            <div v-if="mainTab === 'sessions'" class="space-y-6">
            <!-- CARTES KPI GLOBALES SUR LA PÉRIODE -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Sessions de Caisse</p>
                    <div class="flex items-baseline gap-2 mt-2">
                        <span class="text-2xl font-black text-slate-900 font-mono">{{ summary.open_count + summary.closed_count }}</span>
                        <span class="text-xs font-semibold text-emerald-600" v-if="summary.open_count > 0">
                            ({{ summary.open_count }} ouverte{{ summary.open_count > 1 ? 's' : '' }})
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-400 mt-1">{{ summary.closed_count }} session(s) clôturée(s)</p>
                </div>

                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Recettes Ventes</p>
                    <p class="text-xl font-black text-sky-700 mt-2 font-mono">{{ formatCurrency(summary.total_sales_amount) }}</p>
                    <p class="text-[11px] text-slate-400 mt-1">Total encaissé via tickets POS</p>
                </div>

                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Entrées / Apports</p>
                    <p class="text-xl font-black text-emerald-600 mt-2 font-mono">+{{ formatCurrency(summary.total_cash_in) }}</p>
                    <p class="text-[11px] text-slate-400 mt-1">Apports & recouvrements dettes</p>
                </div>

                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Dépenses / Sorties</p>
                    <p class="text-xl font-black text-rose-600 mt-2 font-mono">-{{ formatCurrency(summary.total_cash_out) }}</p>
                    <p class="text-[11px] text-slate-400 mt-1">Prélèvements & frais de caisse</p>
                </div>

                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Écart Net Clôtures</p>
                    <p
                        class="text-xl font-black mt-2 font-mono"
                        :class="summary.total_cash_gap < 0 ? 'text-rose-600' : (summary.total_cash_gap > 0 ? 'text-emerald-600' : 'text-slate-800')"
                    >
                        {{ summary.total_cash_gap > 0 ? '+' : '' }}{{ formatCurrency(summary.total_cash_gap) }}
                    </p>
                    <p class="text-[11px] text-slate-400 mt-1">Différence réel vs théorique</p>
                </div>
            </div>

            <!-- BARRE DE FILTRES -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col lg:flex-row gap-3 items-stretch lg:items-center justify-between">
                <!-- Statut -->
                <div class="flex items-center gap-1.5 flex-wrap">
                    <button
                        @click="filters.status = ''; fetchHistory(1)"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                        :class="filters.status === '' ? 'bg-slate-900 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                    >
                        Toutes
                    </button>
                    <button
                        @click="filters.status = 'open'; fetchHistory(1)"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5"
                        :class="filters.status === 'open' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'"
                    >
                        <span class="w-2 h-2 rounded-full bg-current"></span>
                        <span>Ouvertes</span>
                    </button>
                    <button
                        @click="filters.status = 'closed'; fetchHistory(1)"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                        :class="filters.status === 'closed' ? 'bg-slate-700 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                    >
                        Clôturées
                    </button>
                </div>

                <!-- Période & Recherche -->
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-1.5 text-xs">
                        <span class="text-slate-500 font-semibold">Du</span>
                        <input
                            v-model="filters.date_from"
                            @change="fetchHistory(1)"
                            type="date"
                            class="px-2.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-500"
                        />
                        <span class="text-slate-500 font-semibold">Au</span>
                        <input
                            v-model="filters.date_to"
                            @change="fetchHistory(1)"
                            type="date"
                            class="px-2.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <div class="relative flex-1 sm:w-56">
                        <input
                            v-model="filters.search"
                            @input="handleSearchDebounce"
                            type="text"
                            placeholder="Caissier, note..."
                            class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-500"
                        />
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>

                    <button
                        v-if="hasActiveFilters"
                        @click="resetFilters"
                        class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold cursor-pointer"
                    >
                        Réinitialiser
                    </button>
                </div>
            </div>

            <!-- LISTE DES SESSIONS DE CAISSE -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div v-if="loading" class="p-12 text-center text-slate-500">
                    Chargement de l’historique des caisses...
                </div>

                <div v-else-if="sessions.length === 0" class="p-12 text-center text-slate-500 space-y-3">
                    <span class="text-4xl block">🗄️</span>
                    <p class="font-bold text-slate-700">Aucune session de caisse trouvée</p>
                    <p class="text-xs text-slate-400 max-w-md mx-auto">
                        Ouvrez votre première caisse dans l'écran POS pour suivre vos ventes, dépenses, recettes et bilans de clôture.
                    </p>
                    <router-link
                        to="/pos"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-sm"
                    >
                        <span>🔓 Aller à la Caisse POS</span>
                    </router-link>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                                <th class="py-3 px-4">Session & Statut</th>
                                <th class="py-3 px-4">Ouverture / Clôture</th>
                                <th class="py-3 px-4">Caissier</th>
                                <th class="py-3 px-4 text-right">Fond Initial</th>
                                <th class="py-3 px-4 text-right">Recettes Ventes</th>
                                <th class="py-3 px-4 text-right">Entrées / Dépenses</th>
                                <th class="py-3 px-4 text-right">Solde Caisse / Écart</th>
                                <th class="py-3 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr
                                v-for="s in sessions"
                                :key="s.id"
                                @click="openSessionDetail(s.id)"
                                class="hover:bg-sky-50/40 transition cursor-pointer"
                            >
                                <td class="py-3.5 px-4">
                                    <div class="font-mono font-bold text-slate-900 text-xs">Caisse #{{ s.id }}</div>
                                    <span
                                        v-if="s.status === 'open'"
                                        class="inline-flex items-center gap-1.5 mt-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        Ouverte
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700"
                                    >
                                        🔒 Clôturée
                                    </span>
                                </td>

                                <td class="py-3.5 px-4 text-xs">
                                    <div class="font-semibold text-slate-900">
                                        Ouverte : {{ formatDateTime(s.opened_at) }}
                                    </div>
                                    <div class="text-slate-400 mt-0.5">
                                        {{ s.closed_at ? 'Clôturée : ' + formatDateTime(s.closed_at) : 'En cours d’utilisation' }}
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 text-xs">
                                    <div class="font-bold text-slate-900">{{ s.user?.name || '—' }}</div>
                                    <div class="text-slate-400">{{ s.store?.name || '' }}</div>
                                </td>

                                <td class="py-3.5 px-4 text-right font-mono font-semibold text-slate-700">
                                    {{ formatCurrency(s.opening_amount) }}
                                </td>

                                <td class="py-3.5 px-4 text-right">
                                    <div class="font-mono font-bold text-sky-700">{{ formatCurrency(s.total_sales_amount) }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono">
                                        {{ s.sales_count ?? 0 }} vente(s)
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 text-right text-xs font-mono">
                                    <div class="text-emerald-600 font-bold">+{{ formatCurrency(s.total_cash_in) }}</div>
                                    <div class="text-rose-600 font-bold">-{{ formatCurrency(s.total_cash_out) }}</div>
                                </td>

                                <td class="py-3.5 px-4 text-right">
                                    <div class="font-mono font-bold text-slate-900 text-xs">
                                        Théor. : {{ formatCurrency(s.status === 'closed' ? s.theoretical_amount_cash : s.theoretical_cash) }}
                                    </div>
                                    <div v-if="s.status === 'closed'" class="text-[11px] font-mono mt-0.5">
                                        <span class="text-slate-500">Compté : {{ formatCurrency(s.closing_amount_cash) }}</span>
                                        <span
                                            class="ml-1.5 font-black"
                                            :class="s.cash_gap < 0 ? 'text-rose-600' : (s.cash_gap > 0 ? 'text-emerald-600' : 'text-emerald-700')"
                                        >
                                            ({{ s.cash_gap > 0 ? '+' : '' }}{{ formatCurrency(s.cash_gap) }})
                                        </span>
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 text-right" @click.stop>
                                    <button
                                        @click="openSessionDetail(s.id)"
                                        class="px-3 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 font-bold text-xs transition cursor-pointer"
                                    >
                                        👁️ Consulter
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINATION -->
                <div v-if="pagination.last_page > 1" class="px-4 py-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                    <span>Page {{ pagination.current_page }} sur {{ pagination.last_page }} ({{ pagination.total }} sessions)</span>
                    <div class="flex items-center gap-2">
                        <button
                            @click="fetchHistory(pagination.current_page - 1)"
                            :disabled="pagination.current_page <= 1"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 font-semibold cursor-pointer"
                        >
                            ← Précédent
                        </button>
                        <button
                            @click="fetchHistory(pagination.current_page + 1)"
                            :disabled="pagination.current_page >= pagination.last_page"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 font-semibold cursor-pointer"
                        >
                            Suivant →
                        </button>
                    </div>
                </div>
            </div>
            </div>

            <!-- ONGLET 2 : JOURNAL DES TICKETS (VENTES & ANNULATIONS / RETOURS RG-04) -->
            <div v-else class="space-y-6">
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col lg:flex-row gap-3 items-stretch lg:items-center justify-between">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <button
                            @click="salesFilters.status = ''; fetchSales(1)"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="salesFilters.status === '' ? 'bg-slate-900 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        >
                            Tous les tickets
                        </button>
                        <button
                            @click="salesFilters.status = 'completed'; fetchSales(1)"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="salesFilters.status === 'completed' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'"
                        >
                            ✓ Validés
                        </button>
                        <button
                            @click="salesFilters.status = 'cancelled'; fetchSales(1)"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="salesFilters.status === 'cancelled' ? 'bg-rose-600 text-white shadow-xs' : 'bg-rose-50 text-rose-700 hover:bg-rose-100'"
                        >
                            🚫 Annulés / Retours
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <input
                            v-model="salesFilters.date_from"
                            @change="fetchSales(1)"
                            type="date"
                            class="px-2.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs outline-none focus:ring-2 focus:ring-sky-500"
                        />
                        <input
                            v-model="salesFilters.date_to"
                            @change="fetchSales(1)"
                            type="date"
                            class="px-2.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs outline-none focus:ring-2 focus:ring-sky-500"
                        />
                        <div class="relative flex-1 sm:w-64">
                            <input
                                v-model="salesFilters.search"
                                @input="handleSalesSearchDebounce"
                                type="text"
                                placeholder="N° ticket ou nom client..."
                                class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs outline-none focus:ring-2 focus:ring-sky-500"
                            />
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div v-if="loadingSales" class="p-12 text-center text-slate-500">
                        Chargement des tickets de vente...
                    </div>
                    <div v-else-if="salesList.length === 0" class="p-12 text-center text-slate-500 space-y-2">
                        <span class="text-4xl block">🧾</span>
                        <p class="font-bold text-slate-700">Aucun ticket trouvé</p>
                    </div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                                    <th class="py-3 px-4">N° Ticket & Date</th>
                                    <th class="py-3 px-4">Client & Caissier</th>
                                    <th class="py-3 px-4">Articles</th>
                                    <th class="py-3 px-4">Mode</th>
                                    <th class="py-3 px-4 text-right">Montant</th>
                                    <th class="py-3 px-4 text-center">Statut</th>
                                    <th class="py-3 px-4 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr
                                    v-for="sale in salesList"
                                    :key="sale.id"
                                    class="hover:bg-slate-50/70 transition"
                                    :class="sale.status === 'cancelled' ? 'bg-rose-50/30 opacity-80' : ''"
                                >
                                    <td class="py-3.5 px-4 text-xs">
                                        <div class="font-mono font-bold text-slate-900">#{{ sale.receipt_number }}</div>
                                        <div class="text-slate-400">{{ formatDateTime(sale.created_at) }}</div>
                                    </td>
                                    <td class="py-3.5 px-4 text-xs">
                                        <div class="font-bold text-slate-800">{{ sale.customer?.name || 'Client comptant' }}</div>
                                        <div class="text-slate-400">Par {{ sale.user?.name || '—' }}</div>
                                    </td>
                                    <td class="py-3.5 px-4 text-xs">
                                        <div class="flex flex-wrap gap-1 max-w-xs">
                                            <span
                                                v-for="it in sale.items"
                                                :key="it.id"
                                                class="px-2 py-0.5 rounded bg-slate-100 text-[11px] font-mono text-slate-700"
                                            >
                                                {{ it.quantity }}× {{ it.product?.name }}
                                            </span>
                                        </div>
                                        <div v-if="sale.status === 'cancelled' && sale.cancellation_reason" class="text-[11px] text-rose-700 font-semibold mt-1">
                                            Motif : {{ sale.cancellation_reason }}
                                        </div>
                                    </td>
                                    <td class="py-3.5 px-4 text-xs">
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold uppercase text-[10px]">
                                            {{ formatPaymentMethod(sale.payment_method) }}
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-mono font-black text-sm" :class="sale.status === 'cancelled' ? 'line-through text-rose-500' : 'text-sky-700'">
                                        {{ formatCurrency(sale.total_amount) }}
                                    </td>
                                    <td class="py-3.5 px-4 text-center">
                                        <span
                                            v-if="sale.status === 'completed'"
                                            class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800"
                                        >
                                            ✓ Validé
                                        </span>
                                        <span
                                            v-else
                                            class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800"
                                        >
                                            🚫 Annulé
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-right">
                                        <button
                                            v-if="sale.status === 'completed' && authStore.hasPermission('sales.cancel')"
                                            @click="openCancelSaleModal(sale)"
                                            class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-xs transition cursor-pointer"
                                            title="Annuler cette vente et remettre les articles en stock (RG-04)"
                                        >
                                            🚫 Annuler
                                        </button>
                                        <span v-else-if="sale.status === 'cancelled'" class="text-[11px] text-slate-400">
                                            Par {{ sale.cancelled_by?.name || 'Gérant' }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="salesPagination.last_page > 1" class="px-4 py-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                        <span>Page {{ salesPagination.current_page }} sur {{ salesPagination.last_page }} ({{ salesPagination.total }} tickets)</span>
                        <div class="flex items-center gap-2">
                            <button
                                @click="fetchSales(salesPagination.current_page - 1)"
                                :disabled="salesPagination.current_page <= 1"
                                class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 font-semibold cursor-pointer"
                            >
                                ← Précédent
                            </button>
                            <button
                                @click="fetchSales(salesPagination.current_page + 1)"
                                :disabled="salesPagination.current_page >= salesPagination.last_page"
                                class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-40 font-semibold cursor-pointer"
                            >
                                Suivant →
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL RAPPORT DÉTAILLÉ D'UNE SESSION DE CAISSE (RAPPORT Z / AUDIT) -->
        <div v-if="showDetailModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/70 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-4xl w-full shadow-2xl max-h-[92vh] flex flex-col overflow-hidden">
                <!-- En-tête modal -->
                <div class="p-6 border-b border-slate-100 flex items-start justify-between shrink-0 bg-slate-50/70">
                    <div v-if="detailLoading" class="text-sm font-bold text-slate-500">
                        Chargement des détails de la caisse...
                    </div>
                    <div v-else-if="selectedSession" class="space-y-1">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h3 class="text-xl font-black text-slate-900">Rapport de Caisse #{{ selectedSession.id }}</h3>
                            <span
                                v-if="selectedSession.status === 'open'"
                                class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800"
                            >
                                ● Session Ouverte
                            </span>
                            <span
                                v-else
                                class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-200 text-slate-800"
                            >
                                🔒 Clôturée
                            </span>
                        </div>
                        <p class="text-xs text-slate-500">
                            Boutique : <strong class="text-slate-700">{{ selectedSession.store?.name }}</strong> •
                            Caissier : <strong class="text-slate-700">{{ selectedSession.user?.name }}</strong> •
                            Ouverte le <strong>{{ formatDateTime(selectedSession.opened_at) }}</strong>
                            <span v-if="selectedSession.closed_at"> • Clôturée le <strong>{{ formatDateTime(selectedSession.closed_at) }}</strong></span>
                        </p>
                    </div>

                    <button @click="showDetailModal = false" class="text-slate-400 hover:text-slate-700 text-xl font-bold cursor-pointer p-1">✕</button>
                </div>

                <!-- Corps scrollable -->
                <div v-if="selectedSession && !detailLoading" class="flex-1 overflow-y-auto p-6 space-y-6">
                    <!-- BLOC RÉCAPITULATIF FINANCIER (RECETTES & TIROIR-CAISSE) -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Panel 1 : Recettes par mode de paiement -->
                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5 text-xs">
                            <h4 class="font-black text-slate-800 uppercase tracking-wider text-[11px] border-b border-slate-200 pb-2">
                                📊 Ventilation des Recettes (Ventes POS)
                            </h4>
                            <div class="flex justify-between">
                                <span class="text-slate-600">💵 Ventes en Espèces :</span>
                                <strong class="font-mono text-slate-900">{{ formatCurrency(selectedSession.total_cash_sales) }}</strong>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-600">📱 Ventes Mobile Money :</span>
                                <strong class="font-mono text-amber-700">{{ formatCurrency(selectedSession.total_momo_sales) }}</strong>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-600">💳 Ventes par Carte :</span>
                                <strong class="font-mono text-slate-900">{{ formatCurrency(selectedSession.total_card_sales) }}</strong>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-600">🤝 Ventes à Crédit (Dettes) :</span>
                                <strong class="font-mono text-indigo-700">{{ formatCurrency(selectedSession.total_credit_sales) }}</strong>
                            </div>
                            <div class="flex justify-between pt-2 border-t border-slate-200 text-sm">
                                <span class="font-bold text-slate-900">Total Chiffre d’Affaires :</span>
                                <strong class="font-mono font-black text-sky-700">{{ formatCurrency(selectedSession.total_sales_amount) }}</strong>
                            </div>
                        </div>

                        <!-- Panel 2 : Bilan du Tiroir-Caisse (Espèces) -->
                        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5 text-xs">
                            <h4 class="font-black text-slate-800 uppercase tracking-wider text-[11px] border-b border-slate-200 pb-2">
                                💼 Contrôle du Tiroir-Caisse (Espèces)
                            </h4>
                            <div class="flex justify-between">
                                <span class="text-slate-600">Fond de caisse initial :</span>
                                <strong class="font-mono text-slate-900">{{ formatCurrency(selectedSession.opening_amount) }}</strong>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-600">+ Ventes en Espèces :</span>
                                <strong class="font-mono text-slate-900">+{{ formatCurrency(selectedSession.total_cash_sales) }}</strong>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-emerald-700 font-semibold">+ Entrées / Apports / Recouvrements :</span>
                                <strong class="font-mono text-emerald-700">+{{ formatCurrency(selectedSession.total_cash_in) }}</strong>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-rose-700 font-semibold">- Dépenses / Sorties de caisse :</span>
                                <strong class="font-mono text-rose-700">-{{ formatCurrency(selectedSession.total_cash_out) }}</strong>
                            </div>
                            <div class="flex justify-between pt-2 border-t border-slate-200 text-sm">
                                <span class="font-bold text-slate-900">Solde Théorique Caisse :</span>
                                <strong class="font-mono font-black text-slate-900">
                                    {{ formatCurrency(selectedSession.status === 'closed' ? selectedSession.theoretical_amount_cash : selectedSession.theoretical_cash) }}
                                </strong>
                            </div>
                            <div v-if="selectedSession.status === 'closed'" class="flex justify-between text-xs pt-1">
                                <span class="text-slate-600">Espèces réelles comptées à la clôture :</span>
                                <strong class="font-mono text-slate-900">{{ formatCurrency(selectedSession.closing_amount_cash) }}</strong>
                            </div>
                            <div v-if="selectedSession.status === 'closed'" class="flex justify-between text-xs">
                                <span class="font-bold text-slate-700">Écart de caisse constaté :</span>
                                <strong
                                    class="font-mono font-black"
                                    :class="selectedSession.cash_gap < 0 ? 'text-rose-600' : (selectedSession.cash_gap > 0 ? 'text-emerald-600' : 'text-emerald-700')"
                                >
                                    {{ selectedSession.cash_gap > 0 ? '+' : '' }}{{ formatCurrency(selectedSession.cash_gap) }}
                                    {{ selectedSession.cash_gap === 0 ? '(Conforme)' : (selectedSession.cash_gap < 0 ? '(Manquant)' : '(Excédent)') }}
                                </strong>
                            </div>
                        </div>
                    </div>

                    <!-- Notes éventuelles -->
                    <div v-if="selectedSession.notes" class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                        <strong class="block uppercase text-[10px] tracking-wider text-amber-700 mb-0.5">Notes de session :</strong>
                        <p class="whitespace-pre-line">{{ selectedSession.notes }}</p>
                    </div>

                    <!-- ONGLETS DE CONSULTATION DÉTAILLÉE -->
                    <div>
                        <div class="flex items-center gap-2 border-b border-slate-200 pb-2.5 mb-4 flex-wrap">
                            <button
                                @click="detailTab = 'movements'"
                                class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5"
                                :class="detailTab === 'movements' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                            >
                                <span>⇄ Dépenses & Entrées</span>
                                <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-white/20 font-mono">{{ selectedSession.movements?.length || 0 }}</span>
                            </button>

                            <button
                                @click="detailTab = 'sales'"
                                class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5"
                                :class="detailTab === 'sales' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                            >
                                <span>🧾 Ventes réalisées</span>
                                <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-white/20 font-mono">{{ selectedSession.sales?.length || 0 }}</span>
                            </button>

                            <button
                                @click="detailTab = 'debts'"
                                class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5"
                                :class="detailTab === 'debts' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                            >
                                <span>💰 Recouvrements Dettes</span>
                                <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-white/20 font-mono">{{ selectedSession.customer_payments?.length || 0 }}</span>
                            </button>
                        </div>

                        <!-- TAB 1 : MOUVEMENTS (DÉPENSES & RECETTES EXCEPTIONNELLES) -->
                        <div v-if="detailTab === 'movements'">
                            <div v-if="!selectedSession.movements?.length" class="p-8 text-center text-xs text-slate-400 bg-slate-50 rounded-2xl">
                                Aucune dépense ni entrée exceptionnelle enregistrée durant cette session.
                            </div>
                            <div v-else class="space-y-2">
                                <div
                                    v-for="m in selectedSession.movements"
                                    :key="m.id"
                                    class="p-3.5 rounded-xl border flex items-center justify-between text-xs"
                                    :class="m.type === 'in' ? 'bg-emerald-50/40 border-emerald-200' : 'bg-rose-50/40 border-rose-200'"
                                >
                                    <div class="space-y-0.5">
                                        <div class="flex items-center gap-2">
                                            <span
                                                class="px-2 py-0.5 rounded font-bold text-[10px] uppercase"
                                                :class="m.type === 'in' ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'"
                                            >
                                                {{ m.type === 'in' ? 'Recette / Entrée' : 'Dépense / Sortie' }}
                                            </span>
                                            <strong class="text-slate-900 text-sm">{{ m.reason }}</strong>
                                        </div>
                                        <p v-if="m.notes" class="text-slate-600">{{ m.notes }}</p>
                                        <p class="text-[11px] text-slate-400">
                                            {{ formatDateTime(m.created_at) }} • Par {{ m.user?.name || 'Caissier' }}
                                        </p>
                                    </div>
                                    <div
                                        class="text-base font-black font-mono shrink-0"
                                        :class="m.type === 'in' ? 'text-emerald-700' : 'text-rose-700'"
                                    >
                                        {{ m.type === 'in' ? '+' : '-' }}{{ formatCurrency(m.amount) }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 2 : VENTES DE LA SESSION -->
                        <div v-else-if="detailTab === 'sales'">
                            <div v-if="!selectedSession.sales?.length" class="p-8 text-center text-xs text-slate-400 bg-slate-50 rounded-2xl">
                                Aucune vente enregistrée sur cette session.
                            </div>
                            <div v-else class="space-y-2.5">
                                <div
                                    v-for="sale in selectedSession.sales"
                                    :key="sale.id"
                                    class="p-3.5 rounded-xl border space-y-2 text-xs"
                                    :class="sale.status === 'cancelled' ? 'border-rose-200 bg-rose-50/40 opacity-85' : 'border-slate-200 bg-white'"
                                >
                                    <div class="flex items-center justify-between flex-wrap gap-2">
                                        <div>
                                            <span class="font-mono font-bold text-slate-900 text-sm">#{{ sale.receipt_number }}</span>
                                            <span class="text-slate-400 ml-2">{{ formatDateTime(sale.created_at) }}</span>
                                            <span v-if="sale.customer" class="ml-2 px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">
                                                Client : {{ sale.customer.name }}
                                            </span>
                                            <span v-if="sale.status === 'cancelled'" class="ml-2 px-2 py-0.5 rounded bg-rose-600 text-white font-bold uppercase text-[10px]">
                                                🚫 Annulé
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold uppercase text-[10px]">
                                                {{ formatPaymentMethod(sale.payment_method) }}
                                            </span>
                                            <strong
                                                class="font-mono font-black text-sm"
                                                :class="sale.status === 'cancelled' ? 'line-through text-rose-500' : 'text-sky-700'"
                                            >
                                                {{ formatCurrency(sale.total_amount) }}
                                            </strong>
                                            <button
                                                v-if="sale.status === 'completed' && authStore.hasPermission('sales.cancel')"
                                                @click="openCancelSaleModal(sale)"
                                                class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-[11px] cursor-pointer"
                                            >
                                                🚫 Annuler
                                            </button>
                                        </div>
                                    </div>

                                    <div v-if="sale.status === 'cancelled' && sale.cancellation_reason" class="text-[11px] text-rose-700 font-semibold">
                                        Motif d'annulation : {{ sale.cancellation_reason }}
                                    </div>

                                    <!-- Lignes de produits du ticket -->
                                    <div v-if="sale.items?.length" class="pt-2 border-t border-slate-100 flex flex-wrap gap-1.5">
                                        <span
                                            v-for="it in sale.items"
                                            :key="it.id"
                                            class="px-2 py-0.5 rounded bg-slate-50 border border-slate-200/80 text-[11px] text-slate-600 font-mono"
                                        >
                                            {{ it.quantity }}× {{ it.product?.name || 'Article' }} ({{ formatCurrency(it.total_price) }})
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 3 : REMBOURSEMENTS DETTES PERÇUS -->
                        <div v-else-if="detailTab === 'debts'">
                            <div v-if="!selectedSession.customer_payments?.length" class="p-8 text-center text-xs text-slate-400 bg-slate-50 rounded-2xl">
                                Aucun remboursement de dette client encaissé dans cette session.
                            </div>
                            <div v-else class="space-y-2">
                                <div
                                    v-for="cp in selectedSession.customer_payments"
                                    :key="cp.id"
                                    class="p-3.5 rounded-xl border border-emerald-200 bg-emerald-50/30 flex items-center justify-between text-xs"
                                >
                                    <div>
                                        <span class="font-mono font-bold text-emerald-800">#{{ cp.payment_number }}</span>
                                        <strong class="text-slate-900 ml-2">{{ cp.customer?.name }}</strong>
                                        <span class="text-slate-400 block mt-0.5">
                                            {{ formatDateTime(cp.created_at) }} • {{ formatPaymentMethod(cp.payment_method) }}
                                        </span>
                                    </div>
                                    <strong class="font-mono font-black text-emerald-700 text-sm">+{{ formatCurrency(cp.amount) }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pied du modal -->
                <div class="p-4 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2 shrink-0">
                    <button
                        @click="printReport"
                        class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-bold text-xs cursor-pointer shadow-xs flex items-center gap-1.5"
                    >
                        <span>🖨️ Imprimer Rapport</span>
                    </button>
                    <button
                        @click="showDetailModal = false"
                        class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-xs cursor-pointer"
                    >
                        Fermer
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL ANNULATION / RETOUR DE VENTE (RG-04) -->
        <div v-if="showCancelSaleModal && saleToCancel" class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/75 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-rose-700">🚫 Annuler la Vente (Retour RG-04)</h3>
                        <p class="text-xs text-slate-400 font-mono">Ticket #{{ saleToCancel.receipt_number }}</p>
                    </div>
                    <button @click="showCancelSaleModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-xs text-rose-900 space-y-1">
                    <div class="flex justify-between">
                        <span>Montant du ticket :</span>
                        <strong class="font-mono text-sm">{{ formatCurrency(saleToCancel.total_amount) }}</strong>
                    </div>
                    <div class="text-[11px] text-rose-700 pt-1">
                        ℹ️ Le ticket restera tracé comme <strong>Annulé</strong>, les articles seront automatiquement remis en stock et les règlements (caisse/crédit) seront inversés.
                    </div>
                </div>

                <form @submit.prevent="submitCancelSale" class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Motif de l'annulation *</label>
                        <input
                            v-model="cancelReason"
                            required
                            minlength="3"
                            type="text"
                            placeholder="Ex: Erreur de saisie, retour client, échange..."
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-rose-500"
                        />
                        <div class="flex flex-wrap gap-1.5 mt-2">
                            <button
                                v-for="preset in cancelPresets"
                                :key="preset"
                                type="button"
                                @click="cancelReason = preset"
                                class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-[11px] font-semibold cursor-pointer"
                            >
                                {{ preset }}
                            </button>
                        </div>
                    </div>

                    <div v-if="cancelError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                        {{ cancelError }}
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showCancelSaleModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Retour
                        </button>
                        <button
                            type="submit"
                            :disabled="cancellingSale || cancelReason.trim().length < 3"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-500 text-white cursor-pointer shadow-md disabled:opacity-50"
                        >
                            {{ cancellingSale ? 'Annulation...' : 'Confirmer l’Annulation' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import AppLayout from '../layouts/AppLayout.vue';
import { useAuthStore } from '../stores/auth';
import api from '../api';

const authStore = useAuthStore();
const mainTab = ref('sessions');

const sessions = ref([]);
const loading = ref(false);
const summary = reactive({
    open_count: 0,
    closed_count: 0,
    total_sales_amount: 0,
    total_cash_in: 0,
    total_cash_out: 0,
    total_cash_gap: 0,
});
const pagination = reactive({
    current_page: 1,
    last_page: 1,
    total: 0,
});

const filters = reactive({
    status: '',
    date_from: '',
    date_to: '',
    search: '',
});

const hasActiveFilters = computed(() => {
    return filters.status !== '' || filters.date_from !== '' || filters.date_to !== '' || filters.search !== '';
});

// Modal Détail Session
const showDetailModal = ref(false);
const detailLoading = ref(false);
const selectedSession = ref(null);
const detailTab = ref('movements');

// Journal des Tickets (Ventes & Annulations)
const salesList = ref([]);
const loadingSales = ref(false);
const salesPagination = reactive({
    current_page: 1,
    last_page: 1,
    total: 0,
});
const salesFilters = reactive({
    status: '',
    date_from: '',
    date_to: '',
    search: '',
});

// Modal Annulation de Vente
const showCancelSaleModal = ref(false);
const saleToCancel = ref(null);
const cancelReason = ref('');
const cancellingSale = ref(false);
const cancelError = ref('');
const cancelPresets = [
    'Erreur de saisie caissier',
    'Retour client / Échange',
    'Article défectueux',
    'Annulation commande client',
];

const fetchHistory = async (page = 1) => {
    loading.value = true;
    try {
        const res = await api.get('/cash-sessions/history', {
            params: {
                store_id: authStore.currentStore?.id,
                page,
                status: filters.status || undefined,
                date_from: filters.date_from || undefined,
                date_to: filters.date_to || undefined,
                search: filters.search || undefined,
            },
        });

        const paginated = res.data.data;
        sessions.value = paginated.data || [];
        pagination.current_page = paginated.current_page || 1;
        pagination.last_page = paginated.last_page || 1;
        pagination.total = paginated.total || 0;

        if (res.data.summary) {
            Object.assign(summary, res.data.summary);
        }
    } catch (e) {
        console.error('Erreur chargement historique des caisses', e);
    } finally {
        loading.value = false;
    }
};

let searchTimer = null;
const handleSearchDebounce = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        fetchHistory(1);
    }, 300);
};

const resetFilters = () => {
    filters.status = '';
    filters.date_from = '';
    filters.date_to = '';
    filters.search = '';
    fetchHistory(1);
};

const openSessionDetail = async (sessionId) => {
    showDetailModal.value = true;
    detailLoading.value = true;
    selectedSession.value = null;
    detailTab.value = 'movements';
    try {
        const res = await api.get(`/cash-sessions/${sessionId}`);
        selectedSession.value = res.data.data;
    } catch (e) {
        console.error('Erreur chargement détail session', e);
    } finally {
        detailLoading.value = false;
    }
};

const fetchSales = async (page = 1) => {
    loadingSales.value = true;
    try {
        const res = await api.get('/sales', {
            params: {
                store_id: authStore.currentStore?.id,
                page,
                status: salesFilters.status || undefined,
                date_from: salesFilters.date_from || undefined,
                date_to: salesFilters.date_to || undefined,
                search: salesFilters.search || undefined,
            },
        });
        const paginated = res.data.data;
        salesList.value = paginated.data || [];
        salesPagination.current_page = paginated.current_page || 1;
        salesPagination.last_page = paginated.last_page || 1;
        salesPagination.total = paginated.total || 0;
    } catch (e) {
        console.error('Erreur chargement tickets de vente', e);
    } finally {
        loadingSales.value = false;
    }
};

let salesSearchTimer = null;
const handleSalesSearchDebounce = () => {
    clearTimeout(salesSearchTimer);
    salesSearchTimer = setTimeout(() => {
        fetchSales(1);
    }, 300);
};

const openCancelSaleModal = (sale) => {
    saleToCancel.value = sale;
    cancelReason.value = '';
    cancelError.value = '';
    showCancelSaleModal.value = true;
};

const submitCancelSale = async () => {
    if (!saleToCancel.value) return;
    cancellingSale.value = true;
    cancelError.value = '';
    try {
        await api.post(`/sales/${saleToCancel.value.id}/cancel`, {
            reason: cancelReason.value,
        });
        showCancelSaleModal.value = false;
        await fetchHistory(pagination.current_page);
        if (mainTab.value === 'sales') {
            await fetchSales(salesPagination.current_page);
        }
        if (showDetailModal.value && selectedSession.value) {
            await openSessionDetail(selectedSession.value.id);
        }
    } catch (err) {
        if (err.response?.data?.errors) {
            cancelError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            cancelError.value = err.response?.data?.message || 'Erreur lors de l’annulation.';
        }
    } finally {
        cancellingSale.value = false;
    }
};

const printReport = () => {
    window.print();
};

const formatCurrency = (val) => {
    if (val === null || val === undefined) return '0 FCFA';
    return Number(val).toLocaleString('fr-FR') + ' FCFA';
};

const formatDateTime = (isoStr) => {
    if (!isoStr) return '';
    return new Date(isoStr).toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const formatPaymentMethod = (method) => {
    const map = {
        cash: 'Espèces',
        momo_mtn: 'MTN MoMo',
        momo_moov: 'Moov Money',
        momo_wave: 'Wave',
        momo_celtiis: 'Celtiis Cash',
        card: 'Carte',
        credit: 'Crédit',
        mixed: 'Mixte',
        bank_transfer: 'Virement',
        cheque: 'Chèque',
    };
    return map[method] || method;
};

onMounted(() => {
    fetchHistory();
});
</script>
