/**
 * Theme switch (x-admin.theme-toggle): Clair / Sombre / Système. The choice itself lives in
 * the layouts' head script (layouts/partials/theme-head.blade.php, window.uiKitTheme), which
 * applies it before the first paint and follows the system setting while it is "system";
 * this component only shows it and changes it.
 */
export default function adminTheme() {
    return {
        open: false,
        choice: 'system',

        init() {
            this.choice = window.uiKitTheme ? window.uiKitTheme.choice() : 'system';
            window.addEventListener('ui-theme-changed', (event) => {
                this.choice = event.detail.choice;
            });
        },

        choose(choice) {
            this.open = false;
            if (window.uiKitTheme) {
                window.uiKitTheme.set(choice);
            }
        },
    };
}
