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
        const hdItems = Array.from(root.querySelectorAll('[data-flipbook-hd-item]'));
        const jumpBtns = Array.from(root.querySelectorAll('[data-flipbook-jump]'));
        const totalSheets = sheets.length;
        const totalMobile = mobilePages.length;

        if (totalSheets === 0) return;

        const spreadLabels = [sheets[0].querySelector('.flipbook-face--front')?.dataset.label || '1re de couverture'];
        for (let i = 1; i < totalSheets; i += 1) {
            const leftLabel = sheets[i - 1].querySelector('.flipbook-face--back')?.dataset.label || '';
            const rightLabel = sheets[i].querySelector('.flipbook-face--front')?.dataset.label || '';
            spreadLabels.push(rightLabel || leftLabel || `Pages ${i * 2}–${i * 2 + 1}`);
        }
        spreadLabels.push(sheets[totalSheets - 1].querySelector('.flipbook-face--back')?.dataset.label || '4e de couverture');

        const mqMobile = window.matchMedia('(max-width: 860px)');
        let spread = 0;
        let mobileIdx = 0;
        let activeHdIndex = 0;
        let justSwiped = false;

        const render = () => {
            const isMobile = mqMobile.matches;

            if (isMobile) {
                mobileIdx = Math.max(0, Math.min(totalMobile - 1, mobileIdx));
                mobilePages.forEach((fig, i) => fig.classList.toggle('is-active', i === mobileIdx));
                const activeFig = mobilePages[mobileIdx];
                activeHdIndex = mobileIdx;
                if (indicator) indicator.textContent = `${activeFig.dataset.label || ''} (${mobileIdx + 1}/${totalMobile})`;
                if (caption) caption.textContent = activeFig.dataset.caption || '';
                if (hdLink) hdLink.href = activeFig.dataset.src || hdLink.href;
                if (prevBtn) prevBtn.disabled = mobileIdx <= 0;
                if (nextBtn) nextBtn.disabled = mobileIdx >= totalMobile - 1;
                return;
            }

            spread = Math.max(0, Math.min(totalSheets, spread));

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
                activeHdIndex = 0;
            } else if (spread === totalSheets) {
                activeFace = sheets[totalSheets - 1].querySelector('.flipbook-face--back');
                activeHdIndex = Math.max(0, hdItems.length - 1);
            } else {
                activeFace = sheets[spread].querySelector('.flipbook-face--front');
                activeHdIndex = Math.min(Math.max(0, hdItems.length - 1), spread * 2);
            }

            if (caption && activeFace) {
                caption.textContent = activeFace.dataset.caption || '';
            }
            if (hdLink && activeFace) {
                hdLink.href = activeFace.dataset.src || hdLink.href;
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

        hdLink?.addEventListener('click', (e) => {
            const targetItem = hdItems[activeHdIndex];
            if (targetItem) {
                e.preventDefault();
                targetItem.click();
            }
        });

        prevBtn?.addEventListener('click', goPrev);
        nextBtn?.addEventListener('click', goNext);

        root.querySelectorAll('[data-flip-next]').forEach((el) => el.addEventListener('click', (e) => {
            e.stopPropagation();
            if (justSwiped) return;
            goNext();
        }));
        root.querySelectorAll('[data-flip-prev]').forEach((el) => el.addEventListener('click', (e) => {
            e.stopPropagation();
            if (justSwiped) return;
            goPrev();
        }));

        jumpBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                const rawTarget = Number(btn.dataset.flipbookJump);
                spread = Math.max(0, Math.min(totalSheets, Number.isNaN(rawTarget) ? 0 : rawTarget));
                mobileIdx = Math.min(totalMobile - 1, spread === 0 ? 0 : (spread === totalSheets ? totalMobile - 1 : spread * 2));
                render();
            });
        });

        root.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowRight') {
                e.preventDefault();
                goNext();
            } else if (e.key === 'ArrowLeft') {
                e.preventDefault();
                goPrev();
            }
        });

        let startX = null;
        let startY = null;
        const onStart = (e) => {
            const pt = e.touches ? e.touches[0] : e;
            startX = pt.clientX;
            startY = pt.clientY;
        };
        const onEnd = (e) => {
            if (startX === null || startY === null) return;
            const pt = e.changedTouches ? e.changedTouches[0] : e;
            const dx = pt.clientX - startX;
            const dy = pt.clientY - startY;
            startX = null;
            startY = null;
            if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) {
                justSwiped = true;
                window.setTimeout(() => { justSwiped = false; }, 220);
                if (dx < 0) goNext();
                if (dx > 0) goPrev();
            }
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
