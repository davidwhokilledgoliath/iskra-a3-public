-- Versioned A3 integration migration. Release authorisation required; test in isolation first.
BEGIN;
SET LOCAL search_path TO "Iskra", public;
ALTER TABLE cooking_activities ADD COLUMN integration_version integer NOT NULL DEFAULT 1;
CREATE FUNCTION bump_cooking_version() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_TABLE_NAME='cooking_activities' THEN NEW.integration_version=OLD.integration_version+1; RETURN NEW; END IF;
 UPDATE "Iskra".cooking_activities SET integration_version=integration_version WHERE id=COALESCE(NEW.cooking_activity_id,OLD.cooking_activity_id);
 RETURN NULL;
END $$;
CREATE TRIGGER cooking_revision BEFORE UPDATE ON cooking_activities FOR EACH ROW EXECUTE FUNCTION bump_cooking_version();
CREATE TRIGGER ingredient_revision AFTER INSERT OR UPDATE OR DELETE ON cooking_activity_ingredients FOR EACH ROW EXECUTE FUNCTION bump_cooking_version();
CREATE TABLE integration_codes (
 code_hash text PRIMARY KEY, activity_id integer NOT NULL REFERENCES cooking_activities(id) ON DELETE CASCADE,
 teacher_id integer NOT NULL REFERENCES users(id) ON DELETE CASCADE, expires_at timestamptz NOT NULL,
 redemption_key uuid UNIQUE, grant_hash text UNIQUE, grant_expires_at timestamptz
);
CREATE TABLE integration_analyses (
 activity_id integer PRIMARY KEY REFERENCES cooking_activities(id) ON DELETE CASCADE,
 analysis_id uuid NOT NULL UNIQUE, activity_version integer NOT NULL, idempotency_key uuid NOT NULL UNIQUE,
 snapshot jsonb NOT NULL, status text NOT NULL DEFAULT 'pending_review' CHECK(status IN ('pending_review','reviewed')),
 comment text, rating text, review_version integer NOT NULL DEFAULT 1,
 updated_at timestamptz NOT NULL DEFAULT now(),
 CHECK((status='pending_review' AND comment IS NULL) OR (status='reviewed' AND length(comment) BETWEEN 1 AND 2000))
);
CREATE TABLE integration_attempts (bucket text PRIMARY KEY, attempts integer NOT NULL, reset_at timestamptz NOT NULL);
REVOKE ALL ON integration_codes,integration_analyses,integration_attempts FROM PUBLIC;
COMMIT;
