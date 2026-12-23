<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Chorus\Providers\Files\Documents;

/**
 * A document this tool does not read. The message is for the client, so it holds no text of the
 * document and no server path: Chorus does not mark tool errors as untrusted.
 */
final class DocumentException extends \RuntimeException {
	public static function unsupported(): self {
		return new self('Not a DOCX, XLSX, PPTX, ODT, ODS or ODP document');
	}

	public static function oldFormat(): self {
		return new self('An old binary Office format (such as .doc, .xls or .ppt), which this tool cannot read. Save it as DOCX, XLSX or PPTX first');
	}

	public static function encrypted(): self {
		return new self('The document is protected with a password');
	}

	public static function damaged(): self {
		return new self('The document is damaged');
	}

	public static function documentType(): self {
		return new self('The document has a DOCTYPE, which this tool refuses');
	}

	public static function limit(string $what, int $limit): self {
		return new self(sprintf('The document has more than %d %s, the most this tool reads', $limit, $what));
	}
}
