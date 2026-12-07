<script setup>
import { onMounted, ref } from 'vue';
import { Eraser } from '@lucide/vue';

const model = defineModel({ type: String, default: null });
defineProps({ label: { type: String, default: 'Signature du client' } });
const canvas = ref(null);
let ctx = null;
let drawing = false;
let dirty = false;

function setup() {
    const c = canvas.value;
    const ratio = window.devicePixelRatio || 1;
    const rect = c.getBoundingClientRect();
    c.width = rect.width * ratio;
    c.height = rect.height * ratio;
    ctx = c.getContext('2d');
    ctx.scale(ratio, ratio);
    ctx.lineWidth = 2.2;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = '#0f172a';
}

const pos = (e) => {
    const r = canvas.value.getBoundingClientRect();
    return [e.clientX - r.left, e.clientY - r.top];
};
function start(e) {
    drawing = true;
    canvas.value.setPointerCapture(e.pointerId);
    const [x, y] = pos(e);
    ctx.beginPath();
    ctx.moveTo(x, y);
}
function move(e) {
    if (!drawing) return;
    const [x, y] = pos(e);
    ctx.lineTo(x, y);
    ctx.stroke();
    dirty = true;
}
function end() {
    if (!drawing) return;
    drawing = false;
    if (dirty) model.value = canvas.value.toDataURL('image/png');
}
function clear() {
    ctx.clearRect(0, 0, canvas.value.width, canvas.value.height);
    dirty = false;
    model.value = null;
}
onMounted(setup);
</script>

<template>
    <div>
        <div class="mb-1.5 flex items-center justify-between">
            <span class="label mb-0">{{ label }}</span>
            <button type="button" class="inline-flex items-center gap-1 text-xs font-medium text-slate-500 hover:text-slate-800" @click="clear"><Eraser class="h-3.5 w-3.5" /> Effacer</button>
        </div>
        <div class="paper relative rounded-xl bg-white ring-1 ring-slate-300">
            <canvas ref="canvas" class="h-44 w-full touch-none rounded-xl" @pointerdown="start" @pointermove="move" @pointerup="end" @pointerleave="end" />
            <div class="pointer-events-none absolute right-6 bottom-8 left-6 border-b border-dashed border-slate-300" />
            <span v-if="!model" class="pointer-events-none absolute inset-x-0 bottom-2 text-center text-xs text-slate-400">Signez dans le cadre avec le doigt ou la souris</span>
        </div>
    </div>
</template>
