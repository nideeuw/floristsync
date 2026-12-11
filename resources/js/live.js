// Reload-free lists for the staff and POS pages. Filters, tabs and pagination that stay on the same page are
// fetched, and only the [data-live-region] parts are replaced. Alpine picks up the new markup by itself.
// POST forms join in with data-live. Anything unexpected falls back to a normal page load.
import { resetBar, startBar } from './motion';

const REGION = '[data-live-region]';

let shownUrl = window.location.pathname + window.location.search;
let controller = null;

const regions = () => [...document.querySelectorAll(REGION)];
const keyOf = (url) => url.pathname + url.search;

const setBusy = (busy) => {
    regions().forEach((el) => (busy ? el.setAttribute('aria-busy', 'true') : el.removeAttribute('aria-busy')));

    if (busy) {
        startBar();
    } else {
        resetBar();
    }
};

const swap = (html) => {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const pairs = regions().map((el) => [el, doc.querySelector(`[data-live-region="${el.dataset.liveRegion}"]`)]);

    if (! pairs.length || pairs.some(([, next]) => ! next)) {
        return false;
    }

    document.documentElement.classList.add('fs-live');
    pairs.forEach(([el, next]) => el.replaceChildren(...next.childNodes));
    document.dispatchEvent(new CustomEvent('live:updated'));

    return true;
};

const showError = (message) => {
    const main = document.querySelector('[data-live-region="main"]');
    const box = document.createElement('div');

    document.getElementById('fs-live-error')?.remove();
    box.id = 'fs-live-error';
    box.setAttribute('role', 'alert');
    box.className = 'fixed inset-x-4 top-20 z-[70] mx-auto max-w-md rounded-xl bg-red-100 px-4 py-3 text-sm text-red-800 shadow-lg';
    box.textContent = message;
    main.append(box);
    setTimeout(() => box.remove(), 8000);
};

const isPage = (res) => res.ok && (res.headers.get('Content-Type') || '').includes('text/html');

export const visit = async (href, { push = true } = {}) => {
    const url = new URL(href, window.location.href);

    if (! regions().length) {
        window.location.href = url.href;
        return;
    }

    controller?.abort();
    const mine = controller = new AbortController();
    setBusy(true);

    try {
        const res = await fetch(url, { headers: { Accept: 'text/html' }, signal: mine.signal });
        const html = await res.text();
        const finalUrl = new URL(res.url);

        if (! isPage(res) || finalUrl.pathname !== url.pathname || ! swap(html)) {
            window.location.href = res.redirected ? res.url : url.href;
            return;
        }

        if (push && keyOf(finalUrl) !== shownUrl) {
            window.history.pushState({}, '', finalUrl);
        }

        shownUrl = keyOf(finalUrl);
        window.scrollTo({ top: 0, behavior: 'instant' });
        setBusy(false);
    } catch (error) {
        if (error.name !== 'AbortError') {
            window.location.href = url.href;
        }
    }
};

const send = async (form, submitter) => {
    const button = submitter || form.querySelector('button[type="submit"], button:not([type])');
    // data-live="quiet": a small action such as the cart. Only its button spins, the page stays as it is.
    const quiet = form.dataset.live === 'quiet';
    const busyClass = quiet && button?.matches('.btn-primary, .btn-outline, [aria-label^="Add "]') ? 'is-loading' : 'is-busy';
    const release = () => {
        delete form.dataset.fsBusy;
        button?.classList.remove(busyClass);
        setBusy(false);
    };

    controller?.abort();
    controller = null;
    form.dataset.fsBusy = '1';
    button?.classList.add(busyClass);
    if (! quiet) {
        setBusy(true);
    }

    try {
        const res = await fetch(form.getAttribute('action'), {
            method: 'POST',
            headers: { Accept: 'text/html' },
            body: new FormData(form, submitter),
        });
        const html = await res.text();

        if (isPage(res) && swap(html)) {
            const finalUrl = new URL(res.url);

            if (keyOf(finalUrl) !== shownUrl) {
                window.history.pushState({}, '', finalUrl);
                shownUrl = keyOf(finalUrl);
            }

            release();
            return;
        }

        if (res.ok && res.redirected) {
            window.location.href = res.url;
            return;
        }

        release();
        showError(res.status === 419
            ? 'This page has expired. Reload it and try again.'
            : 'The action could not be completed. Reload the page and try again.');
    } catch (error) {
        release();
        showError('Network error. Reload the page to check the result before trying again.');
    }
};

document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const link = event.target.closest('a[href]');

    if (! link || ! link.closest('[data-live-region="main"]') || link.target || link.hasAttribute('download')) {
        return;
    }

    const url = new URL(link.href, window.location.href);

    if (url.origin !== window.location.origin || url.pathname !== window.location.pathname || url.hash) {
        return;
    }

    event.preventDefault();
    visit(url);
});

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented || ! (form instanceof HTMLFormElement) || ! form.closest('[data-live-region="main"]')) {
        return;
    }

    // Read attributes, not form.method / form.action: a filter field may be called "method" or "action".
    if ((form.getAttribute('method') || 'get').toLowerCase() === 'get') {
        const url = new URL(form.getAttribute('action') || window.location.href, window.location.href);

        if (url.origin !== window.location.origin || url.pathname !== window.location.pathname || form.getAttribute('target')) {
            return;
        }

        event.preventDefault();
        url.search = new URLSearchParams([...new FormData(form, event.submitter)].filter(([, value]) => value !== '')).toString();
        visit(url);
        return;
    }

    // A form with data-confirm comes back here after the confirm modal accepted it.
    if (form.dataset.live === undefined || (form.dataset.confirm && ! form.dataset.confirmed)) {
        return;
    }

    event.preventDefault();
    send(form, event.submitter);
});

window.addEventListener('popstate', () => {
    if (keyOf(window.location) !== shownUrl) {
        visit(window.location.href, { push: false });
    }
});
