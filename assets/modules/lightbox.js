export function initLightboxAndGalleries() {
    if (window.GLightbox && document.querySelector('.glightbox')) {
        window.GLightbox({
            touchNavigation: true,
            loop: true,
            closeButton: true,
            descPosition: 'bottom',
        });
    }

    document.querySelectorAll('[data-project-gallery]').forEach((wrapper) => {
        const mainEl = wrapper.querySelector('[data-project-main-swiper]');
        const thumbsEl = wrapper.querySelector('[data-project-thumbs-swiper]');
        const captionEl = wrapper.querySelector('[data-project-caption]');
        if (!window.Swiper || !mainEl) return;

        let thumbsSwiper = null;
        if (thumbsEl) {
            const count = thumbsEl.querySelectorAll('.swiper-slide').length;
            thumbsSwiper = new window.Swiper(thumbsEl, {
                spaceBetween: 10,
                slidesPerView: Math.min(4, count),
                freeMode: true,
                watchSlidesProgress: true,
                breakpoints: {
                    640: { slidesPerView: Math.min(5, count) },
                    1024: { slidesPerView: Math.min(6, count) },
                },
            });
        }

        const mainSwiper = new window.Swiper(mainEl, {
            spaceBetween: 16,
            grabCursor: true,
            autoHeight: false,
            keyboard: { enabled: true },
            navigation: {
                prevEl: wrapper.querySelector('[data-project-prev]'),
                nextEl: wrapper.querySelector('[data-project-next]'),
            },
            thumbs: thumbsSwiper ? { swiper: thumbsSwiper } : undefined,
        });

        const updateCaption = () => {
            if (!captionEl) return;
            const active = mainSwiper.slides[mainSwiper.activeIndex];
            if (active && active.dataset.caption) {
                captionEl.textContent = active.dataset.caption;
            }
        };

        mainSwiper.on('slideChange', updateCaption);
        updateCaption();
    });
}
