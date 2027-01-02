<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { isAxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useSlowRequestHint } from '@/composables/useSlowRequestHint'
import { getLocale, setLocale, type Locale } from '@/i18n'
import { connectionErrorMessage } from '@/lib/errors'
import UserAvatar from '@/components/UserAvatar.vue'
import LoadingSpinner from '@/components/LoadingSpinner.vue'
import PasswordInput from '@/components/PasswordInput.vue'
import SegmentedControl from '@/components/SegmentedControl.vue'
import ExportDataCard from '@/components/ExportDataCard.vue'
import SessionsCard from '@/components/SessionsCard.vue'
import ShareCollectionCard from '@/components/ShareCollectionCard.vue'

const auth = useAuthStore()
const router = useRouter()
const { t } = useI18n()
const { isSlow: isProfileSlow, wrap: wrapProfile } = useSlowRequestHint()
const { isSlow: isPasswordSlow, wrap: wrapPassword } = useSlowRequestHint()

// Picking a language directly (both options always visible) instead of a
// single button that cycles through them - asked for directly, same
// SegmentedControl pattern already used in PequeDex. Language names shown
// in themselves (Español/English), not translated - conventional for a
// language switcher regardless of which one the reader currently
// understands.
const localeOptions = computed<{ value: Locale; label: string }[]>(() => [
  { value: 'es', label: 'Español' },
  { value: 'en', label: 'English' },
])
const locale = computed(() => getLocale())

function onSelectLocale(value: Locale) {
  setLocale(value)
}

const profileForm = reactive({
  name: '',
  email: '',
  current_password: '',
  bgg_username: '' as string | null,
  discoverable: false,
  share_activity: true,
  interaction_feedback_enabled: true,
})
// Cambiar el email pide la contraseña actual (ver UpdateProfileRequest).
const emailChanged = computed(() => !!auth.user && profileForm.email !== auth.user.email)
const profileErrors = ref<Record<string, string[]>>({})
const profileSubmitting = ref(false)
const profileSaved = ref(false)

const passwordForm = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
})
const passwordErrors = ref<Record<string, string[]>>({})
const passwordSubmitting = ref(false)
const passwordSaved = ref(false)

// Sin los datos de la cuenta no se enseña el formulario: salía en blanco y guardarlo borraba el
// usuario de BGG y volvía a poner las opciones de privacidad por defecto.
const userLoading = ref(false)

async function loadUser() {
  userLoading.value = true
  await auth.fetchCurrentUser()
  userLoading.value = false
}

onMounted(() => {
  if (!auth.user) loadUser()
})

// También puede llegar después (App.vue lo pide a la vez): se rellena en cuanto hay usuario, una
// sola vez, para no pisar lo que se esté escribiendo.
const filled = ref(false)
watch(
  () => auth.user,
  (user) => {
    if (!user || filled.value) return
    profileForm.name = user.name
    profileForm.email = user.email
    profileForm.bgg_username = user.bgg_username
    profileForm.discoverable = user.discoverable
    profileForm.share_activity = user.share_activity
    profileForm.interaction_feedback_enabled = user.interaction_feedback_enabled
    filled.value = true
  },
  { immediate: true },
)

async function onSubmitProfile() {
  profileErrors.value = {}
  profileSaved.value = false
  profileSubmitting.value = true

  try {
    const { current_password: currentPassword, ...rest } = profileForm
    await wrapProfile(
      auth.updateProfile(
        emailChanged.value ? { ...rest, current_password: currentPassword } : rest,
      ),
    )
    profileForm.current_password = ''
    profileSaved.value = true
  } catch (err) {
    if (isAxiosError(err) && err.response?.status === 422) {
      profileErrors.value = err.response.data.errors
    } else {
      profileErrors.value = {
        general: [connectionErrorMessage(err) ?? t('profile.genericError')],
      }
    }
  } finally {
    profileSubmitting.value = false
  }
}

// Borrar la cuenta: primero se muestra el aviso y el campo de contraseña, y solo entonces el botón
// definitivo (sin diálogos del navegador).
const deleting = ref(false)
const deletePassword = ref('')
const deleteError = ref('')
const deleteSubmitting = ref(false)

function onCancelDelete() {
  deleting.value = false
  deletePassword.value = ''
  deleteError.value = ''
}

async function onDeleteAccount() {
  deleteError.value = ''
  deleteSubmitting.value = true

  try {
    await auth.deleteAccount(deletePassword.value)
    router.push({ name: 'login' })
  } catch (err) {
    const errors =
      isAxiosError(err) && err.response?.status === 422 ? err.response.data.errors : null
    deleteError.value =
      errors?.current_password?.[0] ??
      connectionErrorMessage(err) ??
      t('profile.deleteAccountGenericError')
  } finally {
    deleteSubmitting.value = false
  }
}

