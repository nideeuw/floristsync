import { visit } from './live';

// Replaces the old inline on*= handlers. Markup uses data-action="...".
document.addEventListener('click', (event) => {
    const el = event.target.closest('[data-action]');

    if (! el) {
        return;
    }

    switch (el.dataset.action) {
        case 'print':
            window.print();
            break;

        case 'reload':
            window.location.reload();
            break;

        case 'go-back':
            if (window.history.length > 1) {
                window.history.back();
            } else {
                window.location.href = el.dataset.home || '/';
            }
            break;

        case 'submit-form':
            event.preventDefault();
            el.closest('form')?.submit();
            break;
    }
});

document.addEventListener('change', (event) => {
    const el = event.target.closest('[data-action="per-page"]');

    if (! el) {
        return;
    }

    const url = new URL(window.location.href);
    url.searchParams.set('per_page', el.value);
    url.searchParams.delete('page');
    visit(url);
});
