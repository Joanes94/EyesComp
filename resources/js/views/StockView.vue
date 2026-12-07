<template>
    <AppLayout
        pageTitle="Gestion des Stocks"
        pageSubtitle="Suivi en temps réel des niveaux et régularisations (RG-01)"
    >
        <template #header-actions>
            <button
                @click="openAdjustmentModal()"
                class="px-4 sm:px-5 py-2.5 bg-amber-600 hover:bg-amber-700 active:scale-95 text-white text-xs sm:text-sm font-bold rounded-xl shadow-sm transition flex items-center gap-2 cursor-pointer"
            >
                <span>⚡ Ajustement Stock</span>
            </button>
        </template>

        <!-- Contenu Principal -->
        <div class="max-w-7xl mx-auto space-y-6">
            <!-- Cartes d'indicateurs clés (KPIs) -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-sky-100 text-sky-600 flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Références</div>
                        <div class="text-2xl font-bold text-slate-900">{{ pagination.total || 0 }} articles</div>
                    </div>
                </div>

                <div
                    @click="setFilter(filterMode === 'low_stock' ? null : 'low_stock')"
                    class="bg-white p-5 rounded-2xl border transition cursor-pointer shadow-xs flex items-center justify-between"
                    :class="filterMode === 'low_stock' ? 'border-amber-500 ring-2 ring-amber-200 bg-amber-50/30' : 'border-slate-200 hover:border-amber-300'"
                >
                    <div class="flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Stock Faible (Seuil)</div>
                            <div class="text-2xl font-bold text-amber-600">{{ lowStockCount }} alertes</div>
                        </div>
                    </div>
                    <span v-if="filterMode === 'low_stock'" class="text-xs bg-amber-500 text-white font-bold px-2 py-1 rounded-md">Filtre actif</span>
                </div>

                <div
                    @click="setFilter(filterMode === 'out_of_stock' ? null : 'out_of_stock')"
                    class="bg-white p-5 rounded-2xl border transition cursor-pointer shadow-xs flex items-center justify-between"
                    :class="filterMode === 'out_of_stock' ? 'border-rose-500 ring-2 ring-rose-200 bg-rose-50/30' : 'border-slate-200 hover:border-rose-300'"
                >
                    <div class="flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                            </svg>
                        </div>
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Ruptures Totales</div>
                            <div class="text-2xl font-bold text-rose-600">{{ outOfStockCount }} produits</div>
                        </div>
                    </div>
                    <span v-if="filterMode === 'out_of_stock'" class="text-xs bg-rose-500 text-white font-bold px-2 py-1 rounded-md">Filtre actif</span>
                </div>
            </div>

            <!-- Filtres et Recherche -->
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs flex flex-col md:flex-row gap-4 items-center justify-between">
                <div class="relative w-full md:w-96">
                    <input
                        v-model="searchQuery"
                        @input="handleSearch"
                        type="text"
                        placeholder="Recherche par nom, SKU ou code-barres..."
                        class="w-full pl-11 pr-4 py-3 rounded-xl border border-slate-200 text-base focus:ring-2 focus:ring-sky-500 focus:outline-none placeholder:text-slate-400"
                    />
                    <svg class="w-5 h-5 text-slate-400 absolute left-3.5 top-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>

                <div class="flex items-center gap-3 w-full md:w-auto">
                    <select
                        v-model="selectedCategory"
                        @change="fetchStockOverview"
                        class="px-4 py-3 rounded-xl border border-slate-200 text-sm font-medium bg-white focus:ring-2 focus:ring-sky-500 text-slate-700 flex-1 md:flex-initial"
                    >
                        <option value="">Toutes les catégories</option>
                        <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                    </select>

                    <button
                        @click="openGlobalMovementsModal"
                        class="px-4 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl text-sm font-semibold text-slate-700 transition flex items-center gap-2 cursor-pointer"
                    >
                        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>Historique Global</span>
                    </button>
                </div>
            </div>

            <!-- Tableau des Stocks -->
            <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                <div v-if="loading" class="p-12 text-center text-slate-500">
                    <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-sky-600 border-t-transparent mb-3"></div>
                    <div>Chargement des niveaux de stocks en temps réel...</div>
                </div>

                <div v-else-if="products.length === 0" class="p-12 text-center text-slate-500">
                    <p class="text-lg font-medium">Aucun produit ne correspond à ces critères.</p>
                    <p class="text-sm mt-1">Modifiez vos filtres ou effectuez un approvisionnement.</p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-base">
                        <thead>
                            <tr class="bg-slate-50 text-slate-600 text-xs font-bold uppercase tracking-wider border-b border-slate-200">
                                <th class="py-4 px-6">Produit</th>
                                <th class="py-4 px-6">Catégorie</th>
                                <th class="py-4 px-6 text-right">Prix Achat</th>
                                <th class="py-4 px-6 text-right">Prix Vente</th>
                                <th class="py-4 px-6 text-center">Stock Actuel (RG-01)</th>
                                <th class="py-4 px-6 text-center">Seuil Alerte</th>
                                <th class="py-4 px-6 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="prod in products" :key="prod.id" class="hover:bg-slate-50/80 transition">
                                <!-- Produit avec image -->
                                <td class="py-4 px-6 flex items-center gap-3">
                                    <div class="w-12 h-12 rounded-xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center shrink-0">
                                        <img v-if="prod.image_url" :src="prod.image_url" alt="" class="w-full h-full object-cover" />
                                        <svg v-else class="w-6 h-6 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                    </div>
                                    <div>
                                        <div class="font-bold text-slate-900">{{ prod.name }}</div>
                                        <div class="text-xs text-slate-500 font-mono">
                                            {{ prod.sku || 'Sans SKU' }} <span v-if="prod.barcode">• {{ prod.barcode }}</span>
                                        </div>
                                    </div>
                                </td>

                                <!-- Catégorie -->
                                <td class="py-4 px-6">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-700">
                                        {{ prod.category?.name || 'Général' }}
                                    </span>
                                </td>

                                <!-- Prix Achat -->
                                <td class="py-4 px-6 text-right font-medium text-slate-600">
                                    {{ formatCurrency(prod.purchase_price) }}
                                </td>

                                <!-- Prix Vente -->
                                <td class="py-4 px-6 text-right font-semibold text-slate-900">
                                    {{ formatCurrency(prod.sale_price) }}
                                </td>

                                <!-- Stock Actuel (Calculé d'après RG-01) -->
                                <td class="py-4 px-6 text-center">
                                    <span
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl font-bold text-sm"
                                        :class="{
                                            'bg-rose-100 text-rose-800 border border-rose-200': prod.current_stock <= 0,
                                            'bg-amber-100 text-amber-800 border border-amber-200': prod.current_stock > 0 && prod.current_stock <= prod.alert_threshold,
                                            'bg-emerald-100 text-emerald-800 border border-emerald-200': prod.current_stock > prod.alert_threshold
                                        }"
                                    >
                                        <span class="w-2 h-2 rounded-full" :class="{
                                            'bg-rose-500': prod.current_stock <= 0,
                                            'bg-amber-500': prod.current_stock > 0 && prod.current_stock <= prod.alert_threshold,
                                            'bg-emerald-500': prod.current_stock > prod.alert_threshold
                                        }"></span>
                                        {{ prod.current_stock }} {{ prod.base_unit || 'u' }}
                                    </span>
                                </td>

                                <!-- Seuil Alerte -->
                                <td class="py-4 px-6 text-center font-medium text-slate-500">
                                    {{ prod.alert_threshold }} {{ prod.base_unit || 'u' }}
                                </td>

                                <!-- Actions -->
                                <td class="py-4 px-6 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <button
                                            @click="openAdjustmentModal(prod)"
                                            class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-700 text-xs font-bold rounded-lg border border-amber-200 transition cursor-pointer"
                                            title="Ajuster le stock manuellement"
                                        >
                                            Ajuster
                                        </button>
                                        <button
                                            @click="openProductMovements(prod)"
                                            class="px-3 py-1.5 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-semibold rounded-lg border border-slate-200 transition cursor-pointer"
                                            title="Voir l'historique des mouvements"
                                        >
                                            Mouvements
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="pagination.total > pagination.per_page" class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-sm text-slate-600">
                    <div>
                        Affichage de {{ pagination.from || 1 }} à {{ pagination.to || products.length }} sur {{ pagination.total }} produits
                    </div>
                    <div class="flex gap-1">
                        <button
                            :disabled="pagination.current_page <= 1"
                            @click="changePage(pagination.current_page - 1)"
                            class="px-3 py-1 rounded-lg border border-slate-300 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-white"
                        >
                            Précédent
                        </button>
                        <button
                            :disabled="pagination.current_page >= pagination.last_page"
                            @click="changePage(pagination.current_page + 1)"
                            class="px-3 py-1 rounded-lg border border-slate-300 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-white"
                        >
                            Suivant
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Ajustement de Stock (F-STK-03) -->
        <div v-if="showAdjustModal" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-100 overflow-hidden text-base">
                <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">⚡ Ajustement Manuel de Stock</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Régularisation événementielle avec motif obligatoire (F-STK-03)</p>
                    </div>
                    <button @click="showAdjustModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
                </div>

                <form @submit.prevent="submitAdjustment" class="p-6 space-y-5">
                    <!-- Produit -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Produit concerné *</label>
                        <select
                            v-model="adjustForm.product_id"
                            required
                            class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm font-medium focus:ring-2 focus:ring-sky-500"
                        >
                            <option value="" disabled>Sélectionner un produit</option>
                            <option v-for="p in allProductsList" :key="p.id" :value="p.id">
                                {{ p.name }} (Actuel : {{ p.current_stock ?? p.stock ?? '?' }} {{ p.base_unit || 'u' }})
                            </option>
                        </select>
                    </div>

                    <!-- Direction de l'ajustement -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Type d'opération *</label>
                        <div class="grid grid-cols-2 gap-3">
                            <label
                                @click="adjustForm.reason = 'casse'"
                                class="flex items-center justify-center gap-2 p-3 rounded-xl border text-sm font-bold cursor-pointer transition"
                                :class="adjustForm.direction === 'out' ? 'bg-rose-50 border-rose-400 text-rose-700 shadow-xs' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                            >
                                <input type="radio" v-model="adjustForm.direction" value="out" class="sr-only" />
                                <span>📉 Sortie / Déduction (-)</span>
                            </label>
                            <label
                                @click="adjustForm.reason = 'approvisionnement'"
                                class="flex items-center justify-center gap-2 p-3 rounded-xl border text-sm font-bold cursor-pointer transition"
                                :class="adjustForm.direction === 'in' ? 'bg-emerald-50 border-emerald-400 text-emerald-700 shadow-xs' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                            >
                                <input type="radio" v-model="adjustForm.direction" value="in" class="sr-only" />
                                <span>📈 Entrée / Ajout (+)</span>
                            </label>
                        </div>
                    </div>

                    <!-- Quantité -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Quantité à ajuster *</label>
                        <input
                            v-model.number="adjustForm.quantity"
                            type="number"
                            min="1"
                            step="1"
                            required
                            placeholder="Ex: 5"
                            class="w-full px-4 py-3 rounded-xl border border-slate-300 text-base font-bold focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <!-- Motif obligatoire (F-STK-03) -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Motif d'ajustement (Obligatoire) *</label>
                        <select
                            v-model="adjustForm.reason"
                            required
                            class="w-full px-4 py-3 rounded-xl border border-slate-300 text-sm font-medium focus:ring-2 focus:ring-sky-500"
                        >
                            <option value="" disabled>Sélectionner le motif réglementaire</option>
                            <template v-if="adjustForm.direction === 'in'">
                                <option value="approvisionnement">📥 Approvisionnement / Réception directe</option>
                                <option value="retour_client">🔄 Retour marchandise client</option>
                                <option value="surplus">✨ Surplus physique constaté</option>
                                <option value="don">🎁 Don / Échantillon reçu</option>
                                <option value="erreur">✏️ Erreur de saisie / Correction comptage</option>
                                <option value="autre">⚙️ Autre motif d'entrée</option>
                            </template>
                            <template v-else>
                                <option value="casse">💥 Casse / Dégradation de marchandise</option>
                                <option value="vol">🚨 Vol constaté en magasin</option>
                                <option value="perte">🔍 Perte / Disparition inexpliquée</option>
                                <option value="peremption">⏳ Péremption / Date limite dépassée</option>
                                <option value="consommation_interne">☕ Consommation interne / Test</option>
                                <option value="vente_directe">🏷️ Vente directe / Sortie manuelle</option>
                                <option value="don">🎁 Don / Échantillon offert</option>
                                <option value="erreur">✏️ Erreur de saisie / Correction comptage</option>
                                <option value="autre">⚙️ Autre motif de sortie</option>
                            </template>
                        </select>
                    </div>

                    <!-- Notes / Justification -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Notes & Justification</label>
                        <textarea
                            v-model="adjustForm.notes"
                            rows="2"
                            placeholder="Précisez le contexte de cet ajustement..."
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500"
                        ></textarea>
                    </div>

                    <div v-if="adjustError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                        {{ adjustError }}
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showAdjustModal = false"
                            class="px-5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="adjustLoading"
                            class="px-6 py-2.5 bg-amber-600 hover:bg-amber-700 active:scale-95 disabled:opacity-50 text-white text-sm font-bold rounded-xl shadow-sm transition cursor-pointer"
                        >
                            {{ adjustLoading ? 'Enregistrement...' : 'Confirmer l’Ajustement' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Historique des Mouvements (F-STK-02) -->
        <div v-if="showMovementsModal" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-3xl w-full shadow-2xl border border-slate-100 overflow-hidden text-base">
                <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">
                            📜 Historique des Mouvements
                            <span v-if="selectedProductForMovements" class="text-sky-600 font-normal">({{ selectedProductForMovements.name }})</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Traçabilité complète avec date, utilisateur et document source (F-STK-02)</p>
                    </div>
                    <button @click="showMovementsModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
                </div>

                <div class="p-6 max-h-96 overflow-y-auto">
                    <div v-if="movementsLoading" class="py-8 text-center text-slate-500">
                        Chargement des mouvements...
                    </div>
                    <div v-else-if="movementsList.length === 0" class="py-8 text-center text-slate-500">
                        Aucun mouvement enregistré pour le moment.
                    </div>
                    <div v-else class="space-y-3">
                        <div
                            v-for="mov in movementsList"
                            :key="mov.id"
                            class="p-4 rounded-xl border border-slate-200 flex items-center justify-between hover:bg-slate-50 transition"
                        >
                            <div class="space-y-1">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="px-2.5 py-0.5 rounded-md text-xs font-bold uppercase tracking-wider"
                                        :class="{
                                            'bg-emerald-100 text-emerald-800': mov.type === 'purchase' || mov.type === 'transfer_in' || (mov.quantity > 0 && mov.type === 'adjustment'),
                                            'bg-rose-100 text-rose-800': mov.type === 'sale' || mov.type === 'transfer_out' || (mov.quantity < 0 && mov.type === 'adjustment'),
                                            'bg-sky-100 text-sky-800': mov.type === 'inventory'
                                        }"
                                    >
                                        {{ translateMovementType(mov.type) }}
                                    </span>
                                    <span class="text-xs text-slate-500 font-mono">{{ formatDate(mov.created_at) }}</span>
                                    <span v-if="mov.reference_number" class="text-xs font-semibold bg-slate-100 px-2 py-0.5 rounded text-slate-700">
                                        #{{ mov.reference_number }}
                                    </span>
                                </div>
                                <div class="text-sm text-slate-700">
                                    <span class="font-medium">{{ mov.product?.name || 'Produit' }}</span>
                                    <span v-if="mov.reason" class="text-amber-700 ml-2 font-semibold">({{ mov.reason }})</span>
                                    <span v-if="mov.notes" class="text-slate-500 text-xs block mt-0.5">{{ mov.notes }}</span>
                                </div>
                                <div class="text-xs text-slate-400">
                                    Opéré par : <span class="font-medium text-slate-600">{{ mov.user?.name || 'Système' }}</span>
                                </div>
                            </div>

                            <div class="text-right">
                                <div
                                    class="text-lg font-black font-mono"
                                    :class="mov.quantity > 0 ? 'text-emerald-600' : 'text-rose-600'"
                                >
                                    {{ mov.quantity > 0 ? '+' : '' }}{{ mov.quantity }}
                                </div>
                                <div class="text-xs text-slate-400">
                                    CMP: {{ formatCurrency(mov.unit_cost) }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-end">
                    <button
                        @click="showMovementsModal = false"
                        class="px-5 py-2 bg-slate-200 hover:bg-slate-300 font-bold text-sm text-slate-700 rounded-xl cursor-pointer"
                    >
                        Fermer
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import AppLayout from '../layouts/AppLayout.vue';
import { useAuthStore } from '../stores/auth';
import api from '../api';

const authStore = useAuthStore();

const loading = ref(false);
const products = ref([]);
const allProductsList = ref([]);
const categories = ref([]);
const searchQuery = ref('');
const selectedCategory = ref('');
const filterMode = ref(null); // null, 'low_stock', 'out_of_stock'

const lowStockCount = ref(0);
const outOfStockCount = ref(0);

const pagination = reactive({
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 0,
    from: 0,
    to: 0,
});

// Modal Ajustement
const showAdjustModal = ref(false);
const adjustLoading = ref(false);
const adjustError = ref('');
const adjustForm = reactive({
    product_id: '',
    direction: 'out',
    quantity: 1,
    reason: '',
    notes: '',
});

// Modal Mouvements
const showMovementsModal = ref(false);
const movementsLoading = ref(false);
const movementsList = ref([]);
const selectedProductForMovements = ref(null);

const fetchStockOverview = async (page = 1) => {
    loading.value = true;
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/stock/overview', {
            params: {
                store_id: storeId,
                page,
                search: searchQuery.value || undefined,
                category_id: selectedCategory.value || undefined,
                filter: filterMode.value || undefined,
            },
        });

        const data = res.data.data;
        products.value = data.data;
        pagination.current_page = data.current_page;
        pagination.last_page = data.last_page;
        pagination.per_page = data.per_page;
        pagination.total = data.total;
        pagination.from = data.from;
        pagination.to = data.to;
    } catch (e) {
        console.error('Erreur chargement stock overview', e);
    } finally {
        loading.value = false;
    }
};

