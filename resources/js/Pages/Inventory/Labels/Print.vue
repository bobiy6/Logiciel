<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import JsBarcode from 'jsbarcode';
import { money } from '../../../Composables/format';

const props = defineProps({ labels: Array, format: String, formats: Object });
const format = ref(props.format);
const root = ref(null);

// Dimensions physiques de chaque format (mm).
const sizes = {
    '62x29': { w: 62, h: 29, page: '62mm 29mm', sheet: false },
    '57x32': { w: 57, h: 32, page: '57mm 32mm', sheet: false },
    a4_3x8: { w: 70, h: 37, page: 'A4', sheet: true },
};
const size = computed(() => sizes[format.value] ?? sizes['62x29']);
let styleEl;
function applyPageSize() {
    styleEl ??= document.head.appendChild(document.createElement('style'));
    styleEl.textContent = `@page { size: ${size.value.page}; margin: 0; }`;
}
const printNow = () => window.print();
const closeWindow = () => window.close();

async function draw() {
    await nextTick();
    root.value?.querySelectorAll('svg[data-code]').forEach((el) => {
        try {
            JsBarcode(el, el.dataset.code, { format: 'CODE128', displayValue: true, fontSize: 11, height: size.value.h > 30 ? 34 : 28, margin: 0, width: 1.4, textMargin: 1 });
        } catch {
            el.outerHTML = `<div class="text-xs text-red-600">Code illisible : ${el.dataset.code}</div>`;
        }
    });
}
onMounted(() => {
    applyPageSize();
    draw();
    if (new URLSearchParams(window.location.search).has('auto')) setTimeout(() => window.print(), 500);
});
onBeforeUnmount(() => styleEl?.remove());
watch(format, (f) => {
    const params = Object.fromEntries(new URLSearchParams(window.location.search));
    router.get(window.location.pathname, { ...params, format: f }, { preserveState: true, replace: true, onSuccess: () => { applyPageSize(); draw(); } });
});
</script>

<template>
    <Head title="Étiquettes" />
    <div class="min-h-screen bg-slate-200 py-8 print:bg-white print:py-0">
        <div class="mx-auto mb-6 flex max-w-4xl flex-wrap items-center justify-between gap-3 px-4 print:hidden">
            <div>
                <h1 class="text-lg font-bold text-slate-900">{{ labels.length }} étiquette(s)</h1>
                <p class="text-sm text-slate-600">Code 128, lisible par toutes les douchettes.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <select v-model="format" class="input w-auto" aria-label="Format">
                    <option v-for="(label, k) in formats" :key="k" :value="k">{{ label }}</option>
                </select>
                <button type="button" class="btn-secondary" @click="closeWindow">Fermer</button>
                <button type="button" class="btn-primary" :disabled="!labels.length" @click="printNow">Imprimer</button>
            </div>
        </div>

        <p v-if="!labels.length" class="mx-auto max-w-4xl px-4 text-slate-600">Aucune étiquette à imprimer.</p>

        <div ref="root" :class="size.sheet ? 'sheet mx-auto bg-white shadow-lg print:shadow-none' : 'mx-auto flex max-w-4xl flex-wrap justify-center gap-4 px-4 print:block print:p-0'">
            <div v-for="(l, i) in labels" :key="i" class="label-item flex flex-col justify-between overflow-hidden bg-white text-slate-900"
                :class="size.sheet ? 'p-[3mm]' : 'p-[1.5mm] shadow print:shadow-none'"
                :style="{ width: size.w + 'mm', height: size.h + 'mm' }">
                <div class="flex items-start justify-between gap-1">
                    <div class="min-w-0">
                        <div class="truncate text-[9px] leading-tight font-bold">{{ l.title }}</div>
                        <div v-if="l.subtitle" class="truncate text-[7.5px] leading-tight text-slate-600">{{ l.subtitle }}</div>
                    </div>
                    <div v-if="l.price" class="shrink-0 text-[11px] font-extrabold">{{ money(l.price) }}</div>
                </div>
                <svg :data-code="l.code" class="mx-auto block max-h-[70%] max-w-full" />
            </div>
        </div>
    </div>
</template>

<style scoped>
.sheet {
    width: 210mm;
    min-height: 297mm;
    padding: 0.5mm 0;
    display: grid;
    grid-template-columns: repeat(3, 70mm);
    grid-auto-rows: 37mm;
}
@media print {
    .label-item {
        break-inside: avoid;
    }
    .sheet .label-item:nth-child(24n) {
        break-after: page;
    }
    :not(.sheet) > .label-item {
        break-after: page;
    }
}
</style>
