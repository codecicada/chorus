<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Chorus contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Db;

/**
 * Stub of the News app (29.0.0), for unit tests only. Only what Chorus uses, with the app's
 * signatures. Unlike the other stubs it keeps what is set, as the provider builds a new filter
 * itself.
 */
class Filter {
	private ?int $id = null;
	private ?int $feedId = null;
	private ?string $titleKeywords = null;
	private ?string $bodyKeywords = null;
	private ?string $urlKeywords = null;

	public function getId(): ?int {
		return $this->id;
	}

	public function setId(int $id): void {
		$this->id = $id;
	}

	public function getFeedId(): ?int {
		return $this->feedId;
	}

	public function getTitleKeywords(): ?string {
		return $this->titleKeywords;
	}

	public function getBodyKeywords(): ?string {
		return $this->bodyKeywords;
	}

	public function getUrlKeywords(): ?string {
		return $this->urlKeywords;
	}

	public function setFeedId(?int $feedId = null): self {
		$this->feedId = $feedId;
		return $this;
	}

	public function setTitleKeywords(?string $titleKeywords = null): self {
		$this->titleKeywords = $titleKeywords;
		return $this;
	}

	public function setBodyKeywords(?string $bodyKeywords = null): self {
		$this->bodyKeywords = $bodyKeywords;
		return $this;
	}

	public function setUrlKeywords(?string $urlKeywords = null): self {
		$this->urlKeywords = $urlKeywords;
		return $this;
	}
}
