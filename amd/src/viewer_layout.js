// This file is part of Moodle - https://moodle.org/
/*
 * Page fitting and comment actions for the full PDF viewer.
 * @package   mod_pdfworkspace
 * @copyright 2026 Andreas Giesen <andreas@108design.com>
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Return a uniform scale in PDF coordinates, including the page's intrinsic rotation. */
export function pageScale(mode, width, height, page) {
    if (Number(mode) > 0) {
        return Number(mode);
    }
    const byWidth = width / page.width;
    const whole = mode === 'page' || (mode === 'auto' && page.width > page.height);
    return whole ? Math.min(byWidth, height / page.height) : byWidth;
}

// Measure in screen CSS pixels, independent of PDF scale and device pixel ratio.
export const moved = (start, point) => Math.hypot(point.clientX - start.clientX, point.clientY - start.clientY) > 4;

/** Track the maximum excursion so a stroke that returns to its origin remains a stroke. */
export function pageGesture(viewer) {
    let press;
    let dragged = false;
    const reset = () => {
        press = null;
        dragged = false;
    };
    document.addEventListener('pointerdown', event => {
        reset();
        if (event.button === 0 && event.isPrimary && viewer.contains(event.target) &&
                !event.target.closest('button, input, textarea, select, a, [contenteditable="true"]')) {
            press = event;
        }
    }, true);
    const track = event => {
        if (press && event.pointerId === press.pointerId && moved(press, event)) {
            dragged = true;
        }
    };
    document.addEventListener('pointermove', track, true);
    document.addEventListener('pointerup', track, true);
    document.addEventListener('pointercancel', reset, true);
    window.addEventListener('blur', reset);
    return {
        started: () => Boolean(press),
        dragging: () => Boolean(press && dragged),
        takeClick: event => {
            const tap = press && !dragged && viewer.contains(event.target) && event.button === 0;
            reset();
            return tap;
        },
    };
}

/** Choose the last painted mark first. Coordinates are relative to the page across refits. */
export function pickAt(previous, ids, page, x, y, scale) {
    if (!ids.length) {
        return null;
    }
    const group = ids.join(',');
    const repeat = previous && previous.group === group && previous.page === page &&
        Math.hypot(x - previous.x * scale, y - previous.y * scale) <= 4;
    const index = repeat ? (previous.index + 1) % ids.length : 0;
    return {group, page, index, id: ids[index], x: x / scale, y: y / scale};
}

// Keep stored annotation coordinates in the original page coordinate system.
export function pagePoint(svg, clientX, clientY) {
    return new DOMPoint(clientX, clientY).matrixTransform(svg.getScreenCTM().inverse());
}

export function turnedSize(page, angle) {
    return angle % 180 ? {width: page.height, height: page.width} : page;
}

export function orientPage(page, viewport, angle) {
    const size = turnedSize(viewport, angle);
    const surface = page.querySelector('.pdfworkspace-surface');
    page.style.width = size.width + 'px';
    page.style.height = size.height + 'px';
    page.dataset.turn = angle;
    surface.style.width = viewport.width + 'px';
    surface.style.height = viewport.height + 'px';
    const x = angle === 90 || angle === 180 ? size.width : 0;
    const y = angle === 180 || angle === 270 ? size.height : 0;
    surface.style.transform = angle ? 'translate(' + x + 'px, ' + y + 'px) rotate(' + angle + 'deg)' : '';
}

