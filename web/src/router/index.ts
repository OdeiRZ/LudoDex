import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { installViewTransitions } from '@/lib/viewTransition'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    guestOnly?: boolean
    /** Clave del título de la página; App.vue lo pone en el idioma activo. */
    titleKey?: string
  }
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  // Without this, every navigation (including router.back()) landed at
  // the top of the new page regardless - reported directly: editing a
  // game from partway down a long collection, then saving, lost the
  // scroll position entirely. savedPosition is only ever populated for
  // a popstate-driven navigation (the real back/forward buttons, or
  // router.back()/forward()/go() - never a plain router.push()), so
  // this only restores scroll for those, falling back to the top for
  // an ordinary forward navigation to a new page.
  scrollBehavior(to, from, savedPosition) {
    if (savedPosition) {
      return savedPosition
    }

    return { top: 0 }
  },
  routes: [
    {
      path: '/',
      name: 'dashboard',
      component: () => import('@/views/DashboardView.vue'),
      meta: { requiresAuth: true, titleKey: 'dashboard.title' },
    },
    {
      path: '/games/new',
      name: 'add-game',
      component: () => import('@/views/AddGameView.vue'),
      meta: { requiresAuth: true, titleKey: 'addGame.title' },
    },
    {
      path: '/games/:id/edit',
      name: 'edit-game',
      component: () => import('@/views/EditGameView.vue'),
      props: true,
      meta: { requiresAuth: true, titleKey: 'editGame.title' },
    },
    {
      path: '/picker',
      name: 'picker',
      component: () => import('@/views/PickerView.vue'),
      meta: { requiresAuth: true, titleKey: 'picker.title' },
    },
    {
      path: '/plays',
      name: 'plays',
      component: () => import('@/views/PlaysView.vue'),
      meta: { requiresAuth: true, titleKey: 'plays.title' },
    },
    {
      path: '/import',
      name: 'import-bgg',
      component: () => import('@/views/ImportBggView.vue'),
      meta: { requiresAuth: true, titleKey: 'importBgg.title' },
    },
    {
      path: '/profile',
      name: 'profile',
      component: () => import('@/views/ProfileView.vue'),
      meta: { requiresAuth: true, titleKey: 'profile.title' },
    },
    {
      path: '/friends',
      name: 'friends',
      component: () => import('@/views/FriendsView.vue'),
      meta: { requiresAuth: true, titleKey: 'friends.title' },
    },
    {
      // props as a function (not just `true`) since the route param
      // arrives as a string but the store/API expect a number - this is
      // the one place that conversion happens, instead of repeating
      // Number(...) throughout the view.
      path: '/friends/:friendId',
      name: 'friend-detail',
      component: () => import('@/views/FriendDetailView.vue'),
      props: (route) => ({ friendId: Number(route.params.friendId) }),
      meta: { requiresAuth: true, titleKey: 'friends.title' },
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginView.vue'),
      meta: { guestOnly: true, titleKey: 'auth.login.title' },
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('@/views/RegisterView.vue'),
      meta: { guestOnly: true, titleKey: 'auth.register.title' },
    },
    {
      path: '/forgot-password',
      name: 'forgot-password',
      component: () => import('@/views/ForgotPasswordView.vue'),
      meta: { guestOnly: true, titleKey: 'auth.forgotPassword.title' },
    },
    {
      // Deliberately not guestOnly: a reset link should work even if the
      // clicker is already logged in elsewhere (a second device, or an old
      // email opened out of habit), not silently bounce them away.
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('@/views/ResetPasswordView.vue'),
      meta: { titleKey: 'auth.resetPassword.title' },
    },
    {
      // Same reasoning as reset-password above: the verification link the
      // API redirects to (EmailVerificationController::verify()) has to
      // land here regardless of whether this browser still has a session.
      path: '/verify-email',
      name: 'verify-email',
      component: () => import('@/views/VerifyEmailView.vue'),
    },
    {
      // Colección compartida por enlace: pública, de solo lectura y sin sesión.
      path: '/c/:token',
      name: 'public-collection',
      component: () => import('@/views/PublicCollectionView.vue'),
    },
    {
      // Pública (sin sesión): la pantalla de consentimiento de Google y los correos
      // enlazan aquí.
      path: '/privacidad',
      name: 'privacy',
      component: () => import('@/views/PrivacyView.vue'),
      meta: { titleKey: 'privacy.title' },
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/views/NotFoundView.vue'),
      meta: { titleKey: 'notFound.title' },
    },
  ],
})

router.beforeEach((to) => {
  const auth = useAuthStore()

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    // Se recuerda adónde iba (p. ej. el enlace a un amigo) para volver ahí tras entrar.
    return to.fullPath === '/'
      ? { name: 'login' }
      : { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return { name: 'dashboard' }
  }
})

// Fundido entre pantallas (lib/viewTransition.ts). Después del guard de sesión:
// una redirección no llega a empezar ninguna transición.
installViewTransitions(router)

export default router
