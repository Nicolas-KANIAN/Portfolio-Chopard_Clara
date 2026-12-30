import { enforceAdminTabSession } from './admin/session-guard.js';
import { initAdminControls } from './admin/controls.js';
import { initMediaLibrary } from './admin/media-library.js';
import { initBlockBuilder } from './admin/block-builder.js';
import { initAdminPreview } from './admin/preview.js';
import { initMessagesInbox } from './admin/messages.js';
import { initQuickSearch } from './admin/quick-search.js';
import { initReorderLists } from './admin/reorder.js';
import { initSiteEditor } from './admin/site-editor.js';

function bootstrapAdminStudio() {
    if (!enforceAdminTabSession()) {
        return;
    }

    const tasks = [
        () => initAdminControls(),
        () => initMediaLibrary(),
        () => initBlockBuilder(),
        () => initAdminPreview(),
        () => initMessagesInbox(),
        () => initQuickSearch(),
        () => initReorderLists(),
        () => initSiteEditor(),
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
