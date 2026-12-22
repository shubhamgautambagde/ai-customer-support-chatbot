// Progressive enhancement only; all flows work without JS.
document.querySelectorAll('textarea[readonly]').forEach(function (t) {
  t.addEventListener('click', function () { t.select(); });
});
