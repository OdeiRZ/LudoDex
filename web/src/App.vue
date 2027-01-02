<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef, watch, watchEffect } from 'vue'
import { RouterLink, RouterView, START_LOCATION, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBggImportStore } from '@/stores/bggImport'
import { useFriendsStore } from '@/stores/friends'
import { prefetchBootstrap } from '@/lib/bootstrap'
import { i18n } from '@/i18n'
import { useToastStore } from '@/stores/toast'
import UserAvatar from '@/components/UserAvatar.vue'
import ThemeToggle from '@/components/ThemeToggle.vue'
import ToastNotification from '@/components/ToastNotification.vue'
import PoweredByBgg from '@/components/PoweredByBgg.vue'
import ScrollToTopButton from '@/components/ScrollToTopButton.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import { apiWaking } from '@/lib/apiWaking'
import { pageTitleOverride } from '@/composables/usePageTitle'

const auth = useAuthStore()
const friends = useFriendsStore()
const toast = useToastStore()
const router = useRouter()
const route = useRoute()

// A small brand gesture tied to real confirmations, not a decorative
// loop - the nav's own dice rolls briefly whenever a success toast fires
// (save, delete, block...), never on an error one. Toggling the class
// off and back on (rather than leaving it on) is what lets the same
// animation replay on a second success arriving before the first one's
// timing function finished.
const diceRolling = ref(false)
watch(
  () => (toast.type === 'success' ? toast.message : null),
  (message) => {
    if (!message) return
    diceRolling.value = false
    requestAnimationFrame(() => {
      diceRolling.value = true
    })
  },
)

// RouterLink's own router-link-exact-active only matches the 'friends'
// route itself, not 'friend-detail' (a friend's shared collection/plays,
// :friendId in the path) - without this, opening a friend's own page
// looked like leaving the Amigos section entirely in the nav, even
// though it's still part of it.
const isFriendsRoute = computed(() => route.name === 'friends' || route.name === 'friend-detail')

// Checked against MODE (not DEV) on purpose - Vitest also runs with
// DEV: true (its own mode is 'test', not 'production'), which would
// otherwise hide the banner under test too and break the tests that
// assert its presence.
const isDev = import.meta.env.MODE === 'development'

function onLogout() {
  auth.logout()
  router.push({ name: 'login' })
}

// Below 550px the primary nav hides behind this button instead of
// wrapping onto a second row - closes on navigation so it doesn't stay
// open over the next page.
const mobileMenuOpen = ref(false)
const hamburger = useTemplateRef('hamburger')

function onMobileMenuEscape() {
  mobileMenuOpen.value = false
  hamburger.value?.focus()
}

// El nombre de la página en la pestaña del navegador, en el historial y en el lector de pantalla:
// con "LudoDex" en todas no se distinguían.
watchEffect(() => {
  const title =
    pageTitleOverride.value ?? (route.meta.titleKey ? i18n.global.t(route.meta.titleKey) : null)
  document.title = title ? `${title} · LudoDex` : 'LudoDex'
})

const main = useTemplateRef('main')

// Lleva el foco al título de la página. Sin recarga de por medio, el foco se quedaba en el enlace
// pulsado (o se perdía con él): un lector de pantalla no decía que la página había cambiado.
function focusContent() {
  const target = main.value?.querySelector('h1') ?? main.value
  target?.setAttribute('tabindex', '-1')
  target?.focus({ preventScroll: true })
}

router.afterEach((to, from, failure) => {
  mobileMenuOpen.value = false

  if (!failure && from !== START_LOCATION && to.path !== from.path) {
    void nextTick(() => {
      if (!main.value?.contains(document.activeElement)) focusContent()
    })
  }

  // The badge otherwise only ever reflected whatever fetchAll() saw on the
  // very first load this session (login/reload, see the watcher below) -
  // a friend request arriving while already browsing never showed up until
  // an explicit page reload recreated the Pinia store from scratch (found
  // live). Cheap enough to call on every navigation: one GET, not the full
  // friends/blocks fetchAll().
  if (auth.isAuthenticated) {
    friends.refreshIncomingRequests()
  }
})

