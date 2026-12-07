import { createRouter, createWebHistory } from 'vue-router';
import LoginView from '../views/LoginView.vue';
import RegisterView from '../views/RegisterView.vue';
import DashboardView from '../views/DashboardView.vue';
import ProductsView from '../views/ProductsView.vue';
import StockView from '../views/StockView.vue';
import InventoryView from '../views/InventoryView.vue';
import PosView from '../views/PosView.vue';
import CashSessionsView from '../views/CashSessionsView.vue';
import CustomersView from '../views/CustomersView.vue';
import PurchasesView from '../views/PurchasesView.vue';
import TeamStoresView from '../views/TeamStoresView.vue';

const routes = [
    {
        path: '/',
        redirect: '/dashboard',
    },
    {
        path: '/login',
        name: 'login',
        component: LoginView,
        meta: { guestOnly: true },
    },
    {
        path: '/register',
        name: 'register',
        component: RegisterView,
        meta: { guestOnly: true },
    },
    {
        path: '/dashboard',
        name: 'dashboard',
        component: DashboardView,
        meta: { requiresAuth: true },
    },
    {
        path: '/products',
        name: 'products',
        component: ProductsView,
        meta: { requiresAuth: true },
    },
    {
        path: '/stock',
        name: 'stock',
        component: StockView,
        meta: { requiresAuth: true },
    },
    {
        path: '/inventories',
        name: 'inventories',
        component: InventoryView,
        meta: { requiresAuth: true },
    },
    {
        path: '/pos',
        name: 'pos',
        component: PosView,
        meta: { requiresAuth: true },
    },
    {
        path: '/cash-sessions',
        name: 'cash-sessions',
        component: CashSessionsView,
        meta: { requiresAuth: true },
    },
    {
        path: '/customers',
        name: 'customers',
        component: CustomersView,
        meta: { requiresAuth: true },
    },
    {
        path: '/purchases',
        name: 'purchases',
        component: PurchasesView,
        meta: { requiresAuth: true },
    },
    {
        path: '/team',
        name: 'team',
        component: TeamStoresView,
        meta: { requiresAuth: true },
    },
    {
        path: '/:pathMatch(.*)*',
        redirect: '/dashboard',
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach((to, from, next) => {
    const token = localStorage.getItem('eyescomp_token');

    if (to.meta.requiresAuth && !token) {
        return next({ name: 'login' });
    }

    if (to.meta.guestOnly && token) {
        return next({ name: 'dashboard' });
    }

    next();
});

export default router;
