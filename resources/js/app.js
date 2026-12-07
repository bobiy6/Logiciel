import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import AppLayout from './Layouts/AppLayout.vue';

const isBare = (name) => name.startsWith('Auth/') || name.startsWith('Portal/') || name.endsWith('/Print');

// Thème choisi dans « Mon compte » (clair, anthracite, bleu nuit) ; les pages sans mise en page restent claires.
function applyTheme(page) {
    const theme = isBare(page.component) ? null : page.props?.auth?.user?.theme;
    if (theme && theme !== 'light') {
        document.documentElement.dataset.theme = theme;
    } else {
        delete document.documentElement.dataset.theme;
    }
}

const appName = import.meta.env.VITE_APP_NAME || 'Atelier';

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true });
        const page = pages[`./Pages/${name}.vue`];
        if (!page) {
            throw new Error(`Page introuvable : ${name}`);
        }
        // Mise en page par défaut, sauf pour les écrans d'authentification.
        if (page.default.layout === undefined && !isBare(name)) {
            page.default.layout = AppLayout;
        }
        return page;
    },
    setup({ el, App, props, plugin }) {
        applyTheme(props.initialPage);
        router.on('navigate', (event) => applyTheme(event.detail.page));
        router.on('success', (event) => applyTheme(event.detail.page));
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: { color: '#4f46e5' },
});