// A stored token survives a reload, but the user object it belongs to
// doesn't - without this, the header's name/avatar only ever appeared if
// the session happened to pass through a view that fetched it itself
// (previously only the dashboard did), staying blank on a reload/deep
// link landing anywhere else. Lives here, at the root, so it runs once
// regardless of which page that turns out to be.
onMounted(() => {
  if (auth.isAuthenticated && !auth.user) {
    auth.fetchCurrentUser()
  }
})

// Loaded here, not lazily in FriendsView.vue's own onMounted, so the nav
// badge below reflects pending incoming requests everywhere in the app -
// not just after having visited Amigos once already this session.
// FriendsView's own `if (!friends.loaded)` guard already skips a
// redundant second fetch once this has run.
//
// A watcher, not just the onMounted above: this component only ever
// mounts once for the whole app's lifetime, so onMounted alone would
// only cover a session that already had a token on page load (a reload,
// or a deep link) - a fresh login within the same session flips
// isAuthenticated from false to true without a remount, and would
// otherwise never trigger this at all (found testing live: the badge
// never appeared for an account logged into fresh, only after a reload).
// immediate: true folds the onMounted-equivalent initial check into the
// same watcher instead of needing both.
watch(
  () => auth.isAuthenticated,
  (isAuthenticated) => {
    if (isAuthenticated && !friends.loaded) {
      // Una sola petición para todo lo que se pide al abrir (usuario, colección,
      // catálogos, amigos...): empieza aquí, antes de que ninguna vista pida lo suyo,
      // y cada store recoge su parte (ver lib/bootstrap.ts).
      prefetchBootstrap()

      // Fire-and-forget: nothing here surfaces a fetch failure to the user,
      // and `loaded` stays false on failure - the next place that checks it
      // (this same watcher won't re-fire, but FriendsView's own guard will)
      // just retries. Without .catch(), a transient failure (offline, cold
      // start) becomes an unhandled rejection - same pattern as the service
      // worker registration in main.ts.
      friends.fetchAll().catch(() => {})
    }
  },
  { immediate: true },
)

// La importación de la colección de BGG avanza con cada sondeo (stores/bggImport.ts): se retoma al
// abrir la app, no solo al entrar en /import, y si termina en otra pantalla se avisa.
const bggImport = useBggImportStore()
watch(
  () => auth.isAuthenticated,
  (isAuthenticated) => {
    if (isAuthenticated) bggImport.resume()
  },
  { immediate: true },
)
watch(
  () => bggImport.phase,
  (now, before) => {
    if (before !== 'pending' || route.name === 'import-bgg') return
    const { t } = i18n.global
    if (now === 'completed') {
      const removed = bggImport.removedCount ?? 0
      toast.show(
        [
          t('importBgg.completed', { count: bggImport.importedCount }),
          ...(removed > 0 ? [t('importBgg.removedMissing', { count: removed }, removed)] : []),
        ].join(' '),
      )
    } else if (now === 'failed') {
      toast.show(bggImport.errorMessage ?? t('importBgg.genericFailedError'), 'error')
    }
  },
)

// Solo higiene/confirmación de email, no una puerta de acceso - un aviso
// corto en vez de bloquear nada. Un único sitio para toda la app, no por
// vista. Mismo patrón ya aplicado en MIRA_MarketLens.
const resendSubmitting = ref(false)
const resendMessage = ref<string | null>(null)

async function onResendVerification() {
  resendSubmitting.value = true
  try {
    resendMessage.value = await auth.resendVerificationEmail()
  } catch {
    // 429 (demasiados reenvíos), 5xx o sin red: antes no se veía nada.
    resendMessage.value = i18n.global.t('auth.verifyEmailBanner.resendError')
  } finally {
    resendSubmitting.value = false
  }
}
</script>

