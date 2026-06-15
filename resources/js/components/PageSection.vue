<script setup>
defineProps({
    id: {
        type: String,
        default: undefined,
    },
    title: {
        type: String,
        default: '',
    },
    description: {
        type: String,
        default: '',
    },
    containerClass: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <section :id="id" class="scroll-mt-20 py-16 sm:py-24">
        <UContainer :class="containerClass">
            <div v-if="title" class="mb-12 space-y-4 text-center">
                <h2 class="font-display text-2xl font-semibold tracking-tight text-highlighted sm:text-3xl">{{ title }}</h2>
                <div class="mx-auto h-px w-24 bg-gradient-to-r from-transparent via-primary/60 to-transparent" aria-hidden="true" />
                <p v-if="description" class="mx-auto max-w-2xl text-base text-toned sm:text-lg">{{ description }}</p>
            </div>

            <slot />
        </UContainer>
    </section>
</template>
