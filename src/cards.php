<?php
declare(strict_types=1);

if (!defined('VALENTIJN_APP')) {
    http_response_code(403);
    exit;
}

final class CardRepository
{
    /**
     * Zichtbaarheidsvoorwaarde voor alle kaartjes-queries.
     * Kaartjes die aan de ingelogde gebruiker gericht zijn, worden op database-niveau
     * uitgesloten — ook bij schrijfacties, zodat ID-raden niets oplevert.
     * $alias is een interne, vaste SQL-alias en nooit gebruikersinvoer.
     */
    private static function visibility_clause(string $alias = 'c'): string
    {
        return 'NOT EXISTS (
            SELECT 1 FROM user_name_keys k
            WHERE k.user_id = :viewer_id AND k.name_key = ' . $alias . '.recipient_key
        )';
    }

    private static function select_columns(): string
    {
        return 'c.id, c.product, c.recipient, c.recipient_class, c.recipient_key, c.message, c.anonymous,
                c.entered_at, c.delivered_at, c.held_at,
                u.first_name || \' \' || u.last_name AS delivered_by_name,
                h.first_name || \' \' || h.last_name AS held_by_name';
    }

    private static function joins(): string
    {
        return 'FROM cards c
                LEFT JOIN users u ON u.id = c.delivered_by
                LEFT JOIN users h ON h.id = c.held_by';
    }

    public static function is_self_recipient(int $userId, string $recipientKey): bool
    {
        $row = fetch_one(
            'SELECT 1 AS hit FROM user_name_keys WHERE user_id = :id AND name_key = :key LIMIT 1',
            [':id' => $userId, ':key' => $recipientKey]
        );
        return $row !== null;
    }

    /** @return array{0:string,1:string,2:string,3:string,4:string} */
    private static function validate_fields(
        string $product,
        string $recipient,
        string $recipientClass,
        string $message
    ): array
    {
        $product = trim($product);
        $recipient = trim($recipient);
        $recipientClass = trim($recipientClass);
        $message = trim($message);

        if (!in_array($product, ['roos', 'lolly'], true)) {
            throw new ValidationException('Kies een product: roos of lolly.');
        }
        if ($recipient === '' || mb_strlen($recipient, 'UTF-8') > 100) {
            throw new ValidationException('Vul de ontvanger in (maximaal 100 tekens).');
        }
        if (mb_strlen($recipientClass, 'UTF-8') > 60) {
            throw new ValidationException('De klas mag maximaal 60 tekens bevatten.');
        }
        if (mb_strlen($message, 'UTF-8') > 500) {
            throw new ValidationException('Het bericht mag maximaal 500 tekens bevatten.');
        }
        $recipientKey = normalize_name($recipient);
        if ($recipientKey === '') {
            throw new ValidationException('De ontvanger bevat geen bruikbare naam.');
        }
        return [$product, $recipient, $recipientKey, $recipientClass, $message];
    }

    /**
     * Neem een papieren kaartje over. De afzender wordt alléén gevalideerd en
     * bewust niet opgeslagen: na het invoeren bestaat hij nergens meer in het systeem.
     * Bij 'anoniem' is geen afzender nodig en wordt het kaartje als anoniem gemarkeerd.
     */
    public static function create(
        int $userId,
        string $product,
        string $recipient,
        string $sender,
        string $message,
        bool $anonymous = false,
        string $recipientClass = ''
    ): int {
        return transaction(static function () use (
            $userId,
            $product,
            $recipient,
            $sender,
            $message,
            $anonymous,
            $recipientClass
        ): int {
            if (!SettingsRepository::orders_open()) {
                throw new ValidationException('De sluitingstijd is verstreken. Er kunnen geen nieuwe bestellingen meer worden ingevoerd.');
            }
            if (!SettingsRepository::pricing_configured()) {
                throw new ValidationException('Een beheerder moet eerst de prijzen van rozen en lolly\'s instellen.');
            }
            if (!SettingsRepository::stock_configured()) {
                throw new ValidationException('Een beheerder moet eerst de voorraad van rozen en lolly\'s instellen.');
            }
            [$product, $recipient, $recipientKey, $recipientClass, $message] =
                self::validate_fields($product, $recipient, $recipientClass, $message);

            if (!$anonymous) {
                $sender = trim($sender);
                if ($sender === '' || mb_strlen($sender, 'UTF-8') > 100) {
                    throw new ValidationException('Vul de afzender in of kies "Anoniem".');
                }
            }
            if (self::is_self_recipient($userId, $recipientKey)) {
                throw new ValidationException('Dit kaartje is aan jezelf gericht en mag niet door jou worden ingevoerd.');
            }

            SettingsRepository::adjust_stock($product, -1);
            query(
                'INSERT INTO cards (product, recipient, recipient_class, recipient_key, message, anonymous, entered_by, entered_at)
                 VALUES (:product, :recipient, :recipient_class, :recipient_key, :message, :anonymous, :entered_by, :now)',
                [
                    ':product' => $product,
                    ':recipient' => $recipient,
                    ':recipient_class' => $recipientClass,
                    ':recipient_key' => $recipientKey,
                    ':message' => $message,
                    ':anonymous' => $anonymous ? 1 : 0,
                    ':entered_by' => $userId,
                    ':now' => gmdate('Y-m-d H:i:s'),
                ]
            );
            return (int) db()->lastInsertRowID();
        });
    }

    public static function visible_cards(int $viewerId, string $status = 'all', string $search = ''): array
    {
        $where = [self::visibility_clause()];
        $params = [':viewer_id' => $viewerId];

        // Tegengehouden kaartjes staan apart in het filter "Tegengehouden".
        if ($status === 'held') {
            $where[] = 'c.held_at IS NOT NULL';
        } else {
            $where[] = 'c.held_at IS NULL';
            if ($status === 'open') {
                $where[] = 'c.delivered_at IS NULL';
            } elseif ($status === 'delivered') {
                $where[] = 'c.delivered_at IS NOT NULL';
            }
        }

        $search = trim($search);
        if ($search !== '' && mb_strlen($search, 'UTF-8') <= 100) {
            $where[] = "c.recipient_key LIKE :search ESCAPE '\\'";
            $params[':search'] = '%' . like_escape(normalize_name($search)) . '%';
        }

        $sql = 'SELECT ' . self::select_columns() . '
                ' . self::joins() . '
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY c.recipient_key ASC, c.entered_at ASC, c.id ASC';

        return fetch_all($sql, $params);
    }

    public static function visible_cards_by_class(int $viewerId, string $className): array
    {
        return fetch_all(
            'SELECT ' . self::select_columns() . '
             ' . self::joins() . '
             WHERE ' . self::visibility_clause() . '
               AND c.held_at IS NULL AND c.recipient_class = :class_name
             ORDER BY c.recipient_key ASC, c.entered_at ASC, c.id ASC',
            [':viewer_id' => $viewerId, ':class_name' => $className]
        );
    }

    public static function class_names(int $viewerId): array
    {
        $rows = fetch_all(
            'SELECT DISTINCT c.recipient_class
             FROM cards c
             WHERE ' . self::visibility_clause() . ' AND c.held_at IS NULL
             ORDER BY c.recipient_class COLLATE NOCASE',
            [':viewer_id' => $viewerId]
        );
        return array_map(static fn(array $row): string => (string) $row['recipient_class'], $rows);
    }

    public static function find_visible(int $viewerId, int $cardId): ?array
    {
        $sql = 'SELECT ' . self::select_columns() . '
                ' . self::joins() . '
                WHERE c.id = :id AND ' . self::visibility_clause();
        return fetch_one($sql, [':id' => $cardId, ':viewer_id' => $viewerId]);
    }

    public static function stats(int $viewerId): array
    {
        $sql = 'SELECT
                    SUM(CASE WHEN c.held_at IS NULL THEN 1 ELSE 0 END) AS total,
                    SUM(CASE WHEN c.held_at IS NULL AND c.delivered_at IS NULL THEN 1 ELSE 0 END) AS open_count,
                    SUM(CASE WHEN c.held_at IS NULL AND c.delivered_at IS NOT NULL THEN 1 ELSE 0 END) AS delivered_count,
                    SUM(CASE WHEN c.held_at IS NULL AND c.product = \'roos\' THEN 1 ELSE 0 END) AS roses,
                    SUM(CASE WHEN c.held_at IS NULL AND c.product = \'lolly\' THEN 1 ELSE 0 END) AS lollies,
                    SUM(CASE WHEN c.held_at IS NOT NULL THEN 1 ELSE 0 END) AS held_count
                FROM cards c
                WHERE ' . self::visibility_clause();
        $row = fetch_one($sql, [':viewer_id' => $viewerId]) ?? [];
        return [
            'total' => (int) ($row['total'] ?? 0),
            'open' => (int) ($row['open_count'] ?? 0),
            'delivered' => (int) ($row['delivered_count'] ?? 0),
            'roses' => (int) ($row['roses'] ?? 0),
            'lollies' => (int) ($row['lollies'] ?? 0),
            'held' => (int) ($row['held_count'] ?? 0),
        ];
    }

    public static function can_see(int $viewerId, int $cardId): bool
    {
        return self::find_visible($viewerId, $cardId) !== null;
    }

    /** Pas een zichtbaar kaartje aan; een nieuwe ontvanger mag niet de gebruiker zelf zijn. */
    public static function update(
        int $viewerId,
        int $cardId,
        string $product,
        string $recipient,
        string $recipientClass,
        string $message,
        bool $anonymous
    ): bool {
        [$product, $recipient, $recipientKey, $recipientClass, $message] =
            self::validate_fields($product, $recipient, $recipientClass, $message);
        return transaction(static function () use (
            $viewerId,
            $cardId,
            $product,
            $recipient,
            $recipientKey,
            $recipientClass,
            $message,
            $anonymous
        ): bool {
            if (self::is_self_recipient($viewerId, $recipientKey)) {
                throw new ValidationException('Een kaartje kan niet aan jezelf gericht zijn.');
            }
            $card = self::find_visible($viewerId, $cardId);
            if ($card === null) {
                return false;
            }
            if ($card['held_at'] === null && $card['product'] !== $product) {
                SettingsRepository::adjust_stock((string) $card['product'], 1);
                SettingsRepository::adjust_stock($product, -1);
            }

            query(
                'UPDATE cards
                 SET product = :product, recipient = :recipient, recipient_class = :recipient_class,
                     recipient_key = :recipient_key,
                     message = :message, anonymous = :anonymous
                 WHERE id = :id AND ' . self::visibility_clause('cards'),
                [
                    ':product' => $product,
                    ':recipient' => $recipient,
                    ':recipient_class' => $recipientClass,
                    ':recipient_key' => $recipientKey,
                    ':message' => $message,
                    ':anonymous' => $anonymous ? 1 : 0,
                    ':id' => $cardId,
                    ':viewer_id' => $viewerId,
                ]
            );
            return db()->changes() > 0;
        });
    }

    public static function delete(int $viewerId, int $cardId): bool
    {
        return transaction(static function () use ($viewerId, $cardId): bool {
            $card = self::find_visible($viewerId, $cardId);
            if ($card === null) {
                return false;
            }
            if ($card['held_at'] === null) {
                SettingsRepository::adjust_stock((string) $card['product'], 1);
            }
            query(
                'DELETE FROM cards WHERE id = :id AND ' . self::visibility_clause('cards'),
                [':id' => $cardId, ':viewer_id' => $viewerId]
            );
            return db()->changes() > 0;
        });
    }

    /** Houd een kaartje tegen of geef het vrij; tegengehouden kaartjes zijn niet bezorgbaar. */
    public static function set_hold(int $viewerId, int $cardId, bool $held): bool
    {
        return transaction(static function () use ($viewerId, $cardId, $held): bool {
            $card = self::find_visible($viewerId, $cardId);
            if ($card === null || (($card['held_at'] !== null) === $held)) {
                return false;
            }
            SettingsRepository::adjust_stock((string) $card['product'], $held ? 1 : -1);
            $sql = 'UPDATE cards
                    SET held_at = :held_at,
                        held_by = :held_by' . ($held ? ', delivered_at = NULL, delivered_by = NULL' : '') . '
                    WHERE id = :id AND ' . self::visibility_clause('cards');
            query($sql, [
                ':held_at' => $held ? gmdate('Y-m-d H:i:s') : null,
                ':held_by' => $held ? $viewerId : null,
                ':id' => $cardId,
                ':viewer_id' => $viewerId,
            ]);
            return db()->changes() > 0;
        });
    }

    /** Zet een kaartje op bezorgd of onbezorgd, mits zichtbaar en niet tegengehouden. */
    public static function set_delivery(int $viewerId, int $cardId, bool $done): bool
    {
        $card = self::find_visible($viewerId, $cardId);
        if ($card === null) {
            return false;
        }
        if ($done && $card['held_at'] !== null) {
            throw new ValidationException('Dit kaartje is tegengehouden en kan niet worden bezorgd.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $sql = 'UPDATE cards
                SET delivered_at = :delivered_at, delivered_by = :delivered_by
                WHERE id = :id AND held_at IS NULL AND ' . self::visibility_clause('cards');
        query($sql, [
            ':delivered_at' => $done ? $now : null,
            ':delivered_by' => $done ? $viewerId : null,
            ':id' => $cardId,
            ':viewer_id' => $viewerId,
        ]);
        return db()->changes() > 0;
    }
}
