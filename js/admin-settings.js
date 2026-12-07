/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The Chorus admin page: the OAuth switch and grants. Plain script, no build step: it reads
 * Nextcloud's initial state, calls the admin OCS API (OAuthSettingsApiController and
 * GrantsApiController) and builds the list with DOM nodes and textContent only, so no grant
 * value is ever parsed as HTML. Every change first asks for the admin's password through core's
 * OC.PasswordConfirmation, because the API refuses writes without a recent confirmation.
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

	// The message of core's PasswordConfirmationMiddleware (NotConfirmedException).
	const PASSWORD_REFUSED = 'Password confirmation is required'

	function confirmPasswordMessage() {
		return document.getElementById('chorus-grant-list').dataset.confirmPassword
	}

	/**
	 * Resolves once the admin's password is confirmed: at once when the last confirmation is recent,
	 * else after core's password dialog. Rejects when the dialog is cancelled or missing.
	 */
	function confirmPassword() {
		const confirmation = window.OC && window.OC.PasswordConfirmation
		if (!confirmation || typeof confirmation.requirePasswordConfirmation !== 'function') {
			return Promise.reject(new Error(confirmPasswordMessage()))
		}
		return new Promise((resolve, reject) => {
			try {
				confirmation.requirePasswordConfirmation(resolve, {}, () => reject(new Error(confirmPasswordMessage())))
			} catch (e) {
				reject(new Error(confirmPasswordMessage()))
			}
		})
	}

	/**
	 * Calls the API. Resolves with ocs.data; rejects with an Error holding the API's message.
	 * Anything but GET asks for the password first.
	 */
	async function api(endpoint, method, params) {
		if (method !== 'GET') {
			await confirmPassword()
		}
		let url = endpoint
		const init = {
			method,
			credentials: 'same-origin',
			headers: {
				Accept: 'application/json',
				'OCS-APIRequest': 'true',
				requesttoken: requestToken(),
			},
		}
		const query = new URLSearchParams()
		for (const [key, value] of Object.entries(params)) {
			if (value !== null && value !== undefined) {
				query.set(key, String(value))
			}
		}
		if (method === 'POST') {
			init.headers['Content-Type'] = 'application/x-www-form-urlencoded'
			init.body = query.toString()
		} else if (query.toString() !== '') {
			url += '?' + query.toString()
		}

		const response = await fetch(url, init)
		let body = null
		try {
			body = await response.json()
		} catch (e) {
			// Not JSON: fall through to the status text.
		}
		if (!response.ok) {
			const message = (body && body.ocs && body.ocs.meta && body.ocs.meta.message) || (body && body.message)
			if (response.status === 403 && message === PASSWORD_REFUSED) {
				throw new Error(confirmPasswordMessage())
			}
			throw new Error(message || response.status + ' ' + response.statusText)
		}
		return body.ocs.data
	}

	function targetParams(target, id) {
		if (target === 'default') {
			return { default: 'true' }
		}
		return { [target]: id }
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
	 * The OAuth and registration switches (OAuthSettingsApiController).
	 */
	function startOAuth() {
		const enabled = document.getElementById('chorus-oauth-enabled')
		const registration = document.getElementById('chorus-oauth-registration')
		const message = document.getElementById('chorus-oauth-message')
		if (enabled === null || registration === null || message === null) {
			return
		}
		enabled.checked = initialState('oauthEnabled') === true
		registration.checked = initialState('oauthRegistration') === true
		const endpoint = initialState('oauthEndpoint')
		const save = async (checkbox) => {
			enabled.disabled = true
			registration.disabled = true
			message.hidden = true
			try {
				const data = await api(endpoint, 'POST', {
					enabled: enabled.checked ? 'true' : 'false',
					registration: registration.checked ? 'true' : 'false',
				})
				enabled.checked = data.enabled === true
				registration.checked = data.registration === true
				message.textContent = document.getElementById('chorus-grant-list').dataset.saved
				message.classList.remove('chorus-grant-message--error')
			} catch (e) {
				checkbox.checked = !checkbox.checked
				message.textContent = e.message
				message.classList.add('chorus-grant-message--error')
			} finally {
				message.hidden = false
				enabled.disabled = false
				registration.disabled = false
			}
		}
		enabled.addEventListener('change', () => save(enabled))
		registration.addEventListener('change', () => save(registration))
	}

	/**
	 * The fallback grant select (GrantsApiController::setFallback).
	 */
	function startFallback() {
		const select = document.getElementById('chorus-fallback')
		const message = document.getElementById('chorus-fallback-message')
		if (select === null || message === null) {
			return
		}
		const endpoint = initialState('fallbackEndpoint')
		let current = select.value
		select.addEventListener('change', async () => {
			select.disabled = true
			message.hidden = true
			try {
				const data = await api(endpoint, 'POST', { level: select.value })
				current = data.level
				select.value = current
				message.textContent = document.getElementById('chorus-grant-list').dataset.saved
				message.classList.remove('chorus-grant-message--error')
			} catch (e) {
				select.value = current
				message.textContent = e.message
				message.classList.add('chorus-grant-message--error')
			} finally {
				message.hidden = false
				select.disabled = false
			}
		})
	}

	function start() {
		startOAuth()
		startFallback()
		const root = document.getElementById('chorus-grants')
		if (root === null) {
			return
		}
		const endpoint = initialState('endpoint')
		const apps = initialState('apps')
		const levels = initialState('levels')

		const form = document.getElementById('chorus-grant-form')
		const list = document.getElementById('chorus-grant-list')
		const message = document.getElementById('chorus-grant-message')
		const text = list.dataset

		function show(textContent, isError) {
			message.textContent = textContent
			message.classList.toggle('chorus-grant-message--error', isError)
			message.hidden = false
		}

		function levelSelect(selected) {
			const select = element('select')
			for (const level of levels) {
				const option = element('option', level)
				option.value = level
				option.selected = level === selected
				select.append(option)
			}
			return select
		}

		for (const app of [...apps].sort()) {
			const option = element('option', app)
			option.value = app
			form.elements.app.append(option)
		}
		form.elements.level.replaceWith(Object.assign(levelSelect('read'), { name: 'level' }))

		const idField = form.querySelector('.chorus-grant-id')
		function syncTarget() {
			const isDefault = form.elements.target.value === 'default'
			idField.hidden = isDefault
			form.elements.id.required = !isDefault
		}
		form.elements.target.addEventListener('change', syncTarget)
		syncTarget()

		async function change(method, params) {
			try {
				await api(endpoint, method, params)
				show(text.saved, false)
				await refresh()
				return true
			} catch (e) {
				show(e.message, true)
				return false
			}
		}

		function render(grants) {
			list.replaceChildren()
			if (grants.length === 0) {
				list.append(element('p', text.empty, 'chorus-grant-empty'))
				return
			}
			const byApp = new Map()
			for (const grant of grants) {
				if (!byApp.has(grant.app)) {
					byApp.set(grant.app, [])
				}
				byApp.get(grant.app).push(grant)
			}
			// One table for every app. Each app is a tbody whose first cell spans its rows, so the
			// grants stay grouped by app without repeating a header per app.
			const table = element('table', undefined, 'chorus-grant-table')
			const head = element('tr')
			for (const label of [text.app, text.target, text.level]) {
				const th = element('th', label)
				th.scope = 'col'
				head.append(th)
			}
			const actionHead = element('th')
			actionHead.scope = 'col'
			head.append(actionHead)
			const thead = element('thead')
			thead.append(head)
			table.append(thead)

			const order = { default: 0, group: 1, user: 2 }
			for (const app of [...byApp.keys()].sort()) {
				const body = element('tbody', undefined, 'chorus-grant-app')
				body.dataset.app = app
				const rows = byApp.get(app).sort((a, b) => order[a.target] - order[b.target] || String(a.id).localeCompare(String(b.id)))
				rows.forEach((grant, index) => {
					const row = element('tr')
					row.dataset.target = grant.target
					row.dataset.id = grant.id === null ? '' : grant.id
					if (index === 0) {
						const appCell = element('th', app, 'chorus-grant-app-name')
						appCell.scope = 'rowgroup'
						appCell.rowSpan = rows.length
						row.append(appCell)
					}

					const who = grant.target === 'default' ? text.default : text[grant.target] + ' ' + grant.id
					const whoCell = element('td', undefined, 'chorus-grant-who')
					if (grant.target === 'default') {
						whoCell.append(element('span', text.default))
					} else {
						whoCell.append(element('span', text[grant.target], 'chorus-grant-kind'), element('span', grant.id, 'chorus-grant-id-value'))
					}

					const select = levelSelect(grant.level)
					select.setAttribute('aria-label', text.level + ': ' + app + ', ' + who)
					select.addEventListener('change', async () => {
						if (!await change('POST', { app, level: select.value, ...targetParams(grant.target, grant.id) })) {
							select.value = grant.level
						}
					})
					const remove = element('button', text.remove, 'chorus-grant-remove')
					remove.type = 'button'
					remove.setAttribute('aria-label', text.remove + ': ' + app + ', ' + who)
					remove.addEventListener('click', () => change('DELETE', { app, ...targetParams(grant.target, grant.id) }))
					const levelCell = element('td')
					levelCell.append(select)
					const actionCell = element('td', undefined, 'chorus-grant-action')
					actionCell.append(remove)
					row.append(whoCell, levelCell, actionCell)
					body.append(row)
				})
				table.append(body)
			}
			list.append(table)
		}

		async function refresh() {
			list.setAttribute('aria-busy', 'true')
			try {
				render(await api(endpoint, 'GET', {}))
			} catch (e) {
				show(e.message, true)
			} finally {
				list.setAttribute('aria-busy', 'false')
			}
		}

		form.addEventListener('submit', async (event) => {
			event.preventDefault()
			const target = form.elements.target.value
			const params = {
				app: form.elements.app.value.trim(),
				level: form.elements.level.value,
				...targetParams(target, form.elements.id.value.trim()),
			}
			const button = form.querySelector('button[type="submit"]')
			button.disabled = true
			try {
				if (await change('POST', params)) {
					form.elements.id.value = ''
				}
			} finally {
				button.disabled = false
			}
		})

		refresh()
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start)
	} else {
		start()
	}
})()
