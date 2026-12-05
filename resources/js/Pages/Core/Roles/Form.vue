<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import { Lock, ShieldCheck } from '@lucide/vue';
import { useAuth } from '../../../Composables/useAuth';

const props = defineProps({ role: { type: Object, default: null }, modules: { type: Object, required: true } });
const { can } = useAuth();
const editing = computed(() => !!props.role);
const readOnly = computed(() => props.role?.is_system || (editing.value ? !can('roles.update') : !can('roles.create')));

const form = useForm({
    label: props.role?.label ?? '',
    description: props.role?.description ?? '',
    permissions: props.role?.permissions ?? [],
});

const groups = computed(() => {
    const out = {};
    for (const [key, mod] of Object.entries(props.modules)) {
        (out[mod.group] ??= []).push({ key, ...mod });
    }
    return out;
});

const moduleNames = (mod) => Object.keys(mod.actions).map((a) => `${mod.key}.${a}`);
const allChecked = (mod) => moduleNames(mod).every((p) => form.permissions.includes(p));
function toggleModule(mod) {
    const names = moduleNames(mod);
    form.permissions = allChecked(mod)
        ? form.permissions.filter((p) => !names.includes(p))
        : [...new Set([...form.permissions, ...names])];
}

const countIn = (mods) => mods.reduce((n, m) => n + moduleNames(m).filter((p) => form.permissions.includes(p)).length, 0);
const totalIn = (mods) => mods.reduce((n, m) => n + moduleNames(m).length, 0);

const submit = () => (editing.value ? form.put(route('roles.update', props.role.id)) : form.post(route('roles.store')));
</script>

<template>
    <Head :title="editing ? role.label : 'Nouveau grade'" />
    <PageHeader :title="editing ? `Grade ${role.label}` : 'Nouveau grade'" :icon="ShieldCheck"
        :subtitle="role?.is_system ? null : 'Cochez les droits accordés à ce grade, module par module.'" />

    <div v-if="role?.is_system" class="mb-6 flex items-start gap-3 rounded-xl bg-brand-50 p-4 text-sm text-brand-800 ring-1 ring-brand-600/20">
        <Lock class="mt-0.5 h-5 w-5 shrink-0 text-brand-500" />
        Le grade Manager a toujours tous les droits : il ne peut être ni modifié ni supprimé.
    </div>

    <form class="space-y-6" @submit.prevent="submit">
        <section class="card grid gap-5 p-6 sm:grid-cols-2">
            <fieldset :disabled="readOnly" class="contents">
                <TextInput id="label" v-model="form.label" label="Nom du grade" required :error="form.errors.label" />
                <TextInput id="description" v-model="form.description" label="Description" :error="form.errors.description" />
            </fieldset>
        </section>

        <p v-if="form.errors.permissions" class="rounded-lg bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-600/20">{{ form.errors.permissions }}</p>

        <section v-for="(mods, group) in groups" :key="group" class="card overflow-hidden">
            <div class="card-header bg-slate-50/60">
                <h2 class="card-title">{{ group }}</h2>
                <span class="text-xs font-medium text-slate-500">{{ role?.is_system ? totalIn(mods) : countIn(mods) }} / {{ totalIn(mods) }} droits</span>
            </div>
            <div class="divide-y divide-slate-100">
                <div v-for="mod in mods" :key="mod.key" class="flex flex-col gap-3 px-6 py-4 md:flex-row md:items-center">
                    <label class="flex w-64 shrink-0 items-center gap-3 font-medium text-slate-900">
                        <input type="checkbox" class="h-4.5 w-4.5 rounded border-slate-300 text-brand-600 focus:ring-brand-600" :checked="role?.is_system || allChecked(mod)" :disabled="readOnly" @change="toggleModule(mod)" />
                        {{ mod.label }}
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="(actionLabel, action) in mod.actions"
                            :key="action"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-lg px-3 py-1.5 text-sm ring-1 ring-slate-200 transition has-[:checked]:bg-brand-50 has-[:checked]:text-brand-800 has-[:checked]:ring-brand-300"
                            :class="readOnly ? 'cursor-default' : 'hover:bg-slate-50'"
                        >
                            <input v-if="role?.is_system" type="checkbox" checked disabled class="h-4 w-4 rounded border-slate-300 text-brand-600" />
                            <input v-else v-model="form.permissions" type="checkbox" :value="`${mod.key}.${action}`" :disabled="readOnly" class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-600" />
                            {{ actionLabel }}
                        </label>
                    </div>
                </div>
            </div>
        </section>

        <div class="sticky bottom-0 -mx-4 flex justify-end gap-2 border-t border-slate-200 bg-slate-100/90 px-4 py-4 backdrop-blur sm:mx-0 sm:border-0 sm:bg-transparent sm:px-0 sm:backdrop-blur-none">
            <Link :href="route('roles.index')" class="btn-secondary">{{ readOnly ? 'Retour' : 'Annuler' }}</Link>
            <button v-if="!readOnly" type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
