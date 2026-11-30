const animationChoice = document.querySelector('[data-csg-animation-choice]');
if (animationChoice) {
    const editor = animationChoice.closest('.csg-dm-editor') || animationChoice.closest('form');
    const stage = editor.querySelector('.csg-dm-preview-stage');
    const preview = stage.querySelector('.csg-dm-preview-panel');
    const trigger = stage.querySelector('[data-preview-trigger]');
    const replay = editor.querySelector('[data-csg-preview]');
    const mode = editor.querySelector('#csg-panel-mode');
    const outside = editor.querySelector('[name="csg_panel[close_outside]"]');
    let leaveTimer;
    let pinned = false;
    const fields = {
        type: editor.querySelector('#csg-panel-type'),
        side: editor.querySelector('#csg-panel-side'),
        size: editor.querySelector('#csg-panel-size'),
        duration: editor.querySelector('#csg-panel-duration, #csg-duration'),
        delay: editor.querySelector('#csg-panel-motion_delay'),
        distance: editor.querySelector('#csg-panel-distance'),
        ease: editor.querySelector('#csg-ease'),
        edge: editor.querySelector('#csg-panel-clip_edge'),
        scale: editor.querySelector('#csg-panel-zoom_scale'),
    };

    const overlayEnabled = editor.querySelector('#csg-modal-overlay');
    const overlayColor = editor.querySelector('#csg-overlay-color');
    const overlayAlpha = editor.querySelector('#csg-overlay-alpha');

    function syncOverlay() {
        if (!overlayEnabled) return;
        stage.classList.toggle('csg-dm-preview-dim', !preview.hidden && fields.type?.value === 'modal' && overlayEnabled.checked);
        stage.style.setProperty('--csg-dm-overlay-color', overlayColor.value);
        stage.style.setProperty('--csg-dm-overlay-alpha', Number(overlayAlpha.value) / 100);
        overlayAlpha.nextElementSibling.value = `${overlayAlpha.value} %`;
    }

    for (const control of [overlayEnabled, overlayColor, overlayAlpha]) {
        control?.addEventListener('input', syncOverlay);
    }

    function syncPreview() {
        preview.dataset.type = fields.type?.value ?? 'mega';
        preview.dataset.side = fields.side?.value ?? 'right';
        preview.dataset.size = fields.size?.value ?? 'custom';
        syncOverlay();
    }

    function play() {
        syncPreview();
        const fallback = stage.closest('[data-duration]');
        const duration = Number(fields.duration?.value) * 1000 || Number(fallback?.dataset.duration) || 240;
        const ease = fields.ease?.value === 'default' ? fallback?.dataset.ease : fields.ease?.selectedOptions[0]?.dataset.css;
        const distance = Number(fields.distance?.value);
        const edge = fields.edge?.value ?? 'auto';
        preview.dataset.csgEdge = edge === 'auto' ? (preview.dataset.type === 'drawer' ? preview.dataset.side : 'top') : edge;
        preview.style.setProperty('--csg-dm-scale', (Number(fields.scale?.value) || 94) / 100);
        stage.style.setProperty('--csg-dm-duration', `${Math.min(2000, Math.max(0, duration))}ms`);
        stage.style.setProperty('--csg-dm-delay', `${Math.min(1500, Math.max(0, Number(fields.delay?.value) * 1000 || 0))}ms`);
        stage.style.setProperty('--csg-dm-ease', ease || 'ease-out');
        if (distance > 0) stage.style.setProperty('--csg-dm-distance', `${Math.min(400, distance)}px`);
        else stage.style.removeProperty('--csg-dm-distance');
        const selected = animationChoice.value === 'default'
            ? animationChoice.closest('[data-default-animation]').dataset.defaultAnimation : animationChoice.value;
        delete preview.dataset.csgMotion;
        preview.getBoundingClientRect();
        preview.dataset.csgMotion = preview.dataset.type === 'drawer' && preview.dataset.side === 'fade'
            ? 'fade' : selected === 'default' ? (preview.dataset.type === 'drawer' ? 'slide' : 'reveal') : selected;
    }

    const usesHover = () => fields.type?.value === 'mega' && mode?.value === 'hover';

    function showPreview(byClick) {
        clearTimeout(leaveTimer);
        pinned = byClick && !usesHover();
        preview.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        play();
        if (pinned) (preview.querySelector('button:not([hidden])') || preview).focus({ preventScroll: true });
    }

    function hidePreview(restoreFocus = false) {
        clearTimeout(leaveTimer);
        pinned = false;
        preview.hidden = true;
        syncOverlay();
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus({ preventScroll: true });
    }

    trigger.addEventListener('click', () => {
        if (usesHover()) return;
        if (!preview.hidden && pinned) hidePreview(true);
        else showPreview(true);
    });
    trigger.addEventListener('pointerenter', event => {
        clearTimeout(leaveTimer);
        if (event.pointerType === 'mouse' && !pinned && usesHover() && preview.hidden) {
            showPreview(false);
        }
    });
    for (const area of [trigger, preview]) {
        area.addEventListener('pointerenter', () => clearTimeout(leaveTimer));
        area.addEventListener('pointerleave', event => {
            const next = event.relatedTarget;
            if (!usesHover() || preview.hidden || pinned || event.pointerType !== 'mouse' || (next instanceof Node && (trigger.contains(next) || preview.contains(next)))) return;
            leaveTimer = setTimeout(() => hidePreview(), Number(stage.closest('[data-hover-delay]')?.dataset.hoverDelay ?? 180));
        });
    }
    stage.addEventListener('click', event => {
        if (preview.hidden) return;
        if (event.target.closest('.csg-dm-preview-close')) hidePreview(true);
        else if ((fields.type?.value === 'mega' || outside?.checked !== false) && !preview.contains(event.target) && !trigger.contains(event.target)) hidePreview(true);
    });
    editor.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !preview.hidden && stage.contains(event.target)) {
            event.preventDefault();
            hidePreview(true);
        }
    });
    replay.addEventListener('click', () => showPreview(true));
    [animationChoice, ...Object.values(fields)].forEach(field => field?.addEventListener('change', () => {
        syncPreview();
        if (!preview.hidden) play();
    }));

    const closeColor = editor.querySelector('#csg-close-color');
    function syncClosePreview() {
        const icon = editor.querySelector('[name="csg_panel[close_icon]"]:checked');
        if (!icon) return;
        const media = editor.querySelector('.csg-dm-close-image img');
        editor.querySelector('.csg-dm-icon-grid').style.setProperty('--csg-dm-close-color', closeColor.value);
        for (const [position, setting] of [['in', 'inside'], ['out', 'exterior']]) {
            const mark = preview.querySelector(`.csg-dm-preview-close-${position}`);
            mark.hidden = fields.type?.value === 'mega' || editor.querySelector('#csg-close-method').value !== 'icon' || editor.querySelector('[name="csg_panel[close_position]"]:checked')?.value !== setting;
            mark.style.setProperty('--csg-dm-close-color', closeColor.value);
            const glyph = icon.nextElementSibling?.querySelector('.csg-dm-svg-icon');
            if (glyph) mark.replaceChildren(glyph.cloneNode(true));
            else mark.textContent = icon.value === 'custom' ? '×' : icon.nextElementSibling.textContent;
            if (icon.value === 'custom' && !media.hidden) {
                const img = document.createElement('img');
                img.src = media.src;
                img.alt = '';
                mark.replaceChildren(img);
            }
        }
    }
    editor.addEventListener('change', syncClosePreview);
    closeColor?.addEventListener('input', syncClosePreview);
    syncClosePreview();
    syncPreview();
}

