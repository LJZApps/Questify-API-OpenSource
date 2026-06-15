<script setup>
import { onMounted, ref } from 'vue';

const xpCurrent = 2340;
const xpNext = 3500;

const barWidth = ref(0);

onMounted(() => {
    // Start at 0 so the fill animates in via the CSS transition.
    requestAnimationFrame(() => {
        barWidth.value = Math.round((xpCurrent / xpNext) * 100);
    });
});

const prestigeTiers = [
    { label: 'Prestige I', reached: true },
    { label: 'Prestige II', reached: true },
    { label: 'Prestige III', reached: false },
];
</script>

<template>
    <div class="mx-auto flex max-w-2xl flex-col items-center gap-10 sm:flex-row sm:gap-12">
        <!-- Level badge -->
        <div class="relative shrink-0">
            <div class="absolute -inset-4 rounded-full bg-primary/15 blur-2xl" aria-hidden="true" />
            <div
                class="relative flex h-32 w-32 flex-col items-center justify-center rounded-full bg-elevated ring-2 ring-primary/50 shadow-lg shadow-black/40"
            >
                <span class="text-[10px] uppercase tracking-[0.2em] text-muted">Level</span>
                <span class="font-display text-5xl font-semibold text-primary">12</span>
            </div>
        </div>

        <div class="w-full space-y-6">
            <!-- XP bar -->
            <div class="space-y-2">
                <div class="flex items-baseline justify-between">
                    <span class="text-sm font-medium text-highlighted">Experience</span>
                    <span class="text-sm tabular-nums text-toned">{{ xpCurrent.toLocaleString('en-US') }} / {{ xpNext.toLocaleString('en-US') }} XP</span>
                </div>
                <div class="h-3 overflow-hidden rounded-full bg-accented ring-1 ring-accented">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-primary/60 via-primary to-gold-300 motion-safe:transition-[width] motion-safe:duration-1000 motion-safe:ease-out"
                        :style="{ width: `${barWidth}%` }"
                    />
                </div>
            </div>

            <!-- Prestige tiers -->
            <div class="flex flex-wrap items-center gap-2.5">
                <span
                    v-for="tier in prestigeTiers"
                    :key="tier.label"
                    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium ring-1"
                    :class="tier.reached
                        ? 'bg-primary/10 text-primary ring-primary/40'
                        : 'text-dimmed ring-accented'"
                >
                    <UIcon :name="tier.reached ? 'i-lucide-crown' : 'i-lucide-lock'" class="h-3 w-3" />
                    {{ tier.label }}
                </span>
            </div>

            <p class="text-sm leading-relaxed text-toned">
                Every completed quest earns XP. Levels turn long-term consistency into something you can see —
                and prestige tiers keep the climb going long after level caps.
            </p>
        </div>
    </div>
</template>
