-- Existing PHP already reads/writes these workshop fields; the supplied export omitted them.
-- Additive only; preserve existing values. Apply in isolation before 0001.
BEGIN;
ALTER TABLE "Iskra".workshops ADD COLUMN IF NOT EXISTS goals text NOT NULL DEFAULT '';
ALTER TABLE "Iskra".workshops ADD COLUMN IF NOT EXISTS volunteer_guidelines text NOT NULL DEFAULT '';
ALTER TABLE "Iskra".workshops ADD COLUMN IF NOT EXISTS materials text NOT NULL DEFAULT '';
COMMIT;
