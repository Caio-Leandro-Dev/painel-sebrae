/* Camada avançada de narrativa, corrida e microinterações. */
window.MISSAO_ADVANCED_MOTION = true;

(function () {
    'use strict';

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var finePointer = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    var hasGsap = typeof window.gsap !== 'undefined';
    var hasScrollTrigger = hasGsap && typeof window.ScrollTrigger !== 'undefined';
    var hasMotionPath = hasGsap && typeof window.MotionPathPlugin !== 'undefined';
    var rouletteTimers = new WeakMap();

    if (hasScrollTrigger) window.gsap.registerPlugin(window.ScrollTrigger);
    if (hasMotionPath) window.gsap.registerPlugin(window.MotionPathPlugin);

    function onceInView(element, callback, options) {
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
        }, options || { threshold: 0.12 });

        observer.observe(element);
    }

    function waitForPopup(callback) {
        var called = false;
        var overlay = document.getElementById('popup-overlay');

        function run() {
            if (called) return;
            called = true;
            callback();
        }

        if (!overlay || overlay.getAttribute('aria-hidden') !== 'false') {
            run();
            return;
        }

        document.addEventListener('missao:popup-fechado', run, { once: true });

        if ('MutationObserver' in window) {
            var observer = new MutationObserver(function () {
                if (overlay.getAttribute('aria-hidden') !== 'true') return;
                observer.disconnect();
                run();
            });
            observer.observe(overlay, { attributes: true, attributeFilter: ['aria-hidden'] });
        }
    }

    function waitForLoader(callback) {
        if (window.MISSAO_LOADER_DONE || !document.getElementById('site-loader')) {
            callback();
            return;
        }

        document.addEventListener('missao:loader-finalizado', callback, { once: true });
    }

    function fireConfetti(originY) {
        if (reduceMotion || typeof window.confetti !== 'function') return;

        var y = typeof originY === 'number' ? originY : 0.55;
        window.confetti({
            particleCount: 72,
            spread: 66,
            startVelocity: 34,
            gravity: 0.92,
            scalar: 0.82,
            origin: { x: 0.42, y: y },
            colors: ['#ffc94d', '#ffffff', '#5457ea', '#2eab63']
        });
        window.setTimeout(function () {
            window.confetti({
                particleCount: 48,
                spread: 82,
                startVelocity: 26,
                scalar: 0.72,
                origin: { x: 0.62, y: y },
                colors: ['#ffc94d', '#ffffff', '#3d40df']
            });
        }, 140);
    }

    function initPopupCelebration() {
        document.addEventListener('missao:popup-aberto', function () {
            function celebrateVisiblePopup() {
                var overlay = document.getElementById('popup-overlay');
                if (!overlay || overlay.getAttribute('aria-hidden') !== 'false') return;
                window.setTimeout(function () { fireConfetti(0.38); }, 280);
            }

            if (window.MISSAO_LOADER_DONE) {
                celebrateVisiblePopup();
            } else {
                document.addEventListener('missao:loader-finalizado', celebrateVisiblePopup, { once: true });
            }
        });
    }

    function setScrollProgress(progress) {
        var fill = document.querySelector('.story-progress__fill');
        if (!fill) return;
        fill.style.transform = 'scaleX(' + Math.max(0, Math.min(1, progress)) + ')';
    }

    function setHeroTone(progress) {
        var hero = document.querySelector('.hero');
        if (!hero) return;

        var p = Math.max(0, Math.min(1, progress));
        hero.style.setProperty('--hero-start', 'hsl(' + (238 + p * 5) + ' 60% ' + (26 + p * 3) + '%)');
        hero.style.setProperty('--hero-middle', 'hsl(' + (238 + p * 8) + ' 60% ' + (48 + p * 4) + '%)');
        hero.style.setProperty('--hero-end', 'hsl(' + (239 + p * 10) + ' 70% ' + (56 + p * 4) + '%)');
    }

    function initNativeScrollProgress() {
        var ticking = false;

        function update() {
            var max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
            setScrollProgress(window.scrollY / max);

            var hero = document.querySelector('.hero');
            if (hero) setHeroTone(window.scrollY / Math.max(1, hero.offsetHeight));
            ticking = false;
        }

        window.addEventListener('scroll', function () {
            if (ticking) return;
            ticking = true;
            window.requestAnimationFrame(update);
        }, { passive: true });
        update();
    }

    function drawCategoryNative(donut) {
        if (!donut || typeof donut.animate !== 'function') return;
        donut.animate([
            { clipPath: 'circle(0% at 50% 50%)', transform: 'rotate(-35deg) scale(0.86)' },
            { clipPath: 'circle(72% at 50% 50%)', transform: 'rotate(0) scale(1)' }
        ], {
            duration: 1050,
            easing: 'cubic-bezier(0.34, 1.56, 0.64, 1)',
            fill: 'both'
        });
    }

    function initScrollStory() {
        var hero = document.querySelector('.hero');
        var categorySection = document.querySelector('.story-category-section');
        var categoryDonut = categorySection && categorySection.querySelector('.category-donut');

        if (!hasScrollTrigger) {
            initNativeScrollProgress();
            onceInView(categoryDonut, drawCategoryNative, {
                threshold: 0.22,
                rootMargin: '-24% 0px -24% 0px'
            });
            return;
        }

        window.ScrollTrigger.create({
            start: 0,
            end: 'max',
            onUpdate: function (self) { setScrollProgress(self.progress); }
        });

        if (hero) {
            window.gsap.to(hero, {
                '--hero-start': '#242b87',
                '--hero-middle': '#4544d7',
                '--hero-end': '#625ff0',
                ease: 'none',
                scrollTrigger: {
                    trigger: hero,
                    start: 'top top',
                    end: 'bottom top',
                    scrub: 0.55
                }
            });
        }

        if (categorySection && categoryDonut) {
            window.gsap.fromTo(categoryDonut, {
                clipPath: 'circle(0% at 50% 50%)',
                rotate: -35,
                scale: 0.86
            }, {
                clipPath: 'circle(72% at 50% 50%)',
                rotate: 0,
                scale: 1,
                ease: 'none',
                scrollTrigger: {
                    trigger: categorySection,
                    start: 'top 76%',
                    end: 'center center',
                    scrub: 0.65
                }
            });

            if (window.innerWidth >= 900) {
                window.ScrollTrigger.create({
                    trigger: categorySection,
                    start: 'center center',
                    end: '+=190',
                    pin: true,
                    pinSpacing: true,
                    anticipatePin: 1
                });
            }
        }

        window.setTimeout(function () { window.ScrollTrigger.refresh(); }, 250);
    }

    function getTrackPercent(track) {
        var fill = track && track.firstElementChild;
        if (!fill) return 0;
        return Math.max(0, Math.min(100, parseFloat(fill.style.width) || 0));
    }

    function positionRunner(track, animate, delay) {
        var runner = track.querySelector('.race-runner');
        if (!runner) return;

        var endX = Math.max(0, (track.clientWidth - 8) * getTrackPercent(track) / 100);
        runner.dataset.endX = String(endX);

        if (!animate || reduceMotion) {
            runner.style.transform = 'translate3d(' + endX + 'px,0,0)';
            runner.style.opacity = '1';
            return;
        }

        if (hasMotionPath) {
            window.gsap.fromTo(runner, {
                opacity: 0,
                x: 0,
                y: 0
            }, {
                opacity: 1,
                duration: 1.05,
                delay: delay || 0,
                ease: 'power2.out',
                motionPath: {
                    path: [
                        { x: 0, y: 0 },
                        { x: endX * 0.48, y: -3 },
                        { x: endX, y: 0 }
                    ],
                    curviness: 1.25
                }
            });
        } else if (typeof runner.animate === 'function') {
            runner.animate([
                { opacity: 0, transform: 'translate3d(0,0,0)' },
                { opacity: 1, transform: 'translate3d(' + (endX * 0.48) + 'px,-3px,0)', offset: 0.48 },
                { opacity: 1, transform: 'translate3d(' + endX + 'px,0,0)' }
            ], {
                duration: 1050,
                delay: (delay || 0) * 1000,
                easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                fill: 'forwards'
            });
        }
    }

    function initRunners() {
        var tracks = document.querySelectorAll('.race-track');
        if (!tracks.length) return;

        Array.prototype.forEach.call(tracks, function (track) {
            if (track.querySelector('.race-runner')) return;
            var runner = document.createElement('span');
            runner.className = 'race-runner';
            runner.setAttribute('aria-hidden', 'true');
            runner.textContent = '👟';
            track.appendChild(runner);
        });

        var groups = document.querySelectorAll('.stats-grid, .ranking-section, .reta-box');
        Array.prototype.forEach.call(groups, function (group) {
            onceInView(group, function () {
                var groupTracks = group.querySelectorAll('.race-track');
                Array.prototype.forEach.call(groupTracks, function (track, index) {
                    positionRunner(track, true, index * 0.045);
                });
            }, { threshold: 0.04 });
        });

        window.addEventListener('resize', function () {
            Array.prototype.forEach.call(tracks, function (track) {
                positionRunner(track, false, 0);
            });
        });
    }

    function rouletteText(element, finalText) {
        if (!element || element.textContent === finalText) return;

        var previousTimer = rouletteTimers.get(element);
        if (previousTimer) window.clearInterval(previousTimer);

        var values = finalText.match(/\d+/g) || ['0'];
        var largest = Math.max.apply(Math, values.map(Number).concat([20]));
        var elapsed = 0;

        var timer = window.setInterval(function () {
            elapsed += 45;
            element.textContent = finalText.replace(/\d+/g, function () {
                return String(Math.floor(Math.random() * (largest + 12)));
            });

            if (elapsed >= 405) {
                window.clearInterval(timer);
                rouletteTimers.delete(element);
                element.textContent = finalText;
            }
        }, 45);

        rouletteTimers.set(element, timer);
    }

    function updateMetaDisplay(registered, goal) {
        var display = document.querySelector('.meta-progress-display');
        if (!display) return;

        var percent = goal > 0 ? Math.round(registered / goal * 100) : 0;
        var oldPercent = Number(display.dataset.metaPercent || 0);
        if (oldPercent === percent) return;
        display.dataset.metaPercent = String(percent);

        if (percent > 100) {
            var tag = display.querySelector('.goal-excess-tag');
            if (!tag) {
                display.textContent = '';
                tag = document.createElement('div');
                tag.className = 'goal-excess-tag goal-excess-tag--summary';
                display.appendChild(tag);
            }
            rouletteText(tag, (percent - 100) + '% acima da meta');
            return;
        }

        var donut = display.querySelector('.donut');
        if (!donut) {
            display.textContent = '';
            donut = document.createElement('div');
            donut.className = 'donut';
            display.appendChild(donut);
        }
        donut.style.setProperty('--p', String(percent));
        donut.dataset.label = percent + '%';
    }

    function updateStats(payload) {
        var registered = document.querySelector('[data-stat="registered"]');
        var goal = document.querySelector('[data-stat="goal-total"]');
        var active = document.querySelector('[data-stat="active-units"]');

        rouletteText(registered, String(payload.registered));
        rouletteText(goal, payload.goal_total + ' histórias');
        rouletteText(active, String(payload.active_units));

        var totalProgress = document.querySelector('.stats-grid .progress-fill');
        if (totalProgress) {
            totalProgress.style.width = Math.min(100, payload.goal_total > 0
                ? payload.registered / payload.goal_total * 100
                : 0) + '%';
        }

        updateMetaDisplay(payload.registered, payload.goal_total);

        var updated = document.querySelector('.hero-updated[data-updated-at]');
        if (updated && payload.updated_at && updated.dataset.updatedAt !== payload.updated_at) {
            var parsed = new Date(payload.updated_at);
            var formatted = Number.isNaN(parsed.getTime())
                ? payload.updated_at
                : parsed.toLocaleString('pt-BR', {
                    day: '2-digit',
                    month: '2-digit',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                });
            updated.dataset.updatedAt = payload.updated_at;
            updated.textContent = 'Última atualização: ' + formatted;
        }
    }

    function updateRankRow(row, item, position) {
        var oldPercent = Number(row.dataset.percent || 0);
        var oldCurrent = Number(row.dataset.current || 0);
        var fill = row.querySelector('.rank-track > div');
        var fraction = row.querySelector('[data-field="fraction"]');
        var percent = row.querySelector('[data-field="percent"]');
        var pos = row.querySelector('.rank-pos');

        row.classList.toggle('rank-row--over-goal', item.percent > 100);

        if (pos) pos.textContent = (position + 1) + 'º';
        if (fraction && (oldCurrent !== item.current || Number(row.dataset.target) !== item.target)) {
            rouletteText(fraction, item.current + '/' + item.target);
        }

        if (fill) {
            fill.classList.remove('c-green', 'c-yellow', 'c-red');
            fill.classList.add('c-' + item.color);
            fill.style.width = Math.min(100, item.percent) + '%';
        }

        if (percent && oldPercent !== item.percent) {
            if (item.percent > 100) {
                percent.className = 'rank-fig goal-excess-tag goal-excess-tag--compact';
                rouletteText(percent, (item.percent - 100) + '% acima da meta');
            } else {
                percent.className = 'rank-fig t-' + item.color;
                rouletteText(percent, item.percent + '%');
            }
            percent.dataset.field = 'percent';
        }

        row.dataset.current = String(item.current);
        row.dataset.target = String(item.target);
        row.dataset.percent = String(item.percent);
    }

    function updatePodium(items) {
        var cards = document.querySelectorAll('.podium-card');

        Array.prototype.forEach.call(cards, function (card, index) {
            var item = items[index];
            if (!item) return;

            var changed = card.dataset.unit !== item.name
                || Number(card.dataset.current || 0) !== item.current
                || Number(card.dataset.target || 0) !== item.target;
            var name = card.querySelector('.podium-name');
            var fill = card.querySelector('.podium-track > div');
            var badge = card.querySelector('.podium-badge');
            var completed = item.target > 0 && item.current >= item.target;

            if (name) name.textContent = item.name;
            if (fill) {
                fill.classList.remove('c-green', 'c-yellow', 'c-red');
                fill.classList.add('c-' + item.color);
                fill.style.width = Math.min(100, item.percent) + '%';
            }
            if (badge) {
                badge.classList.toggle('podium-badge--done', completed);
                badge.classList.toggle('podium-badge--pending', !completed);
                badge.textContent = completed ? 'Finalizado!' : 'Em Breve';
                if (completed) badge.classList.add('stamp-active');
            }

            card.dataset.unit = item.name;
            card.dataset.current = String(item.current);
            card.dataset.target = String(item.target);
            card.dataset.percent = String(item.percent);

            var track = card.querySelector('.podium-track');
            if (track) positionRunner(track, changed, index * 0.06);

            if (changed && typeof card.animate === 'function' && !reduceMotion) {
                card.animate([
                    { transform: 'translateX(34px) scale(0.98)', opacity: 0.72 },
                    { transform: 'translateX(0) scale(1)', opacity: 1 }
                ], {
                    duration: 520,
                    delay: index * 70,
                    easing: 'cubic-bezier(0.34, 1.56, 0.64, 1)'
                });
            }
        });
    }

    function flipRanking(items) {
        var list = document.querySelector('.rank-list');
        if (!list) return;

        var rows = Array.prototype.slice.call(list.querySelectorAll('.rank-row'));
        var byName = new Map(rows.map(function (row) { return [row.dataset.unit, row]; }));
        var first = new Map(rows.map(function (row) { return [row, row.getBoundingClientRect()]; }));
        var orderedRows = [];

        items.forEach(function (item, index) {
            var row = byName.get(item.name);
            if (!row) return;
            updateRankRow(row, item, index);
            list.appendChild(row);
            orderedRows.push(row);
        });

        rows.forEach(function (row) {
            if (orderedRows.indexOf(row) === -1) list.appendChild(row);
        });

        orderedRows.forEach(function (row, index) {
            var before = first.get(row);
            var after = row.getBoundingClientRect();
            var deltaY = before ? before.top - after.top : 0;

            if (Math.abs(deltaY) > 1 && typeof row.animate === 'function' && !reduceMotion) {
                row.animate([
                    { transform: 'translateY(' + deltaY + 'px)', zIndex: 3 },
                    { transform: 'translateY(0)', zIndex: 1 }
                ], {
                    duration: 720,
                    delay: index * 30,
                    easing: 'cubic-bezier(0.22, 1, 0.36, 1)'
                });
            }

            var track = row.querySelector('.rank-track');
            if (track) positionRunner(track, true, index * 0.03);
        });
    }

    function initLiveRanking() {
        var rows = Array.prototype.slice.call(document.querySelectorAll('.rank-row[data-unit]'));
        if (!rows.length || typeof window.fetch !== 'function') return;

        var previous = new Map(rows.map(function (row) {
            return [row.dataset.unit, {
                current: Number(row.dataset.current || 0),
                target: Number(row.dataset.target || 0)
            }];
        }));
        var hud = document.querySelector('.campaign-hud');
        var updatedLabel = document.querySelector('.hero-updated[data-updated-at]');
        var initialGoal = hud ? Number(hud.dataset.goal || 0) : 0;
        var initialUpdatedAt = updatedLabel ? updatedLabel.dataset.updatedAt || '' : '';
        var lastSignature = rows.map(function (row) {
            return row.dataset.unit + ':' + row.dataset.current + ':' + row.dataset.target;
        }).join('|') + '|goal:' + initialGoal + '|updated:' + initialUpdatedAt;
        var lastLeader = rows[0] ? rows[0].dataset.unit : '';

        function refresh() {
            var url = new URL('index.php', window.location.href);
            url.searchParams.set('api', 'ranking');
            url.searchParams.set('_', String(Date.now()));

            window.fetch(url.toString(), {
                cache: 'no-store',
                headers: { Accept: 'application/json' }
            })
                .then(function (response) {
                    if (!response.ok) throw new Error('Falha ao atualizar o ranking');
                    return response.json();
                })
                .then(function (payload) {
                    if (!payload || !Array.isArray(payload.ranking)) return;

                    var signature = payload.ranking.map(function (item) {
                        return item.name + ':' + item.current + ':' + item.target;
                    }).join('|') + '|goal:' + payload.goal_total + '|updated:' + (payload.updated_at || '');
                    if (signature === lastSignature) return;

                    var achievements = [];
                    payload.ranking.forEach(function (item) {
                        var old = previous.get(item.name);
                        if (!old) return;

                        var oldPercent = old.target > 0 ? Math.round(old.current / old.target * 100) : 0;
                        var crossed = [50, 75, 90, 100].filter(function (milestone) {
                            return oldPercent < milestone && item.percent >= milestone;
                        });

                        if (crossed.length) {
                            achievements.push({
                                name: item.name,
                                milestone: crossed[crossed.length - 1]
                            });
                        }

                        if (old && old.current < old.target && item.current >= item.target) {
                            fireConfetti(0.6);
                        }
                    });

                    updatePodium(payload.ranking.slice(0, 3));
                    flipRanking(payload.ranking);
                    updateStats(payload);

                    document.dispatchEvent(new CustomEvent('missao:dados-atualizados', {
                        detail: { payload: payload }
                    }));

                    if (achievements.length) {
                        document.dispatchEvent(new CustomEvent('missao:conquistas', {
                            detail: { achievements: achievements }
                        }));
                    }

                    var currentLeader = payload.ranking[0] ? payload.ranking[0].name : '';
                    if (currentLeader && lastLeader && currentLeader !== lastLeader) {
                        document.dispatchEvent(new CustomEvent('missao:lider-alterado', {
                            detail: { name: currentLeader, previous: lastLeader }
                        }));
                    }

                    previous = new Map(payload.ranking.map(function (item) {
                        return [item.name, { current: item.current, target: item.target }];
                    }));
                    lastSignature = signature;
                    lastLeader = currentLeader;
                })
                .catch(function () {
                    // A página permanece funcional mesmo se a atualização em segundo plano falhar.
                });
        }

        window.setTimeout(refresh, 3000);
        window.setInterval(refresh, 20000);
    }

    function initRewards() {
        var ranking = document.querySelector('.ranking-section');
        onceInView(ranking, function () {
            var completed = ranking.querySelectorAll('.podium-badge--done');
            Array.prototype.forEach.call(completed, function (badge, index) {
                window.setTimeout(function () { badge.classList.add('stamp-active'); }, 120 + index * 140);
            });
            if (completed.length) window.setTimeout(function () { fireConfetti(0.62); }, 480);
        }, { threshold: 0.08 });

        var finalStretch = document.querySelector('.reta-box');
        onceInView(finalStretch, function () {
            var flag = finalStretch.querySelector('.reta-flag');
            if (flag) flag.classList.add('flag-live');
        }, { threshold: 0.24 });
    }

    function initSpotlight() {
        if (!finePointer) return;
        var hero = document.querySelector('.hero');
        if (!hero) return;

        hero.addEventListener('pointermove', function (event) {
            var rect = hero.getBoundingClientRect();
            hero.style.setProperty('--spot-x', ((event.clientX - rect.left) / rect.width * 100) + '%');
            hero.style.setProperty('--spot-y', ((event.clientY - rect.top) / rect.height * 100) + '%');
        });
        hero.addEventListener('pointerleave', function () {
            hero.style.setProperty('--spot-x', '50%');
            hero.style.setProperty('--spot-y', '42%');
        });
    }

    function initTilt() {
        if (!finePointer) return;

        var cards = document.querySelectorAll('.podium-card, .highlights-grid .hl-card');
        Array.prototype.forEach.call(cards, function (card) {
            var frame = 0;

            card.addEventListener('pointermove', function (event) {
                if (frame) window.cancelAnimationFrame(frame);
                frame = window.requestAnimationFrame(function () {
                    var rect = card.getBoundingClientRect();
                    var x = (event.clientX - rect.left) / rect.width - 0.5;
                    var y = (event.clientY - rect.top) / rect.height - 0.5;
                    card.style.transform = 'perspective(900px) rotateX(' + (-y * 7) + 'deg) rotateY(' + (x * 8) + 'deg) scale(1.025)';
                    card.style.boxShadow = '0 14px 30px rgba(27,31,107,0.16)';
                });
            });

            card.addEventListener('pointerleave', function () {
                if (frame) window.cancelAnimationFrame(frame);
                card.style.transform = '';
                card.style.boxShadow = '';
            });
        });
    }

    function initMagneticCta() {
        if (!finePointer) return;
        var cta = document.querySelector('.cta');
        var button = cta && cta.querySelector('.cta-btn');
        if (!cta || !button) return;

        cta.addEventListener('pointermove', function (event) {
            var rect = button.getBoundingClientRect();
            var centerX = rect.left + rect.width / 2;
            var centerY = rect.top + rect.height / 2;
            var dx = event.clientX - centerX;
            var dy = event.clientY - centerY;
            var distance = Math.sqrt(dx * dx + dy * dy);

            if (distance > 155) {
                button.style.transform = '';
                return;
            }

            button.style.transform = 'translate3d(' + (dx * 0.07) + 'px,' + (dy * 0.09) + 'px,0) scale(1.03)';
        });
        cta.addEventListener('pointerleave', function () {
            button.style.transform = '';
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.body.classList.add('advanced-motion');
        initPopupCelebration();

        if (reduceMotion) return;

        initSpotlight();
        initTilt();
        initMagneticCta();
        initLiveRanking();

        // Aguarda o pop-up fechar antes de observar a viewport e calcular a pinagem.
        window.setTimeout(function () {
            waitForLoader(function () {
                waitForPopup(function () {
                    initRunners();
                    initRewards();
                    initScrollStory();
                });
            });
        }, 0);
    });
})();
