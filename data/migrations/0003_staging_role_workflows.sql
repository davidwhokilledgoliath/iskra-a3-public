BEGIN;
DO $$ BEGIN
 IF current_database() <> 'iskra_a3_staging' THEN RAISE EXCEPTION 'Staging database required'; END IF;
END $$;
GRANT UPDATE (room,schedule_day,schedule_time) ON "Iskra".workshops TO iskra_a3_app;
GRANT DELETE ON "Iskra".workshop_volunteers TO iskra_a3_app;
GRANT INSERT (student_id,author_id,workshop_id,note_type,category_tag,content,status),
 UPDATE (note_type,category_tag,content,status,rejection_feedback), DELETE ON "Iskra".observations TO iskra_a3_app;
GRANT USAGE ON SEQUENCE "Iskra".observations_id_seq TO iskra_a3_app;
COMMIT;
