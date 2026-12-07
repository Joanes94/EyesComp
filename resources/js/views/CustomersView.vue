<template>
    <AppLayout
        pageTitle="Clients & Recouvrement des Dettes"
        pageSubtitle="Suivi des créances clients, plafonds de crédit et encaissement FIFO"
    >
        <template #header-actions>
            <div class="flex items-center gap-2 flex-wrap">
                <button
                    @click="openImportModal"
                    class="px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-bold text-xs shadow-xs transition cursor-pointer flex items-center gap-1.5"
                >
                    <span>📥 Importer Excel / CSV</span>
                </button>
                <button
                    @click="openCreateModal"
                    class="px-4 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 active:scale-95 text-white font-bold text-xs shadow-md transition cursor-pointer flex items-center gap-1.5"
                >
                    <span>+ Nouveau Client</span>
                </button>
            </div>
        </template>

        <div class="space-y-6 max-w-7xl mx-auto">
            <!-- CARTES KPI DU CRM & RECOUVREMENT -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Créances Clients</p>
                    <p class="text-2xl font-black text-amber-600 mt-2 font-mono">{{ formatCurrency(summary.total_debt) }}</p>
                    <p class="text-xs text-slate-400 mt-1">Dettes en cours de recouvrement</p>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Clients Débiteurs</p>
                    <p class="text-2xl font-black text-rose-600 mt-2 font-mono">{{ summary.indebted_count }}</p>
                    <p class="text-xs text-slate-400 mt-1">Clients ayant au moins une créance non soldée</p>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                    <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Clients Répertoriés</p>
                    <p class="text-2xl font-black text-slate-900 mt-2 font-mono">{{ summary.total_customers }}</p>
                    <p class="text-xs text-slate-400 mt-1">Clients enregistrés dans votre base</p>
                </div>
            </div>

            <!-- FILTRES, TRI ALPHABÉTIQUE & RECHERCHE -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs space-y-3">
                <div class="flex flex-col lg:flex-row gap-3 items-stretch lg:items-center justify-between">
                    <!-- Onglets Statut Dette -->
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <button
                            @click="filters.debt_status = 'all'; fetchCustomers()"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="filters.debt_status === 'all' ? 'bg-slate-900 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        >
                            Tous ({{ summary.total_customers }})
                        </button>
                        <button
                            @click="filters.debt_status = 'with_debt'; fetchCustomers()"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5"
                            :class="filters.debt_status === 'with_debt' ? 'bg-amber-600 text-white shadow-xs' : 'bg-amber-50 text-amber-700 hover:bg-amber-100'"
                        >
                            <span>Débiteurs</span>
                            <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-white/20 font-mono">{{ summary.indebted_count }}</span>
                        </button>
                        <button
                            @click="filters.debt_status = 'up_to_date'; fetchCustomers()"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="filters.debt_status === 'up_to_date' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'"
                        >
                            À jour (0 FCFA)
                        </button>
                        <button
                            @click="filters.debt_status = 'near_limit'; fetchCustomers()"
                            class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="filters.debt_status === 'near_limit' ? 'bg-rose-600 text-white shadow-xs' : 'bg-rose-50 text-rose-700 hover:bg-rose-100'"
                            title="Clients ayant consommé au moins 80% de leur plafond de crédit"
                        >
                            Plafond ≥ 80%
                        </button>
                    </div>

                    <!-- Tri, Filtre Crédit & Recherche -->
                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            v-model="filters.credit_filter"
                            @change="fetchCustomers()"
                            class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-500"
                        >
                            <option value="all">Tous plafonds</option>
                            <option value="with_limit">Crédit autorisé (&gt; 0)</option>
                            <option value="no_limit">Sans crédit (0 FCFA)</option>
                        </select>

                        <select
                            v-model="filters.sort_by"
                            @change="fetchCustomers()"
                            class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-500"
                        >
                            <option value="name_asc">🔤 Alphabétique (A → Z)</option>
                            <option value="name_desc">🔤 Alphabétique (Z → A)</option>
                            <option value="debt_desc">💰 Dette (Plus élevée)</option>
                            <option value="debt_asc">💰 Dette (Plus faible)</option>
                            <option value="credit_limit_desc">💳 Plafond (Plus élevé)</option>
                            <option value="recent">🕒 Plus récents</option>
                        </select>

                        <div class="relative flex-1 sm:w-64">
                            <input
                                v-model="searchQuery"
                                @input="handleSearchDebounce"
                                type="text"
                                placeholder="Nom, téléphone, adresse..."
                                class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-500"
                            />
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Barre de filtre rapide par initiale alphabétique A-Z -->
                <div class="pt-2.5 border-t border-slate-100 flex items-center gap-1 flex-wrap">
                    <span class="text-[11px] font-bold uppercase text-slate-400 mr-1.5">Index A–Z :</span>
                    <button
                        @click="filters.letter = ''; fetchCustomers()"
                        class="px-2 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                        :class="filters.letter === '' ? 'bg-sky-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                    >
                        Toutes
                    </button>
                    <button
                        v-for="l in alphabetLetters"
                        :key="l"
                        @click="filters.letter = (filters.letter === l ? '' : l); fetchCustomers()"
                        class="w-7 h-7 rounded-lg text-[11px] font-bold transition cursor-pointer flex items-center justify-center"
                        :class="filters.letter === l ? 'bg-sky-600 text-white shadow-xs' : 'bg-slate-50 text-slate-600 hover:bg-slate-200'"
                    >
                        {{ l }}
                    </button>

                    <button
                        v-if="hasActiveFilters"
                        @click="resetFilters"
                        class="ml-auto px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold cursor-pointer"
                    >
                        ✕ Réinitialiser
                    </button>
                </div>
            </div>

            <!-- TABLEAU DES CLIENTS -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div v-if="loading" class="p-12 text-center text-slate-500">
                    Chargement des clients...
                </div>

                <div v-else-if="customers.length === 0" class="p-12 text-center text-slate-500 space-y-2">
                    <span class="text-4xl block">👥</span>
                    <p class="font-bold text-slate-700">Aucun client trouvé</p>
                    <p class="text-xs text-slate-400">Enregistrez vos clients pour gérer leurs plafonds de crédit et leurs dettes.</p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                                <th class="py-3 px-4">Client</th>
                                <th class="py-3 px-4">Contact</th>
                                <th class="py-3 px-4 text-right">Plafond Crédit</th>
                                <th class="py-3 px-4 text-right">Encours Dette</th>
                                <th class="py-3 px-4 text-center">Achats</th>
                                <th class="py-3 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr
                                v-for="c in customers"
                                :key="c.id"
                                class="hover:bg-slate-50/70 transition"
                            >
                                <td class="py-3.5 px-4 font-semibold text-slate-900">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-sky-100 text-sky-800 font-bold flex items-center justify-center text-xs shrink-0">
                                            {{ c.name ? c.name.charAt(0).toUpperCase() : 'C' }}
                                        </div>
                                        <div>
                                            <span class="block leading-tight">{{ c.name }}</span>
                                            <span class="text-[11px] text-slate-400 block truncate max-w-[180px]">{{ c.address || 'Aucune adresse' }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 text-xs font-mono">
                                    <div class="text-slate-900 font-semibold">{{ c.phone || '—' }}</div>
                                    <div class="text-slate-400 text-[11px]">{{ c.email || '' }}</div>
                                </td>

                                <td class="py-3.5 px-4 text-right font-mono font-medium text-slate-700">
                                    {{ formatCurrency(c.credit_limit) }}
                                </td>

                                <td class="py-3.5 px-4 text-right">
                                    <span
                                        v-if="c.current_debt > 0"
                                        class="inline-block px-2.5 py-1 rounded-lg text-xs font-bold font-mono bg-rose-100 text-rose-800 border border-rose-200 animate-pulse"
                                    >
                                        {{ formatCurrency(c.current_debt) }}
                                    </span>
                                    <span
                                        v-else
                                        class="inline-block px-2.5 py-1 rounded-lg text-xs font-semibold font-mono bg-emerald-50 text-emerald-700"
                                    >
                                        0 FCFA (À jour)
                                    </span>
                                </td>

                                <td class="py-3.5 px-4 text-center font-mono text-xs text-slate-500">
                                    {{ c.sales_count ?? 0 }}
                                </td>

                                <td class="py-3.5 px-4 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <button
                                            v-if="c.current_debt > 0"
                                            @click="openSettleModal(c)"
                                            class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs transition cursor-pointer flex items-center gap-1 shadow-xs"
                                            title="Encaisser un remboursement"
                                        >
                                            <span>💰 Rembourser</span>
                                        </button>

                                        <button
                                            @click="openHistoryModal(c)"
                                            class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition cursor-pointer"
                                            title="Historique des dettes & quittances"
                                        >
                                            📜
                                        </button>

                                        <button
                                            @click="openEditModal(c)"
                                            class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition cursor-pointer"
                                            title="Modifier le client"
                                        >
                                            ✏️
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- MODAL CRÉATION / MODIFICATION CLIENT -->
        <div v-if="showClientModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-lg font-bold text-slate-900">
                        {{ editingCustomer ? 'Modifier la Fiche Client' : 'Nouveau Client' }}
                    </h3>
                    <button @click="showClientModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <form @submit.prevent="saveCustomer" class="space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Nom complet / Entreprise *</label>
                        <input
                            v-model="clientForm.name"
                            required
                            type="text"
                            placeholder="Ex: Madame Tossou, ETS Alafia"
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-sky-500 outline-none"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Téléphone</label>
                            <input
                                v-model="clientForm.phone"
                                type="text"
                                placeholder="+229 97 00 00 00"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-sky-500 outline-none font-mono"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Plafond Crédit (FCFA)</label>
                            <input
                                v-model.number="clientForm.credit_limit"
                                type="number"
                                min="0"
                                step="1000"
                                placeholder="Ex: 50000"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-sky-500 outline-none font-mono"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Email</label>
                        <input
                            v-model="clientForm.email"
                            type="email"
                            placeholder="client@domaine.bj"
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-sky-500 outline-none"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Adresse / Localisation</label>
                        <input
                            v-model="clientForm.address"
                            type="text"
                            placeholder="Quartier, rue, repère..."
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-sky-500 outline-none"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Notes internes</label>
                        <textarea
                            v-model="clientForm.notes"
                            rows="2"
                            placeholder="Informations complémentaires sur le client..."
                            class="w-full px-3.5 py-2 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-sky-500 outline-none"
                        ></textarea>
                    </div>

                    <div v-if="clientFormError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                        {{ clientFormError }}
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showClientModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="savingClient"
                            class="px-5 py-2 rounded-xl text-xs font-bold bg-sky-600 hover:bg-sky-500 text-white cursor-pointer shadow-sm disabled:opacity-50"
                        >
                            {{ savingClient ? 'Enregistrement...' : 'Enregistrer' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL REMBOURSEMENT DE DETTE (IMPUTATION FIFO) -->
        <div v-if="showSettleModal && targetCustomer" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xl">💰</span>
                        <h3 class="text-lg font-bold text-slate-900">Remboursement de Dette</h3>
                    </div>
                    <button @click="showSettleModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 space-y-2 text-xs">
                    <div class="flex justify-between">
                        <span class="text-slate-500">Client :</span>
                        <strong class="text-slate-900 text-sm">{{ targetCustomer.name }}</strong>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Dette totale actuelle :</span>
                        <strong class="text-rose-600 font-mono text-sm">{{ formatCurrency(targetCustomer.current_debt) }}</strong>
                    </div>
                    <div class="text-[11px] text-slate-400 italic pt-1 border-t border-slate-200/60">
                        ℹ️ L'encaissement sera automatiquement imputé sur les créances les plus anciennes (règle FIFO).
                    </div>
                </div>

                <form @submit.prevent="submitDebtSettlement" class="space-y-4">
                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="block text-xs font-bold text-slate-600 uppercase">Montant Remboursé (FCFA) *</label>
                            <button
                                type="button"
                                @click="settleForm.amount = targetCustomer.current_debt"
                                class="text-[11px] text-sky-600 hover:underline font-bold cursor-pointer"
                            >
                                Tout solder ({{ formatCurrency(targetCustomer.current_debt) }})
                            </button>
                        </div>
                        <input
                            v-model.number="settleForm.amount"
                            required
                            type="number"
                            min="1"
                            :max="targetCustomer.current_debt"
                            class="w-full px-4 py-3 border-2 border-slate-200 focus:border-emerald-500 rounded-2xl text-lg font-mono font-bold outline-none text-slate-900"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Mode d'encaissement</label>
                        <select
                            v-model="settleForm.payment_method"
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-emerald-500 outline-none"
                        >
                            <option value="cash">💵 Espèces (Intégré en Caisse)</option>
                            <option value="momo_mtn">📱 MTN Mobile Money</option>
                            <option value="momo_moov">📱 Moov Money</option>
                            <option value="momo_wave">📱 Wave</option>
                            <option value="momo_celtiis">📱 Celtiis Cash</option>
                            <option value="bank_transfer">🏦 Virement Bancaire</option>
                            <option value="cheque">📝 Chèque</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Référence / Reçu</label>
                        <input
                            v-model="settleForm.reference"
                            type="text"
                            placeholder="Ex: Réf transaction MoMo ou n° chèque..."
                            class="w-full px-3.5 py-2 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-emerald-500 outline-none"
                        />
                    </div>

                    <div v-if="settleError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                        {{ settleError }}
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showSettleModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="settlingLoading || !settleForm.amount"
                            class="px-6 py-2.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer shadow-md disabled:opacity-50"
                        >
                            {{ settlingLoading ? 'Encaissement...' : 'Valider le Remboursement' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL QUITTANCE DE PAIEMENT APRÈS REMBOURSEMENT -->
        <div v-if="showReceiptModal && lastPayment" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/70 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-sm w-full p-6 shadow-2xl space-y-4">
                <div class="text-center space-y-1">
                    <div class="w-12 h-12 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center mx-auto text-2xl">
                        ✓
                    </div>
                    <h3 class="font-bold text-base text-slate-900">Quittance de Remboursement</h3>
                    <p class="text-xs text-slate-400 font-mono">N° {{ lastPayment.payment_number }}</p>
                </div>

                <div class="p-4 rounded-xl bg-slate-50 border border-slate-100 space-y-2 text-xs">
                    <div class="flex justify-between">
                        <span class="text-slate-500">Client :</span>
                        <strong class="text-slate-800">{{ lastPayment.customer?.name }}</strong>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Montant Encaissé :</span>
                        <strong class="text-emerald-600 font-mono text-sm">{{ formatCurrency(lastPayment.amount) }}</strong>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Mode :</span>
                        <span class="font-semibold uppercase">{{ lastPayment.payment_method }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-500">Date :</span>
                        <span>{{ formatDate(lastPayment.created_at) }}</span>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        @click="showReceiptModal = false"
                        class="flex-1 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs cursor-pointer"
                    >
                        Fermer
                    </button>
                    <button
                        @click="printReceipt"
                        class="flex-1 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-bold text-xs cursor-pointer shadow flex items-center justify-center gap-1.5"
                    >
                        <span>🖨️ Imprimer</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL HISTORIQUE DETTES & PAIEMENTS -->
        <div v-if="showHistoryModal && historyData" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl space-y-4 max-h-[90vh] flex flex-col">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 shrink-0">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Historique Dettes & Quittances</h3>
                        <p class="text-xs text-slate-400">Client : <strong class="text-slate-700">{{ historyData.customer?.name }}</strong></p>
                    </div>
                    <button @click="showHistoryModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <div class="flex-1 overflow-y-auto space-y-6 pr-1">
                    <!-- Section Ventes à Crédit -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Achats à Crédit</h4>
                        <div v-if="historyData.credit_sales?.length === 0" class="text-xs text-slate-400 italic">
                            Aucun achat à crédit enregistré.
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="sale in historyData.credit_sales"
                                :key="sale.id"
                                class="p-3 rounded-xl border border-slate-200 text-xs flex items-center justify-between"
                            >
                                <div>
                                    <span class="font-bold text-slate-900 font-mono">Ticket #{{ sale.receipt_number }}</span>
                                    <span class="text-slate-400 block">{{ formatDate(sale.created_at) }}</span>
                                </div>
                                <div class="text-right font-mono">
                                    <div class="font-bold text-slate-900">Total : {{ formatCurrency(sale.total_amount) }}</div>
                                    <div class="text-[11px] text-emerald-600">Amorti : {{ formatCurrency(sale.credit_settled_amount || 0) }}</div>
                                    <div
                                        class="font-bold text-xs"
                                        :class="(sale.total_amount - (sale.credit_settled_amount || 0)) > 0 ? 'text-rose-600' : 'text-emerald-700'"
                                    >
                                        Reste : {{ formatCurrency(sale.total_amount - (sale.credit_settled_amount || 0)) }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section Quittances de Remboursement -->
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Paiements & Remboursements Perçus</h4>
                        <div v-if="historyData.payments?.length === 0" class="text-xs text-slate-400 italic">
                            Aucun versement enregistré.
                        </div>
                        <div v-else class="space-y-2">
                            <div
                                v-for="pay in historyData.payments"
                                :key="pay.id"
                                class="p-3 rounded-xl border border-slate-200 bg-emerald-50/30 text-xs flex items-center justify-between"
                            >
                                <div>
                                    <span class="font-bold text-emerald-800 font-mono">Reçu #{{ pay.payment_number }}</span>
                                    <span class="text-slate-400 block">{{ formatDate(pay.created_at) }} — Par {{ pay.user?.name }}</span>
                                </div>
                                <div class="text-right">
                                    <span class="font-black text-sm text-emerald-700 font-mono">+{{ formatCurrency(pay.amount) }}</span>
                                    <span class="text-[10px] uppercase font-bold text-slate-500 block">{{ pay.payment_method }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex justify-end shrink-0">
                    <button
                        @click="showHistoryModal = false"
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer"
                    >
                        Fermer
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL IMPORT EXCEL / CSV CLIENTS -->
        <div v-if="showImportModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-5">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xl">📥</span>
                        <h3 class="text-lg font-bold text-slate-900">Importer des Clients (Excel / CSV)</h3>
                    </div>
                    <button @click="showImportModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <!-- Étape 1 : Télécharger le modèle -->
                <div class="p-4 rounded-2xl bg-sky-50 border border-sky-200/80 space-y-2.5 text-xs">
                    <div class="font-bold text-sky-900">1. Préparez votre fichier Excel (.xlsx) ou CSV</div>
                    <p class="text-sky-800/80 leading-relaxed">
                        Colonnes reconnues automatiquement : <strong>Nom</strong> (obligatoire), <strong>Téléphone</strong>, <strong>Email</strong>, <strong>Adresse</strong>, <strong>Plafond Crédit</strong>, <strong>Dette Initiale</strong>, <strong>Notes</strong>.
                    </p>
                    <button
                        type="button"
                        @click="downloadExcelTemplate"
                        :disabled="downloadingTemplate"
                        class="px-3.5 py-2 rounded-xl bg-white hover:bg-sky-100 border border-sky-300 text-sky-800 font-bold text-xs transition cursor-pointer inline-flex items-center gap-1.5 shadow-2xs"
                    >
                        <span>📄 {{ downloadingTemplate ? 'Téléchargement...' : 'Télécharger le modèle Excel (.xlsx)' }}</span>
                    </button>
                </div>

                <!-- Étape 2 : Sélection du fichier & options -->
                <form @submit.prevent="submitImport" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">2. Sélectionner votre fichier (.xlsx ou .csv) *</label>
                        <input
                            ref="importFileInput"
                            type="file"
                            accept=".xlsx,.csv,.txt"
                            @change="onImportFileChange"
                            class="w-full px-3.5 py-2.5 border-2 border-dashed border-slate-300 hover:border-sky-400 rounded-2xl text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-sky-600 file:text-white hover:file:bg-sky-500 cursor-pointer"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">En cas de doublon (même nom ou téléphone)</label>
                        <select
                            v-model="importOnDuplicate"
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none focus:ring-2 focus:ring-sky-500"
                        >
                            <option value="skip">Ignorer les clients déjà existants (Recommandé)</option>
                            <option value="update">Mettre à jour les fiches existantes avec les nouvelles infos</option>
                        </select>
                    </div>

                    <!-- Résultat d'importation -->
                    <div v-if="importResult" class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs space-y-2">
                        <div class="font-bold text-emerald-900">✓ Importation terminée ({{ importResult.total_rows }} ligne(s) traitée(s))</div>
                        <div class="grid grid-cols-3 gap-2 text-center font-mono">
                            <div class="p-2 rounded-xl bg-white border border-emerald-100">
                                <div class="text-base font-black text-emerald-700">{{ importResult.imported_count }}</div>
                                <div class="text-[10px] text-slate-500 uppercase">Ajoutés</div>
                            </div>
                            <div class="p-2 rounded-xl bg-white border border-sky-100">
                                <div class="text-base font-black text-sky-700">{{ importResult.updated_count }}</div>
                                <div class="text-[10px] text-slate-500 uppercase">Mis à jour</div>
                            </div>
                            <div class="p-2 rounded-xl bg-white border border-slate-200">
                                <div class="text-base font-black text-slate-600">{{ importResult.skipped_count }}</div>
                                <div class="text-[10px] text-slate-500 uppercase">Ignorés</div>
                            </div>
                        </div>

                        <div v-if="importResult.errors?.length" class="pt-2 border-t border-emerald-200/70 max-h-28 overflow-y-auto space-y-1 text-rose-700">
                            <div v-for="(err, idx) in importResult.errors" :key="idx">
                                • Ligne {{ err.row }} : {{ err.message }}
                            </div>
                        </div>
                    </div>

                    <div v-if="importError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                        {{ importError }}
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showImportModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Fermer
                        </button>
                        <button
                            type="submit"
                            :disabled="importingLoading || !importFile"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold bg-sky-600 hover:bg-sky-500 text-white cursor-pointer shadow-md disabled:opacity-50"
                        >
                            {{ importingLoading ? 'Importation en cours...' : 'Lancer l’Importation' }}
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
import api from '../api';

const customers = ref([]);
const loading = ref(false);
const searchQuery = ref('');
const summary = reactive({
    total_customers: 0,
    indebted_count: 0,
    total_debt: 0,
});
const filters = reactive({
    debt_status: 'all',
    credit_filter: 'all',
    sort_by: 'name_asc',
    letter: '',
});
const alphabetLetters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('');

const hasActiveFilters = computed(() => {
    return filters.debt_status !== 'all'
        || filters.credit_filter !== 'all'
        || filters.letter !== ''
        || searchQuery.value.trim() !== '';
});

// Import Excel / CSV
const showImportModal = ref(false);
const importFile = ref(null);
const importFileInput = ref(null);
const importOnDuplicate = ref('skip');
const importingLoading = ref(false);
const downloadingTemplate = ref(false);
const importError = ref('');
const importResult = ref(null);

// Modals
const showClientModal = ref(false);
const editingCustomer = ref(null);
const savingClient = ref(false);
const clientFormError = ref('');
const clientForm = reactive({
    name: '',
    phone: '',
    email: '',
    address: '',
    credit_limit: 50000,
    notes: '',
});

const showSettleModal = ref(false);
const targetCustomer = ref(null);
const settlingLoading = ref(false);
const settleError = ref('');
const settleForm = reactive({
    amount: 0,
    payment_method: 'cash',
    reference: '',
    notes: '',
});

const showReceiptModal = ref(false);
const lastPayment = ref(null);

const showHistoryModal = ref(false);
const historyData = ref(null);

// Fetching
const fetchCustomers = async () => {
    loading.value = true;
    try {
        const res = await api.get('/customers', {
            params: {
                search: searchQuery.value || undefined,
                debt_status: filters.debt_status !== 'all' ? filters.debt_status : undefined,
                credit_filter: filters.credit_filter !== 'all' ? filters.credit_filter : undefined,
                sort_by: filters.sort_by,
                letter: filters.letter || undefined,
                all: true,
            },
        });
        customers.value = res.data.data || [];
        if (res.data.summary) {
            Object.assign(summary, res.data.summary);
        }
    } catch (e) {
        console.error('Erreur chargement clients', e);
    } finally {
        loading.value = false;
    }
};

const resetFilters = () => {
    filters.debt_status = 'all';
    filters.credit_filter = 'all';
    filters.sort_by = 'name_asc';
    filters.letter = '';
    searchQuery.value = '';
    fetchCustomers();
};

// Actions Import Excel / CSV
const openImportModal = () => {
    importFile.value = null;
    importError.value = '';
    importResult.value = null;
    importOnDuplicate.value = 'skip';
    if (importFileInput.value) {
        importFileInput.value.value = '';
    }
    showImportModal.value = true;
};

const onImportFileChange = (event) => {
    importFile.value = event.target.files?.[0] || null;
    importError.value = '';
    importResult.value = null;
};

const downloadExcelTemplate = async () => {
    downloadingTemplate.value = true;
    try {
        const res = await api.get('/customers/import-template', {
            responseType: 'blob',
        });
        const url = window.URL.createObjectURL(new Blob([res.data]));
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute('download', 'modele_import_clients_eyescomp.xlsx');
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);
    } catch (e) {
        importError.value = 'Impossible de télécharger le modèle Excel.';
    } finally {
        downloadingTemplate.value = false;
    }
};

const submitImport = async () => {
    if (!importFile.value) return;
    importingLoading.value = true;
    importError.value = '';
    importResult.value = null;

    try {
        const formData = new FormData();
        formData.append('file', importFile.value);
        formData.append('on_duplicate', importOnDuplicate.value);

        const res = await api.post('/customers/import', formData);
        importResult.value = res.data.data;
        await fetchCustomers();
    } catch (err) {
        if (err.response?.data?.errors) {
            importError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            importError.value = err.response?.data?.message || 'Erreur lors de l’importation du fichier.';
        }
    } finally {
        importingLoading.value = false;
    }
};

let searchDebounceTimer = null;
const handleSearchDebounce = () => {
    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        fetchCustomers();
    }, 300);
};

// Actions Client
const openCreateModal = () => {
    editingCustomer.value = null;
    clientForm.name = '';
    clientForm.phone = '';
    clientForm.email = '';
    clientForm.address = '';
    clientForm.credit_limit = 50000;
    clientForm.notes = '';
    clientFormError.value = '';
    showClientModal.value = true;
};

const openEditModal = (customer) => {
    editingCustomer.value = customer;
    clientForm.name = customer.name;
    clientForm.phone = customer.phone || '';
    clientForm.email = customer.email || '';
    clientForm.address = customer.address || '';
    clientForm.credit_limit = customer.credit_limit || 0;
    clientForm.notes = customer.notes || '';
    clientFormError.value = '';
    showClientModal.value = true;
};

const saveCustomer = async () => {
    savingClient.value = true;
    clientFormError.value = '';
    try {
        if (editingCustomer.value) {
            await api.put(`/customers/${editingCustomer.value.id}`, clientForm);
        } else {
            await api.post('/customers', clientForm);
        }
        showClientModal.value = false;
        await fetchCustomers();
    } catch (err) {
        if (err.response?.data?.errors) {
            clientFormError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            clientFormError.value = err.response?.data?.message || 'Erreur lors de l’enregistrement.';
        }
    } finally {
        savingClient.value = false;
    }
};

// Remboursement Dette
const openSettleModal = (customer) => {
    targetCustomer.value = customer;
    settleForm.amount = customer.current_debt;
    settleForm.payment_method = 'cash';
    settleForm.reference = '';
    settleForm.notes = '';
    settleError.value = '';
    showSettleModal.value = true;
};

const submitDebtSettlement = async () => {
    settlingLoading.value = true;
    settleError.value = '';
    try {
        const res = await api.post(`/customers/${targetCustomer.value.id}/settle-debt`, settleForm);
        lastPayment.value = res.data.data;
        showSettleModal.value = false;
        showReceiptModal.value = true;
        await fetchCustomers();
    } catch (err) {
        if (err.response?.data?.errors) {
            settleError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            settleError.value = err.response?.data?.message || 'Erreur lors du remboursement.';
        }
    } finally {
        settlingLoading.value = false;
    }
};

// Historique
const openHistoryModal = async (customer) => {
    try {
        const res = await api.get(`/customers/${customer.id}/debt-history`);
        historyData.value = res.data.data;
        showHistoryModal.value = true;
    } catch (e) {
        console.error('Erreur historique client', e);
    }
};

const printReceipt = () => {
    window.print();
};

const formatCurrency = (val) => {
    if (val === null || val === undefined) return '0 FCFA';
    return Number(val).toLocaleString('fr-FR') + ' FCFA';
};

const formatDate = (isoStr) => {
    if (!isoStr) return '';
    return new Date(isoStr).toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

onMounted(() => {
    fetchCustomers();
});
</script>
