-- Verify the supported gateway columns before creating any roles.
SELECT user_id, user_alias, user_email, user_role
  FROM public."LiteLLM_UserTable" LIMIT 0;
SELECT token, user_id, team_id, expires, blocked, created_at, last_active, key_alias
  FROM public."LiteLLM_VerificationToken" LIMIT 0;
DO $$
BEGIN
  IF to_regclass('public."LiteLLM_DeletedVerificationToken"') IS NOT NULL THEN
    PERFORM user_id,team_id,created_at,deleted_at,last_active,expires
      FROM public."LiteLLM_DeletedVerificationToken" LIMIT 0;
  END IF;
  IF to_regclass('public."LiteLLM_AuditLog"') IS NOT NULL THEN
    PERFORM changed_by,action,table_name,updated_at,before_value,updated_values
      FROM public."LiteLLM_AuditLog" LIMIT 0;
  END IF;
  IF to_regclass('public."LiteLLM_SpendLogs"') IS NOT NULL THEN
    PERFORM "user",model,"startTime","endTime",spend,prompt_tokens,completion_tokens,status
      FROM public."LiteLLM_SpendLogs" LIMIT 0;
  END IF;
END $$;