const fetchLowStockAlerts = async () => {
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/stock/alerts', { params: { store_id: storeId } });
        const items = res.data.data.items || [];
        lowStockCount.value = items.filter(i => !i.is_out_of_stock).length;
        outOfStockCount.value = items.filter(i => i.is_out_of_stock).length;
    } catch (e) {
        console.error('Erreur alertes stock', e);
    }
};

const fetchCategories = async () => {
    try {
        const res = await api.get('/categories');
        categories.value = res.data.data || [];
    } catch (e) {
        console.error('Erreur chargement categories', e);
    }
};

const fetchAllProductsForSelect = async () => {
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/stock/overview', {
            params: { store_id: storeId, per_page: 500 },
        });
        allProductsList.value = res.data.data.data || [];
    } catch (e) {
        console.error('Erreur chargement all products list', e);
    }
};

let searchDebounceTimeout = null;
const handleSearch = () => {
    clearTimeout(searchDebounceTimeout);
    searchDebounceTimeout = setTimeout(() => {
        fetchStockOverview(1);
    }, 350);
};

const setFilter = (mode) => {
    filterMode.value = mode;
    fetchStockOverview(1);
};

const changePage = (page) => {
    if (page >= 1 && page <= pagination.last_page) {
        fetchStockOverview(page);
    }
};

