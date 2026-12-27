export function initEditorialAnimations(prefersReducedMotion) {
    const animatedEls = Array.from(document.querySelectorAll('[data-anim]'));
    const drawSvgs = Array.from(document.querySelectorAll('[data-svg-draw]'));

    const svgShapeMap = new Map();
    if (!prefersReducedMotion && drawSvgs.length > 0) {
        drawSvgs.forEach((svg) => {
            const shapes = Array.from(svg.querySelectorAll('path, line, rect, ellipse, circle')).filter(
                (el) => typeof el.getTotalLength === 'function'
            );
            shapes.forEach((el) => {
                try {
                    const len = el.getTotalLength();
                    if (!Number.isFinite(len) || len <= 0) return;
                    el.style.strokeDasharray = `${len.toFixed(1)}`;
                    el.style.strokeDashoffset = `${len.toFixed(1)}`;
                } catch {
                    // Ignore les primitives non mesurables
                }
            });
            svgShapeMap.set(svg, shapes);
        });
    }

    const triggerSvgDraw = (container) => {
        container.querySelectorAll('[data-svg-draw]').forEach((svg, svgIdx) => {
            const shapes = svgShapeMap.get(svg);
            if (!shapes || svg.dataset.drawn === '1') return;
            svg.dataset.drawn = '1';
            shapes.forEach((el, i) => {
                const delay = svgIdx * 90 + Math.min(i * 22, 220);
                el.style.transition = `stroke-dashoffset 700ms cubic-bezier(0.22, 1, 0.36, 1) ${delay}ms`;
                el.style.strokeDashoffset = '0';
            });
        });
    };

    const revealElement = (el) => {
        el.classList.add('is-inview');
        if (el.dataset.anim === 'shelf-showcase') {
            triggerSvgDraw(el);
        }
    };

    if (prefersReducedMotion || typeof window.IntersectionObserver !== 'function') {
        animatedEls.forEach(revealElement);
    } else if (animatedEls.length > 0) {
        const pendingEls = new Set();
        let safetyRaf = false;
        let safetyScrollBound = false;

        const revealPendingInViewport = () => {
            safetyRaf = false;
            if (pendingEls.size === 0) return;
            const thresholdY = window.innerHeight * 0.98;
            pendingEls.forEach((el) => {
                if (el.hidden) return;
                const rect = el.getBoundingClientRect();
                if (rect.top < thresholdY && rect.bottom > -20) {
                    revealElement(el);
                    io.unobserve(el);
                    pendingEls.delete(el);
                }
            });
            if (pendingEls.size === 0 && safetyScrollBound) {
                window.removeEventListener('scroll', scheduleSafetyCheck);
                window.removeEventListener('resize', scheduleSafetyCheck);
                safetyScrollBound = false;
            }
        };

        const scheduleSafetyCheck = () => {
            if (safetyRaf || pendingEls.size === 0) return;
            safetyRaf = true;
            window.requestAnimationFrame(revealPendingInViewport);
        };

        const io = new window.IntersectionObserver(
            (entries, observer) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;
                    revealElement(entry.target);
                    observer.unobserve(entry.target);
                    pendingEls.delete(entry.target);
                });
            },
            { threshold: 0.02, rootMargin: '0px 0px -20px 0px' }
        );

        animatedEls.forEach((el) => {
            if (el.hidden) return;
            const rect = el.getBoundingClientRect();
            if (rect.top < window.innerHeight * 0.98 && rect.bottom > 0) {
                revealElement(el);
            } else {
                pendingEls.add(el);
                io.observe(el);
            }
        });

        if (pendingEls.size > 0) {
            window.addEventListener('scroll', scheduleSafetyCheck, { passive: true });
            window.addEventListener('resize', scheduleSafetyCheck);
            safetyScrollBound = true;
        }
    }

    // Tracé vertical de la frise chronologique au scroll (/le-parcours)
    const timelineTracks = Array.from(document.querySelectorAll('[data-timeline-track]'));
    if (!prefersReducedMotion && timelineTracks.length > 0) {
        let tlRaf = false;
        const updateTimelines = () => {
            tlRaf = false;
            const triggerY = window.innerHeight * 0.72;
            timelineTracks.forEach((track) => {
                const rect = track.getBoundingClientRect();
                const progress = Math.max(0, Math.min(1, (triggerY - rect.top) / Math.max(1, rect.height)));
                track.style.setProperty('--timeline-progress', progress.toFixed(4));
            });
        };
        const scheduleTimelines = () => {
            if (tlRaf) return;
            tlRaf = true;
            window.requestAnimationFrame(updateTimelines);
        };
        window.addEventListener('scroll', scheduleTimelines, { passive: true });
        window.addEventListener('resize', scheduleTimelines);
        updateTimelines();
    }

    // Micro-parallaxe sobre <= ±8px sur « Mais qui suis-je ? » (desktop uniquement)
    const bioParallaxEls = Array.from(document.querySelectorAll('[data-bio-parallax]'));
    if (!prefersReducedMotion && bioParallaxEls.length > 0) {
        const mqDesktopBio = window.matchMedia('(min-width: 961px)');
        let bioRaf = false;
        const updateBioParallax = () => {
            bioRaf = false;
            if (!mqDesktopBio.matches) {
                bioParallaxEls.forEach((el) => el.style.setProperty('--bio-shift', '0px'));
                return;
            }
            const vh = window.innerHeight;
            bioParallaxEls.forEach((el) => {
                const maxPx = Number(el.dataset.bioParallax || 0);
                const rect = el.getBoundingClientRect();
                const center = rect.top + rect.height / 2;
                const normalized = Math.max(-1, Math.min(1, (center - vh / 2) / (vh * 0.7)));
                const shift = Math.max(-8, Math.min(8, normalized * maxPx));
                el.style.setProperty('--bio-shift', `${shift.toFixed(2)}px`);
            });
        };
        const scheduleBio = () => {
            if (bioRaf) return;
            bioRaf = true;
            window.requestAnimationFrame(updateBioParallax);
        };
        window.addEventListener('scroll', scheduleBio, { passive: true });
        window.addEventListener('resize', scheduleBio);
        updateBioParallax();
    }
}
