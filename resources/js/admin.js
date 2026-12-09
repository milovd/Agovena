/*
 * Admin entry (loaded by the Admin layouts via @vite). Alpine components
 * live per concern under ./admin/; this file only wires them up.
 */
import { registerBulkSelection } from './admin/bulk-selection.js';
import { registerPermissionGroup } from './admin/permission-group.js';
import { registerSearchSelect } from './admin/search-select.js';
import { registerCalendar } from './admin/calendar.js';
import { registerChartComponents } from './admin/chart.js';
import { registerCustomizerComponents } from './admin/customizer.js';
import { registerInvoiceComponents } from './admin/invoices.js';
import { registerPageEditorComponents } from './admin/page-editor.js';
import { registerPasswordConfirm } from './admin/password-confirm.js';
import { registerProductComponents } from './admin/products.js';
import { registerSettingsComponents } from './admin/settings.js';
import { preserveAdminThemeAcrossNavigation, registerShellComponents } from './admin/shell.js';
import { listenForSavedThemeColors } from './admin/theme-colors.js';
import { initAdminPreviewFrame } from './admin/preview-frame.js';
import { initApiAccessPicker } from './admin/api-access.js';
import { fileUploadState } from './shared/file-upload.js';
import { initPasswordChecklists } from './shared/password-checklist.js';

preserveAdminThemeAcrossNavigation();
listenForSavedThemeColors();
initAdminPreviewFrame();
initApiAccessPicker();
registerCalendar();
initPasswordChecklists();

document.addEventListener('alpine:init', () => {
    registerChartComponents(Alpine);
    registerBulkSelection(Alpine);
    registerPermissionGroup(Alpine);
    registerSearchSelect(Alpine);
    registerShellComponents(Alpine);
    registerProductComponents(Alpine);
    registerSettingsComponents(Alpine);
    registerInvoiceComponents(Alpine);
    registerPageEditorComponents(Alpine);
    registerCustomizerComponents(Alpine);
    registerPasswordConfirm(Alpine);
    Alpine.data('agFileUpload', fileUploadState);
});
