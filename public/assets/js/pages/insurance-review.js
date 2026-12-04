// Travel insurance traveller details (pages/insurance-review).

// Pick a saved traveller (same date of birth): fills title, name, gender and passport.
document.querySelectorAll('.it-saved').forEach(function (sel) {
  sel.addEventListener('change', function () {
    var o = sel.selectedOptions[0];
    if (!o || !o.value) return;
    var i = sel.dataset.index;
    var set = function (id, value) { var el = document.getElementById(id + i); if (el && value) el.value = value; };
    set('itTitle', o.dataset.title);
    set('itFirst', o.dataset.first);
    set('itLast', o.dataset.last);
    set('itGender', o.dataset.gender);
    set('itPassport', o.dataset.passport);
  });
});

document.getElementById('insBookForm').addEventListener('submit', function () {
  var b = this.querySelector('.br-submit');
  setTimeout(function () { b.disabled = true; b.textContent = 'Please wait…'; }, 0);
});
