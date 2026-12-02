/* Abertura, HUD, gamificação e onboarding do painel Missão Maranhão. */
window.MISSAO_LOADER_DONE = false;

(function () {
    'use strict';

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var toastQueue = Promise.resolve();
    var tourStorageKey = 'missao-maranhao-tour-v2';

    function emit(name, detail) {
        document.dispatchEvent(new CustomEvent(name, { detail: detail || {} }));
    }

    function readStorage(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (error) {
            return null;
        }
    }

    function writeStorage(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch (error) {
            // A experiência segue normalmente quando o armazenamento está indisponível.
        }
    }

    function initSkeletons() {
        var targets = document.querySelectorAll(
            '.stat-card, .category-chart-card, .podium-card, .rank-row, .bar-chart'
        );

        Array.prototype.forEach.call(targets, function (target) {
            if (target.querySelector('.skeleton-layer')) return;
            target.classList.add('skeleton-host');

            var layer = document.createElement('span');
            layer.className = 'skeleton-layer';
            layer.setAttribute('aria-hidden', 'true');
            target.appendChild(layer);
        });
    }

    function clearSkeletons() {
        var layers = document.querySelectorAll('.skeleton-layer');
        Array.prototype.forEach.call(layers, function (layer) { layer.remove(); });

        var hosts = document.querySelectorAll('.skeleton-host');
        Array.prototype.forEach.call(hosts, function (host) {
            host.classList.remove('skeleton-host');
        });
    }

    function finishLoader() {
        if (window.MISSAO_LOADER_DONE) return;

        var loader = document.getElementById('site-loader');
        if (loader) loader.classList.add('site-loader--leaving');

        window.setTimeout(function () {
            if (loader) loader.remove();
        }, reduceMotion ? 20 : 380);

        window.setTimeout(function () {
            if (window.MISSAO_LOADER_DONE) return;
            clearSkeletons();
            document.body.classList.remove('is-loading');
            window.MISSAO_LOADER_DONE = true;
            emit('missao:loader-finalizado');
        }, reduceMotion ? 30 : 540);
    }

    function initLoader() {
        var startedAt = Date.now();
        var requested = false;
        var minimum = reduceMotion ? 120 : 1050;

        function requestFinish() {
            if (requested) return;
            requested = true;

            var remaining = Math.max(0, minimum - (Date.now() - startedAt));
            window.setTimeout(finishLoader, remaining);
        }

        if (document.readyState === 'complete') {
            requestFinish();
        } else {
            window.addEventListener('load', requestFinish, { once: true });
        }

        window.setTimeout(requestFinish, 2400);
    }

    function afterOpeningFlow(callback) {
        var called = false;

        function runOnce() {
            if (called) return;
            called = true;
            callback();
        }

        function waitForPopup() {
            // Neste ponto o listener principal já teve tempo de abrir o pop-up configurado.
            window.setTimeout(function () {
                var overlay = document.getElementById('popup-overlay');
                if (!overlay || overlay.getAttribute('aria-hidden') !== 'false') {
                    runOnce();
                    return;
                }

                document.addEventListener('missao:popup-fechado', runOnce, { once: true });

                if ('MutationObserver' in window) {
                    var observer = new MutationObserver(function () {
                        if (overlay.getAttribute('aria-hidden') !== 'true') return;
                        observer.disconnect();
                        runOnce();
                    });
                    observer.observe(overlay, {
                        attributes: true,
                        attributeFilter: ['aria-hidden']
                    });
                }
            }, 0);
        }

        if (window.MISSAO_LOADER_DONE) {
            waitForPopup();
        } else {
            document.addEventListener('missao:loader-finalizado', waitForPopup, { once: true });
        }
    }

    function typewriterLoop(element) {
        var phrases = [
            'Cada história move o Maranhão.',
            'Uma nova conquista entra em cena.',
            'Juntos, avançamos até a meta.'
        ];

        if (!element || reduceMotion) {
            if (element) element.textContent = phrases[0];
            return;
        }

        var phraseIndex = 0;
        var characterIndex = Array.from(phrases[0]).length;
        var deleting = true;

        function tick() {
            var characters = Array.from(phrases[phraseIndex]);

            if (deleting) {
                characterIndex -= 1;
                element.textContent = characters.slice(0, Math.max(0, characterIndex)).join('');

                if (characterIndex <= 0) {
                    deleting = false;
                    phraseIndex = (phraseIndex + 1) % phrases.length;
                    window.setTimeout(tick, 360);
                    return;
                }

                window.setTimeout(tick, 24);
                return;
            }

            characters = Array.from(phrases[phraseIndex]);
            characterIndex += 1;
            element.textContent = characters.slice(0, characterIndex).join('');

            if (characterIndex >= characters.length) {
                deleting = true;
                window.setTimeout(tick, 2100);
                return;
            }

            window.setTimeout(tick, 46);
        }

        window.setTimeout(tick, 2200);
    }

    function getToastRegion() {
        var region = document.querySelector('.achievement-region');
        if (region) return region;

        region = document.createElement('div');
        region.className = 'achievement-region';
        region.setAttribute('aria-live', 'polite');
        region.setAttribute('aria-atomic', 'true');
        document.body.appendChild(region);
        return region;
    }

    function showToast(icon, title, description) {
        toastQueue = toastQueue.then(function () {
            return new Promise(function (resolve) {
                var region = getToastRegion();
                var toast = document.createElement('div');
                toast.className = 'achievement-toast';
                toast.innerHTML =
                    '<span class="achievement-toast__icon" aria-hidden="true"></span>' +
                    '<span class="achievement-toast__copy"><strong></strong><small></small></span>';

                toast.querySelector('.achievement-toast__icon').textContent = icon;
                toast.querySelector('strong').textContent = title;
                toast.querySelector('small').textContent = description;
                region.appendChild(toast);

                window.requestAnimationFrame(function () {
                    toast.classList.add('is-visible');
                });

                window.setTimeout(function () {
                    toast.classList.remove('is-visible');
                    window.setTimeout(function () {
                        toast.remove();
                        resolve();
                    }, reduceMotion ? 20 : 320);
                }, 3200);
            });
        });
    }

    function updateHud(payload) {
        var hud = document.querySelector('.campaign-hud');
        if (!hud || !payload) return;

        var current = Number(payload.registered || 0);
        var goal = Number(payload.goal_total || 0);
        var percent = goal > 0 ? Math.round(current / goal * 100) : 0;
        var value = hud.querySelector('[data-hud-value]');
        var fill = hud.querySelector('[data-hud-fill]');

        hud.dataset.current = String(current);
        hud.dataset.goal = String(goal);
        if (value) value.textContent = percent > 100
            ? (percent - 100) + '% acima da meta'
            : percent + '%';
        if (fill) fill.style.width = Math.min(100, Math.max(0, percent)) + '%';
    }

    function initLiveFeedback() {
        document.addEventListener('missao:dados-atualizados', function (event) {
            updateHud(event.detail && event.detail.payload);
        });

        document.addEventListener('missao:conquistas', function (event) {
            var achievements = event.detail && event.detail.achievements || [];

            achievements.forEach(function (achievement) {
                var titles = {
                    50: 'Meio caminho!',
                    75: 'Ritmo de campeão',
                    90: 'Entrou na reta final',
                    100: 'Meta concluída!'
                };
                var icons = { 50: '🎬', 75: '⚡', 90: '🏁', 100: '🏆' };

                showToast(
                    icons[achievement.milestone] || '⭐',
                    titles[achievement.milestone] || 'Conquista desbloqueada',
                    achievement.name + ' alcançou ' + achievement.milestone + '% da meta.'
                );
            });
        });

        document.addEventListener('missao:lider-alterado', function (event) {
            var leader = event.detail && event.detail.name;
            var card = document.querySelector('.podium-card.gold');
            if (!card) return;

            card.classList.remove('leader-changed');
            void card.offsetWidth;
            card.classList.add('leader-changed');
            window.setTimeout(function () { card.classList.remove('leader-changed'); }, 2400);

            if (leader) showToast('🥇', 'Novo líder!', leader + ' assumiu o primeiro lugar.');
        });
    }

    function bonusConfetti() {
        if (reduceMotion || typeof window.confetti !== 'function') return;
        window.confetti({
            particleCount: 44,
            spread: 92,
            startVelocity: 28,
            scalar: 0.72,
            origin: { x: 0.82, y: 0.2 },
            colors: ['#ffc94d', '#ffffff', '#5457ea']
        });
    }

    function initEasterEgg() {
        var clapper = document.querySelector('[data-easter-clapper]');
        var hero = document.querySelector('.hero');
        if (!clapper || !hero) return;

        var clicks = [];
        clapper.addEventListener('click', function () {
            var now = Date.now();
            clicks = clicks.filter(function (time) { return now - time < 2600; });
            clicks.push(now);

            clapper.classList.remove('clapper-tap');
            void clapper.offsetWidth;
            clapper.classList.add('clapper-tap');

            if (clicks.length < 4) return;
            clicks = [];

            hero.classList.remove('hero-bonus');
            void hero.offsetWidth;
            hero.classList.add('hero-bonus');
            bonusConfetti();
            showToast('🎞️', 'Cena bônus desbloqueada', 'A claquete entrou em ação!');

            window.setTimeout(function () { hero.classList.remove('hero-bonus'); }, 1800);
        });
    }

    function startGuidedTour(forceReplay, returnFocus) {
        if (document.querySelector('.guided-tour')) return;
        if (!forceReplay && readStorage(tourStorageKey) === 'done') return;

        var definitions = [
            {
                target: '.hero',
                title: 'A missão começa aqui',
                text: 'Acompanhe o prazo da campanha e a última atualização.'
            },
            {
                target: '.stats-grid',
                title: 'Visão geral',
                text: 'Os indicadores mostram meta, inscrições e unidades ativas.'
            },
            {
                target: '.podium',
                title: 'Grande Prêmio',
                text: 'O pódio destaca as três regionais na liderança.'
            },
            {
                target: '.rank-list',
                title: 'Corrida completa',
                text: 'Veja a posição e o progresso de todas as unidades.'
            }
        ];

        var steps = definitions.map(function (definition) {
            return {
                element: document.querySelector(definition.target),
                title: definition.title,
                text: definition.text
            };
        }).filter(function (step) { return Boolean(step.element); });

        if (!steps.length) return;

        var tour = document.createElement('div');
        tour.className = 'guided-tour';
        tour.innerHTML =
            '<div class="guided-tour__spotlight" aria-hidden="true"></div>' +
            '<div class="guided-tour__panel" role="dialog" aria-label="Tour pelo painel">' +
                '<div class="guided-tour__meta"><span data-tour-count></span>' +
                '<button type="button" data-tour-skip>Pular tour</button></div>' +
                '<strong data-tour-title></strong>' +
                '<p data-tour-text></p>' +
                '<div class="guided-tour__actions">' +
                    '<button type="button" class="tour-back" data-tour-back>Anterior</button>' +
                    '<button type="button" class="tour-next" data-tour-next>Próximo</button>' +
                '</div>' +
            '</div>';

        document.body.appendChild(tour);
        document.body.classList.add('tour-active');

        var spotlight = tour.querySelector('.guided-tour__spotlight');
        var count = tour.querySelector('[data-tour-count]');
        var title = tour.querySelector('[data-tour-title]');
        var text = tour.querySelector('[data-tour-text]');
        var back = tour.querySelector('[data-tour-back]');
        var next = tour.querySelector('[data-tour-next]');
        var skip = tour.querySelector('[data-tour-skip]');
        var index = 0;
        var positionTimer = 0;

        function positionSpotlight() {
            var rect = steps[index].element.getBoundingClientRect();
            var gap = 8;
            var left = Math.max(gap, rect.left - gap);
            var top = Math.max(gap, rect.top - gap);
            var right = Math.min(window.innerWidth - gap, rect.right + gap);
            var bottom = Math.min(window.innerHeight - gap, rect.bottom + gap);

            spotlight.style.left = left + 'px';
            spotlight.style.top = top + 'px';
            spotlight.style.width = Math.max(30, right - left) + 'px';
            spotlight.style.height = Math.max(30, bottom - top) + 'px';
        }

        function render() {
            var step = steps[index];
            count.textContent = (index + 1) + ' de ' + steps.length;
            title.textContent = step.title;
            text.textContent = step.text;
            back.disabled = index === 0;
            next.textContent = index === steps.length - 1 ? 'Concluir' : 'Próximo';

            step.element.scrollIntoView({
                behavior: reduceMotion ? 'auto' : 'smooth',
                block: 'center'
            });

            window.clearTimeout(positionTimer);
            positionTimer = window.setTimeout(positionSpotlight, reduceMotion ? 30 : 520);
        }

        function finish() {
            window.clearTimeout(positionTimer);
            writeStorage(tourStorageKey, 'done');
            document.body.classList.remove('tour-active');
            window.removeEventListener('resize', positionSpotlight);
            window.removeEventListener('scroll', positionSpotlight);
            document.removeEventListener('keydown', onKeydown);
            tour.remove();
            if (returnFocus) returnFocus.focus();
        }

        function onKeydown(event) {
            if (event.key === 'Escape') finish();
            if (event.key === 'ArrowRight') next.click();
            if (event.key === 'ArrowLeft' && index > 0) back.click();
        }

        next.addEventListener('click', function () {
            if (index >= steps.length - 1) {
                finish();
                return;
            }
            index += 1;
            render();
        });
        back.addEventListener('click', function () {
            if (index <= 0) return;
            index -= 1;
            render();
        });
        skip.addEventListener('click', finish);
        window.addEventListener('resize', positionSpotlight, { passive: true });
        window.addEventListener('scroll', positionSpotlight, { passive: true });
        document.addEventListener('keydown', onKeydown);

        render();
        window.setTimeout(function () { next.focus(); }, reduceMotion ? 40 : 620);
    }

    function initTourReplay() {
        var button = document.querySelector('[data-tour-replay]');
        if (!button) return;

        button.addEventListener('click', function () {
            startGuidedTour(true, button);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initSkeletons();
        initLoader();
        initLiveFeedback();
        initEasterEgg();
        initTourReplay();

        afterOpeningFlow(function () {
            typewriterLoop(document.querySelector('[data-typewriter]'));
            window.setTimeout(startGuidedTour, 850);
        });
    });
})();
