document.addEventListener("DOMContentLoaded", function () {
	let busy = false;
	let contentUrl = window.location.href;
	const loadContent = function (href) {
		if (busy) return;
		const content = document.querySelector(".content-wrapper");
		const ok = document.getElementById("workspace-action-ok");
		const cancel = document.getElementById("workspace-action-cancel");
		const messages = document.getElementById("workspace-action-messages").dataset;
		const url = new URL(href, window.location.href);
		const requestUrl = new URL(url);
		requestUrl.searchParams.set("R[WorkspaceFragment]", "1");
		busy = true;
		content.inert = true;
		ok.disabled = cancel.disabled = true;
		$.ajax({ url: requestUrl.href, dataType: "html" }).done(function (response) {
			const page = new DOMParser().parseFromString(response, "text/html");
			const fragment = page.querySelector(".content-wrapper[data-workspace-fragment]");
			if (!fragment) {
				wp.modal.open(messages.loadError, messages.ok);
				return;
			}
			contentUrl = url.href;
			document.getElementById("workspace-action-extra").replaceChildren();
			if (window.FremeoContextMenu) window.FremeoContextMenu.close();
			$(content).empty();
			content.append(...fragment.childNodes);
			content.querySelectorAll("form").forEach(function (form) {
				if (!form.hasAttribute("action") || !form.getAttribute("action")) form.action = contentUrl;
			});
			content.querySelectorAll("script").forEach(function (script) {
				if (script.type && script.type !== "text/javascript" && script.type !== "application/javascript") return;
				const executable = document.createElement("script");
				executable.textContent = script.textContent;
				script.replaceWith(executable);
			});
			if (window.input_initializeForms) window.input_initializeForms(content);
			initializeActions();
			ok.classList.replace("btn-danger", "btn-primary");
		}).fail(function () {
			wp.modal.open(messages.loadError, messages.ok);
		}).always(function () {
			busy = false;
			content.inert = false;
			ok.disabled = cancel.disabled = false;
		});
	};
	const initializeActions = function () {
		const form = document.querySelector("form#save");
		const actions = document.getElementById("workspace-action-buttons");
		if (actions) actions.classList.replace(form ? "d-none" : "d-flex", form ? "d-flex" : "d-none");
		if (form && actions) {
			if (form.dataset.workspaceSaveInitialized) return;
			form.dataset.workspaceSaveInitialized = "1";
			const ok = document.getElementById("workspace-action-ok");
			const cancel = document.getElementById("workspace-action-cancel");
			const messages = document.getElementById("workspace-action-messages").dataset;
			const content = document.querySelector(".content-wrapper");
			let disabledBeforeSubmit;
			cancel.onclick = function () { loadContent(contentUrl); };
			form.addEventListener("submit", function () {
				disabledBeforeSubmit = new Map(Array.from(form.querySelectorAll("input, select, textarea"), element => [element, element.disabled]));
			}, true);
			form.addEventListener("submit", function (event) {
				if (event.defaultPrevented) return;
				event.preventDefault();
				if (busy) {
					disabledBeforeSubmit.forEach((disabled, element) => { element.disabled = disabled; });
					return;
				}
				busy = true;
				ok.classList.replace("btn-primary", "btn-danger");
				ok.disabled = true;
				cancel.disabled = true;
				content.inert = true;
				const data = new FormData(form, event.submitter || undefined);
				const submitted = Array.from(form.querySelectorAll("input, select, textarea"))
					.filter(element => !element.disabled)
					.map(element => ({ element, value: element.value, checked: element.checked }));
				disabledBeforeSubmit.forEach((disabled, element) => { element.disabled = disabled; });
				$.ajax({
					url: form.action,
					method: form.method || "GET",
					data: data,
					processData: false,
					contentType: false
				}).done(function (response) {
					const page = new DOMParser().parseFromString(response, "text/html");
					const error = page.querySelector(".alert-danger:not([hidden])");
					if (error || !page.querySelector("form#save")) {
						wp.modal.open(error && error.textContent.trim() || messages.error, messages.ok);
						return;
					}
					submitted.forEach(function (snapshot) {
						const element = snapshot.element;
						if (element.type === "checkbox" || element.type === "radio") {
							element.defaultChecked = snapshot.checked;
							const hidden = element.previousElementSibling;
							if (element.type === "checkbox" && hidden && hidden.type === "hidden"
								&& hidden.hasAttribute("ischanged") && element.getAttribute("onchange")?.includes(hidden.id)) {
								const savedHidden = submitted.find(item => item.element === hidden);
								if (savedHidden) {
									hidden.defaultValue = savedHidden.value;
									window.input_onmouseout(hidden);
								}
							}
						} else if (element.type !== "hidden" && element.type !== "file" && element.hasAttribute("ischanged")) {
							element.defaultValue = snapshot.value;
						} else return;
						if (element.hasAttribute("ischanged")) window.input_onmouseout(element);
					});
					form.dispatchEvent(new CustomEvent("workspace-save-success"));
					ok.classList.replace("btn-danger", "btn-primary");
				}).fail(function (xhr) {
					const page = new DOMParser().parseFromString(xhr.responseText || "", "text/html");
					const error = page.querySelector(".alert-danger:not([hidden])");
					wp.modal.open(error && error.textContent.trim() || messages.error, messages.ok);
				}).always(function () {
					busy = false;
					ok.disabled = false;
					cancel.disabled = false;
					content.inert = false;
				});
			});
		}
	};
	window.addEventListener("load", initializeActions);
	document.addEventListener("click", function (event) {
		const link = event.target.closest("a[data-workspace-ajax]");
		if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
		event.preventDefault();
		loadContent(link.href);
	});
});
