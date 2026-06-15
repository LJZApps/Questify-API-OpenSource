<script setup>
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const logoUrl = '/brand/questify-logo.png';
const currentYear = new Date().getFullYear();
</script>

<template>
    <footer class="border-t border-default">
        <UContainer class="flex flex-col items-center justify-between gap-4 py-10 sm:flex-row">
            <div class="flex items-center gap-2.5">
                <img :src="logoUrl" alt="Questify logo" class="h-6 w-6 rounded-md opacity-80" loading="lazy" />
                <p class="text-sm text-toned">© {{ currentYear }} LJZ Apps. All rights reserved.</p>
            </div>

            <nav class="flex items-center gap-6">
                <Link :href="page.props.homeUrl" class="text-sm text-toned transition-colors hover:text-highlighted">Home</Link>
                <Link :href="page.props.changelogUrl" class="text-sm text-toned transition-colors hover:text-highlighted">Changelog</Link>
                <Link :href="page.props.privacyUrl" class="text-sm text-toned transition-colors hover:text-highlighted">Privacy</Link>
                <Link :href="page.props.imprintUrl" class="text-sm text-toned transition-colors hover:text-highlighted">Imprint</Link>
                <a
                    v-if="page.props.supportEmail"
                    :href="`mailto:${page.props.supportEmail}`"
                    class="text-sm text-toned transition-colors hover:text-highlighted"
                >
                    Support
                </a>
            </nav>
        </UContainer>
    </footer>
</template>
