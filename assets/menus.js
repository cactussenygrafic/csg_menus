(() => {
    const settings = window.csgDiviMenus;
    const mobile = matchMedia(`(max-width: ${settings.breakpoint}px)`);
    const hover = matchMedia('(hover: hover) and (pointer: fine)');
    const items = [...document.querySelectorAll('[data-csg-panel]')].map(panel => ({
        panel,
        config: JSON.parse(panel.dataset.csgPanel),
        triggers: [],
    }));
    const automatic = items.filter(({ config }) => config.type === 'modal' && ['scroll', 'time'].includes(config.activation));
    const pageStarted = performance.now();
    let automaticTimer;
    let active;
    let opener;
    let pinned;
    let timer;

    function close(restoreFocus = false) {
        clearTimeout(timer);
        if (!active) return;

        const { panel, triggers } = active;
        active = null;
        pinned = false;
        if (panel instanceof HTMLDialogElement) {
            panel.close();
            document.documentElement.classList.remove('csg-dm-locked');
        } else {
            panel.hidden = true;
        }
        triggers.forEach(trigger => trigger.setAttribute('aria-expanded', 'false'));
        if (restoreFocus) opener?.focus({ preventScroll: true });
        queueMicrotask(checkAutomatic);
    }

    function position(panel, trigger) {
        panel.style.setProperty('--csg-dm-top', `${Math.max(0, Math.min(trigger.getBoundingClientRect().bottom, innerHeight - 80))}px`);
    }

    function usesHover(item) {
        return item.config.type === 'mega' && item.config.mode === 'hover' && !mobile.matches && hover.matches;
    }

    function open(item, trigger, byClick) {
        const hoverInteraction = usesHover(item);
        clearTimeout(timer);
        if (active === item) {
            if (byClick && pinned) close(true);
            else if (byClick && !hoverInteraction) {
                pinned = true;
                opener = trigger;
                (item.panel.querySelector('[data-csg-close]') || item.panel).focus({ preventScroll: true });
            }
            return;
        }
        close();
        active = item;
        opener = trigger;
        pinned = byClick && !hoverInteraction;
        const { panel, config, triggers } = item;
        triggers.forEach(element => element.setAttribute('aria-expanded', 'true'));
        if (config.type !== 'mega') {
            panel.classList.toggle('csg-dm-dim', Boolean(config.type === 'modal' ? config.modal_overlay : settings.backdrop));
            panel.showModal();
            document.documentElement.classList.add('csg-dm-locked');
        } else {
            position(panel, trigger);
            panel.hidden = false;
        }
        // Divi can initialize its page before the on-demand Tabs script is available.
        if (window.jQuery && typeof window.initTabsModules === 'function') {
            const tabs = window.jQuery(panel).find('.et_pb_tabs').filter(function () {
                return !window.jQuery.data(this, 'et_pb_simple_tabs_slider');
            });
            if (tabs.length) window.initTabsModules(tabs);
        }
        if (pinned) (panel.querySelector('[data-csg-close]') || panel).focus({ preventScroll: true });
    }

    function schedule(item, event) {
        const target = event.relatedTarget;
        if (!usesHover(item) || event.pointerType !== 'mouse' || active !== item || pinned || (target instanceof Node && (item.panel.contains(target) || item.triggers.some(trigger => trigger.contains(target))))) return;
        clearTimeout(timer);
        timer = setTimeout(() => close(), settings.delay);
    }

    function matchesFragment(link, fragment) {
        if (!fragment) return false;
        if (link.getAttribute('href') === fragment) return true;
        return link.origin === location.origin && link.pathname === location.pathname &&
            link.search === location.search && link.hash === fragment;
    }

    function checkAutomatic() {
        clearTimeout(automaticTimer);
        if (active || document.hidden || document.readyState === 'loading') return;

        const elapsed = performance.now() - pageStarted;
        let nextDelay = Infinity;
        for (const item of automatic) {
            const { config } = item;
            if (item.openedAutomatically) continue;
            const delay = config.activation === 'time' ? config.auto_delay - elapsed : Infinity;
            if (delay <= 0 || (config.activation === 'scroll' && scrollY >= config.scroll_offset)) {
                item.openedAutomatically = true;
                open(item, document.activeElement, true);
                return;
            }
            nextDelay = Math.min(nextDelay, delay);
        }
        if (Number.isFinite(nextDelay)) automaticTimer = setTimeout(checkAutomatic, Math.ceil(nextDelay));
    }

    function connect() {
        const claimed = new Set();
        const links = [...document.querySelectorAll('a[href]')];
        items.forEach(item => {
            item.controller?.abort();
            item.triggers.forEach(trigger => {
                trigger.removeAttribute('aria-controls');
                trigger.removeAttribute('aria-expanded');
                if (item.config.type !== 'mega') trigger.removeAttribute('aria-haspopup');
            });
        });
        items.forEach(item => {
            item.triggers = [];
            const { config, panel } = item;
            if (automatic.includes(item)) return;
            item.controller = new AbortController();
            const options = { signal: item.controller.signal };
            let selected = [];
            if (config.selector) {
                try {
                    selected = [...document.querySelectorAll(config.selector)];
                } catch {
                    // El enlace por fragmento sigue disponible si el selector es inválido.
                }
            }
            const triggers = new Set([...selected, ...links.filter(link => matchesFragment(link, config.trigger))]);
            triggers.forEach(element => {
                const trigger = element.matches('a, button') ? element : element.querySelector('a, button');
                if (!trigger || claimed.has(trigger)) return;
                claimed.add(trigger);
                item.triggers.push(trigger);
                trigger.setAttribute('aria-controls', panel.id);
                trigger.setAttribute('aria-expanded', String(active === item));
                if (config.type !== 'mega') trigger.setAttribute('aria-haspopup', 'dialog');
                if (config.type !== 'mega' || config.mode === 'click') {
                    trigger.addEventListener('click', event => {
                        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                        event.preventDefault();
                        open(item, trigger, true);
                    }, options);
                }
                if (usesHover(item)) {
                    trigger.addEventListener('pointerenter', event => {
                        if (event.pointerType === 'mouse' && !pinned) open(item, trigger, false);
                    }, options);
                    trigger.addEventListener('pointerleave', event => schedule(item, event), options);
                }
            });
            panel.addEventListener('pointerenter', () => {
                if (active === item) clearTimeout(timer);
            }, options);
            panel.addEventListener('pointerleave', event => schedule(item, event), options);
        });
    }

    document.addEventListener('click', event => {
        if (!active) return;
        const mega = active.config.type === 'mega';
        const closeId = mega ? '' : active.config.close_id;
        const selector = !mega && active.config.close_method === 'selector' ? active.config.close_selector : '';
        const closeControl = selector && /^[.#][a-zA-Z0-9_-]+$/.test(selector) && event.target.closest(selector[0] + CSS.escape(selector.slice(1)));
        if ((closeControl && active.panel.contains(closeControl)) || (closeId && event.target.closest(`[id="${CSS.escape(closeId)}"]`))) {
            event.preventDefault();
            close(true);
            return;
        }
        if (event.target.closest('[data-csg-close]')?.closest('[data-csg-panel]') === active.panel) {
            close(true);
        } else if ((mega || active.config.close_outside) && !active.panel.contains(event.target) && !active.triggers.some(trigger => trigger.contains(event.target))) {
            close();
        } else if (active.config.close_outside && active.config.type !== 'mega' && event.target === active.panel) {
            const bounds = active.panel.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) close(true);
        }
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && active) {
            event.preventDefault();
            close(true);
        }
    });
    document.addEventListener('focusin', event => {
        if (active?.config.type === 'mega' && !active.panel.contains(event.target) && !active.triggers.some(trigger => trigger.contains(event.target))) close();
    });
    window.addEventListener('scroll', () => {
        if (active?.config.type === 'mega') position(active.panel, opener);
    }, { passive: true });
    function setupHeader() {
        const header = document.querySelector('.et-l--header, #main-header');
        if (!header) return;
        if (settings.burger_url) {
            document.querySelectorAll('.et-l--header .mobile_menu_bar, #main-header .mobile_menu_bar').forEach(trigger => {
                if (trigger.querySelector('.csg-dm-burger')) return;
                const icon = document.createElement('img');
                icon.className = 'csg-dm-burger';
                icon.alt = '';
                icon.src = settings.burger_url;
                trigger.classList.add('csg-dm-has-burger');
                trigger.append(icon);
            });
        }
        if (settings.header_mode === 'theme' || header.classList.contains('csg-dm-header')) return;
        header.classList.add('csg-dm-header', `csg-dm-header-${settings.header_mode}`);
        if (settings.header_mode !== 'absolute_fixed') return;
        const reduced = matchMedia('(prefers-reduced-motion: reduce)');
        let wasFixed;
        let motion;
        function updateHeader() {
            const fixed = scrollY > (mobile.matches ? settings.header_offset_mobile : settings.header_offset);
            if (fixed === wasFixed) return;
            const initial = wasFixed === undefined;
            wasFixed = fixed;
            motion?.cancel();
            if (fixed) header.classList.add('csg-dm-header-stuck');
            if (initial || reduced.matches) {
                header.classList.toggle('csg-dm-header-stuck', fixed);
                return;
            }
            motion = header.animate(fixed ? [{ transform: 'translateY(-100%)' }, { transform: 'none' }]
                : [{ transform: 'none' }, { transform: 'translateY(-100%)' }],
                { duration: fixed ? 280 : 180, easing: fixed ? 'ease-out' : 'ease-in', fill: 'forwards' });
            motion.onfinish = () => {
                header.classList.toggle('csg-dm-header-stuck', fixed);
                motion.cancel();
            };
        }
        window.addEventListener('scroll', updateHeader, { passive: true });
        mobile.addEventListener('change', updateHeader);
        updateHeader();
    }
    setupHeader();
    window.addEventListener('load', setupHeader, { once: true });
    mobile.addEventListener('change', connect);
    hover.addEventListener('change', connect);
    connect();
    if (automatic.length) {
        window.addEventListener('scroll', checkAutomatic, { passive: true });
        document.addEventListener('visibilitychange', checkAutomatic);
        mobile.addEventListener('change', checkAutomatic);
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', checkAutomatic, { once: true });
        else checkAutomatic();
    }
    // Divi puede construir el menú móvil al terminar de cargar la página.
    window.addEventListener('load', connect, { once: true });
})();