// Gestion Ajustement
const openAdjustmentModal = (prod = null) => {
    adjustError.value = '';
    adjustForm.product_id = prod ? prod.id : (allProductsList.value[0]?.id || '');
    adjustForm.direction = 'out';
    adjustForm.quantity = 1;
    adjustForm.reason = 'casse';
    adjustForm.notes = '';
    showAdjustModal.value = true;
};

const submitAdjustment = async () => {
    adjustLoading.value = true;
    adjustError.value = '';
    try {
        const storeId = authStore.currentStore?.id;
        await api.post('/stock/adjust', {
            store_id: storeId,
            product_id: adjustForm.product_id,
            quantity: adjustForm.quantity,
            direction: adjustForm.direction,
            reason: adjustForm.reason,
            notes: adjustForm.notes,
        });

        showAdjustModal.value = false;
        await fetchStockOverview(pagination.current_page);
        await fetchLowStockAlerts();
    } catch (err) {
        if (err.response?.data?.errors) {
            adjustError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            adjustError.value = err.response?.data?.message || 'Erreur lors de l’ajustement de stock.';
        }
    } finally {
        adjustLoading.value = false;
    }
};

// Gestion Mouvements
const openProductMovements = async (prod) => {
    selectedProductForMovements.value = prod;
    showMovementsModal.value = true;
    movementsLoading.value = true;
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/stock/movements', {
            params: { store_id: storeId, product_id: prod.id, per_page: 30 },
        });
        movementsList.value = res.data.data.data || [];
    } catch (e) {
        console.error('Erreur chargement mouvements', e);
    } finally {
        movementsLoading.value = false;
    }
};

const openGlobalMovementsModal = async () => {
    selectedProductForMovements.value = null;
    showMovementsModal.value = true;
    movementsLoading.value = true;
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/stock/movements', {
            params: { store_id: storeId, per_page: 50 },
        });
        movementsList.value = res.data.data.data || [];
    } catch (e) {
        console.error('Erreur chargement mouvements globaux', e);
    } finally {
        movementsLoading.value = false;
    }
};

const translateMovementType = (type) => {
    const map = {
        purchase: 'Achat Fournisseur',
        sale: 'Vente Caisse',
        adjustment: 'Ajustement Manuel',
        inventory: 'Régul. Inventaire',
        transfer_in: 'Transfert Entrant',
        transfer_out: 'Transfert Sortant',
        return: 'Retour Marchandise',
    };
    return map[type] || type;
};

const formatCurrency = (val) => {
    if (val === null || val === undefined) return '0 FCFA';
    return Number(val).toLocaleString('fr-FR') + ' FCFA';
};

const formatDate = (isoStr) => {
    if (!isoStr) return '';
    const d = new Date(isoStr);
    return d.toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

onMounted(() => {
    fetchStockOverview();
    fetchLowStockAlerts();
    fetchCategories();
    fetchAllProductsForSelect();
});
</script>
