SET ROLE lam_app;
DO $$
BEGIN
 IF has_table_privilege(current_user,'public."LiteLLM_VerificationToken"','SELECT')
    OR NOT lam_api.valid_session(repeat('a',64),'demo')
    OR lam_api.valid_session(repeat('a',64),'other')
    OR (SELECT count(*) FROM lam_api.directory() WHERE valid_sessions=1)<>1
    OR (SELECT count(*) FROM lam_api.logins('demo',now()-interval '1 day',now()+interval '1 second'))<>1
    OR (SELECT count(*) FROM lam_api.audit(NULL,now()-interval '1 day',now()+interval '1 second') WHERE fields='user_alias')<>1
    OR (SELECT count(*) FROM lam_api.usage_by_model('demo',now()-interval '1 day',now()+interval '1 second') WHERE input_tokens=150)<>1
    OR EXISTS(SELECT FROM lam_api.key_labels('demo'))
 THEN RAISE EXCEPTION 'Gateway integration check failed'; END IF;
END $$;
RESET ROLE;
