<script setup>
defineProps({
    bodyClass: {
        type: String,
        default: 'p-6 sm:p-8',
    },
});
</script>

<template>
    <div
        class="group rounded-xl bg-gradient-to-b from-primary/25 via-(--ui-border-accented) to-(--ui-border) p-px shadow-lg shadow-black/40 transition-shadow hover:shadow-xl hover:shadow-black/50"
    >
        <div
            class="h-full rounded-[calc(var(--radius-xl)-1px)] bg-elevated ring-0 ring-primary/35 transition-shadow group-hover:ring-1"
            :class="bodyClass"
        >
            <slot />
        </div>
    </div>
</template>
