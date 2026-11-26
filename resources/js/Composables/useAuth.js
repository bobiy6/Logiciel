import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/**
 * Accès aux droits de l'utilisateur connecté côté interface.
 * Uniquement pour l'affichage : chaque action est revérifiée côté serveur.
 */
export function useAuth() {
    const page = usePage();
    const auth = computed(() => page.props.auth);

    const can = (permission) => !!auth.value?.permissions?.includes(permission);
    const feature = (key) => !!auth.value?.features?.[key];

    return { auth, can, feature };
}

export function formatDateTime(value) {
    if (!value) return '—';
    return new Intl.DateTimeFormat('fr-BE', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value));
}
