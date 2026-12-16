import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { safeRedirectPath } from '@/utils/security'

const HomeView = () => import('@/views/HomeView.vue')
const CategoryView = () => import('@/views/CategoryView.vue')
const BookDetailView = () => import('@/views/BookDetailView.vue')
const AuthView = () => import('@/views/AuthView.vue')
const ProfileView = () => import('@/views/ProfileView.vue')
const CheckoutView = () => import('@/views/CheckoutView.vue')

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  scrollBehavior(to) {
    if (to.hash) {
      return { el: to.hash, behavior: 'smooth' }
    }
    return { top: 0 }
  },
  routes: [
    {
      path: '/',
      name: 'home',
      component: HomeView,
      meta: { title: 'مكتبة دار القاضي للإصدارات القانونية' },
    },
    {
      path: '/category/:id?/:subId?',
      alias: ['/books'],
      name: 'category',
      component: CategoryView,
      meta: { title: 'الأقسام القانونية | مكتبة دار القاضي' },
    },
    {
      path: '/book/:id',
      name: 'book-detail',
      component: BookDetailView,
      meta: { title: 'تفاصيل الكتاب | مكتبة دار القاضي' },
    },
    {
      path: '/auth',
      name: 'auth',
      component: AuthView,
      meta: { title: 'تسجيل الدخول وإنشاء حساب | مكتبة دار القاضي', guestOnly: true },
    },
    {
      path: '/profile',
      name: 'profile',
      component: ProfileView,
      meta: { title: 'حسابي | مكتبة دار القاضي', requiresAuth: true },
    },
    {
      path: '/checkout',
      name: 'checkout',
      component: CheckoutView,
      meta: { title: 'إتمام الطلب | مكتبة دار القاضي' },
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: '/',
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  if (!auth.initialized) {
    await auth.initializeSession()
  }
  if (to.meta?.title) {
    document.title = to.meta.title
  }
  if (to.meta?.requiresAuth && !auth.isAuthenticated) {
    return {
      name: 'auth',
      query: { mode: 'login', redirect: safeRedirectPath(to.fullPath, '/profile') },
    }
  }
  if (to.meta?.guestOnly && auth.isAuthenticated) {
    return { name: 'profile' }
  }
  return true
})

export default router
