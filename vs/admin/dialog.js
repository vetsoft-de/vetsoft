/*
 *      dialog.js
 *          Vanilla-JS confirm dialog on top of Bootstrap 5 modals,
 *          replacing the former bootstrap3-dialog/BootstrapDialog usage.
 */

function showConfirmDialog(options) {
	var modalEl = document.createElement('div');
	modalEl.className = 'modal fade';
	modalEl.tabIndex = -1;

	var buttonsHtml = (options.buttons || []).map(function (btn, i) {
		var cls = btn.cssClass || 'btn-secondary';
		return '<button type="button" class="btn ' + cls + '" data-index="' + i + '">' + btn.label + '</button>';
	}).join('');

	modalEl.innerHTML =
		'<div class="modal-dialog">' +
			'<div class="modal-content">' +
				'<div class="modal-header">' +
					'<div class="modal-title">' + options.title + '</div>' +
					'<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>' +
				'</div>' +
				'<div class="modal-body">' + options.message + '</div>' +
				'<div class="modal-footer">' + buttonsHtml + '</div>' +
			'</div>' +
		'</div>';

	document.body.appendChild(modalEl);

	var modal = new bootstrap.Modal(modalEl);
	var dialogItself = {
		close: function () { modal.hide(); }
	};

	modalEl.querySelectorAll('.modal-footer button[data-index]').forEach(function (btnEl) {
		var btn = options.buttons[parseInt(btnEl.getAttribute('data-index'), 10)];
		btnEl.addEventListener('click', function () {
			if (btn.action) btn.action(dialogItself);
		});
	});

	modalEl.addEventListener('hidden.bs.modal', function () {
		modalEl.remove();
	});

	modal.show();
	return dialogItself;
}
