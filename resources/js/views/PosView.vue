<template>
    <div class="h-screen w-screen bg-slate-900 text-slate-100 flex flex-col overflow-hidden select-none">
        <!-- TOPBAR DE CAISSE POS -->
        <header class="h-16 bg-slate-950 border-b border-slate-800 px-4 sm:px-6 flex items-center justify-between shrink-0">
            <div class="flex items-center gap-4">
                <router-link
                    to="/dashboard"
                    class="flex items-center gap-2.5 px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition text-xs font-bold"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    <span>Quitter</span>
                </router-link>

                <router-link
                    to="/cash-sessions"
                    class="hidden md:flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-800/80 hover:bg-slate-700 border border-slate-700 text-slate-200 hover:text-white transition text-xs font-bold"
                    title="Consulter les caisses ouvertes et clôturées"
                >
                    <span>📊 Historique Caisses</span>
                </router-link>

                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-sky-500 text-white font-black flex items-center justify-center text-sm">
                        EC
                    </div>
                    <div>
                        <span class="font-bold text-white text-sm tracking-tight block leading-tight">Caisse POS</span>
                        <span class="text-[10px] text-sky-400 font-semibold uppercase tracking-wider block">
                            {{ authStore.currentStore?.name || 'Boutique Principale' }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- État de la Session de Caisse -->
            <div v-if="currentSession" class="flex items-center gap-4">
                <div class="hidden sm:flex items-center gap-3 bg-slate-900 px-3.5 py-1.5 rounded-xl border border-slate-800 text-xs">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span class="text-slate-400">Caissier : <strong class="text-white">{{ currentSession.user?.name }}</strong></span>
                    <span class="text-slate-600">|</span>
                    <span class="text-slate-400">Fond : <strong class="text-emerald-400 font-mono">{{ formatCurrency(currentSession.opening_amount) }}</strong></span>
                    <span class="text-slate-600">|</span>
                    <span class="text-slate-400">Ventes : <strong class="text-sky-400 font-mono">{{ formatCurrency(currentSession.total_sales_amount) }}</strong></span>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        @click="showMovementModal = true"
                        class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-bold text-slate-200 transition cursor-pointer flex items-center gap-1.5"
                    >
                        <span>⇄ Mouvement Caisse</span>
                    </button>
                    <button
                        @click="openCloseSessionModal"
                        class="px-3 py-1.5 rounded-xl bg-rose-600/80 hover:bg-rose-600 active:scale-95 text-xs font-bold text-white transition cursor-pointer flex items-center gap-1.5"
                    >
                        <span>🔒 Clôturer Caisse</span>
                    </button>
                </div>
            </div>

            <div v-else>
                <button
                    @click="openOpenSessionModal"
                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 font-bold text-xs text-white shadow transition cursor-pointer flex items-center gap-2"
                >
                    <span>🔓 Ouvrir la Caisse</span>
                </button>
            </div>
        </header>

        <!-- BANNIÈRE SI CAISSE FERMÉE -->
        <div v-if="!currentSession && !loadingSession" class="flex-1 flex items-center justify-center p-6 bg-slate-900">
            <div class="max-w-md w-full bg-slate-950 p-8 rounded-3xl border border-slate-800 text-center space-y-5 shadow-2xl">
                <div class="w-16 h-16 rounded-2xl bg-amber-500/20 text-amber-400 flex items-center justify-center mx-auto text-3xl">
                    🔒
                </div>
                <div>
                    <h2 class="text-xl font-bold text-white">Caisse actuellement fermée</h2>
                    <p class="text-slate-400 text-sm mt-1">
                        Pour commencer à encaisser les clients, veuillez ouvrir une session de caisse en indiquant votre fond de caisse initial en FCFA.
                    </p>
                </div>
                <button
                    @click="openOpenSessionModal"
                    class="w-full py-3.5 bg-emerald-600 hover:bg-emerald-500 active:scale-95 text-white font-bold text-base rounded-2xl shadow-lg transition cursor-pointer"
                >
                    Ouvrir la session de caisse
                </button>
            </div>
        </div>

        <!-- ÉCRAN PRINCIPAL DE VENTE (GRILLE PRODUITS GAUCHE + PANIER TICKET DROITE) -->
        <div v-else class="flex-1 flex flex-col lg:flex-row overflow-hidden">
            <!-- COLONNE GAUCHE : RECHERCHE + CATÉGORIES + GRILLE DE PRODUITS -->
            <div class="flex-1 flex flex-col border-r border-slate-800 overflow-hidden bg-slate-900">
                <!-- Barre de Recherche & Code-barres -->
                <div class="p-4 bg-slate-950 border-b border-slate-800 flex items-center gap-3">
                    <div class="relative flex-1">
                        <input
                            ref="searchInputRef"
                            v-model="searchQuery"
                            @input="handleSearch"
                            @keydown.enter="handleBarcodeSubmit"
                            type="text"
                            placeholder="Rechercher un article ou scanner un code-barres (Entrée)..."
                            class="w-full pl-11 pr-4 py-3 bg-slate-900 border border-slate-800 rounded-2xl text-white placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-sky-500 text-sm font-medium"
                        />
                        <svg class="w-5 h-5 text-slate-500 absolute left-3.5 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>

                    <button
                        @click="clearSearch"
                        v-if="searchQuery"
                        class="px-3 py-3 text-slate-400 hover:text-white rounded-xl bg-slate-800 text-xs font-bold"
                    >
                        Effacer
                    </button>
                </div>

                <!-- Barre horizontale des catégories -->
                <div class="px-4 py-2.5 bg-slate-950/60 border-b border-slate-800/80 flex items-center gap-2 overflow-x-auto no-scrollbar shrink-0">
                    <button
                        @click="selectedCategory = null"
                        class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider shrink-0 transition cursor-pointer"
                        :class="selectedCategory === null ? 'bg-sky-600 text-white shadow-sm' : 'bg-slate-800 text-slate-400 hover:bg-slate-700 hover:text-white'"
                    >
                        Tous les rayons ({{ products.length }})
                    </button>
                    <button
                        v-for="cat in categories"
                        :key="cat.id"
                        @click="selectedCategory = cat.id"
                        class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider shrink-0 transition cursor-pointer"
                        :class="selectedCategory === cat.id ? 'bg-sky-600 text-white shadow-sm' : 'bg-slate-800 text-slate-400 hover:bg-slate-700 hover:text-white'"
                    >
                        {{ cat.name }}
                    </button>
                </div>

                <!-- Grille Tactile des Articles -->
                <div class="flex-1 p-4 overflow-y-auto">
                    <div v-if="loadingProducts" class="h-full flex items-center justify-center text-slate-500">
                        Chargement du catalogue...
                    </div>
                    <div v-else-if="filteredProducts.length === 0" class="h-full flex flex-col items-center justify-center text-slate-500 space-y-3 py-12">
                        <span class="text-4xl">🔍</span>
                        <p class="text-base font-semibold text-slate-300">
                            {{ searchQuery ? `Aucun article ne correspond à « ${searchQuery} »` : 'Aucun article dans ce rayon' }}
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ searchQuery ? "Vérifiez l'orthographe du nom, la référence ou le code-barres." : "Ce rayon ne contient aucun article actif." }}
                        </p>
                        <button
                            v-if="searchQuery || selectedCategory !== null"
                            @click="clearFilters"
                            class="mt-2 px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs text-sky-400 font-bold transition cursor-pointer"
                        >
                            ↺ Réinitialiser les filtres
                        </button>
                    </div>
                    <div v-else class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 gap-3">
                        <div
                            v-for="product in filteredProducts"
                            :key="product.id"
                            @click="addToCart(product)"
                            class="bg-slate-950 hover:bg-slate-800/90 border border-slate-800 hover:border-sky-500/60 rounded-2xl p-3 flex flex-col justify-between cursor-pointer transition active:scale-95 group shadow-xs"
                        >
                            <div class="space-y-2">
                                <!-- Image ou Icône par défaut -->
                                <div class="w-full h-24 rounded-xl bg-slate-900 border border-slate-800/80 overflow-hidden flex items-center justify-center">
                                    <img v-if="product.image_url" :src="product.image_url" alt="" class="w-full h-full object-cover group-hover:scale-105 transition duration-300" />
                                    <span v-else class="text-2xl text-slate-600">📦</span>
                                </div>

                                <div>
                                    <h4 class="font-bold text-white text-xs leading-tight line-clamp-2">{{ product.name }}</h4>
                                    <span class="text-[10px] text-slate-400 font-mono mt-0.5 block truncate">
                                        {{ product.sku || product.barcode || 'Sans SKU' }}
                                    </span>
                                </div>
                            </div>

                            <div class="mt-3 pt-2 border-t border-slate-900 flex items-center justify-between">
                                <span class="font-black text-sky-400 font-mono text-sm">
                                    {{ formatCurrency(product.effective_price || product.sale_price) }}
                                </span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-400">
                                    {{ product.base_unit || 'u' }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- COLONNE DROITE : PANIER / TICKET EN COURS -->
            <div class="w-full lg:w-96 bg-slate-950 flex flex-col shrink-0 border-t lg:border-t-0 lg:border-l border-slate-800 h-96 lg:h-auto">
                <!-- En-tête Panier -->
                <div class="p-4 border-b border-slate-800 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="text-lg">🛒</span>
                        <h3 class="font-black text-white text-sm uppercase tracking-wider">Ticket en cours</h3>
                        <span class="px-2 py-0.5 rounded-full bg-sky-500/20 text-sky-400 text-xs font-bold font-mono">
                            {{ totalItemsCount }}
                        </span>
                    </div>

                    <button
                        @click="clearCart"
                        :disabled="cart.length === 0"
                        class="text-xs text-rose-400 hover:text-rose-300 disabled:opacity-40 font-semibold cursor-pointer"
                    >
                        Vider panier
                    </button>
                </div>

                <!-- Sélection Client par recherche instantanée (adapté à 100+ clients) -->
                <div class="px-4 py-2.5 bg-slate-900/50 border-b border-slate-800 relative">
                    <div v-if="selectedCustomer" class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-sky-500/15 border border-sky-500/40">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-white truncate flex items-center gap-1.5">
                                <span>👤 {{ selectedCustomer.name }}</span>
                                <span v-if="selectedCustomer.current_debt > 0" class="px-1.5 py-0.5 rounded bg-rose-500/20 text-rose-300 font-mono text-[10px]">
                                    Dette: {{ formatCurrency(selectedCustomer.current_debt) }}
                                </span>
                            </div>
                            <div class="text-[10px] text-slate-400 font-mono truncate">
                                {{ selectedCustomer.phone || 'Sans tél' }} • Plafond: {{ formatCurrency(selectedCustomer.credit_limit) }}
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="clearSelectedCustomer"
                            class="w-6 h-6 rounded-lg bg-slate-800 hover:bg-rose-500/30 text-slate-300 hover:text-rose-300 text-xs font-bold flex items-center justify-center shrink-0 cursor-pointer"
                            title="Revenir à Client Comptant"
                        >
                            ✕
                        </button>
                    </div>

                    <div v-else class="relative">
                        <input
                            v-model="customerSearchQuery"
                            @focus="showCustomerDropdown = true"
                            @input="showCustomerDropdown = true"
                            @blur="closeCustomerDropdown"
                            @keydown.esc="showCustomerDropdown = false"
                            type="text"
                            placeholder="Client comptant — taper nom ou tél pour associer..."
                            class="w-full pl-8 pr-8 py-2 bg-slate-800 text-white placeholder-slate-400 text-xs rounded-xl border border-slate-700 focus:border-sky-500 focus:outline-none"
                        />
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        <button
                            v-if="customerSearchQuery || showCustomerDropdown"
                            type="button"
                            @mousedown.prevent
                            @click="customerSearchQuery = ''; showCustomerDropdown = !showCustomerDropdown"
                            class="absolute right-2 top-2 text-slate-400 hover:text-white text-xs px-1 cursor-pointer"
                        >
                            {{ showCustomerDropdown ? '▲' : '▼' }}
                        </button>

                        <!-- Liste déroulante filtrée (max 20 résultats instantanés) -->
                        <div
                            v-if="showCustomerDropdown"
                            class="absolute left-0 right-0 top-full mt-1.5 z-40 bg-slate-900 border border-slate-700 rounded-2xl shadow-2xl max-h-60 overflow-y-auto divide-y divide-slate-800"
                        >
                            <button
                                type="button"
                                @mousedown.prevent="clearSelectedCustomer"
                                class="w-full px-3 py-2 text-left text-xs text-slate-300 hover:bg-slate-800 flex items-center justify-between cursor-pointer"
                            >
                                <span>👤 Client Comptant (Anonyme)</span>
                                <span class="text-[10px] text-slate-500">Par défaut</span>
                            </button>

                            <div v-if="filteredCustomers.length === 0" class="px-3 py-3 text-center text-xs text-slate-500">
                                Aucun client trouvé pour « {{ customerSearchQuery }} »
                            </div>

                            <button
                                v-for="c in filteredCustomers"
                                :key="c.id"
                                type="button"
                                @mousedown.prevent="selectCustomer(c)"
                                class="w-full px-3 py-2 text-left hover:bg-sky-600/20 transition flex items-center justify-between gap-2 cursor-pointer"
                            >
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-white truncate">{{ c.name }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono truncate">{{ c.phone || 'Sans téléphone' }}</div>
                                </div>
                                <div class="text-right shrink-0 font-mono text-[10px]">
                                    <div v-if="c.current_debt > 0" class="text-rose-400 font-bold">
                                        Dû: {{ formatCurrency(c.current_debt) }}
                                    </div>
                                    <div class="text-emerald-400">
                                        Max: {{ formatCurrency(c.credit_limit) }}
                                    </div>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Liste des articles dans le ticket -->
                <div class="flex-1 p-3 overflow-y-auto space-y-2">
                    <div v-if="cart.length === 0" class="h-full flex flex-col items-center justify-center text-slate-600 text-xs text-center p-6 space-y-2">
                        <span class="text-4xl text-slate-700">🧾</span>
                        <p>Panier vide.</p>
                        <p class="text-[11px] text-slate-500">Touchez un article à gauche ou scannez un code-barres pour l'ajouter.</p>
                    </div>

                    <div
                        v-for="(item, idx) in cart"
                        :key="item.product.id"
                        class="p-3 rounded-2xl bg-slate-900 border border-slate-800 flex items-center justify-between gap-2 text-xs"
                    >
                        <div class="flex-1 min-w-0">
                            <h5 class="font-bold text-white truncate">{{ item.product.name }}</h5>
                            <div class="text-[11px] text-sky-400 font-mono mt-0.5">
                                {{ formatCurrency(item.unit_price) }} × {{ Number(item.quantity) || 0 }} = <strong class="text-white">{{ formatCurrency(item.unit_price * (Number(item.quantity) || 0)) }}</strong>
                            </div>
                        </div>

                        <!-- Contrôles Quantités (Tactile -/+ ET saisie directe au clavier) -->
                        <div class="flex items-center gap-1 shrink-0">
                            <button
                                type="button"
                                @click="updateItemQuantity(idx, -1)"
                                class="w-7 h-7 rounded-lg bg-slate-800 hover:bg-slate-700 font-bold text-slate-300 flex items-center justify-center cursor-pointer"
                            >
                                -
                            </button>
                            <input
                                v-model.number="item.quantity"
                                @focus="$event.target.select()"
                                @blur="normalizeItemQuantity(idx)"
                                @keydown.enter="$event.target.blur()"
                                type="number"
                                min="1"
                                step="1"
                                class="w-14 text-center font-bold text-white font-mono text-sm bg-slate-800 border border-slate-700 focus:border-sky-500 focus:bg-slate-950 rounded-lg py-1 outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                title="Tapez directement la quantité souhaitée (ex: 50)"
                            />
                            <button
                                type="button"
                                @click="updateItemQuantity(idx, 1)"
                                class="w-7 h-7 rounded-lg bg-slate-800 hover:bg-slate-700 font-bold text-slate-300 flex items-center justify-center cursor-pointer"
                            >
                                +
                            </button>
                            <button
                                type="button"
                                @click="removeItem(idx)"
                                class="w-7 h-7 rounded-lg hover:bg-rose-500/20 text-rose-400 flex items-center justify-center ml-0.5 cursor-pointer"
                            >
                                ✕
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Synthèse Totaux & Encaissement -->
                <div class="p-4 bg-slate-900 border-t border-slate-800 space-y-3">
                    <div class="flex items-center justify-between text-xs text-slate-400">
                        <span>Sous-total brut</span>
                        <span class="font-mono text-slate-200">{{ formatCurrency(cartSubtotal) }}</span>
                    </div>

                    <div class="pt-2 border-t border-slate-800 flex items-baseline justify-between">
                        <span class="text-sm font-bold text-white">NET À PAYER</span>
                        <span class="text-2xl font-black text-emerald-400 font-mono">
                            {{ formatCurrency(cartTotal) }}
                        </span>
                    </div>

                    <!-- GROS BOUTON ENCAISSER -->
                    <button
                        @click="openPaymentModal"
                        :disabled="cart.length === 0"
                        class="w-full py-4 bg-emerald-600 hover:bg-emerald-500 active:scale-95 disabled:opacity-40 disabled:cursor-not-allowed text-white font-black text-lg rounded-2xl shadow-lg shadow-emerald-900/40 transition flex items-center justify-center gap-3 cursor-pointer"
                    >
                        <span>💳 ENCAISSER</span>
                        <span class="text-sm font-normal bg-emerald-700/60 px-2 py-0.5 rounded-lg font-mono">
                            {{ formatCurrency(cartTotal) }}
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL OUVERTURE CAISSE (F-CSH-01) -->
        <div v-if="showOpenModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
            <div class="bg-slate-900 border border-slate-800 rounded-3xl max-w-md w-full p-6 space-y-5 shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                    <h3 class="font-bold text-white text-base">🔓 Ouverture de la Caisse</h3>
                    <button @click="showOpenModal = false" class="text-slate-500 hover:text-white">✕</button>
                </div>

                <form @submit.prevent="submitOpenSession" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">
                            Fond de Caisse Initial (FCFA) *
                        </label>
                        <input
                            v-model.number="openForm.opening_amount"
                            type="number"
                            min="0"
                            step="500"
                            required
                            placeholder="Ex: 10000"
                            class="w-full px-4 py-3 bg-slate-950 border border-slate-700 rounded-2xl text-white font-mono text-xl font-bold focus:ring-2 focus:ring-emerald-500 focus:outline-none"
                        />
                        <p class="text-[11px] text-slate-500 mt-1">Montant laissé dans le tiroir-caisse pour la monnaie du matin.</p>
                    </div>

                    <!-- Coupures d'appoint rapide -->
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="amt in [0, 5000, 10000, 20000, 50000]"
                            :key="amt"
                            type="button"
                            @click="openForm.opening_amount = amt"
                            class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-mono font-semibold text-slate-300"
                        >
                            {{ formatCurrency(amt) }}
                        </button>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Notes</label>
                        <textarea
                            v-model="openForm.notes"
                            rows="2"
                            placeholder="Observations d'ouverture..."
                            class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-xl text-white text-xs focus:ring-2 focus:ring-emerald-500"
                        ></textarea>
                    </div>

                    <div class="pt-3 border-t border-slate-800 flex justify-end gap-3">
                        <button
                            type="button"
                            @click="showOpenModal = false"
                            class="px-4 py-2.5 rounded-xl border border-slate-700 text-xs font-bold text-slate-300"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="openingLoading"
                            class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 font-bold text-xs text-white"
                        >
                            {{ openingLoading ? 'Ouverture...' : 'Valider et Ouvrir' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL PAIEMENT & ENCAISSEMENT TACTILE (F-POS-04) -->
        <div v-if="showPaymentModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
            <div class="bg-slate-900 border border-slate-800 rounded-3xl max-w-xl w-full p-6 space-y-6 shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                    <div>
                        <h3 class="font-black text-white text-lg">💰 Encaissement de la Vente</h3>
                        <p class="text-xs text-slate-400 mt-0.5">Sélectionnez le mode de règlement</p>
                    </div>
                    <button @click="showPaymentModal = false" class="text-slate-500 hover:text-white text-xl">✕</button>
                </div>

                <!-- Montant total net à percevoir -->
                <div class="p-4 rounded-2xl bg-slate-950 border border-slate-800 flex items-center justify-between">
                    <span class="text-sm font-bold text-slate-400">TOTAL À PERCEVOIR</span>
                    <span class="text-3xl font-black text-emerald-400 font-mono">
                        {{ formatCurrency(cartTotal) }}
                    </span>
                </div>

                <!-- Choix du moyen de paiement (Tabs tactiles) -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <button
                        @click="paymentForm.method = 'cash'"
                        type="button"
                        class="p-3 rounded-2xl border text-xs font-bold flex flex-col items-center gap-1.5 transition cursor-pointer"
                        :class="paymentForm.method === 'cash' ? 'bg-emerald-600/20 border-emerald-500 text-emerald-400 shadow-sm' : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-white'"
                    >
                        <span class="text-2xl">💵</span>
                        <span>Espèces (Cash)</span>
                    </button>

                    <button
                        @click="paymentForm.method = 'momo_mtn'"
                        type="button"
                        class="p-3 rounded-2xl border text-xs font-bold flex flex-col items-center gap-1.5 transition cursor-pointer"
                        :class="paymentForm.method === 'momo_mtn' ? 'bg-amber-600/20 border-amber-500 text-amber-400 shadow-sm' : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-white'"
                    >
                        <span class="text-2xl">📱</span>
                        <span>MTN MoMo</span>
                    </button>

                    <button
                        @click="paymentForm.method = 'momo_moov'"
                        type="button"
                        class="p-3 rounded-2xl border text-xs font-bold flex flex-col items-center gap-1.5 transition cursor-pointer"
                        :class="paymentForm.method === 'momo_moov' ? 'bg-sky-600/20 border-sky-500 text-sky-400 shadow-sm' : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-white'"
                    >
                        <span class="text-2xl">📱</span>
                        <span>Moov / Wave</span>
                    </button>

                    <button
                        @click="paymentForm.method = 'credit'"
                        type="button"
                        class="p-3 rounded-2xl border text-xs font-bold flex flex-col items-center gap-1.5 transition cursor-pointer"
                        :class="paymentForm.method === 'credit' ? 'bg-indigo-600/20 border-indigo-500 text-indigo-400 shadow-sm' : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-white'"
                    >
                        <span class="text-2xl">🤝</span>
                        <span>À Crédit (Dette)</span>
                    </button>
                </div>

                <!-- Formulaire selon moyen sélectionné -->
                <!-- 1. Si Espèces : Saisie du montant reçu & calcul monnaie à rendre -->
                <div v-if="paymentForm.method === 'cash'" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">
                            Montant remis par le client (FCFA)
                        </label>
                        <input
                            v-model.number="paymentForm.paid_amount"
                            type="number"
                            :min="cartTotal"
                            class="w-full px-4 py-3 bg-slate-950 border border-slate-700 rounded-2xl text-white font-mono text-2xl font-black text-center focus:ring-2 focus:ring-emerald-500 focus:outline-none"
                        />
                    </div>

                    <!-- Coupures usuelles en FCFA -->
                    <div class="flex flex-wrap gap-2 justify-center">
                        <button
                            type="button"
                            @click="paymentForm.paid_amount = cartTotal"
                            class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-bold text-slate-300"
                        >
                            Montant exact
                        </button>
                        <button
                            v-for="deno in commonDenominations"
                            :key="deno"
                            type="button"
                            @click="paymentForm.paid_amount = deno"
                            class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-mono font-bold text-slate-300"
                        >
                            {{ formatCurrency(deno) }}
                        </button>
                    </div>

                    <!-- Monnaie à rendre -->
                    <div class="p-4 rounded-2xl bg-slate-950 border border-slate-800 flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-400">MONNAIE À RENDRE</span>
                        <span class="text-2xl font-black font-mono text-amber-400">
                            {{ formatCurrency(Math.max(0, paymentForm.paid_amount - cartTotal)) }}
                        </span>
                    </div>
                </div>

                <!-- 2. Si Mobile Money -->
                <div v-else-if="paymentForm.method.startsWith('momo')" class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">
                            Référence ou ID de transaction MoMo
                        </label>
                        <input
                            v-model="paymentForm.notes"
                            type="text"
                            placeholder="Ex: TXN-9982741..."
                            class="w-full px-4 py-2.5 bg-slate-950 border border-slate-700 rounded-xl text-white text-sm"
                        />
                    </div>
                </div>

                <!-- 3. Si Crédit Client -->
                <div v-else-if="paymentForm.method === 'credit'" class="space-y-3">
                    <div v-if="!selectedCustomerId" class="p-3 bg-amber-500/20 border border-amber-500/30 rounded-xl text-amber-200 text-xs space-y-2">
                        <div>⚠️ Aucun client associé. Recherchez le client ci-dessous pour la vente à crédit :</div>
                        <input
                            v-model="customerSearchQuery"
                            type="text"
                            placeholder="Rechercher par nom ou téléphone..."
                            class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-xl text-white text-xs focus:border-sky-500 focus:outline-none"
                        />
                        <div class="max-h-36 overflow-y-auto divide-y divide-slate-800 rounded-xl bg-slate-950 border border-slate-800">
                            <button
                                v-for="c in filteredCustomers"
                                :key="c.id"
                                type="button"
                                @click="selectCustomer(c)"
                                class="w-full px-3 py-2 text-left hover:bg-sky-600/20 flex items-center justify-between text-xs cursor-pointer"
                            >
                                <span class="font-bold text-white">{{ c.name }} ({{ c.phone || 'Sans tél' }})</span>
                                <span class="font-mono text-[10px] text-emerald-400">Max: {{ formatCurrency(c.credit_limit) }}</span>
                            </button>
                        </div>
                    </div>
                    <div v-else class="p-3 bg-slate-950 rounded-xl border border-slate-800 text-xs space-y-1 flex items-center justify-between">
                        <div class="space-y-1">
                            <div class="text-slate-400">Client : <strong class="text-white">{{ getCustomer(selectedCustomerId)?.name }}</strong></div>
                            <div class="text-slate-400">Plafond autorisé : <strong class="text-emerald-400">{{ formatCurrency(getCustomer(selectedCustomerId)?.credit_limit) }}</strong></div>
                            <div class="text-slate-400">Dette actuelle : <strong class="text-rose-400">{{ formatCurrency(getCustomer(selectedCustomerId)?.current_debt) }}</strong></div>
                        </div>
                        <button
                            type="button"
                            @click="clearSelectedCustomer"
                            class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[11px] font-bold cursor-pointer"
                        >
                            Changer
                        </button>
                    </div>
                </div>

                <div v-if="paymentError" class="p-3 rounded-xl bg-rose-500/20 border border-rose-500/30 text-rose-300 text-xs">
                    {{ paymentError }}
                </div>

                <div class="pt-3 border-t border-slate-800 flex justify-end gap-3">
                    <button
                        type="button"
                        @click="showPaymentModal = false"
                        class="px-5 py-3 rounded-xl border border-slate-700 text-xs font-bold text-slate-300"
                    >
                        Retour
                    </button>
                    <button
                        @click="submitSale"
                        :disabled="saleLoading"
                        class="px-8 py-3 bg-emerald-600 hover:bg-emerald-500 active:scale-95 disabled:opacity-40 text-white font-black text-sm rounded-xl shadow-lg transition cursor-pointer"
                    >
                        {{ saleLoading ? 'Validation...' : '✓ Valider la Vente' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL TICKET DE CAISSE APRÈS-VENTE (F-POS-05) -->
        <div v-if="showReceiptModal && lastSale" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
            <div class="bg-white text-slate-900 rounded-3xl max-w-sm w-full p-6 space-y-4 shadow-2xl font-mono text-xs">
                <!-- Ticket Thermique simulé -->
                <div class="text-center space-y-1 pb-3 border-b border-dashed border-slate-300">
                    <h3 class="text-base font-black uppercase">{{ lastSale.store?.name || 'EYESCOMP POS' }}</h3>
                    <p class="text-[11px] text-slate-500">{{ lastSale.store?.receipt_header }}</p>
                    <p class="text-[11px] text-slate-500">{{ lastSale.store?.phone }}</p>
                    <div class="text-[10px] text-slate-400 pt-1">
                        Ticket #{{ lastSale.receipt_number }} • {{ formatDate(lastSale.created_at) }}
                    </div>
                    <div class="text-[10px] text-slate-400">
                        Caissier : {{ lastSale.user?.name }}
                    </div>
                </div>

                <!-- Articles vendus -->
                <div class="space-y-1.5 py-2 border-b border-dashed border-slate-300 max-h-48 overflow-y-auto">
                    <div v-for="it in lastSale.items" :key="it.id" class="flex justify-between items-start">
                        <div>
                            <div class="font-bold">{{ it.product?.name }}</div>
                            <div class="text-[10px] text-slate-500">{{ it.quantity }} × {{ formatCurrency(it.unit_price) }}</div>
                        </div>
                        <div class="font-bold">{{ formatCurrency(it.total_price) }}</div>
                    </div>
                </div>

                <!-- Totaux -->
                <div class="space-y-1 py-1 border-b border-dashed border-slate-300">
                    <div class="flex justify-between text-sm font-black">
                        <span>TOTAL PAYÉ</span>
                        <span>{{ formatCurrency(lastSale.total_amount) }}</span>
                    </div>
                    <div v-if="lastSale.change_amount > 0" class="flex justify-between text-[11px] text-slate-600">
                        <span>Espèces remises</span>
                        <span>{{ formatCurrency(lastSale.paid_amount) }}</span>
                    </div>
                    <div v-if="lastSale.change_amount > 0" class="flex justify-between text-[11px] font-bold text-emerald-700">
                        <span>Monnaie rendue</span>
                        <span>{{ formatCurrency(lastSale.change_amount) }}</span>
                    </div>
                    <div class="flex justify-between text-[10px] text-slate-500">
                        <span>Règlement</span>
                        <span class="uppercase">{{ lastSale.payment_method }}</span>
                    </div>
                </div>

                <!-- Pied de ticket -->
                <div class="text-center text-[10px] text-slate-500 pt-1">
                    {{ lastSale.store?.receipt_footer || 'Merci pour votre visite !' }}
                </div>

                <!-- Boutons d'action -->
                <div class="pt-3 border-t border-slate-200 flex gap-2">
                    <button
                        @click="printReceipt"
                        class="flex-1 py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl text-xs cursor-pointer"
                    >
                        🖨️ Imprimer
                    </button>
                    <button
                        @click="showReceiptModal = false"
                        class="flex-1 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl text-xs cursor-pointer"
                    >
                        Nouvelle vente
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL MOUVEMENT DE CAISSE (F-CSH-03) -->
        <div v-if="showMovementModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
            <div class="bg-slate-900 border border-slate-800 rounded-3xl max-w-md w-full p-6 space-y-4 shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                    <h3 class="font-bold text-white text-base">⇄ Mouvement Exceptionnel de Caisse</h3>
                    <button @click="showMovementModal = false" class="text-slate-500 hover:text-white">✕</button>
                </div>

                <form @submit.prevent="submitCashMovement" class="space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <label
                            class="p-3 rounded-xl border text-xs font-bold text-center cursor-pointer"
                            :class="movementForm.type === 'in' ? 'bg-emerald-600/20 border-emerald-500 text-emerald-400' : 'border-slate-800 text-slate-400'"
                        >
                            <input type="radio" v-model="movementForm.type" value="in" class="sr-only" />
                            <span>📈 Entrée / Apport</span>
                        </label>
                        <label
                            class="p-3 rounded-xl border text-xs font-bold text-center cursor-pointer"
                            :class="movementForm.type === 'out' ? 'bg-rose-600/20 border-rose-500 text-rose-400' : 'border-slate-800 text-slate-400'"
                        >
                            <input type="radio" v-model="movementForm.type" value="out" class="sr-only" />
                            <span>📉 Sortie / Dépense</span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1">Montant (FCFA) *</label>
                        <input
                            v-model.number="movementForm.amount"
                            type="number"
                            min="1"
                            required
                            class="w-full px-3.5 py-2.5 bg-slate-950 border border-slate-700 rounded-xl text-white font-mono text-base font-bold"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1">Motif *</label>
                        <input
                            v-model="movementForm.reason"
                            type="text"
                            required
                            placeholder="Ex: Achat fournitures, prélèvement..."
                            class="w-full px-3.5 py-2.5 bg-slate-950 border border-slate-700 rounded-xl text-white text-xs"
                        />
                    </div>

                    <div class="pt-3 border-t border-slate-800 flex justify-end gap-3">
                        <button
                            type="button"
                            @click="showMovementModal = false"
                            class="px-4 py-2 rounded-xl border border-slate-700 text-xs font-bold text-slate-300"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            class="px-5 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 font-bold text-xs text-white"
                        >
                            Enregistrer
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL CLÔTURE DE CAISSE (F-CSH-02) -->
        <div v-if="showCloseModal && currentSession" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
            <div class="bg-slate-900 border border-slate-800 rounded-3xl max-w-md w-full p-6 space-y-4 shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                    <h3 class="font-bold text-white text-base">🔒 Clôture de la Session de Caisse</h3>
                    <button @click="showCloseModal = false" class="text-slate-500 hover:text-white">✕</button>
                </div>

                <div class="p-3 bg-slate-950 rounded-xl border border-slate-800 text-xs space-y-1 font-mono">
                    <div class="flex justify-between text-slate-400">
                        <span>Fond initial :</span>
                        <span>{{ formatCurrency(currentSession.opening_amount) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Ventes espèces :</span>
                        <span>+{{ formatCurrency(currentSession.total_cash_sales) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Entrées caisse :</span>
                        <span>+{{ formatCurrency(currentSession.total_cash_in) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Sorties caisse :</span>
                        <span>-{{ formatCurrency(currentSession.total_cash_out) }}</span>
                    </div>
                    <div class="pt-1 border-t border-slate-800 flex justify-between font-bold text-emerald-400 text-sm">
                        <span>ESPÈCES ATTENDUES :</span>
                        <span>{{ formatCurrency(currentSession.theoretical_cash) }}</span>
                    </div>
                </div>

                <form @submit.prevent="submitCloseSession" class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1">
                            Espèces réellement comptées dans le tiroir *
                        </label>
                        <input
                            v-model.number="closeForm.closing_amount_cash"
                            type="number"
                            min="0"
                            required
                            class="w-full px-4 py-3 bg-slate-950 border border-slate-700 rounded-2xl text-white font-mono text-xl font-bold text-center"
                        />
                    </div>

                    <div class="flex justify-between text-xs p-3 rounded-xl bg-slate-950 border border-slate-800">
                        <span class="text-slate-400">Écart calculé :</span>
                        <span
                            class="font-mono font-bold"
                            :class="(closeForm.closing_amount_cash - currentSession.theoretical_cash) < 0 ? 'text-rose-400' : 'text-emerald-400'"
                        >
                            {{ formatCurrency(closeForm.closing_amount_cash - currentSession.theoretical_cash) }}
                        </span>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1">Notes / Justification écart</label>
                        <textarea
                            v-model="closeForm.notes"
                            rows="2"
                            placeholder="Observations de clôture..."
                            class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-xl text-white text-xs"
                        ></textarea>
                    </div>

                    <div class="pt-3 border-t border-slate-800 flex justify-end gap-3">
                        <button
                            type="button"
                            @click="showCloseModal = false"
                            class="px-4 py-2.5 rounded-xl border border-slate-700 text-xs font-bold text-slate-300"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="closingLoading"
                            class="px-6 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 font-bold text-xs text-white"
                        >
                            {{ closingLoading ? 'Clôture...' : 'Confirmer la Fermeture' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { useAuthStore } from '../stores/auth';
import api from '../api';

const authStore = useAuthStore();

// État Session de caisse
const currentSession = ref(null);
const loadingSession = ref(true);

// Catalogue produits & catégories
const products = ref([]);
const categories = ref([]);
const customers = ref([]);
const loadingProducts = ref(false);
const searchQuery = ref('');
const selectedCategory = ref(null);
const searchInputRef = ref(null);

// Panier & Client
const cart = ref([]);
const selectedCustomerId = ref(null);
const customerSearchQuery = ref('');
const showCustomerDropdown = ref(false);

const selectedCustomer = computed(() => {
    if (!selectedCustomerId.value) return null;
    return customers.value.find(c => c.id === selectedCustomerId.value) || null;
});

const filteredCustomers = computed(() => {
    const list = Array.isArray(customers.value) ? customers.value : [];
    const q = customerSearchQuery.value.trim().toLowerCase();
    const matched = q === ''
        ? list
        : list.filter(c => {
            const name = c.name ? String(c.name).toLowerCase() : '';
            const phone = c.phone ? String(c.phone).toLowerCase() : '';
            const address = c.address ? String(c.address).toLowerCase() : '';
            return name.includes(q) || phone.includes(q) || address.includes(q);
        });
    return matched.slice(0, 20);
});

const selectCustomer = (customer) => {
    selectedCustomerId.value = customer.id;
    customerSearchQuery.value = '';
    showCustomerDropdown.value = false;
};

const clearSelectedCustomer = () => {
    selectedCustomerId.value = null;
    customerSearchQuery.value = '';
    showCustomerDropdown.value = false;
};

const closeCustomerDropdown = () => {
    setTimeout(() => {
        showCustomerDropdown.value = false;
    }, 150);
};

// Modals
const showOpenModal = ref(false);
const openingLoading = ref(false);
const openForm = reactive({ opening_amount: 10000, notes: '' });

const showCloseModal = ref(false);
const closingLoading = ref(false);
const closeForm = reactive({ closing_amount_cash: 0, notes: '' });

const showMovementModal = ref(false);
const movementForm = reactive({ type: 'in', amount: 5000, reason: '', notes: '' });

const showPaymentModal = ref(false);
const saleLoading = ref(false);
const paymentError = ref('');
const paymentForm = reactive({
    method: 'cash',
    paid_amount: 0,
    notes: '',
});

const showReceiptModal = ref(false);
const lastSale = ref(null);

const commonDenominations = computed(() => {
    const total = cartTotal.value;
    const list = [500, 1000, 2000, 5000, 10000, 20000, 50000];
    return list.filter(d => d >= total);
});

// Calculs Panier
const totalItemsCount = computed(() => {
    return cart.value.reduce((acc, it) => acc + (Number(it.quantity) || 0), 0);
});

const cartSubtotal = computed(() => {
    return cart.value.reduce((acc, it) => acc + (it.unit_price * (Number(it.quantity) || 0)), 0);
});

const cartTotal = computed(() => {
    return cartSubtotal.value;
});

const filteredProducts = computed(() => {
    let list = Array.isArray(products.value) ? products.value : [];

    // Filtre par catégorie
    if (selectedCategory.value !== null) {
        list = list.filter(p => {
            if (p.category_id === selectedCategory.value) return true;
            // Correspondance si la catégorie sélectionnée est parent de celle du produit
            const parentCat = categories.value.find(c => c.id === selectedCategory.value);
            if (parentCat && Array.isArray(parentCat.children) && parentCat.children.length > 0) {
                return parentCat.children.some(child => child.id === p.category_id);
            }
            return false;
        });
    }

    // Filtre textuel insensible à la casse
    if (searchQuery.value && searchQuery.value.trim() !== '') {
        const q = searchQuery.value.trim().toLowerCase();
        list = list.filter(p => {
            const name = p.name ? String(p.name).toLowerCase() : '';
            const sku = p.sku ? String(p.sku).toLowerCase() : '';
            const barcode = p.barcode ? String(p.barcode).toLowerCase() : '';
            const catName = p.category?.name ? String(p.category.name).toLowerCase() : '';
            return name.includes(q) || sku.includes(q) || barcode.includes(q) || catName.includes(q);
        });
    }

    return list;
});

// Méthodes Panier
const addToCart = (product) => {
    const existing = cart.value.find(i => i.product.id === product.id);
    const unitPrice = product.effective_price || product.sale_price;

    if (existing) {
        existing.quantity += 1;
    } else {
        cart.value.push({
            product,
            quantity: 1,
            unit_price: unitPrice,
            discount_amount: 0,
        });
    }
};

const updateItemQuantity = (index, delta) => {
    const item = cart.value[index];
    if (!item) return;
    const current = Number(item.quantity) || 0;
    const next = current + delta;
    if (next <= 0) {
        cart.value.splice(index, 1);
    } else {
        item.quantity = next;
    }
};

const normalizeItemQuantity = (index) => {
    const item = cart.value[index];
    if (!item) return;
    const qty = Math.floor(Number(item.quantity));
    if (!Number.isFinite(qty) || qty < 1) {
        item.quantity = 1;
    } else {
        item.quantity = qty;
    }
};

const removeItem = (index) => {
    cart.value.splice(index, 1);
};

const clearCart = () => {
    cart.value = [];
    clearSelectedCustomer();
};

// Recherche & Code-barres
const handleSearch = () => {
    // Le filtrage se fait en temps réel et instantanément via la computed `filteredProducts`
};

const handleBarcodeSubmit = () => {
    if (!searchQuery.value || !searchQuery.value.trim()) return;
    const q = searchQuery.value.trim().toLowerCase();

    // 1. Chercher d'abord une correspondance exacte par code-barres ou SKU
    const exactMatch = products.value.find(p =>
        (p.barcode && String(p.barcode).toLowerCase() === q) ||
        (p.sku && String(p.sku).toLowerCase() === q)
    );
    if (exactMatch) {
        addToCart(exactMatch);
        searchQuery.value = '';
        return;
    }

    // 2. Si un seul produit correspond au filtre courant, on l'ajoute directement au panier
    if (filteredProducts.value.length === 1) {
        addToCart(filteredProducts.value[0]);
        searchQuery.value = '';
    }
};

const clearSearch = () => {
    searchQuery.value = '';
    if (searchInputRef.value) {
        searchInputRef.value.focus();
    }
};

const clearFilters = () => {
    searchQuery.value = '';
    selectedCategory.value = null;
    if (searchInputRef.value) {
        searchInputRef.value.focus();
    }
};

// API Fetching
const fetchSession = async () => {
    loadingSession.value = true;
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/cash-sessions/current', { params: { store_id: storeId } });
        currentSession.value = res.data.data;
    } catch (e) {
        console.error('Erreur chargement session caisse', e);
    } finally {
        loadingSession.value = false;
    }
};

const fetchProducts = async () => {
    loadingProducts.value = true;
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.get('/products', {
            params: { store_id: storeId, all: true, status: 'active' },
        });
        const raw = res.data.products?.data || res.data.products || res.data.data || [];
        products.value = Array.isArray(raw) ? raw : [];
    } catch (e) {
        console.error('Erreur catalogue POS', e);
        products.value = [];
    } finally {
        loadingProducts.value = false;
    }
};

const fetchCategories = async () => {
    try {
        const res = await api.get('/categories');
        const rawCats = res.data.categories || res.data.data || [];
        categories.value = Array.isArray(rawCats) ? rawCats : [];
    } catch (e) {
        console.error('Erreur catégories POS', e);
        categories.value = [];
    }
};

const fetchCustomers = async () => {
    try {
        const res = await api.get('/customers', { params: { all: true } });
        customers.value = res.data.data || [];
    } catch (e) {
        console.error('Erreur clients POS', e);
    }
};

const getCustomer = (id) => {
    return customers.value.find(c => c.id === id);
};

// Actions Session
const openOpenSessionModal = () => {
    openForm.opening_amount = 10000;
    openForm.notes = '';
    showOpenModal.value = true;
};

const submitOpenSession = async () => {
    openingLoading.value = true;
    try {
        const storeId = authStore.currentStore?.id;
        const res = await api.post('/cash-sessions/open', {
            store_id: storeId,
            opening_amount: openForm.opening_amount,
            notes: openForm.notes,
        });
        currentSession.value = res.data.data;
        showOpenModal.value = false;
    } catch (err) {
        alert(err.response?.data?.message || 'Erreur ouverture session.');
    } finally {
        openingLoading.value = false;
    }
};

const openCloseSessionModal = () => {
    closeForm.closing_amount_cash = currentSession.value?.theoretical_cash || 0;
    closeForm.notes = '';
    showCloseModal.value = true;
};

const submitCloseSession = async () => {
    closingLoading.value = true;
    try {
        await api.post(`/cash-sessions/${currentSession.value.id}/close`, {
            closing_amount_cash: closeForm.closing_amount_cash,
            notes: closeForm.notes,
        });
        currentSession.value = null;
        showCloseModal.value = false;
    } catch (err) {
        alert(err.response?.data?.message || 'Erreur clôture caisse.');
    } finally {
        closingLoading.value = false;
    }
};

const submitCashMovement = async () => {
    try {
        await api.post(`/cash-sessions/${currentSession.value.id}/movements`, movementForm);
        showMovementModal.value = false;
        movementForm.amount = 5000;
        movementForm.reason = '';
        await fetchSession();
    } catch (err) {
        alert(err.response?.data?.message || 'Erreur mouvement caisse.');
    }
};

// Actions Vente
const openPaymentModal = () => {
    cart.value.forEach((_, idx) => normalizeItemQuantity(idx));
    paymentError.value = '';
    paymentForm.method = 'cash';
    paymentForm.paid_amount = cartTotal.value;
    paymentForm.notes = '';
    showPaymentModal.value = true;
};

const submitSale = async () => {
    saleLoading.value = true;
    paymentError.value = '';

    try {
        const storeId = authStore.currentStore?.id;
        const itemsPayload = cart.value.map(it => ({
            product_id: it.product.id,
            quantity: Math.max(1, Math.floor(Number(it.quantity) || 1)),
            unit_price: it.unit_price,
            discount_amount: it.discount_amount || 0,
        }));

        const res = await api.post('/sales', {
            store_id: storeId,
            items: itemsPayload,
            payment_method: paymentForm.method,
            paid_amount: paymentForm.method === 'credit' ? 0 : (paymentForm.paid_amount ?? cartTotal.value),
            customer_id: selectedCustomerId.value,
            notes: paymentForm.notes,
        });

        lastSale.value = res.data.data;
        showPaymentModal.value = false;
        clearCart();
        showReceiptModal.value = true;

        // Rafraîchir la session de caisse et les dettes clients
        await Promise.all([fetchSession(), fetchCustomers()]);
    } catch (err) {
        if (err.response?.data?.errors) {
            paymentError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            paymentError.value = err.response?.data?.message || 'Erreur lors de la vente.';
        }
    } finally {
        saleLoading.value = false;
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
    fetchSession();
    fetchProducts();
    fetchCategories();
    fetchCustomers();
});
</script>

<style scoped>
/* Masquer la scrollbar pour la barre horizontale des catégories */
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
