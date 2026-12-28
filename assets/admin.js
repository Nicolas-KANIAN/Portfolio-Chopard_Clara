import { initAdminControls } from './admin/controls.js';
import { initMediaLibrary } from './admin/media-library.js';
import { initBlockBuilder } from './admin/block-builder.js';
import { initAdminPreview } from './admin/preview.js';
import { initMessagesInbox } from './admin/messages.js';
import { initQuickSearch } from './admin/quick-search.js';
import { initReorderLists } from './admin/reorder.js';

function bootstrapAdminStudio() {
    const tasks = [
        () => initAdminControls(),
        () => initMediaLibrary(),
        () => initBlockBuilder(),
        () => initAdminPreview(),
        () => initMessagesInbox(),
        () => initQuickSearch(),
        () => initReorderLists(),
    ];

    tasks.forEach((task) => {
        try {
            task();
        } catch {
            // Isolation par module : une erreur ne bloque pas le reste du Studio
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrapAdminStudio, { once: true });
} else {
    bootstrapAdminStudio();
}
