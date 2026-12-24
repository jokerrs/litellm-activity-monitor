-- Only these columns are needed. No application login gets direct table grants.
BEGIN;
GRANT USAGE ON SCHEMA public TO lam_bridge;
GRANT SELECT (user_id, user_alias, user_email, user_role)
  ON public."LiteLLM_UserTable" TO lam_bridge;
GRANT SELECT (token, user_id, team_id, expires, blocked, created_at, last_active, key_alias)
  ON public."LiteLLM_VerificationToken" TO lam_bridge;
DO $$
BEGIN
  IF to_regclass('public."LiteLLM_DeletedVerificationToken"') IS NOT NULL THEN
    GRANT SELECT (user_id,team_id,created_at,deleted_at,last_active,expires)
      ON public."LiteLLM_DeletedVerificationToken" TO lam_bridge;
  END IF;
  IF to_regclass('public."LiteLLM_AuditLog"') IS NOT NULL THEN
    GRANT SELECT (changed_by,action,table_name,updated_at,before_value,updated_values)
      ON public."LiteLLM_AuditLog" TO lam_bridge;
  END IF;
  IF to_regclass('public."LiteLLM_SpendLogs"') IS NOT NULL THEN
    GRANT SELECT ("user",model,"startTime","endTime",spend,prompt_tokens,completion_tokens,status)
      ON public."LiteLLM_SpendLogs" TO lam_bridge;
  END IF;
END $$;
SET LOCAL ROLE lam_bridge;
ALTER DEFAULT PRIVILEGES REVOKE EXECUTE ON FUNCTIONS FROM PUBLIC;

CREATE OR REPLACE FUNCTION lam_api.valid_session(digest text, uid text)
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT EXISTS (
    SELECT FROM public."LiteLLM_VerificationToken" t
     WHERE digest ~ '^[a-f0-9]{64}$' AND t.token=digest AND t.user_id=uid
       AND t.team_id='litellm-dashboard' AND t.blocked IS NOT TRUE
       AND t.expires > (now() AT TIME ZONE 'UTC')
 )
$$;

CREATE OR REPLACE FUNCTION lam_api.directory()
RETURNS TABLE(user_id text,email text,user_alias text,user_role text,valid_sessions bigint,
              next_expiry timestamptz,last_login timestamptz)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path=pg_catalog AS $$
BEGIN
 RETURN QUERY WITH issued AS (
    SELECT t.user_id, max(t.created_at) AS created,
      count(*) FILTER (WHERE t.blocked IS NOT TRUE AND t.expires > (now() AT TIME ZONE 'UTC')) AS n,
      min(t.expires) FILTER (WHERE t.blocked IS NOT TRUE AND t.expires > (now() AT TIME ZONE 'UTC')) AS expiry
    FROM public."LiteLLM_VerificationToken" t WHERE t.team_id='litellm-dashboard'
    GROUP BY t.user_id
 ), revoked AS (
    SELECT h.actor,max(h.at_time) AS last_at
    FROM lam_api.revoked_logins(NULL,now()-interval '365 days',now()) h GROUP BY h.actor
 )
 SELECT u.user_id::text,u.user_email::text,u.user_alias::text,u.user_role::text,coalesce(i.n,0),
    i.expiry AT TIME ZONE 'UTC',greatest(i.created AT TIME ZONE 'UTC',r.last_at)
 FROM public."LiteLLM_UserTable" u LEFT JOIN issued i ON i.user_id=u.user_id
 LEFT JOIN revoked r ON r.actor=u.user_id;
END $$;

CREATE OR REPLACE FUNCTION lam_api.revoked_logins(uid text,lo timestamptz,hi timestamptz)
RETURNS TABLE(actor text,at_time timestamptz,status text,last_active timestamptz,expires_at timestamptz,deleted_at timestamptz)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path=pg_catalog AS $$
BEGIN
 IF to_regclass('public."LiteLLM_DeletedVerificationToken"') IS NOT NULL THEN
   RETURN QUERY SELECT t.user_id::text,t.created_at AT TIME ZONE 'UTC','deleted'::text,
     t.last_active AT TIME ZONE 'UTC',t.expires AT TIME ZONE 'UTC',t.deleted_at AT TIME ZONE 'UTC'
   FROM public."LiteLLM_DeletedVerificationToken" t
   WHERE t.team_id='litellm-dashboard' AND (uid IS NULL OR t.user_id=uid)
     AND t.created_at >= (lo AT TIME ZONE 'UTC') AND t.created_at < (hi AT TIME ZONE 'UTC');
 END IF;
