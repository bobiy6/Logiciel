<script setup>
import { usePage } from '@inertiajs/vue3';
const page = usePage();
</script>

<template>
    <div class="flex min-h-screen items-center justify-center px-4 py-12">
        <div class="w-full max-w-md">
            <div class="mb-8 text-center">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-brand-600 text-xl font-bold text-white">
                    {{ page.props.app.name.charAt(0) }}
                </div>
                <h1 class="text-2xl font-semibold text-slate-900">{{ page.props.app.name }}</h1>
            </div>
            <div class="card p-6 sm:p-8">
                <slot />
            </div>
        </div>
    </div>
</template>
