(function () {
  var initialized = new WeakSet();
  document.addEventListener('focus', function (e) {
    if (!e.target.matches || !e.target.matches('#bs_datepicker')) return;
    if (initialized.has(e.target)) return;
    initialized.add(e.target);
    new Datepicker(e.target, {
      language: 'de',
      todayHighlight: true,
      format: 'dd.mm.yyyy',
      minDate: '01.01.2000',
      maxDate: '31.12.2050',
      buttonClass: 'btn'
    });
  }, true);
})();
