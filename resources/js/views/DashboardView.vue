<template>
    <AppLayout
        pageTitle="Tableau de bord Propriétaire"
        :pageSubtitle="'Pilotage KPI temps réel — ' + (authStore.tenant?.name || 'EyesComp')"
    >
        <template #header-actions>
            <div class="flex items-center gap-2 flex-wrap">
                <!-- Sélecteur de Boutique (si multi-boutiques) -->
                <select
                    v-if="stores.length > 1"
                    v-model="selectedStoreId"
                    @change="fetchDashboard"
                    class="px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-500"
                >
                    <option :value="null">🏢 Toutes les boutiques</option>
                    <option v-for="st in stores" :key="st.id" :value="st.id">
                        🏪 {{ st.name }}
                    </option>
                </select>

                <button
                    @click="fetchDashboard"
                    :disabled="loading"
                    class="px-3 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-bold text-xs shadow-2xs transition cursor-pointer disabled:opacity-50"
                    title="Actualiser les indicateurs"
                >
                    <span :class="{ 'animate-spin inline-block': loading }">↻</span> Actualiser
                </button>

                <router-link
                    to="/pos"
                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:scale-95 text-white font-bold text-xs shadow-md transition flex items-center gap-1.5"
                >
                    <span>🛒 Caisse POS</span>
                </router-link>
            </div>
        </template>

        <div class="max-w-7xl mx-auto space-y-6">
            <!-- HERO EXECUTIF + MATRICE MULTI-PÉRIODES (JOUR / SEMAINE / MOIS / ANNÉE / GÉNÉRAL) -->
            <div class="bg-gradient-to-br from-slate-900 via-slate-900 to-sky-950 rounded-3xl p-5 sm:p-6 text-white shadow-xl border border-slate-800 space-y-5">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-2.5 py-0.5 rounded-full bg-sky-500/20 border border-sky-400/30 text-sky-300 text-[11px] font-bold uppercase tracking-wider">
                                Vue Exécutive KPI
                            </span>
                            <span
                                v-if="snapshot.open_sessions_count > 0"
                                class="px-2.5 py-0.5 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 text-[11px] font-bold flex items-center gap-1.5"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                {{ snapshot.open_sessions_count }} caisse(s) ouverte(s)
                            </span>
                            <span
                                v-else
                                class="px-2.5 py-0.5 rounded-full bg-slate-800 border border-slate-700 text-slate-400 text-[11px] font-semibold"
                            >
                                Aucune caisse ouverte
                            </span>
                        </div>
                        <h2 class="text-xl sm:text-2xl font-black tracking-tight">
                            Bonjour, {{ authStore.user?.name }} 👋
                        </h2>
                        <p class="text-slate-400 text-xs">
                            Synthèse financière pour <strong class="text-slate-200">{{ selectedStoreName }}</strong> • Devise : <span class="font-mono text-sky-400">{{ currencyLabel }}</span>
                        </p>
                    </div>

                    <!-- Onglets de période active -->
                    <div class="flex items-center gap-1 bg-slate-950/70 p-1 rounded-2xl border border-slate-800 self-start md:self-auto flex-wrap">
                        <button
                            v-for="tab in periodTabs"
                            :key="tab.key"
                            @click="selectPeriod(tab.key)"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="activePeriod === tab.key
                                ? 'bg-sky-600 text-white shadow-sm shadow-sky-500/30'
                                : 'text-slate-400 hover:text-white hover:bg-slate-800/70'"
                        >
                            {{ tab.shortLabel }}
                        </button>
                    </div>
                </div>

                <!-- MATRICE COMPARATIVE DES 5 PÉRIODES -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <button
                        v-for="tab in periodTabs"
                        :key="'card-' + tab.key"
                        @click="selectPeriod(tab.key)"
                        type="button"
                        class="text-left p-4 rounded-2xl border transition cursor-pointer relative overflow-hidden group"
                        :class="activePeriod === tab.key
                            ? 'bg-sky-500/15 border-sky-400/70 ring-1 ring-sky-400/40 shadow-lg shadow-sky-950/50'
                            : 'bg-slate-950/50 border-slate-800 hover:border-slate-700 hover:bg-slate-900/80'"
                    >
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[11px] font-bold uppercase tracking-wider" :class="activePeriod === tab.key ? 'text-sky-300' : 'text-slate-400'">
                                {{ tab.title }}
                            </span>
                            <span
                                v-if="periods[tab.key]?.growth_percent !== null && periods[tab.key]?.growth_percent !== undefined"
                                class="text-[10px] font-mono font-bold px-1.5 py-0.5 rounded-md"
                                :class="periods[tab.key].growth_percent > 0
                                    ? 'bg-emerald-500/20 text-emerald-300'
                                    : (periods[tab.key].growth_percent < 0 ? 'bg-rose-500/20 text-rose-300' : 'bg-slate-800 text-slate-400')"
                            >
                                {{ periods[tab.key].growth_percent > 0 ? '+' : '' }}{{ periods[tab.key].growth_percent }}%
                            </span>
                            <span v-else class="text-[10px] font-mono px-1.5 py-0.5 rounded-md bg-indigo-500/20 text-indigo-300">
                                Global
                            </span>
                        </div>

                        <div class="mt-2 text-lg font-black font-mono text-white truncate">
                            {{ formatCurrency(periods[tab.key]?.revenue || 0) }}
                        </div>

                        <div class="mt-2 pt-2 border-t border-slate-800/80 flex items-center justify-between text-[11px] text-slate-400 font-mono">
                            <span>{{ periods[tab.key]?.tickets_count || 0 }} ticket(s)</span>
                            <span v-if="canViewMargins" class="text-emerald-400 font-semibold">
                                Marge: {{ formatCompactCurrency(periods[tab.key]?.gross_margin || 0) }}
                            </span>
                        </div>
                    </button>
                </div>
            </div>

            <!-- SECTION 2 : KPI DÉTAILLÉS DE LA PÉRIODE SÉLECTIONNÉE -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-black uppercase tracking-wider text-slate-700 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-sky-600"></span>
                        <span>Analyse détaillée — {{ activeDetails.label || 'Période en cours' }}</span>
                    </h3>
                    <span class="text-xs text-slate-400 font-medium">
                        Cliquez sur une période ci-dessus pour comparer
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <!-- KPI 1 : CA & Panier Moyen -->
                    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Chiffre d’Affaires</span>
                            <span class="w-8 h-8 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center text-base">💵</span>
                        </div>
                        <div class="mt-3">
                            <p class="text-2xl font-black text-slate-900 font-mono">{{ formatCurrency(currentPeriodData.revenue) }}</p>
                            <div class="flex items-center justify-between text-xs mt-1.5">
                                <span class="text-slate-500">Panier moyen : <strong class="font-mono text-slate-700">{{ formatCurrency(currentPeriodData.average_basket) }}</strong></span>
                                <span class="font-mono font-bold text-sky-700">{{ currentPeriodData.tickets_count }} vente(s)</span>
                            </div>
                        </div>
                    </div>

                    <!-- KPI 2 : Marge Brute & Bénéfice Estimé (Propriétaire / Gérant) -->
                    <div v-if="canViewMargins" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Marge Brute Réalisée</span>
                            <span class="px-2 py-0.5 rounded-lg bg-emerald-50 text-emerald-700 font-mono font-bold text-xs">
                                {{ currentPeriodData.margin_rate ?? 0 }}%
                            </span>
                        </div>
                        <div class="mt-3">
                            <p class="text-2xl font-black text-emerald-600 font-mono">{{ formatCurrency(currentPeriodData.gross_margin) }}</p>
                            <div class="text-xs text-slate-500 mt-1.5">
                                Résultat net (après dépenses caisse) :
                                <strong
                                    class="font-mono"
                                    :class="(currentPeriodData.net_profit_estimate || 0) >= 0 ? 'text-emerald-700' : 'text-rose-600'"
                                >
                                    {{ formatCurrency(currentPeriodData.net_profit_estimate) }}
                                </strong>
                            </div>
                        </div>
                    </div>

                    <!-- KPI 2 alternatif pour Caissier -->
                    <div v-else class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Tickets Encaissés</span>
                            <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-base">🧾</span>
                        </div>
                        <div class="mt-3">
                            <p class="text-2xl font-black text-emerald-600 font-mono">{{ currentPeriodData.tickets_count }}</p>
                            <p class="text-xs text-slate-500 mt-1.5">Ventes finalisées sur la période</p>
                        </div>
                    </div>

                    <!-- KPI 3 : Approvisionnements & Dépenses -->
                    <router-link to="/purchases" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs hover:border-sky-300 transition flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Achats & Dépenses</span>
                            <span class="text-xs font-bold text-sky-600">Détails →</span>
                        </div>
                        <div class="mt-3">
                            <p class="text-2xl font-black text-slate-900 font-mono">{{ formatCurrency(currentPeriodData.purchases_total) }}</p>
                            <div class="flex items-center justify-between text-xs mt-1.5">
                                <span class="text-slate-500">{{ currentPeriodData.purchases_count }} bon(s) d’achat</span>
                                <span class="text-rose-600 font-mono font-bold">Frais caisse : -{{ formatCurrency(currentPeriodData.cash_expenses) }}</span>
                            </div>
                        </div>
                    </router-link>

                    <!-- KPI 4 : Recouvrements Dettes Clients -->
                    <router-link to="/customers" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs hover:border-emerald-300 transition flex flex-col justify-between">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Recouvrements Dettes</span>
                            <span class="text-xs font-bold text-emerald-600">Clients →</span>
                        </div>
                        <div class="mt-3">
                            <p class="text-2xl font-black text-emerald-600 font-mono">+{{ formatCurrency(currentPeriodData.debt_collections) }}</p>
                            <p class="text-xs text-slate-500 mt-1.5">Remboursements encaissés sur la période</p>
                        </div>
                    </router-link>
                </div>
            </div>

            <!-- SECTION 3 : GRAPHIQUE D'ÉVOLUTION + RÉPARTITION PAR MODE DE PAIEMENT -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- GRAPHIQUE INTERACTIF SVG -->
                <div class="lg:col-span-2 bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col justify-between">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                        <div>
                            <h3 class="text-sm font-black text-slate-900 uppercase tracking-wider">
                                📈 Courbe d’Activité — {{ activeDetails.label }}
                            </h3>
                            <p class="text-xs text-slate-400 mt-0.5">
                                Survolez une barre pour voir le détail exact en FCFA
                            </p>
                        </div>

                        <div class="flex items-center gap-1 bg-slate-100 p-1 rounded-xl text-xs">
                            <button
                                @click="chartMetric = 'revenue'"
                                class="px-2.5 py-1 rounded-lg font-bold transition cursor-pointer"
                                :class="chartMetric === 'revenue' ? 'bg-white text-sky-700 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                            >
                                Ventes (CA)
                            </button>
                            <button
                                v-if="canViewMargins"
                                @click="chartMetric = 'margin'"
                                class="px-2.5 py-1 rounded-lg font-bold transition cursor-pointer"
                                :class="chartMetric === 'margin' ? 'bg-white text-emerald-700 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                            >
                                Marge Brute
                            </button>
                            <button
                                @click="chartMetric = 'purchases'"
                                class="px-2.5 py-1 rounded-lg font-bold transition cursor-pointer"
                                :class="chartMetric === 'purchases' ? 'bg-white text-amber-700 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                            >
                                Achats
                            </button>
                        </div>
                    </div>

                    <!-- ZONE GRAPHIQUE SVG -->
                    <div class="relative">
                        <!-- Tooltip flottant survol -->
                        <div
                            v-if="hoveredPoint"
                            class="mb-3 px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs flex items-center justify-between flex-wrap gap-3 shadow-md"
                        >
                            <span class="font-bold text-sky-300">{{ hoveredPoint.label }}</span>
                            <div class="flex items-center gap-4 font-mono">
                                <span>CA : <strong class="text-white">{{ formatCurrency(hoveredPoint.revenue) }}</strong></span>
                                <span v-if="canViewMargins">Marge : <strong class="text-emerald-400">{{ formatCurrency(hoveredPoint.margin) }}</strong></span>
                                <span>Achats : <strong class="text-amber-300">{{ formatCurrency(hoveredPoint.purchases) }}</strong></span>
                                <span class="text-slate-400">{{ hoveredPoint.tickets }} ticket(s)</span>
                            </div>
                        </div>
                        <div v-else class="mb-3 px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-100 text-xs text-slate-500 flex items-center justify-between">
                            <span>Pic sur la période : <strong class="font-mono text-slate-800">{{ formatCurrency(chartMaxValue) }}</strong></span>
                            <span class="font-mono text-[11px]">{{ chartPoints.length }} points de mesure</span>
                        </div>

                        <div class="w-full overflow-x-auto pb-1">
                            <svg viewBox="0 0 720 230" class="w-full h-56 min-w-[460px] select-none">
                                <defs>
                                    <linearGradient id="barGradRevenue" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#0284c7" />
                                        <stop offset="100%" stop-color="#38bdf8" stop-opacity="0.75" />
                                    </linearGradient>
                                    <linearGradient id="barGradMargin" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#059669" />
                                        <stop offset="100%" stop-color="#34d399" stop-opacity="0.75" />
                                    </linearGradient>
                                    <linearGradient id="barGradPurchases" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#d97706" />
                                        <stop offset="100%" stop-color="#fbbf24" stop-opacity="0.75" />
                                    </linearGradient>
                                </defs>

                                <!-- Lignes de grille horizontales -->
                                <g v-for="(tick, tIdx) in yAxisTicks" :key="'tick-' + tIdx">
                                    <line
                                        x1="52"
                                        :y1="tick.y"
                                        x2="708"
                                        :y2="tick.y"
                                        stroke="#e2e8f0"
                                        stroke-dasharray="4 4"
                                        stroke-width="1"
                                    />
                                    <text
                                        x="46"
                                        :y="tick.y + 4"
                                        text-anchor="end"
                                        class="fill-slate-400 text-[10px] font-mono"
                                    >
                                        {{ tick.label }}
                                    </text>
                                </g>

                                <!-- Barres du graphique -->
                                <g
                                    v-for="(pt, idx) in chartBars"
                                    :key="'bar-' + idx"
                                    @mouseenter="hoveredPoint = pt.raw"
                                    @mouseleave="hoveredPoint = null"
                                    class="cursor-pointer"
                                >
                                    <!-- Zone de survol transparente pleine hauteur -->
                                    <rect
                                        :x="pt.hitX"
                                        y="12"
                                        :width="pt.hitW"
                                        height="182"
                                        fill="transparent"
                                    />
                                    <!-- Barre de fond subtile -->
                                    <rect
                                        :x="pt.x"
                                        y="16"
                                        :width="pt.w"
                                        height="178"
                                        rx="4"
                                        class="fill-slate-50"
                                    />
                                    <!-- Barre de valeur -->
                                    <rect
                                        :x="pt.x"
                                        :y="pt.y"
                                        :width="pt.w"
                                        :height="pt.h"
                                        rx="4"
                                        :fill="chartBarFill"
                                        :opacity="hoveredPoint && hoveredPoint.label !== pt.raw.label ? 0.55 : 1"
                                        class="transition-all duration-200"
                                    />
                                    <!-- Label X -->
                                    <text
                                        v-if="pt.showLabel"
                                        :x="pt.x + pt.w / 2"
                                        y="214"
                                        text-anchor="middle"
                                        class="fill-slate-500 text-[10px] font-semibold"
                                    >
                                        {{ pt.raw.label }}
                                    </text>
                                </g>
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- RÉPARTITION PAR MODE DE PAIEMENT -->
                <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col justify-between">
                    <div>
                        <h3 class="text-sm font-black text-slate-900 uppercase tracking-wider">
                            💳 Modes de Paiement
                        </h3>
                        <p class="text-xs text-slate-400 mt-0.5 mb-5">
                            Répartition des encaissements sur la période
                        </p>

                        <div class="space-y-4">
                            <div v-for="pm in paymentBreakdown" :key="pm.key" class="space-y-1.5">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-bold text-slate-700">{{ pm.label }}</span>
                                    <span class="font-mono font-bold text-slate-900">
                                        {{ formatCurrency(pm.amount) }}
                                        <span class="text-slate-400 font-normal">({{ pm.percentage }}%)</span>
                                    </span>
                                </div>
                                <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div
                                        class="h-full rounded-full transition-all duration-500"
                                        :class="{
                                            'bg-emerald-500': pm.color === 'emerald',
                                            'bg-amber-500': pm.color === 'amber',
                                            'bg-sky-500': pm.color === 'sky',
                                            'bg-indigo-500': pm.color === 'indigo',
                                        }"
                                        :style="{ width: Math.max(pm.percentage, pm.amount > 0 ? 3 : 0) + '%' }"
                                    ></div>
                                </div>
                                <div class="text-[10px] text-slate-400 font-mono">
                                    {{ pm.count }} règlement(s)
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-slate-500 font-semibold">Consulter les sessions :</span>
                        <router-link to="/cash-sessions" class="text-sky-600 hover:text-sky-500 font-bold">
                            Historique Caisses →
                        </router-link>
                    </div>
                </div>
            </div>

            <!-- SECTION 4 : INSTANTANÉ GÉNÉRAL TEMPS RÉEL (TRÉSORERIE, STOCK, DETTES) -->
            <div class="space-y-3">
                <h3 class="text-sm font-black uppercase tracking-wider text-slate-700 flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span>État Général du Commerce (Instantané temps réel)</span>
                </h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <router-link to="/cash-sessions" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs hover:border-emerald-400 transition block">
                        <div class="flex items-center justify-between text-xs font-bold uppercase text-slate-500">
                            <span>Caisses Ouvertes</span>
                            <span :class="snapshot.open_sessions_count > 0 ? 'text-emerald-600' : 'text-slate-400'">
                                {{ snapshot.open_sessions_count > 0 ? '● En direct' : '○ Fermées' }}
                            </span>
                        </div>
                        <p class="text-2xl font-black text-slate-900 mt-2 font-mono">
                            {{ formatCurrency(snapshot.open_sessions_theoretical_cash) }}
                        </p>
                        <p class="text-xs text-slate-400 mt-1">
                            {{ snapshot.open_sessions_count }} session(s) active(s) actuellement
                        </p>
                    </router-link>

                    <router-link to="/stock" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs hover:border-sky-400 transition block">
                        <div class="flex items-center justify-between text-xs font-bold uppercase text-slate-500">
                            <span>Valorisation du Stock</span>
                            <span class="text-sky-600">Gérer →</span>
                        </div>
                        <p class="text-2xl font-black text-sky-700 mt-2 font-mono">
                            {{ formatCurrency(canViewMargins ? snapshot.stock_valuation_cost : snapshot.stock_valuation_sale) }}
                        </p>
                        <p class="text-xs text-slate-400 mt-1">
                            {{ snapshot.total_stock_units }} unités • Potentiel vente :
                            <strong class="font-mono text-slate-600">{{ formatCurrency(snapshot.stock_valuation_sale) }}</strong>
                        </p>
                    </router-link>

                    <router-link to="/customers" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs hover:border-amber-400 transition block">
                        <div class="flex items-center justify-between text-xs font-bold uppercase text-slate-500">
                            <span>Créances Clients</span>
                            <span class="text-amber-600">Recouvrer →</span>
                        </div>
                        <p class="text-2xl font-black text-amber-600 mt-2 font-mono">
                            {{ formatCurrency(snapshot.total_customer_debt) }}
                        </p>
                        <p class="text-xs text-slate-400 mt-1">
                            {{ snapshot.indebted_customers_count }} débiteur(s) sur {{ snapshot.customers_count }} client(s)
                        </p>
                    </router-link>

                    <router-link to="/purchases" class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs hover:border-rose-400 transition block">
                        <div class="flex items-center justify-between text-xs font-bold uppercase text-slate-500">
                            <span>Dettes Fournisseurs</span>
                            <span class="text-rose-600">Achats →</span>
                        </div>
                        <p class="text-2xl font-black text-rose-600 mt-2 font-mono">
                            {{ formatCurrency(snapshot.total_supplier_debt) }}
                        </p>
                        <p class="text-xs text-slate-400 mt-1">
                            Répertoire de {{ snapshot.suppliers_count }} fournisseur(s)
                        </p>
                    </router-link>
                </div>
            </div>

            <!-- SECTION 5 : TOP PRODUITS, ALERTES STOCK / DÉBITEURS & DERNIÈRES VENTES -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- TOP 5 PRODUITS VENDUS -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h4 class="text-xs font-black uppercase tracking-wider text-slate-800">🏆 Top Produits ({{ activeDetails.label }})</h4>
                        <router-link to="/products" class="text-xs font-bold text-sky-600 hover:underline">Catalogue →</router-link>
                    </div>

                    <div v-if="!activeDetails.top_products?.length" class="py-8 text-center text-xs text-slate-400">
                        Aucune vente enregistrée sur cette période.
                    </div>
                    <div v-else class="space-y-2.5">
                        <div
                            v-for="(prod, idx) in activeDetails.top_products"
                            :key="prod.product_id"
                            class="p-3 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2 text-xs"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span
                                    class="w-6 h-6 rounded-lg font-black flex items-center justify-center shrink-0 text-[11px]"
                                    :class="idx === 0 ? 'bg-amber-400 text-slate-900' : 'bg-slate-200 text-slate-700'"
                                >
                                    {{ idx + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 truncate">{{ prod.name }}</div>
                                    <div class="text-[11px] text-slate-400 font-mono">{{ prod.quantity_sold }} unité(s) vendue(s)</div>
                                </div>
                            </div>
                            <div class="text-right shrink-0 font-mono">
                                <div class="font-black text-sky-700">{{ formatCurrency(prod.revenue) }}</div>
                                <div v-if="canViewMargins" class="text-[10px] text-emerald-600 font-semibold">
                                    +{{ formatCurrency(prod.margin) }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ALERTES STOCK BAS & PLUS GROS DÉBITEURS -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                        <div class="flex items-center gap-1.5">
                            <button
                                @click="alertTab = 'stock'"
                                class="px-2.5 py-1 rounded-lg text-xs font-bold cursor-pointer transition"
                                :class="alertTab === 'stock' ? 'bg-rose-100 text-rose-800' : 'text-slate-500 hover:bg-slate-100'"
                            >
                                ⚠️ Stock Bas ({{ snapshot.low_stock_count }})
                            </button>
                            <button
                                @click="alertTab = 'debtors'"
                                class="px-2.5 py-1 rounded-lg text-xs font-bold cursor-pointer transition"
                                :class="alertTab === 'debtors' ? 'bg-amber-100 text-amber-800' : 'text-slate-500 hover:bg-slate-100'"
                            >
                                💰 Débiteurs ({{ snapshot.indebted_customers_count }})
                            </button>
                        </div>
                    </div>

                    <div v-if="alertTab === 'stock'">
                        <div v-if="!snapshot.low_stock_alerts?.length" class="py-8 text-center text-xs text-emerald-600 font-semibold">
                            ✓ Tous vos produits ont un niveau de stock suffisant.
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="al in snapshot.low_stock_alerts"
                                :key="al.product_id"
                                class="p-3 rounded-xl border text-xs flex items-center justify-between gap-2"
                                :class="al.is_out_of_stock ? 'bg-rose-50/60 border-rose-200' : 'bg-amber-50/50 border-amber-200'"
                            >
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 truncate">{{ al.name }}</div>
                                    <div class="text-[11px] text-slate-500 font-mono">Seuil alerte : {{ al.alert_threshold }}</div>
                                </div>
                                <span
                                    class="px-2 py-1 rounded-lg font-mono font-black shrink-0"
                                    :class="al.is_out_of_stock ? 'bg-rose-600 text-white' : 'bg-amber-500 text-white'"
                                >
                                    {{ al.current_stock }} en stock
                                </span>
                            </div>
                            <router-link to="/stock" class="block text-center text-xs font-bold text-sky-600 hover:underline pt-1">
                                Voir toutes les alertes stock →
                            </router-link>
                        </div>
                    </div>

                    <div v-else>
                        <div v-if="!snapshot.top_debtors?.length" class="py-8 text-center text-xs text-emerald-600 font-semibold">
                            ✓ Aucun client débiteur actuellement.
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="deb in snapshot.top_debtors"
                                :key="deb.id"
                                class="p-3 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2 text-xs"
                            >
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 truncate">{{ deb.name }}</div>
                                    <div class="text-[11px] text-slate-400 font-mono">{{ deb.phone || 'Sans téléphone' }}</div>
                                </div>
                                <span class="px-2.5 py-1 rounded-lg bg-rose-100 text-rose-800 font-mono font-bold shrink-0">
                                    {{ formatCurrency(deb.current_debt) }}
                                </span>
                            </div>
                            <router-link to="/customers" class="block text-center text-xs font-bold text-emerald-600 hover:underline pt-1">
                                Encaisser un remboursement →
                            </router-link>
                        </div>
                    </div>
                </div>

                <!-- DERNIÈRES VENTES -->
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h4 class="text-xs font-black uppercase tracking-wider text-slate-800">🧾 Derniers Tickets</h4>
                        <router-link to="/cash-sessions" class="text-xs font-bold text-sky-600 hover:underline">Caisses →</router-link>
                    </div>

                    <div v-if="!activeDetails.recent_sales?.length" class="py-8 text-center text-xs text-slate-400">
                        Aucun ticket enregistré sur cette période.
                    </div>
                    <div v-else class="space-y-2">
                        <div
                            v-for="sale in activeDetails.recent_sales"
                            :key="sale.id"
                            class="p-3 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2 text-xs"
                        >
                            <div class="min-w-0">
                                <div class="font-mono font-bold text-slate-900 truncate">#{{ sale.receipt_number }}</div>
                                <div class="text-[11px] text-slate-400 truncate">
                                    {{ sale.customer_name }} • {{ formatDateTime(sale.created_at) }}
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-mono font-black text-sky-700">{{ formatCurrency(sale.total_amount) }}</div>
                                <span class="text-[10px] uppercase font-bold text-slate-500">{{ formatPaymentMethod(sale.payment_method) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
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

const loading = ref(false);
const canViewMargins = ref(false);
const stores = ref([]);
const selectedStoreId = ref(null);
const activePeriod = ref('day');
const chartMetric = ref('revenue');
const alertTab = ref('stock');
const hoveredPoint = ref(null);

const periodTabs = [
    { key: 'day', title: 'Journalière', shortLabel: 'Jour' },
    { key: 'week', title: 'Hebdomadaire', shortLabel: 'Semaine' },
    { key: 'month', title: 'Mensuelle', shortLabel: 'Mois' },
    { key: 'year', title: 'Annuelle', shortLabel: 'Année' },
    { key: 'all', title: 'Générale', shortLabel: 'Général' },
];

const periods = reactive({
    day: { revenue: 0, tickets_count: 0, average_basket: 0, gross_margin: 0, margin_rate: 0, purchases_total: 0, purchases_count: 0, cash_expenses: 0, debt_collections: 0, net_profit_estimate: 0, growth_percent: 0 },
    week: { revenue: 0, tickets_count: 0, average_basket: 0, gross_margin: 0, margin_rate: 0, purchases_total: 0, purchases_count: 0, cash_expenses: 0, debt_collections: 0, net_profit_estimate: 0, growth_percent: 0 },
    month: { revenue: 0, tickets_count: 0, average_basket: 0, gross_margin: 0, margin_rate: 0, purchases_total: 0, purchases_count: 0, cash_expenses: 0, debt_collections: 0, net_profit_estimate: 0, growth_percent: 0 },
    year: { revenue: 0, tickets_count: 0, average_basket: 0, gross_margin: 0, margin_rate: 0, purchases_total: 0, purchases_count: 0, cash_expenses: 0, debt_collections: 0, net_profit_estimate: 0, growth_percent: 0 },
    all: { revenue: 0, tickets_count: 0, average_basket: 0, gross_margin: 0, margin_rate: 0, purchases_total: 0, purchases_count: 0, cash_expenses: 0, debt_collections: 0, net_profit_estimate: 0, growth_percent: null },
});

const activeDetails = reactive({
    period: 'day',
    label: "Aujourd'hui",
    payment_breakdown: [],
    chart: [],
    top_products: [],
    recent_sales: [],
});

const snapshot = reactive({
    open_sessions_count: 0,
    open_sessions_theoretical_cash: 0,
    open_sessions: [],
    products_count: 0,
    total_stock_units: 0,
    stock_valuation_cost: 0,
    stock_valuation_sale: 0,
    low_stock_count: 0,
    low_stock_alerts: [],
    customers_count: 0,
    indebted_customers_count: 0,
    total_customer_debt: 0,
    top_debtors: [],
    suppliers_count: 0,
    total_supplier_debt: 0,
});

const currencyLabel = computed(() => authStore.tenant?.currency || 'FCFA');

const selectedStoreName = computed(() => {
    if (!selectedStoreId.value) {
        return stores.value.length > 1 ? 'Toutes les boutiques' : (authStore.currentStore?.name || 'Boutique Principale');
    }
    return stores.value.find(s => s.id === selectedStoreId.value)?.name || 'Boutique';
});

const currentPeriodData = computed(() => {
    return periods[activePeriod.value] || periods.day;
});

const paymentBreakdown = computed(() => {
    return activeDetails.payment_breakdown || [];
});

// Graphique SVG
const chartPoints = computed(() => activeDetails.chart || []);

const chartMaxValue = computed(() => {
    const vals = chartPoints.value.map(pt => Math.max(0, Number(pt[chartMetric.value] || 0)));
    const max = Math.max(0, ...vals);
    return max > 0 ? max : 10000;
});

const yAxisTicks = computed(() => {
    const max = chartMaxValue.value;
    const steps = [1, 0.75, 0.5, 0.25, 0];
    return steps.map(ratio => {
        const val = Math.round(max * ratio);
        const y = 194 - (ratio * 174);
        return {
            y,
            label: formatCompactCurrency(val),
        };
    });
});

const chartBarFill = computed(() => {
    if (chartMetric.value === 'margin') return 'url(#barGradMargin)';
    if (chartMetric.value === 'purchases') return 'url(#barGradPurchases)';
    return 'url(#barGradRevenue)';
});

const chartBars = computed(() => {
    const pts = chartPoints.value;
    if (!pts.length) return [];

    const startX = 58;
    const totalWidth = 648;
    const slotWidth = totalWidth / pts.length;
    const barWidth = Math.max(6, Math.min(34, slotWidth * 0.62));
    const maxVal = chartMaxValue.value;
    const labelStep = pts.length > 16 ? 3 : (pts.length > 12 ? 2 : 1);

    return pts.map((pt, idx) => {
        const val = Math.max(0, Number(pt[chartMetric.value] || 0));
        const height = val > 0 ? Math.max(4, (val / maxVal) * 174) : 0;
        const x = startX + (idx * slotWidth) + ((slotWidth - barWidth) / 2);
        const y = 194 - height;

        return {
            raw: pt,
            x,
            y,
            w: barWidth,
            h: height,
            hitX: startX + (idx * slotWidth),
            hitW: slotWidth,
            showLabel: idx % labelStep === 0 || idx === pts.length - 1,
        };
    });
});

const fetchDashboard = async () => {
    loading.value = true;
    hoveredPoint.value = null;
    try {
        const res = await api.get('/dashboard/kpis', {
            params: {
                store_id: selectedStoreId.value || undefined,
                period: activePeriod.value,
            },
        });
        const data = res.data.data;
        if (!data) return;

        canViewMargins.value = Boolean(data.can_view_margins);
        stores.value = data.stores || [];

        if (data.periods) {
            Object.keys(data.periods).forEach(k => {
                if (periods[k]) {
                    Object.assign(periods[k], data.periods[k]);
                }
            });
        }

        if (data.active_details) {
            Object.assign(activeDetails, data.active_details);
        }

        if (data.global_snapshot) {
            Object.assign(snapshot, data.global_snapshot);
        }
    } catch (e) {
        console.error('Erreur chargement dashboard KPI', e);
    } finally {
        loading.value = false;
    }
};

const selectPeriod = (periodKey) => {
    if (activePeriod.value === periodKey) return;
    activePeriod.value = periodKey;
    fetchDashboard();
};

const formatCurrency = (val) => {
    if (val === null || val === undefined) return '0 ' + currencyLabel.value;
    return Number(val).toLocaleString('fr-FR') + ' ' + currencyLabel.value;
};

const formatCompactCurrency = (val) => {
    const n = Number(val || 0);
    if (n >= 1000000) return (n / 1000000).toFixed(1).replace('.0', '') + 'M';
    if (n >= 1000) return Math.round(n / 1000) + 'k';
    return String(n);
};

const formatDateTime = (isoStr) => {
    if (!isoStr) return '';
    return new Date(isoStr).toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const formatPaymentMethod = (method) => {
    const map = {
        cash: 'Espèces',
        momo_mtn: 'MTN MoMo',
        momo_moov: 'Moov',
        momo_wave: 'Wave',
        momo_celtiis: 'Celtiis',
        card: 'Carte',
        credit: 'Crédit',
        mixed: 'Mixte',
    };
    return map[method] || method;
};

onMounted(() => {
    fetchDashboard();
});
</script>
