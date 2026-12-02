// Contador regressivo até a data de encerramento (window.MISSAO_END_DATE definido no index.php)
(function () {
    var endEl = document.getElementById('cd-end');
    if (!endEl || typeof MISSAO_END_DATE === 'undefined') return;

    var end = new Date(MISSAO_END_DATE).getTime();
    var days = document.getElementById('cd-days');
    var hours = document.getElementById('cd-hours');
    var mins = document.getElementById('cd-mins');
    var secs = document.getElementById('cd-secs');
    var initialized = false;
    var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function pad(n) { return String(n).padStart(2, '0'); }

    function updateNumber(element, value) {
        if (!element || element.textContent === value) return;

        element.textContent = value;

        if (!initialized || reducedMotion) {
            return;
        }

        if (typeof element.animate === 'function') {
            element.animate([
                { transform: 'scale(1)' },
                { transform: 'scale(1.15)', offset: 0.34 },
                { transform: 'scale(1)' }
            ], {
                duration: 360,
                easing: 'cubic-bezier(0.34, 1.56, 0.64, 1)'
            });
        }
    }

    function tick() {
        var now = Date.now();
        var diff = end - now;
        if (diff < 0) diff = 0;

        var d = Math.floor(diff / (1000 * 60 * 60 * 24));
        var h = Math.floor((diff / (1000 * 60 * 60)) % 24);
        var m = Math.floor((diff / (1000 * 60)) % 60);
        var s = Math.floor((diff / 1000) % 60);

        updateNumber(days, pad(d));
        updateNumber(hours, pad(h));
        updateNumber(mins, pad(m));
        updateNumber(secs, pad(s));

        initialized = true;
    }

    tick();
    setInterval(tick, 1000);
})();

