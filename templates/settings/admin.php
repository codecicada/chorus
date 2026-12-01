<?php
/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @var \OCP\IL10N $l */
/** @var array{fallback: string} $_ */
?>
<div id="chorus-grants" class="section">
	<h2><?php p($l->t('Grants')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('A grant decides which MCP tools of an app a user can reach: none, read, write or delete. A user\'s own grant wins; otherwise the highest grant of their groups; otherwise the app default; otherwise %s.', [$_['fallback']])); ?>
	</p>

	<form id="chorus-grant-form" class="chorus-grant-form">
		<label>
			<span><?php p($l->t('App')); ?></span>
			<input type="text" name="app" list="chorus-grant-apps" required autocomplete="off" spellcheck="false">
		</label>
		<datalist id="chorus-grant-apps"></datalist>
		<label>
			<span><?php p($l->t('For')); ?></span>
			<select name="target">
				<option value="user"><?php p($l->t('User')); ?></option>
				<option value="group"><?php p($l->t('Group')); ?></option>
				<option value="default"><?php p($l->t('Everyone (app default)')); ?></option>
			</select>
		</label>
		<label class="chorus-grant-id">
			<span><?php p($l->t('User or group id')); ?></span>
			<input type="text" name="id" autocomplete="off" spellcheck="false">
		</label>
		<label>
			<span><?php p($l->t('Level')); ?></span>
			<select name="level"></select>
		</label>
		<button type="submit" class="primary"><?php p($l->t('Set grant')); ?></button>
	</form>

	<p id="chorus-grant-message" class="chorus-grant-message" role="status" aria-live="polite" hidden></p>

	<div id="chorus-grant-list" class="chorus-grant-list" aria-busy="true"
		data-empty="<?php p($l->t('No grants. Every user gets %s on every app.', [$_['fallback']])); ?>"
		data-remove="<?php p($l->t('Remove')); ?>"
		data-user="<?php p($l->t('User')); ?>"
		data-group="<?php p($l->t('Group')); ?>"
		data-default="<?php p($l->t('Everyone (app default)')); ?>"
		data-target="<?php p($l->t('For')); ?>"
		data-level="<?php p($l->t('Level')); ?>"
		data-saved="<?php p($l->t('Saved')); ?>"></div>
</div>
