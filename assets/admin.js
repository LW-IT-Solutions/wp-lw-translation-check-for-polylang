/* LW Translation Check for Polylang: admin-only presentation. All values are inserted as text. */
(function () {
    'use strict';
    const start = document.getElementById('mlpc-start');
    if (!start || typeof MLPC === 'undefined') return;
    const startLabel = start.querySelector('.mlpc-start-label');
    const next = document.getElementById('mlpc-next');
    const type = document.getElementById('mlpc-type');
    const status = document.getElementById('mlpc-status');
    const summary = document.getElementById('mlpc-summary');
    const spinner = document.getElementById('mlpc-spinner');
    const table = document.getElementById('mlpc-table');
    const body = document.getElementById('mlpc-results');
    const placeholder = body.querySelector('.mlpc-placeholder');
    const codes = MLPC.text.codes || {};
    const order = ['missing', 'status', 'nolang', 'wronglang', 'limit'];
    const allButton = document.getElementById('mlpc-all');
    const stopButton = document.getElementById('mlpc-stop');
    const progress = document.getElementById('mlpc-progress');
    const progressBar = document.getElementById('mlpc-progress-bar');
    const progressFill = document.getElementById('mlpc-progress-fill');
    const progressText = document.getElementById('mlpc-progress-text');
    const langsBox = document.getElementById('mlpc-langs');
    const langsList = document.getElementById('mlpc-langs-list');
    const filterBox = document.getElementById('mlpc-filter');
    const search = document.getElementById('mlpc-search');
    const shown = document.getElementById('mlpc-shown');
    const csvButton = document.getElementById('mlpc-csv');
    const still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const origins = Array.isArray(MLPC.origins) ? MLPC.origins : [];
    const locale = document.documentElement.lang || undefined;
    const TIMEOUT = 60000;
    // batch = last batch read without error; the list always holds batch 1 to batch.
    let batch = 0, busy = false, totals = {}, totalItems = 0, totalLinks = 0;
    let total = 0, langs = {}, entries = [], kind = '', running = false, stopAsked = false, label = '';

    async function post(data) {
        const controller = window.AbortController ? new AbortController() : null;
        const timer = controller ? setTimeout(() => controller.abort(), TIMEOUT) : 0;
        let response;
        try {
            response = await fetch(MLPC.url, {
                method: 'POST', credentials: 'same-origin', signal: controller ? controller.signal : undefined,
                // pll_ajax_backend: without it Polylang treats admin-ajax.php as a front-end request and rewrites slug queries.
                body: new URLSearchParams(Object.assign({nonce: MLPC.nonce, pll_ajax_backend: '1'}, data))
            });
        } catch (error) {
            throw new Error(error && error.name === 'AbortError' ? MLPC.text.timeout : MLPC.text.error);
        } finally {
            clearTimeout(timer);
        }
        const json = await response.json().catch(() => null);
        // admin-ajax.php answers an expired nonce with "-1" and status 403.
        if (!json || typeof json !== 'object') throw new Error(response.status === 403 ? MLPC.text.expired : MLPC.text.error);
        if (!response.ok || !json.success) throw new Error((json.data && json.data.message) || MLPC.text.error);
        return json.data;
    }

    function el(tag, text, className) {
        const node = document.createElement(tag);
        if (text !== undefined && text !== null) node.textContent = text;
        if (className) node.className = className;
        return node;
    }

    function icon(name) {
        const span = el('span', undefined, 'dashicons ' + name);
        span.setAttribute('aria-hidden', 'true');
        return span;
    }

    /* Admin links: this origin only. Site links: this origin or a language domain of the site. */
    function safeUrl(href, site) {
        if (!href) return null;
        let url;
        try { url = new URL(href, location.href); } catch (_) { return null; }
        if (!['http:', 'https:'].includes(url.protocol)) return null;
        if (url.origin !== location.origin && !(site && origins.includes(url.origin.toLowerCase()))) return null;
        return url.href;
    }

    function num(value) {
        const n = Number(value) || 0;
        try { return n.toLocaleString(locale); } catch (_) { return String(n); }
    }

    function fmt(text) {
        const args = Array.prototype.slice.call(arguments, 1);
        let next = 0;
        return String(text || '').replace(/%(?:(\d)\$)?([sd])/g, (_, n, t) => {
            const value = args[n ? n - 1 : next++];
            return t === 'd' ? num(value) : String(value);
        });
    }

    function actionLink(href, text, labelText, className, site) {
        const url = safeUrl(href, site);
        if (!url) return null;
        const a = el('a', text, className);
        a.href = url;
        if (labelText) a.setAttribute('aria-label', labelText);
        return a;
    }

    /* Address without the own origin, shortened in the middle; the full address goes into the title. */
    function shortUrl(href) {
        let text = href || '';
        try {
            const url = new URL(href, location.href);
            if (url.origin === location.origin) text = url.pathname + url.search + url.hash;
        } catch (_) { /* keep as written */ }
        return text.length > 52 ? text.slice(0, 26) + '…' + text.slice(-22) : text;
    }

    function address(href) {
        const code = el('code', shortUrl(href), 'mlpc-url');
        code.title = href;
        return code;
    }

    /* Clipboard API on https; on plain http a hidden text field and the copy command of the browser. */
    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
        return new Promise((resolve, reject) => {
            const area = el('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.className = 'mlpc-copy-area';
            document.body.append(area);
            area.select();
            let ok = false;
            try { ok = document.execCommand('copy'); } catch (_) { ok = false; }
            area.remove();
            if (ok) resolve(); else reject(new Error('copy'));
        });
    }

    function copyButton(text) {
        const button = el('button', undefined, 'button-link mlpc-copy');
        button.type = 'button';
        const labelNode = el('span', MLPC.text.copyUrl);
        button.append(icon('dashicons-clipboard'), labelNode);
        button.addEventListener('click', () => {
            copyText(text).then(() => {
                labelNode.textContent = MLPC.text.copied;
                button.classList.add('is-done');
                setTimeout(() => { labelNode.textContent = MLPC.text.copyUrl; button.classList.remove('is-done'); }, 2000);
            }, () => {});
        });
        return button;
    }

    function langName(slug) {
        return slug && langs[slug] ? langs[slug].name : (slug || '');
    }

    /* Before and after of a link to the wrong language: the address in the content and the translation to use. */
    function swap(row) {
        const box = el('div', undefined, 'mlpc-swap');
        const from = el('div', undefined, 'mlpc-swap-side is-from');
        from.append(el('span', MLPC.text.now, 'mlpc-swap-kicker'));
        const fromLine = el('div', undefined, 'mlpc-swap-line');
        fromLine.append(langBadge(row.link_lang || '', langName(row.link_lang)), address(row.link_url || ''));
        from.append(fromLine);
        if (row.link_text) {
            const text = el('div', undefined, 'mlpc-swap-text');
            text.append(el('span', MLPC.text.linkText + ': ', 'mlpc-muted'));
            row.linkTextNode = el('q', row.link_text);
            text.append(row.linkTextNode);
            from.append(text);
        }
        const arrow = icon('dashicons-arrow-right-alt');
        arrow.classList.add('mlpc-swap-arrow');
        const to = el('div', undefined, 'mlpc-swap-side is-to');
        to.append(el('span', MLPC.text.better, 'mlpc-swap-kicker'));
        const fix = safeUrl(row.fix_url, true);
        const toLine = el('div', undefined, 'mlpc-swap-line');
        toLine.append(langBadge(row.fix_lang || row.lang_slug || '', row.lang));
        if (fix) {
            const a = el('a', undefined, 'mlpc-fix');
            a.href = fix;
            a.append(document.createTextNode(MLPC.text.open + ': ' + (row.fix_title || fix)));
            toLine.append(a);
        }
        to.append(toLine);
        if (fix) {
            const addr = el('div', undefined, 'mlpc-swap-addr');
            addr.append(address(fix), copyButton(fix));
            to.append(addr);
        }
        box.append(from, arrow, to);
        return box;
    }

    function percent(part, sum) {
        if (!sum) return '–';
        try { return new Intl.NumberFormat(locale, {style: 'percent', maximumFractionDigits: 0}).format(part / sum); } catch (_) { return Math.round(part / sum * 100) + ' %'; }
    }

    /* Bars per language: published, not yet published and missing, over all groups inspected so far. */
    function renderLangs() {
        const slugs = Object.keys(langs);
        langsBox.hidden = !slugs.length || !slugs.some(k => langs[k].published + langs[k].pending + langs[k].missing);
        langsList.replaceChildren();
        slugs.forEach(slug => {
            const l = langs[slug];
            const sum = l.published + l.pending + l.missing;
            const li = el('li', undefined, 'mlpc-lang-row');
            const head = el('div', undefined, 'mlpc-lang-head');
            head.append(langBadge(slug, l.name), el('span', percent(l.published, sum), 'mlpc-lang-share'));
            const bar = el('div', undefined, 'mlpc-lang-bar');
            bar.setAttribute('role', 'img');
            bar.setAttribute('aria-label', fmt(MLPC.text.langLine, l.name, l.published, l.pending, l.missing));
            [['published', 'is-pub'], ['pending', 'is-pending'], ['missing', 'is-missing']].forEach(([key, cls]) => {
                if (!l[key]) return;
                const part = el('span', undefined, 'mlpc-lang-part ' + cls);
                part.style.flexGrow = String(l[key]);
                part.title = (key === 'published' ? MLPC.text.published : key === 'pending' ? MLPC.text.notPub : MLPC.text.missing) + ': ' + num(l[key]);
                bar.append(part);
            });
            const legend = el('div', undefined, 'mlpc-lang-legend');
            legend.setAttribute('aria-hidden', 'true');
            legend.append(
                el('span', MLPC.text.published + ' ' + num(l.published), 'is-pub'),
                el('span', MLPC.text.notPub + ' ' + num(l.pending), 'is-pending'),
                el('span', MLPC.text.missing + ' ' + num(l.missing), 'is-missing')
            );
            li.append(head, bar, legend);
            langsList.append(li);
        });
    }

    /* Kind filter (the counters above the list) and search with marked hits. */
    function markText(node, text, query) {
        node.replaceChildren();
        const low = text.toLowerCase();
        let i = 0, at;
        while (query && (at = low.indexOf(query, i)) !== -1) {
            node.append(text.slice(i, at), el('mark', text.slice(at, at + query.length), 'mlpc-hit'));
            i = at + query.length;
        }
        node.append(text.slice(i));
    }

    function haystack(row) {
        return [row.title, row.message, row.lang, row.lang_slug, row.fix_title, row.link_url, row.link_text].filter(Boolean).join(' ').toLowerCase();
    }

    function visible() {
        return entries.filter(entry => !entry.tr.hidden);
    }

    function applyFilter() {
        const query = search.value.trim().toLowerCase();
        let count = 0;
        entries.forEach(entry => {
            const show = (!kind || entry.row.code === kind) && (!query || haystack(entry.row).indexOf(query) !== -1);
            entry.tr.hidden = !show;
            if (show) count++;
            markText(entry.title, entry.row.title, show ? query : '');
            markText(entry.message, entry.row.message, show ? query : '');
            if (entry.row.linkTextNode) markText(entry.row.linkTextNode, entry.row.link_text, show ? query : '');
        });
        summary.querySelectorAll('[data-kind]').forEach(b => b.setAttribute('aria-pressed', b.dataset.kind === kind ? 'true' : 'false'));
        shown.textContent = !entries.length ? '' : (count ? (count < entries.length ? fmt(MLPC.text.shown, count, entries.length) : '') : MLPC.text.noMatch);
        csvButton.disabled = !count;
    }

    function badge(code) {
        const info = codes[code] || {label: code, icon: 'dashicons-flag'};
        const span = el('span', undefined, 'mlpc-badge mlpc-code-' + code);
        span.append(icon(info.icon), document.createTextNode(info.label));
        return span;
    }

    function langBadge(slug, name) {
        const span = el('span', undefined, 'mlpc-lang' + (slug ? '' : ' is-none'));
        const code = el('abbr', slug ? slug.toUpperCase() : '?', 'mlpc-lang-code');
        code.title = name || MLPC.text.noLang;
        span.append(code, el('span', name || MLPC.text.noLang, 'mlpc-lang-name'));
        return span;
    }

    /* One mark per site language: filled = published, outlined = not published yet, dashed = missing. */
    function coverage(list) {
        const wrap = el('div', undefined, 'mlpc-coverage');
        wrap.append(el('span', MLPC.text.groupOf + ':', 'mlpc-coverage-label'));
        const items = el('ul', undefined, 'mlpc-coverage-list');
        list.forEach(item => {
            const li = el('li', undefined, 'mlpc-cov mlpc-cov-' + item.state);
            li.dataset.slug = item.slug;
            const code = el('span', item.slug.toUpperCase(), 'mlpc-cov-code');
            code.setAttribute('aria-hidden', 'true');
            li.append(code, el('span', item.name + ': ' + item.label, 'screen-reader-text'));
            li.title = item.name + ': ' + item.label;
            items.append(li);
        });
        wrap.append(items);
        return wrap;
    }

    /* Polylang's own "add translation" screen for each missing language. */
    function createLinks(row) {
        if (!row.create || !row.create.length) return null;
        const wrap = el('div', undefined, 'mlpc-create');
        row.create.forEach(item => {
            const a = actionLink(item.url, undefined, null, 'button button-small mlpc-create-link');
            if (!a) return;
            a.dataset.slug = item.slug;
            a.append(icon('dashicons-plus-alt2'), document.createTextNode(fmt(MLPC.text.createIn, item.name)));
            wrap.append(a);
        });
        return wrap.childElementCount ? wrap : null;
    }

    function strength(match) {
        if (match >= 5) return 'strong';
        if (match >= 3) return 'likely';
        return 'possible';
    }

    /* Confirmation in a modal dialog of the page, with both items. The native dialog keeps the focus inside, closes
       on Escape and returns the focus to the button that opened it; Enter activates the focused button. */
    function confirmDialog(items, opener, onConfirm) {
        const dialog = el('dialog', undefined, 'mlpc-dialog');
        const heading = el('h2', MLPC.text.title);
        heading.id = 'mlpc-dialog-title';
        const message = el('p', MLPC.text.confirm);
        message.id = 'mlpc-dialog-text';
        dialog.setAttribute('aria-modal', 'true');
        dialog.setAttribute('aria-labelledby', heading.id);
        dialog.setAttribute('aria-describedby', message.id);
        const close = el('button', undefined, 'mlpc-dialog-close');
        close.type = 'button';
        close.setAttribute('aria-label', MLPC.text.close);
        close.append(icon('dashicons-no-alt'));
        const pair = el('div', undefined, 'mlpc-dialog-pair');
        items.forEach((item, i) => {
            const card = el('div', undefined, 'mlpc-dialog-item');
            card.append(langBadge(item.slug, item.lang), el('strong', item.title));
            pair.append(card);
            if (i === 0) {
                const join = icon('dashicons-leftright');
                join.classList.add('mlpc-dialog-join');
                pair.append(join);
            }
        });
        const actions = el('p', undefined, 'mlpc-dialog-actions');
        const cancel = el('button', MLPC.text.cancel, 'button');
        cancel.type = 'button';
        const ok = el('button', MLPC.text.link, 'button button-primary');
        ok.type = 'button';
        actions.append(cancel, ok);
        dialog.append(close, heading, message, pair, actions);
        const focusable = [close, cancel, ok];
        close.addEventListener('click', () => dialog.close('cancel'));
        cancel.addEventListener('click', () => dialog.close('cancel'));
        ok.addEventListener('click', () => dialog.close('ok'));
        // A click on the backdrop (outside the dialog box) cancels.
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const r = dialog.getBoundingClientRect();
            if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close('cancel');
        });
        // Tab and Shift+Tab stay on the buttons of the dialog.
        dialog.addEventListener('keydown', event => {
            if (event.key !== 'Tab') return;
            const first = focusable[0], last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        });
        dialog.addEventListener('close', () => {
            dialog.remove();
            if (dialog.returnValue === 'ok') onConfirm();
            else if (opener && opener.isConnected) opener.focus();
        });
        document.body.append(dialog);
        dialog.showModal();
        ok.focus();
    }

    /* After a link, the other suggestions and the "create" button for the same language are settled. */
    function settleLanguage(finding, slug) {
        finding.querySelectorAll('.mlpc-candidate').forEach(card => {
            if (card.dataset.slug !== slug || card.classList.contains('is-linked')) return;
            const button = card.querySelector('.mlpc-link-button');
            if (button) button.disabled = true;
            card.classList.add('is-settled');
        });
        finding.querySelectorAll('.mlpc-create-link').forEach(a => { if (a.dataset.slug === slug) a.remove(); });
        finding.querySelectorAll('.mlpc-cov').forEach(li => {
            if (li.dataset.slug === slug) li.className = 'mlpc-cov mlpc-cov-linked';
        });
    }

    function candidateBlock(row, candidate, finding) {
        const level = strength(candidate.match || 0);
        const box = el('div', undefined, 'mlpc-candidate is-' + level);
        box.dataset.slug = candidate.lang_slug || '';
        const head = el('div', undefined, 'mlpc-candidate-head');
        head.append(el('span', MLPC.text.suggest, 'mlpc-candidate-kicker'), el('span', MLPC.text.match[level], 'mlpc-match mlpc-match-' + level));
        // Score as six segments: date 1 or 2 points, same featured image 3, same number 1.
        const meter = el('span', undefined, 'mlpc-meter is-' + level);
        meter.setAttribute('role', 'img');
        meter.setAttribute('aria-label', fmt(MLPC.text.points, candidate.match || 0));
        meter.title = fmt(MLPC.text.points, candidate.match || 0);
        let seg = 0;
        (candidate.points || [candidate.match || 0]).forEach((p, i) => {
            for (let k = 0; k < p && seg < 6; k++, seg++) {
                const s = el('span', undefined, 'mlpc-meter-seg is-on is-reason-' + i);
                s.style.animationDelay = (seg * 70) + 'ms';
                meter.append(s);
            }
        });
        for (; seg < 6; seg++) meter.append(el('span', undefined, 'mlpc-meter-seg'));
        head.append(meter);
        const line = el('div', undefined, 'mlpc-candidate-title');
        line.append(langBadge(candidate.lang_slug || '', candidate.lang), el('strong', candidate.title), el('span', candidate.status, 'mlpc-muted'));
        const reasons = el('ul', undefined, 'mlpc-reasons');
        candidate.reasons.forEach((reason, i) => {
            const li = el('li', undefined, 'is-reason-' + i);
            li.append(icon('dashicons-yes'), document.createTextNode(reason));
            if (candidate.points && candidate.points[i]) li.append(el('span', '+' + candidate.points[i], 'mlpc-points'));
            reasons.append(li);
        });
        box.append(head, line, reasons);
        const actions = el('div', undefined, 'mlpc-candidate-actions');
        const button = el('button', undefined, 'button button-small mlpc-link-button');
        const buttonText = el('span', MLPC.text.link);
        button.append(icon('dashicons-admin-links'), buttonText);
        button.type = 'button';
        button.setAttribute('aria-label', fmt(MLPC.text.linkTitle, candidate.title));
        button.addEventListener('click', () => confirmDialog([
            {title: row.title, lang: row.lang, slug: row.lang_slug},
            {title: candidate.title, lang: candidate.lang, slug: candidate.lang_slug || ''}
        ], button, async () => {
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            buttonText.textContent = MLPC.text.linking;
            actions.querySelectorAll('.mlpc-error').forEach(e => e.remove());
            try {
                const data = await post({action: 'mlpc_link', source: String(candidate.source), candidate: String(candidate.id)});
                const done = el('div', undefined, 'mlpc-done');
                done.setAttribute('role', 'status');
                done.append(icon('dashicons-yes-alt'), document.createTextNode(data.message));
                box.replaceChildren(done);
                box.className = 'mlpc-candidate is-linked';
                // The linked item can bring more languages of its own group along.
                [box.dataset.slug].concat(data.languages || []).forEach(slug => settleLanguage(finding, slug));
                done.tabIndex = -1;
                done.focus();
            } catch (error) {
                button.disabled = false;
                button.removeAttribute('aria-busy');
                buttonText.textContent = MLPC.text.link;
                const fail = el('div', undefined, 'mlpc-error');
                fail.setAttribute('role', 'alert');
                fail.append(icon('dashicons-warning'), document.createTextNode(error.message));
                actions.append(fail);
                button.focus();
            }
        }));
        actions.append(button);
        const edit = actionLink(candidate.edit, MLPC.text.edit, fmt(MLPC.text.editTitle, candidate.title), 'mlpc-edit');
        if (edit) actions.append(edit);
        box.append(actions);
        return box;
    }

    function cell(labelText, className) {
        const td = el('td', undefined, className);
        td.setAttribute('data-label', labelText);
        return td;
    }

    function render(rows) {
        rows.forEach(row => {
            const tr = document.createElement('tr');
            tr.className = 'mlpc-row mlpc-row-' + row.code;
            const content = cell(MLPC.text.labels.content, 'mlpc-cell-content');
            const titleNode = el('strong', row.title, 'mlpc-item-title');
            content.append(titleNode);
            const meta = el('div', undefined, 'mlpc-item-meta');
            meta.append(el('span', row.status, 'mlpc-state mlpc-state-' + (row.post_status || 'other')));
            const edit = actionLink(row.edit, MLPC.text.edit, fmt(MLPC.text.editTitle, row.title), 'mlpc-edit');
            if (edit) meta.append(edit);
            const view = actionLink(row.view, MLPC.text.view, fmt(MLPC.text.viewTitle, row.title), 'mlpc-view', true);
            if (view) meta.append(view);
            content.append(meta);
            const lang = cell(MLPC.text.labels.lang, 'mlpc-cell-lang');
            lang.append(langBadge(row.lang_slug, row.lang_slug ? row.lang : ''));
            const finding = cell(MLPC.text.labels.finding, 'mlpc-cell-finding');
            const messageNode = el('div', row.message, 'mlpc-message');
            finding.append(badge(row.code), messageNode);
            if (row.code === 'wronglang' && row.fix_url) finding.append(swap(row));
            if (row.coverage && row.coverage.length) finding.append(coverage(row.coverage));
            if (row.code === 'missing') {
                const create = createLinks(row);
                if (create) finding.append(create);
                if (row.candidates.length) row.candidates.forEach(c => finding.append(candidateBlock(row, c, finding)));
                else finding.append(el('div', MLPC.text.none, 'mlpc-none'));
            }
            tr.append(content, lang, finding);
            if (!still) tr.classList.add('is-new');
            body.append(tr);
            entries.push({row, tr, title: titleNode, message: messageNode});
        });
    }

    function notice(noticeKind, children) {
        const box = el('div', undefined, 'notice inline notice-' + noticeKind + ' mlpc-notice');
        const p = el('p');
        p.append(...children);
        box.append(p);
        return box;
    }

    function chips(counts, labelText) {
        const wrap = el('div', undefined, 'mlpc-chips');
        wrap.append(el('span', labelText, 'mlpc-chips-label'));
        let any = false;
        order.forEach(code => {
            if (!counts[code]) return;
            any = true;
            const button = el('button', undefined, 'mlpc-chip-button');
            button.type = 'button';
            button.dataset.kind = code;
            button.setAttribute('aria-pressed', kind === code ? 'true' : 'false');
            button.setAttribute('aria-controls', 'mlpc-table');
            const chip = badge(code);
            chip.append(el('span', num(counts[code]), 'mlpc-chip-count'));
            button.append(chip);
            button.addEventListener('click', () => {
                kind = kind === code ? '' : code;
                applyFilter();
                summary.replaceChildren(chips(totals, label));
                const again = summary.querySelector('[data-kind="' + code + '"]');
                if (again) again.focus();
            });
            wrap.append(button);
        });
        if (any && kind) {
            const reset = el('button', MLPC.text.filterAll, 'button-link mlpc-chip-reset');
            reset.type = 'button';
            reset.addEventListener('click', () => { kind = ''; applyFilter(); summary.replaceChildren(chips(totals, label)); });
            wrap.append(reset);
        }
        if (!any) {
            const ok = el('span', undefined, 'mlpc-badge mlpc-code-ok');
            ok.append(icon('dashicons-yes-alt'), document.createTextNode(num(0)));
            wrap.append(ok);
        }
        return wrap;
    }

    function setBusy(on) {
        busy = on;
        start.disabled = on || running;
        type.disabled = on || running;
        allButton.disabled = on || running;
        if (on) next.disabled = true;
        spinner.classList.toggle('is-active', on);
        table.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function updateProgress() {
        if (!total) return;
        const share = Math.min(1, totalItems / total);
        progress.hidden = false;
        progressFill.style.width = (share * 100).toFixed(1) + '%';
        progressBar.setAttribute('aria-valuenow', String(Math.round(share * 100)));
        progressText.textContent = fmt(MLPC.text.progress, Math.min(totalItems, total), total);
        progressBar.setAttribute('aria-valuetext', progressText.textContent);
    }

    function findingsCount() {
        return Object.keys(totals).reduce((sum, k) => sum + totals[k], 0);
    }

    /* Result line once every item of the type is in the list. */
    function finalNotice() {
        if (!totalItems) return notice('info', [icon('dashicons-info-outline'), el('strong', MLPC.text.noItems)]);
        const findings = findingsCount();
        // Groups without a published version are no findings, but their translations are not all published either.
        const complete = !findings && !Object.keys(langs).some(k => langs[k].pending || langs[k].missing);
        const box = notice(findings ? 'warning' : 'success', [
            icon(findings ? 'dashicons-flag' : 'dashicons-yes-alt'),
            el('strong', complete ? fmt(MLPC.text.clean, totalItems) : fmt(MLPC.text.finished, totalItems, findings))
        ]);
        if (complete) box.classList.add('mlpc-celebrate');
        return box;
    }

    /* Read one batch. Batch 1 starts a new list; any later batch is appended. Returns {more, ok}. */
    async function scan(number) {
        if (busy) return {more: false, ok: false};
        setBusy(true);
        let more = false, ok = false;
        if (number === 1) {
            totals = {}; totalItems = 0; totalLinks = 0; total = 0; langs = {}; entries = []; kind = ''; batch = 0;
            body.replaceChildren();
            search.value = '';
        }
        status.replaceChildren(el('p', MLPC.text.loading, 'mlpc-loading'));
        try {
            const result = await post({action: 'mlpc_scan', batch: String(number), post_type: type.value});
            batch = number;
            ok = true;
            more = !!result.more;
            if (result.total) total = result.total;
            Object.keys(result.langs || {}).forEach(slug => {
                const add = result.langs[slug];
                const l = langs[slug] || (langs[slug] = {name: add.name, published: 0, pending: 0, missing: 0});
                l.published += add.published;
                l.pending += add.pending;
                l.missing += add.missing;
            });
            body.querySelectorAll('.mlpc-placeholder').forEach(p => p.remove());
            render(result.rows);
            result.rows.forEach(row => { totals[row.code] = (totals[row.code] || 0) + 1; });
            totalItems += result.posts;
            totalLinks += result.links;
            if (!entries.length) {
                const tr = el('tr', undefined, 'mlpc-placeholder is-clean');
                const td = el('td');
                td.colSpan = 3;
                const empty = number === 1 && !more && !result.posts;
                td.append(icon(empty ? 'dashicons-info-outline' : 'dashicons-yes-alt'), el('strong', empty ? MLPC.text.noItems : MLPC.text.allOk));
                tr.append(td);
                body.append(tr);
            }
            if (!more) {
                status.replaceChildren(finalNotice());
            } else {
                const line = fmt(MLPC.text.line, batch, result.posts, result.links);
                status.replaceChildren(notice(result.rows.length ? 'warning' : 'success', [
                    icon(result.rows.length ? 'dashicons-flag' : 'dashicons-yes-alt'),
                    el('strong', line),
                    el('span', ' ' + MLPC.text.more, 'mlpc-status-more')
                ]));
            }
            label = fmt(!more ? MLPC.text.totalAll : MLPC.text.total, totalItems, totalLinks);
            summary.replaceChildren(chips(totals, label));
            summary.hidden = false;
            filterBox.hidden = !entries.length;
            renderLangs();
            updateProgress();
            applyFilter();
            if (startLabel) startLabel.textContent = MLPC.text.restart;
        } catch (error) {
            const parts = [icon('dashicons-warning'), document.createTextNode(error.message)];
            if (batch > 0) parts.push(el('span', ' ' + MLPC.text.retry, 'mlpc-status-more'));
            // The first batch failed: the list is empty, so the figures of an earlier scan go as well.
            else reset();
            status.replaceChildren(notice('error', parts));
            // After an error, "Next batch" retries the same batch (batch is still the last good one).
            more = batch > 0;
        } finally {
            setBusy(false);
            next.disabled = !more;
            if (!running) allButton.hidden = !more && batch > 0;
        }
        return {more, ok};
    }

    /* "Scan all items": batch after batch into one list, until the end, an error or Stop. */
    async function scanAll() {
        if (busy || running) return;
        running = true;
        stopAsked = false;
        allButton.hidden = true;
        stopButton.hidden = false;
        stopButton.disabled = false;
        progress.classList.add('is-running');
        let result = {more: true, ok: true};
        let number = batch > 0 ? batch + 1 : 1;
        while (result.more && result.ok && !stopAsked) {
            result = await scan(number);
            number = batch + 1;
        }
        running = false;
        setBusy(false);
        next.disabled = !result.more;
        stopButton.hidden = true;
        progress.classList.remove('is-running');
        allButton.hidden = !result.more && batch > 0;
        if (result.ok && stopAsked && result.more) {
            status.replaceChildren(notice('info', [icon('dashicons-controls-pause'), document.createTextNode(MLPC.text.stopped)]));
        }
        // The focus goes to the result line; the Stop button that had it is gone.
        const line = status.firstElementChild;
        if (line) {
            line.tabIndex = -1;
            line.focus();
        } else if (result.more) {
            allButton.focus();
        }
    }

    function reset() {
        body.replaceChildren(...(placeholder ? [placeholder] : []));
        status.replaceChildren();
        summary.hidden = true;
        filterBox.hidden = true;
        langsBox.hidden = true;
        progress.hidden = true;
        allButton.hidden = false;
        next.disabled = true;
        entries = [];
        batch = 0;
        if (startLabel && startLabel.dataset.first) startLabel.textContent = startLabel.dataset.first;
    }

    /* CSV of the findings shown, built in the browser. Cells that a spreadsheet would read as a formula get a quote. */
    function csvCell(value) {
        let text = String(value === undefined || value === null ? '' : value);
        if (/^[=+\-@\t\r]/.test(text)) text = "'" + text;
        return '"' + text.replace(/"/g, '""') + '"';
    }

    function downloadCsv() {
        const rows = visible().map(entry => {
            const r = entry.row;
            return [codes[r.code] ? codes[r.code].label : r.code, r.title, r.post_id, r.lang_slug ? r.lang : '', r.status, r.message, r.link_url || '', r.fix_url || '', r.edit || ''];
        });
        if (!rows.length) return;
        const lines = [MLPC.text.csvHead].concat(rows).map(cols => cols.map(csvCell).join(','));
        const blob = new Blob(['\ufeff' + lines.join('\r\n') + '\r\n'], {type: 'text/csv;charset=utf-8'});
        const url = URL.createObjectURL(blob);
        const a = el('a');
        a.href = url;
        a.download = 'translation-check-' + type.value + '-' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.append(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    if (startLabel) startLabel.dataset.first = startLabel.textContent;
    // Preselect a content type from the address, for example tools.php?page=…&mlpc_type=page.
    try {
        const wanted = new URLSearchParams(location.search).get('mlpc_type');
        if (wanted && Array.prototype.some.call(type.options, o => o.value === wanted)) type.value = wanted;
    } catch (_) { /* keep the default */ }

    start.addEventListener('click', () => scan(1));
    next.addEventListener('click', () => scan(batch + 1));
    allButton.addEventListener('click', scanAll);
    stopButton.addEventListener('click', () => { stopAsked = true; stopButton.disabled = true; });
    type.addEventListener('change', reset);
    csvButton.addEventListener('click', downloadCsv);
    search.addEventListener('input', applyFilter);
    search.addEventListener('keydown', e => {
        if (e.key === 'Escape' && search.value) {
            e.preventDefault();
            search.value = '';
            applyFilter();
        }
    });
    document.addEventListener('keydown', e => {
        const t = e.target;
        const typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
        if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey && !filterBox.hidden && !document.querySelector('.mlpc-dialog')) {
            e.preventDefault();
            search.focus();
            search.select();
        }
    });
    // Leaving the page while "Scan all items" runs would drop the list; the browser asks first.
    window.addEventListener('beforeunload', e => {
        if (!running) return;
        e.preventDefault();
        e.returnValue = MLPC.text.leave;
    });
}());
