<?php
/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @var \OCP\IL10N $l */
/** @var array{client: string, host: string, clientHost: ?string, loopbackOnly: bool, user: string, nonce: string, action: string, requesttoken: string} $_ */
?>
<div class="guest-box chorus-consent">
	<h2><?php p($l->t('Connect %s to Chorus?', [$_['client']])); ?></h2>
	<p>
		<?php p($l->t('%1$s will use the MCP tools of Chorus as %2$s, with your permissions and grants.', [$_['client'], $_['user']])); ?>
	</p>
	<?php if ($_['clientHost'] !== null): ?>
	<p>
		<?php p($l->t('%1$s describes itself at %2$s.', [$_['client'], $_['clientHost']])); ?>
	</p>
	<?php endif; ?>
	<?php if ($_['loopbackOnly']): ?>
	<p>
		<?php p($l->t('This client returns you to your own computer: it runs there, not on a website.')); ?>
	</p>
	<?php endif; ?>
	<p>
		<?php p($l->t('After you allow it, your browser returns to %s. Allow only a client you have just started yourself.', [$_['host']])); ?>
	</p>
	<form method="post" action="<?php p($_['action']); ?>">
		<input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
		<input type="hidden" name="nonce" value="<?php p($_['nonce']); ?>">
		<button type="submit" name="decision" value="deny"><?php p($l->t('Deny')); ?></button>
		<button type="submit" name="decision" value="allow" class="primary"><?php p($l->t('Allow')); ?></button>
	</form>
</div>