async function onSubmitPassword() {
  passwordErrors.value = {}
  passwordSaved.value = false
  passwordSubmitting.value = true

  try {
    await wrapPassword(auth.updatePassword(passwordForm))
    passwordSaved.value = true
    passwordForm.current_password = ''
    passwordForm.password = ''
    passwordForm.password_confirmation = ''
  } catch (err) {
    if (isAxiosError(err) && err.response?.status === 422) {
      passwordErrors.value = err.response.data.errors
    } else {
      passwordErrors.value = {
        general: [connectionErrorMessage(err) ?? t('profile.passwordGenericError')],
      }
    }
  } finally {
    passwordSubmitting.value = false
  }
}
</script>

<template>
  <div class="profile">
    <h1>{{ $t('profile.title') }}</h1>

    <section class="card">
      <h2>{{ $t('profile.personalData') }}</h2>

      <div class="avatar-preview">
        <UserAvatar
          :name="profileForm.name || '?'"
          :avatar-url="auth.user?.avatar_url"
          :size="64"
        />
        <p class="avatar-hint">
          {{ $t('profile.avatarHint') }}
        </p>
      </div>

      <!-- Not part of the form below - applies instantly on click, same as
      it always has, unlike name/email/etc which wait for "Guardar". Moved
      here from the header nav (freed up room there - see App.vue's own
      comment) - login/register have no account yet to hold a preference,
      so they fall back to the browser's own language now instead (see
      i18n/index.ts), same pattern already used in PequeDex. -->
      <div class="language-row">
        <span class="language-label">{{ $t('profile.language') }}</span>
        <SegmentedControl
          :model-value="locale"
          :options="localeOptions"
          @update:model-value="onSelectLocale"
        />
      </div>

      <p v-if="!filled && userLoading" role="status" class="profile-loading">
        <LoadingSpinner :size="28" />
        {{ $t('common.loading') }}
      </p>
      <template v-else-if="!filled">
        <p role="alert" class="alert alert-error">{{ $t('common.loadError') }}</p>
        <button type="button" class="btn" @click="loadUser">{{ $t('common.retry') }}</button>
      </template>

      <form v-else class="form" @submit.prevent="onSubmitProfile">
        <div>
          <label for="name">{{ $t('profile.name') }}</label>
          <input id="name" v-model="profileForm.name" type="text" required autocomplete="name" />
          <p
            v-for="message in profileErrors.name"
            :key="message"
            role="alert"
            class="alert alert-error"
          >
            {{ message }}
          </p>
        </div>

        <div>
          <label for="email">{{ $t('profile.email') }}</label>
          <input
            id="email"
            v-model="profileForm.email"
            type="email"
            required
            autocomplete="email"
          />
          <p
            v-for="message in profileErrors.email"
            :key="message"
            role="alert"
            class="alert alert-error"
          >
            {{ message }}
          </p>
        </div>

        <div v-if="emailChanged">
          <label for="email_current_password">{{ $t('profile.currentPasswordForEmail') }}</label>
          <input
            id="email_current_password"
            v-model="profileForm.current_password"
            type="password"
            required
            autocomplete="current-password"
          />
          <p
            v-for="message in profileErrors.current_password"
            :key="message"
            role="alert"
            class="alert alert-error"
          >
            {{ message }}
          </p>
        </div>

        <div>
          <label for="bgg_username">{{ $t('profile.bggUsername') }}</label>
          <input id="bgg_username" v-model="profileForm.bgg_username" type="text" />
          <p
            v-for="message in profileErrors.bgg_username"
            :key="message"
            role="alert"
            class="alert alert-error"
          >
            {{ message }}
          </p>
        </div>

        <div>
          <label class="checkbox-label" for="discoverable">
            <input id="discoverable" v-model="profileForm.discoverable" type="checkbox" />
            {{ $t('profile.discoverable') }}
          </label>
          <p class="discoverable-hint">{{ $t('profile.discoverableHint') }}</p>
        </div>

        <div>
          <label class="checkbox-label" for="share_activity">
            <input id="share_activity" v-model="profileForm.share_activity" type="checkbox" />
            {{ $t('profile.shareActivity') }}
          </label>
          <p class="discoverable-hint">{{ $t('profile.shareActivityHint') }}</p>
        </div>

        <div>
          <label class="checkbox-label" for="interaction_feedback_enabled">
            <input
              id="interaction_feedback_enabled"
              v-model="profileForm.interaction_feedback_enabled"
              type="checkbox"
            />
            {{ $t('profile.interactionFeedback') }}
          </label>
          <p class="discoverable-hint">{{ $t('profile.interactionFeedbackHint') }}</p>
        </div>

        <p
          v-for="message in profileErrors.general"
          :key="message"
          role="alert"
          class="alert alert-error"
        >
          {{ message }}
        </p>
        <Transition name="save-pop">
          <p v-if="profileSaved" role="status" class="alert alert-success">
            {{ $t('profile.saved') }}
          </p>
        </Transition>

        <button v-press type="submit" class="btn btn-primary" :disabled="profileSubmitting">
          {{ profileSubmitting ? $t('common.saving') : $t('profile.save') }}
        </button>

        <p v-if="isProfileSlow" class="slow-request-hint">
          <LoadingSpinner :size="24" />
          {{ $t('common.coldStartHint') }}
        </p>
      </form>
    </section>

    <!-- Moved here from the primary nav (freed up room there, same reasoning
    as the language toggle above) - used mostly once, at the start, and
    occasionally after. The manual "add a game" form is a separate route
    entirely, linked from Dashboard/Picker themselves, not from here or the
    old nav item - unaffected by this move. -->
    <section class="card">
      <h2>{{ $t('profile.importBggTitle') }}</h2>
      <p class="import-bgg-hint">{{ $t('profile.importBggHint') }}</p>
      <RouterLink :to="{ name: 'import-bgg' }" class="btn btn-primary">
        {{ $t('nav.importBgg') }}
      </RouterLink>
    </section>

    <ShareCollectionCard />

    <section class="card">
      <h2>{{ $t('profile.changePassword') }}</h2>

      <form class="form" @submit.prevent="onSubmitPassword">
        <div>
          <label for="current_password">{{ $t('profile.currentPassword') }}</label>
          <PasswordInput
            id="current_password"
            v-model="passwordForm.current_password"
            required
            autocomplete="current-password"
          />
          <p
            v-for="message in passwordErrors.current_password"
            :key="message"
            role="alert"
            class="alert alert-error"
          >
            {{ message }}
          </p>
        </div>

        <div>
          <label for="new_password">{{ $t('profile.newPassword') }}</label>
          <PasswordInput
            id="new_password"
            v-model="passwordForm.password"
            required
            autocomplete="new-password"
          />
        </div>

        <div>
          <label for="new_password_confirmation">{{ $t('profile.newPasswordConfirmation') }}</label>
          <PasswordInput
            id="new_password_confirmation"
            v-model="passwordForm.password_confirmation"
            required
            autocomplete="new-password"
          />
          <p
            v-for="message in passwordErrors.password"
            :key="message"
            role="alert"
            class="alert alert-error"
          >
            {{ message }}
          </p>
        </div>

        <p
          v-for="message in passwordErrors.general"
          :key="message"
          role="alert"
          class="alert alert-error"
        >
          {{ message }}
        </p>
        <Transition name="save-pop">
          <p v-if="passwordSaved" role="status" class="alert alert-success">
            {{ $t('profile.passwordSaved') }}
          </p>
        </Transition>

        <button v-press type="submit" class="btn btn-primary" :disabled="passwordSubmitting">
          {{ passwordSubmitting ? $t('common.saving') : $t('profile.changePassword') }}
        </button>

        <p v-if="isPasswordSlow" class="slow-request-hint">
          <LoadingSpinner :size="24" />
          {{ $t('common.coldStartHint') }}
        </p>
      </form>
    </section>

    <SessionsCard />

    <ExportDataCard />

    <section class="card">
      <h2>{{ $t('profile.deleteAccount') }}</h2>
      <p>{{ $t('profile.deleteAccountHint') }}</p>

      <button v-if="!deleting" type="button" class="btn btn-danger" @click="deleting = true">
        {{ $t('profile.deleteAccount') }}
      </button>

      <form v-else class="form" @submit.prevent="onDeleteAccount">
        <div>
          <label for="delete_password">{{ $t('profile.currentPassword') }}</label>
          <PasswordInput
            id="delete_password"
            v-model="deletePassword"
            required
            autocomplete="current-password"
          />
        </div>
        <p v-if="deleteError" role="alert" class="alert alert-error">{{ deleteError }}</p>
        <div class="delete-actions">
          <button type="button" class="btn" :disabled="deleteSubmitting" @click="onCancelDelete">
            {{ $t('common.cancel') }}
          </button>
          <button type="submit" class="btn btn-danger" :disabled="deleteSubmitting">
            {{ deleteSubmitting ? $t('profile.deleting') : $t('profile.deleteAccountConfirm') }}
          </button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped>
