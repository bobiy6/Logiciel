<script setup>
import { usePage } from '@inertiajs/vue3';
import { Camera, PenLine, ShieldCheck, Ticket, Wrench } from '@lucide/vue';

const page = usePage();
const points = [
    { icon: Ticket, text: 'Tickets, devis et factures au même endroit' },
    { icon: Camera, text: "Photos et état de l'appareil dès le dépôt" },
    { icon: PenLine, text: 'Signature du client sur tablette' },
    { icon: ShieldCheck, text: 'Conforme aux règles belges et françaises' },
];
</script>

<template>
    <div class="flex min-h-screen bg-white">
        <!-- Panneau de présentation -->
        <div class="relative hidden w-1/2 overflow-hidden bg-slate-950 lg:flex lg:flex-col lg:justify-between xl:w-[55%]">
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_top_left,var(--color-brand-600)_0%,transparent_55%)] opacity-60" />
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_bottom_right,var(--color-brand-800)_0%,transparent_50%)] opacity-70" />
            <div class="absolute inset-0 bg-[linear-gradient(to_right,rgb(255_255_255/0.04)_1px,transparent_1px),linear-gradient(to_bottom,rgb(255_255_255/0.04)_1px,transparent_1px)] bg-[size:48px_48px]" />

            <div class="relative flex items-center gap-3 p-12">
                <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-white/10 text-white ring-1 ring-white/20 backdrop-blur">
                    <Wrench class="h-6 w-6" />
                </div>
                <span class="text-xl font-bold tracking-tight text-white">{{ page.props.app.name }}</span>
            </div>

            <div class="relative max-w-xl p-12">
                <h2 class="text-4xl leading-tight font-bold tracking-tight text-white">Le logiciel de gestion des ateliers de réparation.</h2>
                <p class="mt-4 text-lg text-slate-300">Du dépôt de l'appareil à la facture, suivez chaque réparation simplement.</p>
                <ul class="mt-10 space-y-4">
                    <li v-for="p in points" :key="p.text" class="flex items-center gap-3 text-slate-200">
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 ring-1 ring-white/10"><component :is="p.icon" class="h-[18px] w-[18px] text-brand-300" /></span>
                        {{ p.text }}
                    </li>
                </ul>
            </div>

            <div class="relative p-12 text-sm text-slate-500">Belgique · France</div>
        </div>

        <!-- Formulaire -->
        <div class="flex flex-1 items-center justify-center px-6 py-12 sm:px-12">
            <div class="w-full max-w-sm">
                <div class="mb-10 flex items-center gap-3 lg:hidden">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white"><Wrench class="h-5 w-5" /></div>
                    <span class="text-xl font-bold tracking-tight text-slate-900">{{ page.props.app.name }}</span>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
