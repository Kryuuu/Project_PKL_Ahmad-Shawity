(() => {
    const state = {
        statistics: window.__STATISTICS__ ?? { cards: [], charts: {} },
        testimonials: window.__TESTIMONIALS__?.entries ?? [],
        news: window.__NEWS__?.entries ?? [],
        partners: window.__PARTNERS__?.entries ?? [],
        dataError: window.__DATA_ERROR__,
    };

    const numberFormatter = new Intl.NumberFormat('id-ID');

    initNavToggle();
    initScrollSpy();
    initHeroSwiper();
    initStatistics(state, numberFormatter);
    initCharts(state, numberFormatter);
    initTestimonials(state);
    initNews(state);
    initPartners(state);
    initPeranCarousel();
    initAOS();

    if (state.dataError) {
        console.warn('Gagal memuat data dari database:', state.dataError);
    }

    function initNavToggle() {
        const toggle = document.getElementById('nav-toggle');
        const dropdown = document.getElementById('nav-dropdown');
        const body = document.body;
        if (!toggle || !dropdown) {
            return;
        }

        dropdown.classList.add('is-collapsible');
        dropdown.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        dropdown.setAttribute('aria-hidden', 'true');
        dropdown.style.maxHeight = '0px';

        const mediaQuery = window.matchMedia('(min-width: 768px)');
        const isDesktop = () => mediaQuery.matches;

        const setState = (isOpen) => {
            if (isDesktop()) {
                dropdown.classList.remove('is-open');
                dropdown.style.maxHeight = '';
                toggle.setAttribute('aria-expanded', 'false');
                dropdown.setAttribute('aria-hidden', 'true');
                body.classList.remove('nav-open');
                return;
            }

            dropdown.classList.toggle('is-open', isOpen);
            dropdown.style.maxHeight = isOpen ? `${dropdown.scrollHeight + 16}px` : '0px';
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            dropdown.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
            body.classList.toggle('nav-open', isOpen);
        };

        const closeDropdown = () => setState(false);

        toggle.addEventListener('click', () => {
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            setState(!expanded);
        });

        dropdown.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', closeDropdown);
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeDropdown();
            }
        });

        document.addEventListener('click', (event) => {
            if (!dropdown.contains(event.target) && !toggle.contains(event.target)) {
                closeDropdown();
            }
        });

        const handleBreakpoint = () => {
            if (isDesktop()) {
                dropdown.classList.remove('is-open');
                dropdown.style.maxHeight = '';
                toggle.setAttribute('aria-expanded', 'false');
                dropdown.setAttribute('aria-hidden', 'true');
                body.classList.remove('nav-open');
            } else {
                dropdown.style.maxHeight = '0px';
            }
        };

        if (typeof mediaQuery.addEventListener === 'function') {
            mediaQuery.addEventListener('change', handleBreakpoint);
        } else if (typeof mediaQuery.addListener === 'function') {
            mediaQuery.addListener(handleBreakpoint);
        }

        handleBreakpoint();
    }

    function initScrollSpy() {
        const links = Array.from(document.querySelectorAll('a.nav-link[href^="#"]'));
        if (!links.length || !window.IntersectionObserver) {
            return;
        }

        const sections = links
            .map((link) => {
                const target = document.querySelector(link.getAttribute('href'));
                return target ? { link, target } : null;
            })
            .filter(Boolean);

        if (!sections.length) {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    const matched = sections.find(({ target }) => target === entry.target);
                    if (!matched) {
                        return;
                    }
                    if (entry.isIntersecting) {
                        links.forEach((item) => item.classList.remove('active'));
                        matched.link.classList.add('active');
                    }
                });
            },
            {
                rootMargin: '-45% 0px -45% 0px',
                threshold: 0.1,
            }
        );

        sections.forEach(({ target }) => observer.observe(target));
    }

    function initHeroSwiper() {
        if (typeof Swiper === 'undefined') {
            return;
        }

        const heroElement = document.querySelector('.hero-swiper');
        if (heroElement) {
            new Swiper(heroElement, {
                loop: true,
                effect: 'fade',
                autoplay: {
                    delay: 5500,
                    disableOnInteraction: false,
                },
                pagination: {
                    el: heroElement.querySelector('.swiper-pagination'),
                    clickable: true,
                },
            });
        }
    }

    function initStatistics(appState, formatter) {
        const statGrid = document.querySelector('[data-stat-grid]');
        if (!statGrid) {
            return;
        }

        if (appState.dataError) {
            statGrid.innerHTML = `<div class="col-span-full text-center text-sm text-red-100 bg-red-500/20 border border-red-500/40 rounded-xl py-6 px-4">
                Terjadi kesalahan saat memuat statistik. Silakan cek konfigurasi database.
            </div>`;
            return;
        }

        const cards = appState.statistics.cards ?? [];
        if (!cards.length) {
            statGrid.innerHTML = `<div class="col-span-full text-center text-white/80 py-6 bg-white/10 backdrop-blur rounded-xl">
                Belum ada data statistik yang tersedia.
            </div>`;
            return;
        }

        statGrid.innerHTML = '';
        cards.forEach((card) => {
            const wrapper = document.createElement('div');
            wrapper.className = 'stat-card rounded-2xl p-6 md:p-7 lg:p-8 flex flex-col gap-3 backdrop-blur';

            if (card.icon) {
                const icon = document.createElement('img');
                icon.src = card.icon;
                icon.alt = card.label ?? 'Ikon statistik';
                icon.className = 'h-10 w-10 object-contain';
                wrapper.appendChild(icon);
            }

            const label = document.createElement('span');
            label.textContent = String(card.label ?? '');
            wrapper.appendChild(label);

            const value = document.createElement('span');
            value.textContent = formatter.format(Number(card.value ?? 0));
            wrapper.appendChild(value);

            statGrid.appendChild(wrapper);
        });
    }

    function initCharts(appState, formatter) {
        if (typeof ApexCharts === 'undefined') {
            return;
        }

        const charts = appState.statistics.charts ?? {};
        Object.entries(charts).forEach(([key, config]) => {
            const titleEl = document.querySelector(`[data-chart-title="${key}"]`);
            const canvasEl = document.getElementById(`chart-${key}`);
            if (!canvasEl) {
                return;
            }

            if (titleEl) {
                titleEl.textContent = config.title ?? 'Grafik';
            }

            const categories = (config.entries ?? []).map((item) => item.tahun);
            const seriesData = (config.entries ?? []).map((item) => Number(item.jumlah ?? 0));

            const chart = new ApexCharts(canvasEl, {
                chart: {
                    type: 'area',
                    height: config.height ?? 280,
                    background: 'transparent',
                    toolbar: { show: false },
                    fontFamily: 'Manrope, sans-serif',
                },
                series: [
                    {
                        name: config.title ?? 'Data',
                        data: seriesData,
                    },
                ],
                xaxis: {
                    categories,
                    labels: {
                        style: { colors: '#cbd5f5' },
                    },
                    axisTicks: { show: false },
                    axisBorder: { show: false },
                },
                yaxis: {
                    labels: {
                        formatter: (value) => formatter.format(value),
                        style: { colors: '#cbd5f5' },
                    },
                },
                dataLabels: { enabled: false },
                stroke: {
                    width: 3,
                    curve: 'smooth',
                },
                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 0.8,
                        opacityFrom: 0.75,
                        opacityTo: 0.1,
                        stops: [0, 95, 100],
                    },
                },
                grid: {
                    borderColor: 'rgba(255, 255, 255, 0.18)',
                    strokeDashArray: 4,
                },
                tooltip: {
                    theme: 'dark',
                    y: {
                        formatter: (value) => formatter.format(value),
                    },
                },
                colors: [config.color ?? '#38bdf8'],
            });

            chart.render();
        });
    }

    function initTestimonials(appState) {
        const wrapper = document.querySelector('[data-testimonial-wrapper]');
        const swiperContainer = document.querySelector('[data-testimonial-swiper]');
        if (!wrapper || !swiperContainer) {
            return;
        }

        const entries = appState.testimonials;
        wrapper.innerHTML = '';

        if (!entries.length) {
            wrapper.innerHTML = `<div class="swiper-slide">
                <div class="testimonial-card text-gray-400">Belum ada testimoni yang ditampilkan.</div>
            </div>`;
        } else {
            entries.forEach((entry) => {
                const slide = document.createElement('div');
                slide.className = 'swiper-slide';

                const card = document.createElement('div');
                card.className = 'testimonial-card';

                const text = document.createElement('p');
                text.className = 'testimonial-text';
                text.textContent = String(entry.quote ?? '');

                const author = document.createElement('div');
                author.className = 'testimonial-author';

                const avatar = document.createElement('div');
                avatar.className = 'h-12 w-12 rounded-full bg-primary/10 flex items-center justify-center text-primary font-semibold';
                avatar.textContent = (entry.name ?? 'UMKM')[0]?.toUpperCase() ?? 'U';

                const meta = document.createElement('div');
                const name = document.createElement('div');
                name.className = 'author-name';
                name.textContent = String(entry.name ?? 'UMKM Binaan');

                const role = document.createElement('div');
                role.className = 'author-role';
                role.textContent = String(entry.role ?? '');

                meta.appendChild(name);
                meta.appendChild(role);

                author.appendChild(avatar);
                author.appendChild(meta);

                card.appendChild(text);
                card.appendChild(author);

                slide.appendChild(card);
                wrapper.appendChild(slide);
            });
        }

        if (typeof Swiper !== 'undefined') {
            new Swiper(swiperContainer, {
                loop: entries.length > 1,
                spaceBetween: 24,
                autoplay: entries.length > 1 ? { delay: 6000, disableOnInteraction: false } : false,
                pagination: {
                    el: swiperContainer.querySelector('.swiper-pagination'),
                    clickable: true,
                },
                breakpoints: {
                    768: { slidesPerView: 1.5 },
                },
            });
        }
    }

    function initNews(appState) {
        const grid = document.querySelector('[data-news-grid]');
        const loadingState = document.querySelector('[data-news-loading]');
        if (!grid) {
            return;
        }

        if (loadingState) {
            loadingState.remove();
        }

        const entries = appState.news;
        if (!entries.length) {
            grid.innerHTML = `<div class="col-span-full text-center text-gray-500 py-12 border border-dashed border-gray-300 rounded-2xl">
                Belum ada berita yang dipublikasikan.
            </div>`;
            return;
        }

        grid.innerHTML = '';

        entries.forEach((entry) => {
            const article = document.createElement('article');
            article.className = 'news-card';

            if (entry.image) {
                const figure = document.createElement('figure');
                figure.className = 'aspect-video overflow-hidden';

                const img = document.createElement('img');
                img.src = entry.image;
                img.alt = entry.title ?? 'Berita Rumah BUMN';
                img.className = 'w-full h-full object-cover';

                figure.appendChild(img);
                article.appendChild(figure);
            }

            const body = document.createElement('div');
            body.className = 'flex flex-col gap-4 p-6 flex-1';

            if (entry.tag) {
                const tag = document.createElement('span');
                tag.className = 'inline-flex items-center self-start rounded-full bg-primary/10 text-primary text-xs font-semibold tracking-widest px-3 py-1 uppercase';
                tag.textContent = String(entry.tag);
                body.appendChild(tag);
            }

            const title = document.createElement('h3');
            title.className = 'text-xl font-semibold text-primary leading-tight';
            title.textContent = String(entry.title ?? '');
            body.appendChild(title);

            if (entry.excerpt) {
                const excerpt = document.createElement('p');
                excerpt.className = 'text-sm text-gray-600 leading-relaxed flex-1';
                excerpt.textContent = String(entry.excerpt);
                body.appendChild(excerpt);
            }

            if (entry.link) {
                const link = document.createElement('a');
                link.className = 'inline-flex items-center gap-2 text-secondary font-semibold hover:underline mt-auto';
                link.href = entry.link;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.textContent = 'Baca selengkapnya';

                const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                icon.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
                icon.setAttribute('viewBox', '0 0 24 24');
                icon.setAttribute('fill', 'none');
                icon.classList.add('h-4', 'w-4');

                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('stroke', 'currentColor');
                path.setAttribute('stroke-width', '1.5');
                path.setAttribute('stroke-linecap', 'round');
                path.setAttribute('stroke-linejoin', 'round');
                path.setAttribute('d', 'M13.5 4.5 21 12l-7.5 7.5M21 12H3');

                icon.appendChild(path);
                link.appendChild(icon);

                body.appendChild(link);
            }

            article.appendChild(body);
            grid.appendChild(article);
        });
    }

    function initPartners(appState) {
        const grid = document.querySelector('[data-partners-grid]');
        const marquee = document.querySelector('[data-partners-marquee]');
        if (!grid && !marquee) {
            return;
        }

        const entries = appState.partners ?? [];

        if (!entries.length) {
            if (grid) {
                grid.innerHTML = '<p class="text-gray-400 text-sm">Belum ada data mitra ditampilkan.</p>';
            }
            if (marquee) {
                marquee.innerHTML = '<span class="text-gray-400 text-sm">Belum ada data mitra ditampilkan.</span>';
            }
            return;
        }

        if (grid) {
            grid.innerHTML = '';
            entries.forEach((entry) => {
                grid.appendChild(buildPartnerNode(entry));
            });
        }

        if (marquee) {
            marquee.innerHTML = '';
            const repeats = Math.max(2, Math.ceil(8 / entries.length));
            for (let i = 0; i < repeats; i += 1) {
                entries.forEach((entry) => {
                    marquee.appendChild(buildPartnerNode(entry));
                });
            }
            const duration = Math.min(40, Math.max(18, entries.length * 3));
            marquee.style.animationDuration = `${duration}s`;
        }
    }

    function buildPartnerNode(entry) {
        const name = entry.name ?? 'Mitra Rumah BUMN';
        const logo = entry.logo ?? '';
        const url = entry.url ?? '';

        const createLabel = () => {
            const label = document.createElement('span');
            label.className = 'inline-flex items-center justify-center px-4 py-2 rounded-full border border-primary/30 text-primary font-semibold text-sm bg-primary/5 whitespace-nowrap';
            label.textContent = name;
            return label;
        };

        if (logo) {
            const img = document.createElement('img');
            img.src = logo;
            img.alt = name;
            img.loading = 'lazy';
            img.className = 'partner-logo';

            if (url) {
                const link = document.createElement('a');
                link.href = url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.title = name;
                link.appendChild(img);
                return link;
            }

            return img;
        }

        if (url) {
            const link = document.createElement('a');
            link.href = url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.title = name;
            link.appendChild(createLabel());
            return link;
        }

        return createLabel();
    }

    function initPeranCarousel() {
        const carousel = document.getElementById('peran-carousel');
        const prevBtn = document.getElementById('peran-prev');
        const nextBtn = document.getElementById('peran-next');
        if (!carousel || !prevBtn || !nextBtn) {
            return;
        }

        const cards = Array.from(carousel.querySelectorAll('.peran-card'));
        if (!cards.length) {
            prevBtn.disabled = true;
            nextBtn.disabled = true;
            return;
        }

        let currentIndex = 0;
        let maxIndex = 0;
        let cardWidth = 0;
        let gap = 0;

        const computeMetrics = () => {
            const styles = window.getComputedStyle(carousel);
            gap = parseFloat(styles.columnGap || styles.gap || '0');
            cardWidth = cards[0].getBoundingClientRect().width;
            const viewportWidth = carousel.parentElement?.getBoundingClientRect().width ?? cardWidth;
            const cardsPerView = Math.max(1, Math.round((viewportWidth + gap) / (cardWidth + gap)));
            maxIndex = Math.max(0, cards.length - cardsPerView);
            currentIndex = Math.min(currentIndex, maxIndex);
        };

        const applyTransform = () => {
            const offset = currentIndex * (cardWidth + gap);
            carousel.style.transform = `translateX(-${offset}px)`;
            prevBtn.disabled = currentIndex === 0;
            nextBtn.disabled = currentIndex >= maxIndex;
        };

        const update = () => {
            computeMetrics();
            applyTransform();
        };

        prevBtn.addEventListener('click', () => {
            if (currentIndex === 0) {
                return;
            }
            currentIndex -= 1;
            applyTransform();
        });

        nextBtn.addEventListener('click', () => {
            if (currentIndex >= maxIndex) {
                return;
            }
            currentIndex += 1;
            applyTransform();
        });

        let resizeTimer;
        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(update, 150);
        });

        requestAnimationFrame(update);
    }

    function initAOS() {
        if (window.AOS) {
            window.AOS.init({
                once: true,
                duration: 700,
                easing: 'ease-out-quart',
            });
        }
    }
})();
