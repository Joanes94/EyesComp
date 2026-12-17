<template>
    <div class="min-h-screen bg-slate-100 flex text-slate-800">
        <!-- Overlay Mobile -->
        <div
            v-if="mobileSidebarOpen"
            @click="mobileSidebarOpen = false"
            class="fixed inset-0 z-40 bg-slate-900/60 backdrop-blur-xs md:hidden"
        ></div>

        <!-- BARRE LATÉRALE GAUCHE (SIDEBAR) -->
        <aside
            class="fixed inset-y-0 left-0 z-50 w-72 bg-slate-900 text-slate-300 flex flex-col justify-between transition-transform duration-300 ease-in-out md:translate-x-0 md:static md:inset-auto"
            :class="mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <!-- Partie Supérieure : Logo & Navigation -->
            <div class="flex-1 flex flex-col overflow-y-auto">
                <!-- Logo & Identité Entreprise -->
                <div class="p-6 border-b border-slate-800/80">
                    <div class="flex items-center justify-between">
                        <router-link to="/dashboard" class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-sky-500 text-white font-black flex items-center justify-center text-lg shadow-md shadow-sky-500/20">
                                EC
                            </div>
                            <div>
                                <span class="text-xl font-black text-white tracking-tight block leading-tight">EyesComp</span>
                                <span class="text-[11px] font-semibold text-sky-400 uppercase tracking-widest block truncate max-w-[150px]">
                                    {{ authStore.tenant?.name || 'SaaS Caisse & Stock' }}
                                </span>
                            </div>
                        </router-link>

                        <button
                            @click="mobileSidebarOpen = false"
                            class="md:hidden text-slate-400 hover:text-white p-1 rounded-lg"
                        >
                            ✕
                        </button>
                    </div>

                    <!-- Badge / Sélecteur Boutique Active -->
                    <div class="mt-4 px-3 py-2 rounded-xl bg-slate-800/60 border border-slate-800 flex items-center gap-2.5 text-xs">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 shrink-0"></span>
                        <div class="flex-1 min-w-0">
                            <span class="text-slate-400 block text-[10px] uppercase font-bold tracking-wider">
                                Boutique {{ authStore.currentStore?.code ? '(' + authStore.currentStore.code + ')' : '' }}
                            </span>
                            <select
                                v-if="authStore.stores.length > 1"
                                :value="authStore.currentStore?.id"
                                @change="handleSidebarStoreSwitch($event)"
                                class="w-full bg-transparent text-white font-semibold text-xs focus:outline-none cursor-pointer truncate"
                            >
                                <option
                                    v-for="st in authStore.stores"
                                    :key="st.id"
                                    :value="st.id"
                                    class="bg-slate-900 text-white"
                                >
                                    {{ st.name }}
                                </option>
                            </select>
                            <span v-else class="text-white font-semibold truncate block">{{ authStore.currentStore?.name || 'Boutique Principale' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Liens de Navigation Principale -->
                <nav class="p-4 space-y-1.5 flex-1">
                    <div class="px-3 py-2 text-[11px] font-bold uppercase tracking-wider text-slate-300">
                        Menu Principal
                    </div>

                    <!-- 1. Tableau de bord -->
                    <router-link
                        to="/dashboard"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center gap-3.5 px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/dashboard') ? 'bg-sky-600 text-white shadow-sm shadow-sky-600/30 font-bold' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'"
                    >
                        <svg class="w-5 h-5 shrink-0 transition" :class="isActive('/dashboard') ? 'text-white' : 'text-slate-300 group-hover:text-white'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                        </svg>
                        <span>Tableau de bord</span>
                    </router-link>

                    <!-- 2. Écran de Caisse (POS) -->
                    <router-link
                        v-if="authStore.hasPermission('pos.access')"
                        to="/pos"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center justify-between px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/pos') ? 'bg-emerald-600 text-white shadow-sm shadow-emerald-600/30 font-bold' : 'text-emerald-400 bg-emerald-950/30 border border-emerald-900/40 hover:bg-emerald-900/50 hover:text-white'"
                    >
                        <div class="flex items-center gap-3.5">
                            <svg class="w-5 h-5 shrink-0 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span>Caisse POS</span>
                        </div>
                        <span class="text-[10px] uppercase font-black px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300">Vente</span>
                    </router-link>

                    <!-- 2b. Historique & Suivi des Caisses -->
                    <router-link
                        v-if="authStore.hasPermission('cash_session.open_close') || authStore.hasPermission('sales.view')"
                        to="/cash-sessions"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center gap-3.5 px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/cash-sessions') ? 'bg-sky-600 text-white shadow-sm shadow-sky-600/30 font-bold' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'"
                    >
                        <svg class="w-5 h-5 shrink-0 transition" :class="isActive('/cash-sessions') ? 'text-white' : 'text-slate-300 group-hover:text-white'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <span>Historique Caisses</span>
                    </router-link>

                    <!-- 3. Catalogue de Produits -->
                    <router-link
                        v-if="authStore.hasPermission('products.view')"
                        to="/products"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center gap-3.5 px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/products') ? 'bg-sky-600 text-white shadow-sm shadow-sky-600/30 font-bold' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'"
                    >
                        <svg class="w-5 h-5 shrink-0 transition" :class="isActive('/products') ? 'text-white' : 'text-slate-300 group-hover:text-white'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                        </svg>
                        <span>Catalogue Produits</span>
                    </router-link>

                    <!-- 4. Gestion des Stocks -->
                    <router-link
                        v-if="authStore.hasPermission('stock.view')"
                        to="/stock"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center justify-between px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/stock') ? 'bg-sky-600 text-white shadow-sm shadow-sky-600/30 font-bold' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'"
                    >
                        <div class="flex items-center gap-3.5">
                            <svg class="w-5 h-5 shrink-0 transition" :class="isActive('/stock') ? 'text-white' : 'text-slate-300 group-hover:text-white'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <span>Gestion des Stocks</span>
                        </div>
                    </router-link>

                    <!-- 5. Inventaires Physiques -->
                    <router-link
                        v-if="authStore.hasPermission('stock.inventory')"
                        to="/inventories"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center gap-3.5 px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/inventories') ? 'bg-sky-600 text-white shadow-sm shadow-sky-600/30 font-bold' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'"
                    >
                        <svg class="w-5 h-5 shrink-0 transition" :class="isActive('/inventories') ? 'text-white' : 'text-slate-300 group-hover:text-white'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                        <span>Inventaires Physiques</span>
                    </router-link>

                    <!-- 6. Clients & Dettes (CRM & Recouvrement) -->
                    <router-link
                        v-if="authStore.hasPermission('customers.view')"
                        to="/customers"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center justify-between px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/customers') ? 'bg-sky-600 text-white shadow-sm shadow-sky-600/30 font-bold' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'"
                    >
                        <div class="flex items-center gap-3.5">
                            <svg class="w-5 h-5 shrink-0 transition" :class="isActive('/customers') ? 'text-white' : 'text-slate-300 group-hover:text-white'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span>Clients & Dettes</span>
                        </div>
                    </router-link>

                    <!-- 7. Achats & Fournisseurs -->
                    <router-link
                        v-if="authStore.hasPermission('purchases.view')"
                        to="/purchases"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center justify-between px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/purchases') ? 'bg-sky-600 text-white shadow-sm shadow-sky-600/30 font-bold' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'"
                    >
                        <div class="flex items-center gap-3.5">
                            <svg class="w-5 h-5 shrink-0 transition" :class="isActive('/purchases') ? 'text-white' : 'text-slate-300 group-hover:text-white'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 4H6a2 2 0 00-2 2v12a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-2m-4-1v8m0 0l3-3m-3 3L9 8m-5 5h2.586a1 1 0 01.707.293l2.414 2.414a1 1 0 00.707.293h3.172a1 1 0 00.707-.293l2.414-2.414a1 1 0 01.707-.293H20" />
                            </svg>
                            <span>Achats & Fournisseurs</span>
                        </div>
                    </router-link>

                    <!-- 8. Équipe & Boutiques -->
                    <router-link
                        v-if="authStore.hasPermission('users.view') || authStore.hasPermission('stores.view')"
                        to="/team"
                        @click="mobileSidebarOpen = false"
                        class="flex items-center justify-between px-3.5 py-3 rounded-xl font-semibold text-sm transition group"
                        :class="isActive('/team') ? 'bg-sky-600 text-white shadow-sm shadow-sky-600/30 font-bold' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'"
                    >
                        <div class="flex items-center gap-3.5">
                            <svg class="w-5 h-5 shrink-0 transition" :class="isActive('/team') ? 'text-white' : 'text-slate-300 group-hover:text-white'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <span>Équipe & Boutiques</span>
                        </div>
                    </router-link>
                </nav>
            </div>

            <!-- Partie Inférieure : Profil & Déconnexion -->
            <div class="p-4 border-t border-slate-800 bg-slate-950/40 space-y-3">
                <!-- Carte Profil cliquable -->
                <div
                    @click="openProfileModal"
                    class="p-2.5 rounded-xl bg-slate-800/60 hover:bg-slate-800 border border-slate-800 flex items-center justify-between cursor-pointer transition group"
                    title="Cliquez pour ajuster votre profil"
                >
                    <div class="flex items-center gap-3 truncate">
                        <div class="w-10 h-10 rounded-full bg-sky-500/20 border border-sky-500/30 overflow-hidden flex items-center justify-center text-sky-400 font-bold text-sm shrink-0">
                            <img v-if="authStore.user?.avatar_url" :src="authStore.user?.avatar_url" alt="" class="w-full h-full object-cover" />
                            <span v-else>{{ authStore.user?.name ? authStore.user.name.charAt(0).toUpperCase() : 'U' }}</span>
                        </div>
                        <div class="truncate">
                            <div class="font-bold text-sm text-white truncate group-hover:text-sky-300 transition">
                                {{ authStore.user?.name || 'Utilisateur' }}
                            </div>
                            <div class="text-[11px] text-slate-300 truncate">
                                {{ (authStore.roles?.length ? authStore.roles.map(getRoleLabel).join(' · ') : 'Collaborateur') }}
                            </div>
                        </div>
                    </div>

                    <div class="text-slate-300 group-hover:text-white p-1 rounded-md">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                </div>

                <!-- Bouton Déconnexion -->
                <button
                    @click="handleLogout"
                    class="w-full flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl text-rose-400 hover:text-white hover:bg-rose-600/20 border border-rose-500/20 font-semibold text-xs transition cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                    <span>Se Déconnecter</span>
                </button>
            </div>
        </aside>

        <!-- ZONE CENTRALE : HEADER VIDÉ & CONTENU -->
        <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">
            <!-- Header épuré -->
            <header class="bg-white border-b border-slate-200 h-18 sticky top-0 z-30 flex items-center justify-between px-4 sm:px-8 shadow-2xs">
                <div class="flex items-center gap-3">
                    <button
                        @click="mobileSidebarOpen = true"
                        class="md:hidden p-2 rounded-xl text-slate-600 hover:bg-slate-100 cursor-pointer"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <div>
                        <h1 class="text-xl font-bold text-slate-900 tracking-tight leading-tight">
                            {{ pageTitle }}
                        </h1>
                        <p v-if="pageSubtitle" class="text-xs text-slate-500">
                            {{ pageSubtitle }}
                        </p>
                    </div>
                </div>

                <!-- Actions contextuelles spécifiques à chaque page -->
                <div class="flex items-center gap-3">
                    <slot name="header-actions" />
                </div>
            </header>

            <!-- Corps de Page -->
            <main class="flex-1 p-4 sm:p-8">
                <slot />
            </main>
        </div>

        <!-- MODAL AJUSTEMENT PROFIL UTILISATEUR -->
        <div v-if="showProfileModal" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-100 overflow-hidden text-base">
                <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">⚙️ Mon Profil Utilisateur</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Ajustez vos informations personnelles et sécurités</p>
                    </div>
                    <button @click="showProfileModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer text-lg">✕</button>
                </div>

                <form @submit.prevent="saveProfile" class="p-6 space-y-4">
                    <!-- Photo de profil -->
                    <div class="flex items-center gap-4 pb-4 border-b border-slate-100">
                        <div class="w-16 h-16 rounded-full bg-sky-100 border-2 border-sky-500/30 overflow-hidden flex items-center justify-center text-sky-700 font-bold text-xl shrink-0">
                            <img v-if="avatarPreview" :src="avatarPreview" alt="Avatar" class="w-full h-full object-cover" />
                            <img v-else-if="authStore.user?.avatar_url" :src="authStore.user?.avatar_url" alt="Avatar" class="w-full h-full object-cover" />
                            <span v-else>{{ profileForm.name ? profileForm.name.charAt(0).toUpperCase() : 'U' }}</span>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Photo de profil</label>
                            <input
                                type="file"
                                accept="image/*"
                                @change="handleAvatarChange"
                                class="text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100 cursor-pointer"
                            />
                            <p class="text-[11px] text-slate-400 mt-0.5">JPG, PNG ou WebP jusqu'à 5 Mo</p>
                        </div>
                    </div>

                    <!-- Nom complet -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Nom complet *</label>
                        <input
                            v-model="profileForm.name"
                            type="text"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <!-- Numéro de téléphone -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Téléphone (identifiant de connexion) *</label>
                        <input
                            v-model="profileForm.phone"
                            type="text"
                            required
                            placeholder="+229 97 00 00 00"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <!-- Adresse Email -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Adresse Email</label>
                        <input
                            v-model="profileForm.email"
                            type="email"
                            placeholder="votre.email@exemple.bj"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <!-- Code PIN Caisse -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">
                            Code PIN Caisse (4 à 6 chiffres)
                        </label>
                        <input
                            v-model="profileForm.pin_code"
                            type="password"
                            maxlength="6"
                            placeholder="Laissez vide pour ne pas modifier"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm tracking-widest font-mono focus:ring-2 focus:ring-sky-500"
                        />
                        <p class="text-[11px] text-slate-400 mt-0.5">Utilisé pour déverrouiller rapidement l'écran de caisse tactile</p>
                    </div>

                    <!-- Nouveau mot de passe -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Nouveau mot de passe</label>
                        <input
                            v-model="profileForm.password"
                            type="password"
                            placeholder="Laissez vide pour conserver l'actuel"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <!-- Confirmation mot de passe -->
                    <div v-if="profileForm.password">
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1">Confirmer le mot de passe</label>
                        <input
                            v-model="profileForm.password_confirmation"
                            type="password"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <!-- Erreurs et Messages -->
                    <div v-if="profileError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs">
                        {{ profileError }}
                    </div>

                    <div v-if="profileSuccess" class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-semibold">
                        {{ profileSuccess }}
                    </div>

                    <!-- Boutons d'action -->
                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showProfileModal = false"
                            class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="savingProfile"
                            class="px-5 py-2.5 bg-sky-600 hover:bg-sky-700 active:scale-95 disabled:opacity-50 text-white text-xs font-bold rounded-xl shadow-sm transition cursor-pointer"
                        >
                            {{ savingProfile ? 'Enregistrement...' : 'Enregistrer les modifications' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import api from '../api';

defineProps({
    pageTitle: {
        type: String,
        default: 'Tableau de bord',
    },
    pageSubtitle: {
        type: String,
        default: '',
    },
});

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const mobileSidebarOpen = ref(false);

const isActive = (path) => {
    return route.path.startsWith(path);
};

const getRoleLabel = (role) => {
    const map = {
        owner: 'Propriétaire',
        manager: 'Gérant Magasin',
        cashier: 'Caissier',
        stock_keeper: 'Gestionnaire Stock',
        'super-admin': 'Administrateur',
    };
    return map[role] || role || 'Collaborateur';
};

// Modal Profil
const showProfileModal = ref(false);
const savingProfile = ref(false);
const profileError = ref('');
const profileSuccess = ref('');
const avatarFile = ref(null);
const avatarPreview = ref(null);

const profileForm = reactive({
    name: '',
    phone: '',
    email: '',
    pin_code: '',
    password: '',
    password_confirmation: '',
});

const openProfileModal = () => {
    profileError.value = '';
    profileSuccess.value = '';
    avatarFile.value = null;
    avatarPreview.value = null;

    profileForm.name = authStore.user?.name || '';
    profileForm.phone = authStore.user?.phone || '';
    profileForm.email = authStore.user?.email || '';
    profileForm.pin_code = '';
    profileForm.password = '';
    profileForm.password_confirmation = '';

    showProfileModal.value = true;
};

const handleAvatarChange = (e) => {
    const file = e.target.files[0];
    if (file) {
        avatarFile.value = file;
        avatarPreview.value = URL.createObjectURL(file);
    }
};

const saveProfile = async () => {
    savingProfile.value = true;
    profileError.value = '';
    profileSuccess.value = '';

    try {
        const formData = new FormData();
        formData.append('name', profileForm.name);
        formData.append('phone', profileForm.phone);
        if (profileForm.email) formData.append('email', profileForm.email);
        if (profileForm.pin_code) formData.append('pin_code', profileForm.pin_code);
        if (profileForm.password) {
            formData.append('password', profileForm.password);
            formData.append('password_confirmation', profileForm.password_confirmation);
        }
        if (avatarFile.value) {
            formData.append('avatar', avatarFile.value);
        }
        formData.append('_method', 'PUT');

        const res = await api.post('/auth/profile', formData);
        authStore.user = res.data.user;
        localStorage.setItem('eyescomp_user', JSON.stringify(res.data.user));

        profileSuccess.value = 'Votre profil a été mis à jour avec succès !';
        setTimeout(() => {
            showProfileModal.value = false;
        }, 1200);
    } catch (err) {
        if (err.response?.data?.errors) {
            profileError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            profileError.value = err.response?.data?.message || 'Erreur lors de la mise à jour du profil.';
        }
    } finally {
        savingProfile.value = false;
    }
};

const handleSidebarStoreSwitch = async (event) => {
    const storeId = Number(event.target.value);
    if (!storeId || storeId === authStore.currentStore?.id) return;
    try {
        await authStore.switchStore(storeId);
        window.location.reload();
    } catch (err) {
        alert(err.response?.data?.message || 'Impossible de changer de boutique.');
    }
};

const handleLogout = async () => {
    if (confirm('Voulez-vous vraiment vous déconnecter ?')) {
        await authStore.logout();
        router.push('/login');
    }
};
</script>
