<template>
    <AppLayout
        pageTitle="Achats & Fournisseurs"
        pageSubtitle="Approvisionnements de stock, calcul dynamique du CMUP et gestion fournisseurs"
    >
        <template #header-actions>
            <div class="flex items-center gap-2">
                <button
                    @click="openCreateSupplierModal"
                    class="px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-bold text-xs shadow-xs transition cursor-pointer flex items-center gap-1.5"
                >
                    <span>+ Nouveau Fournisseur</span>
                </button>
                <button
                    @click="openCreatePurchaseModal"
                    class="px-4 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 active:scale-95 text-white font-bold text-xs shadow-md transition cursor-pointer flex items-center gap-1.5"
                >
                    <span>+ Nouvel Approvisionnement</span>
                </button>
            </div>
        </template>

        <div class="space-y-6 max-w-7xl mx-auto">
            <!-- ONGLETS PRINCIPAUX -->
            <div class="flex items-center gap-2 border-b border-slate-200 pb-3">
                <button
                    @click="activeTab = 'purchases'"
                    class="px-5 py-2.5 rounded-xl text-sm font-bold transition cursor-pointer flex items-center gap-2"
                    :class="activeTab === 'purchases' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                >
                    <span>📦 Bons d’Approvisionnement</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-mono" :class="activeTab === 'purchases' ? 'bg-sky-500 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ purchases.length }}
                    </span>
                </button>
                <button
                    @click="activeTab = 'suppliers'"
                    class="px-5 py-2.5 rounded-xl text-sm font-bold transition cursor-pointer flex items-center gap-2"
                    :class="activeTab === 'suppliers' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                >
                    <span>🏭 Répertoire Fournisseurs</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-mono" :class="activeTab === 'suppliers' ? 'bg-sky-500 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ suppliers.length }}
                    </span>
                </button>
            </div>

            <!-- CONTENU DE L'ONGLET 1 : ACHATS & RÉCEPTIONS -->
            <div v-if="activeTab === 'purchases'" class="space-y-6">
                <!-- Cartes d'indicateurs Achats -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Approvisionnements</p>
                        <p class="text-2xl font-black text-slate-900 mt-2 font-mono">{{ formatCurrency(totalPurchasesAmount) }}</p>
                        <p class="text-xs text-slate-400 mt-1">Valeur totale des achats enregistrés</p>
                    </div>

                    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Commandes en Attente</p>
                        <p class="text-2xl font-black text-amber-600 mt-2 font-mono">{{ pendingPurchasesCount }}</p>
                        <p class="text-xs text-slate-400 mt-1">Bons non encore réceptionnés en magasin</p>
                    </div>

                    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
                        <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Dettes Fournisseurs</p>
                        <p class="text-2xl font-black text-rose-600 mt-2 font-mono">{{ formatCurrency(totalSupplierDebt) }}</p>
                        <p class="text-xs text-slate-400 mt-1">Reliquats dus sur achats à crédit</p>
                    </div>
                </div>

                <!-- TABLEAU DES ACHATS -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div v-if="loadingPurchases" class="p-12 text-center text-slate-500">
                        Chargement des approvisionnements...
                    </div>

                    <div v-else-if="purchases.length === 0" class="p-12 text-center text-slate-500 space-y-3">
                        <span class="text-4xl block">📦</span>
                        <p class="font-bold text-slate-700">Aucun approvisionnement enregistré</p>
                        <p class="text-xs text-slate-400 max-w-md mx-auto">
                            Enregistrez vos réceptions de marchandises pour mettre à jour vos stocks et recalculer automatiquement votre CMUP.
                        </p>
                        <div class="flex items-center justify-center gap-3 pt-2">
                            <button
                                v-if="suppliers.length === 0"
                                @click="openCreateSupplierModal"
                                class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold text-xs shadow-sm cursor-pointer flex items-center gap-1.5"
                            >
                                <span>1. Créer un fournisseur d'abord</span>
                            </button>
                            <button
                                @click="openCreatePurchaseModal"
                                class="px-4 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-bold text-xs shadow-sm cursor-pointer flex items-center gap-1.5"
                            >
                                <span>+ Nouvel Approvisionnement</span>
                            </button>
                        </div>
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                                    <th class="py-3 px-4">N° Bon</th>
                                    <th class="py-3 px-4">Fournisseur & Date</th>
                                    <th class="py-3 px-4">Boutique</th>
                                    <th class="py-3 px-4 text-right">Montant Total</th>
                                    <th class="py-3 px-4 text-center">Paiement</th>
                                    <th class="py-3 px-4 text-center">Statut Réception</th>
                                    <th class="py-3 px-4 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr v-for="p in purchases" :key="p.id" class="hover:bg-slate-50/70 transition">
                                    <td class="py-3.5 px-4 font-mono font-bold text-slate-900 text-xs">
                                        {{ p.purchase_number }}
                                    </td>

                                    <td class="py-3.5 px-4">
                                        <strong class="text-slate-900 block leading-tight">{{ p.supplier?.name }}</strong>
                                        <span class="text-[11px] text-slate-400">{{ formatDate(p.created_at) }}</span>
                                    </td>

                                    <td class="py-3.5 px-4 text-xs font-semibold text-slate-600">
                                        {{ p.store?.name }}
                                    </td>

                                    <td class="py-3.5 px-4 text-right font-mono font-bold text-slate-900">
                                        {{ formatCurrency(p.total_amount) }}
                                    </td>

                                    <td class="py-3.5 px-4 text-center">
                                        <span
                                            class="inline-block px-2.5 py-1 rounded-lg text-xs font-bold font-mono"
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': p.payment_status === 'paid',
                                                'bg-amber-100 text-amber-800': p.payment_status === 'partial',
                                                'bg-rose-100 text-rose-800': p.payment_status === 'unpaid',
                                            }"
                                        >
                                            {{ p.payment_status === 'paid' ? 'Soldé' : (p.payment_status === 'partial' ? 'Acompte' : 'À crédit') }}
                                        </span>
                                    </td>

                                    <td class="py-3.5 px-4 text-center">
                                        <span
                                            v-if="p.status === 'received'"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                        >
                                            <span>✓ Réceptionné</span>
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                        >
                                            <span>⏳ En attente</span>
                                        </span>
                                    </td>

                                    <td class="py-3.5 px-4 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button
                                                v-if="p.status === 'ordered'"
                                                @click="receiveOrder(p)"
                                                :disabled="receivingId === p.id"
                                                class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs transition cursor-pointer shadow-xs disabled:opacity-50"
                                            >
                                                {{ receivingId === p.id ? 'Réception...' : '📥 Réceptionner' }}
                                            </button>

                                            <button
                                                @click="openPurchaseDetailModal(p)"
                                                class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition cursor-pointer text-xs"
                                                title="Détail des articles et coûts"
                                            >
                                                👁️
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- CONTENU DE L'ONGLET 2 : FOURNISSEURS -->
            <div v-else class="space-y-6">
                <!-- TABLEAU DES FOURNISSEURS -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div v-if="loadingSuppliers" class="p-12 text-center text-slate-500">
                        Chargement des fournisseurs...
                    </div>

                    <div v-else-if="suppliers.length === 0" class="p-12 text-center text-slate-500 space-y-2">
                        <span class="text-4xl block">🏭</span>
                        <p class="font-bold text-slate-700">Aucun fournisseur enregistré</p>
                        <p class="text-xs text-slate-400">Ajoutez vos fournisseurs pour enregistrer vos achats et suivre leurs dettes.</p>
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                                    <th class="py-3 px-4">Fournisseur</th>
                                    <th class="py-3 px-4">Contact</th>
                                    <th class="py-3 px-4">Téléphone</th>
                                    <th class="py-3 px-4">IFU</th>
                                    <th class="py-3 px-4 text-right">Dette envers Fournisseur</th>
                                    <th class="py-3 px-4 text-center">Bons</th>
                                    <th class="py-3 px-4 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr v-for="s in suppliers" :key="s.id" class="hover:bg-slate-50/70 transition">
                                    <td class="py-3.5 px-4 font-bold text-slate-900">
                                        {{ s.name }}
                                        <span class="text-[11px] font-normal text-slate-400 block">{{ s.address || 'Aucune adresse' }}</span>
                                    </td>

                                    <td class="py-3.5 px-4 text-slate-600">
                                        {{ s.contact_person || '—' }}
                                    </td>

                                    <td class="py-3.5 px-4 font-mono text-xs">
                                        {{ s.phone || '—' }}
                                    </td>

                                    <td class="py-3.5 px-4 font-mono text-xs text-slate-500">
                                        {{ s.tax_number || '—' }}
                                    </td>

                                    <td class="py-3.5 px-4 text-right font-mono font-bold">
                                        <span :class="s.current_debt > 0 ? 'text-rose-600' : 'text-slate-500'">
                                            {{ formatCurrency(s.current_debt) }}
                                        </span>
                                    </td>

                                    <td class="py-3.5 px-4 text-center font-mono text-xs text-slate-500">
                                        {{ s.purchases_count ?? 0 }}
                                    </td>

                                    <td class="py-3.5 px-4 text-right">
                                        <button
                                            @click="openEditSupplierModal(s)"
                                            class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition cursor-pointer"
                                            title="Modifier"
                                        >
                                            ✏️
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL NOUVEL APPROVISIONNEMENT -->
        <div v-if="showPurchaseModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-2xl w-full p-6 shadow-2xl space-y-4 max-h-[90vh] flex flex-col">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 shrink-0">
                    <h3 class="text-lg font-bold text-slate-900">Nouvel Approvisionnement (Achat Stock)</h3>
                    <button @click="showPurchaseModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <form @submit.prevent="submitPurchase" class="flex-1 overflow-y-auto space-y-4 pr-1">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-bold text-slate-600 uppercase">Fournisseur *</label>
                                <button
                                    type="button"
                                    @click="openCreateSupplierModal"
                                    class="text-xs font-bold text-sky-600 hover:text-sky-500 cursor-pointer flex items-center gap-0.5"
                                >
                                    <span>+ Nouveau</span>
                                </button>
                            </div>
                            <select
                                v-model="purchaseForm.supplier_id"
                                required
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                                :class="{'border-amber-400 bg-amber-50/40': suppliers.length === 0}"
                            >
                                <option :value="null" disabled>
                                    {{ suppliers.length === 0 ? '⚠️ Aucun fournisseur (Cliquez sur + Nouveau)' : 'Sélectionner un fournisseur...' }}
                                </option>
                                <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>

                            <div v-if="suppliers.length === 0" class="mt-2 p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800 flex items-center justify-between gap-2">
                                <span>Aucun fournisseur enregistré.</span>
                                <button
                                    type="button"
                                    @click="openCreateSupplierModal"
                                    class="px-2.5 py-1 rounded-lg bg-amber-600 text-white font-bold text-[11px] hover:bg-amber-700 cursor-pointer shrink-0"
                                >
                                    Créer maintenant
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Boutique de destination *</label>
                            <div class="px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800">
                                {{ authStore.currentStore?.name || 'Boutique Principale' }}
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Statut initial</label>
                            <select
                                v-model="purchaseForm.status"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            >
                                <option value="received">📥 Reçu immédiatement (Entre en stock + CMUP)</option>
                                <option value="ordered">⏳ Bon de commande (En attente de livraison)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Date de livraison prévue</label>
                            <input
                                v-model="purchaseForm.delivery_date"
                                type="date"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>
                    </div>

                    <!-- Lignes d'articles -->
                    <div class="space-y-2 pt-2 border-t border-slate-100">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-bold text-slate-700 uppercase">Articles à approvisionner</label>
                            <button
                                type="button"
                                @click="addPurchaseItem"
                                class="text-xs font-bold text-sky-600 hover:text-sky-500 cursor-pointer"
                            >
                                + Ajouter une ligne
                            </button>
                        </div>

                        <div
                            v-for="(item, idx) in purchaseForm.items"
                            :key="idx"
                            class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 flex flex-col sm:flex-row items-center gap-2.5"
                        >
                            <div class="flex-1 w-full">
                                <select
                                    v-model="item.product_id"
                                    @change="onProductSelect(item)"
                                    required
                                    class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs outline-none"
                                >
                                    <option :value="null" disabled>Sélectionner un produit...</option>
                                    <option v-for="prod in products" :key="prod.id" :value="prod.id">
                                        {{ prod.name }} (Actuel: {{ formatCurrency(prod.purchase_price) }})
                                    </option>
                                </select>
                            </div>

                            <div class="w-24">
                                <input
                                    v-model.number="item.quantity"
                                    type="number"
                                    min="1"
                                    placeholder="Qté"
                                    required
                                    class="w-full px-2.5 py-2 bg-white border border-slate-200 rounded-lg text-xs font-mono text-center outline-none"
                                />
                            </div>

                            <div class="w-32">
                                <input
                                    v-model.number="item.unit_cost"
                                    type="number"
                                    min="0"
                                    placeholder="Prix Achat"
                                    required
                                    class="w-full px-2.5 py-2 bg-white border border-slate-200 rounded-lg text-xs font-mono text-right outline-none"
                                />
                            </div>

                            <div class="w-28 text-right font-mono font-bold text-xs text-slate-800">
                                {{ formatCurrency((item.quantity || 0) * (item.unit_cost || 0)) }}
                            </div>

                            <button
                                v-if="purchaseForm.items.length > 1"
                                type="button"
                                @click="removePurchaseItem(idx)"
                                class="text-rose-500 hover:text-rose-700 p-1 cursor-pointer"
                            >
                                ✕
                            </button>
                        </div>
                    </div>

                    <!-- Total de la commande -->
                    <div class="p-3 bg-slate-900 text-white rounded-xl flex items-center justify-between font-bold">
                        <span class="text-xs uppercase tracking-wider">Total Commande :</span>
                        <span class="text-base font-mono text-sky-400">{{ formatCurrency(calculatedPurchaseTotal) }}</span>
                    </div>

                    <!-- Conditions de paiement -->
                    <div class="grid grid-cols-2 gap-3 pt-2">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Montant Réglé (Acompte / Comptant)</label>
                            <input
                                v-model.number="purchaseForm.paid_amount"
                                type="number"
                                min="0"
                                :max="calculatedPurchaseTotal"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm font-mono outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Mode de règlement</label>
                            <select
                                v-model="purchaseForm.payment_method"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            >
                                <option value="cash">💵 Espèces</option>
                                <option value="bank_transfer">🏦 Virement Bancaire</option>
                                <option value="momo">📱 Mobile Money</option>
                                <option value="credit">📝 À Crédit (Dette Fournisseur)</option>
                            </select>
                        </div>
                    </div>

                    <div v-if="purchaseError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                        {{ purchaseError }}
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 shrink-0">
                        <button
                            type="button"
                            @click="showPurchaseModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="savingPurchase"
                            class="px-6 py-2.5 rounded-xl text-xs font-bold bg-sky-600 hover:bg-sky-500 text-white cursor-pointer shadow-md disabled:opacity-50"
                        >
                            {{ savingPurchase ? 'Validation...' : 'Valider l’Approvisionnement' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL DÉTAILS D'UN ACHAT -->
        <div v-if="showDetailModal && selectedPurchase" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Détail du Bon #{{ selectedPurchase.purchase_number }}</h3>
                        <p class="text-xs text-slate-400">Fournisseur : {{ selectedPurchase.supplier?.name }}</p>
                    </div>
                    <button @click="showDetailModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <div class="space-y-3">
                    <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden text-xs">
                        <div
                            v-for="item in selectedPurchase.items"
                            :key="item.id"
                            class="p-3 flex items-center justify-between"
                        >
                            <div>
                                <span class="font-bold text-slate-900 block">{{ item.product?.name }}</span>
                                <span class="text-slate-400 font-mono text-[11px]">{{ item.quantity }} unité(s) × {{ formatCurrency(item.unit_cost) }}</span>
                            </div>
                            <span class="font-mono font-bold text-slate-800">{{ formatCurrency(item.total_cost) }}</span>
                        </div>
                    </div>

                    <div class="p-3 bg-slate-50 rounded-xl text-xs space-y-1.5">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Montant Total :</span>
                            <strong class="font-mono text-slate-900">{{ formatCurrency(selectedPurchase.total_amount) }}</strong>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Montant Réglé :</span>
                            <span class="font-mono text-emerald-600 font-bold">{{ formatCurrency(selectedPurchase.paid_amount) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Reliquat Dû :</span>
                            <span class="font-mono text-rose-600 font-bold">{{ formatCurrency(selectedPurchase.total_amount - selectedPurchase.paid_amount) }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end pt-3 border-t border-slate-100">
                    <button
                        @click="showDetailModal = false"
                        class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 cursor-pointer"
                    >
                        Fermer
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL FOURNISSEUR (CRÉATION / MODIFICATION) -->
        <div v-if="showSupplierModal" class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/70 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-lg font-bold text-slate-900">
                        {{ editingSupplier ? 'Modifier le Fournisseur' : 'Nouveau Fournisseur' }}
                    </h3>
                    <button @click="showSupplierModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <form @submit.prevent="saveSupplier" class="space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Nom de l’entreprise / Fournisseur *</label>
                        <input
                            v-model="supplierForm.name"
                            required
                            type="text"
                            placeholder="Ex: Brasserie du Bénin, SCB Ciments"
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Interlocuteur</label>
                            <input
                                v-model="supplierForm.contact_person"
                                type="text"
                                placeholder="Commercial, Responsable"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Téléphone</label>
                            <input
                                v-model="supplierForm.phone"
                                type="text"
                                placeholder="+229 97 00 00 00"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm font-mono outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Email</label>
                            <input
                                v-model="supplierForm.email"
                                type="email"
                                placeholder="contact@fournisseur.bj"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">N° IFU</label>
                            <input
                                v-model="supplierForm.tax_number"
                                type="text"
                                placeholder="Numéro IFU"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm font-mono outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Adresse</label>
                        <input
                            v-model="supplierForm.address"
                            type="text"
                            placeholder="Ville, zone industrielle..."
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <div v-if="supplierError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                        {{ supplierError }}
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showSupplierModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="savingSupplier"
                            class="px-5 py-2 rounded-xl text-xs font-bold bg-sky-600 hover:bg-sky-500 text-white cursor-pointer shadow-sm disabled:opacity-50"
                        >
                            {{ savingSupplier ? 'Enregistrement...' : 'Enregistrer' }}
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
const activeTab = ref('purchases');

// Données
const purchases = ref([]);
const suppliers = ref([]);
const products = ref([]);
const loadingPurchases = ref(false);
const loadingSuppliers = ref(false);

// Modal Approvisionnement
const showPurchaseModal = ref(false);
const savingPurchase = ref(false);
const purchaseError = ref('');
const purchaseForm = reactive({
    supplier_id: null,
    status: 'received',
    delivery_date: null,
    paid_amount: 0,
    payment_method: 'cash',
    notes: '',
    items: [
        { product_id: null, quantity: 1, unit_cost: 0 },
    ],
});

// Modal Détails
const showDetailModal = ref(false);
const selectedPurchase = ref(null);
const receivingId = ref(null);

// Modal Fournisseur
const showSupplierModal = ref(false);
const editingSupplier = ref(null);
const savingSupplier = ref(false);
const supplierError = ref('');
const supplierForm = reactive({
    name: '',
    contact_person: '',
    phone: '',
    email: '',
    tax_number: '',
    address: '',
    notes: '',
});

// Computed KPIs
const totalPurchasesAmount = computed(() => {
    return purchases.value.reduce((sum, p) => sum + (p.total_amount || 0), 0);
});

const pendingPurchasesCount = computed(() => {
    return purchases.value.filter(p => p.status === 'ordered').length;
});

const totalSupplierDebt = computed(() => {
    return suppliers.value.reduce((sum, s) => sum + (s.current_debt || 0), 0);
});

const calculatedPurchaseTotal = computed(() => {
    return purchaseForm.items.reduce((sum, it) => sum + ((it.quantity || 0) * (it.unit_cost || 0)), 0);
});

// Fetching
const fetchPurchases = async () => {
    loadingPurchases.value = true;
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/purchases', { params: { store_id: storeId } });
        purchases.value = res.data.data?.data || res.data.data || [];
    } catch (e) {
        console.error('Erreur chargement achats', e);
    } finally {
        loadingPurchases.value = false;
    }
};

const fetchSuppliers = async () => {
    loadingSuppliers.value = true;
    try {
        const res = await api.get('/suppliers', { params: { all: true } });
        suppliers.value = res.data.data || [];
    } catch (e) {
        console.error('Erreur chargement fournisseurs', e);
    } finally {
        loadingSuppliers.value = false;
    }
};

const fetchProducts = async () => {
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/products', { params: { store_id: storeId, all: true } });
        const raw = res.data.products?.data || res.data.products || res.data.data || [];
        products.value = Array.isArray(raw) ? raw : [];
    } catch (e) {
        console.error('Erreur produits', e);
    }
};

// Form Approvisionnement
const openCreatePurchaseModal = () => {
    purchaseForm.supplier_id = suppliers.value[0]?.id || null;
    purchaseForm.status = 'received';
    purchaseForm.delivery_date = null;
    purchaseForm.paid_amount = 0;
    purchaseForm.payment_method = 'cash';
    purchaseForm.notes = '';
    purchaseForm.items = [
        { product_id: products.value[0]?.id || null, quantity: 1, unit_cost: products.value[0]?.purchase_price || 0 },
    ];
    purchaseError.value = '';
    showPurchaseModal.value = true;
};

const addPurchaseItem = () => {
    purchaseForm.items.push({
        product_id: null,
        quantity: 1,
        unit_cost: 0,
    });
};

const removePurchaseItem = (index) => {
    purchaseForm.items.splice(index, 1);
};

const onProductSelect = (item) => {
    const prod = products.value.find(p => p.id === item.product_id);
    if (prod) {
        item.unit_cost = prod.purchase_price || 0;
    }
};

const submitPurchase = async () => {
    savingPurchase.value = true;
    purchaseError.value = '';
    try {
        const storeId = authStore.currentStore?.id;
        await api.post('/purchases', {
            store_id: storeId,
            supplier_id: purchaseForm.supplier_id,
            status: purchaseForm.status,
            delivery_date: purchaseForm.delivery_date,
            paid_amount: purchaseForm.paid_amount || 0,
            payment_method: purchaseForm.payment_method,
            notes: purchaseForm.notes,
            items: purchaseForm.items,
        });

        showPurchaseModal.value = false;
        await fetchPurchases();
        await fetchSuppliers();
        await fetchProducts(); // Mettre à jour les CMUP
    } catch (err) {
        if (err.response?.data?.errors) {
            purchaseError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            purchaseError.value = err.response?.data?.message || 'Erreur lors de l’approvisionnement.';
        }
    } finally {
        savingPurchase.value = false;
    }
};

const openPurchaseDetailModal = (purchase) => {
    selectedPurchase.value = purchase;
    showDetailModal.value = true;
};

const receiveOrder = async (purchase) => {
    receivingId.value = purchase.id;
    try {
        await api.post(`/purchases/${purchase.id}/receive`);
        await fetchPurchases();
        await fetchProducts();
    } catch (e) {
        console.error('Erreur réception', e);
    } finally {
        receivingId.value = null;
    }
};

// Form Fournisseur
const openCreateSupplierModal = () => {
    editingSupplier.value = null;
    supplierForm.name = '';
    supplierForm.contact_person = '';
    supplierForm.phone = '';
    supplierForm.email = '';
    supplierForm.tax_number = '';
    supplierForm.address = '';
    supplierForm.notes = '';
    supplierError.value = '';
    showSupplierModal.value = true;
};

const openEditSupplierModal = (supplier) => {
    editingSupplier.value = supplier;
    supplierForm.name = supplier.name;
    supplierForm.contact_person = supplier.contact_person || '';
    supplierForm.phone = supplier.phone || '';
    supplierForm.email = supplier.email || '';
    supplierForm.tax_number = supplier.tax_number || '';
    supplierForm.address = supplier.address || '';
    supplierForm.notes = supplier.notes || '';
    supplierError.value = '';
    showSupplierModal.value = true;
};

const saveSupplier = async () => {
    savingSupplier.value = true;
    supplierError.value = '';
    try {
        let newSupplierId = null;
        if (editingSupplier.value) {
            await api.put(`/suppliers/${editingSupplier.value.id}`, supplierForm);
        } else {
            const res = await api.post('/suppliers', supplierForm);
            newSupplierId = res.data?.data?.id;
        }
        showSupplierModal.value = false;
        await fetchSuppliers();
        if (newSupplierId) {
            purchaseForm.supplier_id = newSupplierId;
        }
    } catch (err) {
        if (err.response?.data?.errors) {
            supplierError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            supplierError.value = err.response?.data?.message || 'Erreur lors de l’enregistrement.';
        }
    } finally {
        savingSupplier.value = false;
    }
};

const formatCurrency = (val) => {
    if (val === null || val === undefined) return '0 FCFA';
    return Number(val).toLocaleString('fr-FR') + ' FCFA';
};

const formatDate = (isoStr) => {
    if (!isoStr) return '';
    return new Date(isoStr).toLocaleDateString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
};

onMounted(() => {
    fetchPurchases();
    fetchSuppliers();
    fetchProducts();
});
</script>
