wp.modal = wp.modal || {};

wp.modal.open = function (message, okLabel) {
	const dialog = document.createElement('dialog');
	const text = document.createElement('p');
	const button = document.createElement('button');
	dialog.className = 'border rounded p-3';
	text.textContent = message;
	button.type = 'button';
	button.className = 'btn btn-primary btn-sm';
	button.textContent = okLabel;
	button.addEventListener('click', () => dialog.close());
	dialog.addEventListener('cancel', event => event.preventDefault());
	dialog.addEventListener('close', () => dialog.remove());
	dialog.append(text, button);
	document.body.append(dialog);
	dialog.showModal();
	button.focus();
};