END $$;

CREATE OR REPLACE FUNCTION lam_api.logins(uid text,lo timestamptz,hi timestamptz)
RETURNS TABLE(actor text,at_time timestamptz,status text,last_active timestamptz,expires_at timestamptz,deleted_at timestamptz)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT t.user_id::text,t.created_at AT TIME ZONE 'UTC',
    CASE WHEN t.blocked THEN 'blocked' WHEN t.expires IS NULL THEN 'unknown'
         WHEN t.expires <= (now() AT TIME ZONE 'UTC') THEN 'expired' ELSE 'valid' END,
    t.last_active AT TIME ZONE 'UTC',t.expires AT TIME ZONE 'UTC',NULL::timestamptz
 FROM public."LiteLLM_VerificationToken" t
 WHERE t.team_id='litellm-dashboard' AND (uid IS NULL OR t.user_id=uid)
 AND t.created_at >= (lo AT TIME ZONE 'UTC') AND t.created_at < (hi AT TIME ZONE 'UTC')
 UNION ALL SELECT * FROM lam_api.revoked_logins(uid,lo,hi)
 ORDER BY 2 DESC,1
$$;

-- Expose only allowlisted change names, never raw JSON, object IDs or credential values.
CREATE OR REPLACE FUNCTION lam_api.audit(uid text,lo timestamptz,hi timestamptz)
RETURNS TABLE(actor text,at_time timestamptz,action text,object_type text,fields text)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path=pg_catalog AS $$
BEGIN
 IF to_regclass('public."LiteLLM_AuditLog"') IS NULL THEN RETURN; END IF;
 RETURN QUERY SELECT a.changed_by::text,a.updated_at AT TIME ZONE 'UTC',a.action::text,
    a.table_name::text,
    (SELECT string_agg(k,', ' ORDER BY k)
     FROM unnest(ARRAY['user_role','user_alias','user_email','max_budget','models','blocked','team_id','expires']) k
     WHERE a.updated_values::jsonb ? k AND (a.before_value::jsonb->k) IS DISTINCT FROM (a.updated_values::jsonb->k))
 FROM public."LiteLLM_AuditLog" a WHERE (uid IS NULL OR a.changed_by=uid)
   AND a.updated_at >= (lo AT TIME ZONE 'UTC') AND a.updated_at < (hi AT TIME ZONE 'UTC')
 ORDER BY a.updated_at DESC;
END $$;

CREATE OR REPLACE FUNCTION lam_api.usage_by_model(uid text,lo timestamptz,hi timestamptz)
RETURNS TABLE(model text,requests bigint,input_tokens bigint,output_tokens bigint,cost numeric,
              failures bigint,avg_ms numeric)
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path=pg_catalog AS $$
BEGIN
 IF to_regclass('public."LiteLLM_SpendLogs"') IS NULL THEN RETURN; END IF;
 RETURN QUERY SELECT s.model::text,count(*),sum(s.prompt_tokens)::bigint,sum(s.completion_tokens)::bigint,
   round(sum(s.spend::numeric),8),count(*) FILTER (WHERE lower(s.status) IN ('failure','failed','error')),
   round(avg(extract(epoch FROM s."endTime"-s."startTime"))*1000)
 FROM public."LiteLLM_SpendLogs" s
 WHERE (uid IS NULL OR s."user"=uid)
   AND s."startTime" >= (lo AT TIME ZONE 'UTC') AND s."startTime" < (hi AT TIME ZONE 'UTC')
 GROUP BY s.model ORDER BY count(*) DESC;
END $$;

CREATE OR REPLACE FUNCTION lam_api.key_labels(uid text)
RETURNS TABLE(alias text,created_at timestamptz,expires_at timestamptz,blocked boolean)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path=pg_catalog AS $$
 SELECT CASE WHEN t.key_alias ~* '^(sk-|bearer |eyJ)' THEN '[redacted]' ELSE t.key_alias END,
   t.created_at AT TIME ZONE 'UTC', t.expires AT TIME ZONE 'UTC', coalesce(t.blocked,false)
 FROM public."LiteLLM_VerificationToken" t
 WHERE t.user_id=uid AND t.team_id IS DISTINCT FROM 'litellm-dashboard'
 ORDER BY t.created_at DESC
$$;

REVOKE ALL ON ALL FUNCTIONS IN SCHEMA lam_api FROM PUBLIC;
GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA lam_api TO lam_app;
COMMIT;
