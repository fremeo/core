const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../system/template/theme/basic/js/workspace.js'), 'utf8');

function setup(hasForm = true) {
	const listeners = {};
	const documentListeners = {};
	const classes = values => ({
		values: new Set(values),
		replace(from, to) { if (this.values.delete(from)) this.values.add(to); },
		contains(value) { return this.values.has(value); },
	});
	const actions = { classList: classes(['d-none']) };
	const ok = { classList: classes(['btn-primary']), disabled: false };
	const cancel = { disabled: false, addEventListener(event, fn) { this[event] = fn; } };
	const content = {
		inert: false,
		append() { hasForm = true; },
		querySelectorAll(selector) { return selector === 'form' ? [form] : []; },
	};
	const controls = [];
	const form = {
		action: '/save', method: 'post',
		dataset: {},
		hasAttribute() { return false; },
		addEventListener(event, fn, capture) { (listeners[event] ||= []).push({ fn, capture: !!capture }); },
		querySelectorAll() { return controls; },
		dispatchEvent(event) { (listeners[event.type] || []).forEach(item => item.fn(event)); },
		submit() {
			const event = { type: 'submit', defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
			(listeners.submit || []).filter(item => item.capture).forEach(item => item.fn(event));
			controls.forEach(element => {
				if (element.getAttribute('ischanged') === '0' || element.getAttribute('ischanged') === '') element.disabled = true;
			});
			(listeners.submit || []).filter(item => !item.capture).forEach(item => item.fn(event));
		},
	};
	const elements = {
		'workspace-action-buttons': actions, 'workspace-action-ok': ok, 'workspace-action-cancel': cancel,
		'workspace-action-messages': { dataset: { error: 'Error', loadError: 'Load error', ok: 'OK' } },
		'workspace-action-extra': { replaceChildren() {} },
	};
	const document = {
		addEventListener(event, fn) {
			if (event === 'DOMContentLoaded') fn();
			else documentListeners[event] = fn;
		},
		querySelector(selector) { return selector === 'form#save' ? (hasForm ? form : null) : content; },
		getElementById(id) { return elements[id] || null; },
	};
	const window = {
		location: { hash: '', href: 'http://localhost/?R[Page]=workspace__test', reload() { throw new Error('Unexpected full reload'); } },
		addEventListener(event, fn) { if (event === 'load') fn(); },
		input_onmouseout(element) {
			element.attributes.ischanged = String(element.value !== element.defaultValue ? 1 : 0);
		},
	};
	const requests = [], errors = [];
	function $() { return { empty() {} }; }
	$.ajax = function (options) {
			const handlers = {};
			requests.push({ options, handlers });
			const request = {
				done(fn) { handlers.done = fn; return request; },
				fail(fn) { handlers.fail = fn; return request; },
				always(fn) { handlers.always = fn; return request; },
			};
			return request;
	};
	class FormData {
		constructor() { this.entries = controls.filter(item => !item.disabled && item.name).map(item => [item.name, item.value]); }
	}
	class DOMParser {
		parseFromString(html) {
			return { querySelector(selector) {
				if (selector === '.content-wrapper[data-workspace-fragment]') return html === 'fragment' ? { childNodes: [] } : null;
				if (selector === 'form#save') return html.includes('id="save"') ? {} : null;
				if (selector === '.alert-danger:not([hidden])') return html === 'error' ? { textContent: ' Fachfehler ' } : null;
			} };
		}
	}
	vm.runInNewContext(source, {
		document, window, $, FormData, DOMParser, URL,
		CustomEvent: class { constructor(type) { this.type = type; } },
		wp: { modal: { open(message) { errors.push(message); } } },
	});
	return { actions, ok, cancel, content, form, controls, requests, errors, documentListeners, window };
}

function input(name, value, changed, disabled = false) {
	return {
		name, value, defaultValue: value, disabled, type: 'text',
		attributes: changed === null ? {} : { ischanged: changed },
		hasAttribute(name) { return Object.hasOwn(this.attributes, name); },
		getAttribute(name) { return this.attributes[name] ?? null; },
	};
}

test('actions remain hidden without a save form', () => {
	assert.equal(setup(false).actions.classList.contains('d-none'), true);
});

test('save sends changed fields, preserves disabled states and allows retry', () => {
	const ui = setup();
	const action = input('action', 'save', null);
	const changed = input('title', 'old', '1');
	const unchanged = input('unchanged', 'same', '0');
	const disabled = input('disabled', 'value', '0', true);
	changed.value = 'new';
	ui.controls.push(action, changed, unchanged, disabled);
	ui.form.submit();
	assert.equal(ui.actions.classList.contains('d-flex'), true);
	assert.equal(ui.ok.classList.contains('btn-danger'), true);
	assert.equal(ui.content.inert, true);
	assert.deepEqual(ui.requests[0].options.data.entries, [['action', 'save'], ['title', 'new']]);
	assert.equal(unchanged.disabled, false);
	assert.equal(disabled.disabled, true);
	ui.requests[0].handlers.fail({ responseText: 'error' });
	ui.requests[0].handlers.always();
	assert.deepEqual(ui.errors, ['Fachfehler']);
	assert.equal(ui.ok.classList.contains('btn-danger'), true);
	assert.equal(ui.ok.disabled, false);
	assert.equal(ui.content.inert, false);
	ui.form.submit();
	ui.requests[1].handlers.done('<form id="save"></form>');
	ui.requests[1].handlers.always();
	assert.equal(ui.ok.classList.contains('btn-primary'), true);
	assert.equal(changed.defaultValue, 'new');
	assert.equal(changed.attributes.ischanged, '0');
	changed.value = 'old';
	windowChange(changed);
	ui.form.submit();
	assert.deepEqual(ui.requests[2].options.data.entries, [['action', 'save'], ['title', 'old']]);
});

function windowChange(element) {
	element.attributes.ischanged = String(element.value !== element.defaultValue ? 1 : 0);
}

test('login response is not a successful save', () => {
	const ui = setup();
	ui.form.submit();
	ui.requests[0].handlers.done('<form id="login"></form>');
	ui.requests[0].handlers.always();
	assert.deepEqual(ui.errors, ['Error']);
	assert.equal(ui.ok.classList.contains('btn-danger'), true);
});

test('checkbox changes remain sendable after saving and reverting', () => {
	const ui = setup();
	const hidden = input('active', '0', '0');
	hidden.id = 'activeField';
	hidden.type = 'hidden';
	const checkbox = input('', 'on', null);
	checkbox.type = 'checkbox';
	checkbox.checked = false;
	checkbox.defaultChecked = false;
	checkbox.previousElementSibling = hidden;
	checkbox.attributes.onchange = "document.getElementById('activeField')";
	ui.controls.push(hidden, checkbox);
	checkbox.checked = true;
	hidden.value = '1';
	hidden.attributes.ischanged = '1';
	ui.form.submit();
	assert.deepEqual(ui.requests[0].options.data.entries, [['active', '1']]);
	ui.requests[0].handlers.done('<form id="save"></form>');
	ui.requests[0].handlers.always();
	assert.equal(checkbox.defaultChecked, true);
	assert.equal(hidden.attributes.ischanged, '0');
	checkbox.checked = false;
	hidden.value = '0';
	hidden.attributes.ischanged = String(checkbox.checked !== checkbox.defaultChecked ? 1 : 0);
	ui.form.submit();
	assert.deepEqual(ui.requests[1].options.data.entries, [['active', '0']]);
});

test('cancel requests the current page as a fragment without a full reload', () => {
	const ui = setup();
	ui.cancel.onclick();
	const url = new URL(ui.requests[0].options.url);
	assert.equal(url.searchParams.get('R[Page]'), 'workspace__test');
	assert.equal(url.searchParams.get('R[WorkspaceFragment]'), '1');
	assert.equal(ui.content.inert, true);
	assert.equal(ui.cancel.disabled, true);
	ui.requests[0].handlers.fail();
	ui.requests[0].handlers.always();
	assert.deepEqual(ui.errors, ['Load error']);
	assert.equal(ui.content.inert, false);
	assert.equal(ui.cancel.disabled, false);
});

test('a response without a fragment keeps the current content and reports a load error', () => {
	const ui = setup();
	ui.cancel.onclick();
	ui.requests[0].handlers.done('<form id="login"></form>');
	ui.requests[0].handlers.always();
	assert.deepEqual(ui.errors, ['Load error']);
	assert.equal(ui.form.dataset.workspaceSaveInitialized, '1');
	assert.equal(ui.ok.disabled, false);
});

test('only an unmodified marked navigation click starts an AJAX request', () => {
	const ui = setup(false);
	let prevented = false;
	const event = {
		target: { closest() { return { href: 'http://localhost/?R[Page]=workspace__test&R[ModuleId]=fremeo/core' }; } },
		button: 0, ctrlKey: true,
		preventDefault() { prevented = true; },
	};
	ui.documentListeners.click(event);
	assert.equal(ui.requests.length, 0);
	assert.equal(prevented, false);
	event.ctrlKey = false;
	ui.documentListeners.click(event);
	assert.equal(prevented, true);
	assert.equal(ui.requests.length, 1);
	const url = new URL(ui.requests[0].options.url);
	assert.equal(url.searchParams.get('R[Page]'), 'workspace__test');
	assert.equal(url.searchParams.get('R[ModuleId]'), 'fremeo/core');
	assert.equal(url.searchParams.get('R[WorkspaceFragment]'), '1');
});

test('AJAX navigation keeps the browser URL and uses the loaded URL for save and cancel', () => {
	const ui = setup(false);
	const browserUrl = ui.window.location.href;
	const categoryUrl = 'http://localhost/?R[Page]=workspace__test&R[ModuleId]=fremeo/core';
	ui.documentListeners.click({
		target: { closest() { return { href: categoryUrl }; } },
		button: 0, preventDefault() {},
	});
	ui.requests[0].handlers.done('fragment');
	ui.requests[0].handlers.always();
	assert.equal(ui.window.location.href, browserUrl);
	assert.equal(ui.form.action, categoryUrl);
	ui.form.submit();
	assert.equal(ui.requests[1].options.url, categoryUrl);
	ui.requests[1].handlers.done('<form id="save"></form>');
	ui.requests[1].handlers.always();
	ui.cancel.onclick();
	const cancelUrl = new URL(ui.requests[2].options.url);
	assert.equal(cancelUrl.searchParams.get('R[Page]'), 'workspace__test');
	assert.equal(cancelUrl.searchParams.get('R[ModuleId]'), 'fremeo/core');
	assert.equal(ui.window.location.href, browserUrl);
	assert.equal(ui.documentListeners.popstate, undefined);
});
