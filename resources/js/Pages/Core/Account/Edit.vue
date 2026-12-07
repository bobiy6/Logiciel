<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { Check, KeyRound, Palette, UserCog } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import FormSection from '../../../Components/FormSection.vue';

const props = defineProps({ account: { type: Object, required: true }, themes: { type: Object, required: true } });

// Couleurs fixes des aperçus (indépendantes du thème actif).
const previews = {
    light: { page: '#f8fafc', side: '#020617', card: '#ffffff', line: '#e2e8f0', text: '#0f172a', desc: 'Fond clair, tuiles de couleur. Idéal en magasin bien éclairé.' },
    anthracite: { page: '#1c2433', side: '#121a26', card: '#263043', line: '#33405a', text: '#e2e8f0', desc: 'Gris foncé doux, reposant pour les yeux en atelier.' },
    night: { page: '#1d2440', side: '#151a31', card: '#273052', line: '#36406a', text: '#e0e7ff', desc: 'Bleu profond, contraste confortable le soir.' },
};
const tiles = ['#4f46e5', '#059669', '#d97706', '#0284c7'];

const profile = useForm({ name: props.account.name, theme: props.account.theme });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });

function chooseTheme(key) {
    if (profile.theme === key) return;
    profile.theme = key;
    profile.put(route('account.update'), { preserveScroll: true });
}
function savePassword() {
    password.put(route('account.password'), { preserveScroll: true, onSuccess: () => password.reset() });
}
</script>

<template>
    <Head title="Mon compte" />
    <PageHeader title="Mon compte" :subtitle="account.email" :icon="UserCog" />

    <FormSection title="Couleur de l'interface" description="Le thème s'applique à tout le logiciel, uniquement pour votre compte. Le portail client et les impressions restent clairs.">
        <div class="grid gap-4 sm:grid-cols-3" role="radiogroup" aria-label="Thème">
            <button
                v-for="(label, key) in themes"
                :key="key"
                type="button"
                role="radio"
                :aria-checked="profile.theme === key"
                class="group overflow-hidden rounded-xl text-left ring-1 transition hover:shadow-md"
                :class="profile.theme === key ? 'ring-2 ring-brand-500' : 'ring-slate-200 hover:ring-slate-300'"
                :disabled="profile.processing"
                @click="chooseTheme(key)"
            >
                <div class="flex h-28" :style="{ background: previews[key].page }">
                    <div class="w-10 shrink-0 space-y-1.5 p-2" :style="{ background: previews[key].side }">
                        <div v-for="i in 4" :key="i" class="h-1.5 rounded-full" :style="{ background: i === 1 ? '#6366f1' : 'rgba(255,255,255,.18)' }" />
                    </div>
                    <div class="flex-1 space-y-2 p-2.5">
                        <div class="grid grid-cols-4 gap-1.5">
                            <div v-for="c in tiles" :key="c" class="h-7 rounded-md" :style="{ background: c }" />
                        </div>
                        <div class="h-12 rounded-md p-1.5" :style="{ background: previews[key].card, boxShadow: `inset 0 0 0 1px ${previews[key].line}` }">
                            <div class="h-1.5 w-1/2 rounded-full" :style="{ background: previews[key].text, opacity: 0.7 }" />
                            <div class="mt-1.5 h-1.5 w-3/4 rounded-full" :style="{ background: previews[key].line }" />
                            <div class="mt-1.5 h-1.5 w-2/3 rounded-full" :style="{ background: previews[key].line }" />
                        </div>
                    </div>
                </div>
                <div class="flex items-start gap-3 border-t border-slate-100 bg-white p-3">
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-semibold text-slate-900">{{ label }}</div>
                        <div class="mt-0.5 text-xs text-slate-500">{{ previews[key].desc }}</div>
                    </div>
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full" :class="profile.theme === key ? 'bg-brand-600 text-white' : 'ring-1 ring-slate-300'">
                        <Check v-if="profile.theme === key" class="h-3.5 w-3.5" />
                    </span>
                </div>
            </button>
        </div>
        <p v-if="profile.errors.theme" class="mt-2 text-sm text-red-600">{{ profile.errors.theme }}</p>
        <p class="mt-3 flex items-center gap-1.5 text-xs text-slate-500"><Palette class="h-3.5 w-3.5" /> Le choix est enregistré immédiatement.</p>
    </FormSection>

    <form @submit.prevent="profile.put(route('account.update'), { preserveScroll: true })">
        <FormSection title="Profil" description="Nom affiché dans le logiciel, sur les tickets et dans le journal.">
            <TextInput id="name" v-model="profile.name" label="Nom" required :error="profile.errors.name" />
            <div class="mt-5 flex justify-end">
                <button type="submit" class="btn-primary" :disabled="profile.processing">Enregistrer</button>
            </div>
        </FormSection>
    </form>

    <form @submit.prevent="savePassword">
        <FormSection title="Mot de passe" description="Saisissez votre mot de passe actuel puis le nouveau (au moins 8 caractères).">
            <div class="space-y-5">
                <TextInput id="current_password" v-model="password.current_password" label="Mot de passe actuel" type="password" autocomplete="current-password" required :error="password.errors.current_password" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <TextInput id="password" v-model="password.password" label="Nouveau mot de passe" type="password" autocomplete="new-password" required :error="password.errors.password" />
                    <TextInput id="password_confirmation" v-model="password.password_confirmation" label="Confirmation" type="password" autocomplete="new-password" required />
                </div>
            </div>
            <div class="mt-5 flex justify-end">
                <button type="submit" class="btn-primary" :disabled="password.processing"><KeyRound class="h-4 w-4" /> Changer le mot de passe</button>
            </div>
        </FormSection>
    </form>
</template>
