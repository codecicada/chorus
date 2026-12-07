<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Talk\RoomPresets;

/**
 * Stub of Talk's room parameters (Talk 24.0.8), for the unit tests only.
 */
enum Parameter: string {
	case ROOM_TYPE = 'roomType';
	case READ_ONLY = 'readOnly';
	case LOBBY_STATE = 'lobbyState';
	case RECORDING_CONSENT = 'recordingConsent';
	case LISTABLE = 'listable';
	case MESSAGE_EXPIRATION = 'messageExpiration';
	case SIP_ENABLED = 'sipEnabled';
	case PERMISSIONS = 'permissions';
	case MENTION_PERMISSIONS = 'mentionPermissions';
}
