const TAB_ALIVE_KEY = 'studio_admin_tab_alive';

function canUseSessionStorage() {
    try {
        const probeKey = '__studio_tab_probe__';
        window.sessionStorage.setItem(probeKey, '1');
        window.sessionStorage.removeItem(probeKey);
        return true;
    } catch {
        return false;
    }
}

export function enforceAdminTabSession() {
    if (!canUseSessionStorage()) {
        return true;
    }

    const logoutForm = document.querySelector('[data-admin-logout-form]');
    if (logoutForm instanceof HTMLFormElement && logoutForm.dataset.tabGuardBound !== '1') {
        logoutForm.dataset.tabGuardBound = '1';
        logoutForm.addEventListener('submit', () => {
            try {
                window.sessionStorage.removeItem(TAB_ALIVE_KEY);
            } catch {
                // Ignore storage errors on logout
            }
        });
    }

    if (document.body?.getAttribute('data-admin-tab-init') === '1') {
        try {
            window.sessionStorage.setItem(TAB_ALIVE_KEY, '1');
        } catch {
            // Ignore storage errors
        }
        document.body.removeAttribute('data-admin-tab-init');
        return true;
    }

    let tabAlive = false;
    try {
        tabAlive = window.sessionStorage.getItem(TAB_ALIVE_KEY) === '1';
    } catch {
        return true;
    }

    if (!tabAlive && logoutForm instanceof HTMLFormElement) {
        const shell = document.querySelector('.admin-shell');
        if (shell) {
            shell.setAttribute('hidden', '');
        }

        let autoFlag = logoutForm.querySelector('input[name="auto_logout"]');
        if (!(autoFlag instanceof HTMLInputElement)) {
            autoFlag = document.createElement('input');
            autoFlag.type = 'hidden';
            autoFlag.name = 'auto_logout';
            logoutForm.appendChild(autoFlag);
        }
        autoFlag.value = '1';
        logoutForm.submit();
        return false;
    }

    return true;
}
