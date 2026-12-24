-- Disposable PostgreSQL cluster ONLY. Synthetic gateway schema, no live credentials.
CREATE ROLE lam_bridge NOLOGIN;
CREATE ROLE lam_app LOGIN;
CREATE SCHEMA lam_api AUTHORIZATION lam_bridge;
GRANT USAGE ON SCHEMA lam_api TO lam_app;
CREATE TABLE "LiteLLM_UserTable"(user_id text primary key,user_email text,user_alias text,user_role text);
CREATE TABLE "LiteLLM_VerificationToken"(token text primary key,user_id text,team_id text,created_at timestamp,expires timestamp,last_active timestamp,blocked boolean,key_alias text);
CREATE TABLE "LiteLLM_DeletedVerificationToken"(user_id text,team_id text,created_at timestamp,expires timestamp,last_active timestamp,deleted_at timestamp);
CREATE TABLE "LiteLLM_SpendLogs"("user" text,model text,"startTime" timestamp,"endTime" timestamp,spend float,prompt_tokens integer,completion_tokens integer,status text);
CREATE TABLE "LiteLLM_AuditLog"(changed_by text, action text,table_name text,updated_at timestamp,before_value jsonb,updated_values jsonb);
SET TIME ZONE 'UTC';
INSERT INTO "LiteLLM_UserTable" VALUES ('demo','demo@example.com','Demo','proxy_admin');
INSERT INTO "LiteLLM_VerificationToken" VALUES (repeat('a',64),'demo','litellm-dashboard',now(),now()+interval '1 day',NULL,NULL,NULL);
INSERT INTO "LiteLLM_AuditLog" VALUES ('demo','updated','User',now(),'{}','{"user_alias":"Example","secret":"must not appear"}');
INSERT INTO "LiteLLM_SpendLogs" VALUES ('demo','model-a',now(),now(),0.01,150,80,'success');
