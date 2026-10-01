/* global elementor, $e */
/* One approved text change in the current saved Elementor page and native history. */
(function () {
	'use strict';

	const boot = window.directoristAIElementorLiveBoot;
	if (!boot || typeof boot.endpoint !== 'string' || typeof boot.nonce !== 'string') {
		return;
	}
	let applying = false;
	let dashboardWindow = null;
	let mountAttempts = 0;

	function canonical(value) {
		if (Array.isArray(value)) {
			return '[' + value.map(canonical).join(',') + ']';
		}
		if (value && typeof value === 'object') {
			return '{' + Object.keys(value).sort().map(function (key) {
				return JSON.stringify(key) + ':' + canonical(value[key]);
			}).join(',') + '}';
		}
		const encoded = JSON.stringify(value);
		if (typeof encoded !== 'string') {
			throw new Error('Native Elementor tree contains an unsupported value');
		}
		return encoded;
	}

	async function digest(value) {
		const bytes = new TextEncoder().encode(canonical(value));
		const hash = await crypto.subtle.digest('SHA-256', bytes);
		return Array.from(new Uint8Array(hash), function (byte) {return byte.toString(16).padStart(2, '0');}).join('');
	}

	function tree(mask = []) {
		const document = elementor.documents && elementor.documents.getCurrent();
		const collection = document && document.container && document.container.model.get('elements');
		if (!collection || typeof collection.toJSON !== 'function') {
			throw new Error('The original Elementor editor document is unavailable');
		}
		const value = collection.toJSON({remove: ['default', 'editSettings', 'defaultEditSettings']});
		if (!Array.isArray(value)) {
			throw new Error('The native Elementor tree is unavailable');
		}
		return stripRuntimeDefaults(value, mask);
	}

	function stripRuntimeDefaults(value, mask) {
		if (!Array.isArray(mask) || mask.length > 2000) {
			throw new Error('Reviewed Elementor runtime mask is unavailable');
		}
		const collection = JSON.parse(JSON.stringify(value));
		mask.forEach(function (entry) {
			if (!entry || !Array.isArray(entry.path) || !entry.path.length || entry.path.length > 13 || !['isLocked', 'isInner', 'interactions'].includes(entry.key)) {
				throw new Error('Reviewed Elementor runtime mask is invalid');
			}
			let slot = collection;
			let element;
			entry.path.forEach(function (index) {
				if (!Array.isArray(slot) || !Number.isInteger(index) || index < 0 || index >= slot.length) {
					throw new Error('Reviewed Elementor runtime element moved');
				}
				element = slot[index];
				slot = element && element.elements;
			});
			if (!element || (entry.key === 'interactions' ? !element.interactions || Array.isArray(element.interactions) || Object.keys(element.interactions).length : element[entry.key] !== false)) {
				throw new Error('Reviewed Elementor runtime default changed');
			}
			delete element[entry.key];
		});
		return collection;
	}

	function target(root, path, id, setting) {
		if (!Array.isArray(path) || !path.length || path.length > 12 || typeof id !== 'string' || typeof setting !== 'string') {
			throw new Error('Reviewed Elementor target is invalid');
		}
		let collection = root;
		let node;
		path.forEach(function (index) {
			if (!Number.isInteger(index) || index < 0 || !Array.isArray(collection) || index >= collection.length) {
				throw new Error('Reviewed Elementor target moved');
			}
			node = collection[index];
			collection = node && node.elements;
		});
		if (!node || node.id !== id || node.elType !== 'widget' || !node.settings || typeof node.settings[setting] !== 'string') {
			throw new Error('Reviewed Elementor text control moved');
		}
		return node;
	}

	async function waitFor(expected, limitMs, mask) {
		const started = Date.now();
		while (Date.now() - started < limitMs) {
			if (await digest(tree(mask)) === expected) {
				return;
			}
			await new Promise(function (resolve) {setTimeout(resolve, 80);});
		}
		throw new Error('Native Elementor history did not reach the reviewed tree');
	}

	async function waitHistory(history, previous, limitMs) {
		const started = Date.now();
		while (Date.now() - started < limitMs) {
			if (history.getItems().length > previous) {
				return;
			}
			await new Promise(function (resolve) {setTimeout(resolve, 80);});
		}
		throw new Error('Native Elementor did not record one undoable edit');
	}

	async function read(operationId) {
		const response = await fetch(boot.endpoint + encodeURIComponent(operationId), {
			credentials: 'same-origin',
			headers: {'X-WP-Nonce': boot.nonce}
		});
		if (!response.ok) {
			throw new Error('The owned live review is unavailable');
		}
		return response.json();
	}

	async function apply(operationId) {
		if (applying || typeof operationId !== 'string' || !/^[A-Za-z0-9_.:-]{1,128}$/.test(operationId) || !window.directoristAIElementorEditor || !window.$e || typeof $e.run !== 'function') {
			throw new Error('The Elementor live editor is unavailable');
		}
		applying = true;
		try {
			const result = await read(operationId);
			const ticket = result && result.state === 'unknown' && result.ticket;
			const patch = ticket && ticket.patch;
			const native = patch && patch.native;
			const review = patch && patch.review;
			const binding = window.directoristAIElementorEditor.current();
			if (!ticket || ticket.builder !== 'elementor' || !patch || !native || !review || review.kind !== 'plain_text' || !binding || binding.binding_id !== ticket.editor_binding_id || binding.directory_id !== ticket.directory_id || ticket.source_page_id !== Number(elementor.documents.getCurrent().config.id) || !['draft', 'publish'].includes(ticket.source_status)) {
				throw new Error('The current Elementor editor differs from the approved review');
			}
			const mask = native.runtime_defaults;
			const original = tree(mask);
			if (await digest(original) !== patch.before_tree_hash) {
				throw new Error('The Elementor page changed after review');
			}
			const changed = JSON.parse(JSON.stringify(original));
			const before = target(changed, native.element_path, native.element_id, native.setting);
			if (native.setting !== review.control_path || native.element_id !== review.target_ref || before.settings[native.setting] !== review.before) {
				throw new Error('The native text control differs from review');
			}
			before.settings[native.setting] = review.after;
			if (await digest(changed) !== patch.after_tree_hash) {
				throw new Error('The reviewed Elementor candidate is unavailable');
			}
			const protectedTree = JSON.parse(JSON.stringify(original));
			const protectedTarget = target(protectedTree, native.element_path, native.element_id, native.setting);
			delete protectedTarget.settings[native.setting];
			if (!Object.keys(protectedTarget.settings).length) {
				protectedTarget.settings = [];
			}
			if (await digest(protectedTree) !== patch.protected_tree_hash) {
				throw new Error('A protected Elementor scope changed');
			}
			const container = elementor.getContainer(native.element_id);
			const document = elementor.documents.getCurrent();
			const history = document && document.history;
			const historyLength = history && history.getItems().length;
			if (!container || !Number.isInteger(historyLength)) {
				throw new Error('Native Elementor history is unavailable');
			}
			await $e.run('document/elements/settings', {container: container, settings: {[native.setting]: review.after}});
			await waitFor(patch.after_tree_hash, 5000, mask);
			await waitHistory(history, historyLength, 5000);
			await $e.run('document/history/undo');
			await waitFor(patch.before_tree_hash, 5000, mask);
			await $e.run('document/history/redo');
			await waitFor(patch.after_tree_hash, 5000, mask);
			await $e.run(ticket.source_status === 'publish' ? 'document/save/publish' : 'document/save/draft');
			for (let attempt = 0; attempt < 15; attempt++) {
				const settled = await read(operationId);
				if (settled.state === 'succeeded' && settled.reviewed_state_current === true) {
					return settled;
				}
				if (settled.state !== 'unknown') {
					throw new Error('Native Elementor Save did not match the approved review');
				}
				await new Promise(function (resolve) {setTimeout(resolve, 300);});
			}
			throw new Error('Native Elementor Save confirmation is still pending');
		} finally {
			applying = false;
		}
	}

	function gridDirectories(collection, found) {
		collection.forEach(function (element) {
			if (element && element.elType === 'directorist_listings_loop' && element.settings && element.settings.active_view_type === 'grid') {
				const id = Number(element.settings.active_directory_type_id);
				if (Number.isSafeInteger(id) && id > 0) {
					found.add(id);
				}
			}
			if (element && Array.isArray(element.elements)) {
				gridDirectories(element.elements, found);
			}
		});
	}

	async function openReview(directoryId) {
		const editor = window.directoristAIElementorEditor;
		const sourceId = Number(window.directoristAIElementorBoot && window.directoristAIElementorBoot.main);
		if (!editor || !Number.isSafeInteger(sourceId) || sourceId < 1 || !Number.isSafeInteger(directoryId) || directoryId < 1 || typeof boot.dashboard !== 'string') {
			throw new Error('The Elementor editor is unavailable for review');
		}
		const opened = window.open('', '_blank');
		if (!opened) {
			throw new Error('Allow a new dashboard tab to review this edit');
		}
		try {
			const binding = await editor.capture(directoryId);
			if (!binding || binding.directory_id !== directoryId || editor.current()?.binding_id !== binding.binding_id) {
				throw new Error('Save and reload this Elementor page before requesting a review');
			}
			const url = new URL(boot.dashboard, location.href);
			url.searchParams.set('directorist_ai_editor_binding', binding.binding_id);
			url.searchParams.set('directorist_ai_source', 'post:' + sourceId);
			url.searchParams.set('directorist_ai_builder', 'elementor');
			url.searchParams.set('directorist_ai_directory', String(directoryId));
			dashboardWindow = opened;
			opened.location.href = url.href;
			return binding;
		} catch (error) {
			opened.close();
			throw error;
		}
	}

	function notice(message) {
		const existing = document.getElementById('directorist-ai-live-notice');
		if (existing) {
			existing.textContent = message;
		}
	}

	function mountReview() {
		if (!document.body || document.getElementById('directorist-ai-live-review')) {
			return;
		}
		if (!window.elementor || typeof elementor.on !== 'function' || !elementor.documents || !elementor.documents.getCurrent()) {
			if (++mountAttempts < 80) {
				window.setTimeout(mountReview, 250);
			}
			return;
		}
		const panel = document.createElement('div');
		panel.id = 'directorist-ai-live-review';
		panel.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:99999;background:#fff;color:#1d2327;border:1px solid #c3c4c7;box-shadow:0 2px 12px #0002;padding:10px;border-radius:4px;font:13px sans-serif;max-width:260px';
		const select = document.createElement('select');
		select.setAttribute('aria-label', 'Directorist Grid directory');
		select.style.maxWidth = '140px';
		const button = document.createElement('button');
		button.type = 'button';
		button.textContent = 'Review Grid with AI';
		button.style.marginLeft = '6px';
		const status = document.createElement('div');
		status.id = 'directorist-ai-live-notice';
		status.setAttribute('role', 'status');
		status.style.marginTop = '5px';
		panel.append(select, button, status);
		document.body.appendChild(panel);
		function refresh() {
			try {
				const ids = new Set();
				gridDirectories(tree(), ids);
				const previous = select.value;
				select.replaceChildren();
				Array.from(ids).sort(function (a, b) {return a - b;}).forEach(function (id) {
					const option = document.createElement('option');
					option.value = String(id);
					option.textContent = 'Directory ' + id;
					select.appendChild(option);
				});
				if (previous && ids.has(Number(previous))) {
					select.value = previous;
				}
				button.disabled = !ids.size;
			} catch (error) {
				button.disabled = true;
			}
		}
		button.addEventListener('click', async function () {
			button.disabled = true;
			notice('Capturing the saved editor for review…');
			try {
				await openReview(Number(select.value));
				notice('Keep this editor open while reviewing in the new tab.');
			} catch (error) {
				notice(error.message);
			} finally {
				button.disabled = false;
			}
		});
		refresh();
		elementor.on('document:loaded', refresh);
	}

	window.addEventListener('message', function (event) {
		const input = event.data;
		const editor = window.directoristAIElementorEditor;
		const binding = editor && editor.current();
		if (event.origin !== location.origin || !dashboardWindow || event.source !== dashboardWindow || !input || input.type !== 'directorist_ai_live' || input.builder !== 'elementor' || !binding || input.editor_binding_id !== binding.binding_id || input.directory_id !== binding.directory_id || input.source_id !== Number(window.directoristAIElementorBoot && window.directoristAIElementorBoot.main) || typeof input.operation_id !== 'string') {
			return;
		}
		notice('Applying the approved edit in native Elementor history…');
		apply(input.operation_id).then(function () {
			notice('Reviewed edit saved. Reload this editor before another review.');
		}, function (error) {
			notice(error.message);
		});
	});

	window.directoristAIElementorLive = Object.freeze({apply: apply, openReview: openReview});
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', mountReview, {once: true});
	} else {
		mountReview();
	}
}());
