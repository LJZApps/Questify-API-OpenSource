<script setup>
import { h } from 'vue';
import { Head } from '@inertiajs/vue3';
import DefaultLayout from '../../layouts/DefaultLayout.vue';

defineOptions({
    layout: (_, page) => h(
        DefaultLayout,
        {
            subtitle: 'Legal',
            links: [{ label: 'Imprint', href: page.props.imprintUrl }],
        },
        () => page,
    ),
});

defineProps({
    homeUrl: {
        type: String,
        required: true,
    },
    imprintUrl: {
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
    <Head title="Questify Privacy Policy" />

    <UContainer class="max-w-3xl py-16 sm:py-20">
        <article class="space-y-10">
            <header class="space-y-3">
                <UBadge color="primary" variant="subtle">Privacy Policy</UBadge>
                <h1 class="font-display text-3xl font-bold tracking-tight text-highlighted sm:text-4xl">Privacy Policy</h1>
                <p class="text-sm text-toned">Last updated: March 8, 2026</p>
            </header>

            <p class="leading-relaxed text-toned">
                This Privacy Policy transparently describes which personal data we process, why we need it,
                and how we ensure the security of your information.
            </p>

            <section class="space-y-3">
                <h2 class="text-xl font-semibold tracking-tight text-highlighted">1. Who We Are</h2>
                <p class="leading-relaxed text-toned">Data controller: LJZ Apps</p>
                <p class="leading-relaxed text-toned">
                    Contact:
                    <a :href="`mailto:${supportEmail}`" class="font-medium text-primary hover:underline">{{ supportEmail }}</a>
                </p>
            </section>

            <section class="space-y-3">
                <h2 class="text-xl font-semibold tracking-tight text-highlighted">2. Data We Process</h2>
                <ul class="list-disc space-y-2 pl-5 leading-relaxed text-toned">
                    <li>Account data such as name, email, and authentication identifiers.</li>
                    <li>Security-relevant signals for detecting and preventing abuse.</li>
                    <li>Technical metadata for stability, operation, and protection of services.</li>
                </ul>
            </section>

            <section class="space-y-3">
                <h2 class="text-xl font-semibold tracking-tight text-highlighted">3. Why We Process Data</h2>
                <ul class="list-disc space-y-2 pl-5 leading-relaxed text-toned">
                    <li>Provision of account access and core functionality.</li>
                    <li>Securing accounts and analyzing suspicious activities.</li>
                    <li>Fulfillment of legal obligations.</li>
                </ul>
            </section>

            <section class="space-y-3">
                <h2 class="text-xl font-semibold tracking-tight text-highlighted">4. Contact & Requests</h2>
                <p class="leading-relaxed text-toned">
                    For privacy requests, information requests, or support, you can reach us at
                    <a :href="`mailto:${supportEmail}`" class="font-medium text-primary hover:underline">{{ supportEmail }}</a>.
                </p>
            </section>

            <div class="flex flex-wrap items-center gap-3 border-t border-default pt-8">
                <UButton :to="imprintUrl" color="primary" variant="soft">View the Imprint</UButton>
                <UButton v-if="supportEmail" :to="`mailto:${supportEmail}`" color="neutral" variant="ghost">
                    Contact Support
                </UButton>
            </div>
        </article>
    </UContainer>
</template>
