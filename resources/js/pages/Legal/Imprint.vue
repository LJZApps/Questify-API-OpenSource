<script setup>
import { h } from 'vue';
import { Head } from '@inertiajs/vue3';
import DefaultLayout from '../../layouts/DefaultLayout.vue';

defineOptions({
    layout: (_, page) => h(
        DefaultLayout,
        {
            subtitle: 'Legal',
            links: [{ label: 'Privacy', href: page.props.privacyUrl }],
        },
        () => page,
    ),
});

defineProps({
    homeUrl: {
        type: String,
        required: true,
    },
    privacyUrl: {
        type: String,
        required: true,
    },
    supportEmail: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <Head title="Questify Imprint" />

    <UContainer class="max-w-3xl py-16 sm:py-20">
        <article class="space-y-10">
            <header class="space-y-3">
                <UBadge color="primary" variant="subtle">Imprint</UBadge>
                <h1 class="font-display text-3xl font-bold tracking-tight text-highlighted sm:text-4xl">Imprint</h1>
                <p class="text-sm text-toned">Last updated: March 8, 2026</p>
            </header>

            <p class="leading-relaxed text-toned">
                This imprint provides the legally required provider and contact information for Questify.
            </p>

            <section class="space-y-3">
                <h2 class="text-xl font-semibold tracking-tight text-highlighted">1. Provider</h2>
                <p class="leading-relaxed text-toned">LJZ Apps</p>
                <p class="leading-relaxed text-toned">
                    Email:
                    <a :href="`mailto:${supportEmail}`" class="font-medium text-primary hover:underline">{{ supportEmail }}</a>
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-xl font-semibold tracking-tight text-highlighted">2. Liability for Content</h2>
                <p class="leading-relaxed text-toned">
                    We are responsible for our own content on these pages in accordance with applicable legal requirements.
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-xl font-semibold tracking-tight text-highlighted">3. Legal Inquiries</h2>
                <p class="leading-relaxed text-toned">
                    For formal requests, legal notices, or security-related concerns, please use
                    <a :href="`mailto:${supportEmail}`" class="font-medium text-primary hover:underline">{{ supportEmail }}</a>.
                </p>
            </section>

            <div class="flex flex-wrap items-center gap-3 border-t border-default pt-8">
                <UButton :to="privacyUrl" color="primary" variant="soft">Read the Privacy Policy</UButton>
                <UButton v-if="supportEmail" :to="`mailto:${supportEmail}`" color="neutral" variant="ghost">
                    Contact Support
                </UButton>
            </div>
        </article>
    </UContainer>
</template>
