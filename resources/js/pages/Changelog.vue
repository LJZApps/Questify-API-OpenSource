<script setup>
import { Head } from '@inertiajs/vue3';
import ItemCard from '../components/ItemCard.vue';
import { changelog } from '../data/changelog.js';

const sectionMeta = {
    added: { label: 'New Quests', icon: 'i-lucide-sparkles', class: 'text-primary' },
    changed: { label: 'Adjustments', icon: 'i-lucide-wrench', class: 'text-toned' },
    fixed: { label: 'Slain Bugs', icon: 'i-lucide-sword', class: 'text-error' },
};

const formatDate = (date) =>
    new Date(date).toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
</script>

<template>
    <Head title="Changelog – Questify" />

    <section class="py-16 sm:py-24">
        <UContainer class="max-w-3xl">
            <div class="mb-16 space-y-4 text-center">
                <h1 class="font-display text-3xl font-semibold tracking-tight text-highlighted sm:text-4xl">Quest Log</h1>
                <div class="mx-auto h-px w-24 bg-gradient-to-r from-transparent via-primary/60 to-transparent" aria-hidden="true" />
                <p class="mx-auto max-w-xl text-base text-toned sm:text-lg">
                    Every patch, every fix, every new quest — the full history of Questify.
                </p>
            </div>

            <ol class="relative space-y-12 border-l border-accented pl-8 sm:pl-10">
                <li v-for="entry in changelog" :key="entry.version" class="relative">
                    <!-- Timeline node -->
                    <span
                        class="absolute -left-8 top-2 flex h-3 w-3 -translate-x-1/2 items-center justify-center sm:-left-10"
                        aria-hidden="true"
                    >
                        <span class="absolute h-3 w-3 rounded-full bg-primary/30 blur-[2px]" />
                        <span class="relative h-2 w-2 rounded-full bg-primary" />
                    </span>

                    <ItemCard body-class="space-y-6 p-6 sm:p-8">
                        <header class="space-y-1.5">
                            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <h2 class="font-display text-2xl font-semibold text-primary sm:text-3xl">{{ entry.name }}</h2>
                                <span class="text-sm text-muted">v{{ entry.version }} · {{ formatDate(entry.date) }}</span>
                            </div>
                            <p class="text-sm leading-relaxed text-toned sm:text-base">{{ entry.tagline }}</p>
                        </header>

                        <div v-for="section in entry.sections" :key="section.type" class="space-y-2.5">
                            <h3
                                class="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest"
                                :class="sectionMeta[section.type].class"
                            >
                                <UIcon :name="sectionMeta[section.type].icon" class="h-3.5 w-3.5" />
                                {{ sectionMeta[section.type].label }}
                            </h3>
                            <ul class="space-y-1.5">
                                <li
                                    v-for="item in section.items"
                                    :key="item"
                                    class="flex gap-2.5 text-sm leading-relaxed text-default"
                                >
                                    <span class="mt-2 h-1 w-1 shrink-0 rounded-full bg-accented" aria-hidden="true" />
                                    {{ item }}
                                </li>
                            </ul>
                        </div>
                    </ItemCard>
                </li>
            </ol>
        </UContainer>
    </section>
</template>
