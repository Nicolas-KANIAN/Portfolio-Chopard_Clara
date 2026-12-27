export function initFlipbook() {
    document.querySelectorAll('[data-flipbook]').forEach((root) => {
        const book = root.querySelector('[data-flipbook-book]');
        const sheets = Array.from(root.querySelectorAll('[data-flipbook-sheet]'));
        const mobilePages = Array.from(root.querySelectorAll('[data-mobile-page]'));
        const prevBtn = root.querySelector('[data-flipbook-prev-btn]');
        const nextBtn = root.querySelector('[data-flipbook-next-btn]');
        const indicator = root.querySelector('[data-flipbook-indicator]');
        const caption = root.querySelector('[data-flipbook-caption]');
        const hdLink = root.querySelector('[data-flipbook-hd]');
        const jumpBtns = Array.from(root.querySelectorAll('[data-flipbook-jump]'));
        const totalSheets = sheets.length;
        const totalMobile = mobilePages.length;

        if (totalSheets === 0) return;

        const spreadLabels = [
            '1re de couverture',
            'Pages 2–3 · Garde & Sommaire',
            'Pages 4–5 · Pâtes fraîches & plats',
            'Pages 6–7 · Douceurs de l’Italie',
            '4e de couverture',
        ];

        const mqMobile = window.matchMedia('(max-width: 860px)');
        let spread = 0;
        let mobileIdx = 0;

        const render = () => {
            const isMobile = mqMobile.matches;

            if (isMobile) {
                mobilePages.forEach((fig, i) => fig.classList.toggle('is-active', i === mobileIdx));
                const activeFig = mobilePages[mobileIdx];
                if (indicator) indicator.textContent = `${activeFig.dataset.label || ''} (${mobileIdx + 1}/${totalMobile})`;
                if (caption) caption.textContent = activeFig.dataset.caption || '';
                if (hdLink) hdLink.href = activeFig.dataset.src || hdLink.href;
                if (prevBtn) prevBtn.disabled = mobileIdx <= 0;
                if (nextBtn) nextBtn.disabled = mobileIdx >= totalMobile - 1;
                return;
            }

            if (book) {
                book.classList.toggle('is-cover-front', spread === 0);
                book.classList.toggle('is-cover-back', spread === totalSheets);
                book.classList.toggle('is-open', spread > 0 && spread < totalSheets);
            }

            sheets.forEach((sheet, i) => {
                const flipped = i < spread;
                sheet.classList.toggle('is-flipped', flipped);
                sheet.style.zIndex = String(flipped ? i + 1 : totalSheets - i);
            });

            if (indicator) indicator.textContent = spreadLabels[spread] || '';

            let activeFace = null;
            if (spread === 0) {
                activeFace = sheets[0].querySelector('.flipbook-face--front');
            } else if (spread === totalSheets) {
                activeFace = sheets[totalSheets - 1].querySelector('.flipbook-face--back');
            } else {
                activeFace = sheets[spread].querySelector('.flipbook-face--front');
            }

            if (caption && activeFace) {
                caption.textContent = activeFace.dataset.caption || '';
            }
            if (hdLink && activeFace) {
                hdLink.href = activeFace.dataset.src || hdLink.href;
                hdLink.dataset.description = activeFace.dataset.caption || '';
            }

            if (prevBtn) prevBtn.disabled = spread <= 0;
            if (nextBtn) nextBtn.disabled = spread >= totalSheets;

            jumpBtns.forEach((btn) => {
                btn.classList.toggle('is-active', Number(btn.dataset.flipbookJump) === spread);
            });
        };

        const goPrev = () => {
            if (mqMobile.matches) {
                if (mobileIdx > 0) { mobileIdx -= 1; render(); }
            } else if (spread > 0) {
                spread -= 1;
                render();
            }
        };

        const goNext = () => {
            if (mqMobile.matches) {
                if (mobileIdx < totalMobile - 1) { mobileIdx += 1; render(); }
            } else if (spread < totalSheets) {
                spread += 1;
                render();
            }
        };

        prevBtn?.addEventListener('click', goPrev);
        nextBtn?.addEventListener('click', goNext);

        root.querySelectorAll('[data-flip-next]').forEach((el) => el.addEventListener('click', (e) => {
            e.stopPropagation();
            goNext();
        }));
        root.querySelectorAll('[data-flip-prev]').forEach((el) => el.addEventListener('click', (e) => {
            e.stopPropagation();
            goPrev();
        }));

        jumpBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                spread = Number(btn.dataset.flipbookJump);
                mobileIdx = Math.min(totalMobile - 1, spread === 0 ? 0 : (spread === totalSheets ? totalMobile - 1 : spread * 2));
                render();
            });
        });

        root.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight') goNext();
            if (e.key === 'ArrowLeft') goPrev();
        });

        let startX = null;
        const onStart = (e) => {
            startX = e.touches ? e.touches[0].clientX : e.clientX;
        };
        const onEnd = (e) => {
            if (startX === null) return;
            const endX = e.changedTouches ? e.changedTouches[0].clientX : e.clientX;
            const delta = endX - startX;
            startX = null;
            if (delta < -50) goNext();
            if (delta > 50) goPrev();
        };

        const stage = root.querySelector('[data-flipbook-stage]');
        const mobileStage = root.querySelector('[data-flipbook-mobile]');
        [stage, mobileStage].forEach((el) => {
            if (!el) return;
            el.addEventListener('pointerdown', onStart);
            el.addEventListener('pointerup', onEnd);
            el.addEventListener('touchstart', onStart, { passive: true });
            el.addEventListener('touchend', onEnd, { passive: true });
        });

        if (typeof mqMobile.addEventListener === 'function') {
            mqMobile.addEventListener('change', render);
        }
        render();
    });
}
