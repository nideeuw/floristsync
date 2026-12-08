const lines = ['Every bouquet starts at the counter.', 'Fresh stems, careful hands.', 'A little ribbon makes it a gift.', 'Smile first, then ring it up.'];
const el = document.getElementById('fsQuote');
const dots = document.querySelectorAll('[data-fsq-dot]');
let i = 0;

const mark = (n) => {
    dots.forEach((d, k) => d.classList.toggle('is-active', k === n));
};

if (el) {
    mark(0);

    setInterval(() => {
        el.style.opacity = '0';
        el.style.transform = 'translateY(-10px)';

        setTimeout(() => {
            i = (i + 1) % lines.length;
            el.textContent = lines[i];
            el.style.transition = 'none';
            el.style.transform = 'translateY(10px)';
            void el.offsetWidth;
            el.style.transition = '';
            el.style.opacity = '1';
            el.style.transform = 'translateY(0)';
            mark(i);
        }, 600);
    }, 5500);
}
