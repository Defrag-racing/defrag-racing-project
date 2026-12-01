<script>
    import MainLayout from '@/Layouts/MainLayout.vue'

    export default {
        layout: MainLayout,
    }
</script>

<script setup>
    import { Head, useForm } from '@inertiajs/vue3';
    import { computed, watch } from 'vue';
    import { t } from '@/utils/i18n';

    const props = defineProps({
        token: String,
        prize: Object,
        claim: Object,
        donateTargets: Array,
        crypto: Object,
    });

    const d = props.claim.details || {};

    const form = useForm({
        method: props.claim.method || '',
        holder: d.holder || '',
        iban: d.iban || '',
        bic: d.bic || '',
        revolut: d.revolut || '',
        coin: d.coin || 'USDT',
        network: d.network || 'TRC20',
        address: d.address || '',
        steam_login: d.steam_login || '',
        donate_target: props.claim.donate_target || '',
        note: d.note || '',
    });

    // A network that does not exist for the chosen coin would only come back
    // as an error, so switching the coin picks its first network.
    watch(() => form.coin, (coin) => {
        const networks = props.crypto[coin] || [];
        if (!networks.includes(form.network)) form.network = networks[0] || '';
    });

    const methods = computed(() => [
        { key: 'iban', label: t('Bank transfer (IBAN)') },
        { key: 'revolut', label: t('Revolut') },
        { key: 'crypto', label: t('Crypto') },
        { key: 'steam', label: t('Steam wallet') },
        { key: 'donate', label: t('Give it back') },
    ]);

    const donateLabels = computed(() => ({
        site: t('Website upkeep'),
        comps: t('Comps prize pool'),
        defraglive: t('DefragLive contest'),
        next_contest: t('Next DefragLive contest'),
    }));

    const source = computed(() => props.prize.kind === 'comps'
        ? t('Comps :title (:physics)', { title: props.prize.title, physics: props.prize.physics })
        : t('DefragLive contest: :title', { title: props.prize.title }));

    const settled = computed(() => props.claim.state === 'settled');
    const received = computed(() => props.claim.state === 'received');

    const submittedOn = computed(() => props.claim.submitted_at
        ? new Date(props.claim.submitted_at).toLocaleString()
        : '');

    const submit = () => {
        form.post(route('prize.claim.store', props.token), { preserveScroll: true });
    };

    const inputClass = 'w-full px-3 py-2 bg-black/40 border border-white/20 rounded-lg text-white text-sm focus:border-blue-500 focus:ring-1 focus:ring-blue-500 outline-none transition-colors';
    const labelClass = 'block text-sm font-medium text-white mb-1.5';
</script>

