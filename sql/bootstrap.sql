-- Run once as the administrator of the existing PostgreSQL cluster.
-- Roles are deliberately NOT reused. Fail on naming collisions.
BEGIN;
CREATE ROLE lam_bridge NOLOGIN NOSUPERUSER NOCREATEROLE NOCREATEDB;
CREATE ROLE lam_app LOGIN NOSUPERUSER NOCREATEROLE NOCREATEDB PASSWORD :'password';
GRANT CONNECT ON DATABASE :"gateway" TO lam_app;
CREATE SCHEMA lam_api AUTHORIZATION lam_bridge;
REVOKE ALL ON SCHEMA lam_api FROM PUBLIC;
GRANT USAGE ON SCHEMA lam_api TO lam_app;
COMMIT;

CREATE DATABASE lam_activity;
REVOKE ALL ON DATABASE lam_activity FROM PUBLIC;
GRANT CONNECT ON DATABASE lam_activity TO lam_app;
