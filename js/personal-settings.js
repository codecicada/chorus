/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The Chorus personal page: the user's MCP clients, those approved with OAuth and those with an app
 * password. Plain script, no build step: it reads Nextcloud's initial state, calls
 * OAuthClientsApiController and AppClientsApiController and builds both lists with DOM nodes and
 * textContent only. Client names are chosen by whoever registered the client or made the app
 * password, so they are never parsed as HTML. Revoking a client or changing its level asks for the
 * password first through Nextcloud's own dialog.
 */
(function () {
	'use strict'

	function initialState(key) {
		const element = document.getElementById('initial-state-chorus-' + key)
		if (element === null) {
			throw new Error('Chorus: missing initial state ' + key)
		}
		return JSON.parse(atob(element.value))
	}

	function requestToken() {
		return document.head.dataset.requesttoken || (window.OC && window.OC.requestToken) || ''
	}

	/**
	 * Calls the API. Resolves with ocs.data; rejects with an Error holding the API's message.
	 */
	async function api(url, method, data) {
		const headers = {
			Accept: 'application/json',
			'OCS-APIRequest': 'true',
			requesttoken: requestToken(),
		}
		if (data !== undefined) {
			headers['Content-Type'] = 'application/json'
		}
		const response = await fetch(url, {
			method,
			credentials: 'same-origin',
			headers,
			body: data === undefined ? undefined : JSON.stringify(data),
		})
		let body = null
		try {
			body = await response.json()
		} catch (e) {
			// Not JSON: fall through to the status text.
		}
		if (!response.ok) {
			const message = (body && body.ocs && body.ocs.meta && body.ocs.meta.message) || (body && body.message)
			throw new Error(message || response.status + ' ' + response.statusText)
		}
		return body && body.ocs ? body.ocs.data : null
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

	/**
	 * Resolves once Nextcloud has the password confirmed (it asks only when the last confirmation is
	 * older than 30 minutes), rejects if the user cancels. Resolves false when the page has no
	 * password confirmation at all.
	 */
	function confirmPassword() {
		const confirmation = window.OC && window.OC.PasswordConfirmation
		if (!confirmation || typeof confirmation.requirePasswordConfirmation !== 'function') {
			return Promise.resolve(false)
		}
		return new Promise((resolve, reject) => {
			confirmation.requirePasswordConfirmation(() => resolve(true), {}, () => reject(new Error('cancelled')))
		})
	}

	/**
	 * Shows one list of clients in the element <prefix>-list, with messages in <prefix>-message.
	 *
	 * @param {string} prefix of the two element ids
	 * @param {string} endpoint of the API that lists the clients; a client's own is below it
	 * @param {object} text the page's words
	 * @param {Function} toClient makes {id, name, date, maxLevel, revocable} of an entry of the API
	 */
	function clientList(prefix, endpoint, text, toClient) {
		const list = document.getElementById(prefix + '-list')
		const message = document.getElementById(prefix + '-message')

		function show(textValue, isError) {
			message.textContent = textValue
			message.classList.toggle('chorus-client-message--error', isError)
			message.hidden = false
		}

		/**
		 * Asks for the password, then changes the client and shows the list again. A refused or
		 * cancelled change leaves the client as it was.
		 */
		async function change(client, button, method, data, done) {
			button.disabled = true
			message.hidden = true
			try {
				let confirmed
				try {
					confirmed = await confirmPassword()
				} catch (e) {
					// The user closed the password dialog: nothing to report.
					return
				}
				if (!confirmed) {
					show(text.noConfirmation, true)
					return
				}
				await api(endpoint + '/' + encodeURIComponent(client.id), method, data)
				show(done, false)
				await refresh()
			} catch (e) {
				show(e.message, true)
			} finally {
				button.disabled = false
			}
		}

		/**
		 * The level choice of one client: a select and a Save button, which works once another level
		 * is picked. A client without a cap, or with a level Chorus does not know, shows that until
		 * the user picks one of the three.
		 */
		function levelChoice(client, name) {
			const levels = { read: text.levelRead, write: text.levelWrite, delete: text.levelDelete }
			const select = element('select', undefined, 'chorus-client-level')
			select.setAttribute('aria-label', text.level + ': ' + name)
			if (!Object.hasOwn(levels, client.maxLevel)) {
				const current = element('option', client.maxLevel === null ? text.levelUnset : text.levelNone)
				current.value = ''
				current.disabled = true
				current.selected = true
				select.append(current)
			}
			for (const [value, label] of Object.entries(levels)) {
				const option = element('option', label)
				option.value = value
				option.selected = value === client.maxLevel
				select.append(option)
			}
			const initial = select.value
			const save = element('button', text.save, 'chorus-client-save')
			save.type = 'button'
			save.disabled = true
			save.setAttribute('aria-label', text.save + ': ' + name)
			select.addEventListener('change', () => {
				save.disabled = select.value === initial
			})
			save.addEventListener('click', () => change(client, save, 'PUT', { level: select.value }, text.saved))
			const cell = element('td', undefined, 'chorus-client-level-cell')
			cell.append(select, save)
			return cell
		}

		function render(clients) {
			list.replaceChildren()
			if (clients.length === 0) {
				list.append(element('p', text.empty, 'chorus-client-empty'))
				return
			}
			const table = element('table', undefined, 'chorus-client-table')
			const head = element('tr')
			for (const label of [text.client, text.level, text.date, '']) {
				const th = element('th', label)
				th.scope = 'col'
				head.append(th)
			}
			const thead = element('thead')
			thead.append(head)
			table.append(thead)

			const body = element('tbody')
			for (const client of clients) {
				const name = client.name === '' ? text.unnamed : client.name
				const row = element('tr')
				row.dataset.id = client.id
				const date = new Date(client.date * 1000)
				const time = element('time', date.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }))
				time.dateTime = date.toISOString()
				const dateCell = element('td')
				// Shown on a phone only, where the table has no column heads.
				dateCell.append(element('span', text.date + ' ', 'chorus-client-date-label'), time)
				const actionCell = element('td', undefined, 'chorus-client-action')
				if (client.revocable) {
					const button = element('button', text.revoke, 'chorus-client-revoke')
					button.type = 'button'
					button.setAttribute('aria-label', text.revoke + ': ' + name)
					button.addEventListener('click', () => change(client, button, 'DELETE', undefined, text.revoked))
					actionCell.append(button)
				}
				row.append(element('td', name, 'chorus-client-name'), levelChoice(client, name), dateCell, actionCell)
				body.append(row)
			}
			table.append(body)
			list.append(table)
		}

		async function refresh() {
			list.setAttribute('aria-busy', 'true')
			try {
				render(((await api(endpoint, 'GET')) || []).map(toClient))
			} catch (e) {
				show(e.message, true)
			} finally {
				list.setAttribute('aria-busy', 'false')
			}
		}

		refresh()
	}

	function start() {
		const oauthList = document.getElementById('chorus-client-list')
		const appList = document.getElementById('chorus-app-client-list')
		if (oauthList === null || appList === null) {
			return
		}
		clientList('chorus-client', initialState('clientsEndpoint'), oauthList.dataset, (entry) => ({
			id: entry.grantId, name: entry.clientName, date: entry.expires, maxLevel: entry.maxLevel, revocable: true,
		}))
		// The words both lists use stand on the first one only. App passwords are revoked in
		// Nextcloud's Security settings.
		clientList('chorus-app-client', initialState('appClientsEndpoint'), { ...oauthList.dataset, ...appList.dataset }, (entry) => ({
			id: entry.tokenId, name: entry.name, date: entry.lastUsed, maxLevel: entry.maxLevel, revocable: false,
		}))
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start)
	} else {
		start()
	}
})()
