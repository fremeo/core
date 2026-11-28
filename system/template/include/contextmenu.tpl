{function name=menu p=[]}
	{if $p.type == 'contextmenu'}
		{capture assign=menuLabel}{i18n key="contextmenu_open"}{/capture}
		<button type="button" id="{$p.id|escape}" aria-haspopup="menu" aria-label="{$p.label|default:$menuLabel|escape}" data-fremeo-menu="{json_encode(['items' => $p.items|default:[], 'target' => $p.target|default:''], 15)|escape}">{$p.label|default:'…'|escape}</button>
	{/if}
{/function}

<style>
	.fremeo-contextmenu { position: fixed; z-index: 1100; min-width: 11rem; max-width: min(22rem, 95vw); max-height: 90vh; overflow-y: auto; padding: 4px; border: 1px solid var(--bs-border-color, #ccc); border-radius: 8px; background: var(--bs-body-bg, #fff); color: var(--bs-body-color, #212529); box-shadow: 0 6px 20px rgba(0,0,0,.18); }
	.fremeo-contextmenu button { display: block; width: 100%; padding: 5px 10px; text-align: left; color: inherit; background: transparent; border: 0; border-radius: 4px; font-size: .875rem; }
	.fremeo-contextmenu button:not(:disabled):hover, .fremeo-contextmenu button:focus-visible { background: var(--bs-secondary-bg, #e9ecef); outline: none; }
	.fremeo-contextmenu button:disabled { opacity: .5; }
</style>
<script>
{literal}
(() => {
	if (!window.FremeoContextMenu) {
	let current = null;
	function close(restoreFocus) {
		if (!current) return;
		const previous = current;
		current = null;
		previous.menu.remove();
		document.removeEventListener('pointerdown', outside, true);
		document.removeEventListener('keydown', keys, true);
		window.removeEventListener('resize', dismiss);
		window.removeEventListener('scroll', dismiss, true);
		if (restoreFocus && previous.focus && previous.focus.isConnected) previous.focus.focus();
	}
	function dismiss(event) {
		if (!current || (event.type === 'scroll' && current.menu.contains(event.target))) return;
		close(false);
	}
	function outside(event) {
		if (current && !current.menu.contains(event.target)) close(false);
	}
	function keys(event) {
		if (!current) return;
		if (event.key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			close(true);
			return;
		}
		const buttons = Array.from(current.menu.querySelectorAll('button:not(:disabled)'));
		if (!buttons.length) return;
		const index = buttons.indexOf(document.activeElement);
		let next;
		if (event.key === 'ArrowDown') next = (index + 1) % buttons.length;
		else if (event.key === 'ArrowUp') next = (index - 1 + buttons.length) % buttons.length;
		else if (event.key === 'Home') next = 0;
		else if (event.key === 'End') next = buttons.length - 1;
		else if (event.key === 'Tab') { close(false); return; }
		else return;
		event.preventDefault();
		buttons[next].focus();
	}
	window.FremeoContextMenu = {
		open({items, x, y, anchor, onAction}) {
			close(false);
			const focus = anchor || document.activeElement;
			const menu = document.createElement('div');
			menu.className = 'fremeo-contextmenu';
			menu.setAttribute('role', 'menu');
			items.forEach(item => {
				const button = document.createElement('button');
				button.type = 'button';
				button.setAttribute('role', 'menuitem');
				button.textContent = item.label;
				button.disabled = !!item.disabled;
				button.addEventListener('click', () => {
					close(true);
					onAction(item.id);
				});
				menu.append(button);
			});
			document.body.append(menu);
			const rect = anchor ? anchor.getBoundingClientRect() : null;
			const left = rect ? rect.left : x;
			const top = rect ? rect.bottom : y;
			const size = menu.getBoundingClientRect();
			menu.style.left = Math.floor(Math.max(0, Math.min(left, window.innerWidth - size.width))) + 'px';
			menu.style.top = Math.floor(Math.max(0, Math.min(top, window.innerHeight - size.height))) + 'px';
			current = {menu, focus};
			document.addEventListener('pointerdown', outside, true);
			document.addEventListener('keydown', keys, true);
			window.addEventListener('resize', dismiss);
			window.addEventListener('scroll', dismiss, true);
			const first = menu.querySelector('button:not(:disabled)');
			if (first) first.focus();
		},
		close
	};
	}
	const initialize = () => document.querySelectorAll('[data-fremeo-menu]').forEach(button => {
		if (button.dataset.fremeoMenuInitialized) return;
		const config = JSON.parse(button.dataset.fremeoMenu);
		const open = event => {
			event.preventDefault();
			window.FremeoContextMenu.open({
				items: config.items,
				anchor: event.type === 'click' ? button : null,
				x: event.clientX,
				y: event.clientY,
				onAction: action => button.dispatchEvent(new CustomEvent('fremeo-menu-action', {
					bubbles: true, detail: {action}
				}))
			});
		};
		button.addEventListener('click', open);
		button.addEventListener('contextmenu', open);
		if (config.target) {
			const target = document.getElementById(config.target);
			if (target) target.addEventListener('contextmenu', open);
			else console.error('FremeoContextMenu: target not found:', config.target);
		}
		button.dataset.fremeoMenuInitialized = '1';
	});
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
	else initialize();
})();
{/literal}
</script>
