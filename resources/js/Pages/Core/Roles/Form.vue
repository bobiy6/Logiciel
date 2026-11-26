<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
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

const submit = () => (editing.value ? form.put(route('roles.update', props.role.id)) : form.post(route('roles.store')));
</script>

<template>
    <Head :title="editing ? role.label : 'Nouveau grade'" />
    <PageHeader :title="editing ? `Grade ${role.label}` : 'Nouveau grade'"
        :subtitle="role?.is_system ? 'Le grade Manager a toujours tous les droits : il ne peut pas être modifié.' : null" />

    <form class="space-y-6" @submit.prevent="submit">
        <section class="card grid max-w-3xl gap-4 p-6 sm:grid-cols-2">
            <fieldset :disabled="readOnly" class="contents">
                <TextInput id="label" v-model="form.label" label="Nom du grade" required :error="form.errors.label" />
                <TextInput id="description" v-model="form.description" label="Description" :error="form.errors.description" />
            </fieldset>
        </section>

        <p v-if="form.errors.permissions" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ form.errors.permissions }}</p>

        <section v-for="(mods, group) in groups" :key="group" class="card overflow-x-auto">
            <h2 class="border-b border-slate-200 px-5 py-3 font-semibold">{{ group }}</h2>
            <table class="min-w-full text-sm">
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="mod in mods" :key="mod.key">
                        <td class="w-64 px-5 py-3">
                            <label class="flex items-center gap-2 font-medium">
                                <input type="checkbox" class="h-5 w-5 rounded border-slate-300 text-brand-600" :checked="allChecked(mod)" :disabled="readOnly" @change="toggleModule(mod)" />
                                {{ mod.label }}
                            </label>
                        </td>
                        <td class="px-5 py-3">
                            <div class="flex flex-wrap gap-x-5 gap-y-2">
                                <label v-for="(actionLabel, action) in mod.actions" :key="action" class="flex items-center gap-2">
                                    <input v-model="form.permissions" type="checkbox" :value="`${mod.key}.${action}`" :disabled="readOnly" class="h-5 w-5 rounded border-slate-300 text-brand-600" />
                                    {{ actionLabel }}
                                </label>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <div class="flex justify-end gap-2">
            <Link :href="route('roles.index')" class="btn-secondary">{{ readOnly ? 'Retour' : 'Annuler' }}</Link>
            <button v-if="!readOnly" type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
