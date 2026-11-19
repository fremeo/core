<style>
	.fremeo-window { width: min(620px, 94vw); max-height: 85vh; padding: 0; overflow: hidden; }
	.fremeo-window-inner { display: flex; flex-direction: column; max-height: calc(85vh - 2px); }
	.fremeo-window-header, .fremeo-window-footer { flex-shrink: 0; padding: 8px 12px; background: var(--bs-tertiary-bg, #eee); }
	.fremeo-window-header { border-bottom: 1px solid var(--bs-border-color, #ccc); cursor: move; touch-action: none; user-select: none; }
	.fremeo-window-footer { border-top: 1px solid var(--bs-border-color, #ccc); }
	.fremeo-window-title { font-size: .9rem; margin: 0; }
	.fremeo-window-close { color: #fff; background: #c42b1c; border: 0; border-radius: 3px; padding: 2px 9px; font-size: 1rem; line-height: 1.25; }
	.fremeo-window-content { overflow-y: auto; min-height: 0; padding: 12px; }
</style>
<dialog id="{$windowId|escape}" class="fremeo-window border rounded" aria-labelledby="{$windowId|escape}-title">
	<div class="fremeo-window-inner">
		<header class="fremeo-window-header d-flex justify-content-between align-items-center gap-2">
			<h2 id="{$windowId|escape}-title" class="fremeo-window-title">{$windowTitle|escape}</h2>
			<button class="fremeo-window-close" type="button" aria-label="{$windowClose|escape}" title="{$windowClose|escape}" data-window-close>&#215;</button>
		</header>
		<div class="fremeo-window-content">{$windowContent nofilter}</div>
		<footer class="fremeo-window-footer d-flex justify-content-end gap-2">
			{if isset($windowActions)}{$windowActions nofilter}{else}
				{$windowOk|default:'' nofilter}{$windowCancel|default:'' nofilter}{$windowApply|default:'' nofilter}
			{/if}
		</footer>
	</div>
</dialog>
<script>
{literal}
(() => {
	const dialog = document.currentScript.previousElementSibling;
	const header = dialog.querySelector('.fremeo-window-header');
	let drag = null;
	dialog.querySelector('[data-window-close]').addEventListener('click', () => dialog.close());
	dialog.addEventListener('keydown', event => {
		if (event.key === 'Escape') {
			event.preventDefault();
			if (dialog.dispatchEvent(new Event('cancel', {cancelable: true}))) dialog.close();
		}
	});
	header.addEventListener('pointerdown', event => {
		if (event.button !== 0 || event.target.closest('button')) return;
		const rect = dialog.getBoundingClientRect();
		drag = { x: event.clientX - rect.left, y: event.clientY - rect.top };
		header.setPointerCapture(event.pointerId);
		event.preventDefault();
	});
	header.addEventListener('pointermove', event => {
		if (!drag) return;
		const rect = dialog.getBoundingClientRect();
		dialog.style.position = 'fixed';
		dialog.style.margin = '0';
		dialog.style.left = Math.max(0, Math.min(event.clientX - drag.x, window.innerWidth - rect.width)) + 'px';
		dialog.style.top = Math.max(0, Math.min(event.clientY - drag.y, window.innerHeight - rect.height)) + 'px';
	});
	['pointerup', 'pointercancel', 'lostpointercapture'].forEach(name => header.addEventListener(name, () => { drag = null; }));
})();
{/literal}
</script>
