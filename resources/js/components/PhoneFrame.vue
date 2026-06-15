<script setup>
defineProps({
    src: {
        type: String,
        default: '',
    },
});

const mockQuests = [
    { title: 'Morning workout', xp: 40, done: true },
    { title: 'Finish project draft', xp: 120, done: true },
    { title: 'Read 20 pages', xp: 35, done: false },
];
</script>

<template>
    <div
        class="relative mx-auto w-[17rem] rounded-[2.5rem] bg-gradient-to-b from-(--ui-border-accented) via-(--ui-border) to-(--ui-border-muted) p-px shadow-2xl shadow-black/60 sm:w-[19rem]"
    >
        <div class="overflow-hidden rounded-[calc(2.5rem-1px)] border-[6px] border-[#05060a] bg-muted">
            <img v-if="src" :src="src" alt="Questify app screenshot" class="block w-full" loading="lazy" />

            <!-- Stylized app mock until a real screenshot asset lands -->
            <div v-else class="aspect-[9/19] space-y-4 p-4 pt-8">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-[10px] uppercase tracking-widest text-muted">Adventurer</p>
                        <p class="font-display text-sm text-highlighted">Level 12</p>
                    </div>
                    <div class="flex items-center gap-1 rounded-full bg-primary/10 px-2.5 py-1 ring-1 ring-primary/30">
                        <UIcon name="i-lucide-coins" class="h-3 w-3 text-primary" />
                        <span class="text-xs font-semibold text-primary">1,240</span>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <div class="flex justify-between text-[10px] text-muted">
                        <span>XP</span>
                        <span>2,340 / 3,500</span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-accented">
                        <div class="h-full w-2/3 rounded-full bg-gradient-to-r from-primary/70 to-primary" />
                    </div>
                </div>

                <div class="space-y-2 pt-2">
                    <p class="text-[10px] uppercase tracking-widest text-muted">Today's quests</p>
                    <div
                        v-for="quest in mockQuests"
                        :key="quest.title"
                        class="flex items-center gap-2.5 rounded-lg bg-elevated p-2.5 ring-1 ring-default"
                    >
                        <span
                            class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full ring-1"
                            :class="quest.done ? 'bg-primary/20 ring-primary/50' : 'ring-accented'"
                        >
                            <UIcon v-if="quest.done" name="i-lucide-check" class="h-2.5 w-2.5 text-primary" />
                        </span>
                        <span class="flex-1 truncate text-xs" :class="quest.done ? 'text-muted line-through' : 'text-default'">
                            {{ quest.title }}
                        </span>
                        <span class="text-[10px] font-medium text-primary">+{{ quest.xp }} XP</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