/** Bind only to the full viewer. Reuse its filters, annotations and native comment form. */
export function setupLayout(documentId, userId) {
    const row = document.getElementById('body-wrapper');
    const content = row.querySelector('#content-wrapper');
    setupWidth(row, userId);
    const sidebar = row.querySelector('#comment-wrapper');
    const toggle = row.querySelector('.pdfworkspace-sidebar-toggle');
    const quick = row.querySelector('.pdfworkspace-quick-comment');
    const zoom = document.querySelector('#toolbarContent select.scale');
    const zoomKey = documentId + '/scale';
    const sizes = sidebar.querySelector('.pw-reading-size');
    const sizeKey = 'mod_pdfworkspace/bubble-size/' + userId;
    let sizePx = Number(localStorage.getItem(sizeKey)) || 16;
    const setSize = value => {
        sizePx = Math.max(12, Math.min(24, Math.round(value)));
        sidebar.style.setProperty('--pw-size', sizePx + 'px');
        sizes.querySelector('output').textContent = sizePx + ' px';
        sizes.querySelector('[data-size="-1"]').disabled = sizePx <= 12;
        sizes.querySelector('[data-size="1"]').disabled = sizePx >= 24;
    };
    setSize(sizePx);
    sizes.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (button) {
            const delta = Number(button.dataset.size);
            setSize(delta ? sizePx + delta : 16);
            localStorage.setItem(sizeKey, String(sizePx));
        }
    });
    const add = sidebar.querySelector('.pw-add-note');
    const pin = document.querySelector('#toolbarContent [data-tooltype="point"]');
    const hint = sidebar.querySelector('.pw-pin-hint');
    add.addEventListener('click', () => {
        if (!pin.disabled) {
            pin.click();
            hint.hidden = false;
            pin.focus();
        }
    });
    document.querySelector('#toolbarContent').addEventListener('click', () => { hint.hidden = true; });
    content.addEventListener('pointerdown', () => { hint.hidden = true; });
    const panelKey = 'mod_pdfworkspace/sidebar/' + userId;
    const options = Array.from(zoom.options, option => option.value);
    const saved = localStorage.getItem(zoomKey);
    zoom.value = options.includes(saved) ? saved : 'auto';

    const size = () => {
        const style = getComputedStyle(content);
        const width = content.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        return {width: Math.max(1, Math.floor(width)), height: Math.max(1, content.clientHeight)};
    };
    const fit = page => {
        const {width, height} = size();
        return pageScale(zoom.value, width, height, page);
    };
    let activeMark;
    let actionVersion = 0;
    const dismiss = () => {
        actionVersion++;
        activeMark = null;
        quick.hidden = true;
    };
    const setCollapsed = collapsed => {
        row.classList.toggle('is-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.title = collapsed ? toggle.dataset.expand : toggle.dataset.collapse;
        toggle.setAttribute('aria-label', toggle.title);
        toggle.firstElementChild.className = 'fa fa-chevron-' + (collapsed ? 'left' : 'right');
    };
    setCollapsed(localStorage.getItem(panelKey) === '1');
    const expand = () => {
        dismiss();
        if (row.classList.contains('is-collapsed')) {
            setCollapsed(false);
            localStorage.setItem(panelKey, '0');
        }
    };
    toggle.addEventListener('click', () => {
        const collapse = !row.classList.contains('is-collapsed');
        dismiss();
        setCollapsed(collapse);
        localStorage.setItem(panelKey, collapse ? '1' : '0');
    });
    sidebar.querySelector('#comment-nav').addEventListener('click', event => {
        if (event.target.closest('button')) {
            expand();
        }
    }, true);

    // Keep the action inside the visible page, including marks at the right and top edges.
    const offer = node => {
        if (!node?.isConnected || !node.getClientRects().length) {
            return;
        }
        activeMark = node;
        const bounds = node.getBoundingClientRect();
        const frame = content.getBoundingClientRect();
        const right = frame.left + content.clientWidth;
        const x = bounds.right + 8;
        const y = bounds.top + Math.min(bounds.height / 2, 14) - 18;
        const above = bounds.top - 44;
        const below = bounds.bottom + 8;
        const fallback = above >= frame.top ? above : below;
        quick.style.left = (Math.max(3, Math.min(x - frame.left, content.clientWidth - 40)) + content.scrollLeft) + 'px';
        quick.style.top = (Math.max(3, Math.min((x + 40 <= right ? y : fallback) - frame.top,
            content.clientHeight - 40)) + content.scrollTop) + 'px';
        quick.hidden = false;
    };
    // A refit replaces the SVG. Only restore the action for the same persisted annotation.
    const rememberAction = () => {
        const id = activeMark?.getAttribute('data-pdf-annotate-id');
        dismiss();
        const version = actionVersion;
        return () => {
            if (id && !activeMark && version === actionVersion) {
                offer(content.querySelector('[data-pdf-annotate-id="' + CSS.escape(id) + '"]'));
            }
        };
    };
    quick.addEventListener('click', event => {
        event.stopPropagation();
        const mark = activeMark;
        expand();
        if (mark?.isConnected) {
            api.openComment(mark);
        }
    });
    content.addEventListener('pointerdown', event => {
        if (!quick.contains(event.target)) {
            dismiss();
        }
    }, true);
    quick.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            dismiss();
            content.focus({preventScroll: true});
        }
    });
    document.querySelector('#toolbarContent').addEventListener('click', dismiss);
    new MutationObserver(() => {
        if (activeMark && !activeMark.isConnected) {
            const id = activeMark.getAttribute('data-pdf-annotate-id');
            dismiss();
            if (id) {
                offer(content.querySelector('[data-pdf-annotate-id="' + CSS.escape(id) + '"]'));
            }
        }
    }).observe(content, {childList: true, subtree: true});

    const observe = (refit, currentScale) => {
        let last = size();
        let timer;
        const observer = new ResizeObserver(() => {
            const next = size();
            if (next.width === last.width && next.height === last.height) {
                return;
            }
            last = next;
            clearTimeout(timer);
            if (!Number(zoom.value) && content.clientWidth) {
                timer = setTimeout(refit, 100);
            }
        });
        observer.observe(content);
        zoom.addEventListener('change', () => {
            localStorage.setItem(zoomKey, zoom.value);
            clearTimeout(timer);
            refit();
        });
        const steps = options.map(Number).filter(Boolean);
        const step = up => {
            const scale = currentScale();
            const value = up ? steps.find(n => n > scale) : [...steps].reverse().find(n => n < scale);
            if (value) {
                zoom.value = String(value);
                zoom.dispatchEvent(new Event('change'));
            }
        };
        document.getElementById('scalePlus').addEventListener('click', () => step(true));
        document.getElementById('scaleMinus').addEventListener('click', () => step(false));
    };
    const api = {fit, observe, expand, dismiss, offer, rememberAction, openComment: null};
    return api;
}

