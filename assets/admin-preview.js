(function () {
  'use strict';
  var box = document.querySelector('[data-pmcai-preview]');
  if (!box || !window.PMChatAI || !window.pmcaiPreview) return;
  var host = document.createElement('div');
  box.appendChild(host);
  var chat = new window.PMChatAI(host, window.pmcaiPreview, true);
  chat.wrapper.classList.add('preview');
  var form = box.closest('form') || document;
  function value(name, fallback) {
    var field = form.querySelector('[name="' + name + '"]');
    if (!field) return fallback;
    if (field.type === 'checkbox') return field.checked;
    if (field.type === 'radio') {
      var checked = form.querySelector('[name="' + name + '"]:checked');
      return checked ? checked.value : fallback;
    }
    return field.value || fallback;
  }
  form.addEventListener('input', function (event) {
    if (event.target && event.target.name === 'suggestions[]') {
      var values = [].slice.call(form.querySelectorAll('[name="suggestions[]"]')).map(function (f) { return f.value.trim(); }).filter(Boolean);
      chat.config.suggestions = values;
      chat.log.textContent = '';
      chat.demoMessages();
    }
  });
  function update() {
    var base = window.pmcaiPreview.appearance;
    chat.apply({
      color: value('color', base.color),
      position: value('position', base.position),
      side: value('offset_side', base.side),
      bottom: value('offset_bottom', base.bottom),
      shadow: value('shadow', base.shadow),
      theme: value('theme', base.theme),
      corners: value('corners', base.corners),
      font: value('font', base.font),
      entrance: value('entrance', base.entrance),
      teaser: value('teaser', base.teaser),
      teaser_text: value('teaser_text', '') || '',
      teaser_hide: 0,
      name: value('advisor_name', '') || base.name,
      layer: base.layer,
      // Fields added by extensions (for example a template or a button icon) follow the form too.
      template: value('template', base.template),
      icon: form.querySelector('[name="icon"]') ? value('icon', '') : base.icon
    });
    chat.wrapper.classList.add('preview');
  }
  form.addEventListener('input', update);
  form.addEventListener('change', update);
  document.querySelectorAll('[data-pmcai-device]').forEach(function (button) {
    button.addEventListener('click', function () {
      var mobile = button.getAttribute('data-pmcai-device') === 'mobile';
      box.classList.toggle('is-mobile', mobile);
      chat.wrapper.classList.toggle('mobile', mobile);
      document.querySelectorAll('[data-pmcai-device]').forEach(function (other) { other.setAttribute('aria-pressed', String(other === button)); });
    });
  });
  update();
})();
