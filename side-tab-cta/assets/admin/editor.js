(() => {
    'use strict';
    const byId = id => document.getElementById(id);
    const config = JSON.parse(byId('stc-config').textContent);
    const panel = byId('stc-controls');
    const frame = byId('stc-frame');
    const languageGroup = byId('stc-languages');
    const toolbarLanguages = byId('stc-toolbar-languages');
    let draft = config.draft;
    let library = config.library;
    let designName = draft.design_name || '';
    let libraryKey = Object.keys(library).find(key => library[key].name === designName) || '';
    let loadedRevision = library[libraryKey]?.revision || '';
    let libraryBusy = false;
    let revision = config.revision;
    let lang = config.primary;
    let tab = 'design';
    let dirty = false;
    let designButtonId = '';
    let designScope = 'preset';
    let buttonsBaseline = '', dirtyOnEntry = false;
    let previewTimer, previewRequest = 0, edits = 0, rows = [];
    let saving = false, importSequence = 0, importing = false, unconfirmed = null;
    const uploads = new Map();
    const expanded = new Set(['preset', 'destinations', 'entry-simulation']);
    let fieldId = 0;
    const names = {none:'未設定', url:'自訂網址', page:'頁面', category:'分類頁面', home:'首頁', post_tag:'標籤頁面'};
    const reasons = {primary:'主語系目標', inherited:'沿用主設定', translation:'Polylang 譯本',
        override:'語系覆寫', fallback:'語系後備', unbound:'尚未綁定', unavailable:'目標無效或缺譯'};
    const emptyTarget = () => ({type:'none'});

    function el(tag, text, className) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    function status(message, error = false) {
        const node = byId('stc-status');
        node.textContent = message;
        node.classList.toggle('error-text', error);
    }
    async function responseData(response) {
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.success) {
            const error = new Error(result?.data?.message || '沒有收到有效回應，請確認連線與登入狀態後重試。');
            error.httpStatus = response.status;
            throw error;
        }
        return result.data;
    }
    function previewLanguage() {
        return tab === 'design' ? config.primary : lang;
    }
    async function call(op, extra = {}) {
        const body = new URLSearchParams({action:'side_tab_cta_editor', nonce:config.nonce,
            payload:JSON.stringify({op, lang:previewLanguage(), ...extra})});
        return responseData(await fetch(config.endpoint, {method:'POST', body}));
    }
    function button(text, action, primary = false) {
        const node = el('button', text, primary ? 'button button-primary' : 'button');
        node.type = 'button';
        node.addEventListener('click', async () => {
            node.disabled = true;
            try { await action(); }
            catch (error) { status(error.message, true); }
            finally { node.disabled = false; }
        });
        return node;
    }
    function field(label, input) {
        const node = el('label', undefined, 'stc-field');
        const caption = el('span', label);
        caption.id = 'stc-field-' + ++fieldId;
        input.setAttribute('aria-labelledby', caption.id);
        node.append(caption, input);
        return node;
    }
    function input(value, onEdit, type = 'text') {
        const node = el('input');
        node.type = type;
        node.value = value ?? '';
        node.addEventListener('input', () => onEdit(node.value));
        return node;
    }
    function options(select, entries, value) {
        select.replaceChildren(...Object.entries(entries).map(([key, label]) => new Option(label, key)));
        select.value = value;
    }
    function select(entries, value, action) {
        const node = el('select');
        options(node, entries, value);
        node.addEventListener('change', () => action(node.value));
        return node;
    }
    function line(...children) {
        const wrap = el('div', undefined, 'stc-line');
        wrap.append(...children);
        return wrap;
    }
    function section(id, title) {
        const box = el('details', undefined, 'stc-section');
        box.dataset.section = id;
        box.open = expanded.has(id);
        const fields = el('div', undefined, 'stc-fields');
        box.append(el('summary', title), fields);
        panel.append(box);
        return fields;
    }
    const siteSettingHint = '匯入設計 JSON 時保留本站值。';
    function siteSetting(node) {
        node.classList.add('stc-site-setting');
        node.setAttribute('aria-description', siteSettingHint);
        return node;
    }
    function designGroup(parent, title) {
        const group = el('fieldset', undefined, 'stc-design-group');
        group.append(el('legend', title));
        parent.append(group);
        return group;
    }
    function changed(suggestName = true) {
        if (tab === 'design' && suggestName !== false && !designName) {
            const prefix = config.presets[draft.preset].split(' ')[0] + '-自訂-';
            let number = 1;
            while (Object.hasOwn(library, 'custom-' + prefix + number)) number++;
            designName = prefix + number;
            const name = byId('stc-design-name');
            if (name) name.value = designName;
        }
        dirty = true;
        edits++;
        updateSaveControl();
        status('有尚未儲存的變更。');
        schedulePreview();
    }
    // Links are edited here but tested in Playground. An unfinished URL or page
    // selection must not block visual editing or change the draft used for saving.
    function buttonAppearanceDraft() {
        const buttons = draft.buttons.map(item => {
            const translation = item.translations[lang];
            const translations = translation && lang !== config.primary
                ? {[lang]: {...translation, target:emptyTarget()}} : {};
            const icon = item.icon.url ? item.icon : {...item.icon, type:'builtin'};
            return {...item, label:item.label.trim() || '\u00a0', icon, target:emptyTarget(), translations};
        });
        return {...draft, buttons, fallbacks:{}};
    }
    function setPreviewLoading(busy) {
        byId('stc-stage').setAttribute('aria-busy', String(busy));
        byId('stc-loading-label').textContent = busy ? '載入預覽中…' : '';
    }
    function reloadPreview() {
        rows = [];
        byId('stc-preview-error').textContent = '';
        setPreviewLoading(true);
        schedulePreview();
    }
    function schedulePreview() {
        const request = ++previewRequest;
        clearTimeout(previewTimer);
        previewTimer = setTimeout(async () => {
            try {
                let result;
                try {
                    result = await call('preview', {draft, request});
                } catch (error) {
                    if (request !== previewRequest || tab !== 'buttons' || error.httpStatus !== 400) throw error;
                    result = await call('preview', {draft:buttonAppearanceDraft(), request});
                }
                if (request !== previewRequest) return;
                byId('stc-preview-error').textContent = '';
                frame.srcdoc = result.document;
                rows = result.rows;
                if (tab === 'playground') renderReport();
            } catch (error) {
                if (request !== previewRequest) return;
                rows = [];
                frame.srcdoc = '<!doctype html><html lang="zh-Hant"><body></body></html>';
                if (tab === 'playground') renderReport();
                setPreviewLoading(false);
                byId('stc-preview-error').textContent = error.message;
            }
        }, 180);
    }
    // A full-width frame uses the same responsive CSS as the site. Only the
    // painted rail and its shadow occupy the editing surface, even on hover.
    function fitButtonPreview(doc) {
        const rail = doc.querySelector('.stcta');
        const workspace = byId('stc-workspace');
        const stage = byId('stc-stage');
        stage.style.removeProperty('--stc-rail-window');
        stage.style.removeProperty('--stc-rail-top');
        doc.documentElement.classList.add('stc-button-frame');
        if (!rail) {
            workspace.style.removeProperty('--stc-rail-gutter');
            workspace.removeAttribute('data-stack-preview');
            return;
        }
        const buttons = [...rail.querySelectorAll('.stcta__button')];
        function measure() {
            if (tab !== 'buttons' || doc !== frame.contentDocument) return;
            const width = frame.clientWidth, height = frame.clientHeight;
            const bounds = rail.getBoundingClientRect();
            const gutter = Math.ceil(width - bounds.left + 20);
            workspace.style.setProperty('--stc-rail-gutter', gutter + 'px');
            workspace.toggleAttribute('data-stack-preview', width - gutter < 195);
            const rects = [bounds, ...buttons.map(node => node.getBoundingClientRect())];
            const left = Math.max(0, Math.floor(Math.min(...rects.map(rect => rect.left))) - 24);
            const top = Math.max(0, Math.floor(Math.min(...rects.map(rect => rect.top))) - 24);
            const bottom = Math.max(0, height - Math.ceil(Math.max(...rects.map(rect => rect.bottom))) - 24);
            stage.style.setProperty('--stc-rail-window', `${top}px 0 ${bottom}px ${left}px`);
            stage.style.setProperty('--stc-rail-top', top + 'px');
        }
        const observer = new doc.defaultView.ResizeObserver(measure);
        [doc.documentElement, rail, ...buttons].forEach(node => observer.observe(node));
        doc.defaultView.addEventListener('pagehide', () => observer.disconnect(), {once:true});
        measure();
    }
    frame.addEventListener('load', () => {
        const doc = frame.contentDocument;
        if (!doc) return;
        const queries = new Set(Object.values(config.presetWidths).flatMap(width => Object.keys(width.at || {})));
        for (const query of queries) doc.defaultView.matchMedia(query).addEventListener('change', updateWidthHint);
        updateWidthHint();
        if (doc.documentElement?.dataset.previewRequest === String(previewRequest)) {
            if (tab === 'buttons') fitButtonPreview(doc);
            setPreviewLoading(false);
        }
        doc.addEventListener('click', event => {
            const link = event.target.closest('.stcta__button');
            if (link) {
                event.preventDefault();
                if (tab === 'playground') byId('stc-playground-message').textContent = link.getAttribute('href') || '此按鈕尚未綁定目的地。';
            }
        });
    });
    function setLang(value) {
        lang = value;
        reloadPreview();
        render();
    }
    function download(name, data, type) {
        const url = URL.createObjectURL(new Blob([data], {type}));
        const link = el('a');
        link.href = url;
        link.download = name;
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    // The selector stores a typed object ID. Search text and paging are disposable UI state.
    function targetPicker(title, current, language, setTarget, noneLabel, settings = {}) {
        let target = current || emptyTarget();
        const root = el('div', undefined, 'stc-picker');
        const extra = el('div', undefined, 'stc-picker');
        const types = {...names, none:noneLabel || names.none};
        function commit(next) {
            target = next;
            setTarget(next);
            (settings.onEdit || changed)();
        }
        if (!settings.pageOnly) root.append(field(title, select(types, target.type, type => {
            commit(type === 'url' ? {type, url:''} : ['page','category','post_tag'].includes(type) ? {type, id:0} : {type});
            paint();
        })));
        root.append(extra);
        function paint() {
            extra.replaceChildren();
            if (target.type === 'url') {
                const url = input(target.url, value => commit({type:'url', url:value}), 'url');
                url.placeholder = 'https://';
                extra.append(field('網址', url));
                return;
            }
            if (!['page','category','post_tag'].includes(target.type)) return;
            const type = target.type;
            let page = 1, request = 0, timer;
            const search = input('', () => {
                request++;
                clearTimeout(timer);
                timer = setTimeout(() => load(1), 200);
            }, 'search');
            const choices = el('select');
            const hint = el('small');
            choices.addEventListener('change', () => commit({type, id:Number(choices.value)}));
            const prev = button('上一頁', () => load(page - 1));
            const next = button('下一頁', () => load(page + 1));
            extra.append(field('搜尋名稱', search), field('選擇項目', choices), line(prev, hint, next));
            async function load(number) {
                const ticket = ++request;
                try {
                    const data = await call('choices', {lang:language, type, search:search.value, page:number, selected:target.id || 0});
                    if (ticket !== request || !extra.contains(choices)) return;
                    page = number;
                    choices.replaceChildren(new Option('請選擇…', '0'));
                    const choicesList = [...data.items];
                    if (target.id && !choicesList.some(item => item.id === target.id)) {
                        choicesList.unshift({id:target.id, name:data.selectedName || '原選項目前無法使用'});
                    }
                    choicesList.forEach(item => choices.add(new Option(item.name + ' · #' + item.id, String(item.id))));
                    choices.value = String(target.id || 0);
                    prev.hidden = page === 1;
                    next.hidden = !data.more;
                    hint.textContent = data.items.length ? '第 ' + page + ' 頁' : '沒有符合的項目';
                } catch (error) { hint.textContent = error.message; }
            }
            load(1);
        }
        paint();
        return root;
    }

    function filePicker(accept, receive) {
        const file = el('input');
        file.type = 'file';
        file.accept = accept;
        file.addEventListener('change', async () => {
            if (!file.files[0]) return;
            try { await receive(file.files[0]); }
            catch (error) { status(error.message, true); }
        });
        file.click();
    }
    function mediaFields(container, item) {
        const icon = item.icon;
        container.append(field('圖示來源', select({builtin:'內建圖示', image:'Static Image', lottie:'Lottie File'}, icon.type, type => {
            icon.type = type;
            icon.url = '';
            uploads.delete(icon);
            changed();
            render();
        })));
        if (icon.type === 'builtin') {
            container.append(field('圖形', select({pricing:'詢價', contact:'信封', trial:'試管'}, icon.name, name => {
                icon.name = name;
                changed();
            })));
            return;
        }
        function setUrl(url) {
            uploads.delete(icon);
            icon.url = url;
            changed();
        }
        const address = input(icon.url, setUrl, 'url');
        address.placeholder = 'https://';
        container.append(field('媒體網址', address));
        const picker = button('從媒體庫選擇', () => {
            const type = icon.type;
            if (saving) edits++;
            const params = {title:'選擇圖示', multiple:false};
            if (icon.type === 'image') params.library = {type:'image'};
            const media = wp.media(params);
            media.on('select', () => {
                if (!draft.buttons.includes(item) || icon.type !== type) return;
                address.value = media.state().get('selection').first().get('url');
                setUrl(address.value);
                if (!address.isConnected && tab === 'design') render();
            });
            media.open();
        });
        container.append(picker);
        if (icon.type === 'lottie') container.append(button('上傳 Lottie 檔案', () => filePicker('.lottie,.json', async file => {
            const ticket = {};
            uploads.set(icon, ticket);
            edits++;
            updateSaveControl();
            status('正在上傳圖示。');
            const body = new FormData();
            body.append('action','side_tab_cta_animation');
            body.append('nonce',config.nonce);
            body.append('animation',file);
            try {
                const data = await responseData(await fetch(config.endpoint, {method:'POST', body}));
                if (uploads.get(icon) !== ticket || !draft.buttons.includes(item)) return;
                address.value = data.url;
                setUrl(data.url);
                if (!address.isConnected && tab === 'design') render();
            } catch (error) {
                if (uploads.get(icon) === ticket && draft.buttons.includes(item)) throw error;
            } finally {
                if (uploads.get(icon) === ticket) uploads.delete(icon);
                updateSaveControl();
            }
        })));
    }

    function updateSaveControl() {
        byId('stc-save').disabled = saving || importing || libraryBusy || draft.buttons.some(item => uploads.has(item.icon));
    }

    async function importSettings(readFile, {backup = false, legacyChoice, name = ''} = {}) {
        const ticket = ++importSequence;
        const atStart = edits;
        importing = true;
        status(backup ? '正在讀取完整備份…' : '正在載入設計…');
        updateSaveControl();
        try {
            const file = await readFile();
            const legacyId = legacyChoice?.value || '';
            const data = backup ? await call('validate', {draft:file}) : await call('import_design', {design:file, legacyId, buttonIds:draft.buttons.map(item => item.id)});
            if (ticket !== importSequence) return;
            if (edits !== atStart) {
                status('已保留驗證期間的編輯。若要以檔案取代草稿，請再匯入一次。');
                return;
            }
            if (backup) {
                draft = data.draft;
            } else {
                const style = {...draft.style};
                config.designKeys.forEach(key => delete style[key]);
                Object.assign(style, data.design.style);
                for (const item of draft.buttons) {
                    if (!Object.hasOwn(data.design.button_styles, item.id)) continue;
                    const values = data.design.button_styles[item.id];
                    if (file.version >= 3) {
                        const {preset_style: layer, ...common} = values;
                        const siteFonts = old => Object.fromEntries(config.fontKeys.filter(key => Object.hasOwn(old, key)).map(key => [key, old[key]]));
                        item.style = {...common, ...siteFonts(item.style)};
                        const scoped = {...layer, ...siteFonts(item.preset_styles[data.design.preset] ?? {})};
                        if (Object.keys(scoped).length) item.preset_styles[data.design.preset] = scoped;
                        else delete item.preset_styles[data.design.preset];
                    } else {
                        Object.assign(item.style, values);
                        // A mapped legacy color must be effective in the imported preset.
                        const layer = item.preset_styles[data.design.preset];
                        if (layer) for (const key of Object.keys(values)) delete layer[key];
                    }
                }
                draft = {...draft, preset:data.design.preset, style, custom_css:data.design.custom_css};
            }
            if (!backup) delete draft.design_name;
            designName = backup ? draft.design_name || '' : name;
            libraryKey = Object.keys(library).find(key => library[key].name === draft.design_name) || '';
            loadedRevision = '';
            changed(!backup);
            render();
            status(backup ? '已還原完整草稿，請核對本站資料後儲存。' : '已套用設計草稿，請確認預覽後儲存。');
        } catch (error) {
            if (ticket === importSequence) {
                if (!backup && error.httpStatus === 422 && legacyChoice?.isConnected) {
                    legacyChoice.closest('label').hidden = false;
                    legacyChoice.focus();
                }
                status(error.message, true);
            }
        } finally {
            if (ticket === importSequence) importing = false;
            updateSaveControl();
        }
    }

    function designMeasurements() {
        const doc = frame.contentDocument;
        if (tab !== 'design' || doc?.documentElement?.dataset.previewRequest !== String(previewRequest)) return null;
        const rail = doc.querySelector('.stcta');
        const first = rail?.querySelector('.stcta__button');
        if (!first || first.matches(':hover, :focus-visible')) return null;
        const icon = first.querySelector('.stcta__icon').getBoundingClientRect();
        const row = first.getBoundingClientRect();
        return {viewport:doc.documentElement.clientWidth, rail:rail.getBoundingClientRect().width,
            width:row.width, height:row.height, iconWidth:icon.width, iconHeight:icon.height};
    }

    function updateWidthHint() {
        const node = byId('stc-collapsed-width');
        if (!node) return;
        const preset = config.presetWidths[draft.preset];
        let width = preset.width;
        for (const [query, pixels] of Object.entries(preset.at || {})) {
            if (frame.contentWindow.matchMedia(query).matches) width = pixels;
        }
        const rail = frame.contentDocument?.querySelector('.stcta--' + draft.preset);
        if (preset.content && frame.contentWindow.matchMedia(preset.content).matches && !draft.style.buttonWidth && rail) {
            width = Math.round(rail.getBoundingClientRect().width * 100) / 100;
        }
        node.placeholder = String(width);
    }

    function addWidthField(group, label, node) {
        const row = el('div', undefined, 'stc-width-control');
        const reset = el('button', '恢復預設', 'button');
        reset.type = 'button';
        node.id = 'stc-collapsed-width';
        reset.setAttribute('aria-controls', node.id);
        const syncReset = () => { reset.disabled = node.value === '' && !node.validity.badInput; };
        reset.addEventListener('click', () => {
            node.value = '';
            node.dispatchEvent(new Event('input', {bubbles:true}));
            node.focus();
        });
        node.addEventListener('input', syncReset);
        row.append(field(label, node), reset);
        group.append(row);
        syncReset();
        updateWidthHint();
    }

    function addStyleField(group, style, key, local, onChange = changed) {
        const [label, type, min, max, defaultValue] = config.fields[key] ?? config.presetFields[draft.preset][key];
        const update = value => {
            if (value === '') delete style[key];
            else style[key] = type === 'number' ? Number(value) : value;
            onChange();
        };
        if (type === 'select') {
            const node = select({'':'繼承', ...min}, style[key] ?? '', update);
            if (!local && !config.designKeys.includes(key)) siteSetting(node);
            group.append(field(label, node));
            return;
        }
        const node = input(style[key], update, type === 'number' ? 'number' : 'text');
        if (!local && !config.designKeys.includes(key)) siteSetting(node);
        if (type === 'number') {
            node.min = min;
            node.max = max;
            if (key === 'buttonWidth') {
                addWidthField(group, label, node);
                return;
            }
            node.placeholder = local ? '繼承' : defaultValue ?? '預設';
            group.append(field(label, node));
        } else {
            node.placeholder = local ? '上層配色' : '樣版配色';
            const picker = el('input');
            picker.type = 'color';
            picker.setAttribute('aria-label', label + '選色器');
            picker.value = /^#[0-9a-f]{6}$/i.test(node.value) ? node.value : '#e6002d';
            picker.addEventListener('input', () => {
                node.value = picker.value;
                node.dispatchEvent(new Event('input'));
            });
            node.addEventListener('input', () => {
                if (/^#[0-9a-f]{6}$/i.test(node.value)) picker.value = node.value;
            });
            const row = el('div', undefined, 'stc-color-row');
            const colorLabel = el('label', label);
            node.id = (local ? 'stc-item-color-' : 'stc-color-') + key;
            colorLabel.htmlFor = node.id;
            row.append(colorLabel, picker, node);
            group.append(row);
        }
    }

    const textRoles = {label:'按鈕名稱', description:'展開文案'};
    const textKeys = new Set(['fontFamily', ...Object.keys(textRoles).flatMap(role =>
        ['FontFamily','FontSize','FontWeight','Color'].map(suffix => role + suffix))]);

    function fontPicker(group, title, value, inherited, write, key) {
        const arial = 'Arial, sans-serif';
        const initial = !value ? '' : value === arial ? 'arial' : value.startsWith('gf:') ? 'google' : 'custom';
        const extra = el('div', undefined, 'stc-font-extra');
        const name = input('', () => {
            const text = name.value.trim();
            write(text && source.value === 'google' ? 'gf:' + text : text);
        });
        name.setAttribute('aria-label', title + '名稱或清單');
        const browse = el('a', '瀏覽 Google Fonts ↗');
        const hint = el('small');
        browse.href = 'https://fonts.google.com/';
        browse.target = '_blank';
        browse.rel = 'noopener noreferrer';
        function show(mode, text) {
            extra.hidden = !['google','custom'].includes(mode);
            name.value = text;
            name.placeholder = mode === 'google' ? 'Noto Sans TC' : '"Noto Sans TC", sans-serif';
            browse.hidden = mode !== 'google';
            hint.textContent = mode === 'google' ? '預覽與網站會向 Google 載入此字型。' : '輸入網站已載入的字型名稱，可用逗號列出替代字型。';
        }
        const source = select({'':inherited, arial:'Arial', google:'Google Fonts', custom:'自訂'}, initial, mode => {
            show(mode, '');
            write(mode === 'arial' ? arial : '');
            if (!extra.hidden) name.focus();
        });
        if (config.fontKeys.includes(key)) [source, name].forEach(siteSetting);
        show(initial, initial === 'google' ? value.slice(3) : initial === 'custom' ? value : '');
        extra.append(name, hint, browse);
        group.append(field(title, source), extra);
    }

    function typographyControls(group, style, local, onChange) {
        const write = (key, value) => {
            if (value === '') delete style[key];
            else style[key] = value;
            onChange();
        };
        if (!local) fontPicker(group, '基礎字型', style.fontFamily, '繼承網站字型', value => write('fontFamily', value), 'fontFamily');
        for (const [role, title] of Object.entries(textRoles)) {
            const block = el('fieldset', undefined, 'stc-type-group');
            block.append(el('legend', title));
            const family = role + 'FontFamily', size = role + 'FontSize', weight = role + 'FontWeight', color = role + 'Color';
            fontPicker(block, title + '字型', style[family], local ? '繼承上層字型' : '沿用基礎字型', value => write(family, value), family);
            const row = el('div', undefined, 'stc-type-row');
            const px = input(style[size], val => write(size, val === '' ? '' : Number(val)), 'number');
            px.min = config.fields[size][2]; px.max = config.fields[size][3];
            px.placeholder = local ? '繼承' : (draft.preset === 'border-extension' && role === 'label' ? '10–11' : '14');
            px.setAttribute('aria-label', title + '字級（px）');
            const unit = el('label', undefined, 'stc-type-size');
            unit.append(px, el('span','px'));

            const weights = el('select');
            weights.setAttribute('aria-label', title + '字重');
            weights.add(new Option('繼承', ''));
            ['極細','特細','細體','一般','中等','半粗','粗體','特粗','黑體'].forEach((label,index) => {
                const n = (index + 1) * 100;
                weights.add(new Option(n + ' · ' + label, String(n)));
            });
            weights.add(new Option('自訂字重', 'custom'));
            const custom = input(style[weight], val => write(weight, val === '' ? '' : Number(val)), 'number');
            custom.min = config.fields[weight][2]; custom.max = config.fields[weight][3];
            const customField = field(title + '自訂字重', custom);
            const current = String(style[weight] ?? '');
            weights.value = [...weights.options].some(opt => opt.value === current) ? current : 'custom';
            customField.hidden = weights.value !== 'custom';
            weights.addEventListener('change', () => {
                customField.hidden = weights.value !== 'custom';
                if (customField.hidden) {
                    custom.value = weights.value;
                    write(weight, weights.value === '' ? '' : Number(weights.value));
                } else { custom.focus(); }
            });

            const swatch = el('input');
            swatch.type = 'color'; swatch.value = style[color] ?? '#000000';
            swatch.setAttribute('aria-label', title + '文字色');
            const hex = input(style[color], value => {
                if (/^#[0-9a-f]{6}$/i.test(value)) swatch.value = value;
                swatch.classList.toggle('is-inherited', !value);
                write(color, value);
            });
            hex.placeholder = local ? '上層配色' : '按鈕配色'; hex.maxLength = 7;
            hex.setAttribute('aria-label', title + '文字色碼（清空後沿用' + hex.placeholder + '）');
            swatch.classList.toggle('is-inherited', !style[color]);
            swatch.addEventListener('input', () => {
                swatch.classList.remove('is-inherited'); hex.value = swatch.value; write(color, swatch.value);
            });
            row.append(unit, weights, swatch, hex);
            block.append(row, customField);
            group.append(block);
        }
    }

    function namedDesignControls(preset) {
        const controls = el('fieldset');
        controls.disabled = libraryBusy;
        const picker = select({'':'選擇已存樣版', ...Object.fromEntries(
            Object.entries(library).map(([key, record]) => [key, record.name])
        )}, libraryKey, value => { libraryKey = value; render(); });
        const name = input(designName, value => {
            designName = value;
            dirty = true;
            edits++;
            status('有尚未儲存的變更。');
            update.disabled = !canUpdate();
        });
        name.id = 'stc-design-name';
        name.placeholder = '輸入自訂樣版名稱';
        const selected = library[libraryKey];
        const canUpdate = () => loadedRevision && selected?.revision === loadedRevision && selected.name === designName.trim() && draft.design_name === selected.name;
        async function run(op) {
            if (byId('stc-save').disabled) { status('請等候目前操作完成後再試。'); return; }
            if (op === 'library_delete' && !window.confirm('刪除樣版「' + selected.name + '」？')) return;
            const creating = op === 'library_create';
            const loading = op === 'library_load';
            const removing = op === 'library_delete';
            const requested = creating ? name.value.trim() : selected.name;
            const start = edits;
            const initialName = designName;
            libraryBusy = controls.disabled = true;
            updateSaveControl();
            status(loading ? '正在載入樣版…' : removing ? '正在刪除樣版…' : '正在儲存樣版…');
            try {
                const data = await call(op, {name:requested, expected:selected?.revision,
                    ...(loading || removing ? {} : {draft})});
                library = data.index;
                if (removing) {
                    if (designName === requested) designName = '';
                    if (draft.design_name === requested) { delete draft.design_name; changed(false); }
                    libraryKey = '';
                    loadedRevision = '';
                    status('已刪除自訂樣版。');
                } else if (edits !== start || initialName !== designName || importing) {
                    status(loading ? '已保留後續編輯，請重新載入樣版。' : '已存入點擊時的設計，後續編輯仍在草稿中。');
                } else {
                    if (loading) {
                        const snapshot = data.record.design;
                        draft.preset = snapshot.preset;
                        draft.style = snapshot.style;
                        draft.custom_css = snapshot.custom_css;
                        for (const item of draft.buttons) {
                            if (!Object.hasOwn(snapshot.buttons, item.id)) continue;
                            const saved = snapshot.buttons[item.id];
                            item.style = saved.style;
                            item.icon = saved.icon;
                            if (Object.keys(saved.layer).length) item.preset_styles[snapshot.preset] = saved.layer;
                            else delete item.preset_styles[snapshot.preset];
                        }
                    }
                    libraryKey = data.key || libraryKey;
                    designName = library[libraryKey].name;
                    loadedRevision = library[libraryKey].revision;
                    if (loading || draft.design_name !== designName) {
                        draft.design_name = designName;
                        changed(false);
                    }
                    status(loading ? '已載入自訂樣版，按「儲存設定」套用到網站。' : '已儲存自訂樣版「' + designName + '」。');
                }
            } finally {
                libraryBusy = false;
                updateSaveControl();
                render();
            }
        }
        const load = button('載入樣版', () => run('library_load'));
        const update = button('更新樣版', () => run('library_update'));
        const remove = button('刪除樣版', () => run('library_delete'));
        load.disabled = remove.disabled = !selected;
        update.disabled = !canUpdate();
        controls.append(field('自訂樣版名稱', name), line(button('另存新樣版', () => run('library_create')), update));
        if (Object.keys(library).length) controls.append(field('已存樣版', picker), line(load, remove));
        preset.append(controls);
    }

    function visibilityControls(parent) {
        const group = designGroup(parent, '不顯示規則');
        const visibility = draft.visibility;
        group.dataset.visibility = '';
        group.append(el('small', '排除頁面及其語系譯本；區塊規則持續生效，優先於進場時機。'));
        const scrollDirection = el('input');
        scrollDirection.type = 'checkbox';
        scrollDirection.checked = visibility.hide_on_scroll_up;
        scrollDirection.addEventListener('change', () => {
            visibility.hide_on_scroll_up = scrollDirection.checked;
            changed(false);
        });
        group.append(field('上捲收起、下捲顯示', scrollDirection),
            el('small', '依頁面捲動方向收放；進場資格與不顯示區塊仍優先，停止捲動後保持現況。'));
        visibility.excluded_pages.forEach((id, index) => {
            const row = el('fieldset', undefined, 'stc-entry-condition');
            row.dataset.excludedPageIndex = index;
            row.append(el('legend', '不顯示頁面 ' + (index + 1)));
            row.append(targetPicker('頁面', {type:'page', id}, config.primary, target => {
                visibility.excluded_pages[index] = target.id;
            }, '', {pageOnly:true, onEdit:() => changed(false)}));
            row.append(button('移除頁面 ' + (index + 1), () => {
                visibility.excluded_pages.splice(index, 1);
                changed(false);
                render();
                byId('stc-add-excluded-page').focus();
            }));
            group.append(row);
        });
        const add = button('新增不顯示頁面', () => {
            visibility.excluded_pages.push(0);
            changed(false);
            render();
            panel.querySelector('[data-excluded-page-index="' + (visibility.excluded_pages.length - 1) + '"] input').focus();
        });
        add.id = 'stc-add-excluded-page';
        add.disabled = visibility.excluded_pages.length >= config.visibilityPageLimit;
        const selectors = el('textarea');
        selectors.rows = 3;
        selectors.spellcheck = false;
        selectors.value = visibility.excluded_selectors.join('\n');
        selectors.placeholder = '.hero-banner\n#intro';
        selectors.addEventListener('input', () => {
            visibility.excluded_selectors = selectors.value.split(/\r?\n/).map(value => value.trim()).filter(Boolean);
            changed(false);
        });
        group.append(field('不顯示的區塊（每行一個 ID 或 class）', selectors),
            el('small', '最多 ' + config.visibilitySelectorLimit + ' 項，使用 #hero 或 .hero-banner 這類簡單名稱。請選整段區塊，不要使用零高度的結尾錨點。'),
            el('small', '進退途中改變目標會自然反轉同一動畫；完成後，下次切換才播放對應樣版動畫。後台可手動預覽。'),
            line(add));
    }

    function entryControls() {
        const group = section('entry', '進場時機（全站）');
        const entry = draft.entry;
        group.append(field('進場時機', select({direct:'直接顯示（預設）', immediate:'立即播放', rules:'依條件播放'}, entry.mode, value => {
            entry.mode = value;
            if (value === 'rules') {
                entry.operator ??= 'any';
                entry.conditions ??= [{type:'delay', seconds:1}];
            }
            changed(false);
            render();
            panel.querySelector('[data-section="entry"] select').focus();
        })));
        if (entry.mode !== 'direct') {
            group.append(field('播放頻率', select({page:'每頁一次', session:'同分頁瀏覽期間一次'}, entry.frequency, value => {
                entry.frequency = value;
                changed(false);
            })));
        }
        if (entry.mode === 'rules') {
            group.append(field('符合方式', select({any:'符合任一條件（OR）', all:'符合全部條件（AND）'}, entry.operator, value => {
                entry.operator = value;
                changed(false);
            })));
            const types = {load:'整頁載入完成', delay:'延遲顯示', scroll:'捲動至指定比例', section:'通過指定區塊'};
            entry.conditions.forEach((condition, index) => {
                const row = el('fieldset', undefined, 'stc-entry-condition');
                row.dataset.entryIndex = index;
                row.append(el('legend', '條件 ' + (index + 1)));
                row.append(field('條件類型', select(types, condition.type, value => {
                    condition.type = value;
                    if (value === 'delay') condition.seconds ??= 1;
                    if (value === 'scroll') condition.percent ??= 50;
                    if (value === 'section') condition.anchor ??= '';
                    changed(false);
                    render();
                    panel.querySelector('[data-entry-index="' + index + '"] select').focus();
                })));
                if (condition.type === 'delay' || condition.type === 'scroll') {
                    const delay = condition.type === 'delay';
                    const key = delay ? 'seconds' : 'percent';
                    const node = input(condition[key], value => {
                        condition[key] = value === '' ? null : Number(value);
                        changed(false);
                    }, 'number');
                    node.min = delay ? '0' : '1';
                    node.max = delay ? '60' : '100';
                    node.step = delay ? 'any' : '1';
                    row.append(field(delay ? '延遲秒數' : '捲動比例（%）', node));
                } else if (condition.type === 'section') {
                    const node = input(condition.anchor, value => { condition.anchor = value; changed(false); });
                    node.placeholder = 'hero';
                    row.append(field('區塊的 HTML 錨點', node));
                }
                const remove = button('移除條件 ' + (index + 1), () => {
                    entry.conditions.splice(index, 1);
                    changed(false);
                    render();
                    panel.querySelector('[data-entry-index="' + Math.min(index, entry.conditions.length - 1) + '"] select').focus();
                });
                remove.disabled = entry.conditions.length === 1;
                row.append(remove);
                group.append(row);
            });
            const add = button('新增條件', () => {
                entry.conditions.push({type:'scroll', percent:50});
                changed(false);
                render();
                panel.querySelector('[data-entry-index="' + (entry.conditions.length - 1) + '"] select').focus();
            });
            add.disabled = entry.conditions.length >= config.entryLimit;
            group.append(add, el('small', '各條件同時開始判斷，已達標後不會因回捲取消。最多 ' + config.entryLimit + ' 項；不可用條件略過。'));
        }
        visibilityControls(group);
        group.append(el('small', '按「儲存設定」套用至所有樣版與語系。動畫外觀可在自訂 CSS 編輯。'));
        group.querySelectorAll('input, select, textarea').forEach(siteSetting);
    }

    async function replayEntry(simulate, action = 'entry') {
        const doc = frame.contentDocument;
        const request = previewRequest;
        if (!doc || Number(doc.documentElement.dataset.previewRequest) !== request || !doc.querySelector('nav[data-stcta-entry]')) {
            status('請等候目前的工具列預覽載入。');
            return;
        }
        const policy = simulate ? (await call('validate', {draft})).draft.entry : {mode:'immediate', frequency:'page'};
        if (frame.contentDocument !== doc || request !== previewRequest) {
            status('預覽已更新，請重新播放。');
            return;
        }
        // The shared executor simulates conditions without consuming visitor playback.
        doc.dispatchEvent(new frame.contentWindow.CustomEvent('stcta-preview-entry', {detail:{policy, simulate, action}}));
    }
    byId('stc-entry-replay').addEventListener('click', () => replayEntry(false));
    byId('stc-exit-preview').addEventListener('click', () => replayEntry(false, 'exit'));

    function design() {
        panel.append(el('p', '藍色欄位：' + siteSettingHint, 'stc-design-legend'));
        const preset = section('preset', '樣版');
        preset.parentElement.classList.add('stc-preset');
        preset.append(field('樣版', select(config.presets, draft.preset, value => {
            draft.preset = value;
            delete draft.design_name;
            designName = libraryKey = '';
            loadedRevision = '';
            changed(false);
            render();
            panel.querySelector('.stc-preset select')?.focus();
        })));
        const buttonChoices = Object.fromEntries(draft.buttons.map(item => [item.id, item.label + ' · ' + item.id]));
        namedDesignControls(preset);
        const importer = el('div', undefined, 'stc-import');
        importer.id = 'stc-import';
        importer.hidden = true;
        const choose = el('input');
        choose.type = 'file';
        choose.accept = '.json,application/json';
        const paste = el('textarea');
        paste.rows = 4;
        choose.addEventListener('change', () => { if (choose.files.length) paste.value = ''; });
        paste.addEventListener('input', () => { choose.value = ''; });
        const legacyChoice = select({'':'選擇按鈕', ':none':'僅套用共用樣式', ...buttonChoices}, '', () => {});
        const mappingField = field('舊版特色配色對應按鈕', legacyChoice);
        let restoreBackup = false;
        function showImport(backup) {
            restoreBackup = backup;
            mappingField.hidden = true;
            legacyChoice.value = '';
            importer.hidden = false;
            paste.value = '';
            choose.value = '';
            importHint.textContent = backup ? '完整備份將取代所有草稿，包含發布、按鈕、圖示、語系及連結。' : '設計 JSON 套用外觀，保留本站位置、按鈕與語系設定。';
            choose.focus();
        }
        const importHint = el('p');
        importer.append(importHint, field('選取 JSON 檔案', choose), field('或貼上 JSON', paste), mappingField,
            line(button('套用到草稿', async () => {
                const source = choose.files[0] || paste.value.trim();
                if (!source) { status('請選擇 JSON 檔案或貼上內容。', true); return; }
                const name = /^side-tab-cta-design-custom-(.+)\.json$/iu.exec(source.name || '')?.[1] || '';
                await importSettings(async () => JSON.parse(typeof source === 'string' ? source : await source.text()),
                    {backup:restoreBackup, legacyChoice, name});
            }, true), button('取消', () => {
                importer.hidden = true;
                (restoreBackup ? restoreButton : importButton).focus();
            })));
        const importButton = button('Import JSON', () => showImport(false), true);
        const restoreButton = button('還原完整備份', () => showImport(true));
        preset.append(line(button('Export JSON', async () => {
            const data = await call('export_design', {draft, name:designName.trim()});
            download(data.filename, JSON.stringify(data.design, null, 2), 'application/json');
        }), importButton), line(button('Export Current Settings as Design.md', async () => {
            const result = await call('design', {draft, name:designName.trim(), measurements:designMeasurements()});
            download(result.filename, result.markdown, 'text/markdown;charset=utf-8');
        })), line(button('匯出完整備份', async () => {
            const data = await call('validate', {draft});
            download('side-tab-cta-backup.json', JSON.stringify(data.draft, null, 2), 'application/json');
        }), restoreButton), importer);
        entryControls();
        const typography = section('typography', '文字樣式');
        typographyControls(typography, draft.style, false, changed);
        const position = section('position', '位置');
        const individual = section('individual', '個別按鈕設計');
        const item = draft.buttons.find(row => row.id === designButtonId) || draft.buttons[0];
        if (item) {
            designButtonId = item.id;
            individual.append(field('選擇按鈕', select(buttonChoices, item.id, id => {
                designButtonId = id;
                render();
                panel.querySelector('[data-button-choice] select')?.focus();
            })));
            individual.lastChild.dataset.buttonChoice = '';
            const icons = designGroup(individual, '圖示（所有樣版）');
            mediaFields(icons, item);
            icons.querySelectorAll('input, select').forEach(siteSetting);
            individual.append(field('外觀套用範圍', select({preset:'目前樣版 · ' + config.presets[draft.preset], all:'所有樣版'}, designScope, value => {
                designScope = value;
                render();
                panel.querySelector('[data-style-scope] select')?.focus();
            })));
            individual.lastChild.dataset.styleScope = '';
            const current = designScope === 'preset';
            individual.append(el('small', current ? '此按鈕在目前樣版的覆寫。留白時沿用「所有樣版」及基礎按鈕樣式。' : '此按鈕在所有樣版共用的覆寫。各語系共用同一份外觀。'));
            const values = current ? item.preset_styles[draft.preset] ?? {} : item.style;
            const keys = current ? [...config.buttonKeys, ...Object.keys(config.presetFields[draft.preset])] : config.buttonKeys;
            const update = () => {
                if (current && Object.keys(values).length) item.preset_styles[draft.preset] = values;
                else if (current) delete item.preset_styles[draft.preset];
                changed();
            };
            typographyControls(designGroup(individual, '文字樣式'), values, true, update);
            const appearance = designGroup(individual, '其他外觀');
            for (const key of keys) if (!textKeys.has(key)) addStyleField(appearance, values, key, true, update);
        } else {
            individual.append(el('p', '請先在「按鈕設置」新增按鈕。'));
        }
        const colors = section('colors', '基礎按鈕樣式');
        colors.append(el('small','留白時沿用樣版顏色。'));
        const size = section('size', '尺寸');
        for (const key of Object.keys(config.fields)) {
            if (textKeys.has(key)) continue;
            let group = size;
            if (config.fields[key][1] === 'color') group = colors;
            else if (['offset', 'position'].includes(key)) group = position;
            addStyleField(group, draft.style, key, false);
        }
        const css = section('custom-css', '自訂 CSS');
        css.append(el('small','輸入完整 Side Tab 樣式表，可包含滑入、偽元素、@media 或 @keyframes stcta-*。'));
        const sheet = el('textarea');
        sheet.rows = 12;
        sheet.spellcheck = false;
        sheet.value = draft.custom_css;
        sheet.placeholder = '尚未加入自訂 CSS';
        sheet.addEventListener('input', () => { draft.custom_css = sheet.value; changed(); });
        css.append(field('額外樣式表', sheet));
    }

    function exampleCopyControls(container) {
        const examples = config.exampleCopy[lang];
        if (!examples || !draft.buttons.some(item => item.example_key)) return;

        const legacy = draft.buttons.filter(item => item.example_key === 'legacy');
        const choices = new Map();
        if (legacy.length) {
            const details = el('details');
            const fields = el('div', undefined, 'stc-fields');
            details.append(el('summary', '配對舊版出廠按鈕'), fields);
            fields.append(el('p', '請為舊版出廠按鈕選擇對應項目，自建按鈕可略過。選好後按「填入此語系預設文案」。', 'description'));
            const entries = {'':'略過'};
            for (const [key, [label]] of Object.entries(examples)) entries[key] = label;
            for (const item of legacy) {
                const picker = el('select');
                options(picker, entries, '');
                fields.append(field(item.label || item.id, picker));
                choices.set(item.id, picker);
            }
            container.append(details);
        }

        const fill = button('填入此語系預設文案', () => {
            let fieldsFilled = 0, paired = 0;
            for (const item of draft.buttons) {
                const selected = choices.get(item.id)?.value;
                if (selected) {
                    item.example_key = selected;
                    paired++;
                }
                const pair = examples[item.example_key];
                if (!pair) continue;
                const primary = lang === config.primary;
                const copy = primary ? item : (item.translations[lang] || {label:'', description:'', target:emptyTarget()});
                if (!copy.label.trim()) { copy.label = pair[0]; fieldsFilled++; }
                if (!copy.description.trim()) { copy.description = pair[1]; fieldsFilled++; }
                if (!primary) item.translations[lang] = copy;
            }
            if (!fieldsFilled && !paired) {
                status(legacy.length ? '沒有可填入的欄位。舊版按鈕可先展開配對設定。' : '此語系的範例文案已填妥。');
                return;
            }
            changed();
            render();
            byId('stc-fill-example-copy')?.focus({preventScroll:true});
            status('已填入 ' + fieldsFilled + ' 個欄位' + (paired ? '，已配對 ' + paired + ' 顆按鈕' : '') + '。請儲存設定。');
        });
        fill.id = 'stc-fill-example-copy';
        container.append(fill);
    }

    function buttonSettings() {
        const primary = lang === config.primary;
        const header = el('div', undefined, 'stc-language-header');
        header.append(el('h2','語系選擇'), el('span','主語系：' + config.languages[config.primary]));
        const language = el('div', undefined, 'stc-language-content');
        panel.append(header, languageGroup, language);
        if (primary) {
            language.append(el('p','已綁定的 WordPress 內容會自動查找其他語系的譯本。','description'));
        } else {
            language.append(targetPicker('此語系共用後備目的地', draft.fallbacks[lang], lang, target => {
                draft.fallbacks[lang] = target;
            }, '缺譯時隱藏'));
        }
        const list = el('div', undefined, 'stc-button-list');
        exampleCopyControls(language);
        language.append(el('h3', primary ? '全站按鈕清單' : '按鈕翻譯'), el('p', primary ? '新增、移除與排序套用所有語系。圖示在「設計面板」的「個別按鈕設計」設定。' : '名稱與展開文案留白時沿用主語系。', 'description'), list);

        function moveButton(item, to) {
            const from = draft.buttons.indexOf(item);
            if (from < 0 || to < 0 || to >= draft.buttons.length || from === to) return;
            draft.buttons.splice(from, 1);
            draft.buttons.splice(to, 0, item);
            changed();
            render();
            panel.querySelectorAll('.stc-disclosure')[to].focus({preventScroll:true});
        }

        draft.buttons.forEach((item, index) => {
            const copy = primary ? item : (item.translations[lang] || {label:'', description:'', target:emptyTarget()});
            function edit(key, value) {
                copy[key] = value;
                if (!primary) item.translations[lang] = copy;
                changed();
            }
            const name = input(copy.label, value => edit('label', value));
            name.setAttribute('aria-label', '按鈕名稱');
            name.placeholder = primary ? '按鈕名稱' : item.label;
            name.addEventListener('keydown', event => {
                if (event.key === 'Enter' && !event.isComposing) name.blur();
            });
            const nameField = el('label', undefined, 'stc-row-name');
            nameField.title = '編輯按鈕名稱';
            nameField.append(name);
            const group = el('div', undefined, 'stc-repeater-item');
            group.dataset.buttonId = item.id;
            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', '按鈕 ' + (index + 1));
            const area = el('div', undefined, 'stc-button-options');
            const key = 'btn-' + item.id;
            area.id = 'stc-' + key;
            area.hidden = !expanded.has(key);
            const grip = el('span', '⋮⋮', 'stc-drag-handle');
            grip.title = '拖曳排序';
            grip.setAttribute('aria-hidden', 'true');
            const toggle = el('button', undefined, 'stc-disclosure');
            toggle.type = 'button';
            toggle.setAttribute('aria-controls', area.id);
            toggle.setAttribute('aria-expanded', String(!area.hidden));
            toggle.setAttribute('aria-label', '按鈕 ' + (index + 1) + ' 詳細設定');
            toggle.title = '詳細設定';
            toggle.append(el('span', undefined, 'dashicons dashicons-arrow-right-alt2'));
            toggle.addEventListener('click', () => {
                area.hidden = !area.hidden;
                if (area.hidden) expanded.delete(key);
                else expanded.add(key);
                toggle.setAttribute('aria-expanded', String(!area.hidden));
            });
            const remove = button('×', () => {
                draft.buttons.splice(index, 1);
                expanded.delete(key);
                changed();
                render();
                const names = panel.querySelectorAll('.stc-repeater-row input[type="text"]');
                (names[index] || names[index - 1] || byId('stc-add-button')).focus();
            });
            remove.className = 'stc-remove';
            remove.title = '移除按鈕 ' + (index + 1);
            remove.setAttribute('aria-label', remove.title);
            const row = el('div', undefined, 'stc-repeater-row');
            row.addEventListener('click', event => {
                if (event.target === row) toggle.click();
            });
            if (primary) {
                toggle.title = '詳細設定（Alt 搭配上、下方向鍵可排序）';
                toggle.setAttribute('aria-keyshortcuts', 'Alt+ArrowUp Alt+ArrowDown');
                toggle.addEventListener('keydown', event => {
                    if (!event.altKey || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
                    event.preventDefault();
                    moveButton(item, index + (event.key === 'ArrowUp' ? -1 : 1));
                });
                row.append(grip);
            }
            row.append(toggle, nameField);
            if (primary) row.append(remove);
            group.append(row, area);
            list.append(group);
            const description = input(copy.description, value => edit('description', value));
            if (!primary) description.placeholder = item.description;
            area.append(field('展開文案', description));
            if (primary) {
                const tracking = input(item.tracking_name, value => {
                    if (value) item.tracking_name = value;
                    else delete item.tracking_name;
                    changed();
                });
                tracking.placeholder = '選填，留白即關閉點擊追蹤';
                area.append(field('GTM 追蹤名稱（各語系共用）', tracking));
            }
            area.append(targetPicker(primary ? '主語系目的地' : '此語系目的地', copy.target, lang, value => {
                copy.target = value;
                if (!primary) item.translations[lang] = copy;
            },
                primary ? '未設定' : '自動使用譯本'));
        });
        if (!primary) return;
        jQuery(list).sortable({
            axis: 'y', handle: '.stc-drag-handle', items: '> .stc-repeater-item',
            placeholder: 'stc-sort-placeholder', forcePlaceholderSize: true, tolerance: 'pointer',
            update(event, ui) {
                const item = draft.buttons.find(button => button.id === ui.item[0].dataset.buttonId);
                const to = ui.item.index();
                // Let Sortable finish releasing its helper before replacing the list.
                queueMicrotask(() => { if (list.isConnected) moveButton(item, to); });
            }
        });
        const add = button('+ 新增按鈕', () => {
            let id;
            do {
                const [value] = crypto.getRandomValues(new Uint32Array(1));
                id = 'b' + value.toString(16).padStart(8, '0');
            } while (draft.buttons.some(item => item.id === id));
            draft.buttons.push({id, label:'新按鈕', description:'', icon:{type:'builtin',name:'contact',url:''},
                style:{}, preset_styles:{}, target:emptyTarget(), translations:{}});
            expanded.add('btn-' + id);
            changed();
            render();
            const names = panel.querySelectorAll('.stc-repeater-row input[type="text"]');
            names[names.length - 1].select();
            names[names.length - 1].focus();
        });
        add.id = 'stc-add-button';
        language.append(add);
    }
    function renderReport() {
        const report = byId('stc-report');
        if (!report) return;
        byId('stc-playground-message').textContent = draft.buttons.length ? '點選右側按鈕，可查看連結目的地。' : '請到「按鈕設置」新增第一個按鈕。';
        report.replaceChildren();
        for (const row of rows) {
            const result = el('p', undefined, 'stc-result');
            result.append(el('strong',row.label), el('span',' · ' + reasons[row.reason]), el('code',row.url || '前台隱藏'));
            report.append(result);
        }
        if (!rows.length) report.append(el('p', draft.buttons.length ? '等待有效的預覽設定。' : '尚無按鈕。'));
    }
    function render() {
        for (const box of panel.querySelectorAll('details[data-section]')) {
            if (box.open) expanded.add(box.dataset.section);
            else expanded.delete(box.dataset.section);
        }
        const languageFocus = languageGroup.contains(document.activeElement) ? document.activeElement : null;
        const list = panel.querySelector('.stc-button-list');
        if (list && jQuery(list).sortable('instance')) jQuery(list).sortable('destroy');
        panel.replaceChildren();
        byId('stc-workspace').dataset.view = tab;
        languageGroup.setAttribute('aria-label', tab === 'buttons' ? '語系選擇' : '預覽語系');
        languageGroup.querySelectorAll('[data-lang]').forEach(node => {
            node.setAttribute('aria-pressed', String(node.dataset.lang === lang));
        });
        if (tab !== 'buttons' && languageGroup.parentElement !== toolbarLanguages) {
            toolbarLanguages.append(languageGroup);
        }
        byId('stc-enabled').checked = draft.enabled;
        document.querySelectorAll('[data-tab]').forEach(node => {
            node.classList.toggle('nav-tab-active',node.dataset.tab === tab);
            node.setAttribute('aria-current',node.dataset.tab === tab ? 'page' : 'false');
        });
        if (tab === 'design') design();
        else if (tab === 'buttons') buttonSettings();
        else {
            const simulation = section('entry-simulation', '進場預覽');
            simulation.append(button('模擬進場觸發', () => replayEntry(true)),
                el('small', '依任一／全部條件模擬；延遲實際計時，載入、捲動與區塊以點擊代表達標。'));
            const report = section('destinations','目的地解析');
            report.id = 'stc-report';
            renderReport();
        }
        if (languageFocus && document.activeElement !== languageFocus) languageFocus.focus({preventScroll:true});
    }
    function buttonSnapshot(state) {
        return JSON.stringify({buttons:state.buttons, fallbacks:state.fallbacks});
    }
    function switchTab(next) {
        tab = next;
        if (tab === 'buttons') {
            buttonsBaseline = buttonSnapshot(draft);
            dirtyOnEntry = dirty;
        }
        reloadPreview();
        render();
        showPreviewDevice();
    }
    const leave = byId('stc-leave-buttons');
    let pendingTab = '';
    document.querySelectorAll('[data-tab]').forEach(node => node.addEventListener('click', () => {
        if (tab === node.dataset.tab) return;
        if (byId('stc-save').disabled) {
            status('請等候目前的儲存、匯入或上傳完成。');
            return;
        }
        if (tab === 'buttons' && (buttonsBaseline !== buttonSnapshot(draft) || unconfirmed !== null)) {
            pendingTab = node.dataset.tab;
            byId('stc-leave-discard').disabled = unconfirmed !== null;
            byId('stc-leave-info').textContent = unconfirmed !== null
                ? '上次儲存的結果尚待確認，請重試儲存。'
                : '儲存會套用整份草稿。放棄只會回復本頁的按鈕與語系編輯。';
            leave.showModal();
        } else {
            if (tab === 'buttons') {
                dirty = dirtyOnEntry;
                status(dirty ? '有尚未儲存的變更。' : '');
            }
            switchTab(node.dataset.tab);
        }
    }));
    byId('stc-leave-stay').addEventListener('click', () => leave.close());
    byId('stc-leave-discard').addEventListener('click', () => {
        Object.assign(draft, JSON.parse(buttonsBaseline));
        dirty = dirtyOnEntry;
        edits++;
        status(dirty ? '其他分頁仍有未儲存的變更。' : '已放棄本頁變更。');
        leave.close();
        switchTab(pendingTab);
    });
    byId('stc-leave-save').addEventListener('click', async () => {
        const next = pendingTab;
        leave.close();
        if (await saveSettings()) switchTab(next);
    });
    languageGroup.querySelectorAll('[data-lang]').forEach(node => node.addEventListener('click', () => {
        if (lang !== node.dataset.lang) setLang(node.dataset.lang);
    }));
    const deviceGroup = document.querySelector('.stc-device-group');
    const stage = byId('stc-stage');
    const viewDevices = {design:'desktop', playground:'desktop'};
    const designWidths = {desktop:1280, tablet:820, mobile:375};

    function showPreviewDevice() {
        if (tab === 'buttons') return;
        const device = viewDevices[tab];
        const slot = byId(tab === 'design' ? 'stc-live-device-slot' : 'stc-playground-device-slot');
        if (deviceGroup.parentElement !== slot) slot.append(deviceGroup);
        stage.dataset.device = device;
        for (const control of deviceGroup.querySelectorAll('button')) {
            const selected = control.dataset.device === device;
            control.setAttribute('aria-pressed', String(selected));
            if (selected) byId('stc-device-size').textContent = control.title;
        }
        if (tab === 'design') {
            const width = designWidths[device];
            stage.style.setProperty('--stc-device-width', width + 'px');
            byId('stc-live-width').textContent = width + ' px · 100%';
        }
    }
    deviceGroup.addEventListener('click', event => {
        const control = event.target.closest('button[data-device]');
        if (!control || tab === 'buttons') return;
        viewDevices[tab] = control.dataset.device;
        showPreviewDevice();
    });
    showPreviewDevice();
    byId('stc-enabled').addEventListener('change', event => { draft.enabled = event.target.checked; changed(); });
    async function saveSettings() {
        if (byId('stc-save').disabled) return;
        saving = true;
        updateSaveControl();
        const atSubmit = edits;
        const submission = {...draft};
        if (designName.trim()) submission.design_name = designName.trim();
        else delete submission.design_name;
        const snapshot = JSON.stringify(submission);
        try {
            if (unconfirmed !== null && unconfirmed !== snapshot) {
                try {
                    const check = await call('check_saved', {draft:JSON.parse(unconfirmed)});
                    if (check.revision) {
                        revision = check.revision;
                        if (tab === 'buttons') {
                            buttonsBaseline = buttonSnapshot(check.draft);
                            dirtyOnEntry = false;
                        }
                    }
                } catch (error) {
                    // A previously invalid snapshot could never have been committed.
                    if (error.httpStatus !== 400) throw error;
                }
            }
            unconfirmed = snapshot;
            const result = await call('save', {draft:JSON.parse(snapshot), revision});
            revision = result.revision;
            unconfirmed = null;
            dirty = edits !== atSubmit;
            if (!dirty && JSON.stringify(result.draft) !== JSON.stringify(draft)) {
                draft = result.draft;
                render();
                schedulePreview();
            }
            if (tab === 'buttons') {
                buttonsBaseline = buttonSnapshot(result.draft);
                dirtyOnEntry = false;
            }
            status(dirty ? '已儲存先前的版本。目前仍有未儲存的變更。' : '設定已儲存。');
            return !dirty;
        } catch (error) {
            if ([400, 403, 409].includes(error.httpStatus)) unconfirmed = null;
            status(error instanceof TypeError ? '連線中斷，尚未確認存檔結果。草稿仍保留，可再次儲存。' : error.message, true);
        } finally {
            saving = false;
            updateSaveControl();
        }
    }
    byId('stc-save').addEventListener('click', saveSettings);
    window.addEventListener('beforeunload', event => {
        if (dirty || byId('stc-save').disabled) { event.preventDefault(); event.returnValue = ''; }
    });
    render();
    reloadPreview();
})();

