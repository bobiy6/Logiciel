<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { X } from '@lucide/vue';

const props = defineProps({ show: { type: Boolean, default: false }, title: { type: String, default: '' }, maxWidth: { type: String, default: 'max-w-lg' } });
const emit = defineEmits(['close']);
const onKey = (e) => { if (e.key === 'Escape' && props.show) emit('close'); };
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <Transition enter-from-class="opacity-0" enter-active-class="transition duration-150" leave-to-class="opacity-0" leave-active-class="transition duration-100">
            <div v-if="show" class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/50 p-0 backdrop-blur-sm sm:items-center sm:p-4" @mousedown.self="emit('close')">
                <div class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white shadow-xl sm:rounded-2xl" :class="maxWidth" role="dialog" aria-modal="true">
                    <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                        <h2 class="text-base font-semibold text-slate-900">{{ title }}</h2>
                        <button type="button" class="btn-icon -mr-2" aria-label="Fermer" @click="emit('close')"><X class="h-5 w-5" /></button>
                    </div>
                    <div class="p-6"><slot /></div>
                    <div v-if="$slots.footer" class="flex justify-end gap-2 border-t border-slate-100 bg-slate-50/60 px-6 py-4"><slot name="footer" /></div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
