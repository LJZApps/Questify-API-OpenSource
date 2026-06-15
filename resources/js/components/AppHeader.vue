<script setup>
import { Link, usePage } from '@inertiajs/vue3';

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

const page = usePage();
const logoUrl = '/brand/questify-logo.png';
</script>

<template>
    <header class="sticky top-0 z-40 border-b border-default bg-default/85 backdrop-blur-xl">
        <UContainer class="flex items-center justify-between gap-4 py-3.5">
            <Link :href="page.props.homeUrl" class="flex items-center gap-2.5 transition-opacity hover:opacity-80">
                <img :src="logoUrl" alt="Questify logo" class="h-8 w-8 rounded-lg ring-1 ring-default" loading="lazy" />
                <span class="inline-flex flex-col text-left leading-tight">
                    <span class="font-display text-sm font-semibold tracking-wide text-highlighted">Questify</span>
                    <span v-if="subtitle" class="text-xs text-toned">{{ subtitle }}</span>
                </span>
            </Link>

            <nav class="flex items-center gap-1 sm:gap-2">
                <template v-for="link in links" :key="link.label">
                    <a
                        v-if="link.href?.startsWith('#')"
                        :href="link.href"
                        class="hidden rounded-lg px-3 py-1.5 text-sm font-medium text-toned transition-colors hover:text-highlighted sm:inline-block"
                    >
                        {{ link.label }}
                    </a>
                    <UButton
                        v-else
                        :to="link.href"
                        color="neutral"
                        variant="ghost"
                        size="sm"
                    >
                        {{ link.label }}
                    </UButton>
                </template>

                <UButton
                    v-if="showCta"
                    :to="page.props.downloadUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    color="primary"
                    size="sm"
                    class="ml-1 hidden sm:inline-flex"
                >
                    Get the App
                </UButton>
            </nav>
        </UContainer>
    </header>
</template>