document.querySelectorAll('.csg-dm-media').forEach(field => {
    const input = field.querySelector('input');
    const preview = field.querySelector('img');
    const clear = field.querySelector('[data-media-clear]');
    const status = field.querySelector('[role="status"]');
    field.querySelector('[data-media-pick]').addEventListener('click', () => {
        const frame = wp.media({ title: 'Elegir icono', library: { type: 'image' }, multiple: false });
        frame.on('select', () => {
            const file = frame.state().get('selection').first().toJSON();
            const allowed = field.dataset.burger === '1'
                ? ['image/png', 'image/svg+xml'] : ['image/png', 'image/svg+xml', 'image/webp', 'image/jpeg', 'image/gif'];
            if (!allowed.includes(file.mime)) {
                status.textContent = 'Elige una imagen con un formato admitido.';
                return;
            }
            const custom = field.closest('.csg-dm-close-image')?.querySelector('input[type="radio"]');
            if (custom) custom.checked = true;
            input.value = file.id;
            preview.src = file.url;
            preview.hidden = clear.hidden = false;
            status.textContent = '';
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        frame.open();
    });
    clear.addEventListener('click', () => {
        const custom = field.closest('.csg-dm-close-image')?.querySelector('input[type="radio"]');
        if (custom?.checked) field.closest('[data-csg-condition="close-icon"]').querySelector('input[value="cross"]').checked = true;
        input.value = '';
        preview.removeAttribute('src');
        preview.hidden = clear.hidden = true;
        status.textContent = '';
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
});
const trashPanel = document.querySelector('.post-type-csg_menu #submitdiv #delete-action a.submitdelete');
if (trashPanel && new URL(trashPanel.href).searchParams.get('action') === 'trash') {
    trashPanel.textContent = 'Borrar';
}

document.querySelectorAll('[data-csg-time]').forEach(range => {
    const output = range.parentElement.querySelector('output');
    const format = new Intl.NumberFormat(document.documentElement.lang || 'es', { maximumFractionDigits: 2 });
    range.addEventListener('input', () => {
        const value = Number(range.value);
        output.value = range.hasAttribute('data-inherit') && !value ? 'Ajuste general' : `${format.format(value)} s`;
    });
});

const settingsForm = document.querySelector('.csg-dm-editor, .csg-dm-settings form');
if (settingsForm) {
    const conditionalFields = settingsForm.querySelectorAll('[data-csg-condition]');
    function syncConditionalFields() {
        const field = selector => settingsForm.querySelector(selector);
        const type = field('#csg-panel-type')?.value;
        const drawer = type === 'drawer';
        const side = field('#csg-panel-side')?.value;
        const full = drawer && field('#csg-panel-size')?.value === 'full';
        const closeMethod = field('#csg-close-method')?.value;
        const hasIcon = closeMethod === 'icon';
        const animation = field('#csg-animation');
        const selection = animation?.value;
        const general = type && selection === 'default' ? animation.closest('[data-default-animation]').dataset.defaultAnimation : selection;
        const resolved = drawer && side === 'fade' ? 'fade' : general === 'default' && type ? (drawer ? 'slide' : 'reveal') : general;
        const activation = type === 'modal' ? field('#csg-activation')?.value : 'link';
        const conditions = {
            modal: type === 'modal',
            'modal-overlay': type === 'modal' && field('#csg-modal-overlay')?.checked,
            'activation-link': activation === 'link',
            'activation-scroll': activation === 'scroll',
            'activation-time': activation === 'time',
            'activation-auto': activation !== 'link',
            'include-content': field('#csg-limit-content')?.checked,
            'exclude-content': field('#csg-exclude-content')?.checked,
            always: true,
            mega: type === 'mega',
            drawer,
            dialog: Boolean(type && type !== 'mega'),
            'animation-choice': !(drawer && side === 'fade'),
            motion: resolved !== 'none',
            slide: resolved === 'slide',
            clip: resolved === 'clip',
            zoom: resolved === 'zoom',
            'close-icon': hasIcon,
            'close-selector': closeMethod === 'selector',
            'full-exterior': full && hasIcon && field('[name="csg_panel[close_position]"]:checked')?.value === 'exterior',
            'header-offset': field('#csg-header-mode')?.value === 'absolute_fixed',
        };
        for (const element of conditionalFields) {
            element.hidden = !conditions[element.dataset.csgCondition];
        }
    }
    settingsForm.addEventListener('change', syncConditionalFields);
    syncConditionalFields();
}

const includeContent = document.querySelector('#csg-limit-content');
const excludeContent = document.querySelector('#csg-exclude-content');
for (const [current, other] of [[includeContent, excludeContent], [excludeContent, includeContent]]) {
    current?.addEventListener('change', () => {
        if (current.checked) other.checked = false;
    });
}

if (window.jQuery?.fn.select2) {
    window.jQuery('[data-csg-content]').each(function () {
        const nonce = this.dataset.csgContent;
        window.jQuery(this).select2({
            width: '100%',
            placeholder: 'Buscar por título',
            language: {
                noResults: () => 'No se encontraron contenidos',
                searching: () => 'Buscando…',
            },
            ajax: {
                url: window.ajaxurl,
                delay: 250,
                data: params => ({ action: 'csg_menus_search', nonce, q: params.term || '', page: params.page || 1 }),
            },
        });
    });
}

const panelTitle = document.querySelector('.post-type-csg_menu #titlediv');
const panelActions = panelTitle?.closest('form')?.querySelector('#submitdiv');
if (panelActions?.querySelector('#publish')) {
    const header = document.createElement('div');
    header.className = 'csg-dm-editor-header';
    panelTitle.before(header);
    header.append(panelTitle, panelActions);
}

const zoomScale = document.querySelector('#csg-panel-zoom_scale');
zoomScale?.addEventListener('input', () => {
    zoomScale.nextElementSibling.value = `${zoomScale.value} %`;
});