<template>
  <a href="#content" class="skip-link" @click.prevent="focusContent">{{
    $t('common.skipToContent')
  }}</a>

  <header>
    <RouterLink :to="{ name: 'dashboard' }" class="brand"
      ><span class="brand-dice" :class="{ roll: diceRolling }" aria-hidden="true">🎲</span>
      <span class="brand-name">LudoDex</span></RouterLink
    >

    <RouterLink
      v-if="auth.isAuthenticated && auth.user"
      :to="{ name: 'profile' }"
      class="mobile-avatar"
      :aria-label="$t('profile.title')"
    >
      <UserAvatar :name="auth.user.name" :avatar-url="auth.user.avatar_url" :size="24" />
    </RouterLink>

    <nav v-if="auth.isAuthenticated" class="primary-nav" :aria-label="$t('common.mainNavigation')">
      <RouterLink :to="{ name: 'dashboard' }">{{ $t('nav.collection') }}</RouterLink>
      <RouterLink :to="{ name: 'picker' }">{{ $t('nav.picker') }}</RouterLink>
      <RouterLink :to="{ name: 'plays' }">{{ $t('nav.plays') }}</RouterLink>
      <RouterLink
        :to="{ name: 'friends' }"
        class="nav-link-with-badge"
        :class="{ 'router-link-exact-active': isFriendsRoute }"
      >
        {{ $t('nav.friends') }}
        <template v-if="friends.incomingRequests.length > 0">
          <span class="nav-badge" aria-hidden="true" />
          <span class="sr-only">{{
            $t('nav.pendingRequests', { count: friends.incomingRequests.length })
          }}</span>
        </template>
      </RouterLink>
    </nav>

    <button
      v-if="auth.isAuthenticated"
      ref="hamburger"
      type="button"
      class="hamburger-btn"
      aria-controls="mobile-nav"
      @keydown.esc="onMobileMenuEscape"
      :aria-expanded="mobileMenuOpen"
      :aria-label="$t('common.menu')"
      @click="mobileMenuOpen = !mobileMenuOpen"
    >
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        aria-hidden="true"
      >
        <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
      </svg>
    </button>

    <nav
      v-if="auth.isAuthenticated && mobileMenuOpen"
      id="mobile-nav"
      class="mobile-nav"
      :aria-label="$t('common.mainNavigation')"
      @keydown.esc="onMobileMenuEscape"
    >
      <RouterLink :to="{ name: 'dashboard' }">{{ $t('nav.collection') }}</RouterLink>
      <RouterLink :to="{ name: 'picker' }">{{ $t('nav.picker') }}</RouterLink>
      <RouterLink :to="{ name: 'plays' }">{{ $t('nav.plays') }}</RouterLink>
      <RouterLink
        :to="{ name: 'friends' }"
        class="nav-link-with-badge"
        :class="{ 'router-link-exact-active': isFriendsRoute }"
      >
        {{ $t('nav.friends') }}
        <template v-if="friends.incomingRequests.length > 0">
          <span class="nav-badge" aria-hidden="true" />
          <span class="sr-only">{{
            $t('nav.pendingRequests', { count: friends.incomingRequests.length })
          }}</span>
        </template>
      </RouterLink>
    </nav>

    <div class="session">
      <template v-if="auth.isAuthenticated">
        <RouterLink
          v-if="auth.user"
          :to="{ name: 'profile' }"
          class="user-name"
          :aria-label="$t('profile.title')"
        >
          <UserAvatar :name="auth.user.name" :avatar-url="auth.user.avatar_url" :size="24" />
        </RouterLink>
        <ThemeToggle />
        <button
          type="button"
          class="btn logout-btn"
          :aria-label="$t('nav.logout')"
          @click="onLogout"
        >
          <svg
            class="logout-icon"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            aria-hidden="true"
          >
            <path
              stroke-linecap="round"
              stroke-linejoin="round"
              d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"
            />
            <path stroke-linecap="round" stroke-linejoin="round" d="M16 17l5-5-5-5" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12H9" />
          </svg>
          <span class="logout-text">{{ $t('nav.logout') }}</span>
        </button>
      </template>
      <template v-else>
        <ThemeToggle />
        <RouterLink :to="{ name: 'login' }" class="btn">{{ $t('nav.login') }}</RouterLink>
        <RouterLink :to="{ name: 'register' }" class="btn btn-primary">{{
          $t('nav.register')
        }}</RouterLink>
      </template>
    </div>
  </header>

  <div
    v-if="!isDev && auth.isAuthenticated && auth.user && !auth.user.email_verified_at"
    class="verify-banner alert alert-info"
  >
    <p v-if="resendMessage" role="status">{{ resendMessage }}</p>
    <p v-else>{{ $t('auth.verifyEmailBanner.notice', { email: auth.user.email }) }}</p>
    <button
      v-if="!resendMessage"
      type="button"
      class="btn"
      :disabled="resendSubmitting"
      @click="onResendVerification"
    >
      {{
        resendSubmitting
          ? $t('auth.verifyEmailBanner.sending')
          : $t('auth.verifyEmailBanner.resend')
      }}
    </button>
  </div>

  <!-- La API dormida tarda en contestar (lib/apiWaking.ts): sin esto la
       colección se queda en esqueletos medio minuto sin decir por qué. Neutro,
       no de error: solo pide esperar. -->
  <p v-if="apiWaking" class="api-waking" role="status">
    <LoadingSpinner :size="18" />
    {{ $t('common.apiWaking') }}
  </p>

  <main id="content" ref="main">
    <!-- Sin <Transition>: el cambio de pantalla lo anima el navegador
         (lib/viewTransition.ts), sin el instante en blanco del out-in. -->
    <RouterView />
  </main>

  <footer>
    <PoweredByBgg />
    <RouterLink :to="{ name: 'privacy' }" class="privacy-link">{{ $t('privacy.link') }}</RouterLink>
  </footer>

  <ToastNotification />
  <ScrollToTopButton />
