import Alpine from 'alpinejs';
import './motion';
import './page-actions';

window.Alpine = Alpine;

// Heavy components are fetched only on pages whose markup uses them,
// and registered before Alpine starts so x-data can find them.
const lazyComponents = [
    { name: 'pos', selector: '[x-data="pos"]', load: () => import('./pos') },
    { name: 'locationPicker', selector: '[x-data^="locationPicker("]', load: () => import('./location-picker') },
    { name: 'customerPayment', selector: '[x-data^="customerPayment("]', load: () => import('./customer-payment') },
    { name: 'checkout', selector: '[x-data^="checkout("]', load: () => import('./checkout') },
    { name: 'cartView', selector: '[x-data^="cartView("]', load: () => import('./cart-view') },
    { name: 'profileDestination', selector: '[x-data^="profileDestination("]', load: () => import('./profile-destination') },
];

const registerLazyComponents = async () => {
    const needed = lazyComponents.filter(({ selector }) => document.querySelector(selector));
    const modules = await Promise.all(needed.map(({ load }) => load()));

    needed.forEach(({ name }, index) => Alpine.data(name, modules[index].default));
};

registerLazyComponents()
    .catch((error) => console.error('Could not load a page component.', error))
    .finally(() => Alpine.start());

const initReveal = () => {
    const items = document.querySelectorAll('[data-reveal]');

    if (! items.length) {
        return;
    }

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (reduceMotion || ! ('IntersectionObserver' in window)) {
        items.forEach((el) => el.classList.add('is-visible'));
        return;
    }

    document.documentElement.classList.add('js-reveal');

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

    items.forEach((el) => observer.observe(el));
};

initReveal();

// Page scripts that used to be inline <script> blocks. Each one loads only where its markup exists.
const pageModules = [
    { selector: '#fsQuote', load: () => import('./login-quotes') },
    { selector: '#revenueChart, #channelChart, #paymentChart', load: () => import('./dashboard-charts') },
];

const loadPageModules = () => pageModules
    .filter(({ selector }) => document.querySelector(selector))
    .forEach(({ load }) => load().catch((error) => console.error('Could not load a page script.', error)));

loadPageModules();
document.addEventListener('live:updated', loadPageModules);
