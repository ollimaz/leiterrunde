<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Leiterrunde
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Leiterrunde\Module;

/**
 * Sync-Handler mit erweiterten Aktionen (z.B. Family-Lookup), deren Antwort
 * mehr als nur eine Registrierungs-ID enthält. Erbt handle() für V1-Payloads.
 */
interface ISyncHandlerV2 extends ISyncHandler {
	/**
	 * @return array result data merged into the sync response body
	 * @throws \OCA\Leiterrunde\Exception\ApiException
	 */
	public function handleV2(array $payload): array;
}
