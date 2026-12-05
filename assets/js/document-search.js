const searchControls = document.getElementById('document-search-controls');

if (searchControls) {
    const search = document.getElementById('document-search');
    const results = document.getElementById('document-results-card');
    const rows = results.querySelectorAll('[data-search-text]');
    const status = document.getElementById('document-search-status');

    function filterResults() {
        const query = search.value.trim().toLocaleLowerCase();
        let matches = 0;

        for (const row of rows) {
            const visible = row.dataset.searchText.toLocaleLowerCase().includes(query);
            row.classList.toggle('d-none', !visible);
            if (visible) {
                matches++;
            }
        }

        results.hidden = matches === 0;
        status.textContent = query === '' ? '' : matches === 0
            ? 'No matches found.'
            : `${matches} ${matches === 1 ? 'match' : 'matches'}`;
    }

    search.addEventListener('input', filterResults);
    searchControls.hidden = false;
    filterResults();
}