<template>
    <div>
        <Head :title="$t('Your prize')">
            <meta name="robots" content="noindex" />
        </Head>

        <div class="relative bg-gradient-to-b from-black/25 via-black/10 to-transparent pt-6 pb-12">
            <div class="max-w-2xl mx-auto px-4 sm:px-6">
                <div class="text-center mb-6">
                    <h1 class="text-2xl md:text-3xl font-black text-white mb-2">{{ $t('Your prize') }}</h1>
                    <p class="text-4xl font-black text-yellow-400 mb-2">{{ prize.amount }}</p>
                    <p class="text-gray-300">{{ source }}</p>
                    <p class="text-gray-400 text-sm mt-1">{{ $t('Won by :name', { name: prize.winner }) }}</p>
                </div>

                <div class="bg-black/40 rounded-2xl border border-white/10 shadow-2xl overflow-hidden">
                    <!-- Settled: nothing left to choose -->
                    <div v-if="settled" class="p-6 text-center">
                        <p class="text-lg font-bold text-green-400 mb-1">
                            {{ claim.settled_as === 'paid' ? $t('This prize is paid out.') : $t('This prize was given back. Thank you!') }}
                        </p>
                        <p class="text-gray-400 text-sm">{{ $t('There is nothing more to do here.') }}</p>
                    </div>

                    <form v-else @submit.prevent="submit" class="p-6 space-y-5">
                        <div v-if="received" class="p-3 bg-green-500/10 border border-green-500/30 rounded-lg text-sm text-green-300">
                            {{ $t('We received your details on :date. The admin pays out the prize by hand, so it can take a few days. You can change your details until then.', { date: submittedOn }) }}
                        </div>

                        <div>
                            <p :class="labelClass">{{ $t('How do you want to get your prize?') }}</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <label v-for="m in methods" :key="m.key"
                                    class="flex items-center gap-2 px-3 py-2.5 rounded-lg border cursor-pointer transition-colors text-sm"
                                    :class="form.method === m.key ? 'border-blue-500 bg-blue-500/15 text-white' : 'border-white/15 bg-white/5 text-gray-300 hover:bg-white/10'">
                                    <input type="radio" class="sr-only" :value="m.key" v-model="form.method" />
                                    <span class="w-3 h-3 rounded-full border shrink-0" :class="form.method === m.key ? 'bg-blue-500 border-blue-400' : 'border-gray-500'"></span>
                                    {{ m.label }}
                                </label>
                            </div>
                            <p v-if="form.errors.method" class="text-red-400 text-xs mt-1">{{ form.errors.method }}</p>
                        </div>

                        <!-- Bank transfer -->
                        <div v-if="form.method === 'iban'" class="space-y-3">
                            <div>
                                <label :class="labelClass">{{ $t('Account holder name') }}</label>
                                <input v-model="form.holder" type="text" :class="inputClass" autocomplete="name" />
                                <p v-if="form.errors.holder" class="text-red-400 text-xs mt-1">{{ form.errors.holder }}</p>
                            </div>
                            <div>
                                <label :class="labelClass">IBAN</label>
                                <input v-model="form.iban" type="text" :class="inputClass" placeholder="CZ65 0800 0000 1920 0014 5399" />
                                <p v-if="form.errors.iban" class="text-red-400 text-xs mt-1">{{ form.errors.iban }}</p>
                            </div>
                            <div>
                                <label :class="labelClass">{{ $t('BIC / SWIFT (optional)') }}</label>
                                <input v-model="form.bic" type="text" :class="inputClass" />
                                <p v-if="form.errors.bic" class="text-red-400 text-xs mt-1">{{ form.errors.bic }}</p>
                            </div>
                        </div>

                        <!-- Revolut -->
                        <div v-if="form.method === 'revolut'">
                            <label :class="labelClass">{{ $t('Revolut @username or phone number') }}</label>
                            <input v-model="form.revolut" type="text" :class="inputClass" placeholder="@username" />
                            <p v-if="form.errors.revolut" class="text-red-400 text-xs mt-1">{{ form.errors.revolut }}</p>
                        </div>

                        <!-- Crypto -->
                        <div v-if="form.method === 'crypto'" class="space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label :class="labelClass">{{ $t('Coin') }}</label>
                                    <select v-model="form.coin" :class="inputClass">
                                        <option v-for="(nets, coin) in crypto" :key="coin" :value="coin">{{ coin }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label :class="labelClass">{{ $t('Network') }}</label>
                                    <select v-model="form.network" :class="inputClass">
                                        <option v-for="net in crypto[form.coin]" :key="net" :value="net">{{ net }}</option>
                                    </select>
                                    <p v-if="form.errors.network" class="text-red-400 text-xs mt-1">{{ form.errors.network }}</p>
                                </div>
                            </div>
                            <div>
                                <label :class="labelClass">{{ $t('Wallet address') }}</label>
                                <input v-model="form.address" type="text" :class="inputClass" spellcheck="false" />
                                <p v-if="form.errors.address" class="text-red-400 text-xs mt-1">{{ form.errors.address }}</p>
                            </div>
                            <p class="p-3 bg-yellow-500/10 border border-yellow-500/30 rounded-lg text-sm text-yellow-200">
                                {{ $t('Check the network. Money sent on the wrong network is lost.') }}
                            </p>
                        </div>

                        <!-- Steam wallet -->
                        <div v-if="form.method === 'steam'" class="space-y-3">
                            <div>
                                <label :class="labelClass">{{ $t('Steam login name') }}</label>
                                <input v-model="form.steam_login" type="text" :class="inputClass" spellcheck="false" autocomplete="off" />
                                <p v-if="form.errors.steam_login" class="text-red-400 text-xs mt-1">{{ form.errors.steam_login }}</p>
                            </div>
                            <div class="p-3 bg-blue-500/10 border border-blue-500/20 rounded-lg text-sm text-gray-300 space-y-1.5">
                                <p>{{ $t('Type the name you use to sign in to Steam. Do not type the nickname on your Steam profile: you can change the nickname at any time, but the login name stays the same.') }}</p>
                                <p>{{ $t('A Steam wallet top-up goes through a reseller. About 10% of the prize goes to fees, so you get about :amount.', { amount: prize.steam_estimate }) }}</p>
                            </div>
                        </div>

                        <!-- Give it back -->
                        <div v-if="form.method === 'donate'">
                            <p :class="labelClass">{{ $t('Where should the prize go?') }}</p>
                            <div class="space-y-2">
                                <label v-for="target in donateTargets" :key="target"
                                    class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer text-sm transition-colors"
                                    :class="form.donate_target === target ? 'border-green-500 bg-green-500/15 text-white' : 'border-white/15 bg-white/5 text-gray-300 hover:bg-white/10'">
                                    <input type="radio" class="sr-only" :value="target" v-model="form.donate_target" />
                                    <span class="w-3 h-3 rounded-full border shrink-0" :class="form.donate_target === target ? 'bg-green-500 border-green-400' : 'border-gray-500'"></span>
                                    {{ donateLabels[target] }}
                                </label>
                            </div>
                            <p v-if="form.errors.donate_target" class="text-red-400 text-xs mt-1">{{ form.errors.donate_target }}</p>
                        </div>

                        <div v-if="form.method">
                            <label :class="labelClass">{{ $t('Message for the admin (optional)') }}</label>
                            <textarea v-model="form.note" rows="2" maxlength="500" :class="inputClass"></textarea>
                            <p v-if="form.errors.note" class="text-red-400 text-xs mt-1">{{ form.errors.note }}</p>
                        </div>

                        <button v-if="form.method" type="submit" :disabled="form.processing"
                            class="w-full px-6 py-2.5 bg-blue-600 hover:bg-blue-500 disabled:opacity-50 text-white font-bold rounded-lg transition-colors">
                            {{ received ? $t('Update my details') : $t('Send') }}
                        </button>

                        <p class="text-xs text-gray-500 text-center">{{ $t('This page is only for you. Do not share its address.') }}</p>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>
