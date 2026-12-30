const TAB_ALIVE_KEY = 'studio_admin_tab_alive';
const CHANNEL_NAME = 'studio_admin_session';
const PING_WAIT_MS = 180;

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

function createChannel() {
    try {
        if (typeof window.BroadcastChannel === 'function') {
            return new window.BroadcastChannel(CHANNEL_NAME);
        }
    } catch {
        // Fallback when BroadcastChannel is restricted
    }
    return null;
}

function triggerAutoLogout(logoutForm) {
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
}

export function enforceAdminTabSession() {
    if (document.body?.classList.contains('admin-login-body')) {
        return true;
    }

    if (!canUseSessionStorage()) {
        return true;
    }

    const channel = createChannel();
    const logoutForm = document.querySelector('[data-admin-logout-form]');

    const isMarkedAlive = () => {
        try {
            return window.sessionStorage.getItem(TAB_ALIVE_KEY) === '1';
        } catch {
            return false;
        }
    };

    const markAlive = () => {
        try {
            window.sessionStorage.setItem(TAB_ALIVE_KEY, '1');
        } catch {
            // Ignore storage errors
        }
    };

    const clearAlive = () => {
        try {
            window.sessionStorage.removeItem(TAB_ALIVE_KEY);
        } catch {
            // Ignore storage errors
        }
    };

    if (channel) {
        channel.addEventListener('message', (event) => {
            const type = event?.data?.type;
            if (type === 'ping' && isMarkedAlive()) {
                channel.postMessage({ type: 'pong' });
            } else if (type === 'logout') {
                clearAlive();
            }
        });
    }

    if (logoutForm instanceof HTMLFormElement && logoutForm.dataset.tabGuardBound !== '1') {
        logoutForm.dataset.tabGuardBound = '1';
        logoutForm.addEventListener('submit', () => {
            const isAuto = logoutForm.querySelector('input[name="auto_logout"]')?.value === '1';
            clearAlive();
            if (!isAuto && channel) {
                try {
                    channel.postMessage({ type: 'logout' });
                } catch {
                    // Ignore channel errors on unload
                }
            }
        });
    }

    if (document.body?.getAttribute('data-admin-tab-init') === '1') {
        markAlive();
        document.body.removeAttribute('data-admin-tab-init');
        return true;
    }

    if (isMarkedAlive()) {
        return true;
    }

    if (!(logoutForm instanceof HTMLFormElement)) {
        return true;
    }

    if (!channel) {
        triggerAutoLogout(logoutForm);
        return false;
    }

    // Nouvel onglet : vérifier pendant 180 ms si un autre onglet admin est déjà ouvert
    const shell = document.querySelector('.admin-shell');
    if (shell) {
        shell.setAttribute('hidden', '');
    }

    let resolved = false;
    const onPong = (event) => {
        if (event?.data?.type !== 'pong' || resolved) return;
        resolved = true;
        channel.removeEventListener('message', onPong);
        markAlive();
        if (shell) {
            shell.removeAttribute('hidden');
        }
    };

    channel.addEventListener('message', onPong);
    try {
        channel.postMessage({ type: 'ping' });
    } catch {
        triggerAutoLogout(logoutForm);
        return false;
    }

    window.setTimeout(() => {
        if (resolved) return;
        resolved = true;
        channel.removeEventListener('message', onPong);
        triggerAutoLogout(logoutForm);
    }, PING_WAIT_MS);

    return true;
}
