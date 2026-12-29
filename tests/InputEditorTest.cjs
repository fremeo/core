const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const template = fs.readFileSync(path.join(__dirname, '../system/template/include/input.tpl'), 'utf8');
const code = template.slice(template.indexOf('window.input_initialize = function(root)'), template.indexOf('{/literal}', template.indexOf('window.input_initialize = function(root)')));

function node() {
	const listeners = {};
	return {
		style: {}, dataset: {}, disabled: false, hidden: false,
		addEventListener(type, handler) { (listeners[type] ||= []).push(handler); },
		dispatchEvent(event) { for (const handler of listeners[event.type] || []) handler(event); },
		click() { if (!this.disabled) this.dispatchEvent({ type: 'click' }); },
		hasAttribute(name) { return name === 'data-editor-source-toggle' && this.sourceToggle; },
	};
}

function editor(value) {
	const body = node(), source = node(), frame = node(), toggle = node(), toolbarButton = node(), group = node(), note = node();
	toggle.sourceToggle = true;
	source.style.display = 'none';
	toggle.click = function() {
		const show = source.style.display === 'none';
		source.style.display = show ? 'block' : 'none';
		frame.style.display = show ? 'none' : '';
		group.style.display = show ? 'none' : '';
		this.dispatchEvent({ type: 'click' });
	};
	source.value = value;
	source.defaultValue = value;
	source.changed = false;
	source.addEventListener('input', () => { body.innerHTML = source.value.replaceAll('&&', '&amp;&amp;').replaceAll(' > ', ' &gt; '); });
	frame.contentDocument = { body };
	body.style = {};
	const element = node();
	element.querySelector = (selector) => ({ textarea: source, iframe: frame, '[data-editor-source-toggle]': toggle, '[data-editor-code-protected]': note })[selector];
	element.querySelectorAll = (selector) => ({
		'.wysiwyg-toolbar button:not([data-editor-source-toggle])': [toolbarButton],
		'.wysiwyg-toolbar button': [toolbarButton, toggle],
		'.Only4Editor': [group],
	})[selector];
	const root = {
		querySelectorAll: () => [element],
		querySelector: () => element,
	};
	const context = {
		window: {}, Event: class { constructor(type) { this.type = type; } },
		input_onmouseout: (field) => { field.changed = field.value !== field.defaultValue; },
		getComputedStyle: () => ({}), $: () => ({ find: () => ({ resizable() {} }) }),
	};
	vm.runInNewContext(code, context);
	context.window.input_initialize(root);
	return { body, source, frame, toggle, toolbarButton, group, note };
}

test('Smarty source and textarea survive repeated source and read-only preview switches', () => {
	const value = '{if $D.a && $D.b > 1}<textarea name="D[x]"></textarea>{/if}';
	const ui = editor(value);
	assert.equal(ui.source.style.display, 'block');
	assert.equal(ui.body.contentEditable, 'false');
	assert.equal(ui.toolbarButton.disabled, true);
	assert.equal(ui.note.hidden, false);
	for (let i = 0; i < 3; i++) {
		ui.toggle.click();
		ui.body.dispatchEvent({ type: 'input' });
		ui.toggle.click();
	}
	assert.equal(ui.source.value, value);
	assert.equal(ui.source.changed, false);
	ui.source.value += '<p>new</p>';
	ui.source.dispatchEvent({ type: 'input' });
	ui.toggle.click();
	ui.toggle.click();
	assert.equal(ui.source.value, value + '<p>new</p>');
});

test('code blocks and inline JavaScript are protected without blocking inline formatting', () => {
	for (const value of [
		'<script>const value = 1;</script>', '<STYLE>p { color: red }</STYLE>',
		'<button onclick="doSomething()">Go</button>', '<a href="javascript:run()">Go</a>',
		'{* comment *}', '{include file="x.tpl"}', '{$value}', '{time()}',
	]) {
		const ui = editor(value);
		assert.equal(ui.body.contentEditable, 'false', value);
		assert.equal(ui.source.style.display, 'block', value);
	}
	const html = editor('<p style="color: red">Normal</p>');
	assert.equal(html.body.contentEditable, 'true');
	assert.equal(html.toolbarButton.disabled, false);
	assert.equal(html.note.hidden, true);
});

test('unchanged toolbar clicks do not serialize the preview and real HTML edits still sync', () => {
	const ui = editor('<p style="color: red">Normal</p>');
	ui.toggle.click();
	ui.toggle.click();
	ui.toolbarButton.click();
	assert.equal(ui.source.value, '<p style="color: red">Normal</p>');
	assert.equal(ui.source.changed, false);
	ui.body.innerHTML = '<p style="color: red"><b>Changed</b></p>';
	ui.body.dispatchEvent({ type: 'input' });
	assert.equal(ui.source.value, '<p style="color: red"><b>Changed</b></p>');
	assert.equal(ui.source.changed, true);
});

test('adding or removing code in source updates protection independently for each editor', () => {
	const de = editor('{if $D.a && $D.b > 1}DE{/if}');
	const it = editor('<p>Italiano</p>');
	it.source.value = '<script>run()</script>';
	it.source.dispatchEvent({ type: 'input' });
	assert.equal(it.body.contentEditable, 'false');
	assert.equal(it.source.style.display, 'block');
	assert.equal(de.source.value, '{if $D.a && $D.b > 1}DE{/if}');
	assert.equal(de.source.changed, false);
	it.source.value = '<p style="color:red">Italiano</p>';
	it.source.dispatchEvent({ type: 'input' });
	assert.equal(it.body.contentEditable, 'true');
	assert.equal(it.toolbarButton.disabled, false);
});
