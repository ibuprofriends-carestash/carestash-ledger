(function () {
    const storageKey = 'carestash-theme';
    const savedTheme = localStorage.getItem(storageKey);
    const initialTheme = savedTheme === 'dark' ? 'dark' : 'light';
    const root = document.documentElement;

    function applyTheme(theme) {
        root.dataset.theme = theme;
        root.dataset.bsTheme = theme;
    }

    applyTheme(initialTheme);

    function addThemeToggle() {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'theme-toggle btn';
        button.setAttribute('aria-pressed', String(initialTheme === 'dark'));

        function updateButton(theme) {
            const isDark = theme === 'dark';
            button.textContent = isDark ? '☀ Light mode' : '☾ Dark mode';
            button.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
            button.setAttribute('aria-pressed', String(isDark));
        }

        updateButton(initialTheme);
        button.addEventListener('click', function () {
            const nextTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';
            applyTheme(nextTheme);
            localStorage.setItem(storageKey, nextTheme);
            updateButton(nextTheme);
        });

        document.body.appendChild(button);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', addThemeToggle, { once: true });
    } else {
        addThemeToggle();
    }
})();
