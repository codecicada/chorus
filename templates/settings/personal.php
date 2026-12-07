<?php
/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @var \OCP\IL10N $l */
?>
<div id="chorus-clients" class="section">
	<h2><?php p($l->t('MCP clients')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('MCP clients you approved with OAuth. Revoking a client ends its access at once; it has to ask for your approval again. App passwords are under Security.')); ?>
	</p>

	<p id="chorus-client-message" class="chorus-client-message" role="status" aria-live="polite" hidden></p>

	<div id="chorus-client-list" class="chorus-client-list" aria-busy="true"
		data-empty="<?php p($l->t('No MCP clients are signed in.')); ?>"
		data-client="<?php p($l->t('Client')); ?>"
		data-expires="<?php p($l->t('Signed in until')); ?>"
		data-unnamed="<?php p($l->t('(no name)')); ?>"
		data-revoke="<?php p($l->t('Revoke')); ?>"
		data-revoked="<?php p($l->t('Revoked')); ?>"
		data-no-confirmation="<?php p($l->t('Password confirmation is not available on this page, so the client was not revoked. Reload the page and try again.')); ?>"></div>
</div>
