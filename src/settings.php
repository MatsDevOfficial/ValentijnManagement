<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

final class SettingsRepository
{
    public static function get(string $key, string $default = ''): string
    {
        $row = fetch_one('SELECT setting_value FROM settings WHERE setting_key = :key', [':key' => $key]);
        return is_array($row) ? (string) $row['setting_value'] : $default;
    }

    public static function prices(): array
    {
        return [
            'roos' => (int) self::get('price_roos', '0'),
            'lolly' => (int) self::get('price_lolly', '0'),
        ];
    }

    public static function pricing_configured(): bool
    {
        $prices = self::prices();
        return $prices['roos'] > 0 && $prices['lolly'] > 0;
    }

    public static function stock(): array
    {
        $roseStock = self::get('stock_roos');
        $lollyStock = self::get('stock_lolly');
        return [
            'roos' => $roseStock === '' ? null : (int) $roseStock,
            'lolly' => $lollyStock === '' ? null : (int) $lollyStock,
        ];
    }

    public static function stock_configured(): bool
    {
        $stock = self::stock();
        return $stock['roos'] !== null && $stock['lolly'] !== null;
    }

    public static function save_stock(string $roos, string $lolly): void
    {
        $stock = [
            'stock_roos' => self::parse_stock($roos, 'rozen'),
            'stock_lolly' => self::parse_stock($lolly, 'lolly\'s'),
        ];
        transaction(static function () use ($stock): void {
            foreach ($stock as $key => $count) {
                self::set($key, (string) $count);
            }
        });
    }

    /**
     * Change stock inside the current order transaction.
     * The immediate transaction serializes concurrent order submissions.
     */
    public static function adjust_stock(string $product, int $delta): void
    {
        if (!in_array($product, ['roos', 'lolly'], true)) {
            throw new InvalidArgumentException('Ongeldig voorraadproduct.');
        }
        $key = 'stock_' . $product;
        $current = self::get($key);
        if ($current === '') {
            throw new ValidationException('Een beheerder moet eerst de voorraad van rozen en lolly\'s instellen.');
        }
        $next = (int) $current + $delta;
        if ($next < 0) {
            throw new ValidationException('Onvoldoende voorraad voor ' . ($product === 'roos' ? 'rozen' : 'lolly\'s') . '.');
        }
        if ($next > 999999) {
            throw new ValidationException('De voorraad kan maximaal 999.999 stuks bevatten.');
        }
        self::set($key, (string) $next);
    }

    public static function save_configuration(string $roos, string $lolly, string $deadline): void
    {
        $prices = [
            'price_roos' => self::parse_price($roos, 'roos'),
            'price_lolly' => self::parse_price($lolly, 'lolly'),
        ];
        $deadlineValue = self::parse_deadline($deadline);
        transaction(static function () use ($prices, $deadlineValue): void {
            foreach ($prices as $key => $cents) {
                self::set($key, (string) $cents);
            }
            self::set('order_deadline', $deadlineValue === null ? '' : (string) $deadlineValue);
        });
    }

    public static function deadline(): ?int
    {
        $value = self::get('order_deadline');
        return $value === '' ? null : (int) $value;
    }

    public static function orders_open(): bool
    {
        $deadline = self::deadline();
        return $deadline === null || time() <= $deadline;
    }

    public static function deadline_input(): string
    {
        $deadline = self::deadline();
        return $deadline === null ? '' : date('Y-m-d\TH:i', $deadline);
    }

    public static function money(int $cents): string
    {
        return '€ ' . number_format($cents / 100, 2, ',', '.');
    }

    public static function cash_by_seller(int $viewerId): array
    {
        $prices = self::prices();
        $rows = fetch_all(
            'SELECT u.id, u.first_name, u.last_name, u.class_name,
                    SUM(CASE WHEN c.product = \'roos\' THEN 1 ELSE 0 END) AS roses,
                    SUM(CASE WHEN c.product = \'lolly\' THEN 1 ELSE 0 END) AS lollies,
                    COUNT(c.id) AS total_cards
             FROM users u
             LEFT JOIN cards c ON c.entered_by = u.id AND c.held_at IS NULL
                  AND NOT EXISTS (
                      SELECT 1 FROM user_name_keys k
                      WHERE k.user_id = :viewer_id AND k.name_key = c.recipient_key
                  )
             WHERE u.role = \'seller\' AND u.approved = 1
             GROUP BY u.id
             ORDER BY u.last_name COLLATE NOCASE, u.first_name COLLATE NOCASE',
            [':viewer_id' => $viewerId]
        );
        return array_map(
            static function (array $row) use ($prices): array {
                $row['amount_cents'] = (int) $row['roses'] * $prices['roos']
                    + (int) $row['lollies'] * $prices['lolly'];
                return $row;
            },
            $rows
        );
    }

    public static function purchase_totals(int $viewerId): array
    {
        $row = fetch_one(
            'SELECT
                SUM(CASE WHEN product = \'roos\' THEN 1 ELSE 0 END) AS roses,
                SUM(CASE WHEN product = \'lolly\' THEN 1 ELSE 0 END) AS lollies
             FROM cards c
             WHERE c.held_at IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM user_name_keys k
                   WHERE k.user_id = :viewer_id AND k.name_key = c.recipient_key
               )',
            [':viewer_id' => $viewerId]
        ) ?? [];
        return ['roos' => (int) ($row['roses'] ?? 0), 'lolly' => (int) ($row['lollies'] ?? 0)];
    }

    public static function wipe_action_data(): void
    {
        transaction(static function (): void {
            query('DELETE FROM cards');
            query('DELETE FROM invitations');
            query('DELETE FROM users WHERE role = \'seller\'');
            query('DELETE FROM login_attempts');
            query('DELETE FROM settings');
        });
    }

    private static function set(string $key, string $value): void
    {
        query(
            'INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)
             ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value',
            [':key' => $key, ':value' => $value]
        );
    }

    private static function parse_price(string $value, string $product): int
    {
        $normalized = str_replace([' ', ','], ['', '.'], trim($value));
        if (preg_match('/\A\d{1,5}(?:\.\d{1,2})?\z/D', $normalized) !== 1) {
            throw new ValidationException('Vul voor ' . $product . ' een prijs met maximaal 2 decimalen in.');
        }
        $parts = explode('.', $normalized, 2);
        $cents = (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
        if ($cents <= 0 || $cents > 9999999) {
            throw new ValidationException('De prijs moet groter zijn dan € 0,00.');
        }
        return $cents;
    }

    private static function parse_stock(string $value, string $product): int
    {
        $value = trim($value);
        if (preg_match('/\A\d{1,6}\z/D', $value) !== 1) {
            throw new ValidationException('Vul voor ' . $product . ' een geheel aantal van 0 tot en met 999.999 in.');
        }
        return (int) $value;
    }

    private static function parse_deadline(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new ValidationException('Kies een geldige sluitingstijd.');
        }
        return $date->getTimestamp();
    }
}
