(function () {
  'use strict';
  // Show / Hide for masked key fields; without JavaScript the fields stay masked and the button stays hidden.
  document.querySelectorAll('[data-pmcai-reveal]').forEach(function (button) {
    var input = button.parentNode.querySelector('input');
    if (!input) return;
    button.hidden = false;
    button.addEventListener('click', function (event) {
      event.preventDefault();
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.textContent = button.getAttribute(show ? 'data-hide' : 'data-show');
      button.setAttribute('aria-pressed', String(show));
    });
  });
  // Test chat: Enter sends, Shift+Enter adds a line; a second send while the first is waiting is ignored.
  // The message is shown at once with a typing indicator and the reply replaces the conversation in place,
  // without reloading the whole admin page; if that fails, the form is sent the classic way.
  function bindTestChat(form) {
    var field = form.querySelector('textarea[name="message"]');
    var button = form.querySelector('button[type="submit"]');
    var sending = false;
    if (field) {
      field.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
        event.preventDefault();
        if (field.value.trim() === '') return;
        if (typeof form.requestSubmit === 'function') form.requestSubmit(); else if (!sending) { sending = true; form.submit(); }
      });
      // After a reply the page reloads; keep the cursor in the message field so the conversation can go on.
      field.focus({ preventScroll: false });
    }
    var transcript = document.querySelector('.pmcai-transcript');
    if (transcript) transcript.scrollTop = transcript.scrollHeight;
    form.addEventListener('submit', function (event) {
      if (sending) { event.preventDefault(); return; }
      sending = true;
      if (button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); }
      if (field) field.readOnly = true;
      var card = form.closest('.pmcai-card');
      if (!card || !window.fetch || !window.DOMParser || !transcript || !field) return;
      event.preventDefault();
      var data = new FormData(form);
      var mine = document.createElement('div');
      mine.className = 'pmcai-bubble is-user';
      mine.textContent = field.value;
      var typing = document.createElement('div');
      typing.className = 'pmcai-bubble is-assistant pmcai-typing';
      typing.setAttribute('aria-label', '…');
      typing.innerHTML = '<i></i><i></i><i></i>';
      transcript.appendChild(mine);
      transcript.appendChild(typing);
      transcript.scrollTop = transcript.scrollHeight;
      // The form has a hidden field named "action", so form.action is that field, not the address.
      fetch(form.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin' }).then(function (response) {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.text();
      }).then(function (html) {
        var next = new DOMParser().parseFromString(html, 'text/html').querySelector('.pmcai-card form[data-pmcai-test-chat]');
        next = next && next.closest('.pmcai-card');
        if (!next) throw new Error('no card in ' + (new DOMParser().parseFromString(html, 'text/html').title || html.slice(0, 120)));
        card.replaceWith(next);
        var fresh = next.querySelector('form[data-pmcai-test-chat]');
        if (fresh) bindTestChat(fresh);
      }).catch(function (error) {
        if (window.console) console.warn('PMS Chat AI test chat: ' + (error && error.message));
        // Fall back to a normal page load so the message is never lost.
        HTMLFormElement.prototype.submit.call(form);
      });
    });
  }
  document.querySelectorAll('form[data-pmcai-test-chat]').forEach(bindTestChat);
})();