// Animações gerais do painel. O conteúdo permanece visível caso o GSAP não carregue.
(function () {
    // A versão robusta e independente está em animations.js.
    if (window.MISSAO_NATIVE_ANIMATIONS) return;

    document.addEventListener('DOMContentLoaded', function () {
        var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var gsapAvailable = typeof window.gsap !== 'undefined';
        var animationsStarted = false;

        if (reducedMotion || !gsapAvailable) return;

        function observeOnce(element, callback, threshold) {
            if (!element) return;

            if (!('IntersectionObserver' in window)) {
                callback(element);
                return;
            }

            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) return;
                    observer.unobserve(entry.target);
                    callback(entry.target);
                });
            }, {
                threshold: threshold || 0.16,
                rootMargin: '0px 0px -7% 0px'
            });

            observer.observe(element);
        }

        function animateHeading(section) {
            var headingParts = section.querySelectorAll('.section-title, .section-sub, .legend');
            if (!headingParts.length) return;

            gsap.from(headingParts, {
                opacity: 0,
                y: 22,
                duration: 0.55,
                stagger: 0.08,
                ease: 'power3.out',
                clearProps: 'opacity,transform'
            });
        }

        function animateBars(elements, property, stagger, delay) {
            Array.from(elements).forEach(function (bar, index) {
                var target = bar.style[property];
                if (!target) return;

                var from = {};
                var to = {
                    duration: 0.9,
                    delay: (delay || 0) + index * (stagger || 0),
                    ease: 'power3.out'
                };

                from[property] = '0%';
                to[property] = target;
                gsap.fromTo(bar, from, to);
            });
        }

        function countUp(elements, stagger, delay) {
            Array.from(elements).forEach(function (element, index) {
                var original = element.textContent.trim();
                var match = original.match(/-?[\d.,]+/);
                if (!match) return;

                var normalized = match[0].replace(/\./g, '').replace(',', '.');
                var target = Number(normalized);
                if (!Number.isFinite(target)) return;

                var prefix = original.slice(0, match.index);
                var suffix = original.slice(match.index + match[0].length);
                var state = { value: 0 };

                element.textContent = prefix + '0' + suffix;

                gsap.to(state, {
                    value: target,
                    duration: 1,
                    delay: (delay || 0) + index * (stagger || 0),
                    ease: 'power2.out',
                    onUpdate: function () {
                        element.textContent = prefix
                            + Math.round(state.value).toLocaleString('pt-BR')
                            + suffix;
                    },
                    onComplete: function () {
                        element.textContent = original;
                    }
                });
            });
        }

        function animateHero() {
            gsap.from('.brand', {
                opacity: 0,
                y: -14,
                duration: 0.55,
                ease: 'power3.out',
                clearProps: 'opacity,transform'
            });

            gsap.from(document.querySelectorAll('.hero-title, .hero-sub, .countdown, .hero-updated'), {
                opacity: 0,
                y: 26,
                duration: 0.72,
                stagger: 0.11,
                ease: 'back.out(1.35)',
                clearProps: 'opacity,transform'
            });

            var heroArt = document.querySelector('.hero-art');
            if (!heroArt) return;

            var moveArt = gsap.quickTo(heroArt, 'y', {
                duration: 0.35,
                ease: 'power2.out'
            });
            var ticking = false;

            window.addEventListener('scroll', function () {
                if (ticking) return;
                ticking = true;

                window.requestAnimationFrame(function () {
                    moveArt(Math.min(46, window.scrollY * 0.12));
                    ticking = false;
                });
            }, { passive: true });
        }

        function animateStats(section) {
            var cards = section.querySelectorAll('.stat-card');

            gsap.from(cards, {
                opacity: 0,
                y: 28,
                scale: 0.97,
                duration: 0.62,
                stagger: 0.1,
                ease: 'back.out(1.35)',
                clearProps: 'opacity,transform'
            });

            countUp(section.querySelectorAll('.big'), 0.1, 0.1);
            animateBars(section.querySelectorAll('.progress-fill'), 'width', 0, 0.15);

            section.querySelectorAll('.donut').forEach(function (donut) {
                var target = Number(getComputedStyle(donut).getPropertyValue('--p')) || 0;
                gsap.fromTo(donut, {
                    '--p': 0,
                    scale: 0.82
                }, {
                    '--p': target,
                    scale: 1,
                    duration: 1,
                    delay: 0.2,
                    ease: 'power3.out',
                    clearProps: 'transform'
                });
            });
        }

        function animateCategories(section) {
            animateHeading(section);

            var donut = section.querySelector('.category-donut');
            if (donut) {
                gsap.fromTo(donut, {
                    clipPath: 'circle(0% at 50% 50%)',
                    rotate: -45,
                    scale: 0.84
                }, {
                    clipPath: 'circle(72% at 50% 50%)',
                    rotate: 0,
                    scale: 1,
                    duration: 0.95,
                    ease: 'back.out(1.3)',
                    clearProps: 'clipPath,transform'
                });
            }

            gsap.from(section.querySelectorAll('.category-legend li'), {
                opacity: 0,
                x: -20,
                duration: 0.45,
                stagger: 0.07,
                delay: 0.16,
                ease: 'power3.out',
                clearProps: 'opacity,transform'
            });
        }

        function animateRanking(section) {
            animateHeading(section);

            var podiumCards = section.querySelectorAll('.podium-card');
            gsap.from(podiumCards, {
                opacity: 0,
                x: 70,
                duration: 0.68,
                stagger: 0.14,
                ease: 'back.out(1.35)',
                clearProps: 'opacity,transform'
            });

            gsap.from(section.querySelectorAll('.podium-medal'), {
                opacity: 0,
                scale: 0.35,
                duration: 0.48,
                stagger: 0.14,
                delay: 0.2,
                ease: 'back.out(2.2)',
                clearProps: 'opacity,transform'
            });

            animateBars(section.querySelectorAll('.podium-track > div'), 'width', 0.14, 0.18);

            var rows = section.querySelectorAll('.rank-row');
            gsap.from(rows, {
                opacity: 0,
                x: 26,
                duration: 0.46,
                stagger: 0.055,
                delay: 0.2,
                ease: 'power3.out',
                clearProps: 'opacity,transform'
            });
            animateBars(section.querySelectorAll('.rank-row .rank-track > div'), 'width', 0.055, 0.28);
        }

        function animateBarChart(section) {
            animateHeading(section);
            var bars = section.querySelectorAll('.bar-rect');

            animateBars(bars, 'height', 0.065, 0.08);
            countUp(section.querySelectorAll('.bar-val'), 0.065, 0.08);

            gsap.from(section.querySelectorAll('.bar-name'), {
                opacity: 0,
                y: 8,
                duration: 0.35,
                stagger: 0.045,
                delay: 0.35,
                ease: 'power2.out',
                clearProps: 'opacity,transform'
            });
        }

        function animateHighlights(section) {
            animateHeading(section);
            var cards = section.querySelectorAll('.hl-card');

            gsap.from(cards, {
                opacity: 0,
                y: 28,
                duration: 0.58,
                stagger: 0.11,
                ease: 'back.out(1.25)',
                clearProps: 'opacity,transform'
            });

            var quoteMark = section.querySelector('.quote-mark');
            if (quoteMark) {
                gsap.from(quoteMark, {
                    opacity: 0,
                    scale: 0.35,
                    rotate: -12,
                    duration: 0.55,
                    delay: 0.34,
                    ease: 'back.out(2)',
                    clearProps: 'opacity,transform'
                });
            }
        }

        function animateFinalStretch(section) {
            animateHeading(section);
            gsap.from(section.querySelector('.reta-box'), {
                opacity: 0,
                y: 26,
                duration: 0.6,
                ease: 'back.out(1.3)',
                clearProps: 'opacity,transform'
            });

            var flag = section.querySelector('.reta-flag');
            if (flag) {
                gsap.timeline({ delay: 0.25 })
                    .to(flag, { rotate: -10, duration: 0.12 })
                    .to(flag, { rotate: 10, duration: 0.18 })
                    .to(flag, { rotate: 0, duration: 0.16, ease: 'back.out(1.7)', clearProps: 'transform' });
            }

            animateBars(section.querySelectorAll('.reta-row .rank-track > div'), 'width', 0.08, 0.25);
        }

        function animateCta(cta) {
            gsap.from(cta.querySelectorAll('h2, p, .cta-btn'), {
                opacity: 0,
                y: 22,
                duration: 0.55,
                stagger: 0.09,
                ease: 'power3.out',
                clearProps: 'opacity,transform'
            });

            gsap.from(cta.querySelector('.cta-right'), {
                opacity: 0,
                scale: 0.88,
                duration: 0.7,
                ease: 'back.out(1.6)',
                clearProps: 'opacity,transform'
            });
        }

        function startAnimations() {
            if (animationsStarted) return;
            animationsStarted = true;
            animateHero();

            var stats = document.querySelector('.stats-grid');
            observeOnce(stats, animateStats, 0.2);

            document.querySelectorAll('main > section').forEach(function (section) {
                if (section === stats) return;

                if (section.querySelector('.category-chart-card')) {
                    observeOnce(section, animateCategories);
                } else if (section.querySelector('.podium')) {
                    observeOnce(section, animateRanking, 0.08);
                } else if (section.querySelector('.bar-chart')) {
                    observeOnce(section, animateBarChart);
                } else if (section.querySelector('.highlights-grid')) {
                    observeOnce(section, animateHighlights);
                } else if (section.querySelector('.reta-box')) {
                    observeOnce(section, animateFinalStretch);
                } else {
                    observeOnce(section, function (target) {
                        animateHeading(target);
                        gsap.from(target, {
                            opacity: 0,
                            y: 24,
                            duration: 0.55,
                            ease: 'power3.out',
                            clearProps: 'opacity,transform'
                        });
                    });
                }
            });

            observeOnce(document.querySelector('.cta'), animateCta, 0.18);
        }

        if (document.getElementById('popup-overlay')) {
            document.addEventListener('missao:popup-fechado', startAnimations, { once: true });
        } else {
            startAnimations();
        }
    });
})();

