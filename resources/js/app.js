import Alpine from 'alpinejs';
import './motion';

window.Alpine = Alpine;

// Heavy components are fetched only on pages whose markup uses them,
// and registered before Alpine starts so x-data can find them.
const lazyComponents = [
    { name: 'pos', selector: '[x-data="pos"]', load: () => import('./pos') },
    { name: 'locationPicker', selector: '[x-data^="locationPicker("]', load: () => import('./location-picker') },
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
