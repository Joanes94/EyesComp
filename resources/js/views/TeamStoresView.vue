<template>
    <AppLayout
        pageTitle="Équipe, Accès PIN & Boutiques"
        pageSubtitle="Enregistrez vos caissiers, magasiniers et gérants avec leurs identifiants et gérez vos points de vente"
    >
        <template #header-actions>
            <div class="flex items-center gap-2 flex-wrap">
                <button
                    v-if="activeTab === 'team' && authStore.hasPermission('users.create')"
                    @click="openCreateEmployeeModal"
                    class="px-4 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 active:scale-95 text-white font-bold text-xs shadow-md transition cursor-pointer flex items-center gap-1.5"
                >
                    <span>+ Nouvel Employé</span>
                </button>
                <button
                    v-if="activeTab === 'stores' && authStore.hasPermission('stores.create')"
                    @click="openCreateStoreModal"
                    class="px-4 py-2.5 rounded-xl bg-sky-600 hover:bg-sky-500 active:scale-95 text-white font-bold text-xs shadow-md transition cursor-pointer flex items-center gap-1.5"
                >
                    <span>+ Nouvelle Boutique</span>
                </button>
            </div>
        </template>

        <div class="space-y-6 max-w-7xl mx-auto">
            <!-- ONGLETS PRINCIPAUX -->
            <div class="flex items-center gap-2 border-b border-slate-200 pb-3">
                <button
                    @click="activeTab = 'team'"
                    class="px-5 py-2.5 rounded-xl text-sm font-bold transition cursor-pointer flex items-center gap-2"
                    :class="activeTab === 'team' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                >
                    <span>👥 Équipe & Identifiants</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-mono" :class="activeTab === 'team' ? 'bg-sky-500 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ employees.length }}
                    </span>
                </button>
                <button
                    @click="activeTab = 'stores'"
                    class="px-5 py-2.5 rounded-xl text-sm font-bold transition cursor-pointer flex items-center gap-2"
                    :class="activeTab === 'stores' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                >
                    <span>🏪 Boutiques & Points de Vente</span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-mono" :class="activeTab === 'stores' ? 'bg-sky-500 text-white' : 'bg-slate-200 text-slate-700'">
                        {{ stores.length }}
                    </span>
                </button>
            </div>

            <!-- ONGLET 1 : ÉQUIPE & EMPLOYÉS -->
            <div v-if="activeTab === 'team'" class="space-y-6">
                <!-- KPIs Équipe -->
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Membres Totaux</p>
                        <p class="text-2xl font-black text-slate-900 mt-1.5 font-mono">{{ employees.length }}</p>
                        <p class="text-[11px] text-slate-400">{{ activeEmployeesCount }} compte(s) actif(s)</p>
                    </div>
                    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Caissiers / Vendeurs</p>
                        <p class="text-2xl font-black text-emerald-600 mt-1.5 font-mono">{{ countByRole('cashier') }}</p>
                        <p class="text-[11px] text-slate-400">Encaissement POS & Dettes</p>
                    </div>
                    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Magasiniers</p>
                        <p class="text-2xl font-black text-amber-600 mt-1.5 font-mono">{{ countByRole('stock_keeper') }}</p>
                        <p class="text-[11px] text-slate-400">Stocks, Inventaires & Achats</p>
                    </div>
                    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Gérants</p>
                        <p class="text-2xl font-black text-sky-700 mt-1.5 font-mono">{{ countByRole('manager') }}</p>
                        <p class="text-[11px] text-slate-400">Supervision boutique</p>
                    </div>
                </div>

                <!-- Filtres -->
                <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <button
                            v-for="rf in roleFilterOptions"
                            :key="rf.key"
                            @click="teamFilters.role = rf.key; fetchEmployees()"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="teamFilters.role === rf.key ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                        >
                            {{ rf.label }}
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <select
                            v-model="teamFilters.status"
                            @change="fetchEmployees()"
                            class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 outline-none"
                        >
                            <option value="">Tous statuts</option>
                            <option value="active">Actifs uniquement</option>
                            <option value="inactive">Désactivés</option>
                        </select>

                        <div class="relative flex-1 sm:w-64">
                            <input
                                v-model="teamFilters.search"
                                @input="handleSearchDebounce"
                                type="text"
                                placeholder="Nom, e-mail, téléphone..."
                                class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-sky-500"
                            />
                            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Tableau des Membres -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div v-if="loadingEmployees" class="p-12 text-center text-slate-500">
                        Chargement de l’équipe...
                    </div>
                    <div v-else-if="employees.length === 0" class="p-12 text-center text-slate-500 space-y-2">
                        <span class="text-4xl block">👥</span>
                        <p class="font-bold text-slate-700">Aucun employé trouvé</p>
                        <p class="text-xs text-slate-400">Ajoutez votre premier caissier, magasinier ou gérant pour déléguer le comptoir et les stocks.</p>
                    </div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                                    <th class="py-3 px-4">Collaborateur</th>
                                    <th class="py-3 px-4">Rôle & Accès</th>
                                    <th class="py-3 px-4">Identifiants (Connexion)</th>
                                    <th class="py-3 px-4">Boutiques affectées</th>
                                    <th class="py-3 px-4 text-center">Statut</th>
                                    <th class="py-3 px-4 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr v-for="emp in employees" :key="emp.id" class="hover:bg-slate-50/70 transition">
                                    <td class="py-3.5 px-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-9 h-9 rounded-full bg-sky-100 text-sky-800 font-bold flex items-center justify-center text-xs shrink-0">
                                                {{ emp.name ? emp.name.charAt(0).toUpperCase() : 'U' }}
                                            </div>
                                            <div>
                                                <span class="font-bold text-slate-900 block leading-tight">{{ emp.name }}</span>
                                                <span class="text-[11px] text-slate-400">
                                                    {{ emp.last_active_at ? 'Actif le ' + formatDate(emp.last_active_at) : 'Jamais connecté' }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="py-3.5 px-4">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span
                                                v-for="r in (emp.roles || [])"
                                                :key="'role-badge-' + emp.id + '-' + r.name"
                                                class="inline-block px-2.5 py-1 rounded-lg text-xs font-bold"
                                                :class="getRoleBadgeClass(r.name)"
                                            >
                                                {{ getRoleLabel(r.name) }}
                                            </span>
                                            <span
                                                v-if="(emp.roles || []).length > 1"
                                                class="inline-block px-2 py-0.5 rounded-md bg-violet-100 text-violet-800 text-[10px] font-black uppercase"
                                                title="Cet employé cumule plusieurs rôles"
                                            >
                                                Polyvalent
                                            </span>
                                        </div>
                                    </td>

                                    <td class="py-3.5 px-4 text-xs">
                                        <div class="font-semibold text-slate-800">{{ emp.email || 'Sans e-mail' }}</div>
                                        <div class="text-slate-500 font-mono">{{ emp.phone || 'Sans téléphone' }}</div>
                                        <span
                                            v-if="emp.has_pin"
                                            class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold text-[10px]"
                                        >
                                            ⚡ Code PIN configuré
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded bg-slate-100 text-slate-500 text-[10px]"
                                        >
                                            Mot de passe seul
                                        </span>
                                    </td>

                                    <td class="py-3.5 px-4 text-xs">
                                        <div class="flex flex-wrap gap-1">
                                            <span
                                                v-for="st in emp.stores"
                                                :key="st.id"
                                                class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[11px] font-semibold text-slate-700"
                                            >
                                                {{ st.name }}
                                                <span v-if="st.pivot?.is_default" class="text-sky-600 font-black">★</span>
                                            </span>
                                            <span v-if="!emp.stores?.length" class="text-slate-400 italic">Aucune boutique</span>
                                        </div>
                                    </td>

                                    <td class="py-3.5 px-4 text-center">
                                        <span
                                            v-if="emp.status === 'active'"
                                            class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800"
                                        >
                                            ● Actif
                                        </span>
                                        <span
                                            v-else
                                            class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800"
                                        >
                                            ○ Désactivé
                                        </span>
                                    </td>

                                    <td class="py-3.5 px-4 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button
                                                v-if="authStore.hasPermission('users.update') && (!isEmployeeOwner(emp) || authStore.isOwner)"
                                                @click="openEditEmployeeModal(emp)"
                                                class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition cursor-pointer"
                                                title="Modifier les accès, mot de passe ou code PIN"
                                            >
                                                ✏️ Modifier
                                            </button>
                                            <button
                                                v-if="authStore.hasPermission('users.delete') && !isEmployeeOwner(emp) && emp.id !== authStore.user?.id"
                                                @click="deleteEmployee(emp)"
                                                class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 transition cursor-pointer text-xs"
                                                title="Supprimer cet employé"
                                            >
                                                🗑️
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ONGLET 2 : BOUTIQUES / POINTS DE VENTE -->
            <div v-else class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div
                        v-for="st in stores"
                        :key="st.id"
                        class="bg-white p-5 rounded-2xl border shadow-xs flex flex-col justify-between space-y-4 transition"
                        :class="authStore.currentStore?.id === st.id ? 'border-sky-500 ring-2 ring-sky-500/20' : 'border-slate-200/80'"
                    >
                        <div class="space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h3 class="font-black text-slate-900 text-base">{{ st.name }}</h3>
                                        <span
                                            v-if="authStore.currentStore?.id === st.id"
                                            class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 text-[10px] font-black uppercase"
                                        >
                                            Active
                                        </span>
                                    </div>
                                    <span class="font-mono text-xs font-bold text-sky-600">Code : {{ st.code || 'ST-' + st.id }}</span>
                                </div>
                                <span
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="st.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
                                >
                                    {{ st.is_active ? 'Ouverte' : 'Inactive' }}
                                </span>
                            </div>

                            <div class="text-xs text-slate-500 space-y-1 pt-2 border-t border-slate-100">
                                <div>📞 {{ st.phone || 'Téléphone non défini' }}</div>
                                <div>📍 {{ st.address || 'Adresse non définie' }}</div>
                                <div>
                                    📦 Stock négatif :
                                    <strong :class="st.allow_negative_stock ? 'text-amber-600' : 'text-emerald-700'">
                                        {{ st.allow_negative_stock ? 'Autorisé' : 'Bloqué (Strict)' }}
                                    </strong>
                                </div>
                            </div>

                            <div class="flex items-center gap-4 pt-2 text-xs font-mono text-slate-600">
                                <span>👥 {{ st.users_count ?? 0 }} employé(s)</span>
                                <span>🧾 {{ st.sales_count ?? 0 }} vente(s)</span>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 pt-3 border-t border-slate-100">
                            <button
                                v-if="authStore.currentStore?.id !== st.id && st.is_active"
                                @click="switchActiveStore(st)"
                                class="flex-1 py-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white font-bold text-xs cursor-pointer transition"
                            >
                                Basculer sur cette boutique
                            </button>
                            <span
                                v-else-if="authStore.currentStore?.id === st.id"
                                class="flex-1 py-2 text-center rounded-xl bg-sky-50 text-sky-700 font-bold text-xs"
                            >
                                ✓ Boutique sélectionnée
                            </span>

                            <button
                                v-if="authStore.hasPermission('stores.update')"
                                @click="openEditStoreModal(st)"
                                class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs cursor-pointer transition"
                            >
                                ✏️
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL CRÉATION / MODIFICATION EMPLOYÉ -->
        <div v-if="showEmployeeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-xl w-full p-6 shadow-2xl space-y-4 max-h-[92vh] flex flex-col">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3 shrink-0">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">
                            {{ editingEmployee ? 'Modifier l’Employé' : 'Enregistrer un Employé' }}
                        </h3>
                        <p class="text-xs text-slate-400">
                            L’employé pourra se connecter immédiatement avec son e-mail/téléphone et son mot de passe ou son code PIN.
                        </p>
                    </div>
                    <button @click="showEmployeeModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <form @submit.prevent="saveEmployee" class="flex-1 overflow-y-auto space-y-4 pr-1">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Nom complet *</label>
                            <input
                                v-model="empForm.name"
                                required
                                type="text"
                                placeholder="Ex: Koffi Ahouansou"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Adresse E-mail (Connexion)</label>
                            <input
                                v-model="empForm.email"
                                type="email"
                                placeholder="koffi@quincaillerie.bj"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Téléphone</label>
                            <input
                                v-model="empForm.phone"
                                type="text"
                                placeholder="+229 97 00 00 00"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm font-mono outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>
                    </div>

                    <!-- Rôles (Sélection multiple possible) & Statut -->
                    <div class="space-y-3">
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <label class="block text-xs font-bold text-slate-600 uppercase">
                                    Rôle(s) attribué(s) *
                                </label>
                                <span class="text-[11px] text-slate-400">
                                    Cochez un ou plusieurs rôles (ex: Caissier + Magasinier)
                                </span>
                            </div>

                            <div
                                v-if="editingEmployee && isEmployeeOwner(editingEmployee)"
                                class="p-3 rounded-xl bg-indigo-50 border border-indigo-200 text-xs font-bold text-indigo-900"
                            >
                                👑 Propriétaire (Administrateur complet de l'entreprise)
                            </div>

                            <div v-else class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <label
                                    v-for="opt in assignableRoleOptions"
                                    :key="'role-opt-' + opt.value"
                                    class="p-3 rounded-xl border text-xs cursor-pointer transition flex items-start gap-2.5"
                                    :class="empForm.roles.includes(opt.value)
                                        ? 'bg-sky-50 border-sky-400 text-sky-950 shadow-2xs'
                                        : 'bg-white border-slate-200 text-slate-600 hover:border-slate-300'"
                                >
                                    <input
                                        type="checkbox"
                                        :value="opt.value"
                                        v-model="empForm.roles"
                                        class="mt-0.5 rounded text-sky-600 focus:ring-sky-500"
                                    />
                                    <div>
                                        <span class="font-bold block">{{ opt.icon }} {{ opt.label }}</span>
                                        <span class="text-[10px] text-slate-500 leading-tight block mt-0.5">{{ opt.shortDesc }}</span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Statut du compte</label>
                            <select
                                v-model="empForm.status"
                                :disabled="editingEmployee && isEmployeeOwner(editingEmployee)"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm font-semibold outline-none focus:ring-2 focus:ring-sky-500 disabled:bg-slate-100"
                            >
                                <option value="active">● Actif (Connexion autorisée)</option>
                                <option value="inactive">○ Désactivé (Accès bloqué)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Aperçu combiné des droits selon les rôles cochés -->
                    <div class="p-3 rounded-xl bg-sky-50/70 border border-sky-200/70 text-xs text-sky-900 space-y-1">
                        <strong class="block">
                            Droits sélectionnés ({{ selectedRolesSummary }}) :
                        </strong>
                        <span v-if="editingEmployee && isEmployeeOwner(editingEmployee)" class="block">
                            Accès complet Administrateur Entreprise sur toutes les boutiques, finances et paramètres.
                        </span>
                        <template v-else>
                            <span v-if="empForm.roles.length === 0" class="block text-rose-700 font-semibold">
                                Sélectionnez au moins un rôle ci-dessus.
                            </span>
                            <span v-if="empForm.roles.includes('manager')" class="block">
                                • <strong>Gérant</strong> : Pilotage complet de la boutique (Caisse, annulations, Stocks, Inventaires, Achats, Clients et marges).
                            </span>
                            <span v-if="empForm.roles.includes('cashier')" class="block">
                                • <strong>Caissier</strong> : Caisse POS, ouverture/clôture de caisse, clients et encaissement de dettes (sans coûts d'achat ni marges).
                            </span>
                            <span v-if="empForm.roles.includes('stock_keeper')" class="block">
                                • <strong>Magasinier</strong> : Stocks, ajustements motivés, Inventaires Physiques et réceptions Achats/Fournisseurs.
                            </span>
                            <span v-if="empForm.roles.includes('cashier') && empForm.roles.includes('stock_keeper') && !empForm.roles.includes('manager')" class="block text-violet-800 font-semibold pt-0.5">
                                ★ Profil polyvalent : cet employé verra les blocs Caisse et Stock sur son tableau de bord, tout en gardant les marges confidentielles.
                            </span>
                        </template>
                    </div>

                    <!-- Identifiants Mot de passe + Code PIN -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">
                                {{ editingEmployee ? 'Nouveau mot de passe (optionnel)' : 'Mot de passe initial *' }}
                            </label>
                            <input
                                v-model="empForm.password"
                                :required="!editingEmployee"
                                type="password"
                                minlength="6"
                                placeholder="Min. 6 caractères"
                                class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">
                                ⚡ Code PIN (4 à 6 chiffres)
                            </label>
                            <input
                                v-model="empForm.pin_code"
                                type="text"
                                inputmode="numeric"
                                maxlength="6"
                                placeholder="Ex: 1234"
                                class="w-full px-3.5 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-mono tracking-widest outline-none focus:ring-2 focus:ring-sky-500"
                            />
                            <p class="text-[10px] text-slate-400 mt-1">
                                Permet la connexion rapide via l'onglet « Caisse Express (PIN) ».
                            </p>
                        </div>
                    </div>

                    <!-- Boutiques affectées -->
                    <div class="space-y-2">
                        <label class="block text-xs font-bold text-slate-600 uppercase">Boutique(s) autorisée(s)</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <label
                                v-for="st in stores"
                                :key="'assign-' + st.id"
                                class="p-2.5 rounded-xl border text-xs flex items-center justify-between gap-2 cursor-pointer transition"
                                :class="empForm.store_ids.includes(st.id) ? 'bg-sky-50 border-sky-300 text-sky-900' : 'bg-white border-slate-200 text-slate-600'"
                            >
                                <div class="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        :value="st.id"
                                        v-model="empForm.store_ids"
                                        class="rounded text-sky-600 focus:ring-sky-500"
                                    />
                                    <span class="font-bold">{{ st.name }}</span>
                                </div>
                                <button
                                    v-if="empForm.store_ids.includes(st.id)"
                                    type="button"
                                    @click.prevent="empForm.default_store_id = st.id"
                                    class="text-[10px] px-1.5 py-0.5 rounded font-bold cursor-pointer"
                                    :class="empForm.default_store_id === st.id ? 'bg-sky-600 text-white' : 'bg-slate-200 text-slate-600'"
                                >
                                    {{ empForm.default_store_id === st.id ? '★ Défaut' : 'Définir défaut' }}
                                </button>
                            </label>
                        </div>
                    </div>

                    <div v-if="empFormError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                        {{ empFormError }}
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100 shrink-0">
                        <button
                            type="button"
                            @click="showEmployeeModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="savingEmployee"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold bg-sky-600 hover:bg-sky-500 text-white cursor-pointer shadow-md disabled:opacity-50"
                        >
                            {{ savingEmployee ? 'Enregistrement...' : (editingEmployee ? 'Enregistrer les modifications' : 'Créer le compte employé') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL CRÉATION / MODIFICATION BOUTIQUE -->
        <div v-if="showStoreModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-lg font-bold text-slate-900">
                        {{ editingStore ? 'Modifier la Boutique' : 'Nouvelle Boutique' }}
                    </h3>
                    <button @click="showStoreModal = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <form @submit.prevent="saveStore" class="space-y-3.5">
                    <div class="grid grid-cols-3 gap-3">
                        <div class="col-span-2">
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Nom de la boutique *</label>
                            <input
                                v-model="storeForm.name"
                                required
                                type="text"
                                placeholder="Ex: Quincaillerie Sainte Trinité — Annexe"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Code</label>
                            <input
                                v-model="storeForm.code"
                                type="text"
                                placeholder="BOUTIQUE-02"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm font-mono uppercase outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Téléphone</label>
                            <input
                                v-model="storeForm.phone"
                                type="text"
                                placeholder="+229 97 00 00 00"
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm font-mono outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Adresse</label>
                            <input
                                v-model="storeForm.address"
                                type="text"
                                placeholder="Quartier, ville..."
                                class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">En-tête Ticket de caisse</label>
                        <input
                            v-model="storeForm.receipt_header"
                            type="text"
                            placeholder="Nom affiché en haut du ticket thermique"
                            class="w-full px-3.5 py-2.5 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-sky-500"
                        />
                    </div>

                    <div class="flex flex-col gap-2 pt-1 text-xs">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" v-model="storeForm.allow_negative_stock" class="rounded text-sky-600" />
                            <span class="font-semibold text-slate-700">Autoriser la vente même si le stock atteint 0 (stock négatif)</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" v-model="storeForm.is_active" class="rounded text-sky-600" />
                            <span class="font-semibold text-slate-700">Boutique active et ouverte aux opérations</span>
                        </label>
                    </div>

                    <div v-if="storeFormError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
                        {{ storeFormError }}
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showStoreModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                            Annuler
                        </button>
                        <button
                            type="submit"
                            :disabled="savingStore"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold bg-sky-600 hover:bg-sky-500 text-white cursor-pointer shadow-md disabled:opacity-50"
                        >
                            {{ savingStore ? 'Enregistrement...' : 'Enregistrer' }}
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
const activeTab = ref('team');

const employees = ref([]);
const stores = ref([]);
const loadingEmployees = ref(false);

const teamFilters = reactive({
    role: '',
    status: '',
    search: '',
});

const roleFilterOptions = [
    { key: '', label: 'Tous' },
    { key: 'cashier', label: 'Caissiers' },
    { key: 'stock_keeper', label: 'Magasiniers' },
    { key: 'manager', label: 'Gérants' },
    { key: 'owner', label: 'Propriétaire' },
];

// Modal Employé
const showEmployeeModal = ref(false);
const editingEmployee = ref(null);
const savingEmployee = ref(false);
const empFormError = ref('');
const empForm = reactive({
    name: '',
    email: '',
    phone: '',
    password: '',
    pin_code: '',
    roles: ['cashier'],
    status: 'active',
    store_ids: [],
    default_store_id: null,
});

const assignableRoleOptions = computed(() => {
    const opts = [
        { value: 'cashier', icon: '🛒', label: 'Caissier', shortDesc: 'POS, caisse, encaissement dettes' },
        { value: 'stock_keeper', icon: '📦', label: 'Magasinier', shortDesc: 'Stock, inventaires, réceptions' },
    ];
    if (authStore.isOwner) {
        opts.push({ value: 'manager', icon: '👔', label: 'Gérant', shortDesc: 'Tout sur sa boutique + marges' });
    }
    return opts;
});

const selectedRolesSummary = computed(() => {
    if (editingEmployee.value && isEmployeeOwner(editingEmployee.value)) {
        return 'Propriétaire';
    }
    if (!empForm.roles.length) return 'Aucun rôle';
    return empForm.roles.map(getRoleLabel).join(' + ');
});

// Modal Boutique
const showStoreModal = ref(false);
const editingStore = ref(null);
const savingStore = ref(false);
const storeFormError = ref('');
const storeForm = reactive({
    name: '',
    code: '',
    phone: '',
    address: '',
    receipt_header: '',
    allow_negative_stock: false,
    is_active: true,
});

const activeEmployeesCount = computed(() => employees.value.filter(e => e.status === 'active').length);

const countByRole = (roleName) => {
    return employees.value.filter(e => e.roles?.some(r => r.name === roleName)).length;
};

const isEmployeeOwner = (emp) => {
    return emp.roles?.some(r => r.name === 'owner');
};

const fetchEmployees = async () => {
    if (!authStore.hasPermission('users.view')) return;
    loadingEmployees.value = true;
    try {
        const res = await api.get('/users', {
            params: {
                role: teamFilters.role || undefined,
                status: teamFilters.status || undefined,
                search: teamFilters.search || undefined,
            },
        });
        employees.value = res.data.data || [];
    } catch (e) {
        console.error('Erreur chargement équipe', e);
    } finally {
        loadingEmployees.value = false;
    }
};

const fetchStores = async () => {
    try {
        const res = await api.get('/stores');
        stores.value = res.data.data || [];
    } catch (e) {
        console.error('Erreur chargement boutiques', e);
    }
};

let searchTimer = null;
const handleSearchDebounce = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        fetchEmployees();
    }, 300);
};

// Actions Employé
const openCreateEmployeeModal = () => {
    editingEmployee.value = null;
    empForm.name = '';
    empForm.email = '';
    empForm.phone = '';
    empForm.password = '';
    empForm.pin_code = '';
    empForm.roles = ['cashier'];
    empForm.status = 'active';
    const defaultId = authStore.currentStore?.id || stores.value[0]?.id || null;
    empForm.store_ids = defaultId ? [defaultId] : [];
    empForm.default_store_id = defaultId;
    empFormError.value = '';
    showEmployeeModal.value = true;
};

const openEditEmployeeModal = (emp) => {
    editingEmployee.value = emp;
    empForm.name = emp.name;
    empForm.email = emp.email || '';
    empForm.phone = emp.phone || '';
    empForm.password = '';
    empForm.pin_code = '';
    const assigned = (emp.roles || []).map(r => r.name).filter(r => r !== 'owner');
    empForm.roles = assigned.length ? assigned : ['cashier'];
    empForm.status = emp.status || 'active';
    empForm.store_ids = (emp.stores || []).map(s => s.id);
    const def = (emp.stores || []).find(s => s.pivot?.is_default);
    empForm.default_store_id = def?.id || empForm.store_ids[0] || null;
    empFormError.value = '';
    showEmployeeModal.value = true;
};

const saveEmployee = async () => {
    empFormError.value = '';

    const isTargetOwner = editingEmployee.value && isEmployeeOwner(editingEmployee.value);
    if (!isTargetOwner && (!empForm.roles || empForm.roles.length === 0)) {
        empFormError.value = 'Veuillez cocher au moins un rôle pour cet employé.';
        return;
    }

    savingEmployee.value = true;
    try {
        const payload = {
            name: empForm.name,
            email: empForm.email || null,
            phone: empForm.phone || null,
            status: empForm.status,
            store_ids: empForm.store_ids,
            default_store_id: empForm.default_store_id,
        };
        if (!isTargetOwner) {
            payload.roles = empForm.roles;
        }
        if (empForm.password) {
            payload.password = empForm.password;
        }
        if (empForm.pin_code) {
            payload.pin_code = empForm.pin_code;
        }

        if (editingEmployee.value) {
            await api.put(`/users/${editingEmployee.value.id}`, payload);
        } else {
            await api.post('/users', payload);
        }

        showEmployeeModal.value = false;
        await fetchEmployees();
    } catch (err) {
        if (err.response?.data?.errors) {
            empFormError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            empFormError.value = err.response?.data?.message || 'Erreur lors de l’enregistrement.';
        }
    } finally {
        savingEmployee.value = false;
    }
};

const deleteEmployee = async (emp) => {
    if (!confirm(`Supprimer définitivement le compte de ${emp.name} ?`)) return;
    try {
        await api.delete(`/users/${emp.id}`);
        await fetchEmployees();
    } catch (err) {
        alert(err.response?.data?.message || 'Impossible de supprimer cet employé.');
    }
};

// Actions Boutique
const openCreateStoreModal = () => {
    editingStore.value = null;
    storeForm.name = '';
    storeForm.code = '';
    storeForm.phone = '';
    storeForm.address = '';
    storeForm.receipt_header = '';
    storeForm.allow_negative_stock = false;
    storeForm.is_active = true;
    storeFormError.value = '';
    showStoreModal.value = true;
};

const openEditStoreModal = (st) => {
    editingStore.value = st;
    storeForm.name = st.name;
    storeForm.code = st.code || '';
    storeForm.phone = st.phone || '';
    storeForm.address = st.address || '';
    storeForm.receipt_header = st.receipt_header || '';
    storeForm.allow_negative_stock = Boolean(st.allow_negative_stock);
    storeForm.is_active = Boolean(st.is_active);
    storeFormError.value = '';
    showStoreModal.value = true;
};

const saveStore = async () => {
    savingStore.value = true;
    storeFormError.value = '';
    try {
        if (editingStore.value) {
            await api.put(`/stores/${editingStore.value.id}`, storeForm);
        } else {
            await api.post('/stores', storeForm);
        }
        showStoreModal.value = false;
        await fetchStores();
        await authStore.fetchMe();
    } catch (err) {
        if (err.response?.data?.errors) {
            storeFormError.value = Object.values(err.response.data.errors).flat().join(' ');
        } else {
            storeFormError.value = err.response?.data?.message || 'Erreur lors de l’enregistrement de la boutique.';
        }
    } finally {
        savingStore.value = false;
    }
};

const switchActiveStore = async (st) => {
    try {
        await authStore.switchStore(st.id);
    } catch (e) {
        alert(e.response?.data?.message || 'Impossible de basculer sur cette boutique.');
    }
};

const getRoleLabel = (role) => {
    const map = {
        owner: 'Propriétaire',
        manager: 'Gérant',
        cashier: 'Caissier',
        stock_keeper: 'Magasinier',
    };
    return map[role] || role || 'Employé';
};

const getRoleBadgeClass = (role) => {
    const map = {
        owner: 'bg-indigo-100 text-indigo-800',
        manager: 'bg-sky-100 text-sky-800',
        cashier: 'bg-emerald-100 text-emerald-800',
        stock_keeper: 'bg-amber-100 text-amber-800',
    };
    return map[role] || 'bg-slate-100 text-slate-700';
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
    fetchStores();
    fetchEmployees();
});
</script>
