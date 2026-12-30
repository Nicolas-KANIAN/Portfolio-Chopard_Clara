function parseRgb(str, fallback) {
    const parts = (str || '').split(',').map((n) => Number(n.trim()));
    if (parts.length !== 3 || parts.some((n) => Number.isNaN(n))) return fallback;
    return parts;
}

function lerpRgb(a, b, t) {
    return [
        Math.round(a[0] + (b[0] - a[0]) * t),
        Math.round(a[1] + (b[1] - a[1]) * t),
        Math.round(a[2] + (b[2] - a[2]) * t),
    ];
}

export function initScrollytelling(getHeaderH) {
    document.querySelectorAll('[data-carte-story]').forEach((section) => {
        const track = section.querySelector('[data-story-track]');
        const sticky = section.querySelector('[data-story-sticky]');
        const copies = Array.from(section.querySelectorAll('[data-story-copy]'));
        const visuals = Array.from(section.querySelectorAll('[data-story-visual]'));
        const jumpBtns = Array.from(section.querySelectorAll('[data-story-jump]'));
        const backdrop = section.querySelector('[data-story-backdrop]');
        const prevBtn = section.querySelector('[data-story-prev]');
        const nextBtn = section.querySelector('[data-story-next]');
        const hint = section.querySelector('[data-story-hint]');
        const total = copies.length;

        if (track && total > 0) {
            track.style.setProperty('--slide-count', String(total));
        }

        const mobileEl = section.querySelector('[data-carte-mobile-swiper]');
        const mobilePrev = section.querySelector('[data-carte-mobile-prev]');
        const mobileNext = section.querySelector('[data-carte-mobile-next]');
        if (total <= 1) {
            if (prevBtn) prevBtn.disabled = true;
            if (nextBtn) nextBtn.disabled = true;
            if (mobilePrev) mobilePrev.disabled = true;
            if (mobileNext) mobileNext.disabled = true;
        }
        if (window.Swiper && mobileEl) {
            new window.Swiper(mobileEl, {
                spaceBetween: 16,
                slidesPerView: 1.08,
                grabCursor: total > 1,
                keyboard: { enabled: total > 1 },
                breakpoints: {
                    640: { slidesPerView: 2, spaceBetween: 20 },
                },
                navigation: {
                    prevEl: mobilePrev,
                    nextEl: mobileNext,
                },
                pagination: {
                    el: section.querySelector('[data-carte-mobile-pagination]'),
                    clickable: true,
                },
            });
        }

        if (!track || !sticky || total === 0) return;

        const themes = copies.map((c) => ({
            bg: parseRgb(c.dataset.bgRgb, [244, 231, 220]),
            glow: parseRgb(c.dataset.glowRgb, [148, 36, 36]),
            accent: parseRgb(c.dataset.accentRgb, [122, 28, 28]),
            short: c.dataset.shortTitle || '',
        }));

        const isAdminPreview = document.body.classList.contains('is-admin-preview')
            || new URLSearchParams(window.location.search).get('admin_preview') === '1';
        const mqDisabled = window.matchMedia('(max-width: 960px), (prefers-reduced-motion: reduce)');
        const isMotionDisabled = () => mqDisabled.matches || document.body.classList.contains('motion-static');
        const mqFinePointer = window.matchMedia('(pointer: fine)');
        const staggerLists = copies.map((c) => Array.from(c.querySelectorAll('[data-stagger]')));
        let currentActive = -1;
        let rafId = null;
        let targetProgress = 0;
        let smoothProgress = 0;
        let hasRenderedOnce = false;

        const END_DWELL_RATIO = 0.12;
        const pad2 = (n) => String(n).padStart(2, '0');

        const computeTargetProgress = () => {
            if (isAdminPreview) return smoothProgress;
            const rect = track.getBoundingClientRect();
            const headerH = getHeaderH();
            const rawTotal = track.offsetHeight - sticky.offsetHeight;
            if (rawTotal < 40) return 0;
            const scrolled = Math.min(rawTotal, Math.max(0, headerH - rect.top));
            return scrolled / rawTotal;
        };

        const applyDwell = (rawF) => {
            if (total <= 1) return 0;
            const seg = Math.floor(rawF);
            if (seg >= total - 1) return total - 1;
            const local = rawF - seg;
            if (local <= 0.13) return seg;
            if (local >= 0.87) return seg + 1;
            const t = (local - 0.13) / 0.74;
            const eased = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
            return seg + eased;
        };

        const renderProgress = (rawProgress) => {
            const effectiveProgress = Math.min(1, rawProgress / (1 - END_DWELL_RATIO));
            const rawF = effectiveProgress * Math.max(1, total - 1);
            const f = applyDwell(rawF);
            const idx0 = Math.max(0, Math.min(total - 1, Math.floor(f)));
            const idx1 = Math.max(0, Math.min(total - 1, idx0 + 1));
            const frac = f - idx0;
            const activeIdx = Math.max(0, Math.min(total - 1, Math.round(f)));

            const bgRgb = lerpRgb(themes[idx0].bg, themes[idx1].bg, frac);
            const glowRgb = lerpRgb(themes[idx0].glow, themes[idx1].glow, frac);
            const accRgb = lerpRgb(themes[idx0].accent, themes[idx1].accent, frac);
            sticky.style.setProperty('--story-bg', `rgb(${bgRgb[0]}, ${bgRgb[1]}, ${bgRgb[2]})`);
            sticky.style.setProperty('--story-glow', `rgba(${glowRgb[0]}, ${glowRgb[1]}, ${glowRgb[2]}, 0.20)`);
            sticky.style.setProperty('--story-accent', `rgb(${accRgb[0]}, ${accRgb[1]}, ${accRgb[2]})`);

            sticky.style.setProperty('--aura-shift', `${((effectiveProgress - 0.5) * -96).toFixed(1)}px`);
            sticky.style.setProperty('--backdrop-shift', `${((0.5 - effectiveProgress) * 180).toFixed(1)}px`);

            if (hint) {
                hint.classList.toggle('is-hidden', rawProgress > 0.05);
            }

            jumpBtns.forEach((btn, i) => {
                const isAct = i === activeIdx;
                btn.classList.toggle('is-active', isAct);
                btn.classList.toggle('is-visited', i < activeIdx);
                btn.setAttribute('aria-current', isAct ? 'step' : 'false');
            });

            if (activeIdx !== currentActive) {
                currentActive = activeIdx;
                if (backdrop) {
                    backdrop.textContent = pad2(activeIdx + 1);
                }
                if (prevBtn) prevBtn.disabled = activeIdx <= 0;
                if (nextBtn) nextBtn.disabled = activeIdx >= total - 1;
            }

            for (let i = 0; i < total; i += 1) {
                const delta = i - f;
                const absD = Math.abs(delta);
                const copy = copies[i];
                const vis = visuals[i];

                if (copy) {
                    const cOpacity = Math.max(0, Math.min(1, 1 - absD * 1.8));
                    const isAct = i === activeIdx;
                    copy.style.opacity = cOpacity.toFixed(3);
                    copy.style.visibility = cOpacity > 0.015 ? 'visible' : 'hidden';
                    copy.classList.toggle('is-active', isAct);
                    copy.setAttribute('aria-hidden', isAct ? 'false' : 'true');
                    copy.querySelectorAll('a').forEach((link) => {
                        link.tabIndex = isAct ? 0 : -1;
                    });

                    staggerLists[i].forEach((el) => {
                        const level = Number(el.dataset.stagger || 1);
                        const yOffset = delta * (18 + level * 10);
                        const localOp = Math.max(0, Math.min(1, 1 - absD * (1.45 + level * 0.14)));
                        el.style.transform = `translate3d(0, ${yOffset.toFixed(1)}px, 0)`;
                        el.style.opacity = localOp.toFixed(3);
                    });
                }

                if (vis) {
                    const isAct = i === activeIdx;
                    if (absD >= 0.48) {
                        vis.style.opacity = '0';
                        vis.style.visibility = 'hidden';
                        vis.classList.remove('is-active');
                        vis.tabIndex = -1;
                        continue;
                    }

                    const tx = delta * 72;
                    const ty = delta * 88;
                    const rot = delta * 3.2;
                    const scale = Math.max(0.88, 1 - absD * 0.22);
                    const vOpacity = Math.max(0, Math.min(1, 1 - absD * 2.25));
                    const isVisible = vOpacity > 0.015;

                    vis.style.opacity = vOpacity.toFixed(3);
                    vis.style.visibility = isVisible ? 'visible' : 'hidden';
                    vis.style.zIndex = isAct ? '2' : '1';
                    vis.style.transform = `translate3d(${tx.toFixed(1)}px, ${ty.toFixed(1)}px, 0) scale(${scale.toFixed(3)}) rotate(${rot.toFixed(2)}deg)`;
                    const interactive = isAct && vOpacity > 0.35;
                    vis.classList.toggle('is-active', interactive);
                    vis.tabIndex = interactive ? 0 : -1;
                }
            }
        };

        const tick = () => {
            rafId = null;
            if (isMotionDisabled()) return;

            const diff = targetProgress - smoothProgress;
            if (!hasRenderedOnce || Math.abs(diff) < 0.00035) {
                smoothProgress = targetProgress;
                hasRenderedOnce = true;
                renderProgress(smoothProgress);
                return;
            }

            smoothProgress += diff * 0.13;
            renderProgress(smoothProgress);
            rafId = window.requestAnimationFrame(tick);
        };

        const scheduleUpdate = () => {
            if (isMotionDisabled()) return;
            targetProgress = computeTargetProgress();
            if (rafId === null) {
                rafId = window.requestAnimationFrame(tick);
            }
        };

        const setStaticIndex = (targetIdx) => {
            const clamped = Math.max(0, Math.min(total - 1, targetIdx));
            const progress = total > 1 ? (clamped / (total - 1)) * (1 - END_DWELL_RATIO) : 0;
            targetProgress = progress;
            smoothProgress = progress;
            hasRenderedOnce = true;
            renderProgress(progress);
            if (hint) {
                hint.classList.add('is-hidden');
            }
        };

        const scrollToIndex = (targetIdx) => {
            if (isAdminPreview) {
                setStaticIndex(targetIdx);
                return;
            }
            const clamped = Math.max(0, Math.min(total - 1, targetIdx));
            const totalScroll = Math.max(1, track.offsetHeight - sticky.offsetHeight);
            const trackTopDoc = window.scrollY + track.getBoundingClientRect().top;
            let ratio = total > 1 ? (clamped / (total - 1)) * (1 - END_DWELL_RATIO) : 0;
            if (clamped === total - 1) {
                ratio = Math.min(0.96, ratio + 0.04);
            }
            const targetY = trackTopDoc - getHeaderH() + ratio * totalScroll;
            window.scrollTo({ top: targetY, behavior: 'smooth' });
        };

        jumpBtns.forEach((btn) => {
            btn.addEventListener('click', () => scrollToIndex(Number(btn.dataset.storyJump)));
        });
        prevBtn?.addEventListener('click', () => scrollToIndex((currentActive < 0 ? 0 : currentActive) - 1));
        nextBtn?.addEventListener('click', () => scrollToIndex((currentActive < 0 ? 0 : currentActive) + 1));

        if (mqFinePointer.matches) {
            const resetTilts = () => {
                sticky.querySelectorAll('[data-story-tilt]').forEach((frame) => {
                    frame.style.setProperty('--tilt-x', '0deg');
                    frame.style.setProperty('--tilt-y', '0deg');
                    frame.style.setProperty('--shift-x', '0px');
                    frame.style.setProperty('--shift-y', '0px');
                });
            };
            sticky.addEventListener('pointermove', (e) => {
                if (isMotionDisabled()) return;
                const activeFrame = visuals[currentActive]?.querySelector('[data-story-tilt]');
                if (!activeFrame) return;
                const rect = sticky.getBoundingClientRect();
                const nx = ((e.clientX - rect.left) / rect.width) - 0.5;
                const ny = ((e.clientY - rect.top) / rect.height) - 0.5;
                activeFrame.style.setProperty('--tilt-x', `${(nx * 2.8).toFixed(2)}deg`);
                activeFrame.style.setProperty('--tilt-y', `${(-ny * 2.4).toFixed(2)}deg`);
                activeFrame.style.setProperty('--shift-x', `${(nx * 10).toFixed(1)}px`);
                activeFrame.style.setProperty('--shift-y', `${(ny * 8).toFixed(1)}px`);
            });
            sticky.addEventListener('pointerleave', resetTilts);
        }

        document.addEventListener('keydown', (e) => {
            if (isMotionDisabled()) return;
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            const tag = (document.activeElement?.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select') return;
            const rect = track.getBoundingClientRect();
            const isInView = rect.top <= getHeaderH() + 80 && rect.bottom >= window.innerHeight * 0.45;
            if (!isInView) return;
            e.preventDefault();
            scrollToIndex((currentActive < 0 ? 0 : currentActive) + (e.key === 'ArrowRight' ? 1 : -1));
        });

        if (isAdminPreview) {
            setStaticIndex(0);
            return;
        }

        window.addEventListener('scroll', scheduleUpdate, { passive: true });
        window.addEventListener('resize', scheduleUpdate);
        window.addEventListener('portfolio:header-resize', scheduleUpdate);
        if (typeof mqDisabled.addEventListener === 'function') {
            mqDisabled.addEventListener('change', () => {
                hasRenderedOnce = false;
                scheduleUpdate();
            });
        }

        targetProgress = computeTargetProgress();
        smoothProgress = targetProgress;
        renderProgress(smoothProgress);
        hasRenderedOnce = true;
    });
}
