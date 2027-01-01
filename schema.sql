-- Valentijnsactie: rozen en lolly's
-- Alle tabellen gebruiken prepared statements vanuit de PHP-code; dit bestand is alleen de statische definitie.

CREATE TABLE IF NOT EXISTS users (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name    TEXT NOT NULL,
    last_name     TEXT NOT NULL,
    role          TEXT NOT NULL CHECK (role IN ('seller', 'admin')),
    password_hash TEXT NOT NULL,
    active        INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
    approved      INTEGER NOT NULL DEFAULT 1 CHECK (approved IN (0, 1)),
    class_name    TEXT NOT NULL DEFAULT '',
    created_at    TEXT NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_name
    ON users (first_name COLLATE NOCASE, last_name COLLATE NOCASE);

-- Genormaliseerde naamvarianten van een account. Kaartjes waarvan de ontvanger
-- met een van deze sleutels overeenkomt, zijn onzichtbaar voor die gebruiker.
CREATE TABLE IF NOT EXISTS user_name_keys (
    user_id  INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name_key TEXT NOT NULL,
    PRIMARY KEY (user_id, name_key)
);
CREATE INDEX IF NOT EXISTS idx_user_name_keys_key ON user_name_keys (name_key);

-- Bewust géén kolom voor de afzender: na het invoeren bestaat die informatie niet meer in de database.
-- `anonymous` geeft aan dat de stuurder op het papieren kaartje "anoniem" koos.
-- `held_at` / `held_by` geven aan dat het kaartje is tegengehouden (niet bezorgbaar).
CREATE TABLE IF NOT EXISTS cards (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    product        TEXT NOT NULL CHECK (product IN ('roos', 'lolly')),
    recipient      TEXT NOT NULL,
    recipient_class TEXT NOT NULL DEFAULT '',
    recipient_key  TEXT NOT NULL,
    message        TEXT NOT NULL DEFAULT '',
    anonymous      INTEGER NOT NULL DEFAULT 0 CHECK (anonymous IN (0, 1)),
    entered_by     INTEGER NOT NULL REFERENCES users(id),
    entered_at     TEXT NOT NULL,
    delivered_at   TEXT,
    delivered_by   INTEGER REFERENCES users(id),
    held_at        TEXT,
    held_by        INTEGER REFERENCES users(id)
);
CREATE INDEX IF NOT EXISTS idx_cards_recipient_key ON cards (recipient_key);
CREATE INDEX IF NOT EXISTS idx_cards_delivered ON cards (delivered_at);
-- idx_cards_held wordt door migrate_schema() aangemaakt (ook op bestaande databases).

-- Tijdelijke registering van mislukte inlogpogingen (alleen gehasht IP).
CREATE TABLE IF NOT EXISTS login_attempts (
    ip_hash      TEXT NOT NULL,
    attempt_time INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_time ON login_attempts (attempt_time);

CREATE TABLE IF NOT EXISTS settings (
    setting_key TEXT PRIMARY KEY,
    setting_value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS invitations (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    token_hash  TEXT NOT NULL UNIQUE,
    created_by  INTEGER NOT NULL REFERENCES users(id),
    created_at  INTEGER NOT NULL,
    expires_at  INTEGER NOT NULL,
    used_at     INTEGER,
    revoked_at  INTEGER
);
CREATE INDEX IF NOT EXISTS idx_invitations_status ON invitations (expires_at, used_at, revoked_at);
