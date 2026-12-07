<template>
    <AppLayout
        pageTitle="Inventaires Physiques"
        pageSubtitle="Contrôle périodique en rayon, écarts et régularisation (F-STK-05)"
    >
        <template #header-actions>
            <button
                v-if="!activeSession"
                @click="openStartInventoryModal"
                class="px-4 sm:px-5 py-2.5 bg-sky-600 hover:bg-sky-700 active:scale-95 text-white text-xs sm:text-sm font-bold rounded-xl shadow-sm transition flex items-center gap-2 cursor-pointer"
            >
                <span>📋 Nouvel Inventaire</span>
            </button>
        </template>

        <div class="max-w-7xl mx-auto space-y-6">
            <!-- MODE 1 : SESSION D'INVENTAIRE EN COURS (Feuille de comptage) -->
            <div v-if="activeSession" class="space-y-6">
                <!-- Bannière session active -->
                <div class="bg-amber-500 text-white p-6 rounded-2xl shadow-sm flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
                    <div>
                        <div class="inline-flex items-center gap-2 px-3 py-1 bg-amber-600/60 rounded-lg text-xs font-bold uppercase tracking-wider mb-2">
                            <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
                            Session d'Inventaire en cours
                        </div>
                        <h2 class="text-2xl font-black">{{ activeSession.reference }}</h2>
                        <p class="text-amber-100 text-sm mt-1">
                            Démarré le {{ formatDate(activeSession.started_at) }} par {{ activeSession.user?.name || 'Vous' }}
                        </p>
                    </div>

                    <div class="flex items-center gap-3 w-full md:w-auto">
                        <button
                            @click="cancelActiveSession"
                            class="px-4 py-2.5 bg-white/20 hover:bg-white/30 text-white font-bold text-sm rounded-xl transition cursor-pointer"
                        >
                            Annuler la session
                        </button>
                        <button
                            @click="completeActiveSession"
                            :disabled="completing"
                            class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 active:scale-95 font-bold text-sm text-white rounded-xl shadow-md transition cursor-pointer flex items-center gap-2"
                        >
                            <span>{{ completing ? 'Validation...' : '✓ Clôturer et Régulariser le Stock' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Synthèse en direct du comptage -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Articles à vérifier</div>
                        <div class="text-2xl font-bold text-slate-900 mt-1">{{ activeSession.lines?.length || 0 }} références</div>
                    </div>

                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Lignes avec écarts constatés</div>
                        <div class="text-2xl font-bold text-amber-600 mt-1">
                            {{ countGappedLines(activeSession.lines) }} articles
                        </div>
                    </div>

                    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
                        <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Impact financier net estimé</div>
                        <div
                            class="text-2xl font-bold mt-1 font-mono"
                            :class="calculateTotalGapValue(activeSession.lines) < 0 ? 'text-rose-600' : 'text-emerald-600'"
                        >
                            {{ formatCurrency(calculateTotalGapValue(activeSession.lines)) }}
                        </div>
                    </div>
                </div>

                <!-- Recherche dans la feuille de comptage -->
                <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
                    <div class="relative">
                        <input
                            v-model="lineSearch"
                            type="text"
                            placeholder="Rechercher un produit dans l'inventaire par nom, code-barres..."
                            class="w-full pl-11 pr-4 py-3 rounded-xl border border-slate-200 text-base focus:ring-2 focus:ring-sky-500 focus:outline-none"
                        />
                        <svg class="w-5 h-5 text-slate-400 absolute left-3.5 top-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                </div>

                <!-- Tableau de saisie de l'inventaire -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-base">
                            <thead>
                                <tr class="bg-slate-50 text-slate-600 text-xs font-bold uppercase tracking-wider border-b border-slate-200">
                                    <th class="py-4 px-6">Produit</th>
                                    <th class="py-4 px-6 text-center">Stock Théorique</th>
                                    <th class="py-4 px-6 text-center w-56">Comptage Physique Réel *</th>
                                    <th class="py-4 px-6 text-center">Écart (Quantité)</th>
                                    <th class="py-4 px-6 text-right">Valeur Écart (FCFA)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="line in filteredLines"
                                    :key="line.id"
                                    class="hover:bg-slate-50/60 transition"
                                    :class="line.gap !== 0 ? 'bg-amber-50/20' : ''"
                                >
                                    <!-- Produit -->
                                    <td class="py-4 px-6">
                                        <div class="font-bold text-slate-900">{{ line.product?.name }}</div>
                                        <div class="text-xs text-slate-500 font-mono">
                                            {{ line.product?.sku }} <span v-if="line.product?.barcode">• {{ line.product?.barcode }}</span>
                                        </div>
                                    </td>

                                    <!-- Stock Théorique -->
                                    <td class="py-4 px-6 text-center font-bold text-slate-700">
                                        {{ line.theoretical_quantity }} {{ line.product?.base_unit || 'u' }}
                                    </td>

                                    <!-- Saisie Quantité Comptée -->
                                    <td class="py-4 px-6 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <button
                                                @click="adjustCount(line, -1)"
                                                class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-black text-base flex items-center justify-center cursor-pointer transition"
                                            >
                                                -
                                            </button>
                                            <input
                                                type="number"
                                                v-model.number="line.counted_quantity"
                                                @change="saveLine(line)"
                                                min="0"
                                                class="w-24 py-2 px-2 text-center text-lg font-bold rounded-xl border border-slate-300 focus:ring-2 focus:ring-sky-500"
                                            />
                                            <button
                                                @click="adjustCount(line, 1)"
                                                class="w-9 h-9 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-black text-base flex items-center justify-center cursor-pointer transition"
                                            >
                                                +
                                            </button>
                                        </div>
                                    </td>

                                    <!-- Écart Quantité -->
                                    <td class="py-4 px-6 text-center">
                                        <span
                                            class="inline-flex items-center px-3 py-1 rounded-xl text-sm font-bold font-mono"
                                            :class="{
                                                'bg-emerald-100 text-emerald-800': line.gap > 0,
                                                'bg-rose-100 text-rose-800': line.gap < 0,
                                                'bg-slate-100 text-slate-600': line.gap === 0
                                            }"
                                        >
                                            {{ line.gap > 0 ? '+' : '' }}{{ line.gap }}
                                        </span>
                                    </td>

                                    <!-- Valeur de l'écart -->
                                    <td class="py-4 px-6 text-right font-mono font-bold"
                                        :class="line.gap_value < 0 ? 'text-rose-600' : (line.gap_value > 0 ? 'text-emerald-600' : 'text-slate-400')"
                                    >
                                        {{ formatCurrency(line.gap_value) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- MODE 2 : HISTORIQUE DES SESSIONS D'INVENTAIRES -->
            <div v-else class="space-y-6">
                <!-- Titre & Description -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-bold text-slate-900">📋 Sessions d'Inventaires Physiques</h1>
                        <p class="text-slate-500 text-sm mt-1">
                            Contrôle périodique des stocks en rayon, calcul des écarts et régularisation comptable (F-STK-05).
                        </p>
                    </div>

                    <button
                        @click="openStartInventoryModal"
                        class="px-5 py-2.5 bg-sky-600 hover:bg-sky-700 active:scale-95 text-white text-sm font-bold rounded-xl shadow-sm transition flex items-center gap-2 cursor-pointer self-start"
                    >
                        <span>+ Démarrer un Inventaire</span>
                    </button>
                </div>

                <!-- Liste des Inventaires -->
                <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                    <div v-if="loading" class="p-12 text-center text-slate-500">
                        <div class="inline-block animate-spin rounded-full h-8 w-8 border-4 border-sky-600 border-t-transparent mb-3"></div>
                        <div>Chargement des inventaires...</div>
                    </div>

                    <div v-else-if="inventories.length === 0" class="p-12 text-center text-slate-500">
                        <div class="w-16 h-16 rounded-2xl bg-sky-50 text-sky-600 flex items-center justify-center mx-auto mb-4">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                            </svg>
                        </div>
                        <p class="text-lg font-bold text-slate-800">Aucun inventaire enregistré</p>
                        <p class="text-sm text-slate-500 mt-1 max-w-sm mx-auto">
                            Démarrez votre premier inventaire physique pour aligner votre stock réel avec EyesComp.
                        </p>
                        <button
                            @click="openStartInventoryModal"
                            class="mt-4 px-5 py-2 bg-sky-600 text-white font-bold text-sm rounded-xl cursor-pointer"
                        >
                            Lancer une session
                        </button>
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-base">
                            <thead>
                                <tr class="bg-slate-50 text-slate-600 text-xs font-bold uppercase tracking-wider border-b border-slate-200">
                                    <th class="py-4 px-6">Référence</th>
                                    <th class="py-4 px-6">Statut</th>
                                    <th class="py-4 px-6">Démarré le</th>
                                    <th class="py-4 px-6">Clôturé le</th>
                                    <th class="py-4 px-6">Opérateur</th>
                                    <th class="py-4 px-6 text-right">Écart Financier Net</th>
                                    <th class="py-4 px-6 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="inv in inventories" :key="inv.id" class="hover:bg-slate-50 transition">
                                    <td class="py-4 px-6 font-bold text-slate-900 font-mono">
                                        {{ inv.reference }}
                                    </td>
                                    <td class="py-4 px-6">
                                        <span
                                            class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold"
                                            :class="{
                                                'bg-amber-100 text-amber-800': inv.status === 'in_progress',
                                                'bg-emerald-100 text-emerald-800': inv.status === 'completed',
                                                'bg-slate-100 text-slate-600': inv.status === 'cancelled'
                                            }"
                                        >
                                            {{ translateStatus(inv.status) }}
                                        </span>
                                    </td>
                                    <td class="py-4 px-6 text-sm text-slate-600">
                                        {{ formatDate(inv.started_at) }}
                                    </td>
                                    <td class="py-4 px-6 text-sm text-slate-600">
                                        {{ inv.completed_at ? formatDate(inv.completed_at) : '—' }}
                                    </td>
                                    <td class="py-4 px-6 text-sm font-medium text-slate-800">
                                        {{ inv.user?.name || 'Gérant' }}
                                    </td>
                                    <td
                                        class="py-4 px-6 text-right font-mono font-bold"
                                        :class="inv.total_gap_value < 0 ? 'text-rose-600' : (inv.total_gap_value > 0 ? 'text-emerald-600' : 'text-slate-500')"
                                    >
                                        {{ formatCurrency(inv.total_gap_value) }}
                                    </td>
                                    <td class="py-4 px-6 text-right">
                                        <button
                                            v-if="inv.status === 'in_progress'"
                                            @click="resumeSession(inv)"
                                            class="px-3 py-1.5 bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold rounded-lg transition cursor-pointer"
                                        >
                                            Continuer la saisie
                                        </button>
                                        <button
                                            v-else
                                            @click="viewReport(inv)"
                                            class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold rounded-lg transition cursor-pointer"
                                        >
                                            Détails / Rapport
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Démarrer Inventaire -->
        <div v-if="showStartModal" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-100 overflow-hidden text-base">
                <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-lg font-bold text-slate-900">📋 Démarrer un Inventaire</h3>
                    <button @click="showStartModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
                </div>
                <form @submit.prevent="submitStartInventory" class="p-6 space-y-4">
                    <p class="text-sm text-slate-600 leading-relaxed">
                        Cette action crée une session de comptage pour <strong class="text-slate-900">{{ authStore.currentStore?.name }}</strong>.
                        Les quantités théoriques actuelles seront enregistrées pour comparer avec votre comptage réel.
                    </p>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Notes d'inventaire</label>
                        <textarea
                            v-model="startForm.notes"
                            rows="2"
                            placeholder="Ex: Inventaire mensuel de fin Novembre..."
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500"
                        ></textarea>
                    </div>

                    <div v-if="startError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                        {{ startError }}
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showStartModal = false"
                            class="px-5 py-2.5 rounded-xl border border-slate-200 text-sm font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="starting"
                            class="px-6 py-2.5 bg-sky-600 hover:bg-sky-700 active:scale-95 disabled:opacity-50 text-white text-sm font-bold rounded-xl shadow-sm transition cursor-pointer"
                        >
                            {{ starting ? 'Initialisation...' : 'Démarrer le Comptage' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Rapport Inventaire Clôturé -->
        <div v-if="showReportModal && selectedInventoryReport" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-3xl w-full shadow-2xl border border-slate-100 overflow-hidden text-base">
                <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Rapport d'Inventaire #{{ selectedInventoryReport.reference }}</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Clôturé le {{ formatDate(selectedInventoryReport.completed_at) }}</p>
                    </div>
                    <button @click="showReportModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
                </div>

                <div class="p-6 max-h-96 overflow-y-auto space-y-4">
                    <div class="grid grid-cols-2 gap-4 p-4 bg-slate-50 rounded-xl text-sm">
                        <div>
                            <span class="text-slate-500">Articles comptés :</span>
                            <span class="font-bold text-slate-900 ml-2">{{ selectedInventoryReport.total_items_counted }}</span>
                        </div>
                        <div>
                            <span class="text-slate-500">Écart net régularisé :</span>
                            <span class="font-bold ml-2 font-mono" :class="selectedInventoryReport.total_gap_value < 0 ? 'text-rose-600' : 'text-emerald-600'">
                                {{ formatCurrency(selectedInventoryReport.total_gap_value) }}
                            </span>
                        </div>
                    </div>

                    <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
                        <div
                            v-for="line in selectedInventoryReport.lines"
                            :key="line.id"
                            class="p-3.5 flex items-center justify-between text-sm"
                            :class="line.gap !== 0 ? 'bg-amber-50/30' : ''"
                        >
                            <div>
                                <div class="font-bold text-slate-900">{{ line.product?.name }}</div>
                                <div class="text-xs text-slate-500">Théorique: {{ line.theoretical_quantity }} | Réel compté: {{ line.counted_quantity }}</div>
                            </div>
                            <div class="text-right">
                                <div class="font-bold font-mono text-sm" :class="line.gap < 0 ? 'text-rose-600' : (line.gap > 0 ? 'text-emerald-600' : 'text-slate-500')">
                                    {{ line.gap > 0 ? '+' : '' }}{{ line.gap }}
                                </div>
                                <div class="text-xs text-slate-400">{{ formatCurrency(line.gap_value) }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex justify-end">
                    <button
                        @click="showReportModal = false"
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
import { ref, reactive, computed, onMounted } from 'vue';
import AppLayout from '../layouts/AppLayout.vue';
import { useAuthStore } from '../stores/auth';
import api from '../api';

const authStore = useAuthStore();

const loading = ref(false);
const inventories = ref([]);
const activeSession = ref(null);
const lineSearch = ref('');

// Start Modal
const showStartModal = ref(false);
const starting = ref(false);
const startError = ref('');
const startForm = reactive({
    notes: '',
});

// Report Modal
const showReportModal = ref(false);
const selectedInventoryReport = ref(null);
const completing = ref(false);

const filteredLines = computed(() => {
    if (!activeSession.value?.lines) return [];
    if (!lineSearch.value) return activeSession.value.lines;
    const q = lineSearch.value.toLowerCase();
    return activeSession.value.lines.filter(l =>
        l.product?.name?.toLowerCase().includes(q) ||
        l.product?.sku?.toLowerCase().includes(q) ||
        l.product?.barcode?.toLowerCase().includes(q)
    );
});

const countGappedLines = (lines) => {
    if (!lines) return 0;
    return lines.filter(l => l.gap !== 0).length;
};

const calculateTotalGapValue = (lines) => {
    if (!lines) return 0;
    return lines.reduce((acc, l) => acc + (l.gap_value || 0), 0);
};

const fetchInventories = async () => {
    loading.value = true;
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/inventories', { params: { store_id: storeId } });
        inventories.value = res.data.data.data || [];

        // Vérifier s'il y a une session en cours
        const inProgress = inventories.value.find(i => i.status === 'in_progress');
        if (inProgress) {
            await resumeSession(inProgress);
        }
    } catch (e) {
        console.error('Erreur chargement inventaires', e);
    } finally {
        loading.value = false;
    }
};

const openStartInventoryModal = () => {
    startError.value = '';
    startForm.notes = '';
    showStartModal.value = true;
};

const submitStartInventory = async () => {
    starting.value = true;
    startError.value = '';
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.post('/inventories', {
            store_id: storeId,
            notes: startForm.notes,
        });

        showStartModal.value = false;
        activeSession.value = res.data.data;
        await fetchInventories();
    } catch (err) {
        if (err.response?.data?.errors) {
            startError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            startError.value = err.response?.data?.message || 'Erreur lors du démarrage de l’inventaire.';
        }
    } finally {
        starting.value = false;
    }
};

const resumeSession = async (inv) => {
    try {
        const res = await api.get(`/inventories/${inv.id}`);
        activeSession.value = res.data.data;
    } catch (e) {
        console.error('Erreur reprise session inventaire', e);
    }
};

const adjustCount = (line, delta) => {
    const nextVal = Math.max(0, (line.counted_quantity || 0) + delta);
    line.counted_quantity = nextVal;
    saveLine(line);
};

const saveLine = async (line) => {
    line.gap = line.counted_quantity - line.theoretical_quantity;
    line.gap_value = line.gap * (line.unit_cost || 0);

    try {
        await api.put(`/inventories/${activeSession.value.id}/lines/${line.id}`, {
            counted_quantity: line.counted_quantity,
        });
    } catch (e) {
        console.error('Erreur sauvegarde ligne', e);
    }
};

const completeActiveSession = async () => {
    if (!confirm('Confirmez-vous la clôture de cet inventaire ? Les écarts constatés seront automatiquement régularisés dans les stocks de la boutique.')) {
        return;
    }

    completing.value = true;
    try {
        await api.post(`/inventories/${activeSession.value.id}/complete`);
        activeSession.value = null;
        await fetchInventories();
    } catch (e) {
        alert(e.response?.data?.message || 'Erreur lors de la validation de l’inventaire.');
    } finally {
        completing.value = false;
    }
};

const cancelActiveSession = async () => {
    if (!confirm('Voulez-vous vraiment annuler cette session d’inventaire ? Aucun mouvement de stock ne sera appliqué.')) {
        return;
    }

    try {
        await api.post(`/inventories/${activeSession.value.id}/cancel`, {
            reason: 'Annulé manuellement par l’opérateur',
        });
        activeSession.value = null;
        await fetchInventories();
    } catch (e) {
        alert(e.response?.data?.message || 'Erreur lors de l’annulation.');
    }
};

const viewReport = async (inv) => {
    try {
        const res = await api.get(`/inventories/${inv.id}`);
        selectedInventoryReport.value = res.data.data;
        showReportModal.value = true;
    } catch (e) {
        console.error('Erreur chargement rapport', e);
    }
};

const translateStatus = (s) => {
    const map = {
        in_progress: 'En cours',
        completed: 'Clôturé & Régularisé',
        cancelled: 'Annulé',
    };
    return map[s] || s;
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
    fetchInventories();
});
</script>
