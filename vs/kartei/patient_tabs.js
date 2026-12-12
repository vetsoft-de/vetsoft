// Patienten-Umschalter: Pfeil-Buttons zum Scrollen, ein-/ausgeblendet je nach
// Scroll-Position (rechter Pfeil weg wenn am Ende, linker Pfeil weg wenn am
// Anfang, beide sichtbar mittendrin). Kein Bootstrap/jQuery noetig.
(function () {
	function setup(scrollEl, prevBtn, nextBtn) {
		function update() {
			var maxScroll = scrollEl.scrollWidth - scrollEl.clientWidth;
			prevBtn.hidden = scrollEl.scrollLeft <= 1;
			nextBtn.hidden = maxScroll <= 1 || scrollEl.scrollLeft >= maxScroll - 1;
		}
		prevBtn.addEventListener('click', function () {
			scrollEl.scrollBy({ left: -scrollEl.clientWidth * 0.6, behavior: 'smooth' });
		});
		nextBtn.addEventListener('click', function () {
			scrollEl.scrollBy({ left: scrollEl.clientWidth * 0.6, behavior: 'smooth' });
		});
		scrollEl.addEventListener('scroll', update);
		window.addEventListener('resize', update);

		// Nach einem Seitenwechsel (Klick auf einen Tab = normale Navigation,
		// kein AJAX) den aktiven Patienten sofort sichtbar halten, statt am
		// Zeilenanfang zu stehen und dessen Namen gar nicht mehr zu sehen.
		var activeTab = scrollEl.querySelector('.nav-link.active');
		if (activeTab) {
			activeTab.scrollIntoView({ inline: 'center', block: 'nearest' });
		}
		update();
	}

	document.addEventListener('DOMContentLoaded', function () {
		var scrollEl = document.getElementById('vs_patient_tabs');
		var prevBtn = document.getElementById('vs_patient_tabs_prev');
		var nextBtn = document.getElementById('vs_patient_tabs_next');
		if (scrollEl && prevBtn && nextBtn) setup(scrollEl, prevBtn, nextBtn);
	});
})();
