(() => {
    'use strict';

    const root = 'nav.stcta[data-stcta-entry]';
    function waiting(rail) {
        if (!rail.inert) rail.inert = true;
        if (rail.dataset.stctaEntry !== 'waiting') rail.dataset.stctaEntry = 'waiting';
    }
    function show(rail, animate) {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        rail.dataset.stctaEntry = animate && !reduced ? 'shown' : 'static';
        rail.inert = false;
    }

    // One finite root CSS animation owns the current entry or exit, including reversals.
    function motion(rail, entering, completed = () => {}) {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (entering) show(rail, true);
        else {
            rail.inert = true;
            rail.dataset.stctaEntry = 'exiting';
        }
        if (reduced) {
            if (!entering) waiting(rail);
            return null;
        }
        const animations = (rail.getAnimations?.() || []).filter(animation =>
            animation.animationName?.startsWith(entering ? 'stcta-' : 'stcta-exit-')
            && animation.effect?.target === rail && !animation.effect.pseudoElement);
        const animation = animations.length === 1 ? animations[0] : null;
        const timing = animation?.effect.getComputedTiming();
        if (!animation || timing.iterations !== 1 || !Number.isFinite(timing.endTime)
            || timing.duration <= 0 || timing.endTime <= 0 || animation.playState === 'paused') {
            if (entering) show(rail, false);
            else waiting(rail);
            return null;
        }
        // Hold both endpoints only while owned, then release clipping/translation for normal interaction.
        animation.effect.updateTiming({fill:'both'});
        let hidden = !entering, stopped = false, sequence = 0, timer;
        function finish(attempt) {
            if (stopped || attempt !== sequence) return;
            stopped = true;
            clearTimeout(timer);
            if (hidden) waiting(rail);
            else if (entering) rail.inert = false;
            else show(rail, false);
            animation.cancel();
            completed();
        }
        function observe() {
            const attempt = ++sequence;
            clearTimeout(timer);
            const time = Number(animation.currentTime) || 0;
            const remaining = hidden !== entering ? timing.endTime - time : time;
            // Native completion is primary; a canceled or externally stalled effect cannot trap the rail.
            timer = setTimeout(() => finish(attempt), Math.max(0, remaining) + 100);
            animation.finished.then(() => finish(attempt), () => finish(attempt));
        }
        observe();
        return {
            toward(next) {
                if (stopped || hidden === next) return;
                hidden = next;
                rail.inert = hidden || !entering;
                animation.reverse();
                observe();
            },
            stop() {
                stopped = true;
                ++sequence;
                clearTimeout(timer);
                animation.cancel();
            }
        };
    }

    // Visibility remains live after the one-shot entry conditions have finished.
    function watchVisibility(rail, selectors, changed) {
        let frame = 0, stopped = false, targets = [];
        const observed = new Set();
        const schedule = () => { if (!stopped && !frame) frame = requestAnimationFrame(check); };
        const resize = window.ResizeObserver ? new ResizeObserver(schedule) : null;
        const mutations = new MutationObserver(records => {
            if (records.some(record => !rail.contains(record.target) && (record.type === 'childList'
                || ['id','class'].includes(record.attributeName)
                || targets.some(target => record.target === target || record.target.contains(target))))) schedule();
        });
        function check() {
            frame = 0;
            if (stopped) return;
            changed(measure());
        }
        function measure() {
            targets = [...new Set(selectors.flatMap(selector => [...document.querySelectorAll(selector)]))]
                .filter(target => !rail.contains(target));
            if (resize) {
                for (const target of observed) {
                    if (!targets.includes(target)) {
                        if (target !== document.body) resize.unobserve(target);
                        observed.delete(target);
                    }
                }
                for (const target of targets) {
                    if (!observed.has(target)) { resize.observe(target); observed.add(target); }
                }
            }
            return targets.some(target => {
                const rect = target.getBoundingClientRect();
                return rect.width > 0 && rect.height > 0 && target.getClientRects().length > 0
                    && getComputedStyle(target).visibility === 'visible'
                    && rect.bottom > 0 && rect.top < innerHeight && rect.right > 0 && rect.left < innerWidth;
            });
        }
        if (resize && document.body) resize.observe(document.body);
        mutations.observe(document.documentElement, {subtree:true, childList:true, attributes:true, attributeFilter:['id','class','style','hidden']});
        for (const event of ['scroll','resize','pageshow']) window.addEventListener(event, schedule, {passive:true});
        check();
        return {blocked:measure, stop:() => {
            stopped = true;
            cancelAnimationFrame(frame);
            resize?.disconnect();
            mutations.disconnect();
            for (const event of ['scroll','resize','pageshow']) window.removeEventListener(event, schedule);
        }};
    }

    // Frontend and Playground use one executor. Only the frontend remembers playback.
    function run(rail, policy, simulate = false, remember = false) {
        const started = performance.now();
        const session = remember && policy.frequency === 'session';
        const key = 'stcta-entry:' + policy.site;
        function seen() {
            if (!session) return false;
            try { return sessionStorage.getItem(key) === '1'; }
            catch (_) { return false; }
        }
        let blocked = false, eligible = false, presented = false, visible = false, pendingAnimation = false;
        let visibilityWatch = null, moving = null, scrollHidden = false, stopScrolling = null;
        function present(currentBlocked) {
            if (typeof currentBlocked === 'boolean') blocked = currentBlocked;
            else if (eligible && visibilityWatch) blocked = visibilityWatch.blocked();
            if (!eligible) {
                waiting(rail);
                return;
            }
            const hidden = blocked || scrollHidden;
            if (moving) {
                moving.toward(hidden);
                visible = !hidden;
                return;
            }
            if (hidden) {
                if (visible) moving = motion(rail, false, () => { moving = null; });
                else waiting(rail);
                visible = false;
                return;
            }
            if (visible) return;
            // Initial frequency governs the first presentation; a completed exit reuses the preset entry.
            const play = presented || (pendingAnimation && !seen());
            if (play) moving = motion(rail, true, () => { moving = null; });
            else show(rail, false);
            if (!presented && play && session) {
                try { sessionStorage.setItem(key, '1'); } catch (_) { /* Page-only playback. */ }
            }
            presented = visible = true;
        }
        if (!simulate && policy.excluded_selectors?.length) {
            visibilityWatch = watchVisibility(rail, policy.excluded_selectors, present);
        }
        const cleanups = [];
        let done = false, frame = 0;
        function cancel() {
            if (done) return;
            done = true;
            cleanups.splice(0).forEach(clean => clean());
            cancelAnimationFrame(frame);
            frame = 0;
        }
        function finish(animate) {
            if (done) return;
            cancel();
            eligible = true;
            pendingAnimation = animate;
            present();
        }
        function listen(target, event, callback) {
            target.addEventListener(event, callback, {passive:true});
            cleanups.push(() => target.removeEventListener(event, callback));
        }
        const cancelAll = () => { cancel(); visibilityWatch?.stop(); stopScrolling?.(); moving?.stop(); moving = null; };
        const control = {stop:cancelAll, toggle:() => {
            if (!eligible) return false;
            present(!blocked);
            return true;
        }};
        // Frontend-only visibility input; unlike initial eligibility, it remains live after finish().
        if (remember && policy.hide_on_scroll_up) {
            const position = () => {
                const page = document.scrollingElement || document.documentElement;
                return Math.max(0, Math.min(page.scrollTop, page.scrollHeight - page.clientHeight));
            };
            let previous = position(), distance = 0;
            const scroll = () => {
                const top = position(), delta = top - previous;
                previous = top;
                if (!delta) return;
                distance = (Math.sign(delta) === Math.sign(distance) ? distance : 0) + delta;
                if (Math.abs(distance) < 8) return;
                const hidden = distance < 0;
                distance = 0;
                if (hidden === scrollHidden) return;
                scrollHidden = hidden;
                present();
            };
            window.addEventListener('scroll', scroll, {passive:true});
            stopScrolling = () => window.removeEventListener('scroll', scroll);
        }
        if (policy.mode === 'direct' || seen()) {
            finish(false);
            return control;
        }
        waiting(rail);
        // Commit the waiting state so repeated preview requests restart the same keyframes.
        void rail.offsetWidth;
        if (policy.mode === 'immediate') {
            finish(true);
            return control;
        }
        if (policy.mode !== 'rules' || !policy.conditions?.length) {
            finish(false);
            return control;
        }
        const conditions = policy.conditions;
        const states = conditions.map(() => 'pending');
        const targets = [];
        let domReady = document.readyState !== 'loading';
        let loaded = document.readyState === 'complete';
        const scrolling = !simulate && conditions.some(item => ['scroll','section'].includes(item.type));

        function check() {
            frame = 0;
            if (done) return;
            const page = document.scrollingElement || document.documentElement;
            const range = Math.max(0, page.scrollHeight - page.clientHeight);
            const top = Math.max(0, page.scrollTop);
            conditions.forEach((condition, index) => {
                if (states[index] !== 'pending') return;
                if (condition.type === 'load') {
                    if (loaded || simulate) states[index] = 'reached';
                } else if (condition.type === 'scroll' || condition.type === 'section') {
                    if (simulate) {
                        states[index] = 'reached';
                        return;
                    }
                    if (!domReady) return;
                    const target = targets[index];
                    if (range <= 0 || (condition.type === 'section' && !target?.isConnected)) {
                        states[index] = 'unavailable';
                        return;
                    }
                    const reached = target ? target.getBoundingClientRect().bottom <= 0
                        : top >= Math.ceil(range * condition.percent / 100) - 0.5;
                    if (reached) states[index] = 'reached';
                    else if (top + 1 >= range) states[index] = 'unavailable';
                }
            });
            const available = states.filter(state => state !== 'unavailable');
            if (!available.length) finish(false);
            else if (policy.operator === 'all' ? available.every(state => state === 'reached')
                : available.some(state => state === 'reached')) finish(true);
        }
        const schedule = () => { if (!done && !frame) frame = requestAnimationFrame(check); };
        function observe() {
            domReady = true;
            conditions.forEach((condition, index) => {
                if (condition.type === 'section') targets[index] = document.getElementById(condition.anchor);
            });
            if (window.ResizeObserver) {
                const resize = new ResizeObserver(schedule);
                resize.observe(document.body);
                new Set(targets.filter(Boolean)).forEach(target => resize.observe(target));
                cleanups.push(() => resize.disconnect());
            }
            check();
        }
        conditions.forEach((condition, index) => {
            if (condition.type === 'delay') {
                const timer = setTimeout(() => {
                    if (done) return;
                    states[index] = 'reached';
                    check();
                }, Math.max(0, condition.seconds * 1000 - (performance.now() - started)));
                cleanups.push(() => clearTimeout(timer));
            }
        });
        if (session) listen(window, 'pageshow', event => { if (event.persisted && seen()) finish(false); });
        if (!loaded && conditions.some(condition => condition.type === 'load')) {
            listen(window, 'load', () => { loaded = true; check(); });
        }
        if (scrolling) {
            listen(window, 'scroll', schedule);
            listen(window, 'resize', schedule);
            if (domReady) observe();
            else listen(document, 'DOMContentLoaded', observe);
        }
        check();
        return control;
    }

    if (document.documentElement.hasAttribute('data-preview-request')) {
        let playback = null;
        document.addEventListener('stcta-preview-entry', event => {
            const rail = document.querySelector(root);
            if (!rail || !event.detail?.policy) return;
            if (event.detail.action === 'exit') {
                if (playback?.toggle()) return;
                playback?.stop();
                playback = run(rail, {mode:'direct', frequency:'page'});
                playback.toggle();
                return;
            }
            playback?.stop();
            playback = run(rail, event.detail.policy, event.detail.simulate === true);
        });
        return;
    }

    const policy = window.stctaEntryPolicy;
    if (!policy || (policy.mode === 'direct' && !policy.excluded_selectors?.length && !policy.hide_on_scroll_up)) return;
    const rail = document.querySelector(root);
    if (rail) run(rail, policy, false, true);
    else if (document.readyState === 'loading') {
        const observer = new MutationObserver(() => {
            const node = document.querySelector(root);
            if (node) {
                observer.disconnect();
                run(node, policy, false, true);
            }
        });
        observer.observe(document.documentElement, {childList:true, subtree:true});
        document.addEventListener('DOMContentLoaded', () => observer.disconnect(), {once:true});
    }
})();