/** Wait for the selected Moodle editor, including a lazily initialised TinyMCE iframe. */
export function focusComment(form, editor) {
    const started = Date.now();
    const focus = () => {
        const active = document.activeElement;
        if (!form.getClientRects().length || (active !== document.body && !form.contains(active))) {
            return;
        }
        const field = form.querySelector('#id_pdfworkspace_contenteditable, .tox-edit-area iframe') ||
            (editor === 'textarea_texteditor' && form.querySelector('#id_pdfworkspace_content'));
        if (field && field.getClientRects().length) {
            if (field.tagName !== 'IFRAME') {
                field.focus();
                return;
            }
            // TinyMCE replaces the initial frame document during setup.
            const body = field.contentDocument?.body;
            if (body?.isContentEditable && !field.closest('[aria-hidden="true"]')) {
                field.contentWindow.focus();
                body.focus();
                return;
            }
        }
        if (Date.now() - started < 8000) {
            setTimeout(focus, 60);
        }
    };
    focus();
}

/** Render the page's visible conversation starters before applying a channel filter. */
export function pageCounts(questions, channel) {
    const counts = {all: 0, public: 0, private: 0, protected: 0, targeted: 0};
    for (const question of questions) {
        const key = channel(question);
        if (Object.hasOwn(counts, key) && key !== 'all') {
            counts.all++;
            counts[key]++;
        }
    }
    return counts;
}


/** The default width is the original col-lg-4. Keep a useful reading area beside it. */
export function panelWidth(value) {
    return Math.max(100 / 3, Math.min(60, Number(value) || 0));
}

function setupWidth(row, userId) {
    const handle = row.querySelector('.pw-resizer');
    const key = 'mod_pdfworkspace/width/' + userId;
    let width;
    let drag;
    const set = value => {
        width = panelWidth(value);
        row.style.setProperty('--pw-width', width + '%');
        handle.setAttribute('aria-valuenow', String(Math.round(width)));
        handle.setAttribute('aria-valuetext', Math.round(width) + ' %');
    };
    set(localStorage.getItem(key));
    const save = () => localStorage.setItem(key, String(width));
    handle.addEventListener('pointerdown', event => {
        if (event.button !== 0 || !event.isPrimary) { return; }
        handle.setPointerCapture(event.pointerId);
        drag = {id: event.pointerId, start: event.clientX, width, size: row.clientWidth};
        row.classList.add('pw-resizing');
    });
    handle.addEventListener('pointermove', event => {
        if (event.pointerId === drag?.id && drag.size) {
            set(drag.width + 100 * (drag.start - event.clientX) / drag.size);
        }
    });
    handle.addEventListener('lostpointercapture', () => {
        row.classList.remove('pw-resizing');
        drag = null;
        save();
    });
    handle.addEventListener('dblclick', () => { set(0); save(); });
    handle.addEventListener('keydown', event => {
        const step = event.shiftKey ? 5 : 1;
        const values = {ArrowLeft: width + step, ArrowRight: width - step, Home: 0, End: 60};
        if (Object.hasOwn(values, event.key)) {
            event.preventDefault();
            event.stopPropagation();
            set(values[event.key]);
            save();
        }
    });
}

