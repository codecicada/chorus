<?php
/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

use OCA\Chorus\Log\CallKind;
use OCA\Chorus\Log\ToolCallLog;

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

<div id="chorus-tool-calls" class="section">
	<h2><?php p($l->t('What your MCP clients did')); ?></h2>
	<p class="settings-hint">
		<?php p($l->t('The tool calls of your MCP clients, newest first. Chorus keeps the tool, the outcome and what a call was about, such as a path or an id. It never keeps content, titles, search terms, messages or results. Entries are deleted after %1$s days. For each client, only the newest %2$s changes, %3$s reads and %4$s rejected calls are kept.', [ToolCallLog::KEEP_DAYS, number_format(CallKind::Change->limit()), number_format(CallKind::Read->limit()), number_format(CallKind::Rejected->limit())])); ?>
	</p>

	<p id="chorus-tool-call-message" class="chorus-tool-call-message" role="status" aria-live="polite" hidden></p>

	<div id="chorus-tool-call-list" aria-busy="true"
		data-empty="<?php p($l->t('No MCP client has called a tool yet.')); ?>"
		data-time="<?php p($l->t('Time')); ?>"
		data-client="<?php p($l->t('Client')); ?>"
		data-tool="<?php p($l->t('Tool')); ?>"
		data-target="<?php p($l->t('Target')); ?>"
		data-outcome="<?php p($l->t('Outcome')); ?>"
		data-kind-oauth="<?php p($l->t('OAuth')); ?>"
		data-kind-app-password="<?php p($l->t('App password')); ?>"
		data-kind-password="<?php p($l->t('Login password')); ?>"
		data-unnamed="<?php p($l->t('(no name)')); ?>"
		data-unknown-tool="<?php p($l->t('(unknown tool)')); ?>"
		data-outcome-started="<?php p($l->t('Not finished')); ?>"
		data-outcome-ok="<?php p($l->t('Done')); ?>"
		data-outcome-error="<?php p($l->t('Error')); ?>"
		data-outcome-invalid="<?php p($l->t('Invalid arguments')); ?>"
		data-outcome-refused="<?php p($l->t('Not allowed')); ?>"
		data-outcome-unknown="<?php p($l->t('No such tool')); ?>"
		data-outcome-failed="<?php p($l->t('Failed')); ?>"></div>
	<button id="chorus-tool-call-more" type="button" hidden><?php p($l->t('Show more')); ?></button>
</div>