document.addEventListener("DOMContentLoaded", () => {

    const overlay = document.getElementById("popup-overlay");

    /**
     * Se não existir pop-up no HTML, encerra o script.
     */
    if (!overlay) {
        return;
    }


    const container = document.getElementById("popup-container");
    const botaoFechar = document.getElementById("popup-close");

    const botaoAnterior = document.getElementById("popup-prev");
    const botaoProximo = document.getElementById("popup-next");

    const slides = Array.from(
        container.querySelectorAll(".popup-slide")
    );

    const indicadores = Array.from(
        container.querySelectorAll(".popup-indicator")
    );

    let slideAtual = 0;
    let animandoSlide = false;
    let popupAberto = false;

    function notificarPopupFechado() {
        document.dispatchEvent(
            new CustomEvent("missao:popup-fechado")
        );
    }


    /**
     * Verifica se o GSAP foi carregado.
     */
    const gsapDisponivel = typeof window.gsap !== "undefined";


    /**
     * Atualiza os indicadores do carrossel.
     */
    function atualizarIndicadores(index) {

        indicadores.forEach((indicador, indice) => {

            indicador.classList.toggle(
                "is-active",
                indice === index
            );

            indicador.setAttribute(
                "aria-current",
                indice === index ? "true" : "false"
            );
        });
    }


    /**
     * Exibe um slide específico.
     *
     * @param {number} novoIndex
     * @param {number} direcao
     */
    function mostrarSlide(novoIndex, direcao = 1) {

        if (
            slides.length <= 1 ||
            animandoSlide ||
            novoIndex === slideAtual
        ) {
            return;
        }

        animandoSlide = true;

        const slideSaindo = slides[slideAtual];
        const slideEntrando = slides[novoIndex];


        /**
         * Fallback caso o GSAP não carregue.
         */
        if (!gsapDisponivel) {

            slideSaindo.classList.remove("is-active");
            slideSaindo.setAttribute("aria-hidden", "true");

            slideEntrando.classList.add("is-active");
            slideEntrando.setAttribute("aria-hidden", "false");

            slideAtual = novoIndex;

            atualizarIndicadores(slideAtual);

            animandoSlide = false;

            return;
        }


        /**
         * Prepara slide que vai entrar.
         */
        slideEntrando.style.display = "flex";

        slideEntrando.classList.add("is-active");

        slideEntrando.setAttribute(
            "aria-hidden",
            "false"
        );


        gsap.set(slideEntrando, {
            opacity: 0,
            x: direcao > 0 ? 45 : -45
        });


        /**
         * Anima o slide atual saindo.
         */
        gsap.to(slideSaindo, {

            opacity: 0,

            x: direcao > 0 ? -45 : 45,

            duration: 0.28,

            ease: "power2.in",

            onComplete: () => {

                slideSaindo.style.display = "none";

                slideSaindo.classList.remove(
                    "is-active"
                );

                slideSaindo.setAttribute(
                    "aria-hidden",
                    "true"
                );


                /**
                 * Anima o novo slide entrando.
                 */
                gsap.to(slideEntrando, {

                    opacity: 1,
                    x: 0,

                    duration: 0.38,

                    ease: "power3.out",

                    onComplete: () => {

                        slideAtual = novoIndex;

                        atualizarIndicadores(
                            slideAtual
                        );

                        animandoSlide = false;
                    }
                });
            }
        });
    }


    /**
     * Avança para o próximo slide.
     */
    function proximoSlide() {

        if (slides.length <= 1) {
            return;
        }

        const proximo =
            (slideAtual + 1) % slides.length;

        mostrarSlide(proximo, 1);
    }


    /**
     * Volta para o slide anterior.
     */
    function slideAnterior() {

        if (slides.length <= 1) {
            return;
        }

        const anterior =
            (slideAtual - 1 + slides.length) %
            slides.length;

        mostrarSlide(anterior, -1);
    }


    /**
     * Abre o pop-up.
     */
    function abrirPopup() {

        overlay.style.visibility = "visible";
        overlay.style.display = "flex";

        overlay.setAttribute(
            "aria-hidden",
            "false"
        );

        popupAberto = true;

        document.dispatchEvent(
            new CustomEvent("missao:popup-aberto")
        );


        if (!gsapDisponivel) {

            overlay.style.opacity = "1";

            container.style.transform =
                "scale(1)";

            return;
        }


        gsap.set(overlay, {
            visibility: "visible"
        });

        gsap.set(container, {
            opacity: 0,
            scale: 0.9,
            y: 35
        });


        const timeline = gsap.timeline();


        timeline.to(overlay, {

            opacity: 1,

            duration: 0.35,

            ease: "power2.out"
        });


        timeline.to(
            container,
            {
                opacity: 1,
                scale: 1,
                y: 0,

                duration: 0.55,

                ease: "back.out(1.45)"
            },
            "-=0.18"
        );


        const icone = container.querySelector(
            ".popup-celebration-icon"
        );

        if (icone) {

            timeline.fromTo(
                icone,
                {
                    opacity: 0,
                    scale: 0.5,
                    rotate: -15
                },
                {
                    opacity: 1,
                    scale: 1,
                    rotate: 0,

                    duration: 0.4,

                    ease: "back.out(2)"
                },
                "-=0.25"
            );
        }


        /**
         * Move o foco para o botão fechar.
         */
        setTimeout(() => {

            botaoFechar?.focus();

        }, 300);
    }


    /**
     * Fecha o pop-up com animação.
     */
    function fecharPopup() {

        if (!popupAberto) {
            return;
        }

        popupAberto = false;


        if (!gsapDisponivel) {

            overlay.style.opacity = "0";
            overlay.style.visibility = "hidden";
            overlay.style.display = "none";

            overlay.setAttribute(
                "aria-hidden",
                "true"
            );

            notificarPopupFechado();

            return;
        }


        gsap.to(container, {

            opacity: 0,
            scale: 0.94,
            y: 20,

            duration: 0.3,

            ease: "power2.in"
        });


        gsap.to(overlay, {

            opacity: 0,

            duration: 0.35,

            delay: 0.08,

            ease: "power2.in",

            onComplete: () => {

                overlay.style.visibility =
                    "hidden";

                overlay.style.display =
                    "none";

                overlay.setAttribute(
                    "aria-hidden",
                    "true"
                );

                notificarPopupFechado();
            }
        });
    }


    /**
     * Botão fechar.
     */
    botaoFechar?.addEventListener(
        "click",
        fecharPopup
    );


    /**
     * Botão próximo.
     */
    botaoProximo?.addEventListener(
        "click",
        proximoSlide
    );


    /**
     * Botão anterior.
     */
    botaoAnterior?.addEventListener(
        "click",
        slideAnterior
    );


    /**
     * Indicadores clicáveis.
     */
    indicadores.forEach(
        (indicador, index) => {

            indicador.addEventListener(
                "click",
                () => {

                    if (index === slideAtual) {
                        return;
                    }

                    const direcao =
                        index > slideAtual
                            ? 1
                            : -1;

                    mostrarSlide(
                        index,
                        direcao
                    );
                }
            );
        }
    );


    /**
     * Fecha ao clicar fora do container.
     */
    overlay.addEventListener(
        "click",
        event => {

            if (event.target === overlay) {
                fecharPopup();
            }
        }
    );


    /**
     * Navegação pelo teclado.
     */
    document.addEventListener(
        "keydown",
        event => {

            if (!popupAberto) {
                return;
            }

            if (event.key === "Escape") {

                fecharPopup();

                return;
            }

            if (event.key === "ArrowRight") {

                proximoSlide();

                return;
            }

            if (event.key === "ArrowLeft") {

                slideAnterior();
            }
        }
    );


    /**
     * Segurança extra:
     * esconde setas caso exista apenas 1 slide.
     */
    if (slides.length <= 1) {

        if (botaoAnterior) {
            botaoAnterior.style.display = "none";
        }

        if (botaoProximo) {
            botaoProximo.style.display = "none";
        }
    }


    /**
     * Inicializa primeiro slide.
     */
    slides.forEach((slide, index) => {

        if (index === 0) {

            slide.classList.add("is-active");

            slide.style.display = "flex";
            slide.style.opacity = "1";

            slide.setAttribute(
                "aria-hidden",
                "false"
            );

        } else {

            slide.classList.remove("is-active");

            slide.style.display = "none";

            slide.setAttribute(
                "aria-hidden",
                "true"
            );
        }
    });


    atualizarIndicadores(0);


    /**
     * Abre o pop-up ao carregar a página.
     */
    abrirPopup();

});
