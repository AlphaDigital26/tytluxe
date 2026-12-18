// Moved from resources/views/pages/flight-review.blade.php
(function () {
  var alertContinue = document.getElementById('flrAlertContinue');
  if (alertContinue) {
    alertContinue.addEventListener('click', function () {
      document.getElementById('flrAlertOverlay').hidden = true;
    });
  }

  function bindToggle(btn, panel, onChange) {
    if (!btn || !panel) return;
    btn.addEventListener('click', function () {
      var open = panel.hidden;
      panel.hidden = !open;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (onChange) onChange(open);
    });
  }

  bindToggle(document.getElementById('flrRulesToggle'), document.getElementById('flrRules'), function (open) {
    document.getElementById('flrRulesIcon').textContent = open ? '−' : '+';
  });
  bindToggle(document.getElementById('flrTaxToggle'), document.getElementById('flrTaxBreakdown'));

  document.querySelectorAll('.flr-rules-block').forEach(function (block) {
    // Phones: the flight's card opens and closes on tap.
    var cardBtn = block.querySelector('.flr-rules-card-btn');
    if (cardBtn) {
      cardBtn.addEventListener('click', function () {
        var open = block.classList.toggle('open');
        cardBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }
    block.querySelectorAll('.flr-rules-tab').forEach(function (tab) {
      tab.addEventListener('click', function () {
        block.querySelectorAll('.flr-rules-tab').forEach(function (t) {
          t.classList.toggle('active', t === tab);
          t.setAttribute('aria-pressed', t === tab ? 'true' : 'false');
        });
        block.querySelectorAll('tbody[data-policy]').forEach(function (body) {
          body.hidden = body.dataset.policy !== tab.dataset.policy;
        });
      });
    });
  });
})();
