/*
 * Animações progressivas do painel Missão Maranhão.
 * Implementação nativa: não depende do GSAP nem de outra CDN.
 */
window.MISSAO_NATIVE_ANIMATIONS = true;

(function () {
    'use strict';

    var BACK_OUT = 'cubic-bezier(0.34, 1.56, 0.64, 1)';
    var SMOOTH_OUT = 'cubic-bezier(0.22, 1, 0.36, 1)';

    function toArray(value) {
        if (!value) return [];
        if (value.nodeType === 1) return [value];
        return Array.prototype.slice.call(value);
    }

    function playGroup(elements, keyframes, options) {
        var nodes = toArray(elements);
        var settings = options || {};

        nodes.forEach(function (element, index) {
            if (typeof element.animate !== 'function') return;

            var animation = element.animate(keyframes, {
                duration: settings.duration || 560,
                delay: (settings.delay || 0) + index * (settings.stagger || 0),
                easing: settings.easing || SMOOTH_OUT,
                fill: 'both'
            });

            // Ao terminar, restaura o estilo final original do elemento.
            animation.onfinish = function () {
                animation.cancel();
            };
        });
    }

    function revealOnce(element, callback, threshold) {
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
            threshold: typeof threshold === 'number' ? threshold : 0.08,
            rootMargin: '0px 0px -6% 0px'
        });

        observer.observe(element);
    }

    function animateHeading(section) {
        playGroup(
            section.querySelectorAll('.section-title, .section-sub, .legend'),
            [
                { opacity: 0, transform: 'translateY(24px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ],
            { duration: 520, stagger: 80 }
        );
    }

    function animateDimension(elements, property, options) {
        var nodes = toArray(elements);
        var settings = options || {};

        nodes.forEach(function (element, index) {
            if (typeof element.animate !== 'function') return;

            var target = element.style.getPropertyValue(property);
            if (!target) return;

            var startFrame = {};
            var endFrame = {};
            startFrame[property] = '0%';
            endFrame[property] = target;

            var animation = element.animate([startFrame, endFrame], {
                duration: settings.duration || 900,
                delay: (settings.delay || 0) + index * (settings.stagger || 0),
                easing: settings.easing || SMOOTH_OUT,
                fill: 'both'
            });

            animation.onfinish = function () {
                animation.cancel();
            };
        });
    }

    function animateNumber(elements, options) {
        var nodes = toArray(elements);
        var settings = options || {};

        nodes.forEach(function (element, index) {
            var original = element.textContent.trim();
            var match = original.match(/-?[\d.,]+/);
            if (!match) return;

            var normalized = match[0].replace(/\./g, '').replace(',', '.');
            var target = Number(normalized);
            if (!Number.isFinite(target)) return;

            var prefix = original.slice(0, match.index);
            var suffix = original.slice(match.index + match[0].length);
            var delay = (settings.delay || 0) + index * (settings.stagger || 0);
            var duration = settings.duration || 1000;
            var startedAt = null;

            element.textContent = prefix + '0' + suffix;

            function frame(timestamp) {
                if (startedAt === null) startedAt = timestamp + delay;

                if (timestamp < startedAt) {
                    window.requestAnimationFrame(frame);
                    return;
                }

                var progress = Math.min(1, (timestamp - startedAt) / duration);
                var eased = 1 - Math.pow(1 - progress, 3);
                var current = Math.round(target * eased);

                element.textContent = prefix + current.toLocaleString('pt-BR') + suffix;

                if (progress < 1) {
                    window.requestAnimationFrame(frame);
                } else {
                    element.textContent = original;
                }
            }

            window.requestAnimationFrame(frame);
        });
    }

    function animateDonut(donut) {
        if (!donut) return;

        var target = Number(
            window.getComputedStyle(donut).getPropertyValue('--p').trim()
        );
        if (!Number.isFinite(target)) return;

        var startedAt = null;
        var duration = 950;
        donut.style.setProperty('--p', '0');

        playGroup(
            donut,
            [
                { transform: 'scale(0.82)' },
                { transform: 'scale(1)' }
            ],
            { duration: duration, easing: BACK_OUT }
        );

        function frame(timestamp) {
            if (startedAt === null) startedAt = timestamp;

            var progress = Math.min(1, (timestamp - startedAt) / duration);
            var eased = 1 - Math.pow(1 - progress, 3);
            donut.style.setProperty('--p', String(target * eased));

            if (progress < 1) {
                window.requestAnimationFrame(frame);
            } else {
                donut.style.setProperty('--p', String(target));
            }
        }

        window.requestAnimationFrame(frame);
    }

    function animateHero() {
        playGroup(
            document.querySelector('.brand'),
            [
                { opacity: 0, transform: 'translateY(-14px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ],
            { duration: 520 }
        );

        playGroup(
            document.querySelectorAll('.hero-title, .hero-motto, .hero-sub, .countdown, .hero-updated'),
            [
                { opacity: 0, transform: 'translateY(26px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ],
            { duration: 680, stagger: 110, easing: BACK_OUT }
        );

        var heroArt = document.querySelector('.hero-art');
        if (!heroArt) return;

        var ticking = false;
        function updateParallax() {
            heroArt.style.transform = 'translate3d(0,'
                + Math.min(46, window.scrollY * 0.12)
                + 'px,0)';
            ticking = false;
        }

        window.addEventListener('scroll', function () {
            if (ticking) return;
            ticking = true;
            window.requestAnimationFrame(updateParallax);
        }, { passive: true });

        updateParallax();
    }

    function animateStats(section) {
        playGroup(
            section.querySelectorAll('.stat-card'),
            [
                { opacity: 0, transform: 'translateY(28px) scale(0.97)' },
                { opacity: 1, transform: 'translateY(0) scale(1)' }
            ],
            { duration: 620, stagger: 100, easing: BACK_OUT }
        );

        animateNumber(section.querySelectorAll('.big'), {
            duration: 1000,
            delay: 120,
            stagger: 100
        });
        animateDimension(section.querySelectorAll('.progress-fill'), 'width', {
            delay: 160
        });

        toArray(section.querySelectorAll('.donut')).forEach(animateDonut);
    }

    function animateCategories(section) {
        animateHeading(section);

        if (!window.MISSAO_ADVANCED_MOTION) {
            playGroup(
                section.querySelector('.category-donut'),
                [
                    { clipPath: 'circle(0% at 50% 50%)', transform: 'rotate(-45deg) scale(0.84)' },
                    { clipPath: 'circle(72% at 50% 50%)', transform: 'rotate(0) scale(1)' }
                ],
                { duration: 950, easing: BACK_OUT }
            );
        }

        playGroup(
            section.querySelectorAll('.category-legend li'),
            [
                { opacity: 0, transform: 'translateX(-20px)' },
                { opacity: 1, transform: 'translateX(0)' }
            ],
            { duration: 460, delay: 150, stagger: 70 }
        );
    }

    function animateRanking(section) {
        animateHeading(section);

        playGroup(
            section.querySelectorAll('.podium-card'),
            [
                { opacity: 0, transform: 'translateX(70px)' },
                { opacity: 1, transform: 'translateX(0)' }
            ],
            { duration: 680, stagger: 140, easing: BACK_OUT }
        );

        playGroup(
            section.querySelectorAll('.podium-medal'),
            [
                { opacity: 0, transform: 'scale(0.35)' },
                { opacity: 1, transform: 'scale(1)' }
            ],
            { duration: 480, delay: 200, stagger: 140, easing: BACK_OUT }
        );

        animateDimension(section.querySelectorAll('.podium-track > div'), 'width', {
            delay: 180,
            stagger: 140
        });

        playGroup(
            section.querySelectorAll('.rank-row'),
            [
                { opacity: 0, transform: 'translateX(26px)' },
                { opacity: 1, transform: 'translateX(0)' }
            ],
            { duration: 460, delay: 230, stagger: 55 }
        );

        animateDimension(section.querySelectorAll('.rank-row .rank-track > div'), 'width', {
            delay: 290,
            stagger: 55
        });
    }

    function animateBarChart(section) {
        animateHeading(section);

        animateDimension(section.querySelectorAll('.bar-rect'), 'height', {
            delay: 90,
            stagger: 65
        });
        animateNumber(section.querySelectorAll('.bar-val'), {
            duration: 900,
            delay: 90,
            stagger: 65
        });

        playGroup(
            section.querySelectorAll('.bar-name'),
            [
                { opacity: 0, transform: 'translateY(8px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ],
            { duration: 350, delay: 360, stagger: 45 }
        );
    }

    function animateHighlights(section) {
        animateHeading(section);

        playGroup(
            section.querySelectorAll('.hl-card'),
            [
                { opacity: 0, transform: 'translateY(28px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ],
            { duration: 580, stagger: 110, easing: BACK_OUT }
        );

        playGroup(
            section.querySelector('.quote-mark'),
            [
                { opacity: 0, transform: 'scale(0.35) rotate(-12deg)' },
                { opacity: 0.18, transform: 'scale(1) rotate(0)' }
            ],
            { duration: 550, delay: 340, easing: BACK_OUT }
        );
    }

    function animateFinalStretch(section) {
        playGroup(
            section.querySelector('.reta-box'),
            [
                { opacity: 0, transform: 'translateY(26px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ],
            { duration: 600, easing: BACK_OUT }
        );

        playGroup(
            section.querySelector('.reta-flag'),
            [
                { transform: 'rotate(0deg)' },
                { transform: 'rotate(-10deg)', offset: 0.3 },
                { transform: 'rotate(10deg)', offset: 0.7 },
                { transform: 'rotate(0deg)' }
            ],
            { duration: 520, delay: 220, easing: BACK_OUT }
        );

        animateDimension(section.querySelectorAll('.reta-row .rank-track > div'), 'width', {
            delay: 250,
            stagger: 80
        });
    }

    function animateCta(cta) {
        playGroup(
            cta.querySelectorAll('h2, p, .cta-btn'),
            [
                { opacity: 0, transform: 'translateY(22px)' },
                { opacity: 1, transform: 'translateY(0)' }
            ],
            { duration: 550, stagger: 90 }
        );

        playGroup(
            cta.querySelector('.cta-right'),
            [
                { opacity: 0, transform: 'scale(0.88)' },
                { opacity: 1, transform: 'scale(1)' }
            ],
            { duration: 700, easing: BACK_OUT }
        );
    }

    function startAnimations() {
        animateHero();

        var stats = document.querySelector('.stats-grid');
        revealOnce(stats, animateStats, 0.16);

        toArray(document.querySelectorAll('main > section')).forEach(function (section) {
            if (section === stats) return;

            if (section.querySelector('.category-chart-card')) {
                revealOnce(section, animateCategories);
            } else if (section.querySelector('.podium')) {
                revealOnce(section, animateRanking, 0.04);
            } else if (section.querySelector('.bar-chart')) {
                revealOnce(section, animateBarChart);
            } else if (section.querySelector('.highlights-grid')) {
                revealOnce(section, animateHighlights);
            } else if (section.querySelector('.reta-box')) {
                revealOnce(section, animateFinalStretch);
            }
        });

        revealOnce(document.querySelector('.cta'), animateCta, 0.12);
    }

    function startAfterPopup() {
        var started = false;
        var overlay = document.getElementById('popup-overlay');

        function start() {
            if (started) return;
            started = true;
            startAnimations();
        }

        if (!overlay || overlay.getAttribute('aria-hidden') !== 'false') {
            start();
            return;
        }

        document.addEventListener('missao:popup-fechado', start, { once: true });

        if ('MutationObserver' in window) {
            var observer = new MutationObserver(function () {
                if (overlay.getAttribute('aria-hidden') !== 'true') return;
                observer.disconnect();
                start();
            });

            observer.observe(overlay, {
                attributes: true,
                attributeFilter: ['aria-hidden']
            });
        }
    }

    function startAfterLoader() {
        function continueToPopup() {
            // Aguarda o listener principal abrir o pop-up configurado, quando existir.
            window.setTimeout(startAfterPopup, 0);
        }

        if (window.MISSAO_LOADER_DONE || !document.getElementById('site-loader')) {
            continueToPopup();
            return;
        }

        document.addEventListener('missao:loader-finalizado', continueToPopup, { once: true });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        window.setTimeout(startAfterLoader, 0);
    });
})();
