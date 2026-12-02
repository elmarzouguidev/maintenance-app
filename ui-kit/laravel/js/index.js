/**
 * UI kit Alpine components. In a Vite project (resources/js/app.js):
 *
 *     import Alpine from 'alpinejs';
 *     import { registerUiKit } from '../../ui-kit/laravel/js/index.js';
 *
 *     registerUiKit(Alpine);
 *     window.Alpine = Alpine;
 *     Alpine.start();
 *
 * The date picker, the file upload and the vehicle condition map ship their scripts with
 * their Blade views (layouts/date_picker_js.blade.php and the components themselves). The
 * theme is applied by an inline head script (layouts/partials/theme-head.blade.php), not here:
 * it must run before the first paint.
 */
import adminNavGroups from './nav-groups.js';
import adminSelect2 from './select2.js';
import adminTheme from './theme.js';

export function registerUiKit(Alpine) {
    Alpine.data('adminNavGroups', adminNavGroups);
    Alpine.data('adminSelect2', adminSelect2);
    Alpine.data('adminTheme', adminTheme);
}
