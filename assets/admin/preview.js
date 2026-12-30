import { initPreviewLayout } from './preview-layout.js';
import { initPreviewSync } from './preview-sync.js';
import { initPreviewTools } from './preview-tools.js';

const parseAdminUrls = () => {
    try {
        return JSON.parse(document.body.getAttribute('data-admin-urls') || '{}');
    } catch {
        return {};
    }
};

export function initAdminPreview() {
    const split = document.querySelector('.studio-split');
    const panel = document.querySelector('[data-studio-preview]');
    const toggleBtn = document.querySelector('[data-preview-drawer-open]');
    const closeDrawerBtn = document.querySelector('[data-preview-drawer-close]');
    const backdrop = document.querySelector('[data-preview-backdrop]');
    const iframe = panel?.querySelector('[data-preview-iframe]') || null;
    const viewport = panel?.querySelector('[data-preview-viewport]') || null;

    const { applyViewportScale, toggleDrawerMobile } = initPreviewLayout({
        split,
        panel,
        toggleBtn,
        closeDrawerBtn,
        backdrop,
        iframe,
        viewport,
    });

    const { onAppearanceEdited } = initPreviewSync({
        panel,
        iframe,
        adminUrls: parseAdminUrls(),
        applyViewportScale,
        toggleDrawerMobile,
    });

    initPreviewTools({
        panel,
        iframe,
        applyViewportScale,
        onAppearanceEdited,
    });

    applyViewportScale();
}
