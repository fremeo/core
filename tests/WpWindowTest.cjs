const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../system/template/theme/basic/js/wp.js'), 'utf8');

function openWindow(options) {
	const handlers = {}, requests = [], removed = [];
	let firstWindowLookup = true;
	const node = { style: { left: '100px', top: '100px' }, addEventListener() {} };
	const document = {
		getElementById(id) {
			if (id === 'wptest' && firstWindowLookup) {
				firstWindowLookup = false;
				return null;
			}
			return node;
		},
	};
	function $(selector) {
		return {
			bind(event, handler) { handlers[selector + ':' + event] = handler; return this; },
			unbind() { return this; },
			append() { return this; },
			css() { return arguments.length === 1 ? 'white' : this; },
			find() { return this; },
			each() { return this; },
			serialize() { return 'field=value'; },
			draggable() { return this; },
			resizable() { return this; },
			height() { return 600; },
			width() { return 800; },
			outerHeight() { return 200; },
			outerWidth() { return 300; },
			remove() { removed.push(selector); return this; },
		};
	}
	$.fn = {};
	const context = { $, jQuery: $, document, window: {}, Date, isNaN, parseInt };
	vm.runInNewContext(source, context);
	context.wp.ajax = request => requests.push(request);
	context.wp.window.open({ ID: 'test', ...options });
	return { handlers, requests, removed };
}

for (const [label, options, saveUrl] of [
	['separate save URL', { URL: '/edit?id=1', SAVE_URL: '/edit?id=1&R[ACTION]=save' }, '/edit?id=1&R[ACTION]=save'],
	['load URL fallback', { URL: '/edit' }, '/edit'],
]) {
	for (const [button, closes] of [['.btn-save', true], ['.btn-accept', false]]) {
		test(`${label}: ${button} posts to the requested URL`, () => {
			const ui = openWindow(options);
			assert.equal(ui.requests[0].url, options.URL);
			ui.handlers['#wptest ' + button + ':click'].call({});
			assert.equal(ui.requests[1].url, saveUrl);
			assert.equal(ui.requests[1].data, 'field=value');
			ui.requests[1].done();
			assert.equal(ui.removed.includes('#wptest'), closes);
			ui.handlers['#wptest .fa-refresh:click']();
			assert.equal(ui.requests[2].url, options.URL);
		});
	}
}
