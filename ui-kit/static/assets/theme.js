/* Generated from laravel/layouts/partials/theme-head.blade.php by `npm run build`: edit that partial, never this file. */
(function () {
    var key = 'ui-kit-theme';
    var media = window.matchMedia('(prefers-color-scheme: dark)');
    var normalise = function (value) {
        return value === 'light' || value === 'dark' ? value : 'system';
    };
    var stored = function () {
        try {
            return normalise(window.localStorage.getItem(key));
        } catch (error) {
            return 'system';
        }
    };
    var choice = stored();
    var resolve = function () {
        return choice === 'system' ? (media.matches ? 'dark' : 'light') : choice;
    };
    var apply = function (notify) {
        var theme = resolve();
        document.documentElement.dataset.theme = theme;
        if (notify) {
            window.dispatchEvent(new CustomEvent('ui-theme-changed', { detail: { theme: theme, choice: choice } }));
        }
    };

    window.uiKitTheme = {
        choice: function () {
            return choice;
        },
        theme: resolve,
        set: function (value) {
            choice = normalise(value);
            try {
                if (choice === 'system') {
                    window.localStorage.removeItem(key);
                } else {
                    window.localStorage.setItem(key, choice);
                }
            } catch (error) {
                // Storage blocked: the choice lasts for this page only.
            }
            apply(true);
        },
    };

    apply(false);
    media.addEventListener('change', function () {
        if (choice === 'system') {
            apply(true);
        }
    });
    // Another tab changed the choice.
    window.addEventListener('storage', function (event) {
        if (event.key === key || event.key === null) {
            choice = stored();
            apply(true);
        }
    });
})();