/* The "guardado" banner used to just appear - a small pop-in reads as
   an actual confirmation happening, not text that was simply always
   there and became visible. */
.save-pop-enter-active {
  animation: save-pop-in 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
}

@keyframes save-pop-in {
  from {
    opacity: 0;
    transform: scale(0.92) translateY(-4px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .save-pop-enter-active {
    animation: none;
  }
}

.profile {
  max-width: 480px;
  margin: 0 auto;
  display: flex;
  flex-direction: column;
  gap: var(--space-6);
}

h1 {
  margin-bottom: var(--space-2);
}

.avatar-preview {
  display: flex;
  align-items: center;
  gap: var(--space-4);
  margin-bottom: var(--space-4);
}

.avatar-hint {
  font-size: 0.85rem;
  color: var(--color-text-muted);
}

/* Label above the control, not side-by-side - a 2-button grid reads
better stacked under its own label than squeezed next to it, same
layout PequeDex already uses for this. */
.language-row {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  margin-bottom: var(--space-4);
}

.language-label {
  font-weight: 500;
}

.import-bgg-hint {
  margin-bottom: var(--space-4);
  font-size: 0.85rem;
  color: var(--color-text-muted);
}

.checkbox-label {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.checkbox-label input {
  width: auto;
}

.discoverable-hint {
  margin-top: var(--space-1);
  font-size: 0.85rem;
  color: var(--color-text-muted);
}

h2 {
  margin-bottom: var(--space-4);
}

.delete-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--space-2);
}
</style>
