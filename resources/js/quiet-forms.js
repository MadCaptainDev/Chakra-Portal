/*
 * Quiet forms: tick a box without the whole page reloading.
 *
 * A POST form marked data-quiet -- or any POST form inside an element marked
 * data-quiet-forms -- is sent in the background instead. The controller does
 * not change: it still redirects back(), fetch follows that redirect, and the
 * fresh page that comes back is used to swap in only the parts that changed:
 *
 *   - every element with data-quiet-region="name" on this page is replaced by
 *     the element with the same name in the fresh page (gone there = removed);
 *   - with no regions on the page, #main is swapped instead.
 *
 * Alpine state OUTSIDE a region (the open tab, a toggled panel) survives,
 * because nothing outside a region is touched; new nodes are initialised by
 * Alpine's own mutation observer. Scroll position stays where it was.
 *
 * The flash message the redirect carried is shown as a toast. Anything that
 * goes wrong (network, a 500, a file download)
 * reloads the page, so the worst case is the old behaviour.
 *
 * Opt a single form out with data-quiet="off".
 */

const flashOf = (doc) => {
    const el = doc.querySelector('[data-flash]');
    return el ? el.textContent.trim() : '';
};

function swap(doc) {
    const regions = document.querySelectorAll('[data-quiet-region]');

    if (regions.length === 0) {
        const fresh = doc.querySelector('#main');
        const current = document.querySelector('#main');
        if (! fresh || ! current) return false;
        current.replaceWith(document.importNode(fresh, true));
        return 'main';
    }

    regions.forEach((current) => {
        // A region nested in another region is handled by its parent.
        if (current.parentElement?.closest('[data-quiet-region]')) return;
        const name = current.getAttribute('data-quiet-region');
        const fresh = doc.querySelector(`[data-quiet-region="${CSS.escape(name)}"]`);
        if (fresh) {
            current.replaceWith(document.importNode(fresh, true));
        } else {
            current.remove();
        }
    });

    return 'regions';
}

async function sendQuietly(form, submitter) {
    const body = new FormData(form, submitter ?? undefined);

    form.setAttribute('aria-busy', 'true');
    form.querySelectorAll('button, input[type=submit]').forEach((b) => { b.disabled = true; });

    const response = await fetch(form.action, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { 'X-Quiet': '1', Accept: 'text/html' },
    });

    const type = response.headers.get('content-type') || '';
    if (! response.ok && response.status !== 422) throw new Error('HTTP ' + response.status);
    if (! type.includes('text/html')) throw new Error('not html');

    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    // A redirect to a different screen (login, another page) means this was
    // never a tick -- go there properly.
    const landed = new URL(response.url, location.href);
    if (landed.pathname !== location.pathname) {
        location.href = response.url;
        return;
    }
    const how = swap(doc);
    if (! how) throw new Error('nothing to swap');

    // Swapping #main brings the flash along; regions leave it out, so toast it.
    const flash = flashOf(doc);
    if (flash && how === 'regions') {
        window.dispatchEvent(new CustomEvent('portal-toast', { detail: { title: flash } }));
    }
    document.dispatchEvent(new CustomEvent('quiet:updated'));
}

export function startQuietForms() {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (! (form instanceof HTMLFormElement) || event.defaultPrevented) return;
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        if (form.dataset.quiet === 'off' || form.target) return;
        if (form.dataset.quiet === undefined && ! form.closest('[data-quiet-forms]')) return;

        event.preventDefault();
        const submitter = event.submitter;

        sendQuietly(form, submitter).catch(() => {
            // Never re-send: the server may already have saved it, and a
            // second "move to next day" moves it two days. A plain reload
            // shows whatever is true now -- the old behaviour, at worst.
            location.reload();
        });
    });
}
