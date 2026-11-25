(function () {
  document.querySelectorAll('.pmcai-history').forEach(function (form) {
    var all = form.querySelector('.pmcai-select-all');
    var boxes = form.querySelectorAll('input[name="conversations[]"]');
    var bulk = form.querySelector('.pmcai-delete-selected');
    var sync = function () {
      var checked = form.querySelectorAll('input[name="conversations[]"]:checked').length;
      if (bulk) bulk.disabled = checked === 0;
      if (all) {
        all.checked = checked > 0 && checked === boxes.length;
        all.indeterminate = checked > 0 && checked < boxes.length;
      }
    };
    if (all) all.addEventListener('change', function () {
      boxes.forEach(function (box) { box.checked = all.checked; });
      sync();
    });
    boxes.forEach(function (box) { box.addEventListener('change', sync); });
    sync();
  });
  document.addEventListener('submit', function (event) {
    var button = event.submitter;
    var text = (button && button.getAttribute('data-pmcai-confirm')) || event.target.getAttribute('data-pmcai-confirm');
    if (text && !window.confirm(text)) event.preventDefault();
  });
})();
