<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter\Store;

/**
 * Optional store capability for the WordPress personal data exporter and
 * eraser. Kept apart from Store so a site that supplies its own store does
 * not break; without it the exporter and eraser report nothing found.
 */
interface PersonalData
{
    /**
     * Ledger rows whose user_id is the given user, oldest first.
     *
     * @return list<array<string, mixed>>
     * @throws StoreException
     */
    public function rowsForUser(int $userId, int $offset, int $limit): array;

    /**
     * Clear user_id and meta on up to $limit rows of the user. Returns how
     * many rows changed. Amounts, tokens and the rest of the row stay.
     *
     * @throws StoreException
     */
    public function anonymiseUser(int $userId, int $limit): int;
}
