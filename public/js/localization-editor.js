(function () {
    const form = document.getElementById('translation-search-form');
    if (!form || !window.fetch || !window.AbortController) return;
    const input = document.getElementById('translation-query');
    const results = document.getElementById('translation-results');
    const status = document.getElementById('translation-search-status');
    let timer, controller, revision = 0, composing = false;
    function cancel() { clearTimeout(timer); revision++; if (controller) controller.abort(); }
    function searchUrl() { const url = new URL(form.action); if (input.value !== '') url.searchParams.set('q', input.value); return url; }
    async function search(url) {
        cancel(); const current = revision; controller = new AbortController();
        results.setAttribute('aria-busy', 'true'); status.textContent = form.dataset.loading;
        try {
            const response = await fetch(url, { signal: controller.signal, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' });
            if (response.redirected || !response.ok || response.headers.get('X-Localization-Partial') !== '1') throw new Error('Search failed');
            const html = await response.text(); if (current !== revision) return;
            results.innerHTML = html; history.replaceState(null, '', url); status.textContent = '';
        } catch (error) { if (current === revision && error.name !== 'AbortError') status.textContent = form.dataset.error; }
        finally { if (current === revision) results.setAttribute('aria-busy', 'false'); }
    }
    function schedule() { cancel(); results.setAttribute('aria-busy', 'false'); status.textContent = ''; if (!composing) timer = setTimeout(() => search(searchUrl()), 300); }
    input.addEventListener('input', schedule);
    input.addEventListener('compositionstart', () => { composing = true; cancel(); results.setAttribute('aria-busy', 'false'); });
    input.addEventListener('compositionend', () => { composing = false; schedule(); });
    form.addEventListener('submit', event => { event.preventDefault(); search(searchUrl()); });
    results.addEventListener('click', event => {
        const link = event.target.closest('.pagination a');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); search(new URL(link.href));
    });
    results.addEventListener('submit', async event => {
        const entry = event.target.closest('[data-translation-entry]'); if (!entry) return;
        event.preventDefault(); const feedback = entry.querySelector('[data-entry-feedback]');
        const data = new FormData(entry); if (event.submitter?.name === 'reset') data.set('reset', '1');
        const buttons = entry.querySelectorAll('button'); buttons.forEach(button => { button.disabled = true; }); feedback.textContent = form.dataset.loading;
        try {
            const response = await fetch(entry.action, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (response.redirected) throw new Error(form.dataset.error);
            const payload = await response.json();
            if (!response.ok) throw new Error(response.status === 409 ? form.dataset.conflict : (Object.values(payload.errors || {}).flat().join(' ') || payload.message || form.dataset.error));
            entry.elements.version.value = payload.version; entry.elements.value.value = payload.value ?? '';
            const card = entry.closest?.('[data-translation-card]');
            card?.querySelector('[data-entry-customized]')?.classList.toggle('d-none', !payload.customized);
            card?.querySelector('[data-entry-review]')?.classList.toggle('d-none', !payload.needs_review);
            feedback.textContent = form.dataset.saved;
        } catch (error) { feedback.textContent = error.message || form.dataset.error; }
        finally { buttons.forEach(button => { button.disabled = false; }); }
    });
})();
