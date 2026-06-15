<script setup>
import { computed, h } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import DefaultLayout from '../../layouts/DefaultLayout.vue';

defineOptions({
    layout: (_, page) => h(DefaultLayout, { subtitle: 'Account Security' }, () => page),
});

const props = defineProps({
    email: {
        type: String,
        default: '',
    },
    token: {
        type: String,
        default: '',
    },
    supportEmail: {
        type: String,
        default: '',
    },
    submitUrl: {
        type: String,
        required: true,
    },
});

const form = useForm({
    email: props.email,
    token: props.token,
    password: '',
    password_confirmation: '',
});

const firstError = computed(() => Object.values(form.errors)[0] ?? null);

const submit = () => {
    form.post(props.submitUrl);
};
</script>

<template>
    <Head title="Reset Password" />

    <UContainer class="flex justify-center py-16 sm:py-24">
        <div class="w-full max-w-md space-y-6">
            <div class="space-y-2 text-center">
                <h1 class="font-display text-2xl font-bold tracking-tight text-highlighted sm:text-3xl">Set a new password</h1>
                <p class="text-sm text-toned">
                    Choose a strong password for your Questify account. Active sessions will be signed out after the reset.
                </p>
            </div>

            <UCard :ui="{ body: 'space-y-5 p-6 sm:p-8' }">
                <UAlert
                    v-if="firstError"
                    color="error"
                    variant="soft"
                    title="Reset Failed"
                    :description="String(firstError)"
                />

                <form class="space-y-4" @submit.prevent="submit">
                    <UFormField label="Email" name="email" :error="form.errors.email">
                        <UInput v-model="form.email" type="email" size="lg" autocomplete="email" class="w-full" />
                    </UFormField>

                    <UFormField label="New Password" name="password" :error="form.errors.password">
                        <UInput v-model="form.password" type="password" size="lg" autocomplete="new-password" class="w-full" />
                    </UFormField>

                    <UFormField
                        label="Confirm Password"
                        name="password_confirmation"
                        :error="form.errors.password_confirmation"
                    >
                        <UInput
                            v-model="form.password_confirmation"
                            type="password"
                            size="lg"
                            autocomplete="new-password"
                            class="w-full"
                        />
                    </UFormField>

                    <UButton
                        type="submit"
                        color="primary"
                        size="lg"
                        :loading="form.processing"
                        :disabled="form.processing"
                        block
                    >
                        Save Password
                    </UButton>
                </form>
            </UCard>

            <p v-if="supportEmail" class="text-center text-sm text-toned">
                Didn't request this?
                <a :href="`mailto:${supportEmail}`" class="font-medium text-primary hover:underline">Contact support</a>
            </p>
        </div>
    </UContainer>
</template>
