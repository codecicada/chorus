<?php
/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @var \OCP\IL10N $l */
/** @var array{securityUrl: string} $_ */
?>
<div id="chorus-clients" class="section chorus-clients">
	<h2><?php p($l->t('MCP clients')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('MCP clients you approved with OAuth. Revoking a client ends its access at once; it has to ask for your approval again. A client can do at most what its level says, and never more than your own grants.')); ?>
	</p>

	<p id="chorus-client-message" class="chorus-client-message" role="status" aria-live="polite" hidden></p>

	<div id="chorus-client-list" class="chorus-client-list" aria-busy="true"
		data-empty="<?php p($l->t('No MCP clients are signed in.')); ?>"
		data-client="<?php p($l->t('Client')); ?>"
		data-level="<?php p($l->t('May at most')); ?>"
		data-level-read="<?php p($l->t('Read only')); ?>"
		data-level-write="<?php p($l->t('Read and write')); ?>"
		data-level-delete="<?php p($l->t('Read, write and delete')); ?>"
		data-level-unset="<?php p($l->t('No limit set')); ?>"
		data-level-none="<?php p($l->t('Nothing')); ?>"
		data-save="<?php p($l->t('Save')); ?>"
		data-saved="<?php p($l->t('Saved')); ?>"
		data-date="<?php p($l->t('Signed in until')); ?>"
		data-unnamed="<?php p($l->t('(no name)')); ?>"
		data-revoke="<?php p($l->t('Revoke')); ?>"
		data-revoked="<?php p($l->t('Revoked')); ?>"
		data-no-confirmation="<?php p($l->t('Password confirmation is not available on this page, so the client was not changed. Reload the page and try again.')); ?>"></div>
</div>
<div id="chorus-app-clients" class="section chorus-clients">
	<h2><?php p($l->t('MCP clients with an app password')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('App passwords that signed in to Chorus. A client can do at most what its level says, and never more than your own grants. The limit covers Chorus only: the same app password still works on WebDAV and Nextcloud\'s other APIs.')); ?>
		<a href="<?php p($_['securityUrl']); ?>"><?php p($l->t('Revoke app passwords under Security')); ?></a>
	</p>

	<p id="chorus-app-client-message" class="chorus-client-message" role="status" aria-live="polite" hidden></p>

	<div id="chorus-app-client-list" class="chorus-client-list" aria-busy="true"
		data-empty="<?php p($l->t('No client signed in with an app password yet.')); ?>"
		data-date="<?php p($l->t('Last used')); ?>"></div>
</div>
