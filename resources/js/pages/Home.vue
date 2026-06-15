<script setup>
import { h } from 'vue';
import { Head } from '@inertiajs/vue3';
import DefaultLayout from '../layouts/DefaultLayout.vue';
import PageSection from '../components/PageSection.vue';
import ItemCard from '../components/ItemCard.vue';
import PhoneFrame from '../components/PhoneFrame.vue';
import LevelTeaser from '../components/LevelTeaser.vue';

defineOptions({
    layout: (_, page) => h(
        DefaultLayout,
        {
            links: [
                { label: 'Features', href: '#features' },
                { label: 'Leveling', href: '#leveling' },
                { label: 'FAQ', href: '#faq' },
            ],
            showCta: true,
        },
        () => page,
    ),
});

defineProps({
    privacyUrl: {
        type: String,
        required: true,
    },
    imprintUrl: {
        type: String,
        required: true,
    },
    downloadUrl: {
        type: String,
        required: true,
    },
    supportEmail: {
        type: String,
        default: '',
    },
});

const playBadgeUrl = '/brand/google-play-badge.png';

const scrollTo = (id) => {
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
};

const features = [
    {
        icon: 'i-lucide-list-checks',
        title: 'Quests & Tasks',
        description: 'Structure priorities with clear quests, deadlines, and daily execution. Transform overwhelming to-do lists into actionable steps.',
    },
    {
        icon: 'i-lucide-flame',
        title: 'Habits & Streaks',
        description: 'Strengthen routines with consistent streaks instead of short-term motivation. Build a chain of success you won\'t want to break.',
    },
    {
        icon: 'i-lucide-gauge',
        title: 'XP & Leveling',
        description: 'Visualize progress via XP, levels, and a clear momentum feedback loop that keeps you moving.',
    },
    {
        icon: 'i-lucide-refresh-cw',
        title: 'Cloud Sync',
        description: 'Account-based sync keeps your quests, progress, and streaks safe and available across devices.',
    },
];

const faqItems = [
    {
        label: 'Is Questify free?',
        content: 'Yes, completely free. No hidden basic fees or premium subscriptions required to use the core features.',
    },
    {
        label: 'Which devices are supported?',
        content: 'Questify is available for Android via the Google Play Store, with an iOS release arriving very soon.',
    },
    {
        label: 'Is my data synced?',
        content: 'Yes. With a free account, your quests, progress, and streaks are reliably synced to the cloud.',
    },
    {
        label: 'How does the RPG system work?',
        content: 'Completed quests generate XP. This allows you to visibly level up over time, building a continuous feedback loop that maintains momentum.',
    },
    {
        label: 'Is Questify available on iOS?',
        content: 'An iOS version is in final development and launching very soon. It is already feature-complete and on par with the Android app.',
    },
];
</script>

<template>
    <Head title="Questify – Turn your goals into quests" />

    <!-- Hero -->
    <section class="py-20 sm:py-28">
        <UContainer class="grid max-w-5xl items-center gap-14 lg:grid-cols-[1.2fr_1fr]">
            <div class="flex flex-col items-center text-center lg:items-start lg:text-left">
                <h1 class="mb-6 font-display text-4xl font-bold leading-tight tracking-tight text-highlighted sm:text-5xl lg:text-6xl">
                    Turn your goals into <span class="text-primary">quests.</span>
                </h1>

                <p class="mb-10 max-w-2xl text-lg leading-relaxed text-toned sm:text-xl">
                    A modern RPG productivity app combining focus, habits, and progress.
                    Less friction, more execution, visible momentum – every single day.
                </p>

                <div class="flex flex-col items-center gap-3 sm:flex-row">
                    <a
                        :href="downloadUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="transition-opacity hover:opacity-85"
                    >
                        <img :src="playBadgeUrl" alt="Get it on Google Play" class="h-16 w-auto" />
                    </a>
                    <UButton color="neutral" variant="ghost" size="xl" @click="scrollTo('features')">
                        Explore Features
                    </UButton>
                </div>

                <div class="mt-8 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-sm text-toned lg:justify-start">
                    <span class="flex items-center gap-1.5">
                        <UIcon name="i-lucide-check-circle-2" class="h-4 w-4 text-primary" />
                        Available now on Android
                    </span>
                    <span class="flex items-center gap-1.5">
                        <UIcon name="i-lucide-apple" class="h-4 w-4" />
                        iOS coming soon
                    </span>
                </div>
            </div>

            <PhoneFrame class="hidden lg:block" />
        </UContainer>
    </section>

    <!-- Features -->
    <PageSection
        id="features"
        title="Engineered for execution."
        description="Everything you need to maintain consistency without the overhead."
        container-class="max-w-5xl"
    >
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <ItemCard v-for="feature in features" :key="feature.title" body-class="space-y-4 p-6 sm:p-8">
                <div class="inline-flex items-center justify-center rounded-xl bg-primary/10 p-3 text-primary ring-1 ring-primary/30">
                    <UIcon :name="feature.icon" class="h-5 w-5" />
                </div>
                <div class="space-y-2">
                    <h3 class="text-lg font-semibold tracking-tight text-highlighted">{{ feature.title }}</h3>
                    <p class="text-sm leading-relaxed text-toned sm:text-base">{{ feature.description }}</p>
                </div>
            </ItemCard>
        </div>
    </PageSection>

    <!-- Leveling -->
    <PageSection
        id="leveling"
        title="Progress you can see."
        description="XP, levels, and prestige tiers turn daily consistency into a visible journey."
        container-class="max-w-4xl"
    >
        <LevelTeaser />
    </PageSection>

    <!-- FAQ -->
    <PageSection
        id="faq"
        title="Frequently asked questions"
        description="Everything you need to know about Questify."
        container-class="max-w-3xl"
    >
        <UAccordion :items="faqItems" trailing-icon="i-lucide-chevron-down" />
    </PageSection>

    <!-- CTA -->
    <section class="pb-20 pt-4 sm:pb-28">
        <UContainer class="max-w-4xl">
            <div class="rounded-xl bg-primary/5 px-6 py-14 text-center ring-1 ring-primary/20 sm:px-12 sm:py-16">
                <div class="mx-auto flex max-w-xl flex-col items-center gap-5">
                    <h2 class="text-2xl font-semibold tracking-tight text-highlighted sm:text-3xl">
                        Ready to level up your productivity?
                    </h2>
                    <p class="text-base leading-relaxed text-toned sm:text-lg">
                        Start today with a system that makes progress measurable and consistency effortless.
                    </p>
                    <a
                        :href="downloadUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-2 transition-opacity hover:opacity-85"
                    >
                        <img :src="playBadgeUrl" alt="Get it on Google Play" class="h-16 w-auto" />
                    </a>
                </div>
            </div>
        </UContainer>
    </section>
</template>