</template>

<style scoped>
/* Fuera de la vista hasta que el foco llega a él, con el primer Tab. */
.skip-link {
  position: absolute;
  z-index: 60;
  top: var(--space-2);
  left: var(--space-2);
  padding: var(--space-2) var(--space-4);
  border-radius: var(--radius);
  background: var(--color-primary);
  color: #fff;
  font-weight: 600;
  transform: translateY(-200%);
}

.skip-link:focus {
  transform: none;
}

header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--space-4);
  padding-bottom: var(--space-4);
  margin-bottom: var(--space-6);
  border-bottom: 1px solid var(--color-border);
}

.api-waking {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin: 0 0 var(--space-4);
  padding: var(--space-2) var(--space-3);
  border: 1px solid var(--color-border);
  border-radius: var(--radius);
  background: var(--color-surface);
  color: var(--color-text);
  font-size: 0.88rem;
}

.verify-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--space-3);
  margin-bottom: var(--space-6);
}

.verify-banner p {
  margin: 0;
}

.brand {
  font-weight: 700;
  font-size: 1.25rem;
  color: var(--color-heading);
}

/* Opts out of the global a:hover/focus-visible growing underline
   (base.css) - a wordmark/logo link reads as a static brand mark, not
   body text inviting a click the way an underline usually signals. */
.brand:hover,
.brand:focus-visible {
  background-size: 0% 2px;
}

.brand-dice {
  display: inline-block;
  transform-origin: 50% 55%;
}

@keyframes brand-dice-roll {
  0% {
    transform: rotate(0deg) scale(1);
  }
  35% {
    transform: rotate(-18deg) scale(1.15);
  }
  65% {
    transform: rotate(12deg) scale(1.15);
  }
  100% {
    transform: rotate(0deg) scale(1);
  }
}

.brand-dice.roll {
  animation: brand-dice-roll 0.5s ease;
}

@media (prefers-reduced-motion: reduce) {
  .brand-dice.roll {
    animation: none;
  }
}

/* Hidden by default - only joins the dice on the header's left edge
below 650px, and stays there alone once the dice itself disappears at
550px (see both media queries below). */
.mobile-avatar {
  display: none;
}

/* Below this the header's own wrapping (brand/nav on one line, session
below) starts looking cramped - dropping the text next to the dice
keeps the brand mark itself without needing the full wordmark's width,
freeing up a bit more room for primary-nav next to it. Raised from
475px to 702px, then to 650px, once nav links made the row need this
room sooner. */
@media (max-width: 650px) {
  .brand-name {
    display: none;
  }
}

/* flex: 1 lets primary-nav claim whatever space is left between brand
and session on its row (whichever row that ends up being, given
header's own wrapping) - justify-content: center then centers the
links within that space instead of leaving them flush against
brand's edge, without touching how/when the row wraps. */
/* flex-wrap is the safety net for whatever width isn't covered by the
breakpoints above: if the 4 links ever don't fit in one row, they
split into two centered rows instead of a single link's own text
wrapping mid-phrase inside its box. */
.primary-nav {
  display: flex;
  flex: 1;
  flex-wrap: wrap;
  justify-content: center;
  gap: var(--space-2) var(--space-4);
  font-size: 0.9rem;
}

