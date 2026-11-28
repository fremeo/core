{function name=tree p=[]}
	{capture assign=treeExpandLabel}{i18n key="tree_expand"}{/capture}
	{capture assign=treeCollapseLabel}{i18n key="tree_collapse"}{/capture}
	{capture assign=treeMenuLabel}{i18n key="tree_menu"}{/capture}
	{$treeOptions = $p.options|default:[]}
	{$treeOptions.expandLabel = $treeOptions.expandLabel|default:$treeExpandLabel}
	{$treeOptions.collapseLabel = $treeOptions.collapseLabel|default:$treeCollapseLabel}
	{$treeOptions.menuLabel = $treeOptions.menuLabel|default:$treeMenuLabel}
	<div id="{$p.id|escape}" data-fremeo-tree="{json_encode(['nodes' => $p.nodes|default:[], 'options' => $treeOptions], 15)|escape}"></div>
{/function}

{include file="include/contextmenu.tpl"}
<style>
	.fremeo-tree, .fremeo-tree ul { margin: 0; padding: 0; list-style: none; }
	.fremeo-tree ul { padding-inline-start: 16px; }
	.fremeo-tree-row { display: flex; align-items: center; min-width: 0; border-radius: 5px; }
	.fremeo-tree-row:hover, .fremeo-tree-row[data-selected="true"] { background: var(--bs-secondary-bg, #e9ecef); }
	.fremeo-tree-row[data-drop="true"] { outline: 1px solid var(--bs-primary, #0d6efd); }
	.fremeo-tree-row button { padding: 3px 5px; border: 0; border-radius: 4px; color: inherit; background: transparent; font-size: .875rem; line-height: 1.35; }
	.fremeo-tree-row button:hover { background: var(--bs-tertiary-bg, #dee2e6); }
	.fremeo-tree-label { flex: 1; min-width: 0; text-align: left; overflow-wrap: anywhere; }
	.fremeo-tree-label i { margin-inline-end: 6px; }
	.fremeo-tree-toggle { width: 24px; flex: 0 0 24px; }
</style>
<script>
{literal}
(() => {
	if (!window.FremeoTree) {
	window.FremeoTree = {
		mount(root, nodes, options) {
			const expanded = new Set(options.expanded || []);
			let selected = options.selected;
			let dragged = null;
			const children = new Map();
			nodes.forEach(node => {
				const parent = node.parentId == null ? null : node.parentId;
				if (!children.has(parent)) children.set(parent, []);
				children.get(parent).push(node);
			});
			children.forEach(list => list.sort((a, b) => a.label.localeCompare(b.label, options.locale)));
			function dispatch(name, detail) {
				return root.dispatchEvent(new CustomEvent('fremeo-tree-' + name, {bubbles: true, cancelable: true, detail}));
			}
			function renderNodes(parent, container) {
				(children.get(parent) || []).forEach(node => {
					const li = document.createElement('li');
					li.setAttribute('role', 'treeitem');
					li.setAttribute('aria-selected', String(node.id === selected));
					const row = document.createElement('div');
					row.className = 'fremeo-tree-row';
					row.dataset.id = node.id;
					row.dataset.selected = String(node.id === selected);
					const hasChildren = (children.get(node.id) || []).length > 0;
					const toggle = document.createElement('button');
					toggle.type = 'button';
					toggle.className = 'fremeo-tree-toggle';
					toggle.textContent = hasChildren ? (expanded.has(node.id) ? '▾' : '▸') : '';
					toggle.disabled = !hasChildren;
					if (hasChildren) {
						li.setAttribute('aria-expanded', String(expanded.has(node.id)));
						toggle.setAttribute('aria-label', expanded.has(node.id) ? options.collapseLabel : options.expandLabel);
						toggle.addEventListener('click', () => {
							if (expanded.has(node.id)) expanded.delete(node.id); else expanded.add(node.id);
							render(node.id);
						});
					}
					const label = document.createElement('button');
					label.type = 'button';
					label.className = 'fremeo-tree-label';
					const icon = document.createElement('i');
					icon.className = expanded.has(node.id) ? 'fa-regular fa-folder-open' : 'fa-regular fa-folder';
					icon.setAttribute('aria-hidden', 'true');
					label.append(icon, document.createTextNode(node.label));
					label.addEventListener('click', () => {
						selected = node.id;
						root.querySelectorAll('.fremeo-tree-row').forEach(item => {
							const isSelected = item === row;
							item.dataset.selected = String(isSelected);
							item.parentElement.setAttribute('aria-selected', String(isSelected));
						});
						dispatch('select', {node});
					});
					label.addEventListener('keydown', event => {
						const visible = Array.from(root.querySelectorAll('.fremeo-tree-label')).filter(item => item.offsetParent !== null);
						const index = visible.indexOf(label);
						let target;
						if (event.key === 'ArrowDown') target = visible[index + 1];
						else if (event.key === 'ArrowUp') target = visible[index - 1];
						else if (event.key === 'Home') target = visible[0];
						else if (event.key === 'End') target = visible[visible.length - 1];
						else if (event.key === 'ArrowRight' && hasChildren) {
							if (!expanded.has(node.id)) {
								event.preventDefault();
								expanded.add(node.id);
								render(node.id, true);
								return;
							}
							else target = li.querySelector('ul .fremeo-tree-label');
						} else if (event.key === 'ArrowLeft') {
							if (hasChildren && expanded.has(node.id)) {
								event.preventDefault();
								expanded.delete(node.id);
								render(node.id, true);
								return;
							}
							const parentItem = li.parentElement.closest('li[role="treeitem"]');
							if (parentItem) target = parentItem.querySelector(':scope > .fremeo-tree-row .fremeo-tree-label');
						} else return;
						event.preventDefault();
						if (target) target.focus();
					});
					row.append(toggle, label);
					if (options.menu) {
						const button = document.createElement('button');
						button.type = 'button';
						button.textContent = '⋯';
						button.setAttribute('aria-label', options.menuLabel);
						button.setAttribute('aria-haspopup', 'menu');
						const open = event => {
							event.preventDefault();
							if (event.type === 'contextmenu') label.focus();
							window.FremeoContextMenu.open({
								items: options.menu(node),
								anchor: event.type === 'click' ? button : null,
								x: event.clientX, y: event.clientY,
								onAction: action => dispatch('action', {node, action})
							});
						};
						button.addEventListener('click', open);
						row.addEventListener('contextmenu', open);
						row.append(button);
					}
					if (options.draggable && options.draggable(node)) {
						row.draggable = true;
						row.addEventListener('dragstart', event => {
							dragged = node;
							event.dataTransfer.effectAllowed = 'move';
							event.dataTransfer.setData('text/plain', String(node.id));
						});
						row.addEventListener('dragend', () => {
							dragged = null;
							root.querySelectorAll('[data-drop]').forEach(item => item.removeAttribute('data-drop'));
						});
					}
					row.addEventListener('dragover', event => {
						if (!dragged || dragged.id === node.id) return;
						event.preventDefault();
						event.dataTransfer.dropEffect = 'move';
						row.dataset.drop = 'true';
					});
					row.addEventListener('dragleave', () => { row.removeAttribute('data-drop'); });
					row.addEventListener('drop', event => {
						if (!dragged || dragged.id === node.id) return;
						event.preventDefault();
						row.removeAttribute('data-drop');
						dispatch('move', {node: dragged, parent: node});
					});
					li.append(row);
					if (hasChildren) {
						const group = document.createElement('ul');
						group.setAttribute('role', 'group');
						group.hidden = !expanded.has(node.id);
						renderNodes(node.id, group);
						li.append(group);
					}
					container.append(li);
				});
			}
			function render(focusId, focusLabel) {
				root.replaceChildren();
				root.classList.add('fremeo-tree');
				root.setAttribute('role', 'tree');
				renderNodes(null, root);
				if (focusId != null) {
					const row = Array.from(root.querySelectorAll('.fremeo-tree-row')).find(item => item.dataset.id === String(focusId));
					if (row) row.querySelector(focusLabel ? '.fremeo-tree-label' : '.fremeo-tree-toggle').focus();
				}
			}
			render();
		}
	};
	}
	const initialize = () => document.querySelectorAll('[data-fremeo-tree]').forEach(root => {
		if (root.dataset.fremeoTreeInitialized) return;
		const config = JSON.parse(root.dataset.fremeoTree);
		const options = config.options;
		if (Array.isArray(options.menu)) {
			const items = options.menu;
			options.menu = () => items;
		}
		if (typeof options.draggable === 'boolean') {
			const draggable = options.draggable;
			options.draggable = () => draggable;
		}
		window.FremeoTree.mount(root, config.nodes, options);
		root.dataset.fremeoTreeInitialized = '1';
	});
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
	else initialize();
})();
{/literal}
</script>
