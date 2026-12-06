<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Calendar;

use OCA\DAV\CalDAV\Auth\CustomPrincipalPlugin;
use OCA\DAV\CalDAV\EmbeddedCalDavServer;
use OCA\DAV\CalDAV\Schedule\Plugin as SchedulePlugin;
use Sabre\DAV\Exception as DavException;
use Sabre\HTTP\Request;
use Sabre\HTTP\Response;

/**
 * Reads, replaces and deletes one calendar object as a CalDAV client would, as the given user.
 *
 * OCP\Calendar has no update or delete, so this runs GET, PUT and DELETE requests on Nextcloud's
 * embedded CalDAV server, OCA\DAV\CalDAV\EmbeddedCalDavServer (internal to the dav app), the way
 * OCA\DAV\CalDAV\CalendarImpl::createFromString() does for creates. The calendar's permissions,
 * the trash bin and change tracking apply as for any CalDAV client.
 *
 * No other file of this provider touches OCA\DAV, so unit tests mock this class.
 */
class CalDavGateway {
	public const NOT_FOUND = 404;
	public const PRECONDITION_FAILED = 412;

	/**
	 * Whether $name is one path segment: one calendar in the home, or one object in a calendar.
	 *
	 * rawurlencode() keeps "." and "..", and Sabre resolves them as dot segments, so an object
	 * named so would be the calendar or the calendar home. A "/" would reach into another path.
	 */
	public static function isPathSegment(string $name): bool {
		return $name !== '' && $name !== '.' && $name !== '..' && !str_contains($name, '/');
	}

	/**
	 * @return array{data: string, etag: string}|int the object, or the HTTP status of the failure
	 */
	public function get(string $userId, string $calendarUri, string $objectUri): array|int {
		$response = $this->request($userId, 'GET', $calendarUri, $objectUri);
		$status = $response->getStatus();
		if ($status !== 200) {
			return $status;
		}
		return ['data' => $response->getBodyAsString(), 'etag' => (string)$response->getHeader('ETag')];
	}

	/**
	 * Replaces the object if its ETag still matches. Returns the HTTP status (2xx on success).
	 */
	public function put(string $userId, string $calendarUri, string $objectUri, string $data, string $etag): int {
		return $this->request($userId, 'PUT', $calendarUri, $objectUri, $data, [
			'If-Match' => $etag,
			'Content-Type' => 'text/calendar; charset=utf-8',
		])->getStatus();
	}

	/**
	 * Deletes the object (to the calendar trash bin) if its ETag still matches.
	 */
	public function delete(string $userId, string $calendarUri, string $objectUri, string $etag): int {
		return $this->request($userId, 'DELETE', $calendarUri, $objectUri, null, ['If-Match' => $etag])->getStatus();
	}

	/**
	 * @param array<string, string> $headers
	 */
	private function request(string $userId, string $method, string $calendarUri, string $objectUri, ?string $body = null, array $headers = []): Response {
		if (!self::isPathSegment($calendarUri) || !self::isPathSegment($objectUri)) {
			return new Response(self::NOT_FOUND);
		}
		$server = (new EmbeddedCalDavServer(false))->getServer();
		$auth = $server->getPlugin('auth');
		if ($auth instanceof CustomPrincipalPlugin) {
			// With a principal set, the auth plugin trusts it and checks no credentials.
			$auth->setCurrentPrincipal('principals/users/' . $userId);
		}
		$path = 'calendars/' . rawurlencode($userId) . '/' . rawurlencode($calendarUri) . '/' . rawurlencode($objectUri);
		$schedule = $server->getPlugin('caldav-schedule');
		if ($schedule instanceof SchedulePlugin) {
			// As CalendarImpl::createFromString() does: the scheduling plugin needs the object's path.
			// It compares it with Request::getPath(), which is URL-decoded, so this path stays decoded;
			// The isPathSegment() check above keeps it on the same object as the encoded request path.
			$schedule->setPathOfCalendarObjectChange('calendars/' . $userId . '/' . $calendarUri . '/' . $objectUri);
		}
		$request = new Request($method, $server->getBaseUri() . $path, $headers, $body);
		$request->setBaseUrl($server->getBaseUri());
		// Plugins read the server's own request (beforeWriteContent, scheduling), so it must be this one.
		$server->httpRequest = $request;
		$response = new Response();
		try {
			$server->invokeMethod($request, $response, false);
		} catch (DavException $e) {
			$response->setStatus($e->getHTTPCode());
		}
		return $response;
	}
}
