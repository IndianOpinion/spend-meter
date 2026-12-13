<?php

declare(strict_types=1);

namespace IndianOpinion\SpendMeter;

use IndianOpinion\SpendMeter\Store\PersonalData;
use Throwable;

/**
 * WordPress personal data exporter and eraser for the ledger.
 *
 * A ledger row holds the id of the user who was logged in when the call was
 * recorded, and the caller's meta. The exporter lists those rows. The
 * eraser clears user_id and meta on them and keeps the rest of the row
 * (amounts, tokens, model, purpose), which is the site's cost record and no
 * longer points at the person. A site that must keep the link can return
 * false from the spend_meter_privacy_erase filter: the eraser then changes
 * nothing and reports the rows as retained.
 */
final class Privacy
{
    public const ID = 'spend-meter';
    public const PAGE = 100;

    /**
     * @param mixed $exporters
     * @return array<mixed>
     */
    public static function registerExporter(mixed $exporters = []): array
    {
        $exporters = is_array($exporters) ? $exporters : [];
        $exporters[self::ID] = [
            'exporter_friendly_name' => 'Spend meter ledger',
            'callback' => [self::class, 'export'],
        ];

        return $exporters;
    }

    /**
     * @param mixed $erasers
     * @return array<mixed>
     */
    public static function registerEraser(mixed $erasers = []): array
    {
        $erasers = is_array($erasers) ? $erasers : [];
        $erasers[self::ID] = [
            'eraser_friendly_name' => 'Spend meter ledger',
            'callback' => [self::class, 'erase'],
        ];

        return $erasers;
    }

    /**
     * @return array{data: list<array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: string}>}>, done: bool}
     */
    public static function export(string $email, int $page = 1): array
    {
        $userId = self::userId($email);
        $store = Plugin::instance()->store();
        if ($userId <= 0 || !$store instanceof PersonalData) {
            return ['data' => [], 'done' => true];
        }
        $page = max(1, $page);
        try {
            $rows = $store->rowsForUser($userId, ($page - 1) * self::PAGE, self::PAGE);
        } catch (Throwable $e) {
            Logger::error('privacy', 'personal data export failed: ' . $e->getMessage());
            return ['data' => [], 'done' => true];
        }
        $items = [];
        foreach ($rows as $row) {
            $cost = null === ($row['cost'] ?? null) ? '' : Money::nanosToDecimal((int) $row['cost']) . ' ' . (string) ($row['currency'] ?? '');
            $fields = [
                'Recorded (UTC)' => (string) ($row['created_at'] ?? ''),
                'Site' => (string) ($row['blog_id'] ?? ''),
                'Purpose' => (string) ($row['purpose'] ?? ''),
                'Caller' => (string) ($row['caller'] ?? ''),
                'Provider' => (string) ($row['provider'] ?? ''),
                'Model' => (string) ($row['model'] ?? ''),
                'Status' => (string) ($row['status'] ?? ''),
                'Cost' => trim($cost),
                'Meta' => (string) ($row['meta'] ?? ''),
            ];
            $data = [];
            foreach ($fields as $name => $value) {
                $data[] = ['name' => $name, 'value' => $value];
            }
            $items[] = [
                'group_id' => self::ID,
                'group_label' => 'Model spend ledger',
                'item_id' => self::ID . '-' . (string) ($row['id'] ?? ''),
                'data' => $data,
            ];
        }

        return ['data' => $items, 'done' => count($rows) < self::PAGE];
    }

    /**
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public static function erase(string $email, int $page = 1): array
    {
        $none = ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        $userId = self::userId($email);
        $store = Plugin::instance()->store();
        if ($userId <= 0 || !$store instanceof PersonalData) {
            return $none;
        }
        try {
            if (true !== apply_filters('spend_meter_privacy_erase', true, $userId)) {
                $rows = $store->rowsForUser($userId, 0, 1);
                return [] === $rows ? $none : [
                    'items_removed' => false,
                    'items_retained' => true,
                    'messages' => ['Spend meter ledger rows for this user were kept, as this site requires.'],
                    'done' => true,
                ];
            }
            $changed = $store->anonymiseUser($userId, self::PAGE);
        } catch (Throwable $e) {
            Logger::error('privacy', 'personal data erasure failed: ' . $e->getMessage());
            return [
                'items_removed' => false,
                'items_retained' => true,
                'messages' => ['Spend meter ledger rows could not be anonymised; try again.'],
                'done' => true,
            ];
        }

        return [
            'items_removed' => $changed > 0,
            'items_retained' => false,
            'messages' => $changed > 0
                ? ['Spend meter ledger rows were kept as the cost record, with the user id and meta removed.']
                : [],
            'done' => $changed < self::PAGE,
        ];
    }

    private static function userId(string $email): int
    {
        if ('' === $email) {
            return 0;
        }
        $user = get_user_by('email', $email);

        return false === $user ? 0 : (int) $user->ID;
    }
}
