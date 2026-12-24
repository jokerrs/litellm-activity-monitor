BEGIN;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO lam_app;
CREATE TABLE IF NOT EXISTS users(
  user_id text PRIMARY KEY, email text, user_alias text, user_role text NOT NULL,
  first_seen timestamptz NOT NULL DEFAULT now(), last_seen timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS sessions(
  session_id uuid PRIMARY KEY, user_id text NOT NULL REFERENCES users ON DELETE CASCADE,
  started_at timestamptz NOT NULL DEFAULT now(), last_seen timestamptz NOT NULL DEFAULT now(),
  ended_at timestamptz, current_page text
);
CREATE TABLE IF NOT EXISTS page_views(
  id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  session_id uuid NOT NULL REFERENCES sessions ON DELETE CASCADE, page_path text NOT NULL,
  entered_at timestamptz NOT NULL DEFAULT now(), last_seen timestamptz NOT NULL DEFAULT now(),
  exited_at timestamptz, duration_seconds integer NOT NULL DEFAULT 0 CHECK (duration_seconds>=0),
  -- Preserve fractions between heartbeats, round only when presenting seconds.
  remainder_ms integer NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS events(
  id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  actor text, action text NOT NULL, created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS sessions_by_user ON sessions(user_id,last_seen DESC);
CREATE INDEX IF NOT EXISTS pages_by_session ON page_views(session_id,entered_at DESC);
CREATE INDEX IF NOT EXISTS pages_by_time ON page_views(entered_at DESC);
CREATE UNIQUE INDEX IF NOT EXISTS one_live_page ON page_views(session_id) WHERE exited_at IS NULL;
CREATE INDEX IF NOT EXISTS events_by_time ON events(created_at DESC);
GRANT SELECT,INSERT,UPDATE,DELETE ON users,sessions,page_views TO lam_app;
GRANT SELECT,INSERT,DELETE ON events TO lam_app;
GRANT USAGE ON ALL SEQUENCES IN SCHEMA public TO lam_app;
COMMIT;
