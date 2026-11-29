import { createInertiaApp, router } from '@inertiajs/vue3';
import '../resources/css/app.css';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import ClinicLayout from '@/layouts/ClinicLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { createApp, h, type DefineComponent } from 'vue';

const params = new URLSearchParams(location.search);
const name = params.get('page') ?? 'BusinessDetails/Index';
const shared = await (await fetch('/.harness/mocks/_shared.json')).json();
const own = await (await fetch(`/.harness/mocks/${name.replace('/', '__')}.json`)).json();
const dark = params.get('theme') === 'dark';
if (dark) document.documentElement.classList.add('dark');
router.on('before', (e) => e.preventDefault());
const pages = import.meta.glob('../resources/js/pages/**/*.vue');

createInertiaApp({
    page: { component: name, props: { ...shared, ...own }, url: '/harness', version: 'x' } as never,
    resolve: async (n: string) => {
        const mod = (await pages[`../resources/js/pages/${n}.vue`]()) as { default: DefineComponent & { layout?: unknown } };
        const c = mod.default;
        if (c.layout === undefined) {
            c.layout = n.startsWith('auth/') ? AuthLayout
                : n.startsWith('settings/') ? [AdminLayout, SettingsLayout]
                : /^(Registration|Queue|Patient|Clinical|Dispensary|Billing|Clinic|Spaces)\//.test(n) ? ClinicLayout
                : AdminLayout;
        }
        return c;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
});
