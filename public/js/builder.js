(function () {
	if (!window.pcbBuilder) {
		return;
	}

	var multi = pcbBuilder.multi || ['RAM', 'Storage', 'GPU'];
	var state = {
		selected: {},
		parts: {},
		lists: {},
		canAddMore: {},
		openKey: null
	};

	var linesEl = document.getElementById('pcb-lines');
	var leadEl = document.getElementById('pcb-lead');
	var statusEl = document.getElementById('pcb-status');
	var modalStatusEl = document.getElementById('pcb-modal-status');
	var resultEl = document.getElementById('pcb-result');
	var formEl = document.getElementById('pcb-form');
	var resetEl = document.getElementById('pcb-reset');
	var openLeadEl = document.getElementById('pcb-open-lead');
	var modalEl = document.getElementById('pcb-modal');
	var summaryListEl = document.getElementById('pcb-summary-list');
	var summaryEmptyEl = document.getElementById('pcb-summary-empty');
	var progressLabelEl = document.getElementById('pcb-progress-label');
	var progressFillEl = document.getElementById('pcb-progress-fill');
	var copyEl = document.getElementById('pcb-copy-link');

	if (!linesEl || !formEl || !modalEl) {
		return;
	}

	if (modalEl.parentElement !== document.body) {
		document.body.appendChild(modalEl);
	}

	function isMulti(category) {
		return multi.indexOf(category) !== -1;
	}

	function setStatus(message, isError) {
		statusEl.textContent = message || '';
		statusEl.classList.toggle('is-error', !!isError);
	}

	function setModalStatus(message, isError) {
		modalStatusEl.textContent = message || '';
		modalStatusEl.classList.toggle('is-error', !!isError);
	}

	function asList(category) {
		var value = state.parts[category];
		if (!value) {
			return [];
		}
		return Array.isArray(value) ? value : [value];
	}

	function selectedIds() {
		var out = {};
		Object.keys(state.selected).forEach(function (category) {
			if (state.selected[category] && (!Array.isArray(state.selected[category]) || state.selected[category].length)) {
				out[category] = state.selected[category];
			}
		});
		return out;
	}

	function partLabel(part) {
		return part.name + (part.summary ? ' — ' + part.summary : '');
	}

	function fetchParts(category, query, familyOnly, selectedOverride, familyKey) {
		var url = new URL(pcbBuilder.restUrl + '/parts');
		url.searchParams.set('category', category);
		url.searchParams.set('selected', JSON.stringify(selectedOverride || selectedIds()));
		if (query) {
			url.searchParams.set('q', query);
		}
		if (familyOnly) {
			url.searchParams.set('family_only', '1');
		}
		if (familyKey) {
			url.searchParams.set('family_key', familyKey);
		}
		return fetch(url.toString(), { credentials: 'same-origin' }).then(function (res) {
			if (!res.ok) {
				throw new Error('Unable to load parts.');
			}
			return res.json();
		});
	}

	function hasSelection() {
		return Object.keys(selectedIds()).length > 0;
	}

	function selectedCount() {
		var count = 0;
		Object.keys(pcbBuilder.categories).forEach(function (category) {
			count += asList(category).length;
		});
		return count;
	}

	function renderSummary() {
		var categories = pcbBuilder.categories;
		summaryListEl.innerHTML = '';
		Object.keys(categories).forEach(function (category) {
			var items = asList(category);
			var item = document.createElement('li');
			item.className = items.length ? 'is-filled' : '';
			var label = document.createElement('strong');
			label.textContent = categories[category];
			var value = document.createElement('span');
			value.textContent = items.length ? items.map(function (part) { return part.name; }).join(', ') : 'Optional';
			item.appendChild(label);
			item.appendChild(value);
			summaryListEl.appendChild(item);
		});
		summaryEmptyEl.hidden = selectedCount() > 0;
		progressLabelEl.textContent = selectedCount() + ' selected';
		progressFillEl.style.width = Math.min(100, selectedCount() * 12) + '%';
		openLeadEl.hidden = !hasSelection();
	}

	function closeCombos(exceptKey) {
		linesEl.querySelectorAll('.pcb-combo').forEach(function (combo) {
			if (exceptKey && combo.dataset.key === exceptKey) {
				return;
			}
			combo.classList.remove('is-open');
			combo.querySelector('.pcb-combo-list').hidden = true;
			combo.querySelector('.pcb-combo-input').setAttribute('aria-expanded', 'false');
		});
		if (!exceptKey) {
			state.openKey = null;
		}
	}

	function selectedWithout(category, index) {
		var out = selectedIds();
		if (!isMulti(category)) {
			delete out[category];
			return out;
		}
		var ids = (out[category] || []).slice();
		if (typeof index === 'number') {
			ids.splice(index, 1);
		}
		if (ids.length) {
			out[category] = ids;
		} else {
			delete out[category];
		}
		return out;
	}

	function makeCombo(category, index, current, locked) {
		var key = category + ':' + (typeof index === 'number' ? index : 'new');
		var combo = document.createElement('div');
		combo.className = 'pcb-combo';
		combo.dataset.key = key;

		var input = document.createElement('input');
		input.type = 'text';
		input.className = 'pcb-combo-input';
		input.autocomplete = 'off';
		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-expanded', 'false');
		input.disabled = locked;
		input.placeholder = locked ? 'Select a CPU first' : (current ? 'Search or select ' + pcbBuilder.categories[category] : 'Add ' + pcbBuilder.categories[category]);
		if (current) {
			input.value = partLabel(current);
		}

		var clear = document.createElement('button');
		clear.type = 'button';
		clear.className = 'pcb-combo-clear';
		clear.setAttribute('aria-label', 'Clear ' + pcbBuilder.categories[category]);
		clear.hidden = locked || !current;
		clear.textContent = '×';

		var list = document.createElement('ul');
		list.className = 'pcb-combo-list';
		list.hidden = true;
		list.setAttribute('role', 'listbox');

		input.addEventListener('focus', function () {
			if (!locked) {
				openCombo(category, index, input, list, '');
			}
		});
		input.addEventListener('input', debounce(function () {
			if (!locked) {
				openCombo(category, index, input, list, input.value);
			}
		}, 200));
		input.addEventListener('keydown', function (event) {
			onComboKey(event, category, index, input, list);
		});
		clear.addEventListener('click', function () {
			onSelect(category, index, '');
		});

		combo.appendChild(input);
		combo.appendChild(clear);
		combo.appendChild(list);
		return combo;
	}

	function renderLines() {
		var categories = pcbBuilder.categories;
		linesEl.innerHTML = '';
		Object.keys(categories).forEach(function (category) {
			var locked = category !== 'CPU' && !state.selected.CPU;
			var wrap = document.createElement('div');
			wrap.className = 'pcb-line' + (locked ? ' is-locked' : '') + (asList(category).length ? ' is-filled' : '');
			wrap.dataset.category = category;

			var label = document.createElement('div');
			label.className = 'pcb-line-label';
			label.textContent = categories[category];
			wrap.appendChild(label);

			if (isMulti(category)) {
				asList(category).forEach(function (part, index) {
					wrap.appendChild(makeCombo(category, index, part, locked));
				});
				if (locked && !asList(category).length) {
					wrap.appendChild(makeCombo(category, null, null, true));
				} else if (!locked && state.canAddMore[category] !== false) {
					wrap.appendChild(makeCombo(category, null, null, locked));
				}
			} else {
				wrap.appendChild(makeCombo(category, null, asList(category)[0] || null, locked));
			}

			linesEl.appendChild(wrap);
		});
		renderSummary();
	}

	function openCombo(category, index, input, list, query) {
		var key = category + ':' + (typeof index === 'number' ? index : 'new');
		closeCombos(key);
		state.openKey = key;
		input.closest('.pcb-combo').classList.add('is-open');
		input.setAttribute('aria-expanded', 'true');
		list.hidden = false;
		list.innerHTML = '<li class="pcb-combo-empty">Loading…</li>';
		var current = typeof index === 'number' ? asList(category)[index] : (!isMulti(category) ? asList(category)[0] : null);
		var familyOnly = !!current;
		var search = query;
		if (current && query === partLabel(current)) {
			search = '';
		}
		var selectedForQuery = typeof index === 'number' || (!isMulti(category) && current) ? selectedWithout(category, index) : selectedIds();
		fetchParts(category, search, familyOnly, selectedForQuery, current ? current.family_key : '').then(function (data) {
			if (typeof data.canAddMore !== 'undefined') {
				state.canAddMore[category] = data.canAddMore;
			}
			var parts = data.parts || [];
			if (current && !parts.some(function (part) { return part.id === current.id; })) {
				parts = [current].concat(parts);
			}
			renderComboOptions(category, index, list, parts);
		}).catch(function () {
			list.innerHTML = '<li class="pcb-combo-empty">Unable to load parts.</li>';
			setStatus('Unable to load parts. Sync OpenDB from WP Admin first.', true);
		});
	}

	function renderComboOptions(category, index, list, parts) {
		list.innerHTML = '';
		if (!parts.length) {
			list.innerHTML = '<li class="pcb-combo-empty">No compatible parts found.</li>';
			return;
		}
		state.lists[category + ':' + index] = parts;
		parts.forEach(function (part, optIndex) {
			var item = document.createElement('li');
			item.setAttribute('role', 'option');
			item.dataset.id = part.id;
			item.textContent = partLabel(part);
			item.addEventListener('mousedown', function (event) {
				event.preventDefault();
				onSelect(category, index, part.id);
			});
			list.appendChild(item);
		});
	}

	function onComboKey(event, category, index, input, list) {
		var options = Array.prototype.slice.call(list.querySelectorAll('[role="option"]'));
		var active = list.querySelector('.is-active');
		var pos = options.indexOf(active);

		if (event.key === 'Escape') {
			closeCombos();
			return;
		}
		if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			event.preventDefault();
			if (!options.length) {
				return;
			}
			if (active) {
				active.classList.remove('is-active');
			}
			if (event.key === 'ArrowDown') {
				pos = pos < options.length - 1 ? pos + 1 : 0;
			} else {
				pos = pos > 0 ? pos - 1 : options.length - 1;
			}
			options[pos].classList.add('is-active');
			options[pos].scrollIntoView({ block: 'nearest' });
			return;
		}
		if (event.key === 'Enter') {
			event.preventDefault();
			if (active) {
				onSelect(category, index, active.dataset.id);
			}
		}
	}

	function applySelection(parts) {
		state.parts = parts || {};
		state.selected = {};
		Object.keys(state.parts).forEach(function (category) {
			if (Array.isArray(state.parts[category])) {
				state.selected[category] = state.parts[category].map(function (part) { return part.id; });
			} else if (state.parts[category] && state.parts[category].id) {
				state.selected[category] = state.parts[category].id;
			}
		});
	}

	function onSelect(category, index, id) {
		closeCombos();
		if (!id) {
			if (isMulti(category) && typeof index === 'number') {
				var nextParts = asList(category).slice();
				nextParts.splice(index, 1);
				if (nextParts.length) {
					state.parts[category] = nextParts;
					state.selected[category] = nextParts.map(function (part) { return part.id; });
				} else {
					delete state.parts[category];
					delete state.selected[category];
				}
			} else {
				delete state.selected[category];
				delete state.parts[category];
			}
			return pruneIncompatible().then(function () {
				return refreshAddFlags();
			}).then(function () {
				renderLines();
			});
		}

		var cacheKey = category + ':' + index;
		var match = (state.lists[cacheKey] || []).find(function (part) { return part.id === id; });
		Promise.resolve(match).then(function (found) {
			if (found) {
				return found;
			}
			return fetchParts(category, '', false).then(function (data) {
				return (data.parts || []).find(function (part) { return part.id === id; });
			});
		}).then(function (found) {
			if (!found) {
				setStatus('That part is not compatible with the current build.', true);
				renderLines();
				return;
			}
			if (isMulti(category)) {
				var next = asList(category).slice();
				if (typeof index === 'number') {
					next[index] = found;
				} else {
					next.push(found);
				}
				state.parts[category] = next;
				state.selected[category] = next.map(function (part) { return part.id; });
			} else {
				state.parts[category] = found;
				state.selected[category] = found.id;
			}
			return pruneIncompatible().then(function () {
				setStatus(category === 'CPU' ? 'CPU selected. Compatible parts are now available.' : '');
				return refreshAddFlags();
			}).then(function () {
				renderLines();
			});
		}).catch(function () {
			setStatus('Unable to update the build.', true);
			renderLines();
		});
	}

	function pruneIncompatible() {
		return fetch(pcbBuilder.restUrl + '/check', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ parts: selectedIds() })
		}).then(function (res) {
			if (!res.ok) {
				throw new Error('Unable to check compatibility.');
			}
			return res.json();
		}).then(function (data) {
			applySelection(data.parts || {});
		});
	}

	function refreshAddFlags() {
		var jobs = multi.map(function (category) {
			return fetchParts(category, '', false).then(function (data) {
				state.canAddMore[category] = data.canAddMore !== false;
			});
		});
		return Promise.all(jobs);
	}

	function debounce(fn, wait) {
		var t;
		return function () {
			var args = arguments;
			clearTimeout(t);
			t = setTimeout(function () { fn.apply(null, args); }, wait);
		};
	}

	function openModal() {
		if (!hasSelection()) {
			return;
		}
		modalEl.hidden = false;
		document.body.classList.add('pcb-modal-open');
		leadEl.hidden = false;
		resultEl.hidden = true;
		setModalStatus('');
		document.getElementById('pcb-name').focus();
	}

	function closeModal() {
		modalEl.hidden = true;
		document.body.classList.remove('pcb-modal-open');
	}

	function hydrateInitial() {
		if (pcbBuilder.missingBuild) {
			setStatus('This share link is invalid or the build is no longer available.', true);
			return Promise.resolve();
		}
		if (pcbBuilder.initialBuild && pcbBuilder.initialBuild.parts) {
			applySelection(pcbBuilder.initialBuild.parts);
			return pruneIncompatible().then(function () {
				setStatus('Shared build loaded. You can change any part.');
				return refreshAddFlags();
			});
		}
		return Promise.resolve();
	}

	resetEl.addEventListener('click', function () {
		state.selected = {};
		state.parts = {};
		state.canAddMore = {};
		closeModal();
		leadEl.reset();
		setStatus('Form reset. Select a CPU to start again.');
		renderLines();
	});

	openLeadEl.addEventListener('click', openModal);

	modalEl.querySelectorAll('[data-pcb-close]').forEach(function (el) {
		el.addEventListener('click', closeModal);
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape' && !modalEl.hidden) {
			closeModal();
		}
	});

	document.addEventListener('click', function (event) {
		if (!event.target.closest('.pcb-combo')) {
			closeCombos();
		}
	});

	copyEl.addEventListener('click', function () {
		var url = document.getElementById('pcb-share-url').href;
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(url).then(function () {
				copyEl.textContent = 'Copied';
			});
		}
	});

	leadEl.addEventListener('submit', function (event) {
		event.preventDefault();
		var payload = {
			parts: selectedIds(),
			name: document.getElementById('pcb-name').value.trim(),
			phone: document.getElementById('pcb-phone').value.trim(),
			email: document.getElementById('pcb-email').value.trim(),
			city: document.getElementById('pcb-city').value.trim(),
			timeframe: document.getElementById('pcb-timeframe').value
		};

		setModalStatus('Saving build...');
		fetch(pcbBuilder.restUrl + '/builds', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-PCB-Nonce': pcbBuilder.nonce,
				'X-WP-Nonce': pcbBuilder.wpNonce
			},
			body: JSON.stringify(payload)
		}).then(function (res) {
			return res.json().then(function (data) {
				return { ok: res.ok, data: data };
			});
		}).then(function (result) {
			if (!result.ok) {
				throw new Error(result.data && result.data.message ? result.data.message : 'Unable to create the share link.');
			}
			var link = document.getElementById('pcb-share-url');
			link.href = result.data.url;
			link.textContent = result.data.url;
			leadEl.hidden = true;
			resultEl.hidden = false;
			copyEl.textContent = 'Copy link';
			setModalStatus('');
			setStatus('Shareable link created.');
		}).catch(function (err) {
			setModalStatus(err.message, true);
		});
	});

	hydrateInitial().then(function () {
		renderLines();
		return fetchParts('CPU', '', false);
	}).then(function (data) {
		if (!data.parts || !data.parts.length) {
			setStatus('No parts are loaded yet. Ask an administrator to sync OpenDB.', true);
		}
	}).catch(function () {
		setStatus('Unable to load parts. Sync OpenDB from WP Admin first.', true);
	});
})();
