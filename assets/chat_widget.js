/* AB Store chat widget. Talks only to chat_proxy.php on this website. */
(function () {
    'use strict';

    var mount = document.getElementById('ab-chat');
    if (!mount) return;

    var PROXY = mount.getAttribute('data-proxy') || 'chat_proxy.php';
    var LOGGED_IN = mount.getAttribute('data-logged-in') === '1';
    var CUSTOMER_NAME = mount.getAttribute('data-customer-name') || '';
    var STORAGE_KEY = 'abc-chat-v1';
    var REQUEST_TIMEOUT_MS = 70000;

    var TEXT = {
        sw: {
            launcher: 'Uliza AB Store',
            title: 'Msaidizi wa AB Store',
            subtitle: 'Majibu kuhusu huduma, bidhaa na usafirishaji',
            welcome: 'Habari! Mimi ni msaidizi wa AB Store. Naweza kukusaidia kuhusu kutafuta bidhaa China, usafirishaji wa ndege na baharini, na huduma zetu.',
            placeholder: 'Andika swali lako...',
            send: 'Tuma',
            close: 'Funga',
            newChat: 'Mazungumzo mapya',
            human: 'Ongea na mhudumu',
            langSwitch: 'EN',
            langLabel: 'Switch to English',
            suggestions: [
                'Mnafanya huduma gani?',
                'Bei ya usafirishaji wa ndege ni kiasi gani?',
                'Usafirishaji wa baharini unachukua muda gani?',
                'Nawezaje kuagiza bidhaa kutoka China?'
            ],
            helpful: 'Je, jibu hili limesaidia?',
            thanks: 'Asante kwa maoni yako.',
            handoffIntro: 'Timu ya AB Store inaweza kukusaidia moja kwa moja.',
            handoffOpen: 'Ongea na mhudumu',
            handoffLoggedIn: 'Tutatumia namba ya simu iliyosajiliwa kwenye akaunti yako.',
            name: 'Jina lako',
            phone: 'Namba ya simu / WhatsApp',
            summary: 'Unahitaji msaada gani?',
            submit: 'Tuma ombi',
            cancel: 'Ghairi',
            checkDetails: 'Tafadhali hakiki jina, namba ya simu na maelezo yako.',
            error: 'Samahani, kuna tatizo. Tafadhali jaribu tena.',
            timeout: 'Jibu limechelewa sana. Tafadhali jaribu tena.',
            disclaimer: 'Msaidizi wa AI anaweza kukosea. Bei na upatikanaji wa bidhaa huthibitishwa na timu ya AB Store.'
        },
        en: {
            launcher: 'Ask AB Store',
            title: 'AB Store Assistant',
            subtitle: 'Answers about services, products and shipping',
            welcome: 'Hello! I am the AB Store assistant. I can help with sourcing products from China, air and sea shipping, and our services.',
            placeholder: 'Type your question...',
            send: 'Send',
            close: 'Close',
            newChat: 'New conversation',
            human: 'Talk to a person',
            langSwitch: 'SW',
            langLabel: 'Badilisha kwenda Kiswahili',
            suggestions: [
                'What services do you offer?',
                'How much is air shipping?',
                'How long does sea shipping take?',
                'How do I order products from China?'
            ],
            helpful: 'Was this answer helpful?',
            thanks: 'Thank you for your feedback.',
            handoffIntro: 'The AB Store team can help you directly.',
            handoffOpen: 'Talk to a person',
            handoffLoggedIn: 'We will use the phone number registered on your account.',
            name: 'Your name',
            phone: 'Phone / WhatsApp number',
            summary: 'What do you need help with?',
            submit: 'Send request',
            cancel: 'Cancel',
            checkDetails: 'Please check your name, phone number and message.',
            error: 'Sorry, something went wrong. Please try again.',
            timeout: 'The answer took too long. Please try again.',
            disclaimer: 'The AI assistant can make mistakes. Prices and availability are confirmed by the AB Store team.'
        }
    };

    // ---- State (kept in sessionStorage so the chat survives page navigation) ----
    var state = loadState() || {
        lang: mount.getAttribute('data-lang') === 'en' ? 'en' : 'sw',
        open: false,
        messages: []
    };
    var busy = false;

    function loadState() {
        try { return JSON.parse(window.sessionStorage.getItem(STORAGE_KEY)); } catch (e) { return null; }
    }
    function saveState() {
        try { window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(state)); } catch (e) { /* storage unavailable */ }
    }
    function t(key) { return TEXT[state.lang][key]; }

    // ---- Safe rendering: escape everything, then allow **bold**, bullet lists, line breaks ----
    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function formatAnswer(text) {
        // Source labels like [shipping_rates.md] are for staff, not customers.
        var cleaned = String(text).replace(/\s*\[[^\]\n]+\.md\]/g, '');
        var html = '', inList = false;
        cleaned.split(/\r?\n/).forEach(function (line) {
            var item = line.match(/^\s*(?:[*\-•]|\d+\.)\s+(.*)$/);
            var content = escapeHtml(item ? item[1] : line).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
            if (item) {
                if (!inList) { html += '<ul>'; inList = true; }
                html += '<li>' + content + '</li>';
            } else {
                if (inList) { html += '</ul>'; inList = false; }
                if (line.trim()) html += '<p>' + content + '</p>';
            }
        });
        if (inList) html += '</ul>';
        return html;
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    var ICON_CHAT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>';
    var ICON_CLOSE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
    var ICON_NEW = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>';
    var ICON_PERSON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>';

    // ---- Build the widget ----
    var root = el('div', 'abc-root');
    var launcher = el('button', 'abc-launcher');
    launcher.type = 'button';
    var panel = el('section', 'abc-panel');
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    root.appendChild(launcher);
    root.appendChild(panel);
    mount.appendChild(root);

    function render() {
        launcher.innerHTML = ICON_CHAT + '<span></span>';
        launcher.lastChild.textContent = t('launcher');
        launcher.setAttribute('aria-label', t('launcher'));
        launcher.hidden = state.open;
        panel.hidden = !state.open;
        panel.setAttribute('aria-label', t('title'));
        panel.innerHTML = '';

        var header = el('div', 'abc-header');
        var title = el('div', 'abc-title');
        title.appendChild(el('strong', '', t('title')));
        title.appendChild(el('span', '', t('subtitle')));
        header.appendChild(title);
        header.appendChild(headerButton('abc-lang', t('langSwitch'), t('langLabel'), switchLanguage));
        header.appendChild(headerButton('abc-icon-btn', ICON_PERSON, t('human'), function () { showHandoffForm('human_requested'); }, true));
        header.appendChild(headerButton('abc-icon-btn', ICON_NEW, t('newChat'), newConversation, true));
        header.appendChild(headerButton('abc-icon-btn', ICON_CLOSE, t('close'), function () { setOpen(false); }, true));
        panel.appendChild(header);

        var list = el('div', 'abc-messages');
        list.setAttribute('aria-live', 'polite');
        var welcome = t('welcome');
        if (CUSTOMER_NAME) welcome = welcome.replace(/^(Habari|Hello)!/, '$1 ' + CUSTOMER_NAME + '!');
        list.appendChild(el('div', 'abc-msg abc-msg-bot', welcome));
        state.messages.forEach(function (m, i) { list.appendChild(renderMessage(m, i)); });
        if (busy) {
            var typing = el('div', 'abc-typing');
            typing.innerHTML = '<span></span><span></span><span></span>';
            list.appendChild(typing);
        }
        panel.appendChild(list);

        if (!state.messages.length) {
            var chips = el('div', 'abc-suggestions');
            t('suggestions').forEach(function (q) {
                var chip = el('button', 'abc-chip', q);
                chip.type = 'button';
                chip.addEventListener('click', function () { ask(q); });
                chips.appendChild(chip);
            });
            panel.appendChild(chips);
        }

        var form = el('form', 'abc-input');
        var input = el('textarea');
        input.placeholder = t('placeholder');
        input.maxLength = 2000;
        input.setAttribute('aria-label', t('placeholder'));
        input.disabled = busy;
        var send = el('button', 'abc-btn', t('send'));
        send.type = 'submit';
        send.disabled = busy;
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : send.click(); }
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var q = input.value.trim();
            if (q) ask(q);
        });
        form.appendChild(input);
        form.appendChild(send);
        panel.appendChild(form);
        panel.appendChild(el('div', 'abc-disclaimer', t('disclaimer')));

        list.scrollTop = list.scrollHeight;
        if (state.open && !busy) input.focus();
    }

    function headerButton(className, content, label, onClick, isIcon) {
        var b = el('button', className);
        b.type = 'button';
        if (isIcon) b.innerHTML = content; else b.textContent = content;
        b.title = label;
        b.setAttribute('aria-label', label);
        b.addEventListener('click', onClick);
        return b;
    }

    function renderMessage(m, index) {
        if (m.role === 'user') return el('div', 'abc-msg abc-msg-user', m.text);
        if (m.role === 'note') return el('div', 'abc-msg-note', m.text);
        if (m.role === 'error') return el('div', 'abc-msg abc-msg-error', m.text);
        if (m.role === 'handoff') return renderHandoffCard(m, index);

        var bubble = el('div', 'abc-msg abc-msg-bot');
        bubble.innerHTML = formatAnswer(m.text);
        if (!m.feedbackSent) {
            var fb = el('div', 'abc-feedback');
            fb.appendChild(el('span', '', t('helpful')));
            [['👍', true], ['👎', false]].forEach(function (pair) {
                var b = el('button', '', pair[0]);
                b.type = 'button';
                b.setAttribute('aria-label', pair[1] ? 'Yes' : 'No');
                b.addEventListener('click', function () { sendFeedback(index, pair[1]); });
                fb.appendChild(b);
            });
            bubble.appendChild(fb);
        } else {
            bubble.appendChild(el('div', 'abc-feedback', t('thanks')));
        }
        return bubble;
    }

    function renderHandoffCard(m, index) {
        var card = el('div', 'abc-handoff-card');
        card.appendChild(el('p', '', t('handoffIntro')));
        if (!m.formOpen) {
            var open = el('button', 'abc-btn', t('handoffOpen'));
            open.type = 'button';
            open.addEventListener('click', function () { m.formOpen = true; saveState(); render(); });
            card.appendChild(open);
            return card;
        }
        var form = el('form');
        var fields = {};
        if (LOGGED_IN) {
            card.appendChild(el('p', '', t('handoffLoggedIn')));
        } else {
            fields.name = addField(form, 'input', t('name'), 120, 'name');
            fields.phone = addField(form, 'input', t('phone'), 30, 'tel');
            fields.phone.type = 'tel';
        }
        fields.summary = addField(form, 'textarea', t('summary'), 2000);
        fields.summary.value = m.summary || '';
        if (m.error) form.appendChild(el('p', 'abc-msg-error abc-msg', m.error));

        var row = el('div', 'abc-row');
        var submit = el('button', 'abc-btn', t('submit'));
        submit.type = 'submit';
        var cancel = el('button', 'abc-btn abc-btn-secondary', t('cancel'));
        cancel.type = 'button';
        cancel.addEventListener('click', function () { state.messages.splice(index, 1); saveState(); render(); });
        row.appendChild(submit);
        row.appendChild(cancel);
        form.appendChild(row);
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            submit.disabled = true;
            submitHandoff(m, {
                name: fields.name ? fields.name.value : undefined,
                phone: fields.phone ? fields.phone.value : undefined,
                summary: fields.summary.value
            });
        });
        card.appendChild(form);
        return card;
    }

    function addField(form, tag, label, maxLength, autocomplete) {
        var id = 'abc-' + Math.random().toString(36).slice(2);
        var l = el('label', '', label);
        l.htmlFor = id;
        var f = el(tag);
        f.id = id;
        f.maxLength = maxLength;
        f.required = true;
        if (autocomplete) f.autocomplete = autocomplete;
        form.appendChild(l);
        form.appendChild(f);
        return f;
    }

    // ---- Talking to chat_proxy.php ----
    function post(body) {
        var controller = window.AbortController ? new AbortController() : null;
        var timer = controller ? setTimeout(function () { controller.abort(); }, REQUEST_TIMEOUT_MS) : null;
        body.language = state.lang;
        return fetch(PROXY, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(body),
            signal: controller ? controller.signal : undefined
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (timer) clearTimeout(timer);
                return { ok: res.ok, status: res.status, data: data };
            });
        }, function (err) {
            if (timer) clearTimeout(timer);
            throw err;
        });
    }

    function errorText(result) {
        var detail = result && result.data && result.data.detail;
        return typeof detail === 'string' ? detail : t('error');
    }

    function ask(question) {
        if (busy) return;
        state.messages.push({ role: 'user', text: question });
        busy = true;
        saveState();
        render();
        post({ action: 'chat', question: question }).then(function (result) {
            if (!result.ok) {
                state.messages.push({ role: 'error', text: errorText(result) });
                return;
            }
            var d = result.data;
            state.messages.push({ role: 'bot', text: d.answer || '', question: question });
            if (d.human_support_required) {
                state.messages.push({ role: 'handoff', reason: d.handoff_reason || 'other', summary: question });
            }
        }).catch(function (err) {
            state.messages.push({ role: 'error', text: err && err.name === 'AbortError' ? t('timeout') : t('error') });
        }).then(function () {
            busy = false;
            saveState();
            render();
        });
    }

    function sendFeedback(index, helpful) {
        var m = state.messages[index];
        m.feedbackSent = true;
        saveState();
        render();
        post({ action: 'feedback', helpful: helpful, question: m.question, answer: m.text })
            .catch(function () { /* feedback is optional; never bother the customer */ });
    }

    function showHandoffForm(reason) {
        var last = null;
        for (var i = state.messages.length - 1; i >= 0; i--) {
            if (state.messages[i].role === 'user') { last = state.messages[i].text; break; }
        }
        state.messages.push({ role: 'handoff', reason: reason, summary: last || '', formOpen: true });
        saveState();
        render();
    }

    function submitHandoff(m, values) {
        post({ action: 'handoff', reason: m.reason, name: values.name, phone: values.phone, summary: values.summary })
            .then(function (result) {
                var index = state.messages.indexOf(m);
                if (result.ok) {
                    state.messages.splice(index, 1, { role: 'note', text: result.data.message });
                } else {
                    m.summary = values.summary;
                    m.error = result.status === 422 ? t('checkDetails') : errorText(result);
                }
            }, function () {
                m.error = t('error');
            }).then(function () { saveState(); render(); });
    }

    function newConversation() {
        state.messages = [];
        saveState();
        render();
        post({ action: 'reset' }).catch(function () { /* a new session starts on the next message anyway */ });
    }

    function switchLanguage() {
        state.lang = state.lang === 'sw' ? 'en' : 'sw';
        saveState();
        render();
    }

    function setOpen(open) {
        state.open = open;
        saveState();
        render();
        if (!open) launcher.focus();
    }

    launcher.addEventListener('click', function () { setOpen(true); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && state.open) setOpen(false);
    });
    render();
})();