.primary-nav a {
  color: var(--color-text);
  font-weight: 500;
}

.primary-nav a.router-link-exact-active {
  color: var(--color-primary-hover);
}

/* Shared between .primary-nav and .mobile-nav's own "Amigos" link -
position: relative here, not on the nav itself, so the badge anchors to
just this one link's own box instead of the whole nav row. */
.nav-link-with-badge {
  position: relative;
}

.nav-badge {
  position: absolute;
  top: -2px;
  right: -8px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--color-accent);
}

/* margin-left: auto (rather than relying on the header's own
justify-content: space-between alone) is what keeps this flush to the
right edge once it no longer fits next to brand/primary-nav and wraps
onto its own line - space-between alone left a lone wrapped item at the
row's start (the left edge) instead, since there's nothing else on that
line to distribute space against. */
.session {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  margin-left: auto;
}

/* Avatar only, no name text next to it (asked for directly - the nav row
kept needing its own "hide the name below Xpx" breakpoint pushed wider
every time a new link joined primary-nav, most recently 800px -> 872px
for a 5th link (Amigos); dropping the name unconditionally retires that
breakpoint instead of raising it again next time. The avatar (still a
link to the profile) and the name itself sitting in Mi perfil are enough
to identify the account without repeating it here. */
.user-name {
  display: flex;
  align-items: center;
  color: var(--color-text-muted);
  font-size: 0.9rem;
  white-space: nowrap;
}

/* Hidden by default - only shown below 550px, where it replaces
.primary-nav entirely instead of letting the 4 links wrap onto a
second row. */
.hamburger-btn {
  display: none;
}

.mobile-nav {
  display: none;
}

@media (max-width: 550px) {
  /* At a real 366px phone (the narrowest reported so far) even just the
  dice by itself is one more thing competing for room in an already
  tight header - the nav links matter more here, and still link back to
  the collection the same as the dice would have. Raised from 366px to
  580px once a 4th nav link (Partidas) made the row need this room
  sooner, then unified into this same breakpoint since both ended up
  needing (almost) the same width anyway. */
  .brand {
    display: none;
  }

  .primary-nav {
    display: none;
  }

  .hamburger-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    padding: 0;
    background: none;
    border: 1px solid var(--color-border-strong);
    border-radius: var(--radius);
    color: var(--color-text);
  }

  .hamburger-btn svg {
    width: 20px;
    height: 20px;
  }

  .mobile-nav {
    display: flex;
    flex-direction: column;
    width: 100%;
    order: 10;
    gap: var(--space-2);
    padding-top: var(--space-2);
    border-top: 1px solid var(--color-border);
  }

  .mobile-nav a {
    padding: var(--space-2) var(--space-3);
    color: var(--color-text);
    font-weight: 500;
  }

  .mobile-nav a.router-link-exact-active {
    color: var(--color-primary-hover);
    background: var(--color-surface-hover);
    border-radius: var(--radius);
  }
}

/* The avatar moves in to sit next to the dice (dice first, then avatar)
from the same width the wordmark itself drops (650px), rather than
waiting until the dice disappears too at 550px - both icons anchor the
header's left edge together for that whole range. Placed after
.user-name's own base rule (not before it) so this override actually
wins the cascade at equal specificity - the same class defined later
in source order always beats an earlier one when neither has more
specificity, media query or not. */
@media (max-width: 650px) {
  .mobile-avatar {
    display: flex;
  }

  /* Moved to .mobile-avatar on the header's left edge instead - showing
  it here too would duplicate the same avatar on both sides. */
  .user-name {
    display: none;
  }
}

.logout-icon {
  display: none;
  width: 18px;
  height: 18px;
}

/* Swaps "Cerrar sesión" for just its icon once the row gets tight enough
that every bit of width matters. */
@media (max-width: 735px) {
  .logout-text {
    display: none;
  }

  .logout-icon {
    display: block;
  }

  .logout-btn {
    padding-left: var(--space-2);
    padding-right: var(--space-2);
  }
}

footer {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: var(--space-3);
  padding: var(--space-6) 0 var(--space-4);
  margin-top: var(--space-6);
  border-top: 1px solid var(--color-border);
}

.privacy-link {
  color: var(--color-text-muted);
  font-size: 0.85rem;
}
</style>
