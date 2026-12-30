import { enforceAdminTabSession } from './admin/session-guard.js';
import { initAdminControls, initLoadingForms, initPasswordToggles } from './admin/controls.js';
import { initMediaLibrary } from './admin/media-library.js';
import { initBlockBuilder } from './admin/block-builder.js';
import { initAdminPreview } from './admin/preview.js';
import { initMessagesInbox } from './admin/messages.js';
import { initQuickSearch } from './admin/quick-search.js';
import { initReorderLists } from './admin/reorder.js';
import { initSiteEditor } from './admin/site-editor.js';

function bootstrapAdminStudio() {
    if (document.body?.classList.contains('admin-login-body')) {
        initPasswordToggles();
        initLoadingForms();
        return;
    }

    if (!enforceAdminTabSession()) {
        return;
    }

    // initSiteEditor() s'exécute avant initAdminPreview() pour ouvrir le bon inspecteur avant le premier focus
    const tasks = [
        () => initAdminControls(),
        () => initMediaLibrary(),
        () => initBlockBuilder(),
        () => initSiteEditor(),
        () => initAdminPreview(),
        () => initMessagesInbox(),
        () => initQuickSearch(),
        () => initReorderLists(),
    ];

    tasks.forEach((task) => {
        try {
            task();
        } catch (err) {
            console.error('[Studio Admin]', err);
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrapAdminStudio, { once: true });
} else {
    bootstrapAdminStudio();
}
