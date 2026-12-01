<script>
    import MainLayout from '@/Layouts/MainLayout.vue'

    export default {
        layout: MainLayout,
    }
</script>

<script setup>
    import { Head, Link } from '@inertiajs/vue3';
    import { t } from '@/utils/i18n';

    defineProps({
        reports: Array,
    });

    const STATUS = {
        open: { label: 'Waiting for an admin', class: 'text-amber-300' },
        upheld: { label: 'Report accepted', class: 'text-emerald-300' },
        dismissed: { label: 'Report closed', class: 'text-gray-300' },
    };

    const statusOf = (s) => STATUS[s] ?? STATUS.open;

    const date = (iso) => (iso ? new Date(iso).toLocaleString() : '');
</script>

<template>
    <div>
        <Head :title="$t('My comps reports')" />

        <div class="relative bg-gradient-to-b from-black/25 via-black/10 to-transparent pt-6 pb-12">
            <div class="max-w-3xl mx-auto px-4 sm:px-6">
                <div class="mb-6">
                    <Link :href="route('comps.index')" class="text-sm text-gray-400 hover:text-white">&larr; {{ $t('Comps') }}</Link>
                    <h1 class="text-2xl md:text-3xl font-black text-white mt-2">{{ $t('My comps reports') }}</h1>
                    <p class="text-gray-400 text-sm mt-1">{{ $t('Reports you sent about comps demos, and what the admin answered.') }}</p>
                </div>

                <div v-if="!reports.length" class="bg-black/40 rounded-2xl border border-white/10 p-6 text-center text-gray-400">
                    {{ $t('You have not sent any reports yet.') }}
                </div>

                <div v-else class="space-y-3">
                    <div v-for="r in reports" :key="r.id" class="bg-black/40 rounded-2xl border border-white/10 p-5">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-2">
                            <span class="text-white font-bold break-all">{{ r.filename || $t('Demo') }}</span>
                            <span class="text-xs font-bold uppercase" :class="statusOf(r.status).class">{{ $t(statusOf(r.status).label) }}</span>
                        </div>
                        <p class="text-xs text-gray-400 mb-3">
                            <span v-if="r.comp">{{ r.comp }} · </span>{{ date(r.created_at) }}
                        </p>

                        <p class="text-xs uppercase font-semibold text-gray-400 mb-1">{{ $t('Your report') }}</p>
                        <p class="text-sm text-gray-200 whitespace-pre-line mb-3">{{ r.reason }}</p>

                        <template v-if="r.reply">
                            <p class="text-xs uppercase font-semibold text-blue-300 mb-1">{{ $t('Answer') }}</p>
                            <p class="text-sm text-white whitespace-pre-line p-3 bg-blue-500/10 border border-blue-500/20 rounded-lg">{{ r.reply }}</p>
                        </template>
                        <p v-else-if="r.status !== 'open'" class="text-sm text-gray-400">{{ $t('The admin closed this report without a message.') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