function make(tag, cls, text = '') {
    const node = document.createElement(tag);
    node.className = 'pw-' + cls;
    node.textContent = text;
    if (tag === 'button') {
        node.type = 'button';
    }
    return node;
}

function replyCount(number, personal, label) {
    const key = personal ? ['addition', 'additions'] : ['bubbleanswer', 'answers'];
    return number + ' ' + label(key[number === 1 ? 0 : 1]);
}

/** One level of replies, with the same available line length as the first note. */
export function buildBubble(wrapper, question, icon, channel, api) {
    const {label, expanded, threads, openedReplies} = api;
    const id = Number(question.annotationid);
    const personal = channel === 'private';
    const replies = make('div', 'answers');
    const summary = make('button', 'reply-total');
    const note = make('div', 'note');
    const rootContent = make('div', 'content');
    const openers = new Map();
    const textOf = node => node.textContent.replace(/\s+/g, ' ').trim();
    let pending;
    let loaded;
    let rootBadge;
    wrapper.dataset.note = String(id);
    wrapper.classList.add('pw-bubble');
    wrapper.dataset.channel = channel;
    rootContent.innerHTML = question.content;
    const bar = make('div', 'reply-bar');
    const arrow = make('i', 'reply-direction');
    const numberLabel = make('span', 'reply-label');
    const all = make('button', 'toggle-all', label('unfoldreplies'));
    const correct = [];
    arrow.setAttribute('aria-hidden', 'true');
    summary.append(arrow, numberLabel);
    replies.id = 'pw-replies-' + id;
    summary.setAttribute('aria-controls', replies.id);
    all.setAttribute('aria-controls', replies.id);
    bar.append(summary, all);
    const count = number => {
        bar.hidden = !number;
        numberLabel.textContent = replyCount(number, personal, label);
        all.hidden = replies.hidden || number < 2;
    };
    const showThread = show => {
        if (!show && replies.querySelector('.edit-comment-form:not([style*="none"])')) {
            api.busy();
            return;
        }
        if (show) { threads.add(id); } else { threads.delete(id); }
        replies.hidden = !show;
        summary.setAttribute('aria-expanded', String(show));
        arrow.className = 'pw-reply-direction fa fa-chevron-' + (show ? 'down' : 'right');
        count(Number(question.answercount));
    };
    summary.onclick = async() => {
        if (!replies.hidden) { showThread(false); return; }
        if (await load()) { showThread(true); }
    };

    const entry = (node, item, glyph, previewText, root) => {
        const uuid = Number(root ? item.id : item.uuid);
        node.id = 'comment_' + uuid;
        const head = make('div', 'head');
        const toggle = make('button', 'disclose');
        const author = make('span', 'author', item.username || label(item.isdeleted ? 'deletedComment' : 'anonymous'));
        const arrow = make('i', 'direction fa');
        arrow.setAttribute('aria-hidden', 'true');
        const time = make('span', 'clock', item.clock || '');
        time.title = item.when || '';
        const tip = make('span', 'fullname', author.textContent);
        tip.setAttribute('aria-hidden', 'true');
        tip.hidden = true;
        const showName = () => { tip.hidden = author.scrollWidth <= author.clientWidth; };
        toggle.onfocus = showName;
        toggle.onmouseenter = showName;
        toggle.append(glyph, author, arrow, time);
        const menu = make('button', 'menu');
        menu.setAttribute('aria-label', label('actiondropdown') + ' · ' + author.textContent);
        menu.append(make('i', 'dots fa fa-ellipsis-h'));
        const pop = make('div', 'actions');
        pop.id = 'pw-options-' + uuid;
        menu.setAttribute('aria-controls', pop.id);
        const locate = make('button', 'locate', label('locatemark'));
        const crosshair = make('i', 'action-icon fa fa-crosshairs');
        crosshair.setAttribute('aria-hidden', 'true');
        locate.prepend(crosshair);
        locate.onclick = () => api.locate(question);
        pop.append(locate);
        const close = () => {
            menu.setAttribute('aria-expanded', 'false');
            pop.hidden = true;
        };
        close();
        menu.onclick = async() => {
            if (!pop.hidden) { close(); return; }
            if (root && !await load()) { return; }
            if (!node.isConnected) { return; }
            menu.setAttribute('aria-expanded', 'true');
            pop.hidden = false;
            locate.focus();
        };
        pop.addEventListener('click', event => {
            if (event.target.closest('button')) {
                close();
                menu.focus({preventScroll: true});
            }
        });
        head.onfocusout = event => {
            if (!head.contains(event.relatedTarget)) { close(); }
        };
        head.onkeydown = event => {
            if (event.key === 'Escape') {
                close();
                tip.hidden = true;
                menu.focus();
            }
        };
        head.append(toggle, menu, tip, pop);
        const preview = make('span', 'preview', previewText);
        const body = make('div', 'body');
        body.id = 'pw-body-' + uuid;
        toggle.setAttribute('aria-controls', body.id);
        const footer = make('div', 'footer');
        node.append(head, preview, body, footer);
        const set = show => {
            if (!show && node.querySelector('.edit-comment-form:not([style*="none"])')) {
                api.busy();
                return;
            }
            const state = root ? expanded : openedReplies;
            const key = root ? id : uuid;
            if (show) { state.add(key); } else { state.delete(key); }
            toggle.setAttribute('aria-expanded', String(show));
            body.hidden = !show;
            preview.hidden = show;
            arrow.className = 'pw-direction fa fa-chevron-' + (show ? 'down' : 'right');
            if (root) {
                if (show) { load(); }
            } else {
                updateAll();
            }
        };
        toggle.onclick = () => set(body.hidden);
        preview.onclick = () => { set(true); toggle.focus(); };
        if (api.focusMenu === uuid) {
            api.focusMenu = null;
            queueMicrotask(() => menu.focus({preventScroll: true}));
        }
        return {node, body, set, pop, toggle, preview, footer};
    };
    const main = entry(note, question, icon, textOf(rootContent), true);
    main.body.append(rootContent);
    wrapper.append(note, bar, replies);
    const updateAll = () => {
        const full = [...openers.values()].every(row => !row.body.hidden);
        all.textContent = label(full ? 'foldreplies' : 'unfoldreplies');
        all.setAttribute('aria-expanded', String(full));
    };
    all.onclick = () => {
        if (replies.querySelector('.edit-comment-form:not([style*="none"])')) { api.busy(); return; }
        const show = [...openers.values()].some(row => row.body.hidden);
        openers.forEach(row => row.set(show));
    };

    const highlight = row => {
        row.toggle.focus({preventScroll: true});
        row.node.scrollIntoView({block: 'nearest'});
        row.node.classList.add('mark');
        setTimeout(() => row.node.classList.remove('mark'), 3000);
    };

    const caption = (button, glyph, key, hint = key) => {
        const image = make('i', 'symbol fa ' + glyph);
        image.setAttribute('aria-hidden', 'true');
        button.append(image, make('span', 'caption', label(key)));
        button.title = label(hint);
        button.setAttribute('aria-label', button.title);
    };

    const status = (row, key, link = false) => {
        const badge = make(link ? 'button' : 'span', 'badge');
        badge.dataset.status = key;
        if (!link) { badge.setAttribute('role', 'img'); }
        caption(badge, key === 'notequestion' ? 'fa-question-circle' : 'fa-check-circle',
            key, link ? 'notegotocorrect' : key);
        if (link) {
            badge.setAttribute('aria-label', label(key) + ' · ' + badge.title);
            const jump = make('i', 'jump fa fa-arrow-right');
            jump.setAttribute('aria-hidden', 'true');
            badge.append(jump);
            badge.onclick = async() => {
                if (!await load()) { return; }
                if (!correct.length || !rootBadge?.onclick) {
                    main.toggle.focus();
                    return;
                }
                showThread(true);
                correct.forEach(answer => answer.set(true));
                highlight(correct[0]);
            };
        }
        row.footer.append(badge);
        return badge;
    };

    // The list provides a lightweight preview. Recheck the target when the full discussion arrives.
    const updateStatus = (first, hasCorrect) => {
        const asked = !personal && !Number(first.isdeleted) && Boolean(Number(first.askquestion));
        const closed = Boolean(Number(first.solved));
        const key = closed ? 'noteclarified' : 'notequestion';
        const link = closed && Boolean(hasCorrect);
        if (!asked || rootBadge?.dataset.status !== key || Boolean(rootBadge?.onclick) !== link) {
            rootBadge?.remove();
            rootBadge = asked ? status(main, key, link) : null;
        }
    };
    if (!personal && question.votehtml) {
        const votes = document.createElement('div');
        votes.className = 'wrappervotessolved';
        votes.innerHTML = question.votehtml;
        const button = votes.querySelector('.comment-like-a');
        if (button) {
            button.setAttribute('aria-label', button.title);
            main.footer.append(votes);
            api.bindVote({...question, uuid: question.id, usevotes: true}, button);
        }
    }
    updateStatus(question, question.hascorrect);
    if (api.canCreate) {
        const reply = make('button', 'respond');
        caption(reply, 'fa-reply', personal ? 'addaddition' : 'answerButton');
        reply.onclick = async() => {
            if (await load()) { api.compose(question, loaded, reply); }
        };
        main.footer.append(reply);
    }

    // The existing Moodle renderer is the sole source of authorised actions and formatted text.
    const fill = (row, comment, source) => {
        const actions = source.querySelector('.dropdown-menu');
        if (actions) {
            // The action text names each button. Keep Moodle's glyphs decorative.
            actions.querySelectorAll('button').forEach(button => {
                let icon = button.querySelector('i, img, svg');
                if (!icon) {
                    icon = make('i', 'action-icon fa fa-ellipsis-h');
                    button.prepend(icon);
                }
                icon.classList.add('pw-action-icon');
                icon.setAttribute('aria-hidden', 'true');
            });
            row.pop.append(...actions.childNodes);
        }
        const text = source.querySelector('.chat-message-text');
        const votes = source.querySelector('.wrappervotessolved');
        const vote = votes.querySelector('.comment-like-a');
        if (vote) { vote.setAttribute('aria-label', vote.title); }
        if (personal) {
            votes.querySelectorAll('.comment-like-a,.countVotes').forEach(el => el.remove());
        }
        row.body.replaceChildren(text);
        const edited = source.querySelector('.edited');
        if (edited) { row.body.append(edited); }
        // Status lives in the centre column, separately from Moodle's voting controls.
        votes.querySelector('.solved')?.remove();
        if (row !== main && !personal && vote && !comment.isdeleted && comment.usevotes) { row.footer.append(votes); }
        row.node.classList.toggle('dimmed_text', Boolean(Number(comment.ishidden)));
        row.pop.querySelector('.comment-edit-a')?.addEventListener('click', () => row.set(true));
    };

    async function populate() {
        const {data, nodes} = await api.fetch(id);
        if (!wrapper.isConnected) { return false; }
        const list = data.comments;
        if (!list.length || !Number(list[0].isquestion) || Number(list[0].uuid) !== Number(question.id)) {
            throw new Error('Note changed');
        }
        fill(main, list[0], nodes[0]);
        const first = list[0];
        const asked = !personal && !first.isdeleted && Boolean(Number(first.askquestion));
        question.answercount = list.length - 1;
        count(question.answercount);
        list.slice(1).forEach((item, index) => {
            const source = nodes[index + 1];
            const glyph = make('i', 'reply-icon fa fa-reply');
            glyph.setAttribute('aria-hidden', 'true');
            const row = entry(make('div', 'response'), item, glyph,
                textOf(source.querySelector('[id^="chatmessage"]')), false);
            replies.append(row.node);
            openers.set(Number(item.uuid), row);
            fill(row, item, source);
            if (asked && Number(item.solved) && !item.isdeleted && item.visibility !== 'private') {
                status(row, 'notecorrect');
                correct.push(row);
            }
            row.set(openedReplies.has(Number(item.uuid)));
        });
        updateStatus(first, correct.length);
        list.forEach(api.bind);
        loaded = data;
        return true;
    }

    async function load() {
        if (loaded) { return true; }
        if (!pending) {
            note.setAttribute('aria-busy', 'true');
            pending = populate().catch(() => {
                if (wrapper.isConnected) { api.error(); }
                return false;
            }).finally(() => {
                note.removeAttribute('aria-busy');
                pending = null;
            });
        }
        return pending;
    }

    wrapper.revealNote = async(commentId, focus) => {
        if (!await load()) { return; }
        const target = openers.get(Number(commentId)) || main;
        if (target !== main) { showThread(true); }
        target.set(true);
        if (commentId) {
            highlight(target);
        } else {
            if (focus) { target.toggle.focus({preventScroll: true}); }
            target.node.scrollIntoView({block: 'nearest'});
        }
    };
    showThread(threads.has(id));
    main.set(expanded.has(id));
    if (!replies.hidden) { load(); }
}
