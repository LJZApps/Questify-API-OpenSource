<script setup>
import AppHeader from '../components/AppHeader.vue';
import AppFooter from '../components/AppFooter.vue';

defineProps({
    subtitle: {
        type: String,
        default: '',
    },
    links: {
        type: Array,
        default: () => [],
    },
    showCta: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <UApp>
        <div class="relative flex min-h-screen flex-col bg-default text-default font-sans selection:bg-primary/30 selection:text-highlighted">
            <!-- Ambient gold glow behind the hero area -->
            <div
                class="pointer-events-none absolute inset-x-0 top-0 h-[36rem]"
                style="background: radial-gradient(ellipse 60% 50% at 50% 0%, rgba(201, 168, 76, 0.07), transparent 70%)"
                aria-hidden="true"
            />

            <AppHeader :subtitle="subtitle" :links="links" :show-cta="showCta" />

            <main class="flex-1">
                <slot />
            </main>

            <AppFooter />
        </div>
    </UApp>
</template>
