-- Isolated staging only. No production execution.
BEGIN;
DO $$ BEGIN
 IF current_database() <> 'iskra_a3_staging' THEN RAISE EXCEPTION 'Staging database required'; END IF;
END $$;
GRANT INSERT (name,room,schedule_day,schedule_time,teacher_id,activity_code,code_expires_at)
 ON "Iskra".workshops TO iskra_a3_app;
GRANT USAGE ON SEQUENCE "Iskra".workshops_id_seq TO iskra_a3_app;
GRANT INSERT (workshop_id,student_id) ON "Iskra".workshop_enrollments TO iskra_a3_app;
GRANT INSERT (workshop_id,volunteer_id) ON "Iskra".workshop_volunteers TO iskra_a3_app;
COMMIT;
