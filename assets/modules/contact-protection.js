function decodeProtectedValue(codes, key) {
    const k = Number(key);
    if (!codes || Number.isNaN(k)) return '';
    const chars = codes.split('.').map((part, idx) => String.fromCharCode(Number(part) - k - (idx % 5)));
    return chars.reverse().join('');
}

async function copyTextWithFallback(text) {
    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch {
            // Poursuite vers le fallback DOM
        }
    }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    document.body.appendChild(ta);
    ta.select();
    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch {
        ok = false;
    }
    document.body.removeChild(ta);
    return ok;
}

export function initProtectedContacts() {
    document.querySelectorAll('[data-protected-contact]').forEach((container) => {
        const trigger = container.querySelector('[data-protected-reveal]');
        if (!trigger) return;

        trigger.addEventListener('click', () => {
            const kind = container.dataset.kind || '';
            const decoded = decodeProtectedValue(container.dataset.c || '', container.dataset.k || '');
            if (!decoded) return;

            const link = document.createElement('a');
            link.className = 'protected-contact__link';
            link.textContent = decoded;
            if (kind === 'email') {
                link.href = 'mai' + 'lto:' + decoded;
            } else {
                const digits = decoded.replace(/[\s.\-()]+/g, '');
                const international = digits.startsWith('0') ? '+33' + digits.slice(1) : digits;
                link.href = 'te' + 'l:' + international;
            }

            const copyBtn = document.createElement('button');
            copyBtn.type = 'button';
            copyBtn.className = 'protected-contact__copy';
            copyBtn.textContent = 'Copier';
            copyBtn.setAttribute('aria-label', kind === 'email' ? 'Copier l’adresse e-mail' : 'Copier le numéro de téléphone');
            copyBtn.addEventListener('click', async () => {
                const copied = await copyTextWithFallback(decoded);
                copyBtn.textContent = copied ? 'Copié ✓' : 'Sélectionnez le texte';
                copyBtn.classList.toggle('is-copied', copied);
                window.setTimeout(() => {
                    copyBtn.textContent = 'Copier';
                    copyBtn.classList.remove('is-copied');
                }, 1800);
            });

            container.classList.remove('is-revealed');
            container.replaceChildren(link, copyBtn);
            void container.offsetWidth;
            container.classList.add('is-revealed');
            link.focus({ preventScroll: true });
        }, { once: true });
    });
}
