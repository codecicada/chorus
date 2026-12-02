<?php
/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @var \OCP\IL10N $l */
/** @var array{message: string} $_ */
?>
<div class="guest-box">
	<h2><?php p($l->t('This connection cannot go on')); ?></h2>
	<p><?php p($_['message']); ?></p>
</div>
