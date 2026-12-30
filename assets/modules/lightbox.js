let activeLightbox = null;

function setupGLightbox() {
    if (!window.GLightbox) return false;
    if (activeLightbox && typeof activeLightbox.destroy === 'function') {
        activeLightbox.destroy();
        activeLightbox = null;
    }
    if (document.querySelector('.glightbox')) {
        activeLightbox = window.GLightbox({
            touchNavigation: true,
            loop: true,
            closeButton: true,
            descPosition: 'bottom',
        });
        return true;
    }
    return false;
}

export function refreshLightbox() {
    return setupGLightbox();
}

export function initLightboxAndGalleries() {
    if (!setupGLightbox() && document.querySelector('.glightbox')) {
        window.addEventListener('load', () => {
            setupGLightbox();
        }, { once: true });
    }

    if (document.documentElement.dataset.lightboxRefreshBound !== '1') {
        document.documentElement.dataset.lightboxRefreshBound = '1';
        window.addEventListener('portfolio:refresh-lightbox', () => {
            setupGLightbox();
        });
    }

    document.querySelectorAll('[data-project-gallery]').forEach((wrapper) => {
        const mainEl = wrapper.querySelector('[data-project-main-swiper]');
        const track = mainEl ? mainEl.querySelector('.swiper-wrapper') : null;
        if (!mainEl || !track) return;

        const slides = Array.from(track.querySelectorAll('.swiper-slide'));
        const prevBtn = wrapper.querySelector('[data-project-prev]');
        const nextBtn = wrapper.querySelector('[data-project-next]');
        const navBox = wrapper.querySelector('.project-swiper-nav');
        const thumbsEl = wrapper.querySelector('[data-project-thumbs-swiper]');
        const thumbs = Array.from(wrapper.querySelectorAll('[data-project-thumb]'));
        const captionEl = wrapper.querySelector('[data-project-caption]');
        const total = slides.length;

        if (total === 0) return;

        if (total <= 1) {
            if (navBox) navBox.hidden = true;
            if (thumbsEl) thumbsEl.hidden = true;
            if (captionEl && slides[0].dataset.caption) {
                captionEl.textContent = slides[0].dataset.caption;
            }
            return;
        }

        let currentIndex = 0;

        const pauseInactiveVideos = (activeIdx) => {
            slides.forEach((slide, idx) => {
                if (idx === activeIdx) return;
                slide.querySelectorAll('video').forEach((video) => {
                    if (!video.paused) {
                        video.pause();
                    }
                });
            });
        };

        const goTo = (targetIndex) => {
            const nextIndex = ((targetIndex % total) + total) % total;
            currentIndex = nextIndex;

            track.style.transform = `translate3d(-${currentIndex * 100}%, 0, 0)`;

            slides.forEach((slide, idx) => {
                const isActive = idx === currentIndex;
                slide.classList.toggle('is-active', isActive);
                slide.setAttribute('aria-hidden', isActive ? 'false' : 'true');
                slide.querySelectorAll('a, button').forEach((focusable) => {
                    focusable.setAttribute('tabindex', isActive ? '0' : '-1');
                });
            });

            thumbs.forEach((thumb, idx) => {
                const isActive = idx === currentIndex;
                thumb.classList.toggle('swiper-slide-thumb-active', isActive);
                thumb.classList.toggle('is-active', isActive);
                thumb.setAttribute('aria-current', isActive ? 'true' : 'false');
            });

            if (captionEl) {
                const nextCaption = slides[currentIndex].dataset.caption || '';
                captionEl.textContent = nextCaption;
                captionEl.hidden = nextCaption === '';
            }

            pauseInactiveVideos(currentIndex);
        };

        prevBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            goTo(currentIndex - 1);
        });

        nextBtn?.addEventListener('click', (e) => {
            e.preventDefault();
            goTo(currentIndex + 1);
        });

        thumbs.forEach((thumb) => {
            const target = Number(thumb.dataset.projectThumb);
            thumb.addEventListener('click', (e) => {
                e.preventDefault();
                goTo(target);
            });
            thumb.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    goTo(target);
                }
            });
        });

        wrapper.addEventListener('keydown', (e) => {
            const tag = (document.activeElement?.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || tag === 'video') return;
            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                goTo(currentIndex - 1);
            } else if (e.key === 'ArrowRight') {
                e.preventDefault();
                goTo(currentIndex + 1);
            }
        });

        // Navigation tactile (swipe horizontal)
        let touchStartX = null;
        let touchStartY = null;
        mainEl.addEventListener('touchstart', (e) => {
            if (e.touches.length !== 1) return;
            touchStartX = e.touches[0].clientX;
            touchStartY = e.touches[0].clientY;
        }, { passive: true });

        mainEl.addEventListener('touchend', (e) => {
            if (touchStartX === null || touchStartY === null || e.changedTouches.length === 0) return;
            const dx = e.changedTouches[0].clientX - touchStartX;
            const dy = e.changedTouches[0].clientY - touchStartY;
            touchStartX = null;
            touchStartY = null;
            if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)) {
                goTo(currentIndex + (dx < 0 ? 1 : -1));
            }
        }, { passive: true });

        wrapper.dataset.galleryReady = 'true';
        goTo(0);
    });
}
