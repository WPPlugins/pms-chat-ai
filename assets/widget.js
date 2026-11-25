(function () {
  'use strict';

  var STORE = 'pmcai_token';
  var NUDGED = 'pmcai_nudged';
  var TEASED = 'pmcai_teased';
  var ROTATE = 'pmcai_teaser_next';
  var HINTED = 'pmcai_hinted';
  var NUDGES = 'pmcai_nudges';
  var MAX_NUDGES = 3;
  var ENTRANCES = ['fade', 'slide', 'pop', 'bounce', 'side', 'wiggle'];

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (key) {
      if (key === 'text') node.textContent = attrs[key];
      else if (key === 'class') node.className = attrs[key];
      else node.setAttribute(key, attrs[key]);
    });
    (children || []).forEach(function (child) { if (child) node.appendChild(child); });
    return node;
  }

  function storage(action, value) {
    try {
      if (action === 'get') return window.localStorage.getItem(STORE);
      if (action === 'set') window.localStorage.setItem(STORE, value);
      if (action === 'remove') window.localStorage.removeItem(STORE);
    } catch (e) {}
    return null;
  }

  function session(key, value) {
    try {
      if (value === undefined) return window.sessionStorage.getItem(key);
      window.sessionStorage.setItem(key, value);
    } catch (e) {}
    return null;
  }

  // With several messages next to the chat button, the next one each time during the visit.
  function nextTeaser(count) {
    var i = (parseInt(session(ROTATE), 10) || 0) % count;
    session(ROTATE, String((i + 1) % count));
    return i;
  }

  // Suggestions already shown in this browser session, by key (each product at most once).
  function nudges() {
    return String(session(NUDGES) || '').split(',').filter(Boolean);
  }

  function markNudge(key) {
    var list = nudges();
    list.push(key);
    session(NUDGES, list.slice(-MAX_NUDGES).join(','));
    session(NUDGED, key);
  }

  // On phones the keyboard would cover the conversation, so the field is focused only on tap.
  function touch() {
    return !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
  }

  function safeUrl(url, origin) {
    if (typeof url !== 'string' || url.trim() === '') return '';
    try {
      var parsed = new URL(url, origin);
      return (parsed.protocol === 'https:' || parsed.protocol === 'http:') && parsed.origin === new URL(origin).origin ? parsed.href : '';
    } catch (e) {
      return '';
    }
  }

  function Chat(host, config, demo) {
    this.config = config;
    this.demo = !!demo;
    this.token = this.demo ? null : storage('get');
    this.busy = false;
    this.host = host;
    this.root = host.attachShadow ? host.attachShadow({mode: 'open'}) : host;
    this.build();
    this.apply(config.appearance);
    if (this.demo) this.open(true);
    else {
      this.enter();
      this.planNudge();
      this.watchCart();
      this.planTeaser();
    }
  }

  Chat.prototype.t = function (key) {
    return this.config.texts[key] || key;
  };

  Chat.prototype.build = function () {
    var self = this;
    var style = el('link', {rel: 'stylesheet', href: this.config.css});
    if (this.config.extraCss) this.root.appendChild(el('link', {rel: 'stylesheet', href: this.config.extraCss}));
    this.launcher = el('button', {type: 'button', class: 'launcher', 'aria-expanded': 'false', 'aria-controls': 'pmcai-panel', 'aria-label': this.t('open')}, [el('span', {class: 'launcher-icon', 'aria-hidden': 'true'})]);
    this.title = el('strong', {id: 'pmcai-title', text: this.config.name});
    this.closeButton = el('button', {type: 'button', class: 'icon-button close', 'aria-label': this.t('close')}, [el('span', {'aria-hidden': 'true', text: '×'})]);
    this.endButton = el('button', {type: 'button', class: 'text-button', text: this.t('end')});
    this.log = el('div', {class: 'log', role: 'log', 'aria-live': 'polite', 'aria-relevant': 'additions'});
    this.noticeToggle = el('button', {type: 'button', class: 'notice-toggle', 'aria-expanded': 'true', 'aria-label': this.t('less')});
    this.notice = el('div', {class: 'notice'}, [el('p', {text: this.t('ai_notice') + (this.config.captcha ? ' ' + this.t('captcha_notice') : '')}), this.noticeToggle]);
    this.noticeToggle.addEventListener('click', function () { self.fold(!self.notice.classList.contains('folded')); });
    this.input = el('textarea', {dir: 'auto', rows: '1', maxlength: String(this.config.maxChars), 'aria-label': this.t('placeholder'), placeholder: this.t('placeholder')});
    this.send = el('button', {type: 'submit', class: 'send', 'aria-label': this.t('send')}, [el('span', {'aria-hidden': 'true', text: '➤'})]);
    this.form = el('form', {class: 'composer'}, [this.input, this.send]);
    this.contactButton = this.config.contact.offer !== 'never' ? el('button', {type: 'button', class: 'text-button', text: this.t('contact')}) : null;
    this.hint = el('div', {class: 'hint', role: 'status', hidden: ''});
    var tools = el('div', {class: 'tools'}, [this.hint, this.contactButton, this.endButton]);
    var footer = this.config.branding ? el('a', {class: 'credit', href: 'https://pmscripts.com/', target: '_blank', rel: 'noopener'}, [el('img', {src: this.config.logo, alt: '', width: '16', height: '16'}), el('span', {text: 'Powered by PMS'})]) : null;
    this.panel = el('section', {id: 'pmcai-panel', class: 'panel', role: 'dialog', 'aria-labelledby': 'pmcai-title', hidden: ''}, [
      el('header', {class: 'header'}, [el('div', {class: 'avatar', 'aria-hidden': 'true', text: (this.config.name || 'A').charAt(0)}), el('div', {class: 'heading'}, [this.title, el('span', {text: this.t('subtitle')})]), this.closeButton]),
      this.notice, this.log, tools, this.form, footer
    ]);
    this.teaserText = el('button', {type: 'button', class: 'teaser-text'});
    this.teaserClose = el('button', {type: 'button', class: 'teaser-close', 'aria-label': this.t('teaser_close')}, [el('span', {'aria-hidden': 'true', text: '×'})]);
    this.teaser = el('div', {class: 'teaser', role: 'status', hidden: ''}, [this.teaserText, this.teaserClose]);
    this.teaserText.addEventListener('click', function () { self.hideTeaser(); self.open(); });
    this.teaserClose.addEventListener('click', function () { self.hideTeaser(); });
    this.wrapper = el('div', {class: 'chat'}, [this.panel, this.teaser, this.launcher]);
    this.root.appendChild(style);
    this.root.appendChild(this.wrapper);

    this.launcher.addEventListener('click', function () { self.panel.hidden ? self.open() : self.close(); });
    this.closeButton.addEventListener('click', function () { self.close(); });
    this.endButton.addEventListener('click', function () { self.confirmEnd(); });
    if (this.contactButton) this.contactButton.addEventListener('click', function () { self.contactForm(); });
    this.form.addEventListener('submit', function (event) { event.preventDefault(); self.submit(); });
    this.input.addEventListener('keydown', function (event) {
      if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); self.submit(); }
    });
    this.input.addEventListener('input', function () { self.input.style.height = 'auto'; self.input.style.height = Math.min(self.input.scrollHeight, 120) + 'px'; });
    this.panel.addEventListener('keydown', function (event) { if (event.key === 'Escape') self.close(); });
  };

  Chat.prototype.apply = function (appearance) {
    var color = /^#[0-9a-f]{6}$/i.test(appearance.color) ? appearance.color : '#79459b';
    var keep = this.wrapper.classList.contains('preview') ? ' preview' + (this.wrapper.classList.contains('mobile') ? ' mobile' : '') : '';
    this.wrapper.className = 'chat position-' + appearance.position + ' theme-' + appearance.theme + ' corners-' + appearance.corners + ' font-' + appearance.font + (appearance.template ? ' template-' + appearance.template : '') + keep;
    var icon = safeUrl(appearance.icon, this.config.origin);
    this.launcher.textContent = '';
    this.launcher.appendChild(icon ? el('img', {class: 'launcher-image', src: icon, alt: ''}) : el('span', {class: 'launcher-icon', 'aria-hidden': 'true'}));
    // A light accent (lime, yellow) only marks the launcher and the frames; inside the chat the
    // text colour of the theme fills the header, messages and buttons so everything stays readable.
    var ink = contrast(color, appearance.theme === 'dark' ? '#16161d' : '#ffffff') < 3 ? (appearance.theme === 'dark' ? '#f4f5f8' : '#07070c') : color;
    if (ink !== color) this.wrapper.classList.add('accent-light');
    if (appearance.shadow === false) this.wrapper.classList.add('no-shadow');
    this.wrapper.style.setProperty('--pmcai-color', color);
    this.wrapper.style.setProperty('--pmcai-on-color', readable(color));
    this.wrapper.style.setProperty('--pmcai-ink', ink);
    this.wrapper.style.setProperty('--pmcai-side', offset(appearance.side) + 'px');
    this.wrapper.style.setProperty('--pmcai-bottom', offset(appearance.bottom) + 'px');
    this.wrapper.style.setProperty('--pmcai-z', String(layer(appearance.layer)));
    this.wrapper.style.setProperty('--pmcai-on-ink', readable(ink));
    if (appearance.font === 'inherit' && document.body) this.wrapper.style.setProperty('--pmcai-font', window.getComputedStyle(document.body).fontFamily);
    this.title.textContent = appearance.name || this.config.name;
    this.teaserTexts = (typeof appearance.teaser_text === 'string' ? appearance.teaser_text.split(/\r?\n/) : []).map(function (line) { return line.trim(); }).filter(Boolean);
    if (!this.teaserTexts.length) this.teaserTexts = [this.t('teaser')];
    this.teaserText.textContent = this.teaserTexts[0];
    if (this.demo) {
      // The preview replays the chosen entrance and keeps the message visible while it is switched on.
      if (appearance.entrance !== this.previewEntrance) { this.previewEntrance = appearance.entrance; this.enter(appearance.entrance); }
      this.teaser.hidden = !appearance.teaser;
    }
  };

  // The chat button appears with the chosen animation once per page view.
  Chat.prototype.enter = function (name) {
    var launcher = this.launcher, entrance = name || (this.config.appearance && this.config.appearance.entrance);
    ENTRANCES.forEach(function (n) { launcher.classList.remove('enter-' + n); });
    if (ENTRANCES.indexOf(entrance) === -1) return;
    void launcher.offsetWidth;
    launcher.classList.add('enter-' + entrance);
    launcher.addEventListener('animationend', function done() { launcher.classList.remove('enter-' + entrance); launcher.removeEventListener('animationend', done); });
  };

  // A short message next to the closed chat button, once the page has loaded and the button can be seen
  // (for example right after a cookie banner is closed): on the home page every time if chosen, on other
  // pages up to the chosen number of times per visit (0 = every time). Never while the chat is open or a
  // suggestion is on its way.
  Chat.prototype.teaserAllowed = function () {
    var a = this.config.appearance || {}, times = parseInt(a.teaser_times, 10);
    if (this.config.home && a.teaser_home) return true;
    if (isNaN(times)) times = 1;
    return times === 0 || (parseInt(session(TEASED), 10) || 0) < times;
  };

  Chat.prototype.planTeaser = function () {
    var self = this, a = this.config.appearance || {}, tries = 0, shown = false;
    if (!a.teaser || !this.teaserAllowed() || this.nudgeable(this.config.nudge)) return;
    function show() {
      if (shown || self.started || !self.panel.hidden || self.pending) return;
      if (self.covered()) { if (++tries < 400) setTimeout(show, 300); return; }
      shown = true;
      // Only pages other than the home page count towards the per-visit limit.
      if (!(self.config.home && a.teaser_home)) session(TEASED, String((parseInt(session(TEASED), 10) || 0) + 1));
      self.teaserText.textContent = self.teaserTexts[nextTeaser(self.teaserTexts.length)];
      self.teaser.hidden = false;
      var seconds = parseInt(a.teaser_hide, 10);
      if (seconds > 0) self.teaserTimer = setTimeout(function () { self.hideTeaser(); }, seconds * 1000);
    }
    if (document.readyState === 'complete') setTimeout(show, 500);
    else window.addEventListener('load', function () { setTimeout(show, 500); });
  };

  // A short hint above the conversation links (for example that any language is fine): slides in when
  // the chat opens, once per browser session, and leaves after 10 seconds. The settings preview keeps it.
  Chat.prototype.showHint = function () {
    var self = this, text = this.config.hint;
    if (typeof text !== 'string' || !text || !this.hint.hidden || (!this.demo && session(HINTED))) return;
    this.hint.textContent = text;
    this.hint.classList.remove('leaving');
    this.hint.hidden = false;
    if (this.demo) return;
    session(HINTED, '1');
    setTimeout(function () {
      self.hint.classList.add('leaving');
      setTimeout(function () { self.hint.hidden = true; }, 300);
    }, 10000);
  };

  // True while something else on the page (a cookie banner, a popup) lies over the chat button or
  // over the place where the message would appear.
  Chat.prototype.covered = function () {
    var self = this, r = this.launcher.getBoundingClientRect();
    if (!r.width || !r.height) return true;
    // Measured in the same frame while transparent, so nothing flickers.
    this.teaser.style.opacity = '0';
    this.teaser.hidden = false;
    var t = this.teaser.getBoundingClientRect();
    var points = [[r.left + r.width / 2, r.top + r.height / 2], [t.left + 10, t.top + 10], [t.left + t.width / 2, t.top + t.height / 2], [t.left + 10, t.bottom - 10]];
    var hidden = points.some(function (p) {
      var el = document.elementFromPoint(p[0], p[1]);
      return !!el && el !== self.host && !self.host.contains(el);
    });
    this.teaser.hidden = true;
    this.teaser.style.opacity = '';
    return hidden;
  };

  Chat.prototype.hideTeaser = function () {
    if (this.teaserTimer) clearTimeout(this.teaserTimer);
    if (!this.demo) this.teaser.hidden = true;
  };

  function layer(value) {
    var z = parseInt(value, 10);
    return isNaN(z) ? 99990 : Math.max(1, Math.min(2147483000, z));
  }

  function offset(value) {
    var px = parseInt(value, 10);
    return isNaN(px) ? 20 : Math.max(0, Math.min(200, px));
  }

  function luminance(hex) {
    var rgb = [1, 3, 5].map(function (i) {
      var c = parseInt(hex.substr(i, 2), 16) / 255;
      return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
    });
    return 0.2126 * rgb[0] + 0.7152 * rgb[1] + 0.0722 * rgb[2];
  }

  function contrast(a, b) {
    var x = luminance(a) + 0.05, y = luminance(b) + 0.05;
    return Math.max(x, y) / Math.min(x, y);
  }

  function readable(hex) {
    var l = luminance(hex);
    return (1.05) / (l + 0.05) >= (l + 0.05) / 0.05 ? '#ffffff' : '#07070c';
  }

  Chat.prototype.open = function (silent) {
    var self = this;
    if (!this.demo) this.loadCaptcha();
    this.panel.hidden = false;
    this.hideTeaser();
    this.launcher.classList.remove('unread');
    this.launcher.setAttribute('aria-expanded', 'true');
    this.launcher.setAttribute('aria-label', this.t('close'));
    if (!this.started) {
      this.started = true;
      if (this.demo) this.demoMessages();
      else if (this.token) this.ready = this.restore();
      else this.welcome();
    }
    this.showHint();
    if (this.pending) {
      var nudge = this.pending;
      this.pending = null;
      Promise.resolve(this.ready).then(function () {
        self.add('assistant', nudge.text, nudge.cards);
        self.nudgeKey = nudge.key;
      });
    }
    if (!silent && !touch()) this.input.focus();
    this.fit();
    // The AI notice stays readable for a moment, then folds to its first line (the AI disclosure).
    if (!this.demo && !this.folding) this.folding = setTimeout(function () { self.fold(true); }, 5000);
  };

  Chat.prototype.fold = function (folded) {
    this.notice.classList.toggle('folded', folded);
    this.noticeToggle.setAttribute('aria-expanded', folded ? 'false' : 'true');
    this.noticeToggle.setAttribute('aria-label', this.t(folded ? 'more' : 'less'));
  };

  // On a phone the full-screen chat follows the part of the screen above the keyboard,
  // so the header and the message field stay visible while typing.
  Chat.prototype.fit = function () {
    var self = this, view = window.visualViewport;
    if (this.demo || !view || this.fitting) return;
    this.fitting = function () {
      var phone = !self.panel.hidden && window.matchMedia('(max-width: 600px)').matches;
      self.panel.style.top = phone ? view.offsetTop + 'px' : '';
      self.panel.style.height = phone ? view.height + 'px' : '';
      if (phone) self.log.scrollTop = self.log.scrollHeight;
    };
    view.addEventListener('resize', this.fitting);
    view.addEventListener('scroll', this.fitting);
    this.fitting();
  };

  Chat.prototype.close = function () {
    if (this.demo) return;
    this.panel.hidden = true;
    if (this.fitting) this.fitting();
    this.launcher.setAttribute('aria-expanded', 'false');
    this.launcher.setAttribute('aria-label', this.t('open'));
    this.launcher.focus();
  };

  // A slowly pulsing dot on the closed chat button: a reply or a suggestion is waiting.
  Chat.prototype.notify = function () {
    if (this.demo || !this.panel.hidden) return;
    this.launcher.classList.add('unread');
    this.launcher.setAttribute('aria-label', this.t('open_unread'));
  };

  // A suggestion prepared by the server (for example for the cart) is shown as a dot until the chat
  // is opened: each product once, at most three per browser session, never while the chat is open.
  Chat.prototype.planNudge = function () {
    var self = this, nudge = this.config.nudge;
    if (!this.nudgeable(nudge)) return;
    setTimeout(function () { self.offerNudge(nudge); }, Math.max(0, parseInt(nudge.delay, 10) || 4000));
  };

  Chat.prototype.nudgeable = function (nudge) {
    return !!nudge && typeof nudge.key === 'string' && typeof nudge.text === 'string' && !!nudge.text && nudges().indexOf(nudge.key) < 0 && nudges().length < MAX_NUDGES;
  };

  Chat.prototype.offerNudge = function (nudge) {
    if (!this.nudgeable(nudge) || this.pending || this.busy || !this.panel.hidden) return;
    markNudge(nudge.key);
    this.pending = nudge;
    this.hideTeaser();
    this.notify();
  };

  // While shopping: after a product is added to the cart without a page load (classic WooCommerce
  // or cart blocks), the shop is asked once for a product that completes the cart. Read only.
  Chat.prototype.watchCart = function () {
    var self = this, timer = null;
    if (this.demo || !this.config.live_nudge || !safeUrl(this.config.context, this.config.origin)) return;
    function changed() {
      clearTimeout(timer);
      timer = setTimeout(function () { self.liveNudge(); }, 1200);
    }
    document.body.addEventListener('wc-blocks_added_to_cart', changed);
    if (window.jQuery) window.jQuery(document.body).on('added_to_cart', changed);
  };

  Chat.prototype.liveNudge = function () {
    var self = this, url = safeUrl(this.config.context, this.config.origin);
    if (!url || !window.fetch || nudges().length >= MAX_NUDGES || this.pending || !this.panel.hidden) return;
    url += (url.indexOf('?') < 0 ? '?' : '&') + 'nudge=1';
    fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}}).then(function (response) {
      return response.ok ? response.json() : null;
    }).then(function (data) {
      if (data && typeof data === 'object' && data.nudge) self.offerNudge(data.nudge);
    }).catch(function () {});
  };

  // Page context (for example the cart) is read from this site with the visitor's own session
  // just before a message is sent; the server checks every product again.
  Chat.prototype.context = function () {
    var url = safeUrl(this.config.context, this.config.origin);
    if (!url || !window.fetch) return Promise.resolve(null);
    var load = fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}}).then(function (response) {
      return response.ok ? response.json() : null;
    }).then(function (data) {
      return data && typeof data === 'object' && !Array.isArray(data) ? data : null;
    }).catch(function () { return null; });
    var timeout = new Promise(function (resolve) { setTimeout(function () { resolve(null); }, 2500); });
    return Promise.race([load, timeout]);
  };

  Chat.prototype.welcome = function () {
    var self = this;
    this.add('assistant', this.config.greeting);
    var questions = Array.isArray(this.config.suggestions) ? this.config.suggestions.filter(function (q) { return typeof q === 'string' && q; }) : [];
    if (!questions.length) return;
    this.chips = el('div', {class: 'suggestions'});
    questions.forEach(function (question) {
      var chip = el('button', {type: 'button', class: 'suggestion', text: question});
      chip.addEventListener('click', function () {
        if (self.demo) return;
        self.input.value = question;
        self.submit();
      });
      self.chips.appendChild(chip);
    });
    this.log.appendChild(this.chips);
  };

  Chat.prototype.demoMessages = function () {
    this.welcome();
    if (this.chips) this.chips.classList.add('demo');
    this.add('user', this.t('demo_question'));
    this.add('assistant', this.t('demo_answer'), [{name: this.t('demo_product'), price: this.config.demoPrice || '', url: '', image: '', add_to_cart: null}]);
  };

  Chat.prototype.request = function (route, body) {
    body.lang = (navigator.language || '').slice(0, 2).toLowerCase();
    return fetch(this.config.rest + route, {method: 'POST', headers: {'Content-Type': 'application/json'}, credentials: 'omit', body: JSON.stringify(body)})
      .then(function (response) {
        return response.json().catch(function () { return {}; }).then(function (data) { data.httpStatus = response.status; return data; });
      });
  };

  Chat.prototype.loadCaptcha = function () {
    var key = this.config.captcha;
    if (!key || this.captchaReady) return this.captchaReady || Promise.resolve();
    this.captchaReady = new Promise(function (resolve, reject) {
      if (!document.getElementById('pmcai-recaptcha-style')) {
        var style = document.createElement('style');
        style.id = 'pmcai-recaptcha-style';
        style.textContent = '.grecaptcha-badge{visibility:hidden}';
        document.head.appendChild(style);
      }
      var script = document.createElement('script');
      script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key);
      script.async = true;
      script.onload = function () { window.grecaptcha.ready(resolve); };
      script.onerror = reject;
      document.head.appendChild(script);
    });
    return this.captchaReady;
  };

  Chat.prototype.captchaToken = function () {
    var key = this.config.captcha;
    if (!key) return Promise.resolve('');
    return this.loadCaptcha().then(function () { return window.grecaptcha.execute(key, {action: 'pmcai_chat'}); });
  };

  Chat.prototype.session = function () {
    var self = this;
    if (this.token) return Promise.resolve(this.token);
    return this.captchaToken().then(function (captcha) {
      return self.request('session', captcha ? {captcha: captcha} : {});
    }).then(function (data) {
      if (data.code === 'captcha') throw new Error('captcha');
      if (!data.token) throw new Error('session');
      self.token = data.token;
      storage('set', data.token);
      return data.token;
    });
  };

  Chat.prototype.restore = function () {
    var self = this;
    return this.request('history', {token: this.token}).then(function (data) {
      var messages = Array.isArray(data.messages) ? data.messages : [];
      if (!messages.length) self.welcome();
      messages.forEach(function (message) { self.add(message.role === 'user' ? 'user' : 'assistant', message.text, message.cards); });
    }).catch(function () { self.welcome(); });
  };

  Chat.prototype.submit = function () {
    var self = this;
    var text = this.input.value.trim();
    if (!text || this.busy || this.demo || this.closed) return;
    this.busy = true;
    if (this.chips) { this.chips.remove(); this.chips = null; }
    this.send.disabled = true;
    this.input.value = '';
    this.input.style.height = 'auto';
    this.add('user', text);
    var typing = this.add('assistant', this.t('typing'));
    typing.classList.add('typing');
    var nudge = this.nudgeKey;
    this.nudgeKey = null;
    var send = function () {
      return Promise.all([self.session(), self.context()]).then(function (values) {
        var body = {token: values[0], message: text};
        if (values[1]) body.context = values[1];
        if (nudge) body.nudge = nudge;
        return self.request('message', body);
      });
    };
    send().then(function (data) {
      if (data.code === 'captcha' && self.config.captcha) {
        storage('remove');
        self.token = null;
        return send();
      }
      return data;
    }).then(function (data) {
      typing.remove();
      if (data.ended) {
        self.add('system', data.text || self.t('ended'));
        storage('remove');
        self.token = null;
        self.closed = true;
        self.input.disabled = true;
        self.send.disabled = true;
        return;
      }
      self.add(data.status === 'ok' ? 'assistant' : 'system', data.text || self.t('error'), data.cards);
      self.notify();
      if (data.contact && self.contactButton) self.contactForm();
    }).catch(function (error) {
      typing.remove();
      self.add('system', self.t(error && error.message === 'captcha' ? 'captcha_failed' : 'error'));
      self.notify();
    }).then(function () {
      self.busy = false;
      if (self.closed) return;
      self.send.disabled = false;
      if (!touch()) self.input.focus();
    });
  };

  // Links to this site, plus the booking links the site itself uses on its buttons (for example Calendly).
  // Any other address the model writes stays plain text, so a reply can never become a link to a foreign site.
  function trustedUrl(url, links) {
    var clean = String(url || '').replace(/\/$/, '');
    for (var i = 0; i < (links || []).length; i++) {
      if (String(links[i]).replace(/\/$/, '') === clean && /^https:\/\//.test(clean)) return links[i];
    }
    return '';
  }

  Chat.prototype.add = function (role, text, cards) {
    var bubble = el('div', {class: 'message ' + role, dir: 'auto'});
    var origin = this.config.origin;
    var links = this.config.links || [];
    String(text || '').split('\n').forEach(function (line, index) {
      if (index) bubble.appendChild(document.createElement('br'));
      if (role !== 'assistant') {
        bubble.appendChild(document.createTextNode(line));
        return;
      }
      line.split(/(https?:\/\/[^\s<>"]+)/).forEach(function (part, i) {
        if (i % 2 === 0) {
          if (part) bubble.appendChild(document.createTextNode(part));
          return;
        }
        var tail = (part.match(/[.,;:!?)\]]+$/) || [''])[0];
        var raw = part.slice(0, part.length - tail.length);
        var url = safeUrl(raw, origin);
        var external = url ? '' : trustedUrl(raw, links);
        if (external) bubble.appendChild(el('a', {href: external, class: 'message-link', target: '_blank', rel: 'noopener noreferrer', text: external.replace(/^https?:\/\//, '').replace(/\/$/, '')}));
        else bubble.appendChild(url ? el('a', {href: url, class: 'message-link', text: url.replace(/^https?:\/\//, '').replace(/\/$/, '')}) : document.createTextNode(raw));
        if (tail) bubble.appendChild(document.createTextNode(tail));
      });
    });
    this.log.appendChild(bubble);
    var log = this.log;
    if (Array.isArray(cards) && cards.length) {
      var list = this.cards(cards);
      log.appendChild(list);
      list.querySelectorAll('img').forEach(function (img) { img.addEventListener('load', function () { log.scrollTop = log.scrollHeight; }); });
    }
    log.scrollTop = log.scrollHeight;
    return bubble;
  };

  Chat.prototype.cards = function (cards) {
    var self = this;
    var list = el('div', {class: 'cards'});
    cards.forEach(function (card) {
      var url = safeUrl(card.url, self.config.origin);
      var image = safeUrl(card.image, self.config.origin);
      var price = el('span', {class: 'price'});
      if (card.regular_price) price.appendChild(el('del', {text: card.regular_price}));
      price.appendChild(document.createTextNode((card.regular_price ? ' ' : '') + (card.price || '')));
      var view = url ? el('a', {href: url, class: 'card-link', text: self.t('view')}) : (self.demo ? el('span', {class: 'card-link', text: self.t('view')}) : null);
      var cart = safeUrl(card.add_to_cart, self.config.origin) ? el('a', {href: safeUrl(card.add_to_cart, self.config.origin), class: 'card-link primary', rel: 'nofollow', text: self.t('add_to_cart')}) : null;
      if (view) view.addEventListener('click', function () { self.track('click', card.id); });
      if (cart) cart.addEventListener('click', function () { self.track('cart', card.id); });
      var links = el('div', {class: 'card-links'}, [view, cart]);
      list.appendChild(el('article', {class: 'card'}, [
        image ? el('img', {src: image, alt: '', loading: 'lazy'}) : null,
        el('strong', {text: card.name || ''}), price, links
      ]));
    });
    return list;
  };

  Chat.prototype.track = function (action, product) {
    if (!this.config.events || !this.token || this.demo) return;
    var body = JSON.stringify({token: this.token, action: action, product: product});
    try {
      if (navigator.sendBeacon) navigator.sendBeacon(this.config.events, new Blob([body], {type: 'application/json'}));
      else fetch(this.config.events, {method: 'POST', headers: {'Content-Type': 'application/json'}, credentials: 'omit', keepalive: true, body: body});
    } catch (e) {}
  };

  Chat.prototype.contactForm = function () {
    if (this.log.querySelector('form.contact')) { this.log.querySelector('form.contact input').focus(); return; }
    var self = this;
    var fields = this.config.contact.fields;
    var inputs = {};
    var children = [el('p', {text: this.t('contact_intro')})];
    [['name', 'text', 'name'], ['email', 'email', 'email'], ['phone', 'tel', 'tel']].forEach(function (field) {
      if (fields.indexOf(field[0]) === -1) return;
      inputs[field[0]] = el('input', {type: field[1], autocomplete: field[2], maxlength: '100'});
      children.push(el('label', {}, [el('span', {text: self.t(field[0])}), inputs[field[0]]]));
    });
    inputs.message = el('textarea', {rows: '2', maxlength: '1000'});
    children.push(el('label', {}, [el('span', {text: self.t('message')}), inputs.message]));
    var consent = el('input', {type: 'checkbox'});
    children.push(el('label', {class: 'consent'}, [consent, el('span', {text: self.t('consent')})]));
    var status = el('p', {class: 'form-status', role: 'status'});
    children.push(el('button', {type: 'submit', class: 'button-primary', text: self.t('send_contact')}), status);
    var form = el('form', {class: 'contact'}, children);
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!consent.checked) { status.textContent = self.t('consent_required'); consent.focus(); return; }
      self.session().then(function (token) {
        var body = {token: token, consent: true};
        Object.keys(inputs).forEach(function (key) { body[key] = inputs[key].value; });
        return self.request('contact', body);
      }).then(function (data) {
        if (data.saved) { form.replaceWith(el('div', {class: 'message system', text: self.t('contact_saved')})); return; }
        status.textContent = self.t(data.code === 'email' ? 'invalid_email' : data.code === 'reachable' ? 'need_contact' : 'error');
      }).catch(function () { status.textContent = self.t('error'); });
    });
    this.log.appendChild(form);
    this.log.scrollTop = this.log.scrollHeight;
    var first = form.querySelector('input');
    if (first) first.focus();
  };

  Chat.prototype.confirmEnd = function () {
    var self = this;
    if (this.demo) return;
    var existing = this.log.querySelector('.confirm');
    if (existing) { existing.querySelector('button').focus(); return; }
    var yes = el('button', {type: 'button', class: 'button-primary', text: this.t('end_yes')});
    var no = el('button', {type: 'button', class: 'button-secondary', text: this.t('cancel')});
    var box = el('div', {class: 'confirm', role: 'alertdialog', 'aria-label': this.t('end_confirm')}, [el('p', {text: this.t('end_confirm')}), el('div', {class: 'confirm-actions'}, [yes, no])]);
    yes.addEventListener('click', function () { box.remove(); self.end(); });
    no.addEventListener('click', function () { box.remove(); self.endButton.focus(); });
    box.addEventListener('keydown', function (event) { if (event.key === 'Escape') { event.stopPropagation(); box.remove(); self.endButton.focus(); } });
    this.log.appendChild(box);
    this.log.scrollTop = this.log.scrollHeight;
    yes.focus();
  };

  Chat.prototype.end = function () {
    var self = this;
    if (this.demo) return;
    if (this.token) this.request('end', {token: this.token}).catch(function () {});
    storage('remove');
    this.token = null;
    this.closed = false;
    this.input.disabled = false;
    this.send.disabled = false;
    this.log.textContent = '';
    this.add('system', self.t('ended'));
    this.welcome();
  };

  window.PMChatAI = Chat;

  function boot() {
    var config = window.pmcaiChat;
    if (!config || document.getElementById('pmcai-chat')) return;
    var host = document.createElement('div');
    host.id = 'pmcai-chat';
    document.body.appendChild(host);
    new Chat(host, config, false);
  }
  if (window.pmcaiChat) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
  }
})();
