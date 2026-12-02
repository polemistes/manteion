<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { FlaskConical } from '@lucide/vue';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import PasswordField from '@/components/PasswordField.vue';
import Button from '@/components/ui/Button.vue';
import TextField from '@/components/ui/TextField.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import { login, privacyNotice } from '@/routes';
import { store } from '@/routes/register';

defineOptions({ layout: GuestLayout });

const { t } = useI18n();

// Text fields keep their own state (see .ai/rules/js.md).
const name = ref('');
const username = ref('');
const email = ref('');
</script>

<template>
    <Head :title="t('auth.register.title')" />

    <h1 class="font-display text-title-1">{{ t('auth.register.title') }}</h1>
    <p class="mt-1 text-body text-ink-muted">{{ t('auth.register.lede') }}</p>

    <Form
        v-bind="store.form()"
        class="mt-6 flex flex-col gap-4"
        #default="{ errors, processing }"
    >
        <TextField
            v-model="name"
            name="name"
            :label="t('auth.register.name')"
            :hint="t('auth.register.nameHint')"
            :error="errors.name"
            autocomplete="name"
            required
            autofocus
        />
        <TextField
            v-model="username"
            name="username"
            :label="t('auth.register.username')"
            :hint="t('auth.register.usernameHint')"
            :error="errors.username"
            autocomplete="username"
            autocapitalize="none"
            spellcheck="false"
            required
        />
        <TextField
            v-model="email"
            name="email"
            type="email"
            :label="t('auth.register.email')"
            :error="errors.email"
            autocomplete="email"
            required
        />
        <PasswordField
            name="password"
            :label="t('auth.register.password')"
            :hint="t('common.passphraseHint')"
            :error="errors.password"
            autocomplete="new-password"
            required
        />
        <PasswordField
            name="password_confirmation"
            :label="t('auth.register.passwordConfirmation')"
            :error="errors.password_confirmation"
            autocomplete="new-password"
            required
        />
        <!-- Told where people commit, and not dismissible: the site looks
             finished, and it is not. Informing, nothing to accept (the
             owner's choice, 2026-12-02); it stands in for the layout's
             dismissible notice on this page. -->
        <div>
            <p
                class="flex gap-2 rounded-md bg-surface-2 p-3 text-meta text-ink-muted"
            >
                <FlaskConical
                    :size="16"
                    :stroke-width="2"
                    class="mt-px shrink-0"
                    aria-hidden="true"
                />
                <span>
                    <strong class="font-semibold text-ink">{{
                        t('ui.alphaTitle')
                    }}</strong>
                    {{ t('ui.alphaLong') }}
                </span>
            </p>
            <i18n-t
                keypath="auth.register.privacy"
                tag="p"
                scope="global"
                class="mt-3 text-meta text-ink-muted"
            >
                <template #link>
                    <!-- A new tab, so what is typed here stays. -->
                    <a
                        :href="privacyNotice().url"
                        target="_blank"
                        rel="noopener"
                        class="font-semibold text-ink underline underline-offset-2"
                        >{{ t('privacyNotice.link') }}</a
                    >
                </template>
            </i18n-t>
        </div>
        <Button
            type="submit"
            variant="primary"
            size="lg"
            block
            :disabled="processing"
        >
            {{
                processing
                    ? t('auth.register.submitting')
                    : t('auth.register.submit')
            }}
        </Button>
    </Form>

    <p class="mt-6 text-center text-label text-ink-muted">
        {{ t('auth.register.haveAccount') }}
        <Link
            :href="login().url"
            class="font-semibold text-ink underline underline-offset-2"
            >{{ t('auth.register.logIn') }}</Link
        >
    </p>
</template>
