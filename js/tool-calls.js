/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The Chorus personal page: what the user's MCP clients did. Plain script, no build step: it reads
 * Nextcloud's initial state, calls ToolCallsApiController and builds the list with DOM nodes and
 * textContent only. Client names and targets are text that clients chose, so they are never parsed
 * as HTML.
 */
(function () {
	'use strict'

	const UNKNOWN_TOOL = '(unknown)'

	function initialState(key) {
		const element = document.getElementById('initial-state-chorus-' + key)
		if (element === null) {
			throw new Error('Chorus: missing initial state ' + key)
		}
		return JSON.parse(atob(element.value))
	}

	/**
	 * One page of entries: resolves with { items, next }, rejects with an Error holding the API's message.
	 */
	async function load(endpoint, before) {
		const response = await fetch(endpoint + (before === null ? '' : '?before=' + encodeURIComponent(before)), {
			credentials: 'same-origin',
			headers: {
				Accept: 'application/json',
				'OCS-APIRequest': 'true',
				requesttoken: document.head.dataset.requesttoken || (window.OC && window.OC.requestToken) || '',
			},
		})
		let body = null
		try {
			body = await response.json()
		} catch (e) {
			// Not JSON: fall through to the status text.
		}
		if (!response.ok || !body || !body.ocs) {
			const message = (body && body.ocs && body.ocs.meta && body.ocs.meta.message) || (body && body.message)
			throw new Error(message || response.status + ' ' + response.statusText)
		}
		return body.ocs.data
	}

	function element(tag, text, className) {
		const node = document.createElement(tag)
		if (text !== undefined) {
			node.textContent = text
		}
		if (className !== undefined) {
			node.className = className
		}
		return node
	}

	function start() {
		const list = document.getElementById('chorus-tool-call-list')
		const message = document.getElementById('chorus-tool-call-message')
		const more = document.getElementById('chorus-tool-call-more')
		if (list === null || message === null || more === null) {
			return
		}
		const endpoint = initialState('toolCallsEndpoint')
		const text = list.dataset
		const kinds = { oauth: text.kindOauth, app_password: text.kindAppPassword, password: text.kindPassword }
		const outcomes = {
			started: text.outcomeStarted,
			ok: text.outcomeOk,
			error: text.outcomeError,
			invalid: text.outcomeInvalid,
			refused: text.outcomeRefused,
			unknown: text.outcomeUnknown,
			failed: text.outcomeFailed,
		}
		let rows = null
		let next = null

		/**
		 * A cell with its column's name, which shows on a phone only, where the table has no heads.
		 */
		function cell(label, className, ...content) {
			const node = element('td', undefined, className)
			node.append(element('span', label + ' ', 'chorus-tool-call-label'), ...content)
			return node
		}

		function clientCell(entry) {
			const kind = Object.hasOwn(kinds, entry.clientKind) ? kinds[entry.clientKind] : entry.clientKind
			if (entry.clientKind === 'password') {
				return cell(text.client, 'chorus-tool-call-client', element('span', kind))
			}
			return cell(
				text.client,
				'chorus-tool-call-client',
				element('span', entry.clientName === null ? text.unnamed : entry.clientName),
				' ',
				element('span', kind, 'chorus-tool-call-kind'),
			)
		}

		/**
		 * The tool's name, which may wrap after each underscore.
		 */
		function toolName(tool) {
			if (tool === UNKNOWN_TOOL) {
				return element('span', text.unknownTool)
			}
			const node = element('span')
			for (const part of tool.split(/(?<=_)/)) {
				node.append(part, element('wbr'))
			}
			return node
		}

		function targetCell(target) {
			const parts = Object.entries(target || {}).map(([name, value]) =>
				element('div', name + ': ' + (Array.isArray(value) ? value.join(', ') : String(value))))
			const node = cell(text.target, 'chorus-tool-call-target', ...parts)
			node.classList.toggle('chorus-tool-call-target--none', parts.length === 0)
			return node
		}

		function row(entry) {
			const called = new Date(entry.time * 1000)
			const time = element('time', called.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }))
			time.dateTime = called.toISOString()
			const outcome = element('span', Object.hasOwn(outcomes, entry.outcome) ? outcomes[entry.outcome] : entry.outcome)
			outcome.classList.toggle('chorus-tool-call-outcome--bad', entry.outcome !== 'ok')
			const node = element('tr')
			node.append(
				cell(text.time, 'chorus-tool-call-time', time),
				clientCell(entry),
				cell(text.tool, 'chorus-tool-call-tool', toolName(entry.tool)),
				targetCell(entry.target),
				cell(text.outcome, 'chorus-tool-call-outcome', outcome),
			)
			return node
		}

		function table() {
			const head = element('tr')
			for (const column of ['time', 'client', 'tool', 'target', 'outcome']) {
				const th = element('th', text[column], 'chorus-tool-call-head-' + column)
				th.scope = 'col'
				head.append(th)
			}
			const thead = element('thead')
			thead.append(head)
			rows = element('tbody')
			const node = element('table', undefined, 'chorus-tool-call-table')
			node.append(thead, rows)
			return node
		}

		/**
		 * Loads the next page below what is shown. After an error, the button stays for another try.
		 */
		async function show() {
			list.setAttribute('aria-busy', 'true')
			more.disabled = true
			message.hidden = true
			try {
				const page = await load(endpoint, next)
				if (rows === null) {
					list.replaceChildren(page.items.length === 0 ? element('p', text.empty, 'chorus-tool-call-empty') : table())
				}
				if (page.items.length > 0) {
					rows.append(...page.items.map(row))
				}
				next = page.next
				more.hidden = next === null
			} catch (e) {
				message.textContent = e.message
				message.hidden = false
				more.hidden = false
			} finally {
				more.disabled = false
				list.setAttribute('aria-busy', 'false')
			}
		}

		more.addEventListener('click', show)
		show()
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start)
	} else {
		start()
	}
})()
