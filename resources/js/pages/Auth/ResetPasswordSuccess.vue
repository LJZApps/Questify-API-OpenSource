<script setup>
import { h } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import DefaultLayout from '../../layouts/DefaultLayout.vue';

defineOptions({
    layout: (_, page) => h(DefaultLayout, { subtitle: 'Account Security' }, () => page),
});

defineProps({
    supportEmail: {
        type: String,
        default: '',
    },
    appUrl: {
        type: String,
        required: true,
    },
});

const page = usePage();
</script>

<template>
    <Head title="Password Changed" />

    <UContainer class="flex justify-center py-16 sm:py-24">
        <div class="w-full max-w-md space-y-6">
            <UCard :ui="{ body: 'flex flex-col items-center gap-5 p-6 text-center sm:p-8' }">
                <div class="inline-flex rounded-full bg-primary/10 p-3.5 text-primary ring-1 ring-primary/20">
                    <UIcon name="i-lucide-check" class="h-7 w-7" />
                </div>

                <div class="space-y-2">
                    <h1 class="font-display text-2xl font-bold tracking-tight text-highlighted sm:text-3xl">Password changed</h1>
                    <p class="text-sm leading-relaxed text-toned">
                        Your account is now secured with the new password. Open Questify and log in again — all previous
                        sessions were signed out.
                    </p>
                </div>

                <div class="flex w-full flex-col gap-2 pt-2">
                    <UButton :to="appUrl" color="primary" size="lg" block>Open App</UButton>
                    <UButton :to="page.props.homeUrl" color="neutral" variant="soft" size="lg" block>Go to Home</UButton>
                </div>
            </UCard>

            <p v-if="supportEmail" class="text-center text-sm text-toned">
                Didn't make this change?
                <a :href="`mailto:${supportEmail}`" class="font-medium text-primary hover:underline">Contact support immediately</a>
            </p>
        </div>
    </UContainer>
</template>
